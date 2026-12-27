<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiCall;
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

            ->get();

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

        $usage = AiCall::query()
            ->where(
                'organization_id',
                $organization->id
            )

            ->select([
                'id',
                'execution_id',
                'node_execution_id',
                'provider',
                'model',
                'status',
                'error_code',
                'input_tokens',
                'output_tokens',
                'cached_input_tokens',
                'cache_creation_tokens',
                'estimated_cost_micros',
                'latency_ms',
                'created_at',
                'finished_at',
            ])

            ->latest()

            ->paginate(25);

        return response()->json($usage);
    }
}
