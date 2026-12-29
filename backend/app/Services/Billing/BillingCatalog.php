<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

class BillingCatalog
{
    /** Whether the provider's keys belong to a test account. */
    public static function inTestMode(string $provider): bool
    {
        return $provider === 'stripe'
            ? ! config('billing.stripe.live_mode')
            : str_starts_with(
                (string) config('billing.razorpay.key_id'),
                'rzp_test_'
            );
    }

    public function plan(string $code): object
    {
        $plan = DB::table('billing_plans')
            ->where('code', $code)
            ->first();

        abort_unless($plan, 422, 'Unknown billing plan.');

        return $plan;
    }

    public function price(string $code, string $provider): array
    {
        abort_unless(
            in_array($provider, ['stripe', 'razorpay'], true),
            422,
            'Unsupported payment provider.'
        );

        abort_unless(
            config("billing.{$provider}.enabled"),
            422,
            'Payment provider is unavailable.'
        );

        $plan = $this->plan($code);

        abort_unless(
            $plan->enabled && $code !== 'trial',
            422,
            'This plan is unavailable.'
        );

        $price = config("billing.prices.{$code}");

        abort_unless(
            is_array($price) && ! empty($price[$provider]),
            422,
            'Payment price is not configured.'
        );

        return [
            'plan_code' => $code,
            'provider' => $provider,
            'provider_price_id' => $price[$provider],
            'currency' => $price['currency'],
            'amount_minor' => $price['amount_minor'],
        ];
    }

    public function all(): array
    {
        return DB::table('billing_plans')
            ->where('enabled', true)
            ->orderBy('execution_limit')
            ->get()
            ->map(function (object $plan) {
                $price = config("billing.prices.{$plan->code}");

                $providers = [];

                foreach (['stripe', 'razorpay'] as $provider) {
                    if (
                        config("billing.{$provider}.enabled")
                        && ! empty($price[$provider])
                    ) {
                        $providers[] = $provider;
                    }
                }

                return [
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'execution_limit' => $plan->execution_limit,
                    'ai_token_limit' => $plan->ai_token_limit,
                    'ai_cost_limit_micros' => $plan->ai_cost_limit_micros,

                    'amount_minor' => $price['amount_minor'] ?? 0,
                    'currency' => $price['currency'] ?? 'INR',
                    'providers' => $providers,
                ];
            })
            ->all();
    }
}
