<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Models\User;
use App\Services\AuthService;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    public function __construct(
        private AuthService $authService,
        private OrganizationService $organizationService
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = DB::transaction(function () use ($data) {

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $organization = $this->organizationService->createForUser(
                $user,
                $data['organization_name']
            );

            return [
                'user' => $user,
                'organization' => $organization,
            ];
        });

        $token = Auth::guard('api')->login($result['user']);

        return response()->json([
            'message' => 'Registration successful.',
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => Auth::guard('api')->factory()->getTTL() * 60,
            'user' => $result['user'],
            'organization' => $result['organization'],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $response = $this->authService->login(
            $request->validated()
        );

        return response()->json([
            'message' => 'Login successful.',
            'data' => $response,
        ]);
    }

    public function me(): JsonResponse
    {
        $user = Auth::guard('api')->user();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'theme' => $user->theme,
                'avatar' => $user->avatar,

                'current_organization_id' => $user->current_organization_id,

                'organizations' => $user->memberships()
                    ->where('status', 'active')
                    ->with(['organization', 'role.permissions'])
                    ->get()
                    ->map(fn ($membership) => [
                        'id' => $membership->organization->id,
                        'name' => $membership->organization->name,
                        'slug' => $membership->organization->slug,
                        'role' => $membership->role->slug,
                        'permissions' => $membership->role
                            ->permissions
                            ->pluck('slug')
                            ->values(),
                    ]),
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user('api');

        $user->update($request->validated());

        return response()->json([
            'data' => ['theme' => $user->theme],
        ]);
    }

    public function logout(): JsonResponse
    {
        Auth::guard('api')->logout();

        return response()->json([
            'message' => 'Successfully logged out.',
        ]);
    }

    public function refresh(): JsonResponse
    {
        try {
            $token = Auth::guard('api')->refresh();
        } catch (JWTException) {
            return response()->json([
                'message' => 'Token is invalid or can no longer be refreshed.',
            ], 401);
        }

        return response()->json([
            'message' => 'Token refreshed successfully.',
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => Auth::guard('api')->factory()->getTTL() * 60,
        ]);
    }
}
