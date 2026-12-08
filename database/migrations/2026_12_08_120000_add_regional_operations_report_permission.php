<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = ['name' => 'reportes.operacion-regional', 'guard_name' => 'web'];

    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            ...self::PERMISSION,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('permissions')->where(self::PERMISSION)->value('id');
        $roleIds = DB::table('roles')->where('guard_name', 'web')
            ->whereIn('name', ['administrador', 'administrador_operaciones', 'gestor', 'encargado_ems'])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where(self::PERMISSION)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
