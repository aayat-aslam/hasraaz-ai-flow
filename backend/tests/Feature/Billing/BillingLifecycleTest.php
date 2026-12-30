<?php

namespace Tests\Feature\Billing;

use App\Services\Billing\BillingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Razorpay from the first payment to the end, as the provider reports it. */
class BillingLifecycleTest extends BillingTestCase
{
    private string $organizationId;

    private string $billingId;

    // What the provider answers.
    private string $state = 'created';

    private bool $paid = false;

    // Whose subscription it is, when it isn't this one's.
    private ?string $belongsTo = null;

    private int $start;

    private ?string $cancelAnswer = null;

    private int $cancellations = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->utc()->startOfMonth()->addDays(9));
        config([
            'billing.razorpay.key_id' => 'rzp_test_example',
            'billing.razorpay.key_secret' => 'test-secret',
            'billing.razorpay.webhook_secret' => 'webhook-secret',
            'billing.prices.starter.razorpay.external_id' => 'plan_1',
        ]);

        [, $this->organizationId] = $this->organization();
        $this->start = now()->timestamp;
        Http::fake(fn (Request $request) => $this->answer($request));

        $this->billingId = app(BillingService::class)->checkout(
            $this->organizationId,
            'starter',
            'razorpay',
            (string) Str::uuid()
        )['id'];
    }

    private function answer(Request $request): mixed
    {
        $end = $this->start + 30 * 86400;
        $path = parse_url($request->url(), PHP_URL_PATH);

        if (str_ends_with($path, '/cancel')) {
            $this->cancellations++;

            if ($this->cancelAnswer === 'timeout') {
                throw new ConnectionException('timeout');
            }
        }

        return Http::response(match (true) {
            str_contains($path, '/plans/') => [
                'id' => 'plan_1', 'period' => 'monthly', 'interval' => 1,
                'item' => ['amount' => 9900, 'currency' => 'INR'],
            ],
            // Razorpay has a draft from the start.
            str_contains($path, '/invoices') => ['items' => [[
                'id' => "inv_{$this->start}",
                'status' => $this->paid ? 'paid' : 'issued',
                'amount_paid' => $this->paid ? 9900 : 0, 'currency' => 'INR',
                'billing_start' => $this->start, 'billing_end' => $end,
                'payment_id' => $this->paid ? "pay_{$this->start}" : null,
                'short_url' => 'https://rzp.io/i/invoice',
            ]]],
            str_contains($path, '/payments/') => [
                'status' => 'captured', 'invoice_id' => "inv_{$this->start}",
                'amount' => 9900, 'amount_refunded' => 0, 'currency' => 'INR',
            ],
            default => [
                'id' => 'sub_1', 'plan_id' => 'plan_1', 'quantity' => 1,
                'status' => $this->state,
                'notes' => ['billing_id' => $this->belongsTo ?? $this->billingId ?? null],
                'current_start' => $this->start, 'current_end' => $end,
                'short_url' => 'https://rzp.io/i/checkout',
            ],
        });
    }

    private function sync(): object
    {
        DB::table('billing_subscriptions')->update(['next_sync_at' => now()]);
        $this->artisan('billing:dispatch')->assertSuccessful();

        return $this->row();
    }

    private function row(): object
    {
        return DB::table('billing_subscriptions')->sole();
    }

    private function access(): string
    {
        return app(BillingService::class)
            ->summary($this->organizationId, true)['entitlement_status'];
    }

    private function event(string $type, string $id): TestResponse
    {
        $body = json_encode([
            'event' => $type,
            'payload' => ['subscription' => ['entity' => ['id' => 'sub_1']]],
        ]);

        return $this->call('POST', '/api/v1/webhooks/billing/razorpay', server: [
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'webhook-secret'),
            'HTTP_X_RAZORPAY_EVENT_ID' => $id,
            'CONTENT_TYPE' => 'application/json',
        ], content: $body);
    }

    private function pay(): object
    {
        $this->state = 'active';
        $this->paid = true;

        return $this->sync();
    }

    public function test_a_payment_a_renewal_a_failure_and_the_end(): void
    {
        $this->assertSame('pending', $this->sync()->status);
        $this->assertSame('trialing', $this->access());
        $this->assertDatabaseCount('billing_invoices', 0);

        $this->assertSame('active', $this->pay()->status);
        $this->assertSame('active', $this->access());

        // The next period is paid.
        $before = $this->row()->paid_until;
        $this->start += 30 * 86400;
        $this->travel(30)->days();
        $this->assertGreaterThan($before, $this->sync()->paid_until);
        $this->assertSame('active', $this->access());
        $this->assertSame(
            [10000, 10001],
            DB::table('billing_invoices')->orderBy('id')->pluck('id')->all()
        );

        // The one after that isn't. The trial doesn't come back.
        $this->start += 30 * 86400;
        $this->travel(30)->days();
        $this->paid = false;
        $this->state = 'pending';
        $this->assertSame('past_due', $this->sync()->status);
        $this->assertSame('restricted', $this->access());

        $this->state = 'cancelled';
        $row = $this->sync();
        $this->assertSame('ended', $row->status);
        $this->assertFalse((bool) $row->is_open);
        $this->assertSame('completed', $row->cancel_state);
        $this->assertNull($row->next_sync_at);
    }

    public function test_events_alone_or_out_of_order_grant_nothing(): void
    {
        // The provider's answer decides, whatever the event says.
        $this->event('subscription.charged', 'event_2')->assertOk();
        $this->artisan('billing:dispatch')->assertSuccessful();
        $this->assertSame('pending', $this->row()->status);

        $this->pay();
        $this->state = 'cancelled';
        $this->event('subscription.cancelled', 'event_4')->assertOk();
        $this->artisan('billing:dispatch')->assertSuccessful();
        $this->assertSame('ended', $this->row()->status);

        // An older one that arrives late.
        $this->state = 'active';
        $this->event('subscription.charged', 'event_3')->assertOk();
        $this->artisan('billing:dispatch')->assertSuccessful();
        $this->assertSame('ended', $this->row()->status);
        $this->assertSame('restricted', $this->access());

        $this->assertSame(64, strlen(
            DB::table('billing_webhook_events')->value('payload_hash')
        ));
    }

    public function test_a_payment_for_another_subscription_grants_nothing(): void
    {
        $this->belongsTo = (string) Str::uuid();

        $this->assertSame('pending', $this->pay()->status);
        $this->assertNull($this->row()->paid_until);
        $this->assertSame('trialing', $this->access());
        $this->assertDatabaseCount('billing_invoices', 0);

        // The same payment counts for the one it belongs to.
        $this->belongsTo = null;
        $this->assertSame('active', $this->sync()->status);
    }

    public function test_an_invoice_of_another_organization_is_not_taken_over(): void
    {
        $this->pay();
        [, $other] = $this->organization();
        $theirs = (string) Str::uuid();
        DB::table('billing_subscriptions')->insert([
            ...(array) $this->row(),
            'id' => $theirs,
            'organization_id' => $other,
            'idempotency_key' => (string) Str::uuid(),
            'subscription_reference' => 'sub_2',
            'is_open' => false,
        ]);
        DB::table('billing_invoices')->update([
            'organization_id' => $other,
            'subscription_id' => $theirs,
        ]);
        $verified = DB::table('billing_subscriptions')
            ->where('id', $this->billingId)->value('last_verified_at');

        $this->travel(5)->minutes();
        DB::table('billing_subscriptions')->where('id', $this->billingId)
            ->update(['next_sync_at' => now()]);
        $this->artisan('billing:dispatch')->assertSuccessful();

        // Nothing of the check is kept.
        $this->assertSame($theirs, DB::table('billing_invoices')->sole()->subscription_id);
        $this->assertSame($verified, DB::table('billing_subscriptions')
            ->where('id', $this->billingId)->value('last_verified_at'));
    }

    public function test_access_needs_a_fresh_verification(): void
    {
        $this->pay();
        $this->travel(59)->minutes();
        $this->assertSame('active', $this->access());

        $this->travel(1)->minutes();
        $this->assertSame('restricted', $this->access());

        $this->sync();
        $this->assertSame('active', $this->access());
    }

    public function test_a_cancellation_is_sent_once(): void
    {
        $this->pay();
        app(BillingService::class)->requestCancellation($this->organizationId);

        $this->assertSame('sent', $this->sync()->cancel_state);
        $this->sync();
        $this->assertSame(1, $this->cancellations);
        $this->assertSame('active', $this->access());
    }

    public function test_an_unclear_cancellation_is_not_repeated(): void
    {
        $this->pay();
        $this->cancelAnswer = 'timeout';
        app(BillingService::class)->requestCancellation($this->organizationId);

        $this->assertSame('unknown', $this->sync()->cancel_state);
        $this->assertNull($this->row()->lease_token);

        // Still verified, so the paid access stays.
        $this->assertSame('unknown', $this->sync()->cancel_state);
        $this->assertSame(1, $this->cancellations);
        $this->assertSame('active', $this->access());
    }

    public function test_a_worker_that_died_while_cancelling_is_noticed(): void
    {
        $this->pay();
        DB::table('billing_subscriptions')->update([
            'cancel_state' => 'sending',
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addSeconds(90),
        ]);

        // Another worker may still be at it.
        $this->assertSame('sending', $this->sync()->cancel_state);

        $this->travel(91)->seconds();
        $this->assertSame('unknown', $this->sync()->cancel_state);
        $this->assertSame(0, $this->cancellations);
    }

    public function test_a_checkout_that_died_halfway_can_be_recovered(): void
    {
        DB::table('billing_subscriptions')->update([
            'status' => 'creating',
            'subscription_reference' => null,
            'checkout_url' => null,
            'created_at' => now()->subMinutes(3),
        ]);
        $this->artisan('billing:dispatch')->assertSuccessful();
        $this->assertSame('unknown', $this->row()->status);

        $recover = fn (string $id) => $this->artisan('billing:recover', [
            'billingId' => $this->billingId,
            'remoteId' => $id,
        ]);
        $recover('not/an/id')->assertFailed();
        $recover('sub_other')->assertFailed();
        $recover('sub_1')->assertSuccessful();
        $recover('sub_1')->assertFailed();

        $this->sync();
        $summary = app(BillingService::class)->summary($this->organizationId, true);
        $this->assertSame('pending', $summary['subscription']['status']);

        // The customer can go on paying.
        $this->assertSame(
            'https://rzp.io/i/checkout',
            $summary['subscription']['checkout_url']
        );
    }
}
