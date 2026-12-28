<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Workflow;
use App\Policies\WorkflowPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            \App\Services\Connectors\ConnectorRegistry::class
        );

        $this->app->singleton(
            \App\Services\Execution\NodeRegistry::class,

            function ($app) {
                $registry = new
                \App\Services\Execution\NodeRegistry();

                $registry->register(
                    'ai',

                    $app->make(
                        \App\Services\Execution\Nodes\AiNodeRunner::class
                    )
                );

                $automationRunner = $app->make(
                    \App\Services\Automation\AutomationNodeRunner::class
                );

                foreach ([
                    'condition',
                    'switch',
                    'loop',
                    'merge',
                    'filter',
                    'delay',
                ] as $type) {
                    $registry->register(
                        $type,
                        $automationRunner
                    );
                }

                $registry->register(
                    'http',

                    $app->make(
                        \App\Services\Automation\Http\HttpRequestRunner::class
                    )
                );

                $registry->register(
                    'connector',

                    $app->make(
                        \App\Services\Connectors\ConnectorNodeRunner::class
                    )
                );

                return $registry;
            }
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Workflow::class, WorkflowPolicy::class);
        RateLimiter::for('workflow-webhooks', function (Request $request) {

            return [

                Limit::perMinute(60)->by(
                    'webhook-ip:' . $request->ip()
                ),

                Limit::perMinute(120)->by(
                    'webhook-trigger:' .
                    $request->route('triggerId')
                ),
            ];
        });
    }
}
