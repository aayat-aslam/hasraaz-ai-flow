<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiCredential;
use App\Services\AI\ProviderLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiCredentialController extends Controller
{
    private function authorizePermission(
        Request $request,
        string $permission
    ): string {
        $organization = $request->attributes->get(
            'organization'
        );

        abort_unless(
            $request->user()->hasPermission(
                $permission,
                $organization->id
            ),
            403
        );

        return $organization->id;
    }

    private function metadata(
        AiCredential $credential
    ): array {
        return [
            'id' => $credential->id,
            'provider' => $credential->provider,
            'name' => $credential->name,
            'location' => $credential->location,
            'enabled' => $credential->enabled,
            'created_at' => $credential->created_at,
            'updated_at' => $credential->updated_at,
        ];
    }

    public function index(Request $request)
    {
        $organizationId = $this->authorizePermission(
            $request,
            'integrations.view'
        );

        $credentials = AiCredential::query()
            ->where('organization_id', $organizationId)
            ->latest()
            ->get();

        return response()->json([
            'data' => $credentials->map(
                fn ($credential) => $this->metadata($credential)
            ),
        ]);
    }

    public function store(Request $request)
    {
        $organizationId = $this->authorizePermission(
            $request,
            'integrations.manage'
        );

        $data = $request->validate([
            'provider' => [
                'required',
                Rule::in(config('ai.providers')),
            ],

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'api_key' => [
                'required',
                'string',
                'min:10',
                'max:1024',
                'regex:/^[\x21-\x7E]+$/',
            ],

            'location' => ProviderLocation::rules(
                $request->input('provider')
            ),
        ], ProviderLocation::messages($request->input('provider')));

        $credential = AiCredential::create([
            'organization_id' => $organizationId,

            'created_by' => $request->user()->id,

            'provider' => $data['provider'],

            'name' => $data['name'],

            'api_key' => $data['api_key'],

            'location' => $data['location'] ?? null,

            'enabled' => true,
        ]);

        return response()->json([
            'data' => $this->metadata($credential),
        ], 201);
    }

    public function rotate(
        Request $request,
        string $credential
    ) {
        $organizationId = $this->authorizePermission(
            $request,
            'integrations.manage'
        );

        abort_unless(Str::isUuid($credential), 404);

        $model = AiCredential::query()
            ->where('organization_id', $organizationId)
            ->whereKey($credential)
            ->firstOrFail();

        $data = $request->validate([
            'api_key' => [
                'required',
                'string',
                'min:10',
                'max:1024',
                'regex:/^[\x21-\x7E]+$/',
            ],
        ]);

        $model->update([
            'api_key' => $data['api_key'],
            'enabled' => true,
        ]);

        return response()->json([
            'data' => $this->metadata($model),
        ]);
    }

    public function destroy(
        Request $request,
        string $credential
    ) {
        $organizationId = $this->authorizePermission(
            $request,
            'integrations.manage'
        );

        abort_unless(Str::isUuid($credential), 404);

        $model = AiCredential::query()
            ->where('organization_id', $organizationId)
            ->whereKey($credential)
            ->firstOrFail();

        // Preserve historical usage references.
        $model->update([
            'enabled' => false,
            'api_key' => null,
        ]);

        return response()->json([
            'message' => 'Credential disconnected.',
        ]);
    }
}
