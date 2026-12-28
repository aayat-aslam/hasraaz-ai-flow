<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveOrganization
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $user = Auth::guard('api')->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $organizationId = $request->header('X-Organization-Id')
            ?? $user->current_organization_id;

        if (! $organizationId) {
            return response()->json([
                'message' => 'No active organization selected.',
            ], 422);
        }

        if (! Str::isUuid($organizationId)) {
            return response()->json([
                'message' => 'Invalid organization ID.',
            ], 422);
        }

        $membership = $user->memberships()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            return response()->json([
                'message' => 'You do not have access to this organization.',
            ], 403);
        }

        $organization = Organization::query()
            ->whereKey($organizationId)
            ->where('status', 'active')
            ->first();

        if (! $organization) {
            return response()->json([
                'message' => 'Organization is unavailable.',
            ], 403);
        }

        $request->attributes->set(
            'organization',
            $organization
        );

        $request->attributes->set(
            'organization_membership',
            $membership
        );

        return $next($request);
    }
}
