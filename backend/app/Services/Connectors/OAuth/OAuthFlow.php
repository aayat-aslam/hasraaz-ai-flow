<?php

namespace App\Services\Connectors\OAuth;

use App\Models\IntegrationConnection;
use App\Models\OAuthAttempt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class OAuthFlow
{
    public function __construct(
        private readonly OAuthClient $client
    ) {}

    public function start(
        User $user,
        string $organizationId,
        string $provider,
        string $name
    ): array {
        $this->authorize(
            $user,
            $organizationId
        );

        $config = $this->client
            ->configuration($provider);

        $state = bin2hex(random_bytes(32));

        $proof = bin2hex(random_bytes(32));

        $verifier = $config['pkce']
            ? $this->client->base64Url(
                random_bytes(48)
            )
            : null;

        OAuthAttempt::create([

            'organization_id' => $organizationId,

            'user_id' => $user->id,

            'provider' => $provider,

            'connection_name' => $name,

            'state_hash' => hash('sha256', $state),

            'proof_hash' => hash('sha256', $proof),

            'code_verifier' => $verifier,

            'expires_at' => now()->addMinutes(
                config('connectors.oauth_attempt_minutes')
            ),
        ]);

        return [

            'authorization_url' => $this->client->authorizationUrl(
                $provider,
                $state,
                $verifier
            ),

            'state' => $state,

            'browser_proof' => $proof,
        ];
    }

    public function finish(
        User $user,
        string $organizationId,
        string $provider,
        #[\SensitiveParameter]
        string $state,
        #[\SensitiveParameter]
        string $proof,
        #[\SensitiveParameter]
        string $code,
        ?string $realmId = null
    ): IntegrationConnection {
        $this->authorize(
            $user,
            $organizationId
        );

        // QuickBooks names the chosen company in the address it returns to.
        if ($provider === 'quickbooks' && ! $realmId) {
            throw ValidationException::withMessages([
                'realm_id' => ['QuickBooks did not say which company to use. Start a new connection.'],
            ]);
        }

        $attemptData = DB::transaction(function () use (
            $user,
            $organizationId,
            $provider,
            $state,
            $proof
        ) {

            $attempt = OAuthAttempt::query()

                ->where(
                    'organization_id',
                    $organizationId
                )

                ->where('user_id', $user->id)

                ->where('provider', $provider)

                ->where(
                    'state_hash',
                    hash('sha256', $state)
                )

                ->lockForUpdate()

                ->first();

            if (
                ! $attempt
                || $attempt->consumed_at
                || ! $attempt->expires_at->isFuture()
                || ! hash_equals(
                    $attempt->proof_hash,
                    hash('sha256', $proof)
                )
            ) {
                throw ValidationException::withMessages([
                    'state' => [
                        'OAuth attempt is invalid or expired.',
                    ],
                ]);
            }

            $result = [

                'name' => $attempt->connection_name,

                'verifier' => $attempt->code_verifier,
            ];

            // Consume before exchanging the authorization code.
            $attempt->update([

                'consumed_at' => now(),

                'code_verifier' => null,
            ]);

            return $result;
        });

        try {

            $tokens = $this->client->exchange(

                $provider,

                $code,

                $attemptData['verifier']
            );

        } catch (Throwable) {

            throw ValidationException::withMessages([
                'provider' => [
                    'Authorization failed. Start a new connection.',
                ],
            ]);
        }

        // Recheck current membership and permission.
        $this->authorize(
            $user->fresh(),
            $organizationId
        );

        try {

            return DB::transaction(
                fn () => $this->reconnect(
                    $organizationId,
                    $provider,
                    $attemptData['name'],
                    $tokens
                ) ?? IntegrationConnection::create([

                    'organization_id' => $organizationId,

                    'created_by' => $user->id,

                    'provider' => $provider,

                    'name' => $attemptData['name'],

                    'status' => 'active',

                    'settings' => $provider === 'quickbooks'
                        ? ['realm_id' => $realmId]
                        : [],

                    'credential_version' => 1,

                    ...$tokens,
                ])
            );

        } catch (UniqueConstraintViolationException) {

            throw ValidationException::withMessages([
                'provider' => [
                    'This provider installation is already connected.',
                ],
            ]);

        } catch (QueryException) {

            // Do not expose database errors containing credentials.
            throw new \RuntimeException(
                'Unable to store integration connection.'
            );
        }
    }

    /**
     * Renew an expired connection to the same installation, so workflows
     * that use it keep working.
     */
    private function reconnect(
        string $organizationId,
        string $provider,
        string $name,
        #[\SensitiveParameter]
        array $tokens
    ): ?IntegrationConnection {
        if (! $tokens['installation_key']) {

            return null;
        }

        $connection = IntegrationConnection::query()

            ->where(
                'organization_id',
                $organizationId
            )

            ->where('provider', $provider)

            ->where(
                'installation_key',
                $tokens['installation_key']
            )

            ->where('status', 'reconnect_required')

            ->lockForUpdate()

            ->first();

        $connection?->update([

            'name' => $name,

            'status' => 'active',

            'credential_version' => $connection->credential_version + 1,

            ...$tokens,
        ]);

        return $connection;
    }

    private function authorize(
        ?User $user,
        string $organizationId
    ): void {
        abort_unless(

            $user && $user->hasPermission(
                'integrations.manage',
                $organizationId
            ),

            403
        );
    }
}
