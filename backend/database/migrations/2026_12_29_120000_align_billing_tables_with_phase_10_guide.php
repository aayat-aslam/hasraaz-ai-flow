<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables, columns and plan limits of the Phase 10 guide. Nothing is
 * created again, so subscriptions, invoices and usage stay.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'billing_subscriptions' => [
            'provider_price_id' => 'price_reference',
            'checkout_ref' => 'checkout_reference',
            'subscription_ref' => 'subscription_reference',
        ],
        'billing_webhook_events' => [
            'resource_ref' => 'remote_reference',
        ],
        'billing_usage_months' => [
            'period' => 'period_start',
            'ai_used_tokens' => 'ai_tokens_used',
            'ai_reserved_tokens' => 'ai_tokens_reserved',
            'ai_used_cost_micros' => 'ai_cost_used_micros',
            'ai_reserved_cost_micros' => 'ai_cost_reserved_micros',
        ],
        'billing_ai_reservations' => [
            'period' => 'period_start',
        ],
    ];

    // Runs, AI tokens and AI cost: before, then in the guide.
    private const LIMITS = [
        'trial' => [[100, 50000, 1000000], [100, 100000, 2000000]],
        'starter' => [[2000, 1000000, 5000000], [2000, 2000000, 15000000]],
        'professional' => [[10000, 5000000, 15000000], [20000, 10000000, 50000000]],
    ];

    private const COUNTERS = [
        'execution_count',
        'ai_tokens_used',
        'ai_tokens_reserved',
        'ai_cost_used_micros',
        'ai_cost_reserved_micros',
    ];

    public function up(): void
    {
        $this->deleteWithOrganization('billing_accounts', true);
        $this->deleteWithOrganization('billing_usage_months', true);

        Schema::rename('billing_accounts', 'organization_billing');

        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $from => $to) {
                    $blueprint->renameColumn($from, $to);
                }
            });
        }

        Schema::table('billing_plans', function (Blueprint $table) {
            $table->timestampsTz();
        });

        Schema::table('billing_webhook_events', function (Blueprint $table) {
            // Unknown for events received before.
            $table->char('payload_hash', 64)->nullable();
        });

        $this->renamePlan('pro', 'professional');
        $this->setLimits(1);

        DB::table('billing_plans')->update([
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // SQLite, which the tests use, can't add a check to a table.
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::COUNTERS as $column) {
                DB::statement("
                    ALTER TABLE billing_usage_months
                    ADD CONSTRAINT billing_{$column}_nonnegative
                    CHECK ({$column} >= 0)
                ");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::COUNTERS as $column) {
                DB::statement("
                    ALTER TABLE billing_usage_months
                    DROP CONSTRAINT billing_{$column}_nonnegative
                ");
            }
        }

        $this->setLimits(0);
        $this->renamePlan('professional', 'pro');

        Schema::table('billing_webhook_events', function (Blueprint $table) {
            $table->dropColumn('payload_hash');
        });

        Schema::table('billing_plans', function (Blueprint $table) {
            $table->dropColumn(['created_at', 'updated_at']);
        });

        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $from => $to) {
                    $blueprint->renameColumn($to, $from);
                }
            });
        }

        Schema::rename('organization_billing', 'billing_accounts');

        $this->deleteWithOrganization('billing_usage_months', false);
        $this->deleteWithOrganization('billing_accounts', false);
    }

    private function deleteWithOrganization(string $table, bool $delete): void
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropForeign(['organization_id']);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($delete) {
            $key = $blueprint->foreign('organization_id')
                ->references('id')
                ->on('organizations');

            $delete ? $key->cascadeOnDelete() : $key->restrictOnDelete();
        });
    }

    /** Subscriptions point at the code, so it can't simply be changed. */
    private function renamePlan(string $from, string $to): void
    {
        $plan = (array) DB::table('billing_plans')->where('code', $from)->sole();

        DB::table('billing_plans')->insert([...$plan, 'code' => $to]);

        DB::table('billing_subscriptions')
            ->where('plan_code', $from)
            ->update(['plan_code' => $to]);

        DB::table('billing_plans')->where('code', $from)->delete();
    }

    private function setLimits(int $version): void
    {
        foreach (self::LIMITS as $code => $limits) {
            DB::table('billing_plans')->where('code', $code)->update([
                'execution_limit' => $limits[$version][0],
                'ai_token_limit' => $limits[$version][1],
                'ai_cost_limit_micros' => $limits[$version][2],
            ]);
        }
    }
};
