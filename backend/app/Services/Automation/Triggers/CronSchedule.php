<?php

namespace App\Services\Automation\Triggers;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use Throwable;

class CronSchedule
{
    public function next(
        string $expression,
        DateTimeInterface $reference
    ): CarbonImmutable {
        $expression = trim($expression);

        if (
            strlen($expression) > 100
            || count(preg_split('/\s+/', $expression)) !== 5
            || ! preg_match('/^[0-9*,\/\-\s]+$/D', $expression)
            || ! CronExpression::isValidExpression($expression)
        ) {
            $this->invalid();
        }

        try {

            $next = (new CronExpression($expression))
                ->getNextRunDate(
                    $reference,
                    0,
                    false,
                    'UTC'
                );

            return CarbonImmutable::instance($next)->utc();

        } catch (Throwable) {

            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages([
            'cron_expression' => [
                'A valid five-field UTC cron expression is required.',
            ],
        ]);
    }
}
