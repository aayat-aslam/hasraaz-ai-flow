<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per status change, written by database triggers. It never
        // holds node input or output, only the message the user already sees.
        Schema::create('execution_events', function (Blueprint $table) {
            // Counts up, so a client can ask for everything after the last
            // event it has seen of an execution.
            $table->id();

            $table->foreignUuid('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignUuid('execution_id')
                ->constrained('workflow_executions')
                ->cascadeOnDelete();

            // Empty when the execution itself changed.
            $table->foreignUuid('node_execution_id')
                ->nullable()
                ->index()
                ->constrained('node_executions')
                ->cascadeOnDelete();

            // The new status with its subject, such as "node.running".
            $table->string('event_type', 50);

            $table->string('node_key', 100)->nullable();

            $table->string('from_status', 30)->nullable();

            $table->string('to_status', 30);

            $table->unsignedInteger('attempt')->nullable();

            $table->text('error_message')->nullable();

            $table->timestampTz('occurred_at', 3);

            $table->index(['execution_id', 'id']);

            $table->index(['organization_id', 'occurred_at']);
        });

        // Written together with its event, so a message can't get lost when
        // the WebSocket server or a worker is down.
        Schema::create('execution_event_deliveries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('event_id')
                ->unique()
                ->constrained('execution_events')
                ->cascadeOnDelete();

            // pending, sending, delivered or failed
            $table->string('status', 20)->default('pending');

            $table->unsignedInteger('attempts')->default(0);

            $table->timestampTz('available_at');

            $table->uuid('lease_token')->nullable();

            $table->timestampTz('lease_expires_at')->nullable();

            $table->text('last_error')->nullable();

            $table->timestampTz('delivered_at')->nullable();

            $table->timestampsTz();

            $table->index(['status', 'available_at']);

            $table->index(['status', 'lease_expires_at']);
        });

        // Repeats of the same problem are counted on one row.
        Schema::create('monitoring_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Empty for a problem of the platform, such as a stopped worker.
            $table->foreignUuid('organization_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignUuid('workflow_id')
                ->nullable()
                ->index()
                ->constrained()
                ->nullOnDelete();

            $table->foreignUuid('last_execution_id')
                ->nullable()
                ->index()
                ->constrained('workflow_executions')
                ->nullOnDelete();

            // SHA-256 of what makes it the same problem. It has to include the
            // organization, or two of them would share an incident.
            $table->string('fingerprint', 64)->unique();

            $table->string('type', 60);

            // warning, error or critical
            $table->string('severity', 20)->default('error');

            // open or resolved
            $table->string('status', 20)->default('open');

            $table->text('message');

            $table->unsignedBigInteger('occurrences')->default(1);

            $table->timestampTz('first_seen_at');

            $table->timestampTz('last_seen_at');

            $table->timestampTz('resolved_at')->nullable();

            $table->timestampsTz();

            $table->index([
                'organization_id',
                'status',
                'last_seen_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_incidents');

        Schema::dropIfExists('execution_event_deliveries');

        Schema::dropIfExists('execution_events');
    }
};
