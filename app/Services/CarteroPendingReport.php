<?php

namespace App\Services;

use App\Models\Cartero;
use App\Models\Estado;
use App\Support\BoliviaDepartments;
use App\Support\BolivianNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CarteroPendingReport
{
    public const RECIPIENTS_SETTING = 'operations.pending_cartero_recipients';

    public const DEPARTMENTS = ['LA PAZ', 'COCHABAMBA', 'SANTA CRUZ', 'ORURO', 'POTOSI', 'TARIJA', 'SUCRE', 'TRINIDAD', 'COBIJA'];

    public function national(): array
    {
        $generatedAt = now('America/La_Paz');
        $state = Estado::query()->whereRaw('trim(upper(nombre_estado)) = ?', ['CARTERO'])->value('id');
        $departments = $state ? $this->summary((int) $state)['departments'] : $this->departmentsFor(collect());
        $total = (int) $departments->sum('total_pendientes');
        $active = $departments->where('total_pendientes', '>', 0)->count();

        return [
            'title' => 'Envíos pendientes en CARTERO',
            'unit' => 'Paquetes',
            'metric' => 'paquetes pendientes en CARTERO',
            'detailHeading' => ['Carteros con', 'pendientes'],
            'generatedAt' => $generatedAt,
            'filename' => 'cartero-pendientes-nacional-'.$generatedAt->format('Y-m-d').'.png',
            'total' => $total,
            'description' => "{$departments->count()} departamentos supervisados · {$active} con paquetes en CARTERO.",
            'message' => $total > 0
                ? 'Solicitamos a las regionales revisar los paquetes pendientes en la bandeja CARTERO.'
                : 'Todos los departamentos supervisados están al día en la bandeja CARTERO.',
            'departments' => $departments->map(fn ($department) => [
                'label' => BoliviaDepartments::LABELS[$department->department],
                'total' => $department->total_pendientes,
                'detail' => BolivianNumber::format($department->total_carteros),
            ])->all(),
        ];
    }

    public function summary(int $state, ?string $city = null, ?array $moduleKeys = null): array
    {
        $rows = $this->assignments($state, $moduleKeys)
            ->join('users', 'users.id', '=', 'cartero.id_user')
            ->whereNotNull('cartero.id_user')
            ->selectRaw('users.id, users.name, users.ciudad, count(*) as pendientes')
            ->groupBy('users.id', 'users.name', 'users.ciudad')
            ->havingRaw('count(*) > 0')
            ->orderByDesc('pendientes')
            ->orderBy('users.name')
            ->when($city !== null, fn (Builder $query) => $query->whereRaw('trim(upper(users.ciudad)) = ?', [$city]))
            ->get()
            ->map(function ($row) {
                $row->pendientes = (int) ($row->pendientes ?? 0);
                $row->name = (string) ($row->name ?? 'Sin nombre');
                $row->ciudad = strtoupper(trim((string) ($row->ciudad ?? '')));

                return $row;
            })->values();

        return [
            'enabled' => $rows->isNotEmpty(),
            'scope' => $city === null ? 'nacional' : 'regional',
            'rows' => $rows,
            'departments' => $this->departmentsFor($rows, $city === null),
        ];
    }

    /** Excluye asignaciones huérfanas y paquetes que ya salieron de CARTERO. */
    public function assignments(int $state, ?array $moduleKeys = null): Builder
    {
        $packageTypes = [
            'ems' => ['id_paquetes_ems', 'paquetes_ems', 'estado_id'],
            'certi' => ['id_paquetes_certi', 'paquetes_certi', 'fk_estado'],
            'ordi' => ['id_paquetes_ordi', 'paquetes_ordi', 'fk_estado'],
            'contrato' => ['id_paquetes_contrato', 'paquetes_contrato', 'estados_id'],
            'solicitud' => ['id_solicitud_cliente', 'solicitud_clientes', 'estado_id'],
        ];
        if ($moduleKeys !== null) {
            $packageTypes = array_intersect_key($packageTypes, array_flip($moduleKeys));
        }

        return Cartero::query()->where('cartero.id_estados', $state)
            ->where(function (Builder $assignments) use ($packageTypes, $state) {
                foreach ($packageTypes as [$foreignKey, $table, $stateColumn]) {
                    $assignments->orWhere(function (Builder $assignment) use ($foreignKey, $table, $stateColumn, $state) {
                        $assignment->whereNotNull('cartero.'.$foreignKey)
                            ->whereExists(function ($package) use ($foreignKey, $table, $stateColumn, $state) {
                                $package->selectRaw('1')
                                    ->from($table)
                                    ->whereColumn($table.'.id', 'cartero.'.$foreignKey)
                                    ->where($table.'.'.$stateColumn, $state);
                            });
                    });
                }
            });
    }

    public function departmentsFor(Collection $rows, bool $national = true): Collection
    {
        $grouped = $rows->groupBy(fn ($row) => $national
            ? self::normalizeDepartment($row->ciudad)
            : ($row->ciudad ?: 'SIN DEPARTAMENTO'))
            ->map(fn ($departmentRows, $department) => (object) [
                'department' => (string) $department,
                'total_carteros' => $departmentRows->count(),
                'total_pendientes' => (int) $departmentRows->sum('pendientes'),
                'rows' => $departmentRows->sortByDesc('pendientes')->values(),
            ]);

        if (! $national) {
            return $grouped->sortByDesc('total_pendientes')->values();
        }

        return collect(self::DEPARTMENTS)->map(fn ($department) => $grouped->get($department, (object) [
            'department' => $department,
            'total_carteros' => 0,
            'total_pendientes' => 0,
            'rows' => collect(),
        ]));
    }

    public static function normalizeDepartment(string $department): string
    {
        $department = strtoupper(trim($department));

        return match ($department) {
            'CHUQUISACA' => 'SUCRE',
            'BENI', 'RURRENABAQUE' => 'TRINIDAD',
            'PANDO' => 'COBIJA',
            '' => 'SIN DEPARTAMENTO',
            default => $department,
        };
    }
}
