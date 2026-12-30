<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Workflow;
use App\Services\Templates\PortableWorkflow;
use App\Services\Templates\WorkflowImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class WorkflowPortabilityController extends Controller
{
    public function __construct(
        private PortableWorkflow $portable,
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

    public function export(
        Request $request,
        string $workflow
    ) {
        $organization = $this->organization($request);

        $record = Workflow::query()
            ->where(
                'organization_id',
                $organization->id
            )
            ->whereKey($workflow)
            ->firstOrFail();

        Gate::forUser($request->user())->authorize(
            'update',
            $record
        );

        return response()->json([
            'data' => $this->portable->package(
                $record->draft_definition
            ),
        ])->header(
            'Cache-Control',
            'no-store'
        );
    }

    public function import(Request $request)
    {
        $organization = $this->organization($request);

        abort_unless(
            $request->user()->hasPermission(
                'workflows.create',
                $organization->id
            ),
            403
        );

        abort_if(
            strlen($request->getContent())
            > 524288,
            413
        );

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'package' => [
                'required',
                'array',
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

        $definition = $this->portable->unpack(
            $validated['package']
        );

        $result = $this->imports->createDraft(
            $organization->id,

            $request->user(),

            $validated['name'],

            $definition,

            $key['idempotency_key']
        );

        return response()->json([
            'data' => $result,
        ], $result['replayed'] ? 200 : 201);
    }
}
