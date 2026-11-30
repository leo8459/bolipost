<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChasquiCartero
{
    public const ROLES = [
        'auxiliar_urbano',
        'auxiliar_urbano_dnd',
        'auxiliar_7',
        'cartero_ems',
        'carteros_ems',
    ];

    /** @return Builder<User> */
    public static function usuariosHabilitados(): Builder
    {
        return User::query()->whereHas('roles', fn (Builder $roles) => $roles->whereIn(DB::raw('LOWER(TRIM(roles.name))'), self::ROLES));
    }

    public static function isAllowed(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->getRoleNames()
            ->map(fn ($role): string => mb_strtolower(trim((string) $role)))
            ->contains(fn (string $role): bool => in_array($role, self::ROLES, true));
    }

    /** @return array<int, string> */
    public static function tokenAbilities(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return $user->getRoleNames()
            ->map(fn ($role): string => Str::slug((string) $role, '_'))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function abilityMiddleware(): string
    {
        return 'ability:chasqui,'.implode(',', self::ROLES);
    }
}
