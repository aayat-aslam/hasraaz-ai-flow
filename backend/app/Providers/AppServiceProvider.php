<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Workflow;
use App\Policies\WorkflowPolicy;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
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
    }
}
