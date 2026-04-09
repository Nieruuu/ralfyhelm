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
            ['key' => 'store_address',   'value' => 'Jl. Raya Pondok Gede No. 12, Jakarta Timur'],
            ['key' => 'store_phone',     'value' => '021-8765432'],
            ['key' => 'store_logo',      'value' => null],
            ['key' => 'receipt_footer',  'value' => 'Terima kasih telah berbelanja di Rafly Helm. Barang yang sudah dibeli tidak dapat dikembalikan.'],
            ['key' => 'tax_percentage',  'value' => '0'],
        ];

        foreach ($settings as $setting) {
            Setting::create($setting);
        }
    }
}
