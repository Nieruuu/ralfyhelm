<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        Store::firstOrCreate(
            ['name' => 'Rafly Helm - Cabang Kios Utama'],
            [
                'address' => 'Jl. Cassa Rt. 007/06. No.40 Kebon Kosong Kecamatan Kemayoran Kota Jakarta Pusat Daerah Khusus Ibukota Jakarta 10630 Indonesia',
                'phone'   => '085218266746',
            ],
        );

        Store::firstOrCreate(
            ['name' => 'Rafly Helm - Cabang Jembatan'],
            [
                'address' => 'Jl. HJ. Ung',
                'phone'   => '021-7654321',
            ],
        );
    }
}
