<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\PermissionRegistrar;

class IndexedPermissionRegistrar extends PermissionRegistrar
{
    private array $permissionsByGuardAndName = [];

    private ?Collection $indexedPermissions = null;

    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        $name = $params['name'] ?? null;
        $guard = $params['guard_name'] ?? null;

        if (! $onlyOne || count($params) !== 2 || ! is_string($name) || ! is_string($guard)
            || is_numeric($name) || is_numeric($guard)) {
            return parent::getPermissions($params, $onlyOne);
        }

        // Base the index on Spatie's current collection so its existing cache resets apply.
        if ($this->indexedPermissions === null || $this->indexedPermissions !== $this->permissions) {
            $permissions = parent::getPermissions();
            $index = [];
            foreach ($permissions as $permission) {
                $index[$permission->guard_name][$permission->name] ??= $permission;
            }
            $this->indexedPermissions = $this->permissions;
            $this->permissionsByGuardAndName = $index;
        }

        $permission = $this->permissionsByGuardAndName[$guard][$name] ?? null;

        return new Collection($permission === null ? [] : [$permission]);
    }
}
