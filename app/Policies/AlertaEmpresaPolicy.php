<?php

namespace App\Policies;

use App\Models\AlertaEmpresa;
use App\Models\User;

class AlertaEmpresaPolicy
{
    public function update(User $user): bool
    {
        return $user->isSuperAdmin()
            || (! $user->hasRole('empresa') && $user->can('feature.alertas-empresa.edit'));
    }

    public function delete(User $user, AlertaEmpresa $alertaEmpresa): bool
    {
        return $user->isSuperAdmin()
            || $user->can('feature.alertas-empresa.delete')
            || ($alertaEmpresa->aprobada_at === null && $user->can('feature.alertas-empresa.delete-pending'));
    }
}
