<?php

namespace App\Services\Billing;

use App\Services\Billing\Gateways\GatewayRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SubscriptionSynchronizer
{
    public function __construct(
        private BillingAccounts $accounts,
        private GatewayRegistry $gateways,
    ) {}

    public function sync(string $id): void
    {
        $claimed = DB::transaction(function () use ($id) {
            $row = DB::table('billing_subscriptions')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (
                ! $row
                || ! $row->is_open
                || (
                    ! $row->checkout_reference
                    && ! $row->subscription_reference
                )
            ) {
                return null;
            }

            if (
                $row->lease_expires_at
                && CarbonImmutable::parse(
                    $row->lease_expires_at
                )->isFuture()
            ) {
                return null;
            }

            if (
                $row->next_sync_at
                && CarbonImmutable::parse(
                    $row->next_sync_at
                )->isFuture()
            ) {
                return null;
            }

            $token = (string) Str::uuid();

            // A crashed cancel request may already have reached the provider.
            $cancelState = $row->cancel_state === 'sending'
                ? 'unknown'
                : $row->cancel_state;

            DB::table('billing_subscriptions')
                ->where('id', $id)
                ->update([
                    'lease_token' => $token,
                    'lease_expires_at' => now()->addSeconds(90),
                    'cancel_state' => $cancelState,
                    'updated_at' => now(),
                ]);

            $row->lease_token = $token;
            $row->cancel_state = $cancelState;

            return $row;
        });

        if (! $claimed) {
            return;
        }

        $cancelState = $claimed->cancel_state;

        try {
            $gateway = $this->gateways->resolve(
                $claimed->provider
            );

            $snapshot = $gateway->inspect($claimed);

            if (
                $cancelState === 'requested'
                && $snapshot['status'] !== 'ended'
                && $snapshot['subscription_reference']
            ) {
                $updated = DB::table('billing_subscriptions')
                    ->where('id', $id)
                    ->where('lease_token', $claimed->lease_token)
                    ->where('lease_expires_at', '>', now())
                    ->update([
                        'cancel_state' => 'sending',
                        'updated_at' => now(),
                    ]);

                if (! $updated) {
                    return;
                }

                $cancelState = 'sending';

                $claimed->subscription_reference =
                    $snapshot['subscription_reference'];

                $gateway->cancel($claimed);

                $cancelState = 'sent';
            }

            $this->apply(
                $claimed,
                $snapshot,
                $cancelState
            );
        } catch (Throwable $exception) {
            DB::table('billing_subscriptions')
                ->where('id', $id)
                ->where('lease_token', $claimed->lease_token)
                ->update([
                    'cancel_state' => match ($cancelState) {
                        'sending' => 'unknown',
                        // It went through, only saving the rest failed.
                        'sent' => 'sent',
                        default => DB::raw('cancel_state'),
                    },

                    'lease_token' => null,
                    'lease_expires_at' => null,

                    'next_sync_at' => now()->addMinute(),

                    'updated_at' => now(),
                ]);

            Log::warning('Billing reconciliation failed.', [
                'billing_id' => $id,

                'provider' => $claimed->provider,

                'exception_type' => $exception::class,
            ]);
        }
    }

    /** Links to a checkout or invoice work without a login. */
    private function encrypted(?string $url): ?string
    {
        return $url ? Crypt::encryptString($url) : null;
    }

    private function apply(
        object $claimed,
        array $snapshot,
        string $cancelState
    ): void {
        DB::transaction(function () use (
            $claimed,
            $snapshot,
            $cancelState
        ) {
            $this->accounts->lock(
                $claimed->organization_id
            );

            $current = DB::table('billing_subscriptions')
                ->where('id', $claimed->id)
                ->where('lease_token', $claimed->lease_token)
                ->where('lease_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $current || ! $current->is_open) {
                return;
            }

            $ended = $snapshot['status'] === 'ended';

            $changedDuringFetch =
                (int) $current->sync_version
                !== (int) $claimed->sync_version;

            // Preserve newer cancellation requests.
            if (
                $current->cancel_state === 'requested'
                && $claimed->cancel_state === 'none'
            ) {
                $cancelState = 'requested';
            }

            DB::table('billing_subscriptions')
                ->where('id', $claimed->id)
                ->update([
                    'status' => $snapshot['status'],

                    'provider_status' => $snapshot['provider_status'],

                    'subscription_reference' => $snapshot['subscription_reference'],

                    'paid_until' => $snapshot['paid_until']
                        ? CarbonImmutable::createFromTimestampUTC(
                            $snapshot['paid_until']
                        )
                        : null,

                    'last_verified_at' => now(),

                    'is_open' => ! $ended,

                    'checkout_url' => $snapshot['status'] === 'pending'
                            // After a recovery only the provider has it.
                            ? $current->checkout_url ?? $this->encrypted(
                                $snapshot['checkout_url'] ?? null
                            )
                            : null,

                    'cancel_state' => $ended
                        ? 'completed'
                        : $cancelState,

                    'lease_token' => null,

                    'lease_expires_at' => null,

                    'next_sync_at' => $ended
                        ? null
                        : (
                            $changedDuringFetch
                                ? now()
                                : now()->addMinutes(2)
                        ),

                    'updated_at' => now(),
                ]);

            if ($snapshot['status'] === 'active') {
                // A paid organization must not fall back to an unused trial.
                DB::table('organization_billing')
                    ->where(
                        'organization_id',
                        $claimed->organization_id
                    )
                    ->where('trial_ends_at', '>', now())
                    ->update([
                        'trial_ends_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            foreach ($snapshot['invoices'] as $invoice) {
                $existing = DB::table('billing_invoices')
                    ->where('provider', $claimed->provider)
                    ->where('external_id', $invoice['external_id'])
                    ->first();

                if (
                    $existing
                    && $existing->subscription_id !== $claimed->id
                ) {
                    throw new \RuntimeException(
                        'Invoice ownership mismatch.'
                    );
                }

                $values = [
                    'number' => $invoice['number'] ?? null,
                    'status' => $invoice['status'],

                    'currency' => $invoice['currency'],

                    'amount_paid_minor' => $invoice['amount_paid_minor'],

                    'period_start' => $invoice['period_start']
                        ? CarbonImmutable::createFromTimestampUTC(
                            $invoice['period_start']
                        )
                        : null,

                    'period_end' => $invoice['period_end']
                        ? CarbonImmutable::createFromTimestampUTC(
                            $invoice['period_end']
                        )
                        : null,

                    'hosted_url' => $this->encrypted(
                        $invoice['hosted_url']
                    ),

                    'updated_at' => now(),
                ];

                if ($existing) {
                    DB::table('billing_invoices')
                        ->where('id', $existing->id)
                        ->update($values);
                } else {
                    DB::table('billing_invoices')->insert(
                        array_merge($values, [
                            // The id counts up from 10000 and is the invoice number.
                            'organization_id' => $claimed->organization_id,

                            // Stays, also after a change to live keys.
                            'is_test' => BillingCatalog::inTestMode(
                                $claimed->provider
                            ),

                            'subscription_id' => $claimed->id,

                            'provider' => $claimed->provider,

                            'external_id' => $invoice['external_id'],

                            'created_at' => now(),
                        ])
                    );
                }
            }
        });
    }
}
