<?php

use App\Services\Billing\BillingCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
        });

        // Until now, invoices were marked by the keys in use.
        foreach (['stripe', 'razorpay'] as $provider) {
            DB::table('billing_invoices')
                ->where('provider', $provider)
                ->update(['is_test' => BillingCatalog::inTestMode($provider)]);
        }
    }

    public function down(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
