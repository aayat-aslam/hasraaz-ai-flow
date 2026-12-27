<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\AiCall;
use Illuminate\Support\Facades\DB;

Schedule::command('workflow:dispatch')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);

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
