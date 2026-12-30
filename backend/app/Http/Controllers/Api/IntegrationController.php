<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Services\Connectors\ConnectionService;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Connectors\OAuth\OAuthFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    public function __construct(

        private readonly ConnectorRegistry $registry,

        private readonly ConnectionService $connections,

        private readonly OAuthFlow $oauth,

    ) {}

    public function catalog(
        Request $request
    ): JsonResponse {
        $this->authorizePermission(
            $request,
            'integrations.view'
        );

        return response()->json([

            'data' => $this->registry->catalog(),
        ]);
    }

    public function index(
        Request $request
    ): JsonResponse {
        $organizationId = $this->authorizePermission(

            $request,

            'integrations.view'
        );

        $connections = IntegrationConnection::query()

            ->where(
                'organization_id',
                $organizationId
            )

            ->latest()

            ->get()

            ->map(
                fn (IntegrationConnection $connection) => $this->serialize($connection)
            );

        return response()->json([

            'data' => $connections,
        ]);
    }

    public function store(
        Request $request
    ): JsonResponse {
        $organizationId = $this->authorizePermission(

            $request,

            'integrations.manage'
        );

        $data = $request->validate([

            'provider' => [
                'required',
                Rule::in($this->connections->manualProviders()),
            ],

            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'configuration' => [
                'required',
                'array',
            ],
        ]);

        $connection = $this->connections->createManual(

            $request->user('api'),

            $organizationId,

            $data['provider'],

            $data['name'],

            $data['configuration']
        );

        return response()->json([

            'data' => $this->serialize($connection),

        ], 201);
    }

    public function oauthStart(
        Request $request,
        string $provider
    ): JsonResponse {
        $organizationId = $this->authorizePermission(

            $request,

            'integrations.manage'
        );

        $data = $request->validate([

            'name' => [
                'required',
                'string',
                'max:100',
            ],
        ]);

        return response()->json(

            $this->oauth->start(

                $request->user('api'),

                $organizationId,

                $provider,

                $data['name']
            )

        )->header(
            'Cache-Control',
            'no-store'
        );
    }

    public function oauthFinish(
        Request $request,
        string $provider
    ): JsonResponse {
        $organizationId = $this->authorizePermission(

            $request,

            'integrations.manage'
        );

        $data = $request->validate([

            'state' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/D',
            ],

            'browser_proof' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/D',
            ],

            'code' => [
                'required',
                'string',
                'max:4096',
            ],

            'realm_id' => [
                'nullable',
                'string',
                'regex:/^[0-9]{5,30}$/D',
            ],
        ]);

        $connection = $this->oauth->finish(

            $request->user('api'),

            $organizationId,

            $provider,

            $data['state'],

            $data['browser_proof'],

            $data['code'],
            $data['realm_id'] ?? null
        );

        return response()->json([

            'data' => $this->serialize($connection),

        ], 201)->header(
            'Cache-Control',
            'no-store'
        );
    }

    public function destroy(
        Request $request,
        string $connection
    ): JsonResponse {
        $organizationId = $this->authorizePermission(

            $request,

            'integrations.manage'
        );

        $this->connections->disconnect(

            $request->user('api'),

            $organizationId,

            $connection
        );

        return response()->json([

            'message' => 'Integration disconnected locally.',
        ]);
    }

    private function authorizePermission(
        Request $request,
        string $permission
    ): string {
        $organization = $request
            ->attributes
            ->get('organization');

        abort_unless(
            $organization,
            403
        );

        abort_unless(

            $request->user('api')->hasPermission(

                $permission,

                $organization->id
            ),

            403
        );

        return $organization->id;
    }

    private function serialize(
        IntegrationConnection $connection
    ): array {
        return [

            'id' => $connection->id,

            'name' => $connection->name,

            'provider' => $connection->provider,

            'status' => $connection->status,

            'scopes' => $connection->scopes,

            'expires_at' => $connection->expires_at?->toIso8601String(),

            'created_at' => $connection->created_at?->toIso8601String(),
        ];
    }
}
