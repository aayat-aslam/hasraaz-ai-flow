<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_plans', function (Blueprint $table) {
            $table->string('code', 32)->primary();
            $table->string('name');
            $table->unsignedBigInteger('execution_limit');
            $table->unsignedBigInteger('ai_token_limit');
            $table->unsignedBigInteger('ai_cost_limit_micros');
            $table->boolean('enabled')->default(true);
        });

        Schema::create('billing_accounts', function (Blueprint $table) {
            $table->foreignUuid('organization_id')
                ->primary()
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->timestampTz('trial_started_at');
            $table->timestampTz('trial_ends_at');

            $table->timestampsTz();
        });

        Schema::create('billing_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->string('plan_code', 32);

            $table->foreign('plan_code')
                ->references('code')
                ->on('billing_plans')
                ->restrictOnDelete();

            $table->string('provider', 20);
            $table->string('provider_price_id');
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');

            $table->uuid('idempotency_key');

            $table->string('status', 30)->default('creating');
            $table->string('provider_status', 40)->nullable();

            $table->boolean('is_open')->default(true);

            $table->string('checkout_ref')->nullable();
            $table->string('subscription_ref')->nullable();
            $table->text('checkout_url')->nullable();

            $table->timestampTz('paid_until')->nullable();
            $table->timestampTz('last_verified_at')->nullable();

            $table->string('cancel_state', 20)->default('none');

            $table->timestampTz('next_sync_at')->nullable();
            $table->unsignedBigInteger('sync_version')->default(0);

            $table->uuid('lease_token')->nullable();
            $table->timestampTz('lease_expires_at')->nullable();

            $table->timestampsTz();

            $table->unique([
                'organization_id',
                'idempotency_key',
            ]);

            $table->unique(['provider', 'checkout_ref']);
            $table->unique(['provider', 'subscription_ref']);

            $table->index(['is_open', 'next_sync_at']);
        });

        // PostgreSQL partial unique index.
        // Blocks simultaneous subscriptions, including pending checkout.
        DB::statement('
            CREATE UNIQUE INDEX billing_one_open_subscription
            ON billing_subscriptions (organization_id)
            WHERE is_open = true
        ');

        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('subscription_id')
                ->constrained('billing_subscriptions')
                ->restrictOnDelete();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->string('provider', 20);
            $table->string('external_id');
            $table->string('number')->nullable();

            $table->string('status', 40);
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_paid_minor');

            $table->timestampTz('period_start')->nullable();
            $table->timestampTz('period_end')->nullable();

            $table->text('hosted_url')->nullable();

            $table->timestampsTz();

            $table->unique(['provider', 'external_id']);
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('billing_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id');
            $table->string('event_type');
            $table->string('resource_ref')->nullable();
            $table->timestampTz('received_at');

            $table->unique(['provider', 'event_id']);
        });

        Schema::create('billing_usage_months', function (Blueprint $table) {
            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->date('period');

            $table->unsignedBigInteger('execution_count')->default(0);

            $table->unsignedBigInteger('ai_used_tokens')->default(0);
            $table->unsignedBigInteger('ai_used_cost_micros')->default(0);

            $table->unsignedBigInteger('ai_reserved_tokens')->default(0);
            $table->unsignedBigInteger('ai_reserved_cost_micros')->default(0);

            $table->timestampsTz();

            $table->primary(['organization_id', 'period']);
        });

        Schema::create(
            'billing_ai_reservations',
            function (Blueprint $table) {
                $table->uuid('node_execution_id')->primary();

                $table->foreignUuid('organization_id')
                    ->constrained('organizations')
                    ->restrictOnDelete();

                $table->date('period');

                $table->unsignedBigInteger('reserved_tokens');
                $table->unsignedBigInteger('reserved_cost_micros');

                $table->unsignedBigInteger('input_price_micros');
                $table->unsignedBigInteger('output_price_micros');

                $table->unsignedBigInteger('actual_tokens')->nullable();
                $table->unsignedBigInteger('actual_cost_micros')->nullable();

                $table->string('status', 20)->default('reserved');

                $table->timestampsTz();

                $table->foreign(['organization_id', 'period'])
                    ->references(['organization_id', 'period'])
                    ->on('billing_usage_months')
                    ->restrictOnDelete();
            }
        );

        DB::table('billing_plans')->insert([
            [
                'code' => 'trial',
                'name' => 'Free Trial',
                'execution_limit' => 100,
                'ai_token_limit' => 50000,
                'ai_cost_limit_micros' => 1000000,
            ],
            [
                'code' => 'starter',
                'name' => 'Starter',
                'execution_limit' => 2000,
                'ai_token_limit' => 1000000,
                'ai_cost_limit_micros' => 5000000,
            ],
            [
                'code' => 'pro',
                'name' => 'Professional',
                'execution_limit' => 10000,
                'ai_token_limit' => 5000000,
                'ai_cost_limit_micros' => 15000000,
            ],
            [
                'code' => 'business',
                'name' => 'Business',
                'execution_limit' => 50000,
                'ai_token_limit' => 20000000,
                'ai_cost_limit_micros' => 50000000,
            ],
        ]);

        // Existing Phase 1-9 organizations receive a new
        // 14-day trial when Phase 10 is deployed.
        foreach (DB::table('organizations')->pluck('id') as $id) {
            DB::table('billing_accounts')->insert([
                'organization_id' => $id,
                'trial_started_at' => now(),
                'trial_ends_at' => now()->addDays(14),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_ai_reservations');
        Schema::dropIfExists('billing_usage_months');
        Schema::dropIfExists('billing_webhook_events');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('billing_subscriptions');
        Schema::dropIfExists('billing_accounts');
        Schema::dropIfExists('billing_plans');
    }
};
