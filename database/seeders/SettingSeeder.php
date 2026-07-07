<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'store_name',      'value' => 'Rafly Helm'],
            ['key' => 'store_address',   'value' => 'Jl. Cassa Rt. 007/06. No.40 Kebon Kosong Kecamatan Kemayoran Kota Jakarta Pusat Daerah Khusus Ibukota Jakarta 10630'],
            ['key' => 'store_phone',     'value' => '0852-1826-6746'],
            ['key' => 'store_logo',      'value' => null],
            ['key' => 'receipt_footer',  'value' => 'Terima kasih telah berbelanja di Rafly Helm. Barang yang sudah dibeli tidak dapat dikembalikan.'],
            ['key' => 'tax_percentage',  'value' => '0'],
        ];

        foreach ($settings as $setting) {
            Setting::firstOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value']],
            );
        }
    }
}
