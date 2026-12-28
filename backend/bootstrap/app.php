<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // POST /api/v1/broadcasting/auth, with the same login and organization
    // header as the rest of the API.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        [
            'prefix' => 'api/v1',
            'middleware' => ['api', 'auth:api', 'organization'],
        ]
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'organization' => ResolveOrganization::class,
            'permission' => CheckPermission::class,
        ]);

        // Workflow input must reach the workflow exactly as it was sent.
        $keepsInput = fn (Request $request) => $request->is(
            'api/v1/workflows/*/executions'
        );

        $middleware->trimStrings(except: [$keepsInput]);
        $middleware->convertEmptyStringsToNull(except: [$keepsInput]);

        // API guests get a 401 instead of a redirect to a login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*')
                ? null
                : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->expectsJson()
        );
    })->create();
