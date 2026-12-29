<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const FIRST = 10000;

    public function up(): void
    {
        $this->rebuild(true);
    }

    public function down(): void
    {
        $this->rebuild(false);
    }

    /** A primary key can't change its type, so the table is created again. */
    private function rebuild(bool $numbered): void
    {
        DB::transaction(function () use ($numbered) {
            $invoices = DB::table('billing_invoices')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            Schema::drop('billing_invoices');

            Schema::create('billing_invoices', function (Blueprint $table) use ($numbered) {
                $numbered
                    ? $table->id()->from(self::FIRST)
                    : $table->uuid('id')->primary();

                $table->foreignUuid('subscription_id')
                    ->constrained('billing_subscriptions')
                    ->restrictOnDelete();

                $table->foreignUuid('organization_id')
                    ->constrained('organizations')
                    ->restrictOnDelete();

                $table->string('provider', 20);
                $table->string('external_id');
                $table->string('number')->nullable();

                $table->string('status', 40);
                $table->string('currency', 3);
                $table->unsignedBigInteger('amount_paid_minor');

                $table->timestampTz('period_start')->nullable();
                $table->timestampTz('period_end')->nullable();

                $table->text('hosted_url')->nullable();

                $table->timestampsTz();

                $table->boolean('is_test')->default(false);

                $table->unique(['provider', 'external_id']);
                $table->index(['organization_id', 'created_at']);
            });

            // SQLite, which the tests use, ignores from().
            if ($numbered && DB::getDriverName() === 'sqlite') {
                DB::table('sqlite_sequence')->insert([
                    'name' => 'billing_invoices',
                    'seq' => self::FIRST - 1,
                ]);
            }

            foreach ($invoices as $invoice) {
                $row = (array) $invoice;
                unset($row['id']);

                DB::table('billing_invoices')->insert(
                    $numbered ? $row : ['id' => (string) Str::uuid(), ...$row]
                );
            }
        });
    }
};
