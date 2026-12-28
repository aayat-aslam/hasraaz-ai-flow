<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Triggers also see bulk updates, which skip Laravel's model events. The
 * history is saved or rolled back together with the change it describes.
 *
 * On SQLite, a later migration that rebuilds one of these tables also drops
 * its triggers and has to install them again.
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'execution_created_event' => 'workflow_executions',
        'execution_status_event' => 'workflow_executions',
        'node_status_event' => 'node_executions',
        'execution_event_delivery' => 'execution_events',
    ];

    public function up(): void
    {
        $now = match (DB::getDriverName()) {
            'pgsql' => 'clock_timestamp()',
            'sqlite' => "strftime('%Y-%m-%d %H:%M:%f', 'now')",
            default => throw new RuntimeException(
                'Execution monitoring needs PostgreSQL or SQLite.'
            ),
        };

        $this->install('execution_created_event', 'INSERT', null, "
            INSERT INTO execution_events (
                organization_id, execution_id, event_type,
                to_status, occurred_at
            ) VALUES (
                NEW.organization_id, NEW.id, 'execution.' || NEW.status,
                NEW.status, {$now}
            );
        ");

        $this->install(
            'execution_status_event',
            'UPDATE OF status',
            'OLD.status <> NEW.status',
            "
            INSERT INTO execution_events (
                organization_id, execution_id, event_type,
                from_status, to_status, error_message, occurred_at
            ) VALUES (
                NEW.organization_id, NEW.id, 'execution.' || NEW.status,
                OLD.status, NEW.status, NEW.error_message, {$now}
            );
        "
        );

        // Nodes always start as pending, so creating them is not an event.
        // While a node runs again, it still holds the error of the last try.
        $this->install(
            'node_status_event',
            'UPDATE OF status',
            'OLD.status <> NEW.status',
            "
            INSERT INTO execution_events (
                organization_id, execution_id, node_execution_id, event_type,
                node_key, from_status, to_status, attempt,
                error_message, occurred_at
            )
            SELECT
                workflow_executions.organization_id, NEW.execution_id, NEW.id,
                'node.' || NEW.status, NEW.node_key, OLD.status, NEW.status,
                NEW.attempts,
                CASE WHEN NEW.status IN ('retry_wait', 'failed', 'cancelled')
                    THEN NEW.error_message END,
                {$now}
            FROM workflow_executions
            WHERE workflow_executions.id = NEW.execution_id;
        "
        );

        $this->install('execution_event_delivery', 'INSERT', null, '
            INSERT INTO execution_event_deliveries (
                event_id, status, attempts, available_at,
                created_at, updated_at
            ) VALUES (
                NEW.id, \'pending\', 0, NEW.occurred_at,
                NEW.occurred_at, NEW.occurred_at
            );
        ');
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $name => $table) {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("DROP TRIGGER IF EXISTS {$name} ON {$table}");
                DB::unprepared("DROP FUNCTION IF EXISTS {$name}()");
            } else {
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            }
        }
    }

    private function install(
        string $name,
        string $event,
        ?string $condition,
        string $statement
    ): void {
        $table = self::TRIGGERS[$name];
        $when = $condition ? "WHEN ({$condition})" : '';
        $trigger = "CREATE TRIGGER {$name}
            AFTER {$event} ON {$table}
            FOR EACH ROW {$when}";

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("{$trigger} BEGIN {$statement} END;");

            return;
        }

        DB::unprepared("
            CREATE OR REPLACE FUNCTION {$name}()
            RETURNS TRIGGER AS \$\$
            BEGIN
                {$statement}

                RETURN NULL;
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        DB::unprepared("{$trigger} EXECUTE FUNCTION {$name}();");
    }
};
