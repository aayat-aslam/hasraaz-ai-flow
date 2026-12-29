<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BillingReconciler
{
    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly BillingGatewayRegistry $gateways
    ) {}

    private function date(?int $timestamp): ?CarbonImmutable
    {
        return $timestamp
            ? CarbonImmutable::createFromTimestampUTC($timestamp)
            : null;
    }

    public function sync(string $id): void
    {
        $row = DB::transaction(function () use ($id) {
            $row = DB::table('billing_subscriptions')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (
                ! $row
                || ! $row->is_open
                || (
                    ! $row->checkout_ref
                    && ! $row->subscription_ref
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

            $row->lease_token = (string) Str::uuid();

            // A previous cancellation request may have succeeded.
            // Do not automatically repeat an ambiguous mutation.
            if ($row->cancel_state === 'sending') {
                $row->cancel_state = 'unknown';
            }

            DB::table('billing_subscriptions')
                ->where('id', $id)
                ->update([
                    'lease_token' => $row->lease_token,
                    'lease_expires_at' => now()->addSeconds(90),
                    'cancel_state' => $row->cancel_state,
                    'updated_at' => now(),
                ]);

            return $row;
        });

        if (! $row) {
            return;
        }

        try {
            $gateway = $this->gateways->resolve($row->provider);

            $remote = $gateway->inspect($row);

            DB::transaction(function () use ($row, $remote) {
                $account = $this->accounts->lock(
                    $row->organization_id
                );

                $current = DB::table('billing_subscriptions')
                    ->where('id', $row->id)
                    ->lockForUpdate()
                    ->first();

                if ($current->lease_token !== $row->lease_token) {
                    return;
                }

                foreach ($remote['invoices'] as $invoice) {
                    $existing = DB::table('billing_invoices')
                        ->where('provider', $row->provider)
                        ->where(
                            'external_id',
                            $invoice['external_id']
                        )
                        ->first();

                    if (
                        $existing
                        && $existing->subscription_id !== $row->id
                    ) {
                        throw new \LogicException(
                            'Invoice ownership mismatch.'
                        );
                    }

                    DB::table('billing_invoices')
                        ->updateOrInsert(
                            [
                                'provider' => $row->provider,
                                'external_id' => $invoice['external_id'],
                            ],
                            [
                                'subscription_id' => $row->id,
                                'organization_id' => $row->organization_id,

                                // Stays, also after a change to live keys.
                                'is_test' => $existing->is_test
                                    ?? BillingCatalog::inTestMode(
                                        $row->provider
                                    ),

                                'number' => $invoice['number'],
                                'status' => $invoice['status'],
                                'currency' => $invoice['currency'],

                                'amount_paid_minor' => $invoice['amount_paid_minor'],

                                'period_start' => $this->date(
                                    $invoice['period_start']
                                ),

                                'period_end' => $this->date(
                                    $invoice['period_end']
                                ),

                                'hosted_url' => $invoice['hosted_url']
                                        ? Crypt::encryptString(
                                            $invoice['hosted_url']
                                        )
                                        : null,

                                'created_at' => $existing->created_at ?? now(),

                                'updated_at' => now(),
                            ]
                        );
                }

                $ended = $remote['status'] === 'ended';

                $hasNewEvent =
                    (int) $current->sync_version
                    !== (int) $row->sync_version;

                DB::table('billing_subscriptions')
                    ->where('id', $row->id)
                    ->update([
                        'subscription_ref' => $remote['subscription_ref'],

                        'provider_status' => $remote['provider_status'],

                        'status' => $remote['status'],
                        'is_open' => ! $ended,

                        'paid_until' => $this->date(
                            $remote['paid_until']
                        ),

                        'last_verified_at' => now(),

                        'checkout_url' => $remote['checkout_url']
                                ? Crypt::encryptString(
                                    $remote['checkout_url']
                                )
                                : null,

                        'next_sync_at' => $ended
                            ? null
                            : (
                                $hasNewEvent
                                || $current->cancel_state === 'requested'
                                    ? now()
                                    : now()->addMinutes(
                                        $remote['status'] === 'pending'
                                            ? 1
                                            : 5
                                    )
                            ),

                        'updated_at' => now(),
                    ]);

                if (
                    $remote['status'] === 'active'
                    && CarbonImmutable::parse(
                        $account->trial_ends_at
                    )->isFuture()
                ) {
                    DB::table('billing_accounts')
                        ->where(
                            'organization_id',
                            $row->organization_id
                        )
                        ->update([
                            'trial_ends_at' => now(),
                            'updated_at' => now(),
                        ]);
                }
            });

            $shouldCancel = DB::transaction(function () use ($row) {
                $current = DB::table('billing_subscriptions')
                    ->where('id', $row->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    $current->lease_token !== $row->lease_token
                    || ! $current->is_open
                    || ! $current->subscription_ref
                    || $current->cancel_state !== 'requested'
                ) {
                    return null;
                }

                DB::table('billing_subscriptions')
                    ->where('id', $row->id)
                    ->update([
                        'cancel_state' => 'sending',
                        'updated_at' => now(),
                    ]);

                return $current;
            });

            if ($shouldCancel) {
                try {
                    $gateway->cancel($shouldCancel);

                    DB::table('billing_subscriptions')
                        ->where('id', $row->id)
                        ->where('lease_token', $row->lease_token)
                        ->update([
                            'cancel_state' => 'sent',
                            'next_sync_at' => now(),
                            'updated_at' => now(),
                        ]);
                } catch (Throwable $e) {
                    DB::table('billing_subscriptions')
                        ->where('id', $row->id)
                        ->where('lease_token', $row->lease_token)
                        ->update([
                            'cancel_state' => 'unknown',
                            'updated_at' => now(),
                        ]);

                    Log::warning(
                        'Billing cancellation needs review',
                        ['billing_id' => $row->id]
                    );
                }
            }
        } catch (Throwable $e) {
            DB::table('billing_subscriptions')
                ->where('id', $row->id)
                ->where('lease_token', $row->lease_token)
                ->update([
                    'next_sync_at' => now()->addMinute(),
                    'updated_at' => now(),
                ]);

            Log::warning('Billing reconciliation failed', [
                'billing_id' => $row->id,
                'provider' => $row->provider,
                'exception' => $e::class,
            ]);
        } finally {
            DB::table('billing_subscriptions')
                ->where('id', $row->id)
                ->where('lease_token', $row->lease_token)
                ->update([
                    'lease_token' => null,
                    'lease_expires_at' => null,
                ]);
        }
    }
}
