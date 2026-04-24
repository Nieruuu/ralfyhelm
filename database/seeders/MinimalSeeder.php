<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class MinimalSeeder extends Seeder
{
    /**
     * Seed data minimal agar aplikasi bisa login dan berjalan.
     * (Roles, Stores, Users, Settings)
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            StoreSeeder::class,
            UserSeeder::class,
            SettingSeeder::class,
        ]);
    }
}
