<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('node_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('execution_id')
                ->constrained('workflow_executions')
                ->cascadeOnDelete();

            $table->string('node_key', 100);

            $table->string('node_type', 100);

            $table->string('status', 30)
                ->default('pending');

            $table->unsignedInteger('attempts')
                ->default(0);

            $table->unsignedInteger('max_attempts')
                ->default(3);

            $table->jsonb('input_data')->nullable();

            $table->jsonb('output_data')->nullable();

            $table->string('branch', 30)->nullable();

            $table->text('error_message')->nullable();

            $table->uuid('lease_token')->nullable();

            $table->timestampTz('lease_expires_at')
                ->nullable();

            $table->timestampTz('available_at')
                ->nullable();

            $table->timestampTz('started_at')
                ->nullable();

            $table->timestampTz('finished_at')
                ->nullable();

            $table->timestampsTz();

            $table->unique([
                'execution_id',
                'node_key',
            ]);

            $table->index([
                'status',
                'available_at',
            ]);

            $table->index([
                'status',
                'lease_expires_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('node_executions');
    }
};
