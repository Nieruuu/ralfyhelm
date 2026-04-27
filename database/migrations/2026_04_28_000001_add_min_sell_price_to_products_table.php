<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('min_sell_price', 12, 2)->nullable()->after('cost_price');
        });

        DB::table('products')
            ->whereNull('min_sell_price')
            ->update(['min_sell_price' => DB::raw('cost_price * 1.15')]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('min_sell_price');
        });
    }
};
