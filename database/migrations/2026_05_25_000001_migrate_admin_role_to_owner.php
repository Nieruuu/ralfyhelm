<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $ownerRoleId = DB::table('roles')
            ->where('name', 'owner')
            ->where('guard_name', 'web')
            ->value('id');

        if (! $ownerRoleId) {
            $ownerRoleId = DB::table('roles')->insertGetId([
                'name' => 'owner',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $adminRole = DB::table('roles')
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->first();

        if (! $adminRole) {
            return;
        }

        DB::table('model_has_roles')
            ->where('role_id', $adminRole->id)
            ->get()
            ->each(function ($assignment) use ($ownerRoleId) {
                DB::table('model_has_roles')->updateOrInsert([
                    'role_id' => $ownerRoleId,
                    'model_type' => $assignment->model_type,
                    'model_id' => $assignment->model_id,
                ]);
            });

        DB::table('role_has_permissions')
            ->where('role_id', $adminRole->id)
            ->get()
            ->each(function ($permission) use ($ownerRoleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permission->permission_id,
                    'role_id' => $ownerRoleId,
                ]);
            });

        DB::table('model_has_roles')->where('role_id', $adminRole->id)->delete();
        DB::table('role_has_permissions')->where('role_id', $adminRole->id)->delete();
        DB::table('roles')->where('id', $adminRole->id)->delete();
    }

    public function down(): void
    {
        // No-op: rollback should not recreate the retired full-access role.
    }
};
