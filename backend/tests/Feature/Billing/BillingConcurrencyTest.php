<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingUsage;
use App\Services\OrganizationService;
use Closure;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;
use Throwable;

/**
 * Several processes doing the same at the same moment. The other tests use
 * SQLite in memory, which only one process can see and which has no row locks.
 * These create a PostgreSQL database of their own and drop it afterwards.
 */
class BillingConcurrencyTest extends TestCase
{
    private const PROCESSES = 8;

    private string $organizationId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Needs the pcntl and posix extensions.');
        }

        // Never the database of the app: always a new one with a random name.
        $name = 'billing_race_'.Str::lower(Str::random(12));
        $server = [
            ...config('database.connections.pgsql'),
            'url' => null,
            'database' => 'postgres',
        ];
        config([
            'database.connections.race_server' => $server,
            'database.connections.race' => [...$server, 'database' => $name],
        ]);

        try {
            DB::connection('race_server')->getPdo();
        } catch (PDOException) {
            $this->markTestSkipped('Needs a running PostgreSQL.');
        }

        DB::connection('race_server')->statement("CREATE DATABASE {$name}");
        $this->beforeApplicationDestroyed(function () use ($name) {
            DB::purge('race');
            DB::connection('race_server')
                ->statement("DROP DATABASE IF EXISTS {$name} WITH (FORCE)");
            DB::purge('race_server');
        });

        config(['database.default' => 'race']);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->seed(RolePermissionSeeder::class);

        $this->organizationId = (string) app(OrganizationService::class)
            ->createForUser(User::factory()->create(), 'Race')->id;
    }

    /**
     * Runs $attempt in every process at once.
     *
     * @return array<string, int> how often each outcome happened
     */
    private function race(Closure $attempt): array
    {
        $file = tempnam(sys_get_temp_dir(), 'race');
        $start = microtime(true) + 0.5;
        $children = [];

        // A connection must not be shared with the children.
        DB::purge('race');
        DB::purge('race_server');

        for ($i = 0; $i < self::PROCESSES; $i++) {
            $child = pcntl_fork();

            if ($child === 0) {
                try {
                    DB::connection()->getPdo();
                    usleep((int) max(0, ($start - microtime(true)) * 1e6));
                    $attempt();
                    $outcome = 'ok';
                } catch (HttpExceptionInterface $exception) {
                    $outcome = (string) $exception->getStatusCode();
                } catch (Throwable $exception) {
                    $outcome = $exception::class;
                }

                file_put_contents($file, "{$outcome}\n", FILE_APPEND | LOCK_EX);

                // Ends without running the rest of the tests again.
                posix_kill(posix_getpid(), SIGKILL);
            }

            $this->assertGreaterThan(0, $child, 'Could not start a process.');
            $children[] = $child;
        }

        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }

        $outcomes = array_count_values(file($file, FILE_IGNORE_NEW_LINES));
        unlink($file);
        ksort($outcomes);

        return $outcomes;
    }

    public function test_runs_at_the_same_time_stay_within_the_limit(): void
    {
        DB::table('billing_plans')->where('code', 'trial')
            ->update(['execution_limit' => 3]);

        $outcomes = $this->race(fn () => DB::transaction(function () {
            app(BillingUsage::class)->reserveExecution($this->organizationId);
            usleep(20000);
        }));

        $this->assertEquals(['ok' => 3, '429' => 5], $outcomes);
        $this->assertSame(
            3,
            DB::table('billing_usage_months')->sole()->execution_count
        );
    }

    public function test_ai_calls_at_the_same_time_stay_within_the_limit(): void
    {
        DB::table('billing_plans')->where('code', 'trial')
            ->update(['ai_token_limit' => 300]);

        $outcomes = $this->race(fn () => DB::transaction(function () {
            app(BillingUsage::class)->reserveAi(
                $this->organizationId, (string) Str::uuid(), 50, 50, 1000, 1000
            );
            usleep(20000);
        }));

        $this->assertEquals(['ok' => 3, '429' => 5], $outcomes);
        $this->assertSame(
            300,
            DB::table('billing_usage_months')->sole()->ai_tokens_reserved
        );
    }

    public function test_checkouts_at_the_same_time_create_one_subscription(): void
    {
        config([
            'billing.razorpay.key_id' => 'rzp_test_example',
            'billing.razorpay.key_secret' => 'test-secret',
            'billing.prices.starter.razorpay.external_id' => 'plan_1',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            '*/plans/*' => Http::response([
                'id' => 'plan_1', 'period' => 'monthly', 'interval' => 1,
                'item' => ['amount' => 9900, 'currency' => 'INR'],
            ]),
            '*/subscriptions' => Http::response([
                'id' => 'sub_1', 'short_url' => 'https://rzp.io/i/checkout',
            ]),
        ]);

        $outcomes = $this->race(fn () => app(BillingService::class)->checkout(
            $this->organizationId, 'starter', 'razorpay', (string) Str::uuid()
        ));

        $this->assertEquals(['ok' => 1, '409' => 7], $outcomes);
        $this->assertSame(
            'pending',
            DB::table('billing_subscriptions')->sole()->status
        );
    }
}
