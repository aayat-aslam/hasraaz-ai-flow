<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('workflow_id')
                ->constrained('workflows')
                ->cascadeOnDelete();

            $table->unsignedInteger('version');

            $table->jsonb('definition');

            $table->string('checksum', 64);

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('published_at');

            $table->unique(
                ['workflow_id', 'version'],
                'workflow_versions_number_unique'
            );

            $table->index(['workflow_id', 'published_at']);
        });

        Schema::table('workflows', function (Blueprint $table) {
            $table->foreign('published_version_id')
                ->references('id')
                ->on('workflow_versions')
                ->nullOnDelete();
        });

        // Names are unique per organization, ignoring archived workflows.
        // This must come after the foreign key above: adding one makes
        // SQLite rebuild the table, which would drop the WHERE clause.
        DB::statement('
            CREATE UNIQUE INDEX workflows_org_name_unique
            ON workflows (organization_id, name)
            WHERE deleted_at IS NULL
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS workflows_org_name_unique');

        Schema::table('workflows', function (Blueprint $table) {
            $table->dropForeign(['published_version_id']);
        });

        Schema::dropIfExists('workflow_versions');
    }
};
