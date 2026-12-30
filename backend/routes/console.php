<?php

use App\Models\AiCall;
use App\Models\ConnectorCall;
use App\Models\HttpNodeCall;
use App\Models\OAuthAttempt;
use App\Services\Execution\RunFiles;
use App\Services\Monitoring\OperationalMetrics;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('workflow:dispatch')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);

Schedule::command('monitoring:dispatch-events')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);

Schedule::command('workflow:dispatch-scheduled')
    ->everyMinute()
    ->withoutOverlapping(5);

// The numbers behind the graphs in Horizon.
Schedule::command('horizon:snapshot')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

// Lets monitoring:health notice when the scheduler stops.
Schedule::call(function () {
    Cache::put(
        OperationalMetrics::HEARTBEAT,
        now()->timestamp,
        180
    );
})
    ->name('monitoring:scheduler-heartbeat')
    ->everyMinute();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    AiCall::query()
        ->where('status', 'started')
        ->where('updated_at', '<=', now()->subMinutes(2))
        ->update(
            [
                'status' => 'unknown',
                'error_code' => 'interrupted_provider_request',
                'updated_at' => now(),
            ]
        );
})
    ->name('ai-reconcile-interrupted-requests')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(function () {
    DB::table('ai_rate_windows')
        ->where(
            'bucket',
            '<',
            now()->subDay()
        )
        ->delete();
})
    ->name('ai-clean-rate-windows')
    ->daily();

Schedule::call(function () {

    HttpNodeCall::query()

        ->where('status', 'started')

        ->where(
            'created_at',
            '<=',
            now()->subMinutes(2)
        )

        ->update([

            'status' => 'unknown',

            'error_code' => 'abandoned_external_request',

            'finished_at' => now(),

            'updated_at' => now(),
        ]);

})
    ->name('workflow:http-reconcile')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(function () {

    OAuthAttempt::query()

        ->where(
            'expires_at',
            '<=',
            now()
        )

        ->delete();

})
    ->name('connectors:cleanup-oauth')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::call(function () {

    ConnectorCall::query()

        ->where('status', 'started')

        ->where(
            'created_at',
            '<=',
            now()->subMinutes(2)
        )

        ->update([

            'status' => 'unknown',

            'error_code' => 'abandoned_connector_request',

            'finished_at' => now(),

            'updated_at' => now(),
        ]);

})
    ->name('connectors:reconcile')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::call(fn () => RunFiles::deleteOld())
    ->name('workflow:delete-old-files')
    ->daily();

Schedule::command('billing:dispatch')
    ->everyFifteenSeconds()
    ->withoutOverlapping(1);

Schedule::command('assistant:dispatch')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);
