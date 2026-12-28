<?php

namespace App\Http\Middleware;

use App\Models\OrganizationMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCurrentOrganization
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $organizationId = $request->header('X-Organization-Id');

        if (! $organizationId) {
            return response()->json([
                'message' => 'Organization ID is required.',
            ], 400);
        }

        $membership = OrganizationMembership::query()
            ->with('organization')
            ->where('organization_id', $organizationId)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $membership) {
            return response()->json([
                'message' => 'You do not have access to this organization.',
            ], 403);
        }

        $request->attributes->set(
            'currentOrganization',
            $membership->organization
        );

        $request->attributes->set(
            'organizationMembership',
            $membership
        );

        return $next($request);
    }
}
