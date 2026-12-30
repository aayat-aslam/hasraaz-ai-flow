<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkflowExecutionResource;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Automation\ConditionOutcome;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\RunFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkflowExecutionController extends Controller
{
    public function __construct(
        private readonly ExecutionEngine $engine
    ) {}

    private function organizationId(
        Request $request
    ): string {
        return $request->attributes
            ->get('organization')
            ->id;
    }

    private function findExecution(
        Request $request,
        string $execution
    ): WorkflowExecution {
        abort_unless(Str::isUuid($execution), 404);

        return WorkflowExecution::query()
            ->where(
                'organization_id',
                $this->organizationId($request)
            )
            ->whereKey($execution)
            ->firstOrFail();
    }

    public function start(
        Request $request,
        string $workflow
    ) {
        abort_unless(Str::isUuid($workflow), 404);

        $model = Workflow::query()
            ->where(
                'organization_id',
                $this->organizationId($request)
            )
            ->whereKey($workflow)
            ->firstOrFail();

        Gate::authorize('execute', $model);

        $validated = $request->validate([
            'input' => ['present', 'array'],
        ]);

        $idempotencyKey = $request->header(
            'Idempotency-Key'
        );

        if (! $idempotencyKey || ! Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => [
                    'A valid UUID Idempotency-Key header is required.',
                ],
            ]);
        }

        $result = $this->engine->start(
            $model,
            $request->user(),
            $validated['input'],
            $idempotencyKey
        );

        return response()->json([
            'data' => new WorkflowExecutionResource(
                $result['execution']
            ),

            'replayed' => $result['replayed'],

        ], $result['replayed'] ? 200 : 202);
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Workflow::class);

        $validated = $request->validate([
            'workflow_id' => ['sometimes', 'uuid'],

            'status' => [
                'sometimes',
                'in:queued,running,succeeded,failed,cancelled',
            ],
        ]);

        $executions = WorkflowExecution::query()

            ->with('workflow:id,name')

            ->where(
                'organization_id',
                $this->organizationId($request)
            )

            ->when(
                isset($validated['workflow_id']),
                fn ($query) => $query->where(
                    'workflow_id',
                    $validated['workflow_id']
                )
            )

            ->when(
                isset($validated['status']),
                fn ($query) => $query->where(
                    'status',
                    $validated['status']
                )
            )

            ->latest()

            ->paginate(20);

        return WorkflowExecutionResource::collection(
            $executions
        );
    }

    public function show(
        Request $request,
        string $execution
    ) {
        $model = $this->findExecution(
            $request,
            $execution
        );

        Gate::authorize(
            'view',
            $model->workflow
        );

        return new WorkflowExecutionResource(
            $model->load('nodes')
        );
    }

    public function node(
        Request $request,
        string $execution,
        string $node
    ) {
        $model = $this->findExecution(
            $request,
            $execution
        );

        Gate::authorize(
            'view',
            $model->workflow
        );

        abort_unless(Str::isUuid($node), 404);

        $nodeExecution = $model->nodes()
            ->whereKey($node)
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $nodeExecution->id,

                'input' => $nodeExecution->input_data['value'] ?? null,

                'output' => $nodeExecution->output_data['value'] ?? null,

                'condition' => ConditionOutcome::for($nodeExecution),

                'error_message' => $nodeExecution->error_message,
            ],
        ]);
    }

    /** An audio file that a node of this run made. */
    public function audio(
        Request $request,
        string $execution,
        string $file
    ) {
        $model = $this->findExecution(
            $request,
            $execution
        );

        Gate::authorize(
            'view',
            $model->workflow
        );

        $path = RunFiles::audioPath(
            $model->organization_id,
            $file
        );

        abort_unless($path, 404);

        return Storage::response($path, 'speech.mp3', [
            'Content-Type' => 'audio/mpeg',
        ]);
    }

    public function cancel(
        Request $request,
        string $execution
    ) {
        $model = $this->findExecution(
            $request,
            $execution
        );

        Gate::authorize(
            'execute',
            $model->workflow
        );

        return new WorkflowExecutionResource(
            $this->engine
                ->cancel($model)
                ->load('nodes')
        );
    }
}
