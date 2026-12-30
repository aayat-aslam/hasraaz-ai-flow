<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->unsignedInteger('latest_version')
                ->default(0);

            $table->uuid('marketplace_version_id')
                ->nullable();

            $table->timestampTz('archived_at')
                ->nullable();

            $table->timestampsTz();

            $table->index([
                'organization_id',
                'archived_at',
            ]);
        });

        Schema::create(
            'workflow_template_versions',
            function (Blueprint $table) {
                $table->uuid('id')->primary();

                $table->foreignUuid('template_id')
                    ->constrained('workflow_templates')
                    ->restrictOnDelete();

                $table->unsignedInteger('version');

                $table->string('name', 150);

                $table->text('description')->nullable();

                $table->string('category', 50);

                $table->jsonb('definition');

                $table->char('checksum', 64);

                $table->foreignId('created_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestampTz('created_at');

                $table->unique([
                    'template_id',
                    'version',
                ]);

                $table->unique([
                    'template_id',
                    'id',
                ]);
            }
        );

        Schema::table(
            'workflow_templates',
            function (Blueprint $table) {
                $table->foreign(
                    ['id', 'marketplace_version_id'],
                    'template_marketplace_version_fk'
                )
                    ->references(['template_id', 'id'])
                    ->on('workflow_template_versions')
                    ->restrictOnDelete();
            }
        );

        Schema::create(
            'workflow_template_shares',
            function (Blueprint $table) {
                $table->uuid('template_id');

                $table->foreignUuid('recipient_organization_id')
                    ->constrained('organizations')
                    ->cascadeOnDelete();

                $table->uuid('version_id');

                $table->foreignId('granted_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestampsTz();

                $table->primary([
                    'template_id',
                    'recipient_organization_id',
                ], 'template_share_pk');

                $table->foreign(
                    ['template_id', 'version_id'],
                    'template_share_version_fk'
                )
                    ->references(['template_id', 'id'])
                    ->on('workflow_template_versions')
                    ->restrictOnDelete();

                $table->index('recipient_organization_id');
            }
        );

        Schema::create('workflow_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignUuid('workflow_id')
                ->constrained('workflows')
                ->restrictOnDelete();

            $table->uuid('idempotency_key');

            $table->char('request_hash', 64);

            $table->string('source_type', 20);

            $table->uuid('template_version_id')
                ->nullable();

            $table->foreign('template_version_id')
                ->references('id')
                ->on('workflow_template_versions')
                ->restrictOnDelete();

            $table->timestampTz('created_at');

            $table->unique([
                'organization_id',
                'created_by',
                'idempotency_key',
            ], 'workflow_import_idempotency_unique');
        });

        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->jsonb('source_definition')
                ->nullable();

            $table->jsonb('subflow_dependencies')
                ->nullable();
        });

        // The model refuses changes too. This also stops direct queries, but
        // the tests run on SQLite, which has no such functions.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // "OR REPLACE", because migrate:fresh keeps functions.
        DB::unprepared("
            CREATE OR REPLACE FUNCTION hasraaz_immutable_template_version()
            RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION
                    'Workflow template versions are immutable';
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        DB::unprepared('
            CREATE TRIGGER workflow_template_versions_immutable
            BEFORE UPDATE OR DELETE
            ON workflow_template_versions
            FOR EACH ROW
            EXECUTE FUNCTION
                hasraaz_immutable_template_version();
        ');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('
                DROP TRIGGER IF EXISTS
                    workflow_template_versions_immutable
                ON workflow_template_versions
            ');

            DB::unprepared('
                DROP FUNCTION IF EXISTS
                    hasraaz_immutable_template_version()
            ');
        }

        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->dropColumn([
                'source_definition',
                'subflow_dependencies',
            ]);
        });

        Schema::dropIfExists('workflow_imports');

        Schema::dropIfExists(
            'workflow_template_shares'
        );

        Schema::table('workflow_templates', function (Blueprint $table) {
            $table->dropForeign(
                'template_marketplace_version_fk'
            );
        });

        Schema::dropIfExists(
            'workflow_template_versions'
        );

        Schema::dropIfExists('workflow_templates');
    }
};
