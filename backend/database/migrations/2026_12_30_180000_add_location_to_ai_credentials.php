<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_credentials', function (Blueprint $table) {
            // The Azure resource name or the AWS region. Other providers
            // have one address for everyone.
            $table->string('location', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_credentials', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
