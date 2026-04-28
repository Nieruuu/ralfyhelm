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
            $table->integer('stock_quantity')->unsigned()->default(0)->after('min_sell_price');
        });

        DB::statement("
            UPDATE products p
            SET stock_quantity = COALESCE(
                (SELECT SUM(quantity) FROM product_stock ps WHERE ps.product_id = p.id),
                0
            )
        ");

        Schema::dropIfExists('product_stock');
    }

    public function down(): void
    {
        Schema::create('product_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'store_id']);
        });

        $mainStoreId = DB::table('stores')->orderBy('id')->value('id') ?? 1;
        DB::statement("
            INSERT INTO product_stock (product_id, store_id, quantity, created_at, updated_at)
            SELECT id, ?, stock_quantity, NOW(), NOW() FROM products WHERE stock_quantity > 0
        ", [$mainStoreId]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('stock_quantity');
        });
    }
};
