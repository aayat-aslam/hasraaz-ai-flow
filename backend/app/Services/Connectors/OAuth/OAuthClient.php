<?php

namespace App\Services\Connectors\OAuth;

use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorTransport;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OAuthClient
{
    public function __construct(
        private readonly ConnectorTransport $transport
    ) {}

    public function configured(string $provider): bool
    {
        $config = config(
            "connectors.providers.{$provider}"
        );

        return is_array($config)
            && ($config['auth'] ?? null) === 'oauth'
            && filled($config['client_id'] ?? null)
            && filled($config['client_secret'] ?? null);
    }

    public function configuration(string $provider): array
    {
        if (! $this->configured($provider)) {

            throw ValidationException::withMessages([
                'provider' => [
                    'OAuth provider is not configured.',
                ],
            ]);
        }

        return config(
            "connectors.providers.{$provider}"
        );
    }

    public function redirectUri(string $provider): string
    {
        $this->configuration($provider);

        return rtrim(
            config('connectors.frontend_url'),
            '/'
        ).'/integrations/oauth/callback/'.$provider;
    }

    public function authorizationUrl(
        string $provider,
        string $state,
        ?string $verifier
    ): string {
        $config = $this->configuration($provider);

        $scopes = $config['scopes'];

        if (in_array($provider, ['teams', 'powerbi'], true)) {
            $scopes[] = 'offline_access';
        }

        if ($provider === 'x') {
            $scopes[] = 'offline.access';
        }

        $parameters = [

            'client_id' => $config['client_id'],

            'response_type' => 'code',

            'redirect_uri' => $this->redirectUri($provider),

            'state' => $state,

            'scope' => implode(
                $provider === 'slack' ? ',' : ' ',
                $scopes
            ),
        ];

        if ($config['pkce']) {

            if (! $verifier) {

                throw new RuntimeException(
                    'Missing OAuth verifier.'
                );
            }

            $parameters['code_challenge'] =
                $this->base64Url(
                    hash('sha256', $verifier, true)
                );

            $parameters['code_challenge_method'] =
                'S256';
        }

        if ($config['token_host'] === 'oauth2.googleapis.com') {
            $parameters['access_type'] = 'offline';

            $parameters['prompt'] = 'consent';

            $parameters['include_granted_scopes'] = 'false';
        }

        if ($provider === 'zoho_projects') {
            $parameters['access_type'] = 'offline';
            $parameters['prompt'] = 'consent';
        }

        if (in_array($provider, ['teams', 'powerbi'], true)) {

            $parameters['response_mode'] = 'query';

            $parameters['prompt'] = 'select_account';
        }

        return $config['authorize_url']
            .'?'
            .http_build_query(
                $parameters,
                '',
                '&',
                PHP_QUERY_RFC3986
            );
    }

    public function exchange(
        string $provider,
        #[\SensitiveParameter]
        string $code,
        #[\SensitiveParameter]
        ?string $verifier
    ): array {
        $config = $this->configuration($provider);

        $fields = [

            'grant_type' => 'authorization_code',

            'code' => $code,

            'redirect_uri' => $this->redirectUri($provider),
        ];

        if ($config['pkce']) {

            $fields['code_verifier'] = $verifier;
        }

        return $this->requestTokens(
            $provider,
            $fields
        );
    }

    public function refresh(
        IntegrationConnection $connection
    ): array {
        $secrets = $connection->secrets ?? [];

        $refreshToken = $secrets['refresh_token'] ?? null;

        if (! is_string($refreshToken) || $refreshToken === '') {

            throw new RuntimeException(
                'Connection requires reauthorization.'
            );
        }

        return $this->requestTokens(

            $connection->provider,

            [
                'grant_type' => 'refresh_token',

                'refresh_token' => $refreshToken,
            ],

            $connection
        );
    }

    private function requestTokens(
        string $provider,
        #[\SensitiveParameter]
        array $fields,
        ?IntegrationConnection $existing = null
    ): array {
        $config = $this->configuration($provider);

        $headers = [];

        if (in_array($provider, ['slack', 'x', 'canva', 'quickbooks'], true)) {

            $headers[] = 'Authorization: Basic '
                .base64_encode(
                    $config['client_id']
                    .':'
                    .$config['client_secret']
                );

        } else {

            $fields['client_id'] =
                $config['client_id'];

            $fields['client_secret'] =
                $config['client_secret'];
        }

        $response = $this->transport->send(

            ConnectorRequest::form(

                $config['token_url'],

                [$config['token_host']],

                $headers,

                $fields
            )
        );

        if (! $response->successful()) {

            throw new RuntimeException(
                'OAuth token request failed.'
            );
        }

        $data = $response->json();

        if (
            isset($data['error'])
            || (
                $provider === 'slack'
                && ($data['ok'] ?? false) !== true
            )
        ) {
            throw new RuntimeException(
                'OAuth authorization was rejected.'
            );
        }

        $accessToken = $data['access_token'] ?? null;

        if (! $this->validToken($accessToken)) {

            throw new RuntimeException(
                'Invalid OAuth access token.'
            );
        }

        if (
            $provider === 'slack'
            && ($data['token_type'] ?? 'bot') !== 'bot'
        ) {
            throw new RuntimeException(
                'Slack bot authorization is required.'
            );
        }

        if (
            $provider !== 'slack'
            && strtolower(
                (string) ($data['token_type'] ?? '')
            ) !== 'bearer'
        ) {
            throw new RuntimeException(
                'Unsupported OAuth token type.'
            );
        }

        $scopes = isset($data['scope'])
        && is_string($data['scope'])
            ? preg_split(
                '/[\s,]+/',
                trim($data['scope']),
                -1,
                PREG_SPLIT_NO_EMPTY
            )
            : ($existing->scopes ?? (
                ($config['scopes_confirmed'] ?? true) ? [] : $config['scopes']
            ));

        if (in_array($provider, ['teams', 'powerbi'], true)) {

            $scopes = array_map(

                static fn (string $scope) => str_starts_with($scope, 'https://')
                    ? $scope
                    : dirname($config['scopes'][0]).'/'.$scope,

                $scopes
            );
        }

        if (
            array_diff(
                $config['scopes'],
                $scopes
            ) !== []
        ) {
            throw new RuntimeException(
                'Required OAuth permissions were not granted.'
            );
        }

        $oldRefreshToken =
            $existing?->secrets['refresh_token'] ?? null;

        $refreshToken = $data['refresh_token']
            ?? $oldRefreshToken;

        $expiresIn = filter_var(

            $data['expires_in'] ?? null,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        if (
            $provider !== 'slack'
            || isset($data['expires_in'])
        ) {
            if (
                ! $expiresIn
                || ! $this->validToken($refreshToken)
            ) {
                throw new RuntimeException(
                    'Offline OAuth access is required.'
                );
            }
        }

        if (
            $existing
            && $provider === 'slack'
            && $existing->expires_at
            && ! $this->validToken(
                $data['refresh_token'] ?? null
            )
        ) {
            throw new RuntimeException(
                'Slack rotating refresh token is missing.'
            );
        }

        $installationKey =
            $existing?->installation_key;

        if ($provider === 'slack' && ! $existing) {

            $teamId = $data['team']['id'] ?? '';

            if (
                ($data['is_enterprise_install'] ?? false)
                || ! is_string($teamId)
                || ! preg_match('/^T[A-Z0-9]+$/D', $teamId)
            ) {
                throw new RuntimeException(
                    'A workspace-level Slack installation is required.'
                );
            }

            $installationKey = 'slack:'.$teamId;
        }

        return [

            'secrets' => [

                'access_token' => $accessToken,

                'refresh_token' => $refreshToken,
            ],

            'scopes' => array_values(
                array_unique($scopes)
            ),

            'expires_at' => $expiresIn
                ? now()->addSeconds($expiresIn)
                : null,

            'installation_key' => $installationKey,
        ];
    }

    private function validToken(mixed $token): bool
    {
        return is_string($token)
            && strlen($token) >= 1
            && strlen($token) <= 16384
            && preg_match(
                '/^[\x21-\x7e]+$/D',
                $token
            ) === 1;
    }

    public function base64Url(string $value): string
    {
        return rtrim(
            strtr(
                base64_encode($value),
                '+/',
                '-_'
            ),
            '='
        );
    }
}
