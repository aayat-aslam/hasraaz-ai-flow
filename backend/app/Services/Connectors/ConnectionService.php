<?php

namespace App\Services\Connectors;

use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Models\User;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Actions\AppAction;
use App\Services\Connectors\OAuth\OAuthClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ConnectionService
{
    public function __construct(
        private readonly OAuthClient $oauth,
        private readonly UrlPolicy $urlPolicy
    ) {}

    public function createManual(
        User $user,
        string $organizationId,
        string $provider,
        string $name,
        #[\SensitiveParameter]
        array $configuration
    ): IntegrationConnection {
        abort_unless(

            $user->hasPermission(
                'integrations.manage',
                $organizationId
            ),

            403
        );

        $attributes = match (true) {

            isset(AppAction::SECRETS[$provider]) => $this->tokenConfiguration(
                $provider,
                $configuration
            ),

            $provider === 'http' => $this->httpConfiguration(
                $configuration
            ),

            $provider === 'discord' => $this->discordConfiguration(
                $configuration
            ),

            default => throw ValidationException::withMessages([
                'provider' => [
                    'Unsupported manual connection.',
                ],
            ]),
        };

        return IntegrationConnection::create([

            'organization_id' => $organizationId,

            'created_by' => $user->id,

            'provider' => $provider,

            'name' => $name,

            'status' => 'active',

            'scopes' => [],

            'credential_version' => 1,

            ...$attributes,
        ]);
    }

    /**
     * Services that are connected with a form instead of a sign-in.
     */
    public function manualProviders(): array
    {
        return array_keys(array_filter(
            config('connectors.providers', []),
            fn (array $provider) => $provider['auth'] !== 'oauth'
        ));
    }

    private function tokenConfiguration(
        string $provider,
        #[\SensitiveParameter]
        array $configuration
    ): array {
        $service = config("connectors.providers.{$provider}.name");
        $secrets = [];

        foreach (AppAction::SECRETS[$provider] as $name => $pattern) {
            $value = $configuration[$name] ?? null;

            // Copying a token easily takes a space along.
            $value = is_string($value) ? trim($value) : '';

            if ($name === 'site') {
                // Also takes the whole address, or only the name.
                $value = preg_replace('~^https://|/.*$~', '', strtolower($value));
                $value .= str_contains($value, '.') ? '' : (AppAction::SITES[$provider] ?? '');
            }

            if (! preg_match($pattern, $value)) {
                $label = AppAction::SECRET_NAMES[$name];

                throw ValidationException::withMessages([
                    $name => ["This is not a valid {$service} {$label}."],
                ]);
            }

            $secrets[$name] = $value;

            if ($name === 'url') {
                try {
                    $this->urlPolicy->host($value);
                } catch (ValidationException) {
                    throw ValidationException::withMessages([
                        'url' => ['The server administrator has to allow this host first.'],
                    ]);
                }
            }
        }

        return [
            'settings' => [],
            'secrets' => $secrets,
        ];
    }

    private function httpConfiguration(
        #[\SensitiveParameter]
        array $configuration
    ): array {
        $data = Validator::make(

            $configuration,

            [

                'url' => [
                    'required',
                    'string',
                    'max:2048',
                ],

                'method' => [
                    'required',
                    'in:GET,POST,PUT,PATCH,DELETE',
                ],

                'auth_type' => [
                    'required',
                    'in:bearer,basic,api_key',
                ],

                'token' => [
                    'required_unless:auth_type,basic',
                    'nullable',
                    'string',
                    'max:4096',
                ],

                'username' => [
                    'required_if:auth_type,basic',
                    'nullable',
                    'string',
                    'max:255',
                ],

                'password' => [
                    'required_if:auth_type,basic',
                    'nullable',
                    'string',
                    'max:4096',
                ],
            ]

        )->validate();

        $url = $data['url'];

        // Must satisfy the original platform host allowlist.
        $this->urlPolicy->host($url);

        // Prevent query-string secrets and dynamic destinations.
        if (parse_url($url, PHP_URL_QUERY) !== null) {

            throw ValidationException::withMessages([
                'url' => [
                    'Credential-bound URLs cannot contain a query string.',
                ],
            ]);
        }

        $secrets = match ($data['auth_type']) {

            'basic' => [

                'username' => $data['username'],

                'password' => $data['password'],
            ],

            default => [

                'token' => $data['token'],
            ],
        };

        foreach ($secrets as $secret) {

            if (
                ! is_string($secret)
                || ! preg_match(
                    '/^[\x20-\x7e]+$/D',
                    $secret
                )
            ) {
                throw ValidationException::withMessages([
                    'configuration' => [
                        'Invalid credential characters.',
                    ],
                ]);
            }
        }

        if (
            $data['auth_type'] === 'basic'
            && str_contains(
                $secrets['username'],
                ':'
            )
        ) {
            throw ValidationException::withMessages([
                'configuration' => [
                    'Basic-auth username cannot contain a colon.',
                ],
            ]);
        }

        return [

            'settings' => [

                'url' => $url,

                'method' => $data['method'],

                'auth_type' => $data['auth_type'],
            ],

            'secrets' => $secrets,
        ];
    }

    private function discordConfiguration(
        #[\SensitiveParameter]
        array $configuration
    ): array {
        $url = $configuration['webhook_url'] ?? '';

        if (
            ! is_string($url)
            || strlen($url) > 2048
            || ! preg_match(

                '~\Ahttps://discord\.com/api/(?:v10/)?webhooks/([0-9]{16,22})/([A-Za-z0-9._-]{20,200})\z~D',

                $url,

                $matches
            )
        ) {
            throw ValidationException::withMessages([
                'webhook_url' => [
                    'A valid Discord webhook URL is required.',
                ],
            ]);
        }

        return [

            'settings' => [

                'webhook_id' => $matches[1],
            ],

            'secrets' => [

                'webhook_token' => $matches[2],
            ],
        ];
    }

    public function ready(
        string $connectionId,
        string $organizationId
    ): IntegrationConnection {
        $connection = DB::transaction(function () use (
            $connectionId,
            $organizationId
        ) {

            $model = IntegrationConnection::query()

                ->where(
                    'organization_id',
                    $organizationId
                )

                ->whereKey($connectionId)

                ->lockForUpdate()

                ->firstOrFail();

            if (
                $model->status !== 'active'
                || ! $model->secrets
            ) {
                return null;
            }

            if (
                ! $model->expires_at
                || $model->expires_at->gt(
                    now()->addSeconds(
                        config(
                            'connectors.refresh_buffer_seconds'
                        )
                    )
                )
            ) {
                return $model;
            }

            try {

                $tokens = $this->oauth->refresh($model);

            } catch (Throwable) {

                // A rotating refresh token may have been consumed.
                // Require reauthorization rather than retry blindly.
                $model->update([

                    'status' => 'reconnect_required',

                    'secrets' => null,

                    'expires_at' => null,

                    'credential_version' => $model->credential_version + 1,
                ]);

                return null;
            }

            $model->update([

                ...$tokens,

                'credential_version' => $model->credential_version + 1,
            ]);

            return $model;
        });

        if (! $connection) {

            throw new NodeFailedException(
                'The connection needs to be connected again.'
            );
        }

        return $connection;
    }

    public function disconnect(
        User $user,
        string $organizationId,
        string $connectionId
    ): void {
        abort_unless(

            $user->hasPermission(
                'integrations.manage',
                $organizationId
            ),

            403
        );

        DB::transaction(function () use (
            $organizationId,
            $connectionId
        ) {

            $connection = IntegrationConnection::query()

                ->where(
                    'organization_id',
                    $organizationId
                )

                ->whereKey($connectionId)

                ->lockForUpdate()

                ->firstOrFail();

            $connection->update([

                'status' => 'disconnected',

                'secrets' => null,

                'expires_at' => null,

                'installation_key' => null,

                'credential_version' => $connection->credential_version + 1,
            ]);
        });
    }
}
