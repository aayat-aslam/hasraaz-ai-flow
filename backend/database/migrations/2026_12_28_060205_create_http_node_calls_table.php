<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('http_node_calls', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignUuid('execution_id')
                ->constrained('workflow_executions')
                ->restrictOnDelete();

            $table->foreignUuid('node_execution_id')
                ->unique()
                ->constrained('node_executions')
                ->restrictOnDelete();

            $table->string('method', 10);

            $table->string('destination_host', 253);

            $table->string('status', 20)
                ->default('started');

            $table->unsignedSmallInteger('response_status')
                ->nullable();

            $table->text('result_payload')->nullable();

            $table->string('error_code', 100)->nullable();

            $table->timestampTz('finished_at')->nullable();

            $table->timestampsTz();

            $table->index([
                'organization_id',
                'created_at',
            ]);

            $table->index([
                'status',
                'created_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('http_node_calls');
    }
};
