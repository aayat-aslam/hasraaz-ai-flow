<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('provider', 30);

            $table->string('name', 150);

            // Encrypted Laravel cast requires a TEXT column.
            $table->text('api_key')->nullable();

            $table->boolean('enabled')->default(true);

            $table->timestampsTz();

            $table->index([
                'organization_id',
                'provider',
                'enabled',
            ]);
        });

        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();

            $table->string('provider', 30);

            $table->string('model', 150);

            $table->string('name', 150);

            $table->boolean('supports_structured_output')
                ->default(false);

            $table->unsignedInteger('max_output_tokens')
                ->default(2048);

            // Micro-USD per one million tokens.
            $table->unsignedBigInteger(
                'input_price_micros_per_million'
            )->nullable();

            $table->unsignedBigInteger(
                'output_price_micros_per_million'
            )->nullable();

            $table->boolean('enabled')->default(true);

            $table->timestampsTz();

            $table->unique(['provider', 'model']);
        });

        Schema::create('ai_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignUuid('execution_id')
                ->constrained('workflow_executions')
                ->restrictOnDelete();

            $table->foreignUuid('node_execution_id')
                ->constrained('node_executions')
                ->restrictOnDelete();

            $table->foreignUuid('credential_id')
                ->constrained('ai_credentials')
                ->restrictOnDelete();

            $table->string('provider', 30);

            $table->string('model', 150);

            $table->string('provider_response_id', 255)
                ->nullable();

            $table->string('status', 30)
                ->default('started');

            $table->string('error_code', 100)
                ->nullable();

            $table->unsignedBigInteger('input_tokens')
                ->nullable();

            $table->unsignedBigInteger('output_tokens')
                ->nullable();

            $table->unsignedBigInteger('cached_input_tokens')
                ->nullable();

            $table->unsignedBigInteger('cache_creation_tokens')
                ->nullable();

            $table->unsignedBigInteger(
                'input_price_micros_per_million'
            )->nullable();

            $table->unsignedBigInteger(
                'output_price_micros_per_million'
            )->nullable();

            $table->unsignedBigInteger(
                'estimated_cost_micros'
            )->nullable();

            // Encrypted recovery copy of a completed result.
            $table->text('result_payload')->nullable();

            $table->integer('latency_ms')->nullable();

            $table->timestampTz('finished_at')->nullable();

            $table->timestampsTz();

            // One provider submission per logical AI node.
            $table->unique('node_execution_id');

            $table->index([
                'organization_id',
                'created_at',
            ]);

            $table->index([
                'status',
                'created_at',
            ]);
        });

        Schema::create('ai_rate_windows', function (Blueprint $table) {
            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->cascadeOnDelete();

            $table->string('provider', 30);

            $table->timestampTz('bucket');

            $table->unsignedInteger('requests')
                ->default(0);

            $table->primary([
                'organization_id',
                'provider',
                'bucket',
            ]);

            $table->index('bucket');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rate_windows');

        Schema::dropIfExists('ai_calls');

        Schema::dropIfExists('ai_models');

        Schema::dropIfExists('ai_credentials');
    }
};
