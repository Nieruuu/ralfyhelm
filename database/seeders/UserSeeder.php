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

        $users = [
            ['raflyhelm09@gmail.com', 'Owner Rafly Helm',    $store1->id, 'owner'],
            ['kasir1@raflyhelm.com', 'Kasir Cabang Utama',  $store1->id, 'kasir'],
            ['kasir2@raflyhelm.com', 'Kasir Cabang 2',      $store2->id, 'kasir'],
        ];

        foreach ($users as [$email, $name, $storeId, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name'              => $name,
                    'password'          => Hash::make('raflyhelm23!'),
                    'store_id'          => $storeId,
                    'email_verified_at' => now(),
                ],
            );

            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        }
    }
}
