<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'integration_connections',
            function (Blueprint $table) {

                $table->uuid('id')->primary();

                $table->foreignUuid('organization_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId('created_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->string('provider', 40);

                $table->string('name', 100);

                $table->string('status', 30)
                    ->default('active');

                $table->text('secrets')->nullable();

                $table->jsonb('settings');

                $table->jsonb('scopes');

                $table->timestampTz('expires_at')
                    ->nullable();

                $table->unsignedInteger('credential_version')
                    ->default(1);

                $table->string('installation_key', 150)
                    ->nullable()
                    ->unique();

                $table->timestampsTz();

                $table->index([
                    'organization_id',
                    'provider',
                    'status',
                ]);
            }
        );

        Schema::create(
            'oauth_attempts',
            function (Blueprint $table) {

                $table->uuid('id')->primary();

                $table->foreignUuid('organization_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId('user_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->string('provider', 40);

                $table->string('connection_name', 100);

                $table->string('state_hash', 64)
                    ->unique();

                $table->string('proof_hash', 64);

                $table->text('code_verifier')->nullable();

                $table->timestampTz('expires_at');

                $table->timestampTz('consumed_at')
                    ->nullable();

                $table->timestampsTz();

                $table->index('expires_at');
            }
        );

        Schema::create(
            'connector_calls',
            function (Blueprint $table) {

                $table->uuid('id')->primary();

                $table->foreignUuid('organization_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignUuid('connection_id')
                    ->constrained('integration_connections')
                    ->restrictOnDelete();

                $table->foreignUuid('execution_id')
                    ->constrained('workflow_executions')
                    ->restrictOnDelete();

                $table->foreignUuid('node_execution_id')
                    ->unique()
                    ->constrained('node_executions')
                    ->restrictOnDelete();

                $table->string('provider', 40);

                $table->string('action', 100);

                $table->string('status', 20)
                    ->default('started');

                $table->unsignedSmallInteger('response_status')
                    ->nullable();

                $table->text('result_payload')->nullable();

                $table->string('error_code', 100)
                    ->nullable();

                $table->timestampTz('finished_at')
                    ->nullable();

                $table->timestampsTz();

                $table->index([
                    'organization_id',
                    'created_at',
                ]);

                $table->index([
                    'status',
                    'created_at',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('connector_calls');

        Schema::dropIfExists('oauth_attempts');

        Schema::dropIfExists('integration_connections');
    }
};
