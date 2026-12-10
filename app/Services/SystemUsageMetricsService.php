<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SystemUsageMetricsService
{
    private const MODULE_LABELS = [
        'Paquetes de contrato',
        'Carteros',
        'Otras pantallas',
        'Paquetes EMS',
        'Inicio y tablero',
        'Eventos',
        'Facturación',
        'Alertas de empresa',
    ];

    private const SCREEN_LABELS = [
        'CARTEROS CARTERO' => 'Bandeja CARTERO',
        'PAQUETES CONTRATO INDEX' => 'Paquetes de contrato, listado',
        'CARTEROS ENTREGA' => 'Carteros, entrega',
        'PAQUETES CONTRATO REPORTE' => 'Paquetes de contrato, reporte',
        'PAQUETES CONTRATO CREATE' => 'Paquetes de contrato, registro',
        'DASHBOARD' => 'Tablero principal',
    ];

    private const FUNCTION_LABELS = [
        'SEARCHPAQUETES' => 'Buscar paquetes EMS',
        'SEARCHREGISTROS' => 'Filtrar registros en Eventos',
        'SEARCHRECOJOS' => 'Buscar recojos',
    ];

    /**
     * Resolve the earliest and latest recorded screen entry for the default period.
     *
     * @return array{from: string, to: string}
     */
    public function availablePeriod(): array
    {
        $range = $this->entryQuery()
            ->selectRaw('MIN(ea.created_at) AS first_at, MAX(ea.created_at) AS last_at')
            ->first();

        if (! $range?->first_at || ! $range?->last_at) {
            $today = now('America/La_Paz')->toDateString();

            return ['from' => $today, 'to' => $today];
        }

        return [
            'from' => CarbonImmutable::parse($range->first_at)->toDateString(),
            'to' => CarbonImmutable::parse($range->last_at)->toDateString(),
        ];
    }

    /**
     * Build all usage metrics for the inclusive date range.
     *
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $fromAt = $from->startOfDay();
        $toAt = $to->endOfDay();
        $codeCounts = $this->entryQuery($fromAt, $toAt)
            ->selectRaw('ea.codigo, COUNT(*) AS total')
            ->groupBy('ea.codigo')
            ->orderByDesc('total')
            ->get();

        $totalEntries = (int) $codeCounts->sum(fn ($row) => (int) $row->total);
        $months = $this->monthlyEntries($fromAt, $toAt);
        $modules = $this->moduleTotals($codeCounts, $totalEntries);
        $screenRows = $this->screenRows($codeCounts, $totalEntries);
        $functionRows = $this->functionRows($fromAt, $toAt);
        $accountData = $this->accountMetrics($fromAt, $toAt);
        $departmentData = $accountData;
        $userRows = $accountData['users'];
        $activeAccounts = $accountData['active_accounts'];

        $topModule = $modules[0] ?? ['label' => 'Sin datos', 'entries' => 0, 'share' => 0.0];
        $topScreen = $screenRows[0] ?? ['label' => 'Sin datos', 'entries' => 0, 'share' => 0.0];
        $topFunction = $functionRows[0] ?? ['label' => 'Sin datos', 'invocations' => 0];
        $topDepartment = $departmentData['departments'][0] ?? ['label' => 'Sin datos', 'entries' => 0, 'active_accounts' => 0];
        $topUser = $userRows[0] ?? ['name' => 'Sin datos', 'regional' => 'Sin regional', 'entries' => 0];

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'from_label' => $this->spanishDate($from),
                'to_label' => $this->spanishDate($to),
                'label' => $this->spanishDate($from).' al '.$this->spanishDate($to),
            ],
            'totals' => [
                'screen_entries' => $totalEntries,
                'active_accounts' => $activeAccounts,
                'users_without_company_entries' => $departmentData['total_entries'],
                'users_without_company_active_accounts' => $departmentData['total_active_accounts'],
            ],
            'highlights' => [
                'module' => $topModule,
                'screen' => $topScreen,
                'function' => $topFunction,
                'department' => $topDepartment,
                'user' => $topUser,
            ],
            'monthly' => $months,
            'modules' => $modules,
            'departments' => $departmentData['departments'],
            'department_scope' => [
                'total_entries' => $departmentData['total_entries'],
                'classified_entries' => $departmentData['classified_entries'],
                'unassigned_entries' => $departmentData['unassigned_entries'],
                'unassigned_accounts' => $departmentData['unassigned_accounts'],
                'active_accounts' => $departmentData['total_active_accounts'],
            ],
            'screens' => $screenRows,
            'functions' => $functionRows,
            'users' => $userRows,
            'methodology' => [
                'period' => 'El periodo inicial por defecto va desde el primer registro ENTRO disponible hasta el último registro ENTRO disponible.',
                'screen_entries' => 'Una entrada es una pantalla abierta y registrada como ENTRO. Una misma cuenta puede generar varias entradas.',
                'functions' => 'Las funciones del ranking son llamadas de búsqueda registradas por la auditoría. El registro no distingue entre presionar un botón y usar Enter.',
                'departments' => 'El ranking departamental considera solo cuentas con empresa_id vacío. La ciudad o Regional del perfil se normaliza al departamento correspondiente.',
                'users' => 'El ranking de cuentas incluye usuarios con y sin empresa y ordena sus entradas a pantallas registradas.',
            ],
        ];
    }

    private function entryQuery(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        $query = DB::table('eventos_auditoria as ea')
            ->join('auditoria as a', 'a.id', '=', 'ea.auditoria_id')
            ->whereRaw('UPPER(TRIM(a.nombre_evento)) = ?', ['ENTRO']);

        if ($from && $to) {
            $query->whereBetween('ea.created_at', [$from, $to]);
        }

        return $query;
    }

    /** @return array<int, array{label: string, entries: int, share: float}> */
    private function moduleTotals(Collection $codeCounts, int $totalEntries): array
    {
        $totals = array_fill_keys(self::MODULE_LABELS, 0);

        foreach ($codeCounts as $row) {
            $label = $this->moduleForCode((string) $row->codigo);
            $totals[$label] = ($totals[$label] ?? 0) + (int) $row->total;
        }

        return collect($totals)
            ->map(fn ($entries, $label) => [
                'label' => $label,
                'entries' => (int) $entries,
                'share' => $this->percentage((int) $entries, $totalEntries),
            ])
            ->sortByDesc('entries')
            ->values()
            ->all();
    }

    private function moduleForCode(string $code): string
    {
        $name = $this->routeName($code);
        $normalized = $this->asciiUpper($name);

        return match (true) {
            str_starts_with($normalized, 'PAQUETES CONTRATO') => 'Paquetes de contrato',
            str_starts_with($normalized, 'CARTEROS') => 'Carteros',
            str_starts_with($normalized, 'PAQUETES EMS') => 'Paquetes EMS',
            str_starts_with($normalized, 'EVENTOS') => 'Eventos',
            str_starts_with($normalized, 'FACTURACION') => 'Facturación',
            str_starts_with($normalized, 'ALERTAS EMPRESA') => 'Alertas de empresa',
            str_starts_with($normalized, 'DASHBOARD'),
            str_starts_with($normalized, 'HOME WELCOME') => 'Inicio y tablero',
            default => 'Otras pantallas',
        };
    }

    /** @return array<int, array{label: string, entries: int, share: float, code: string}> */
    private function screenRows(Collection $codeCounts, int $totalEntries): array
    {
        return $codeCounts
            ->map(function ($row) use ($totalEntries) {
                $code = $this->asciiUpper($this->routeName((string) $row->codigo));

                return [
                    'label' => self::SCREEN_LABELS[$code] ?? $this->humanizeRoute($code),
                    'entries' => (int) $row->total,
                    'share' => $this->percentage((int) $row->total, $totalEntries),
                    'code' => $code,
                ];
            })
            ->sortByDesc('entries')
            ->values()
            ->all();
    }

    /** @return array<int, array{month: string, label: string, entries: int}> */
    private function monthlyEntries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $monthLabels = [
            1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun',
            7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
        ];

        return $this->entryQuery($from, $to)
            ->selectRaw("TO_CHAR(ea.created_at, 'YYYY-MM') AS month, COUNT(*) AS total")
            ->groupByRaw("TO_CHAR(ea.created_at, 'YYYY-MM')")
            ->orderBy('month')
            ->get()
            ->map(function ($row) use ($monthLabels) {
                [$year, $month] = explode('-', (string) $row->month);
                $monthNumber = (int) $month;

                return [
                    'month' => (string) $row->month,
                    'label' => ($monthLabels[$monthNumber] ?? $month)." $year",
                    'entries' => (int) $row->total,
                ];
            })
            ->all();
    }

    /** @return array<int, array{label: string, invocations: int, code: string}> */
    private function functionRows(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('eventos_auditoria as ea')
            ->join('auditoria as a', 'a.id', '=', 'ea.auditoria_id')
            ->whereRaw('UPPER(TRIM(a.nombre_evento)) = ?', ['CONSULTADO'])
            ->whereRaw('UPPER(TRIM(ea.codigo)) LIKE ?', ['ACCION SEARCH%'])
            ->whereBetween('ea.created_at', [$from, $to])
            ->selectRaw('ea.codigo, COUNT(*) AS total')
            ->groupBy('ea.codigo')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) {
                $code = $this->asciiUpper((string) $row->codigo);
                preg_match('/^ACCION ([A-Z0-9]+) EN /', $code, $matches);
                $method = $matches[1] ?? '';

                return [
                    'label' => self::FUNCTION_LABELS[$method] ?? $this->humanizeFunction($method),
                    'invocations' => (int) $row->total,
                    'code' => $code,
                ];
            })
            ->all();
    }

    /**
     * Aggregate account activity once for the user ranking and department scope.
     *
     * @return array<string, mixed>
     */
    private function accountMetrics(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $accounts = $this->entryQuery($from, $to)
            ->join('users as u', 'u.id', '=', 'ea.user_id')
            ->selectRaw('u.id, u.name, u.ciudad AS regional, u.empresa_id, COUNT(*) AS total')
            ->groupBy('u.id', 'u.name', 'u.ciudad', 'u.empresa_id')
            ->orderByDesc('total')
            ->orderBy('u.name')
            ->get();

        $departments = [];
        $unassignedEntries = 0;
        $unassignedAccounts = 0;
        $totalEntries = 0;
        $totalActiveAccounts = 0;

        foreach ($accounts as $account) {
            if ($account->empresa_id !== null) {
                continue;
            }

            $entries = (int) $account->total;
            $totalEntries += $entries;
            $totalActiveAccounts++;
            $department = $this->departmentForRegional((string) ($account->regional ?? ''));

            if ($department === null) {
                $unassignedEntries += $entries;
                $unassignedAccounts++;

                continue;
            }

            $departments[$department] ??= ['label' => $department, 'entries' => 0, 'active_accounts' => 0];
            $departments[$department]['entries'] += $entries;
            $departments[$department]['active_accounts']++;
        }

        $users = $accounts
            ->take(6)
            ->values()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                'regional' => $this->regionalLabel((string) ($row->regional ?? '')),
                'entries' => (int) $row->total,
            ]);
        $lastEntries = null;
        $rank = 0;

        $users = $users->map(function ($user, $index) use (&$lastEntries, &$rank) {
            if ($lastEntries !== $user['entries']) {
                $rank = $index + 1;
                $lastEntries = $user['entries'];
            }

            $user['rank'] = $rank;

            return $user;
        });

        $classifiedEntries = array_sum(array_column($departments, 'entries'));

        return [
            'users' => $users->all(),
            'active_accounts' => $accounts->count(),
            'departments' => collect($departments)->sortByDesc('entries')->values()->all(),
            'total_entries' => $totalEntries,
            'total_active_accounts' => $totalActiveAccounts,
            'classified_entries' => $classifiedEntries,
            'unassigned_entries' => $unassignedEntries,
            'unassigned_accounts' => $unassignedAccounts,
        ];
    }

    private function departmentForRegional(string $regional): ?string
    {
        $normalized = $this->asciiUpper($regional);

        return match ($normalized) {
            'LA PAZ', 'LA PAZ - NACIONAL', 'EL ALTO' => 'La Paz',
            'SANTA CRUZ', 'MONTERO' => 'Santa Cruz',
            'COCHABAMBA' => 'Cochabamba',
            'TARIJA', 'YACUIBA' => 'Tarija',
            'ORURO' => 'Oruro',
            'POTOSI' => 'Potosí',
            'SUCRE', 'CHUQUISACA' => 'Chuquisaca',
            'TRINIDAD', 'BENI', 'RIBERALTA', 'RURRENABAQUE', 'SANTA ANA-TRINIDAD' => 'Beni',
            'COBIJA', 'PANDO' => 'Pando',
            default => null,
        };
    }

    private function regionalLabel(string $regional): string
    {
        $normalized = $this->asciiUpper($regional);

        return match ($normalized) {
            'LA PAZ', 'LA PAZ - NACIONAL' => 'La Paz',
            'SANTA CRUZ' => 'Santa Cruz',
            'COCHABAMBA' => 'Cochabamba',
            'SUCRE' => 'Sucre',
            'TARIJA' => 'Tarija',
            'ORURO' => 'Oruro',
            'POTOSI' => 'Potosí',
            'TRINIDAD' => 'Trinidad',
            'COBIJA' => 'Cobija',
            default => trim($regional) !== '' ? Str::title(Str::lower(trim($regional))) : 'Sin regional',
        };
    }

    private function routeName(string $code): string
    {
        return preg_replace('/^ENTRO A PESTANA\s+/i', '', trim($code)) ?? trim($code);
    }

    private function humanizeRoute(string $route): string
    {
        $label = Str::title(Str::lower(str_replace(['_', '-'], ' ', $route)));

        return $label !== '' ? $label : 'Otras pantallas';
    }

    private function humanizeFunction(string $method): string
    {
        if ($method === '') {
            return 'Otra búsqueda';
        }

        $term = str_starts_with($method, 'SEARCH') ? substr($method, 6) : $method;

        return 'Buscar '.Str::title(Str::lower($term));
    }

    private function asciiUpper(string $value): string
    {
        return Str::upper(trim(Str::ascii($value)));
    }

    private function percentage(int $value, int $total): float
    {
        return $total > 0 ? round(($value / $total) * 100, 1) : 0.0;
    }

    private function spanishDate(CarbonImmutable $date): string
    {
        $months = [
            1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
            7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
        ];

        return $date->day.' '.($months[$date->month] ?? '').' '.$date->year;
    }
}
