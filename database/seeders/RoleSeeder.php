<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Pastikan semua role pakai guard 'web'
        Role::firstOrCreate(
            ['name' => 'admin', 'guard_name' => 'web'],
            ['name' => 'admin']
        );
        
        Role::firstOrCreate(
            ['name' => 'kasir', 'guard_name' => 'web'],
            ['name' => 'kasir']
        );
        
        Role::firstOrCreate(
            ['name' => 'owner', 'guard_name' => 'web'],
            ['name' => 'owner']
        );
    }
}
