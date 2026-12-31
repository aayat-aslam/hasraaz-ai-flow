<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiCall;
use App\Models\AiModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AiCatalogController extends Controller
{
    public function models(Request $request)
    {
        $organization = $request->attributes
            ->get('organization');

        abort_unless(
            $request->user()->hasPermission(
                'integrations.view',
                $organization->id
            ),
            403
        );

        $models = AiModel::query()
            ->where('enabled', true)

            ->orderBy('provider')

            ->orderBy('name')

            ->get()

            // Models added with "ai:model" have none.
            ->each(fn (AiModel $model) => $model->setAttribute(
                'description',
                config('ai.default_models')[$model->provider][$model->model][5] ?? null
            ));

        return response()->json([
            'data' => $models,
        ]);
    }

    public function usage(Request $request)
    {
        $organization = $request->attributes
            ->get('organization');

        abort_unless(
            $request->user()->hasPermission(
                'billing.view',
                $organization->id
            ),
            403
        );

        $calls = AiCall::query()->where(
            'ai_calls.organization_id',
            $organization->id
        );

        $usage = (clone $calls)
            // Joined without scopes, so archived workflows keep their name.
            ->join(
                'workflow_executions',
                'workflow_executions.id',
                '=',
                'ai_calls.execution_id'
            )
            ->join(
                'workflows',
                'workflows.id',
                '=',
                'workflow_executions.workflow_id'
            )

            ->select([
                'ai_calls.id',
                'ai_calls.execution_id',
                'ai_calls.node_execution_id',
                'ai_calls.provider',
                'ai_calls.model',
                'ai_calls.status',
                'ai_calls.error_code',
                'ai_calls.input_tokens',
                'ai_calls.output_tokens',
                'ai_calls.cached_input_tokens',
                'ai_calls.cache_creation_tokens',
                'ai_calls.estimated_cost_micros',
                'ai_calls.latency_ms',
                'ai_calls.created_at',
                'ai_calls.finished_at',
                'workflows.name as workflow_name',
            ])

            ->latest('ai_calls.created_at')

            // Keeps the order fixed between pages.
            ->orderBy('ai_calls.id')

            ->paginate(15);

        return response()->json([
            ...$usage->toArray(),
            'summary' => $this->summarize($calls),
        ]);
    }

    /**
     * Totals for every call, not only the page being shown.
     */
    private function summarize(Builder $calls): array
    {
        $totals = $calls->toBase()->selectRaw(
            "count(*) as calls,
            sum(case when status = 'completed' then 1 else 0 end) as completed,
            sum(input_tokens) as input_tokens,
            sum(output_tokens) as output_tokens,
            sum(estimated_cost_micros) as estimated_cost_micros,
            sum(case when estimated_cost_micros is null
                and status not in ('started', 'rejected')
                then 1 else 0 end) as without_cost"
        )->first();

        return array_map('intval', (array) $totals);
    }
}
