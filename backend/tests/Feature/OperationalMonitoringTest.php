<?php

namespace Tests\Feature;

use App\Jobs\Billing\SyncSubscription;
use App\Jobs\PublishExecutionEvent;
use App\Jobs\RunWorkflowNode;
use App\Models\User;
use App\Services\Monitoring\OperationalIncidents;
use App\Services\Monitoring\OperationalMetrics;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\ProvisioningPlan;
use RuntimeException;
use Tests\TestCase;

class OperationalMonitoringTest extends TestCase
{
    use RefreshDatabase;

    // Answers without needing Redis.
    private const PAGE = '/horizon/api/masters';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'horizon.operator.username' => 'operator',
            'horizon.operator.password_hash' => password_hash('right', PASSWORD_BCRYPT, ['cost' => 4]),
            'horizon.defaults' => array_map(
                fn (array $supervisor) => ['connection' => 'sync'] + $supervisor,
                config('horizon.defaults')
            ),
        ]);
        $this->horizon('running');
    }

    private function horizon(?string $status): void
    {
        $this->mock(MasterSupervisorRepository::class)
            ->shouldReceive('all')
            ->andReturn($status ? [(object) ['name' => 'a', 'status' => $status]] : []);
    }

    private function health(): array
    {
        $exit = Artisan::call('monitoring:health', ['--json' => true]);

        return [$exit, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    private function login(string $name, string $password): array
    {
        return ['Authorization' => 'Basic '.base64_encode("{$name}:{$password}")];
    }

    public function test_horizon_asks_for_the_operator(): void
    {
        $this->get(self::PAGE)->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
        $this->get(self::PAGE, $this->login('operator', 'wrong'))->assertUnauthorized();
        $this->get(self::PAGE, $this->login('other', 'right'))->assertUnauthorized();

        // An account of the app is not enough.
        $this->actingAs(User::factory()->create())
            ->get(self::PAGE)->assertUnauthorized();

        $this->get('/horizon', $this->login('operator', 'right'))->assertOk();
    }

    public function test_horizon_stays_closed_without_an_operator_or_https(): void
    {
        $login = $this->login('operator', 'right');

        $this->app['env'] = 'production';
        $this->get('http://localhost/horizon', $login)->assertForbidden();
        $this->get('https://localhost/horizon', $login)->assertOk();

        foreach (['local', 'production'] as $environment) {
            $this->app['env'] = $environment;
            config(['horizon.operator.password_hash' => '']);
            $this->get('https://localhost/horizon', $this->login('operator', ''))
                ->assertForbidden();
        }
    }

    public function test_guessing_the_operator_password_is_limited(): void
    {
        // Asking without a login doesn't count.
        for ($i = 0; $i < 12; $i++) {
            $this->get(self::PAGE)->assertUnauthorized();
        }

        for ($i = 0; $i < 10; $i++) {
            $this->get(self::PAGE, $this->login('operator', 'wrong'))->assertUnauthorized();
        }

        $this->get('/horizon', $this->login('operator', 'right'))->assertTooManyRequests();
    }

    public function test_every_job_has_a_worker_that_waits_long_enough(): void
    {
        foreach (['production', 'local', 'staging'] as $environment) {
            $plan = new ProvisioningPlan('m', config('horizon.environments'), config('horizon.defaults'));
            $supervisors = collect($plan->toSupervisorOptions()[$environment] ?? $plan->toSupervisorOptions()['*'])
                ->keyBy('queue');

            foreach ([new RunWorkflowNode('n'), new PublishExecutionEvent('e'), new SyncSubscription('b')] as $job) {
                $this->assertGreaterThanOrEqual($job->timeout, $supervisors[$job->queue]->timeout);
                $this->assertLessThan(
                    config('queue.connections.redis.retry_after'),
                    $supervisors[$job->queue]->timeout
                );
            }
        }

        $this->assertLessThan(
            (new PublishExecutionEvent('e'))->timeout,
            config('broadcasting.connections.reverb.client_options.timeout')
        );
    }

    public function test_failed_jobs_are_counted_without_their_secrets(): void
    {
        foreach ([1, 2] as $try) {
            try {
                dispatch(new FailingJob);
            } catch (RuntimeException) {
            }
        }

        $incident = DB::table('monitoring_incidents')->sole();

        $this->assertSame('queue_failed', $incident->type);
        $this->assertNull($incident->organization_id);
        $this->assertEquals(2, $incident->occurrences);
        $this->assertSame(
            'FailingJob failed on the queue "sync" (RuntimeException).',
            $incident->message
        );
    }

    public function test_each_queue_has_its_own_incident(): void
    {
        foreach (['workflow', 'monitoring'] as $queue) {
            app(OperationalIncidents::class)->record('queue_failed', 'x', source: $queue);
        }

        $this->assertSame(2, DB::table('monitoring_incidents')->count());
    }

    public function test_health_is_ok_while_everything_runs(): void
    {
        // As the scheduler does it.
        $this->artisan('schedule:test', ['--name' => 'monitoring:scheduler-heartbeat'])
            ->assertSuccessful();

        [$exit, $health] = $this->health();

        $this->assertSame(0, $exit);
        $this->assertSame('ok', $health['status'], json_encode($health));
        $this->assertArrayHasKey('queue:workflow', $health['checks']);
        $this->assertArrayHasKey('queue:monitoring', $health['checks']);
        $this->artisan('monitoring:health')
            ->expectsOutputToContain('scheduler')->assertSuccessful();
    }

    public function test_health_is_critical_when_a_program_stopped(): void
    {
        [$exit, $health] = $this->health();

        $this->assertSame(1, $exit);
        $this->assertSame('critical', $health['checks']['scheduler']['status']);

        Cache::put(OperationalMetrics::HEARTBEAT, now()->timestamp);
        $this->horizon(null);
        [$exit, $health] = $this->health();

        $this->assertSame(1, $exit);
        $this->assertSame('critical', $health['checks']['horizon']['status']);
    }

    public function test_health_warns_about_other_problems(): void
    {
        Cache::put(OperationalMetrics::HEARTBEAT, now()->timestamp);
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'workflow',
            'payload' => '{}', 'exception' => 'x', 'failed_at' => now(),
        ]);
        app(OperationalIncidents::class)->record('broadcast_failed', 'x');

        [$exit, $health] = $this->health();

        $this->assertSame(0, $exit);
        $this->assertSame('warning', $health['status']);
        $this->assertSame('warning', $health['checks']['failed_jobs']['status']);
        $this->assertSame('warning', $health['checks']['live_updates']['status']);
    }

    public function test_health_warns_about_payments_that_need_attention(): void
    {
        $this->assertSame('ok', $this->health()[1]['checks']['billing']['status']);

        $this->seed(RolePermissionSeeder::class);

        foreach ([['unknown', 'none'], ['active', 'none'], ['past_due', 'unknown']] as [$status, $cancel]) {
            $organization = app(OrganizationService::class)
                ->createForUser(User::factory()->create(), 'Company');

            DB::table('billing_subscriptions')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $organization->id,
                'plan_code' => 'starter',
                'provider' => 'razorpay',
                'idempotency_key' => (string) Str::uuid(),
                'price_reference' => 'plan_1',
                'currency' => 'INR',
                'amount_minor' => 9900,
                'status' => $status,
                'cancel_state' => $cancel,
                'last_verified_at' => now()->subMinutes(61),
            ]);
        }

        $check = $this->health()[1]['checks']['billing'];

        $this->assertSame('warning', $check['status']);
        $this->assertSame(
            '1 checkouts not confirmed, 1 cancellations not confirmed, 1 paid plans not verified in time.',
            $check['message']
        );
        $this->assertSame(3, $check['open_subscriptions']);
        $this->assertSame(0, $check['queue_depth']);
        $this->assertSame(0, $check['unknown_ai_reservations']);
    }

    public function test_a_check_that_breaks_does_not_hide_the_others(): void
    {
        $this->mock(MasterSupervisorRepository::class)
            ->shouldReceive('all')->andThrow(new RuntimeException('secret-host'));

        [, $health] = $this->health();

        $this->assertSame(
            'Could not be checked (RuntimeException).',
            $health['checks']['horizon']['message']
        );
        $this->assertSame('ok', $health['checks']['database']['status']);
    }
}

class FailingJob implements ShouldQueue
{
    public function handle(): void
    {
        throw new RuntimeException('secret-token');
    }
}
