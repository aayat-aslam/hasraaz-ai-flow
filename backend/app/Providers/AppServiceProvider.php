<?php

namespace App\Providers;

use App\Contracts\Assistant\AssistantProvider;
use App\Models\Workflow;
use App\Policies\OrganizationBillingPolicy;
use App\Policies\WorkflowPolicy;
use App\Policies\WorkflowTemplatePolicy;
use App\Services\Assistant\AssistantProviderAdapter;
use App\Services\Automation\AutomationNodeRunner;
use App\Services\Automation\Http\HttpRequestRunner;
use App\Services\Connectors\ConnectorNodeRunner;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Execution\NodeRegistry;
use App\Services\Execution\Nodes\AiNodeRunner;
use App\Services\Execution\Runners\SubflowBoundaryRunner;
use App\Services\Monitoring\OperationalIncidents;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            AssistantProvider::class,
            AssistantProviderAdapter::class
        );

        $this->app->singleton(
            ConnectorRegistry::class
        );

        $this->app->singleton(
            NodeRegistry::class,

            function ($app) {
                $registry = new NodeRegistry;

                $registry->register(
                    'ai',

                    $app->make(
                        AiNodeRunner::class
                    )
                );

                $automationRunner = $app->make(
                    AutomationNodeRunner::class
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
                        HttpRequestRunner::class
                    )
                );

                $registry->register(
                    'connector',

                    $app->make(
                        ConnectorNodeRunner::class
                    )
                );

                $registry->register(
                    'subflow_boundary',
                    app(SubflowBoundaryRunner::class)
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
                    'webhook-ip:'.$request->ip()
                ),

                Limit::perMinute(120)->by(
                    'webhook-trigger:'.
                    $request->route('triggerId')
                ),
            ];
        });

        // If this can't be saved either, the job must still end as failed.
        Queue::failing(fn (JobFailed $event) => rescue(function () use ($event) {
            $queue = $event->job->getQueue() ?? 'default';

            // The message of an exception can contain a secret.
            app(OperationalIncidents::class)->record(
                'queue_failed',
                sprintf(
                    '%s failed on the queue "%s" (%s).',
                    class_basename($event->job->resolveName()),
                    $queue,
                    class_basename($event->exception)
                ),
                source: $queue
            );
        }));

        Gate::define(
            'billing.view',
            [OrganizationBillingPolicy::class, 'view']
        );

        Gate::define(
            'billing.manage',
            [OrganizationBillingPolicy::class, 'manage']
        );

        Gate::define(
            'templates.browse',
            [WorkflowTemplatePolicy::class, 'browse']
        );

        Gate::define(
            'templates.create',
            [WorkflowTemplatePolicy::class, 'create']
        );

        Gate::define(
            'templates.update',
            [WorkflowTemplatePolicy::class, 'update']
        );

        Gate::define(
            'templates.share',
            [WorkflowTemplatePolicy::class, 'share']
        );

        Gate::define(
            'templates.archive',
            [WorkflowTemplatePolicy::class, 'archive']
        );
    }
}
