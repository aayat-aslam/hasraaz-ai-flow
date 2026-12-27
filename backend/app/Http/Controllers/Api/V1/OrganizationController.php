<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\CreateOrganizationRequest;
use App\Http\Requests\Organization\AddMemberRequest;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;

class OrganizationController extends Controller
{
    public function __construct(
        private OrganizationService $organizationService
    ) {}

    public function index(): JsonResponse
    {
        $user = Auth::guard('api')->user();

        $organizations = $user->memberships()
            ->where('status', 'active')
            ->with(['organization', 'role'])
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->organization->id,
                'name' => $membership->organization->name,
                'slug' => $membership->organization->slug,
                'role' => $membership->role->slug,
            ]);

        return response()->json([
            'data' => $organizations,
        ]);
    }

    public function store(
        CreateOrganizationRequest $request
    ): JsonResponse {
        $organization = $this->organizationService->createForUser(
            Auth::guard('api')->user(),
            $request->validated('name')
        );

        return response()->json([
            'message' => 'Organization created.',
            'data' => $organization,
        ], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $organization = $request->attributes->get(
            'organization'
        );

        Gate::authorize('view', $organization);

        return response()->json([
            'data' => $organization->load('owner:id,name,email'),
        ]);
    }

    public function members(Request $request): JsonResponse
    {
        $organization = $request->attributes->get(
            'organization'
        );

        $members = $organization->members()
            ->wherePivot('status', 'active')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => Role::find(
                    $user->pivot->role_id
                )?->slug,
                'joined_at' => $user->pivot->joined_at,
            ]);

        return response()->json([
            'data' => $members,
        ]);
    }

    public function addMember(
        AddMemberRequest $request
    ): JsonResponse {
        $organization = $request->attributes->get(
            'organization'
        );

        $user = User::where(
            'email',
            $request->validated('email')
        )->firstOrFail();

        $role = Role::where(
            'slug',
            $request->validated('role')
        )->firstOrFail();

        $existing = OrganizationMember::where(
            'organization_id',
            $organization->id
        )->where('user_id', $user->id)->first();

        if ($existing?->status === 'active') {
            return response()->json([
                'message' => 'User is already an active member.',
            ], 422);
        }

        DB::transaction(function () use (
            $organization,
            $user,
            $role,
            $existing
        ) {
            if ($existing) {
                $existing->update([
                    'role_id' => $role->id,
                    'status' => 'active',
                    'joined_at' => now(),
                ]);
            } else {
                $organization->memberships()->create([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'status' => 'active',
                    'joined_at' => now(),
                ]);
            }
        });

        return response()->json([
            'message' => 'Member added successfully.',
        ], 201);
    }

    public function switch(Request $request): JsonResponse
    {
        $user = Auth::guard('api')->user();

        $validated = $request->validate([
            'organization_id' => [
                'required',
                'uuid',
            ],
        ]);

        $membership = $user->memberships()
            ->where(
                'organization_id',
                $validated['organization_id']
            )
            ->where('status', 'active')
            ->first();

        if (!$membership) {
            return response()->json([
                'message' => 'Organization access denied.',
            ], 403);
        }

        $user->update([
            'current_organization_id' =>
                $membership->organization_id,
        ]);

        return response()->json([
            'message' => 'Organization switched successfully.',
            'current_organization_id' =>
                $membership->organization_id,
        ]);
    }
}
