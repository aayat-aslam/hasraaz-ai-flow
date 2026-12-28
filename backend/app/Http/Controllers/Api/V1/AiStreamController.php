<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiCall;
use App\Models\Organization;
use App\Models\WorkflowExecution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

class AiStreamController extends Controller
{
    public function show(
        Request $request,
        string $execution
    ) {
        abort_unless(Str::isUuid($execution), 404);

        $organization = $request->attributes
            ->get('organization');

        $run = WorkflowExecution::query()
            ->where('organization_id', $organization->id)
            ->whereKey($execution)
            ->firstOrFail();

        Gate::authorize('view', $run->workflow);

        $user = $request->user();

        return response()->stream(function () use (
            $run,
            $organization,
            $user
        ) {
            $previous = null;

            // Keep PHP worker usage bounded.
            for ($i = 0; $i < 12; $i++) {
                if (connection_aborted()) {
                    break;
                }

                if (
                    ! $user->hasPermission(
                        'workflows.view',
                        $organization->id
                    )
                    || ! Organization::query()
                        ->whereKey($organization->id)
                        ->where('status', 'active')
                        ->exists()
                ) {
                    break;
                }

                $currentRun = $run->fresh();

                if (! $currentRun) {
                    break;
                }

                $calls = AiCall::query()
                    ->where('execution_id', $run->id)
                    ->where(
                        'organization_id',
                        $organization->id
                    )
                    ->select([
                        'id',
                        'node_execution_id',
                        'provider',
                        'model',
                        'status',
                        'error_code',
                    ])
                    ->orderBy('id')
                    ->get();

                $payload = json_encode([
                    'execution_status' => $currentRun->status,

                    'calls' => $calls,
                ], JSON_THROW_ON_ERROR);

                if ($payload !== $previous) {
                    echo "event: ai_status\n";

                    echo "data: {$payload}\n\n";

                    $previous = $payload;

                } else {
                    echo ": heartbeat\n\n";
                }

                if (ob_get_level() > 0) {
                    @ob_flush();
                }

                flush();

                if ($currentRun->isTerminal()) {
                    break;
                }

                Sleep::for(1)->second();
            }

        }, 200, [
            'Content-Type' => 'text/event-stream',

            'Cache-Control' => 'no-cache, no-store',

            'X-Accel-Buffering' => 'no',
        ]);
    }
}
