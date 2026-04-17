<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Helm Full Face',  'description' => 'Helm dengan penutup wajah penuh'],
            ['name' => 'Helm Half Face',  'description' => 'Helm dengan penutup setengah wajah'],
            ['name' => 'Helm Open Face',  'description' => 'Helm tanpa penutup dagu'],
            ['name' => 'Aksesoris',       'description' => 'Aksesoris dan spare part helm'],
            ['name' => 'Sarung Tangan',   'description' => 'Sarung tangan motor berbagai model'],
            ['name' => 'Jaket Motor',     'description' => 'Jaket motor dengan pelindung'],
        ];

        foreach ($categories as $category) {
            Category::firstOrCreate(
                ['name' => $category['name']],
                ['description' => $category['description']],
            );
        }
    }
}
