<?php

namespace App\Services\Connectors;

use App\Contracts\Connectors\ConnectorActionInterface;
use App\Services\Connectors\Actions\BuiltInAction;
use App\Services\Connectors\Actions\BusinessAppAction;
use App\Services\Connectors\Actions\ClientAppAction;
use App\Services\Connectors\Actions\GoogleAppAction;
use App\Services\Connectors\Actions\SocialAppAction;
use App\Services\Connectors\Actions\TallyAction;
use App\Services\Connectors\Actions\TokenAppAction;
use App\Services\Connectors\OAuth\OAuthClient;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ConnectorRegistry
{
    private array $actions = [];

    public function __construct()
    {
        foreach (
            array_keys(BuiltInAction::ACTIONS) as $action
        ) {
            $this->register(
                new BuiltInAction($action)
            );
        }

        foreach ([
            BusinessAppAction::class,
            ClientAppAction::class,
            GoogleAppAction::class,
            SocialAppAction::class,
            TallyAction::class,
            TokenAppAction::class,
        ] as $class) {
            foreach (array_keys($class::ACTIONS) as $action) {
                $this->register(new $class($action));
            }
        }
    }

    public function register(
        ConnectorActionInterface $action
    ): void {
        if (isset(
            $this->actions[$action->key()]
        )) {
            throw new \LogicException(
                'Connector action already registered.'
            );
        }

        $this->actions[$action->key()] =
            $action;
    }

    public function resolve(
        string $key
    ): ConnectorActionInterface {
        if (! isset($this->actions[$key])) {

            throw ValidationException::withMessages([
                'definition' => [
                    'Unknown connector action.',
                ],
            ]);
        }

        return $this->actions[$key];
    }

    public function validateParameters(
        ConnectorActionInterface $action,
        array $parameters
    ): array {
        if (
            array_diff(
                array_keys($parameters),
                array_keys($action->rules())
            ) !== []
        ) {
            throw ValidationException::withMessages([
                'definition' => [
                    'Unsupported connector parameters.',
                ],
            ]);
        }

        return Validator::make(

            $parameters,

            $action->rules()

        )->validate();
    }

    public function catalog(): array
    {
        $providers = [];

        foreach (
            config('connectors.providers', []) as $id => $provider
        ) {
            $providers[] = [

                'id' => $id,

                'name' => $provider['name'],

                'auth' => $provider['auth'],

                'available' => $provider['auth'] !== 'oauth'
                    || app(OAuthClient::class)
                        ->configured($id),
            ];
        }

        $actions = [];

        foreach ($this->actions as $action) {

            $actions[] = [

                'id' => $action->key(),

                'provider' => $action->provider(),

                'label' => $action->label(),

                'example' => (object) $action->example(),
            ];
        }

        return [

            'providers' => $providers,

            'actions' => $actions,
        ];
    }
}
