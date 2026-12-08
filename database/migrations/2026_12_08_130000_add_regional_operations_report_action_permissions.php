<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const WINDOW = 'reportes.operacion-regional';

    private const ACTIONS = [
        'feature.reportes.operacion-regional.search',
        'feature.reportes.operacion-regional.export-pdf',
        'feature.reportes.operacion-regional.export-excel',
    ];

    public function up(): void
    {
        $names = [self::WINDOW, ...self::ACTIONS];
        $permissions = DB::table('permissions')->where('guard_name', 'web');
        $previousAccess = (clone $permissions)->whereIn('name', [self::WINDOW, 'dashboard.flujo-paqueteria'])->pluck('id');
        $now = now();

        DB::table('permissions')->insertOrIgnore(array_map(fn (string $name) => [
            'name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now,
        ], $names));

        // Preserve access inherited from Flujo de paquetería when switching to dedicated permissions.
        $targets = $permissions->whereIn('name', $names)->pluck('id');
        foreach ($targets as $target) {
            DB::table('role_has_permissions')->insertOrIgnoreUsing(
                ['permission_id', 'role_id'],
                DB::table('role_has_permissions')->whereIn('permission_id', $previousAccess)
                    ->selectRaw((int) $target.' AS permission_id, role_id')->distinct(),
            );
            DB::table('model_has_permissions')->insertOrIgnoreUsing(
                ['permission_id', 'model_type', 'model_id'],
                DB::table('model_has_permissions')->whereIn('permission_id', $previousAccess)
                    ->selectRaw((int) $target.' AS permission_id, model_type, model_id')->distinct(),
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::ACTIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
