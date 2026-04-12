<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            // Allow null product_id for service-only items (e.g. pemasangan spion)
            $table->foreignId('product_id')->nullable()->change();
            $table->string('service_note', 255)->nullable()->after('service_fee');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('service_note');
            $table->foreignId('product_id')->nullable(false)->change();
        });
    }
};
