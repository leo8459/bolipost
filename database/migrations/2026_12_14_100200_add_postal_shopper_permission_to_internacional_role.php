<?php

use App\Support\AclPermissionRegistry;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        AclPermissionRegistry::syncPermissions('web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission in place so configured roles are not affected by rollback.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
