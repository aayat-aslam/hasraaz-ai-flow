<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_triggers', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->foreignUuid('workflow_id')
                ->unique()
                ->constrained('workflows')
                ->restrictOnDelete();

            $table->foreignUuid('version_id')
                ->constrained('workflow_versions')
                ->restrictOnDelete();

            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('kind', 20);

            $table->boolean('enabled')->default(false);

            $table->text('secret')->nullable();

            $table->string('cron_expression', 100)->nullable();

            $table->timestampTz('next_run_at')->nullable();

            $table->timestampTz('last_run_at')->nullable();

            $table->string('last_error', 100)->nullable();

            $table->timestampsTz();

            $table->index([
                'enabled',
                'kind',
                'next_run_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_triggers');
    }
};
