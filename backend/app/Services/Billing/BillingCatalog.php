<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

final class BillingCatalog
{
    /** Whether the provider's keys belong to a test account. */
    public static function inTestMode(string $provider): bool
    {
        return str_contains(
            (string) config(
                $provider === 'stripe'
                    ? 'billing.stripe.secret'
                    : 'billing.razorpay.key_id'
            ),
            '_test_'
        );
    }

    public function plan(string $code): object
    {
        $plan = DB::table('billing_plans')
            ->where('code', $code)
            ->first();

        abort_unless($plan, 404, 'Billing plan not found.');

        return $plan;
    }

    public function price(
        string $plan,
        string $provider
    ): array {
        abort_unless(
            in_array($provider, ['stripe', 'razorpay'], true),
            422,
            'Unsupported payment provider.'
        );

        $definition = $this->plan($plan);

        abort_unless(
            $definition->enabled && $plan !== 'trial',
            422,
            'Plan unavailable.'
        );

        $price = config("billing.prices.{$plan}.{$provider}");

        abort_unless(
            is_array($price)
                && ! empty($price['external_id'])
                && $price['amount_minor'] > 0,
            422,
            'This payment option is not configured.'
        );

        return $price;
    }

    public function all(): array
    {
        return DB::table('billing_plans')
            ->where('enabled', true)
            ->orderBy('execution_limit')
            ->get()
            ->map(function (object $plan): array {
                $prices = [];

                foreach (['stripe', 'razorpay'] as $provider) {
                    $price = config(
                        "billing.prices.{$plan->code}.{$provider}"
                    );

                    if (! empty($price['external_id'])) {
                        $prices[] = [
                            'provider' => $provider,
                            'currency' => $price['currency'],
                            'amount_minor' => (int) $price['amount_minor'],
                        ];
                    }
                }

                return [
                    'code' => $plan->code,
                    'name' => $plan->name,

                    'execution_limit' => (int) $plan->execution_limit,

                    'ai_token_limit' => (int) $plan->ai_token_limit,

                    'ai_cost_limit_micros' => (int) $plan->ai_cost_limit_micros,

                    'prices' => $prices,
                ];
            })
            ->all();
    }
}
