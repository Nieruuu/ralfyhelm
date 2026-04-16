<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $store1 = Store::where('name', 'like', '%Cabang Utama%')->first();
        $store2 = Store::where('name', 'like', '%Cabang 2%')->first();

        $admin = User::create([
            'name'     => 'Admin Rafly Helm',
            'email'    => 'admin@raflyhelm.com',
            'password' => Hash::make('raflyhelm23!'),
            'store_id' => $store1->id,
        ]);
        $admin->assignRole('admin');

        $kasir1 = User::create([
            'name'     => 'Kasir Cabang Utama',
            'email'    => 'kasir1@raflyhelm.com',
            'password' => Hash::make('raflyhelm23!'),
            'store_id' => $store1->id,
        ]);
        $kasir1->assignRole('kasir');

        $kasir2 = User::create([
            'name'     => 'Kasir Cabang 2',
            'email'    => 'kasir2@raflyhelm.com',
            'password' => Hash::make('raflyhelm23!'),
            'store_id' => $store2->id,
        ]);
        $kasir2->assignRole('kasir');
    }
}
