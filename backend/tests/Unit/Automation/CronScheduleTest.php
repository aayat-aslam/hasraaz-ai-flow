<?php

namespace Tests\Unit\Automation;

use App\Services\Automation\Triggers\CronSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CronScheduleTest extends TestCase
{
    public function test_next_five_minute_occurrence(): void
    {
        $reference = CarbonImmutable::parse(
            '2026-12-28 10:01:00',
            'UTC'
        );

        $next = (new CronSchedule())->next(
            '*/5 * * * *',
            $reference
        );

        $this->assertSame(

            '2026-12-28 10:05:00',

            $next->format('Y-m-d H:i:s')
        );
    }

    public function test_invalid_cron_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        (new CronSchedule())->next(
            'invalid',
            CarbonImmutable::now('UTC')
        );
    }
}
