<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class BillingApiTest extends AutomationTestCase
{
    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        config([
            'billing.stripe.secret' => 'sk_test_key',
            'billing.stripe.webhook_secret' => 'test-stripe-secret',
            'billing.prices.starter.stripe.external_id' => 'price_1',
            'billing.razorpay.webhook_secret' => 'test-razorpay-secret',
        ]);

        $this->owner = User::factory()->create();
        $this->organization = app(OrganizationService::class)
            ->createForUser($this->owner, 'Company');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user->id, [
            'id' => (string) Str::uuid(),
            'role_id' => Role::where('slug', $role)->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return $user;
    }

    private function send(
        string $method,
        string $path,
        array $data = [],
        array $headers = [],
        ?User $user = null
    ): TestResponse {
        return $this->actingAs($user ?? $this->owner, 'api')->json(
            $method,
            "/api/v1/billing{$path}",
            $data,
            ['X-Organization-Id' => $this->organization->id, ...$headers]
        );
    }

    private function checkout(?string $key = null): TestResponse
    {
        return $this->send(
            'POST',
            '/checkout',
            ['plan' => 'starter', 'provider' => 'stripe'],
            ['Idempotency-Key' => $key ?? (string) Str::uuid()]
        );
    }

    private function stripeEvent(array $event, ?string $secret = null): TestResponse
    {
        $body = json_encode([
            'id' => 'evt_1', 'object' => 'event', 'livemode' => false, ...$event,
        ]);
        $signature = hash_hmac(
            'sha256',
            time().'.'.$body,
            $secret ?? 'test-stripe-secret'
        );

        return $this->call('POST', '/api/v1/webhooks/billing/stripe', server: [
            'HTTP_STRIPE_SIGNATURE' => 't='.time().",v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body);
    }

    /** A Stripe where the customer pays as soon as $paid is true. */
    private function fakeStripe(bool &$paid): void
    {
        $price = [
            'id' => 'price_1', 'livemode' => false, 'active' => true,
            'currency' => 'inr', 'unit_amount' => 9900,
            'recurring' => ['interval' => 'month', 'interval_count' => 1],
        ];
        $start = now()->timestamp;
        $end = now()->addMonth()->timestamp;

        Http::fake(function (Request $request) use (&$paid, $price, $start, $end) {
            $id = DB::table('billing_subscriptions')->where('is_open', true)->value('id');

            return Http::response(match (true) {
                str_contains($request->url(), '/prices/') => $price,
                str_contains($request->url(), '/checkout/sessions') => [
                    'id' => 'cs_1', 'livemode' => false, 'mode' => 'subscription',
                    'client_reference_id' => $id,
                    'metadata' => ['billing_id' => $id],
                    'status' => $paid ? 'complete' : 'open',
                    'subscription' => $paid ? 'sub_1' : null,
                    'url' => $paid ? null : 'https://checkout.stripe.com/pay/1',
                ],
                str_contains($request->url(), '/subscriptions/') => [
                    'id' => 'sub_1', 'livemode' => false, 'status' => 'active',
                    'metadata' => ['billing_id' => $id],
                    'cancel_at_period_end' => $request->method() === 'POST',
                    'items' => ['data' => [[
                        'price' => $price, 'quantity' => 1,
                        'current_period_start' => $start,
                        'current_period_end' => $end,
                    ]]],
                ],
                str_contains($request->url(), '/invoices') => ['data' => [[
                    'id' => 'in_1', 'livemode' => false, 'status' => 'paid',
                    'number' => 'INV-1', 'currency' => 'inr', 'amount_paid' => 9900,
                    'hosted_invoice_url' => 'https://invoice.stripe.com/i/1',
                    'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
                    'lines' => ['data' => [[
                        'quantity' => 1,
                        'pricing' => ['price_details' => ['price' => 'price_1']],
                        'parent' => ['type' => 'subscription_item_details'],
                        'period' => ['start' => $start, 'end' => $end],
                    ]]],
                ]]],
            });
        });
    }

    public function test_the_whole_way_from_checkout_to_cancellation(): void
    {
        $paid = false;
        $this->fakeStripe($paid);
        $key = (string) Str::uuid();

        $this->checkout($key)->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/pay/1');

        // The same request again starts nothing new, another one is refused.
        $this->checkout($key)->assertOk()->assertJsonPath('data.replayed', true);
        $this->checkout()->assertConflict();
        $this->assertDatabaseCount('billing_subscriptions', 1);

        $this->artisan('billing:dispatch')->assertSuccessful();
        $this->send('GET', '')->assertOk()
            ->assertJsonPath('data.entitlement_status', 'trialing')
            ->assertJsonPath('data.subscription.status', 'pending');

        // The webhook makes the next check due at once.
        $paid = true;
        $event = [
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_1']],
        ];
        $this->stripeEvent($event)->assertOk();
        $this->stripeEvent($event)->assertOk();
        $this->assertDatabaseCount('billing_webhook_events', 1);
        $this->artisan('billing:dispatch')->assertSuccessful();

        $this->send('GET', '')->assertOk()
            ->assertJsonPath('data.entitlement_status', 'active')
            ->assertJsonPath('data.plan.code', 'starter')
            ->assertJsonPath('data.subscription.status', 'active');
        $this->send('GET', '/invoices')->assertOk()
            ->assertJsonPath('data.0.reference', 'INV-1')
            ->assertJsonPath('data.0.amount_paid_minor', 9900)
            ->assertJsonPath('data.0.hosted_url', 'https://invoice.stripe.com/i/1');

        $this->checkInvoice();

        $this->send('POST', '/cancel')->assertAccepted();
        $this->artisan('billing:dispatch')->assertSuccessful();

        // Paid until the end of the period.
        $this->send('GET', '')->assertOk()
            ->assertJsonPath('data.subscription.cancel_state', 'sent')
            ->assertJsonPath('data.entitlement_status', 'active');
    }

    private function checkInvoice(): void
    {
        $id = DB::table('billing_invoices')->value('id');
        $this->assertIsInt($id);
        $this->assertGreaterThanOrEqual(10000, $id);

        $this->send('GET', "/invoices/{$id}")->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.reference', 'INV-1')
            ->assertJsonPath('data.plan_name', 'Starter')
            ->assertJsonPath('data.total_minor', 9900)
            ->assertJsonPath('data.test', true)
            ->assertJsonPath('data.customer.organization', 'Company')
            ->assertJsonPath('data.customer.email', $this->owner->email);

        // A test payment stays one after a change to live keys.
        config(['billing.stripe.secret' => 'sk_live_key']);
        $this->send('GET', "/invoices/{$id}")
            ->assertJsonPath('data.test', true);
        config(['billing.stripe.secret' => 'sk_test_key']);

        // Razorpay often gives no number.
        DB::table('billing_invoices')->update(['number' => null]);
        $this->send('GET', "/invoices/{$id}")
            ->assertJsonPath('data.reference', 'in_1');

        $this->send('GET', "/invoices/{$id}", user: $this->member('viewer'))
            ->assertOk();
        $this->send('GET', "/invoices/{$id}", user: $this->member('member'))
            ->assertForbidden();
        $this->send('GET', '/invoices/'.($id + 1))->assertNotFound();
        $this->send('GET', '/invoices/'.Str::uuid())->assertNotFound();

        // Another organization's invoice doesn't exist for this one.
        $other = app(OrganizationService::class)
            ->createForUser($this->owner, 'Other');
        $this->send('GET', "/invoices/{$id}", headers: [
            'X-Organization-Id' => $other->id,
        ])->assertNotFound();
    }

    private function razorpay(): void
    {
        config([
            'billing.razorpay.key_id' => 'test-id',
            'billing.razorpay.key_secret' => 'test-secret',
            'billing.prices.starter.razorpay.external_id' => 'plan_1',
        ]);
    }

    /** Answers the price check, then the request that creates the checkout. */
    private function fakeCreation(string $provider, mixed $price, mixed $creation): void
    {
        $price ??= $provider === 'stripe'
            ? [
                'id' => 'price_1', 'active' => true, 'currency' => 'inr',
                'unit_amount' => 9900,
                'recurring' => ['interval' => 'month', 'interval_count' => 1],
            ]
            : [
                'id' => 'plan_1', 'period' => 'monthly', 'interval' => 1,
                'item' => ['currency' => 'INR', 'amount' => 9900],
            ];

        Http::fake(function (Request $request) use ($price, $creation) {
            $answer = $request->method() === 'GET' ? $price : $creation;

            return match (true) {
                $answer === 'timeout' => throw new ConnectionException('timeout'),
                is_int($answer) => Http::response(['error' => 'secret detail'], $answer),
                default => Http::response($answer),
            };
        });
    }

    #[DataProvider('failures')]
    public function test_a_failed_checkout_can_be_tried_again(
        string $provider,
        mixed $price,
        mixed $creation
    ): void {
        $this->razorpay();
        $this->fakeCreation($provider, $price, $creation);
        $start = fn (string $key) => $this->send(
            'POST',
            '/checkout',
            ['plan' => 'starter', 'provider' => $provider],
            ['Idempotency-Key' => $key]
        );
        $key = (string) Str::uuid();

        $start($key)->assertStatus(502)
            ->assertJsonPath('message', 'The checkout could not be started. Please try again.');
        $sent = Http::recorded()->count();

        // The same request gets the same answer and sends nothing.
        $start($key)->assertStatus(502);
        $this->assertSame($sent, Http::recorded()->count());
        $this->send('GET', '')->assertOk()->assertJsonPath('data.subscription', null);

        // A new one isn't blocked by it.
        $start((string) Str::uuid())->assertStatus(502);
        $this->assertSame(
            ['failed', 'failed'],
            DB::table('billing_subscriptions')->where('is_open', false)->pluck('status')->all()
        );
    }

    public static function failures(): array
    {
        return [
            'stripe price unknown' => ['stripe', 404, null],
            'stripe price differs' => ['stripe', ['active' => false], null],
            'stripe not reached for the price' => ['stripe', 'timeout', null],
            'stripe refuses' => ['stripe', null, 400],
            'razorpay plan unknown' => ['razorpay', 400, null],
            'razorpay refuses' => ['razorpay', null, 401],
        ];
    }

    public function test_a_checkout_without_a_key_can_be_tried_again(): void
    {
        config(['billing.stripe.secret' => null]);
        $this->checkout()->assertStatus(502);

        config(['billing.stripe.secret' => 'sk_test_key']);
        $paid = false;
        $this->fakeStripe($paid);
        $this->checkout()->assertOk()->assertJsonPath('data.status', 'pending');
    }

    #[DataProvider('unclear')]
    public function test_a_checkout_that_may_exist_stays_open(
        string $provider,
        mixed $creation
    ): void {
        $this->razorpay();
        $this->fakeCreation($provider, null, $creation);
        $start = fn () => $this->send(
            'POST',
            '/checkout',
            ['plan' => 'starter', 'provider' => $provider],
            ['Idempotency-Key' => (string) Str::uuid()]
        );

        $start()->assertAccepted()->assertJsonPath('data.status', 'unknown');
        $start()->assertConflict();
    }

    public static function unclear(): array
    {
        return [
            'stripe timeout' => ['stripe', 'timeout'],
            'stripe error' => ['stripe', 500],
            'stripe conflict' => ['stripe', 409],
            'stripe wrong link' => ['stripe', ['id' => 'cs_1', 'url' => 'https://example.com']],
            'razorpay timeout' => ['razorpay', 'timeout'],
            'razorpay error' => ['razorpay', 503],
        ];
    }

    public function test_a_crash_stops_the_sync_for_a_minute_at_most(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => str_contains((string) $event->command, 'billing:dispatch'));

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(1, $event->expiresAt);
    }

    public function test_roles_decide_who_sees_and_who_pays(): void
    {
        foreach (['admin' => 200, 'viewer' => 200, 'member' => 403] as $role => $status) {
            $user = $this->member($role);

            foreach (['/plans', '', '/invoices'] as $path) {
                $this->send('GET', $path, user: $user)->assertStatus($status);
            }

            $this->send('POST', '/cancel', user: $user)->assertForbidden();
            $this->send('POST', '/checkout', user: $user)->assertForbidden();
        }

        $this->send('GET', '', user: User::factory()->create())->assertForbidden();
    }

    public function test_billing_needs_a_login(): void
    {
        $this->getJson('/api/v1/billing')->assertUnauthorized();
        $this->postJson('/api/v1/billing/checkout')->assertUnauthorized();
    }

    public function test_plans_offer_only_what_can_be_paid(): void
    {
        $plans = $this->send('GET', '/plans')->assertOk()->json('data');

        $this->assertSame(
            [
                'trial' => [],
                'starter' => [
                    ['provider' => 'stripe', 'currency' => 'INR', 'amount_minor' => 9900],
                ],
                'professional' => [],
                'business' => [],
            ],
            array_column($plans, 'prices', 'code')
        );
        $this->send('POST', '/checkout', ['plan' => 'professional', 'provider' => 'stripe'], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertUnprocessable();
    }

    public function test_checkout_has_its_own_request_limit(): void
    {
        foreach (range(1, 5) as $_) {
            $this->send('POST', '/checkout')->assertUnprocessable();
        }

        $this->send('POST', '/checkout')->assertTooManyRequests();
        $this->send('GET', '')->assertOk();
    }

    public function test_only_signed_webhooks_are_accepted(): void
    {
        $event = ['type' => 'invoice.paid', 'data' => ['object' => []]];

        $this->stripeEvent($event, 'wrong')->assertStatus(400);

        $body = json_encode(['event' => 'subscription.charged']);
        $send = fn (string $secret) => $this->call(
            'POST',
            '/api/v1/webhooks/billing/razorpay',
            server: [
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret),
                'HTTP_X_RAZORPAY_EVENT_ID' => 'event_1',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: $body
        );

        $send('wrong')->assertStatus(400);
        $this->assertDatabaseCount('billing_webhook_events', 0);

        $send('test-razorpay-secret')->assertOk();
        $this->assertDatabaseCount('billing_webhook_events', 1);
    }
}
