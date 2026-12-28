<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workflow;
use App\Models\WorkflowTrigger;
use App\Services\Automation\Triggers\TriggerManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkflowTriggerController extends Controller
{
    public function __construct(
        private readonly TriggerManager $manager
    ) {
    }

    public function show(
        Request $request,
        string $workflow
    ): JsonResponse {
        $model = $this->findWorkflow(
            $request,
            $workflow
        );

        Gate::authorize('view', $model);

        $trigger = $model->trigger;

        return response()->json([
            'data' => $trigger
                ? $this->serialize($trigger, $model)
                : null,
        ]);
    }

    public function update(
        Request $request,
        string $workflow
    ): JsonResponse {
        $model = $this->findWorkflow(
            $request,
            $workflow
        );

        Gate::authorize('update', $model);
        Gate::authorize('execute', $model);

        $data = $request->validate([

            'kind' => [
                'required',
                'in:webhook,schedule',
            ],

            'cron_expression' => [
                'nullable',
                'required_if:kind,schedule',
                'string',
                'max:100',
            ],
        ]);

        $result = $this->manager->configure(

            $model,

            $request->user('api'),

            $data['kind'],

            $data['cron_expression'] ?? null
        );

        return response()->json([

            'data' => $this->serialize(
                $result['trigger'],
                $model->fresh()
            ),

            // Webhook secret is returned once.
            'secret' => $result['secret'],

        ])->header('Cache-Control', 'no-store');
    }

    public function destroy(
        Request $request,
        string $workflow
    ): JsonResponse {
        $model = $this->findWorkflow(
            $request,
            $workflow
        );

        Gate::authorize('update', $model);

        $this->manager->disable(
            $model,
            $request->user('api')
        );

        return response()->json([
            'message' => 'Workflow trigger disabled.',
        ]);
    }

    private function findWorkflow(
        Request $request,
        string $id
    ): Workflow {
        $organization = $request
            ->attributes
            ->get('organization');

        abort_unless($organization, 403);

        return Workflow::query()
            ->where('organization_id', $organization->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function serialize(
        WorkflowTrigger $trigger,
        Workflow $workflow
    ): array {
        return [

            'id' => $trigger->id,

            'kind' => $trigger->kind,

            'enabled' => $trigger->enabled,

            'version_id' => $trigger->version_id,

            'requires_reconfiguration' =>
                $trigger->version_id !==
                $workflow->published_version_id,

            'cron_expression' =>
                $trigger->cron_expression,

            'next_run_at' =>
                $trigger->next_run_at?->toIso8601String(),

            'last_run_at' =>
                $trigger->last_run_at?->toIso8601String(),

            'last_error' => $trigger->last_error,

            'webhook_path' =>
                $trigger->kind === 'webhook'
                    ? route(
                    'workflow.webhook',
                    ['triggerId' => $trigger->id],
                    false
                )
                    : null,
        ];
    }
}
