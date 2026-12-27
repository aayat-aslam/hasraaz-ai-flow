<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('name', 150);
            $table->text('description')->nullable();

            $table->string('status', 20)->default('draft');

            $table->jsonb('draft_definition')->default(
                json_encode([
                    'nodes' => [],
                    'edges' => [],
                    'settings' => [],
                ])
            );

            $table->uuid('published_version_id')->nullable();
            $table->timestampTz('published_at')->nullable();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(
                ['organization_id', 'status', 'created_at'],
                'workflows_org_status_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflows');
    }
};
