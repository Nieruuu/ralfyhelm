<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $fullFace   = Category::where('name', 'Helm Full Face')->first()->id;
        $halfFace   = Category::where('name', 'Helm Half Face')->first()->id;
        $openFace   = Category::where('name', 'Helm Open Face')->first()->id;
        $aksesoris  = Category::where('name', 'Aksesoris')->first()->id;
        $sarungTgn  = Category::where('name', 'Sarung Tangan')->first()->id;
        $jaket      = Category::where('name', 'Jaket Motor')->first()->id;

        $products = [
            // Helm Full Face
            [
                'category_id'    => $fullFace,
                'name'           => 'INK CL-MAX Series 3',
                'sku'            => 'HFF-001',
                'price'          => 650000,
                'cost_price'     => 480000,
                'min_sell_price' => 552000,
            ],
            [
                'category_id'    => $fullFace,
                'name'           => 'KYT RC7 Solid',
                'sku'            => 'HFF-002',
                'price'          => 750000,
                'cost_price'     => 560000,
                'min_sell_price' => 644000,
            ],
            [
                'category_id'    => $fullFace,
                'name'           => 'Zeus Z1600 Carbon',
                'sku'            => 'HFF-003',
                'price'          => 1200000,
                'cost_price'     => 900000,
                'min_sell_price' => 1035000,
            ],
            [
                'category_id'    => $fullFace,
                'name'           => 'GMX Raptor II',
                'sku'            => 'HFF-004',
                'price'          => 420000,
                'cost_price'     => 310000,
                'min_sell_price' => 356500,
            ],
            // Helm Half Face
            [
                'category_id'    => $halfFace,
                'name'           => 'INK CX 390',
                'sku'            => 'HHF-001',
                'price'          => 380000,
                'cost_price'     => 275000,
                'min_sell_price' => 316250,
            ],
            [
                'category_id'    => $halfFace,
                'name'           => 'KYT Dj Maru Solid',
                'sku'            => 'HHF-002',
                'price'          => 320000,
                'cost_price'     => 235000,
                'min_sell_price' => 270250,
            ],
            [
                'category_id'    => $halfFace,
                'name'           => 'Bogo Retro Classic',
                'sku'            => 'HHF-003',
                'price'          => 450000,
                'cost_price'     => 330000,
                'min_sell_price' => 379500,
            ],
            // Helm Open Face
            [
                'category_id'    => $openFace,
                'name'           => 'INK Centro Series 3',
                'sku'            => 'HOF-001',
                'price'          => 290000,
                'cost_price'     => 210000,
                'min_sell_price' => 241500,
            ],
            [
                'category_id'    => $openFace,
                'name'           => 'KYT K2R Rider',
                'sku'            => 'HOF-002',
                'price'          => 350000,
                'cost_price'     => 255000,
                'min_sell_price' => 293250,
            ],
            // Aksesoris
            [
                'category_id'    => $aksesoris,
                'name'           => 'Visor Clear Universal',
                'sku'            => 'AKS-001',
                'price'          => 85000,
                'cost_price'     => 55000,
                'min_sell_price' => 63250,
            ],
            [
                'category_id'    => $aksesoris,
                'name'           => 'Inner Liner Helm Standard',
                'sku'            => 'AKS-002',
                'price'          => 65000,
                'cost_price'     => 40000,
                'min_sell_price' => 46000,
            ],
            // Sarung Tangan
            [
                'category_id'    => $sarungTgn,
                'name'           => 'Alpinestars SP-8 v3',
                'sku'            => 'STG-001',
                'price'          => 520000,
                'cost_price'     => 385000,
                'min_sell_price' => 442750,
            ],
            [
                'category_id'    => $sarungTgn,
                'name'           => 'Duhan Racing Gloves',
                'sku'            => 'STG-002',
                'price'          => 185000,
                'cost_price'     => 130000,
                'min_sell_price' => 149500,
            ],
            // Jaket Motor
            [
                'category_id'    => $jaket,
                'name'           => 'Respiro Vento R3',
                'sku'            => 'JKT-001',
                'price'          => 1350000,
                'cost_price'     => 1000000,
                'min_sell_price' => 1150000,
            ],
            [
                'category_id'    => $jaket,
                'name'           => 'Komine JK-150 Mesh',
                'sku'            => 'JKT-002',
                'price'          => 980000,
                'cost_price'     => 720000,
                'min_sell_price' => 828000,
            ],
        ];

        foreach ($products as $product) {
            Product::create($product);
        }
    }
}
