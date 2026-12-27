<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\WorkflowController;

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
            'register'
        ])->middleware('throttle:5,1');

        Route::post('/login', [
            AuthController::class,
            'login'
        ])->middleware('throttle:5,1');

        // Outside auth:api so an expired token can still be refreshed.
        Route::post('/refresh', [
            AuthController::class,
            'refresh'
        ]);

    });

    /*
    |--------------------------------------------------------------------------
    | Authenticated routes
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:api')->group(function () {

        Route::prefix('auth')->group(function () {

            Route::get('/me', [AuthController::class, 'me']);

            Route::post('/logout', [AuthController::class, 'logout']);

        });

        /*
        |--------------------------------------------------------------------------
        | Organization management
        |--------------------------------------------------------------------------
        */

        Route::get('/organizations', [
            OrganizationController::class,
            'index'
        ]);

        Route::post('/organizations', [
            OrganizationController::class,
            'store'
        ]);

        Route::post('/organizations/switch', [
            OrganizationController::class,
            'switch'
        ]);

        /*
        |--------------------------------------------------------------------------
        | Organization scoped routes
        |--------------------------------------------------------------------------
        */

        Route::middleware('organization')->group(function () {

            Route::get('/organization', [
                OrganizationController::class,
                'show'
            ])->middleware('permission:organization.view');

            Route::get('/organization/members', [
                OrganizationController::class,
                'members'
            ])->middleware('permission:members.view');

            Route::post('/organization/members', [
                OrganizationController::class,
                'addMember'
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

        });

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

    });

});
