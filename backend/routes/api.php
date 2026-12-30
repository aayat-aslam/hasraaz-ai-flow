<?php

use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\MonitoringController;
use App\Http\Controllers\Api\V1\AiCatalogController;
use App\Http\Controllers\Api\V1\AiCredentialController;
use App\Http\Controllers\Api\V1\AiStreamController;
use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\AssistantPromptController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AvatarController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\BillingWebhookController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\RunFileController;
use App\Http\Controllers\Api\V1\SubworkflowController;
use App\Http\Controllers\Api\V1\WorkflowController;
use App\Http\Controllers\Api\V1\WorkflowExecutionController;
use App\Http\Controllers\Api\V1\WorkflowPortabilityController;
use App\Http\Controllers\Api\V1\WorkflowTemplateController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WorkflowTriggerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Version 1
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Public routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('auth')->group(function () {

        Route::post('/register', [
            AuthController::class,
            'register',
        ])->middleware('throttle:5,1');

        Route::post('/login', [
            AuthController::class,
            'login',
        ])->middleware('throttle:5,1');

        // Outside auth:api so an expired token can still be refreshed.
        Route::post('/refresh', [
            AuthController::class,
            'refresh',
        ]);

    });

    Route::get('/avatars/{avatar}', [AvatarController::class, 'show'])
        ->where('avatar', '[A-Za-z0-9]{40}\.(jpg|png|webp)');

    // Called by other systems, which sign each request with the
    // trigger's secret instead of logging in.
    Route::post(
        '/webhooks/workflows/{triggerId}',
        WebhookController::class
    )
        ->whereUuid('triggerId')
        ->middleware('throttle:workflow-webhooks')
        ->name('workflow.webhook');

    // Called by the payment providers, which sign each request.
    Route::prefix('webhooks/billing')->group(function () {

        Route::post(
            '/stripe',
            [BillingWebhookController::class, 'stripe']
        );

        Route::post(
            '/razorpay',
            [BillingWebhookController::class, 'razorpay']
        );
    });

    /*
    |--------------------------------------------------------------------------
    | Authenticated routes
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:api')->group(function () {

        Route::prefix('auth')->group(function () {

            Route::get('/me', [AuthController::class, 'me']);

            Route::patch('/me', [AuthController::class, 'update']);

            Route::post('/me/avatar', [AvatarController::class, 'store'])
                ->middleware('throttle:10,1,avatars');

            Route::delete('/me/avatar', [AvatarController::class, 'destroy']);

            Route::post('/logout', [AuthController::class, 'logout']);

        });

        /*
        |--------------------------------------------------------------------------
        | Organization management
        |--------------------------------------------------------------------------
        */

        Route::get('/organizations', [
            OrganizationController::class,
            'index',
        ]);

        Route::post('/organizations', [
            OrganizationController::class,
            'store',
        ])->middleware('throttle:10,1,organizations');

        Route::post('/organizations/switch', [
            OrganizationController::class,
            'switch',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Organization scoped routes
        |--------------------------------------------------------------------------
        */

        Route::middleware('organization')->group(function () {

            // Each limit below has a name, so it counts on its own. Limits
            // without one share a single counter for each user.

            Route::get('/organization', [
                OrganizationController::class,
                'show',
            ])->middleware('permission:organization.view');

            Route::get('/organization/members', [
                OrganizationController::class,
                'members',
            ])->middleware('permission:members.view');

            Route::post('/organization/members', [
                OrganizationController::class,
                'addMember',
            ])->middleware('permission:members.manage');

            Route::apiResource('workflows', WorkflowController::class);

            Route::put(
                'workflows/{workflow}/draft',
                [WorkflowController::class, 'updateDraft']
            )->name('workflows.draft.update');

            Route::post(
                'workflows/{workflow}/publish',
                [WorkflowController::class, 'publish']
            )->name('workflows.publish');

            Route::get(
                'workflows/{workflow}/versions',
                [WorkflowController::class, 'versions']
            )->name('workflows.versions');

            Route::get(
                '/workflows/{workflow}/trigger',
                [WorkflowTriggerController::class, 'show']
            )->whereUuid('workflow');

            Route::put(
                '/workflows/{workflow}/trigger',
                [WorkflowTriggerController::class, 'update']
            )->whereUuid('workflow');

            Route::delete(
                '/workflows/{workflow}/trigger',
                [WorkflowTriggerController::class, 'destroy']
            )->whereUuid('workflow');

            Route::post(
                '/workflows/{workflow}/executions',
                [WorkflowExecutionController::class, 'start']
            )->middleware('throttle:30,1,workflow-runs');

            Route::post(
                '/workflows/{workflow}/files',
                [RunFileController::class, 'store']
            )->whereUuid('workflow')->middleware('throttle:30,1,run-files');

            Route::get(
                '/executions',
                [WorkflowExecutionController::class, 'index']
            );

            Route::get(
                '/executions/{execution}',
                [WorkflowExecutionController::class, 'show']
            );

            Route::get(
                '/executions/{execution}/nodes/{node}',
                [WorkflowExecutionController::class, 'node']
            );

            Route::get(
                '/executions/{execution}/audio/{file}',
                [WorkflowExecutionController::class, 'audio']
            );

            Route::post(
                '/executions/{execution}/cancel',
                [WorkflowExecutionController::class, 'cancel']
            );

            Route::prefix('ai')->group(function () {

                Route::get(
                    '/credentials',
                    [AiCredentialController::class, 'index']
                );

                Route::post(
                    '/credentials',
                    [AiCredentialController::class, 'store']
                )->middleware('throttle:10,1,ai-keys');

                Route::put(
                    '/credentials/{credential}/rotate',
                    [AiCredentialController::class, 'rotate']
                )->middleware('throttle:10,1,ai-keys');

                Route::delete(
                    '/credentials/{credential}',
                    [AiCredentialController::class, 'destroy']
                );

                Route::get(
                    '/models',
                    [AiCatalogController::class, 'models']
                );

                Route::get(
                    '/usage',
                    [AiCatalogController::class, 'usage']
                );
            });

            Route::prefix('integrations')->group(function () {

                Route::get(
                    '/catalog',
                    [IntegrationController::class, 'catalog']
                );

                Route::get(
                    '/connections',
                    [IntegrationController::class, 'index']
                );

                Route::post(
                    '/connections',
                    [IntegrationController::class, 'store']
                )->middleware('throttle:20,1,integrations');

                Route::post(
                    '/oauth/{provider}/start',
                    [IntegrationController::class, 'oauthStart']
                )
                    ->whereIn(
                        'provider',
                        ['google_sheets', 'gmail', 'google_drive', 'google_calendar', 'slack', 'teams', 'x', 'canva', 'powerbi', 'quickbooks', 'zoho_projects']
                    )
                    ->middleware('throttle:20,1,integrations');

                Route::post(
                    '/oauth/{provider}/finish',
                    [IntegrationController::class, 'oauthFinish']
                )
                    ->whereIn(
                        'provider',
                        ['google_sheets', 'gmail', 'google_drive', 'google_calendar', 'slack', 'teams', 'x', 'canva', 'powerbi', 'quickbooks', 'zoho_projects']
                    )
                    ->middleware('throttle:20,1,integrations');

                Route::delete(
                    '/connections/{connection}',
                    [IntegrationController::class, 'destroy']
                )->whereUuid('connection');
            });

            Route::get(
                '/executions/{execution}/ai-stream',
                [AiStreamController::class, 'show']
            )->middleware('throttle:20,1,ai-stream');

            Route::get(
                '/executions/{execution}/monitor',
                [MonitoringController::class, 'show']
            )->whereUuid('execution');

            Route::get(
                '/executions/{execution}/events',
                [MonitoringController::class, 'events']
            )->whereUuid('execution');

            Route::get(
                '/monitoring/dashboard',
                [MonitoringController::class, 'dashboard']
            );

            Route::prefix('billing')->group(function () {

                Route::get(
                    '/plans',
                    [BillingController::class, 'plans']
                );

                Route::get(
                    '/',
                    [BillingController::class, 'show']
                );

                Route::get(
                    '/invoices',
                    [BillingController::class, 'invoices']
                );

                Route::get(
                    '/invoices/{invoice}',
                    [BillingController::class, 'invoice']
                )->where('invoice', '[0-9]{1,18}');

                Route::post(
                    '/checkout',
                    [BillingController::class, 'checkout']
                )->middleware('throttle:5,1,billing');

                Route::post(
                    '/cancel',
                    [BillingController::class, 'cancel']
                )->middleware('throttle:5,1,billing');
            });

            Route::prefix('templates')->group(function () {

                Route::get(
                    '/',
                    [WorkflowTemplateController::class, 'index']
                );

                Route::post(
                    '/',
                    [WorkflowTemplateController::class, 'store']
                );

                Route::get(
                    '/{template}/versions',
                    [WorkflowTemplateController::class, 'history']
                )->whereUuid('template');

                Route::post(
                    '/{template}/versions',
                    [WorkflowTemplateController::class, 'createVersion']
                )->whereUuid('template');

                Route::get(
                    '/{template}/versions/{version}',
                    [WorkflowTemplateController::class, 'show']
                )->whereUuid(['template', 'version']);

                Route::post(
                    '/{template}/versions/{version}/install',
                    [WorkflowTemplateController::class, 'install']
                )
                    ->whereUuid(['template', 'version'])
                    ->middleware('throttle:30,1');

                Route::get(
                    '/{template}/shares',
                    [WorkflowTemplateController::class, 'shares']
                )->whereUuid('template');

                Route::post(
                    '/{template}/shares',
                    [WorkflowTemplateController::class, 'share']
                )->whereUuid('template');

                Route::delete(
                    '/{template}/shares/{recipient}',
                    [WorkflowTemplateController::class, 'revoke']
                )->whereUuid(['template', 'recipient']);

                Route::post(
                    '/{template}/unlist',
                    [WorkflowTemplateController::class, 'unlist']
                )->whereUuid('template');

                Route::delete(
                    '/{template}',
                    [WorkflowTemplateController::class, 'archive']
                )->whereUuid('template');
            });

            Route::post(
                '/workflows/import',
                [WorkflowPortabilityController::class, 'import']
            )->middleware('throttle:20,1');

            Route::get(
                '/workflows/{workflow}/export',
                [WorkflowPortabilityController::class, 'export']
            )->whereUuid('workflow');

            Route::get(
                '/subworkflows',
                [SubworkflowController::class, 'index']
            );

            Route::prefix('assistant')->group(function () {

                Route::get(
                    '/options',
                    [AssistantController::class, 'options']
                );

                Route::get(
                    '/workflows',
                    [AssistantController::class, 'workflows']
                );

                Route::get(
                    '/usage',
                    [AssistantController::class, 'usage']
                );

                Route::get(
                    '/generations',
                    [AssistantController::class, 'index']
                );

                Route::post(
                    '/generations',
                    [AssistantController::class, 'store']
                )->middleware('throttle:10,1,assistant');

                Route::get(
                    '/generations/{generation}',
                    [AssistantController::class, 'show']
                )->whereUuid('generation');

                Route::post(
                    '/generations/{generation}/apply',
                    [AssistantController::class, 'apply']
                )->whereUuid('generation');

                Route::get(
                    '/prompts',
                    [AssistantPromptController::class, 'index']
                );

                Route::post(
                    '/prompts',
                    [AssistantPromptController::class, 'store']
                );

                Route::get(
                    '/prompts/{prompt}/versions',
                    [AssistantPromptController::class, 'history']
                )->whereUuid('prompt');

                Route::post(
                    '/prompts/{prompt}/versions',
                    [AssistantPromptController::class, 'version']
                )->whereUuid('prompt');

                Route::delete(
                    '/prompts/{prompt}',
                    [AssistantPromptController::class, 'archive']
                )->whereUuid('prompt');
            });

        });

    });

});
