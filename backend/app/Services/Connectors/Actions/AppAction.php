<?php

namespace App\Services\Connectors\Actions;

use App\Contracts\Connectors\ConnectorActionInterface;
use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * What the actions of most apps have in common.
 */
abstract class AppAction implements ConnectorActionInterface
{
    /**
     * The label of each action.
     */
    public const ACTIONS = [];

    /**
     * What the user pastes to connect an app without a sign-in, and what each
     * part has to look like. None of them allows a character that could
     * change a URL or a header.
     */
    public const SECRETS = [
        'telegram' => ['token' => '/^[0-9]{5,20}:[A-Za-z0-9_-]{20,100}$/D'],
        'whatsapp' => ['phone_number_id' => self::NUMBER, 'token' => self::TOKEN],
        'facebook' => ['page_id' => self::NUMBER, 'token' => self::TOKEN],
        'instagram' => ['account_id' => self::NUMBER, 'token' => self::TOKEN],
        'linkedin' => ['token' => self::TOKEN],
        'twilio' => [
            'account_sid' => '/^AC[0-9a-f]{32}$/Di',
            'auth_token' => self::TOKEN,
        ],
        'notion' => ['token' => self::TOKEN],
        'jira' => [
            'site' => '/^[a-z0-9][a-z0-9-]{0,61}\.atlassian\.net$/D',
            'email' => '/^[^\s:@]{1,64}@[A-Za-z0-9.-]{3,190}$/D',
            'token' => '/^[A-Za-z0-9._=+\/-]{20,1000}$/D',
        ],
        'github' => ['token' => self::TOKEN],
        'airtable' => ['token' => self::TOKEN],
        'hubspot' => ['token' => self::TOKEN],
        'trello' => [
            'api_key' => '/^[A-Za-z0-9]{20,100}$/D',
            'token' => self::TOKEN,
        ],
        'figma' => ['token' => self::TOKEN],
        'salesforce' => [
            'site' => '/^[a-z0-9][a-z0-9-]{0,61}(\.(sandbox|develop|scratch|trailblaze))?\.my\.salesforce\.com$/D',
            'client_id' => self::TOKEN,
            'client_secret' => self::TOKEN,
        ],
        'zendesk' => [
            'site' => '/^[a-z0-9][a-z0-9-]{0,61}\.zendesk\.com$/D',
            'client_id' => '/^[A-Za-z0-9._-]{1,255}$/D',
            'client_secret' => self::TOKEN,
        ],
        'zoho_cliq' => [
            'site' => '/^cliq\.(zoho\.(com|eu|in|com\.au|com\.cn|jp|sa|uk)|zohocloud\.ca)$/D',
            'token' => self::TOKEN,
        ],
        'autocad' => [
            'client_id' => self::TOKEN,
            'client_secret' => '/^[A-Za-z0-9._-]{10,1000}$/D',
        ],
        'sap' => [
            'site' => '/^[a-z0-9][a-z0-9-]{0,61}(\.[a-z0-9][a-z0-9-]{0,61}){0,3}\.s4hana\.(cloud\.sap|ondemand\.com)$/D',
            'username' => self::USERNAME,
            'password' => self::PASSWORD,
        ],
        'tally' => [
            'url' => '~^https://[A-Za-z0-9.-]{3,250}(/[A-Za-z0-9._/-]{0,200})?$~D',
            'company' => '/^[^\x00-\x1f]{1,200}$/Du',
            'username' => self::USERNAME,
            'password' => self::PASSWORD,
        ],
    ];

    /**
     * What is added to a site that is given by its name alone.
     */
    public const SITES = [
        'jira' => '.atlassian.net',
        'salesforce' => '.my.salesforce.com',
        'zendesk' => '.zendesk.com',
    ];

    /**
     * How a part is called when it is not valid.
     */
    public const SECRET_NAMES = [
        'token' => 'token',
        'api_key' => 'API key',
        'phone_number_id' => 'phone number ID',
        'page_id' => 'Page ID',
        'account_id' => 'account ID',
        'account_sid' => 'Account SID',
        'auth_token' => 'Auth Token',
        'site' => 'site address',
        'email' => 'email address',
        'client_id' => 'client ID',
        'client_secret' => 'client secret',
        'username' => 'user name',
        'password' => 'password',
        'url' => 'address',
        'company' => 'company name',
    ];

    protected const PHONE = '/^\+[1-9][0-9]{6,14}$/D';

    private const TOKEN = '/^[A-Za-z0-9._-]{20,1000}$/D';

    private const USERNAME = '/^[\x21-\x39\x3b-\x7e]{1,255}$/D';

    private const PASSWORD = '/^[\x20-\x7e]{1,255}$/D';

    private const NUMBER = '/^[0-9]{5,30}$/D';

    public function __construct(
        protected readonly string $action
    ) {
        if (! array_key_exists($action, static::ACTIONS)) {
            throw new RuntimeException('Unknown connector action.');
        }
    }

    public function key(): string
    {
        return $this->action;
    }

    public function provider(): string
    {
        return explode('.', $this->action)[0];
    }

    public function label(): string
    {
        return static::ACTIONS[$this->action];
    }

    public function prepare(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        return $this->request(
            $this->secrets($connection) + ($connection->settings ?? []),
            $parameters,
            is_array($input) ? $input : []
        );
    }

    abstract protected function request(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest;

    protected function secrets(IntegrationConnection $connection): array
    {
        if (
            $connection->provider !== $this->provider()
            || $connection->status !== 'active'
        ) {
            throw new RuntimeException('Connector connection is unavailable.');
        }

        $secrets = $connection->secrets ?? [];

        // An app with a sign-in has an access token instead.
        $patterns = self::SECRETS[$this->provider()]
            ?? ['access_token' => '/^[\x21-\x7e]+$/D'];

        foreach ($patterns as $name => $pattern) {
            if (
                ! is_string($secrets[$name] ?? null)
                || ! preg_match($pattern, $secrets[$name])
            ) {
                throw new RuntimeException('Invalid connector credential.');
            }
        }

        return $secrets;
    }

    protected function bearer(
        #[\SensitiveParameter]
        array $secrets
    ): string {
        return 'Authorization: Bearer '.($secrets['token'] ?? $secrets['access_token']);
    }

    protected function basic(
        string $name,
        #[\SensitiveParameter]
        string $password
    ): string {
        return 'Authorization: Basic '.base64_encode("{$name}:{$password}");
    }

    protected function validated(array $input, array $rules): array
    {
        return Validator::make($input, $rules)->validate();
    }

    protected function required(mixed $value): string|int
    {
        if ((! is_string($value) || $value === '') && ! is_int($value)) {
            throw new RuntimeException('Connector confirmation is incomplete.');
        }

        return $value;
    }
}
