<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignUuid('workflow_id')
                ->constrained('workflows')
                ->restrictOnDelete();

            $table->foreignUuid('workflow_version_id')
                ->constrained('workflow_versions')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->unsignedInteger('version_number');

            $table->string('trigger_type', 30)
                ->default('manual');

            $table->string('status', 30)
                ->default('queued');

            $table->uuid('idempotency_key');

            $table->string('request_hash', 64);

            $table->jsonb('input_data');

            $table->jsonb('output_data')->nullable();

            $table->text('error_message')->nullable();

            $table->timestampTz('started_at')->nullable();

            $table->timestampTz('finished_at')->nullable();

            $table->timestampsTz();

            $table->unique(
                [
                    'organization_id',
                    'workflow_id',
                    'idempotency_key',
                ],
                'workflow_execution_idempotency_unique'
            );

            $table->index([
                'organization_id',
                'created_at',
            ]);

            $table->index([
                'organization_id',
                'status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_executions');
    }
};
