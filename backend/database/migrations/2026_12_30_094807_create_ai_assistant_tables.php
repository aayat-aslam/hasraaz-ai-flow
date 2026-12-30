<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_prompts', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('name', 150);

            $table->unsignedInteger('latest_version')
                ->default(0);

            $table->timestampTz('archived_at')
                ->nullable();

            $table->timestampsTz();

            $table->index([
                'organization_id',
                'archived_at',
            ]);
        });

        Schema::create(
            'assistant_prompt_versions',
            function (Blueprint $table) {
                $table->uuid('id')->primary();

                $table->foreignUuid('prompt_id')
                    ->constrained('assistant_prompts')
                    ->restrictOnDelete();

                $table->unsignedInteger('version');

                $table->text('instructions');

                $table->foreignId('created_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestampTz('created_at');

                $table->unique([
                    'prompt_id',
                    'version',
                ]);
            }
        );

        Schema::create(
            'assistant_generations',
            function (Blueprint $table) {
                $table->uuid('id')->primary();

                $table->foreignUuid('organization_id')
                    ->constrained('organizations')
                    ->restrictOnDelete();

                $table->foreignId('created_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->uuid('idempotency_key');

                $table->char('request_hash', 64);

                $table->string('mode', 20);

                $table->string('status', 20)
                    ->default('queued');

                $table->string('provider', 30);

                $table->unsignedBigInteger('model_catalog_id');

                $table->string('model');

                // Historical reference, not the credential secret.
                $table->uuid('credential_id');

                $table->foreignUuid('prompt_version_id')
                    ->nullable()
                    ->constrained('assistant_prompt_versions')
                    ->restrictOnDelete();

                $table->uuid('source_workflow_id')
                    ->nullable();

                $table->unsignedInteger('source_revision')
                    ->nullable();

                $table->unsignedInteger('prompt_schema_version');

                // Encrypted request and validated result.
                $table->text('request_payload');

                $table->text('result_payload')
                    ->nullable();

                $table->unsignedBigInteger('input_tokens')
                    ->nullable();

                $table->unsignedBigInteger('output_tokens')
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

                $table->unsignedInteger('latency_ms')
                    ->nullable();

                $table->string('provider_response_id')
                    ->nullable();

                $table->string('error_code', 80)
                    ->nullable();

                $table->uuid('applied_workflow_id')
                    ->nullable();

                $table->uuid('lease_token')
                    ->nullable();

                $table->timestampTz('lease_expires_at')
                    ->nullable();

                $table->timestampTz('available_at');

                $table->timestampTz('started_at')
                    ->nullable();

                $table->timestampTz('finished_at')
                    ->nullable();

                $table->timestampsTz();

                $table->unique([
                    'organization_id',
                    'created_by',
                    'idempotency_key',
                ], 'assistant_generation_idempotency');

                $table->index([
                    'status',
                    'available_at',
                ]);

                $table->index([
                    'status',
                    'lease_expires_at',
                ]);

                $table->index([
                    'organization_id',
                    'created_by',
                    'created_at',
                ]);
            }
        );

        Schema::create(
            'assistant_rate_windows',
            function (Blueprint $table) {
                $table->foreignUuid('organization_id')
                    ->constrained('organizations')
                    ->cascadeOnDelete();

                $table->string('provider', 30);

                $table->timestampTz('bucket_at');

                $table->unsignedInteger('request_count')
                    ->default(0);

                $table->primary([
                    'organization_id',
                    'provider',
                    'bucket_at',
                ], 'assistant_rate_window_pk');
            }
        );

        Schema::table(
            'billing_ai_reservations',
            function (Blueprint $table) {
                $table->string('subject_type', 30)
                    ->default('workflow_node');

                $table->index('subject_type');
            }
        );

        // The tests also run on SQLite, which has no such functions.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // "OR REPLACE", because migrate:fresh keeps functions.
        DB::unprepared("
            CREATE OR REPLACE FUNCTION hasraaz_immutable_prompt_version()
            RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION
                    'Assistant prompt versions are immutable';
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        DB::unprepared('
            CREATE TRIGGER assistant_prompt_versions_immutable
            BEFORE UPDATE OR DELETE
            ON assistant_prompt_versions
            FOR EACH ROW
            EXECUTE FUNCTION
                hasraaz_immutable_prompt_version();
        ');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('
                DROP TRIGGER IF EXISTS
                    assistant_prompt_versions_immutable
                ON assistant_prompt_versions
            ');

            DB::unprepared('
                DROP FUNCTION IF EXISTS
                    hasraaz_immutable_prompt_version()
            ');
        }

        Schema::table(
            'billing_ai_reservations',
            function (Blueprint $table) {
                $table->dropIndex(['subject_type']);

                $table->dropColumn('subject_type');
            }
        );

        Schema::dropIfExists('assistant_rate_windows');

        Schema::dropIfExists('assistant_generations');

        Schema::dropIfExists(
            'assistant_prompt_versions'
        );

        Schema::dropIfExists('assistant_prompts');
    }
};
