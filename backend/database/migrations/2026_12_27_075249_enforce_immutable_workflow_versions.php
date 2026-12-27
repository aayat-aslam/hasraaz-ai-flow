<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The trigger uses PL/pgSQL. On other databases, such as SQLite
        // in the tests, the WorkflowVersion model still blocks changes.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared("
            CREATE OR REPLACE FUNCTION prevent_workflow_version_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION
                    'Published workflow versions are immutable';
            END;
            $$ LANGUAGE plpgsql;
        ");

        DB::unprepared("
            CREATE TRIGGER workflow_versions_immutable
            BEFORE UPDATE OR DELETE ON workflow_versions
            FOR EACH ROW
            EXECUTE FUNCTION prevent_workflow_version_mutation();
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared("
            DROP TRIGGER IF EXISTS workflow_versions_immutable
            ON workflow_versions;
        ");

        DB::unprepared("
            DROP FUNCTION IF EXISTS
            prevent_workflow_version_mutation();
        ");
    }
};
