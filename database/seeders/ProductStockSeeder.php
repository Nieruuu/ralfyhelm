<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Store;
use Illuminate\Database\Seeder;

class ProductStockSeeder extends Seeder
{
    public function run(): void
    {
        $stores   = Store::all();
        $products = Product::all();

        foreach ($products as $product) {
            foreach ($stores as $store) {
                ProductStock::create([
                    'product_id' => $product->id,
                    'store_id'   => $store->id,
                    'quantity'   => rand(5, 50),
                ]);
            }
        }
    }
}
