<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->decimal('cost_at_sale', 12, 2)->default(0)->after('unit_price');
        });

        // Backfill existing rows from products.cost_price.
        // Service items (product_id null) keep the default 0.
        DB::statement('
            UPDATE transaction_items ti
            JOIN products p ON p.id = ti.product_id
            SET ti.cost_at_sale = COALESCE(p.cost_price, 0)
            WHERE ti.product_id IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('cost_at_sale');
        });
    }
};
