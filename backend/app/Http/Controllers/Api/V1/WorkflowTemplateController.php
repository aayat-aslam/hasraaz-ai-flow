<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Workflow;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateVersion;
use App\Services\Templates\TemplateAccess;
use App\Services\Templates\TemplateService;
use App\Services\Templates\WorkflowImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class WorkflowTemplateController extends Controller
{
    public function __construct(
        private TemplateService $templates,
        private TemplateAccess $access,
        private WorkflowImportService $imports,
    ) {}

    private function organization(
        Request $request
    ): Organization {
        $organization = $request
            ->attributes
            ->get('organization');

        abort_unless(
            $organization instanceof Organization,
            403
        );

        return $organization;
    }

    private function ownedTemplate(
        string $organizationId,
        string $id
    ): WorkflowTemplate {
        return WorkflowTemplate::query()
            ->where('organization_id', $organizationId)
            ->whereKey($id)
            ->whereNull('archived_at')
            ->firstOrFail();
    }

    private function sourceWorkflow(
        string $organizationId,
        string $id
    ): Workflow {
        return Workflow::query()
            ->where('organization_id', $organizationId)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function metadataRules(): array
    {
        return [
            'workflow_id' => [
                'required',
                'uuid',
            ],

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'category' => [
                'required',
                'in:productivity,marketing,support,data,development,other',
            ],

            'confirmed' => [
                'required',
                'accepted',
            ],
        ];
    }

    private function versionData(
        WorkflowTemplateVersion $version
    ): array {
        return [
            'template_id' => $version->template_id,

            'version_id' => $version->id,

            'version' => $version->version,

            'name' => $version->name,

            'description' => $version->description,

            'category' => $version->category,

            'definition' => $version->definition,

            'checksum' => $version->checksum,
        ];
    }

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        Gate::forUser($request->user())->authorize(
            'templates.browse',
            $organization
        );

        $validated = $request->validate([
            'scope' => [
                'nullable',
                'in:marketplace,library,shared',
            ],

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'category' => [
                'nullable',
                'in:productivity,marketing,support,data,development,other',
            ],
        ]);

        return response()->json(
            $this->access->listing(
                $organization->id,

                $validated['scope'] ?? 'marketplace',

                $validated['search'] ?? null,

                $validated['category'] ?? null
            )
        );
    }

    public function show(
        Request $request,
        string $template,
        string $version
    ) {
        $organization = $this->organization($request);

        Gate::forUser($request->user())->authorize(
            'templates.browse',
            $organization
        );

        $record = $this->access->version(
            $organization->id,
            $template,
            $version
        );

        return response()->json([
            'data' => $this->versionData($record),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $this->organization($request);

        $gate = Gate::forUser($request->user());

        $gate->authorize(
            'templates.create',
            $organization
        );

        $data = $request->validate(
            $this->metadataRules()
        );

        $workflow = $this->sourceWorkflow(
            $organization->id,

            $data['workflow_id']
        );

        $gate->authorize('update', $workflow);

        $version = $this->templates->create(
            $workflow,
            $request->user(),
            $data
        );

        return response()->json([
            'data' => $this->versionData($version),
        ], 201);
    }

    public function history(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        Gate::forUser($request->user())->authorize(
            'templates.browse',
            $organization
        );

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        return response()->json(
            $record->versions()
                ->orderByDesc('version')
                ->paginate(20, [
                    'id',
                    'template_id',
                    'version',
                    'name',
                    'category',
                    'checksum',
                    'created_at',
                ])
        );
    }

    public function createVersion(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        $gate = Gate::forUser($request->user());

        $gate->authorize(
            'templates.update',
            [$record, $organization]
        );

        $data = $request->validate([
            ...$this->metadataRules(),

            'expected_version' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $workflow = $this->sourceWorkflow(
            $organization->id,
            $data['workflow_id']
        );

        $gate->authorize('update', $workflow);

        $version = $this->templates->version(
            $record,

            $workflow,

            $request->user(),

            $data,

            (int) $data['expected_version']
        );

        return response()->json([
            'data' => $this->versionData($version),
        ], 201);
    }

    public function install(
        Request $request,
        string $template,
        string $version
    ) {
        $organization = $this->organization($request);

        Gate::forUser($request->user())->authorize(
            'templates.browse',
            $organization
        );

        abort_unless(
            $request->user()->hasPermission(
                'workflows.create',
                $organization->id
            ),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
            ],
        ]);

        $key = Validator::make([
            'idempotency_key' => $request->header('Idempotency-Key'),
        ], [
            'idempotency_key' => [
                'required',
                'uuid',
            ],
        ])->validate();

        // Serialize installation against share revocation
        // and template archival.
        $result = DB::transaction(function () use (
            $request,
            $organization,
            $template,
            $version,
            $data,
            $key
        ) {
            WorkflowTemplate::query()
                ->whereKey($template)
                ->lockForUpdate()
                ->firstOrFail();

            $record = $this->access->version(
                $organization->id,
                $template,
                $version
            );

            return $this->imports->createDraft(
                $organization->id,

                $request->user(),

                $data['name'],

                $record->definition,

                $key['idempotency_key'],

                'template',

                $record->id
            );
        });

        return response()->json([
            'data' => $result,
        ], $result['replayed'] ? 200 : 201);
    }

    public function shares(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        Gate::forUser($request->user())->authorize(
            'templates.share',
            [$record, $organization]
        );

        return response()->json(
            DB::table('workflow_template_shares as s')
                ->join(
                    'organizations as o',
                    'o.id',
                    '=',
                    's.recipient_organization_id'
                )
                ->where('s.template_id', $record->id)
                ->select([
                    's.recipient_organization_id',
                    'o.name as recipient_name',
                    's.version_id',
                    's.created_at',
                    's.updated_at',
                ])
                ->orderByDesc('s.updated_at')
                ->paginate(20)
        );
    }

    public function share(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        Gate::forUser($request->user())->authorize(
            'templates.share',
            [$record, $organization]
        );

        $data = $request->validate([
            'version_id' => [
                'required',
                'uuid',
            ],

            'recipient_organization_id' => [
                'required',
                'uuid',
            ],

            'confirmed' => [
                'required',
                'accepted',
            ],
        ]);

        $this->templates->share(
            $record,

            $data['version_id'],

            $data['recipient_organization_id'],

            $request->user()
        );

        return response()->noContent();
    }

    public function revoke(
        Request $request,
        string $template,
        string $recipient
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        Gate::forUser($request->user())->authorize(
            'templates.share',
            [$record, $organization]
        );

        $this->templates->revoke(
            $record,
            $recipient
        );

        return response()->noContent();
    }

    public function archive(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        Gate::forUser($request->user())->authorize(
            'templates.archive',
            [$record, $organization]
        );

        $this->templates->archive($record);

        return response()->noContent();
    }

    public function unlist(
        Request $request,
        string $template
    ) {
        $organization = $this->organization($request);

        $record = $this->ownedTemplate(
            $organization->id,
            $template
        );

        Gate::forUser($request->user())->authorize(
            'templates.share',
            [$record, $organization]
        );

        $this->templates->unlist($record);

        return response()->noContent();
    }
}
