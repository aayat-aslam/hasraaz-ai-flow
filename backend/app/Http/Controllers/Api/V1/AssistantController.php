<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Assistant\AssistantAccess;
use App\Services\Assistant\AssistantDraftService;
use App\Services\Assistant\AssistantGenerationService;
use App\Services\Assistant\AssistantNodeCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class AssistantController extends Controller
{
    public function __construct(
        private AssistantAccess $access,

        private AssistantGenerationService $generations,

        private AssistantDraftService $drafts,

        private AssistantNodeCatalog $catalog,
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

        abort_unless(
            $this->access->canView(
                $request->user(),

                $organization->id
            ),

            403
        );

        return $organization;
    }

    public function options(Request $request)
    {
        $organization =
            $this->organization($request);

        $models = DB::table('ai_models')
            ->where('enabled', true)
            ->where(
                'supports_structured_output',
                true
            )
            ->whereNotNull(
                'input_price_micros_per_million'
            )
            ->whereNotNull(
                'output_price_micros_per_million'
            )
            ->select([
                'id',

                'provider',

                'model',

                'name',

                'max_output_tokens',
            ])
            ->orderBy('provider')
            ->orderBy('name')
            ->get();

        $credentials = DB::table('ai_credentials')
            ->where(
                'organization_id',
                $organization->id
            )
            ->where('enabled', true)
            // The same rule as for the list of AI keys.
            ->when(
                ! $request->user()->hasPermission(
                    'integrations.view',
                    $organization->id
                ),
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->select([
                'id',

                'provider',

                'name',
            ])
            ->get();

        return response()->json([
            'data' => [
                'models' => $models,

                'credentials' => $credentials,

                'node_catalog' => $this->catalog->all(),
            ],
        ]);
    }

    public function workflows(Request $request)
    {
        $organization =
            $this->organization($request);

        return response()->json(
            DB::table('workflows')
                ->where(
                    'organization_id',
                    $organization->id
                )
                ->where('status', '!=', 'archived')
                ->select([
                    'id',

                    'name',

                    'revision',

                    'status',
                ])
                ->orderBy('name')
                ->paginate(50)
        );
    }

    public function store(Request $request)
    {
        $organization =
            $this->organization($request);

        abort_if(
            strlen($request->getContent()) > 32768,

            413
        );

        $data = $request->validate([
            'mode' => [
                'required',
                'in:generate,review,optimize',
            ],

            'prompt' => [
                'required',
                'string',
                'max:'.config(
                    'assistant.max_prompt_characters'
                ),
            ],

            'model_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'credential_id' => [
                'required',
                'uuid',
            ],

            'prompt_version_id' => [
                'nullable',
                'uuid',
            ],

            'workflow_id' => [
                'required_unless:mode,generate',
                'prohibited_if:mode,generate',
                'nullable',
                'uuid',
            ],

            'expected_revision' => [
                'required_unless:mode,generate',
                'prohibited_if:mode,generate',
                'nullable',
                'integer',
                'min:1',
            ],

            'confirmed' => [
                'required',
                'accepted',
            ],
        ]);

        $key = Validator::make([
            'key' => $request->header(
                'Idempotency-Key'
            ),
        ], [
            'key' => [
                'required',
                'uuid',
            ],
        ])->validate();

        $result = $this->generations->submit(
            $organization->id,

            $request->user(),

            $data,

            $key['key']
        );

        return response()->json([
            'data' => $result,
        ], 202);
    }

    private function historyQuery(
        Request $request
    ) {
        $organization =
            $this->organization($request);

        return DB::table('assistant_generations')
            ->where(
                'organization_id',
                $organization->id
            )
            ->where(
                'created_by',
                $request->user()->id
            );
    }

    public function index(Request $request)
    {
        return response()->json(
            $this->historyQuery($request)
                ->select([
                    'id',

                    'mode',

                    'status',

                    'provider',

                    'model',

                    'input_tokens',

                    'output_tokens',

                    'estimated_cost_micros',

                    'error_code',

                    'applied_workflow_id',

                    'created_at',

                    'finished_at',
                ])
                ->orderByDesc('created_at')
                ->orderBy('id')
                ->paginate(20)
        );
    }

    public function show(
        Request $request,
        string $generation
    ) {
        $row = $this->historyQuery($request)
            ->where('id', $generation)
            ->firstOrFail();

        $payload = json_decode(
            Crypt::decryptString(
                $row->request_payload
            ),

            true,

            64,

            JSON_THROW_ON_ERROR
        );

        $result = $row->result_payload
            ? json_decode(
                Crypt::decryptString(
                    $row->result_payload
                ),

                true,

                64,

                JSON_THROW_ON_ERROR
            )
            : null;

        return response()->json([
            'data' => [
                'id' => $row->id,

                'status' => $row->status,

                'mode' => $row->mode,

                'provider' => $row->provider,

                'model' => $row->model,

                'prompt' => $payload['user_prompt'],

                'source_workflow_id' => $row->source_workflow_id,

                'source_revision' => $row->source_revision,

                'source_analysis' => $payload['source_analysis'],

                'result' => $result,

                'input_tokens' => $row->input_tokens,

                'output_tokens' => $row->output_tokens,

                'estimated_cost_micros' => $row->estimated_cost_micros,

                'latency_ms' => $row->latency_ms,

                'error_code' => $row->error_code,

                'applied_workflow_id' => $row->applied_workflow_id,

                'created_at' => $row->created_at,
            ],
        ])->header(
            'Cache-Control',
            'no-store'
        );
    }

    public function apply(
        Request $request,
        string $generation
    ) {
        $organization =
            $this->organization($request);

        $data = $request->validate([
            'name' => [
                'nullable',
                'string',
                'max:150',
            ],
        ]);

        $result = $this->drafts->apply(
            $organization->id,

            $request->user(),

            $generation,

            $data['name'] ?? null
        );

        return response()->json([
            'data' => $result,
        ], $result['replayed'] ? 200 : 201);
    }

    public function usage(Request $request)
    {
        $query = $this->historyQuery($request)
            ->where(
                'started_at',
                '>=',
                now()->utc()->startOfMonth()
            );

        return response()->json([
            'data' => [
                'requests' => (clone $query)->count(),

                'completed' => (clone $query)
                    ->where('status', 'completed')
                    ->count(),

                'unknown' => (clone $query)
                    ->where('status', 'unknown')
                    ->count(),

                'input_tokens' => (int) (clone $query)
                    ->sum('input_tokens'),

                'output_tokens' => (int) (clone $query)
                    ->sum('output_tokens'),

                'estimated_cost_micros' => (int) (clone $query)
                    ->sum('estimated_cost_micros'),
            ],
        ]);
    }
}
