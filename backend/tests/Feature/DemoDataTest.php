<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\User;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function snapshot(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->reject(fn ($table) => $table === 'sqlite_sequence')
            ->mapWithKeys(fn ($table) => [
                $table => DB::table($table)->get()->map(fn ($row) => json_encode($row))->sort()->values()->all(),
            ])->all();
    }

    // Nothing in the app writes to these yet.
    private const UNUSED = [
        'billing_subscriptions', 'billing_invoices', 'billing_webhook_events',
        'billing_usage_months', 'billing_ai_reservations',
        'assistant_prompts', 'assistant_prompt_versions',
        'assistant_generations', 'assistant_rate_windows',
    ];

    public function test_it_fills_every_table_and_removes_only_its_own_rows(): void
    {
        $user = User::factory()->create();
        app(OrganizationService::class)->createForUser($user, 'Real');
        AiModel::create(['provider' => 'openai', 'model' => 'gpt-4.1', 'name' => 'Mine']);
        $before = $this->snapshot();

        $this->artisan('demo:data')->assertSuccessful();

        // The demo organizations can run workflows.
        $this->assertSame(0, DB::table('organization_billing')
            ->where('trial_ends_at', '<', now()->addDays(13))->count());

        foreach ($this->snapshot() as $table => $rows) {
            if (! in_array($table, self::UNUSED, true)) {
                $this->assertNotEmpty($rows, $table);
            }

            $this->assertSame([], array_diff($before[$table], $rows), $table);
        }

        $statuses = fn (string $table) => DB::table($table)
            ->distinct()->orderBy('status')->pluck('status')->all();
        $this->assertSame(['cancelled', 'failed', 'running', 'succeeded'], $statuses('workflow_executions'));
        $this->assertSame(['completed', 'failed', 'rejected', 'started', 'unknown'], $statuses('ai_calls'));

        $this->assertSame(['completed', 'failed', 'unknown'], $statuses('connector_calls'));

        $this->assertSame(
            ['invalid_or_incomplete_output', 'output_limit_reached'],
            DB::table('ai_calls')->where('status', 'failed')
                ->orderBy('error_code')->pluck('error_code')->all()
        );

        // Nothing is left for the real worker to pick up.
        $this->assertSame(0, DB::table('node_executions')
            ->whereIn('status', ['ready', 'retry_wait'])->count());
        $this->assertSame(0, DB::table('node_executions')->where('status', 'running')
            ->where('lease_expires_at', '<', now()->addYear())->count());

        $this->assertSame(['delivered'], DB::table('execution_event_deliveries')
            ->distinct()->pluck('status')->all());

        // The history of every run ends with the status it has now.
        foreach (DB::table('workflow_executions')->get() as $run) {
            $last = DB::table('execution_events')->where('execution_id', $run->id)
                ->whereNull('node_execution_id')->orderByDesc('id')->first();
            $this->assertSame($run->status, $last->to_status);
            $this->assertSame(
                substr($run->created_at, 0, 10),
                substr($last->occurred_at, 0, 10)
            );
        }

        // Running it twice changes nothing.
        $created = $this->snapshot();
        $this->artisan('demo:data')->assertSuccessful();
        $this->assertSame($created, $this->snapshot());

        // Usage of a demo organization must not stop its removal.
        DB::table('billing_usage_months')->insert([
            'organization_id' => DB::table('organizations')
                ->where('name', 'Demo Company')->value('id'),
            'period_start' => now()->startOfMonth()->toDateString(),
        ]);

        $this->artisan('demo:data --remove')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());

        if (DB::getDriverName() === 'pgsql') {
            foreach (['workflow_versions', 'workflow_template_versions'] as $table) {
                $this->assertSame('O', DB::table('pg_trigger')
                    ->where('tgname', "{$table}_immutable")
                    ->value('tgenabled'), "{$table} must be protected again.");
            }
        }
    }

    public function test_usage_can_be_added_to_a_real_organization(): void
    {
        $user = User::factory()->create(['email' => 'ann@example.com']);
        $organization = app(OrganizationService::class)->createForUser($user, 'Real');
        $service = app(WorkflowService::class);
        // Only named like demo data, so it must stay.
        $service->create($organization->id, $user->id, ['name' => 'Mine (demo)']);
        AiCredential::create([
            'organization_id' => $organization->id, 'created_by' => $user->id,
            'provider' => 'openai', 'name' => 'Mine (demo)',
            'api_key' => 'my-real-key', 'enabled' => true,
        ]);
        $before = $this->snapshot();

        $this->artisan('demo:data --for=ann@example.com')->assertSuccessful();
        $created = $this->snapshot();

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/ai/usage', ['X-Organization-Id' => $organization->id])
            ->assertOk()
            // Enough for more than one page.
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', fn (int $last) => $last > 1)
            ->assertJsonPath('summary.calls', 36)
            ->assertJsonPath('summary.completed', 32);
        $this->assertDatabaseMissing('users', ['email' => 'owner@demo.test']);
        $this->assertSame(0, DB::table('workflow_executions')
            ->whereIn('status', ['queued', 'running'])->count());

        $this->artisan('demo:data --for=ann@example.com')->assertSuccessful();
        $this->assertSame($created, $this->snapshot());

        // Still recognised after a rename.
        DB::table('workflows')->where('name', 'Email summary (demo)')
            ->update(['name' => 'Renamed']);

        $this->artisan('demo:data --remove')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_usage_needs_an_existing_account(): void
    {
        $this->artisan('demo:data --for=nobody@example.com')->assertFailed();
        $this->assertDatabaseCount('ai_models', 0);
    }

    public function test_demo_login_works(): void
    {
        $this->artisan('demo:data')->assertSuccessful();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@demo.test',
            'password' => 'demo-password',
        ])->assertOk();
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('demo:data')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
