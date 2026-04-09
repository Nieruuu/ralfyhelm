<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        Store::create([
            'name'    => 'Rafly Helm - Cabang Utama',
            'address' => 'Jl. Raya Pondok Gede No. 12, Jakarta Timur',
            'phone'   => '021-8765432',
        ]);

        Store::create([
            'name'    => 'Rafly Helm - Cabang 2',
            'address' => 'Jl. TB Simatupang No. 45, Jakarta Selatan',
            'phone'   => '021-7654321',
        ]);
    }
}
