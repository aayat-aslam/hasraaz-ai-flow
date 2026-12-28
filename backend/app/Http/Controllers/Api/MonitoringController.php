<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\DashboardAnalytics;
use App\Services\Monitoring\ExecutionMonitoringService;
use App\Services\Monitoring\MonitoringAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly MonitoringAccess $access,
        private readonly ExecutionMonitoringService $monitoring,
        private readonly DashboardAnalytics $analytics
    ) {}

    public function show(Request $request, string $execution): JsonResponse
    {
        return response()->json([
            'data' => $this->monitoring->snapshot(
                $this->access->execution($request, $execution)
            ),
        ]);
    }

    public function events(Request $request, string $execution): JsonResponse
    {
        $model = $this->access->execution($request, $execution);

        $data = $request->validate([
            'after' => ['sometimes', 'integer', 'min:0'],
            'limit' => ['sometimes', 'integer', 'between:1,200'],
        ]);

        return response()->json($this->monitoring->events(
            $model,
            (int) ($data['after'] ?? 0),
            (int) ($data['limit'] ?? 100)
        ));
    }

    public function dashboard(Request $request): JsonResponse
    {
        $organizationId = $this->access->organizationId($request);

        $data = $request->validate([
            'days' => ['sometimes', 'integer', 'between:1,90'],
        ]);

        return response()->json([
            'data' => $this->analytics->for(
                $organizationId,
                (int) ($data['days'] ?? 7)
            ),
        ]);
    }
}
