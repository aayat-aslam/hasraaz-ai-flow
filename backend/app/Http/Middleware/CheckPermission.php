<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {

        $user = Auth::guard('api')->user();

        $organization = $request->attributes->get(
            'organization'
        );

        if (! $user || ! $organization) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        if (! $user->hasPermission(
            $permission,
            $organization->id
        )) {
            return response()->json([
                'message' => 'You do not have permission to perform this action.',
            ], 403);
        }

        return $next($request);
    }
}
