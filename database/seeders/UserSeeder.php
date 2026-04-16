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
        $store1 = Store::where('name', 'like', '%Kios Utama%')->first()
            ?? Store::orderBy('id')->first();
        $store2 = Store::where('name', 'like', '%Jembatan%')->first()
            ?? Store::orderBy('id')->skip(1)->first()
            ?? $store1;

        if (! $store1) {
            throw new \RuntimeException('UserSeeder: no Store rows found. Run StoreSeeder first.');
        }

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
