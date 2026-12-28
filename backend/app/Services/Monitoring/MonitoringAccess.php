<?php

namespace App\Services\Monitoring;

use App\Models\User;
use App\Models\WorkflowExecution;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Who may see monitoring, for both the API and the WebSocket channels. The
 * "organization" middleware sets the active organization on the request.
 */
class MonitoringAccess
{
    /** The id of the active organization, or a 403. */
    public function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization')?->id;

        abort_unless(
            $organizationId && $this->allows(
                $request,
                $request->user(),
                $organizationId
            ),
            403
        );

        return $organizationId;
    }

    /** An execution of the active organization, or a 404. */
    public function execution(
        Request $request,
        string $executionId
    ): WorkflowExecution {
        return WorkflowExecution::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereKey($executionId)
            ->firstOrFail();
    }

    public function allows(
        Request $request,
        User $user,
        string $organizationId
    ): bool {
        return $request->attributes->get('organization')?->id === $organizationId
            && $user->hasPermission('workflows.view', $organizationId);
    }

    public function allowsExecution(
        Request $request,
        User $user,
        string $organizationId,
        string $executionId
    ): bool {
        return Str::isUuid($executionId)
            && $this->allows($request, $user, $organizationId)
            && WorkflowExecution::query()
                ->where('organization_id', $organizationId)
                ->whereKey($executionId)
                ->exists();
    }
}
