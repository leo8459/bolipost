<?php

namespace App\Http\Controllers;

use App\Exports\BitacoraDepartamentoExport;
use App\Models\Bitacora;
use App\Models\PaqueteCerti;
use App\Models\PaqueteEms;
use App\Models\PaqueteInt;
use App\Models\PaqueteOrdi;
use App\Models\Recojo;
use App\Models\SolicitudCliente;
use App\Models\User;
use App\Services\BitacoraFacturaQrService;
use App\Support\BitacoraCn33Service;
use App\Support\BitacoraSpecialCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class BitacoraController extends Controller
{
    private const MAX_PESO_KG = 700;

    private const FACTURA_IMAGE_MAX_PIXELS = 16_000_000;

    private const FACTURA_IMAGE_MAX_SIDE = 1400;

    private const REPORT_DEPARTMENTS = [
        'BENI' => ['TRINIDAD', 'RIBERALTA', 'RURRENABAQUE', 'SANTA ANA-TRINIDAD'],
        'CHUQUISACA' => ['SUCRE'],
        'COCHABAMBA' => [],
        'LA PAZ' => ['EL ALTO', 'LA PAZ - NACIONAL'],
        'ORURO' => [],
        'PANDO' => ['COBIJA'],
        'POTOSI' => ['POTOSÍ'],
        'SANTA CRUZ' => ['MONTERO'],
        'TARIJA' => ['YACUIBA'],
    ];

    private const REPORT_ORIGIN = "COALESCE(
        NULLIF(trim(upper(pe.origen)), ''),
        NULLIF(trim(upper(pc.origen)), ''),
        NULLIF(cn33_locations.origen_departamento, ''),
        'SIN ORIGEN'
    )";

    private const REPORT_DESTINATION = "COALESCE(
        NULLIF(trim(upper(pe.ciudad)), ''),
        NULLIF(trim(upper(pc.destino)), ''),
        NULLIF(cn33_locations.destino_departamento, ''),
        'SIN DESTINO'
    )";

    private const EDIT_PACKAGE_LINKS = [
        'paquetes_ems_id' => ['Paquete EMS', 'paqueteEms', 'paquetes_ems', 'origen'],
        'paquetes_contrato_id' => ['Paquete de contrato', 'paqueteContrato', 'paquetes_contrato', 'origen'],
        'paquetes_ordi_id' => ['Paquete ordinario', 'paqueteOrdi', 'paquetes_ordi', 'ciudad'],
        'paquetes_certi_id' => ['Paquete certificado', 'paqueteCerti', 'paquetes_certi', 'cuidad'],
    ];

    public function __construct(
        private readonly BitacoraCn33Service $cn33Service,
        private readonly BitacoraFacturaQrService $facturaQrService
    ) {
    }

    public function index(Request $request): View
    {
        return view('bitacoras.index', $this->buildIndexData($request));
    }

    public function exportExcel(Request $request)
    {
        $data = $this->buildIndexData($request, false);
        $filename = 'reporte-bitacoras-departamentos-' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new BitacoraDepartamentoExport($this->buildDepartmentReportPayload($data)), $filename);
    }

    public function exportPdf(Request $request)
    {
        $data = $this->buildIndexData($request, false);
        $payload = $this->buildDepartmentReportPayload($data);
        $pdf = Pdf::loadView('bitacoras.report-departamentos-pdf', $payload)->setPaper('A4', 'landscape');

        return $pdf->download('reporte-bitacoras-departamentos-' . now()->format('Ymd_His') . '.pdf');
    }

    private function buildIndexData(Request $request, bool $paginate = true): array
    {
        $departamentosReporte = array_keys(self::REPORT_DEPARTMENTS);
        $reportFilters = $request->validate([
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => [
                'bail', 'nullable', 'date_format:Y-m-d',
                Rule::when(is_string($request->input('fecha_desde')), 'after_or_equal:fecha_desde'),
            ],
            'departamento_origen' => ['nullable', 'string', Rule::in($departamentosReporte)],
            'departamento_destino' => ['nullable', 'string', Rule::in($departamentosReporte)],
            'sin_origen_ni_destino' => ['nullable', 'boolean'],
        ], [
            'fecha_desde.date_format' => 'Ingresa una fecha de inicio válida.',
            'fecha_hasta.date_format' => 'Ingresa una fecha final válida.',
            'fecha_hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha de inicio.',
            'departamento_origen.in' => 'Selecciona un departamento de origen válido.',
            'departamento_destino.in' => 'Selecciona un departamento de destino válido.',
        ]);
        $sinOrigenNiDestino = (bool) ($reportFilters['sin_origen_ni_destino'] ?? false);
        $canFilterMissingRoute = $request->user()?->isSuperAdmin() ?? false;
        abort_if($sinOrigenNiDestino && !$canFilterMissingRoute, 403);

        $fechaDesde = isset($reportFilters['fecha_desde']) ? CarbonImmutable::parse($reportFilters['fecha_desde'])->startOfDay() : null;
        $fechaHasta = isset($reportFilters['fecha_hasta']) ? CarbonImmutable::parse($reportFilters['fecha_hasta'])->startOfDay() : null;
        $departamentoOrigen = $sinOrigenNiDestino ? null : ($reportFilters['departamento_origen'] ?? null);
        $departamentoDestino = $sinOrigenNiDestino ? null : ($reportFilters['departamento_destino'] ?? null);
        $departmentScope = $this->resolveBitacoraDepartmentScope(Auth::user());
        $regionalScope = $this->resolveRegionalScopeForUser(Auth::user());
        $q = trim((string) $request->query('q', ''));
        $userId = (int) $request->query('user_id', 0);
        $codEspecial = strtoupper(trim((string) $request->query('cod_especial', '')));
        $provincia = strtoupper(trim((string) $request->query('provincia', '')));
        $regional = strtoupper(trim((string) $request->query('regional', '')));
        $origenCn33 = $sinOrigenNiDestino ? '' : strtoupper(trim((string) $request->query('origen_cn33', '')));
        $transportadora = strtoupper(trim((string) $request->query('transportadora', '')));

        $filteredCodEspecialesQuery = Bitacora::query()
            ->selectRaw('trim(upper(cod_especial)) as cod_especial_normalizado')
            ->groupBy(DB::raw('trim(upper(cod_especial))'));

        $this->applyBitacoraFilters($filteredCodEspecialesQuery, $q, $userId, $codEspecial, $provincia, $regional, $origenCn33, $transportadora, $departmentScope);

        $canEditFromIndex = $paginate && $request->user()?->can('feature.bitacoras.index.edit');
        $latestIdsQuery = Bitacora::query()
            ->whereIn(DB::raw('trim(upper(bitacoras.cod_especial))'), $filteredCodEspecialesQuery)
            ->when($fechaDesde, fn ($query) => $query->where('bitacoras.created_at', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->where('bitacoras.created_at', '<', $fechaHasta->addDay()))
            ->groupByRaw('trim(upper(bitacoras.cod_especial))');

        if ($departamentoOrigen !== null || $departamentoDestino !== null) {
            $this->joinReportLocations($latestIdsQuery)
                ->when($departamentoOrigen, fn ($query) => $query->whereIn(
                    DB::raw(self::REPORT_ORIGIN), [$departamentoOrigen, ...self::REPORT_DEPARTMENTS[$departamentoOrigen]]
                ))
                ->when($departamentoDestino, fn ($query) => $query->whereIn(
                    DB::raw(self::REPORT_DESTINATION), [$departamentoDestino, ...self::REPORT_DEPARTMENTS[$departamentoDestino]]
                ));
        }

        if ($canEditFromIndex) {
            $latestIdsQuery->selectRaw('coalesce(max(case when bitacoras.precio_total is not null and bitacoras.peso is not null then bitacoras.id end), max(bitacoras.id)) as id');
        } else {
            $latestIdsQuery->selectRaw('max(bitacoras.id) as id')->whereNotNull(['bitacoras.precio_total', 'bitacoras.peso']);
        }
        $this->applyBitacoraDepartmentScope($latestIdsQuery, $departmentScope);

        if ($sinOrigenNiDestino) {
            $latestIdsQuery = $this->joinReportLocations(Bitacora::query())
                ->select('bitacoras.id')
                ->whereIn('bitacoras.id', $latestIdsQuery)
                ->where(DB::raw(self::REPORT_ORIGIN), 'SIN ORIGEN')
                ->where(DB::raw(self::REPORT_DESTINATION), 'SIN DESTINO');
        }

        $bitacorasQuery = Bitacora::query()
            ->with([
                'user:id,name',
                'paqueteEms:id,codigo,cod_especial,origen,ciudad',
                'paqueteContrato:id,codigo,cod_especial,origen,destino',
                'paqueteOrdi:id,codigo,cod_especial',
                'paqueteCerti:id,codigo,cod_especial',
            ])
            ->whereIn('id', $latestIdsQuery)
            ->orderByDesc('id');

        $bitacoras = $paginate
            ? $bitacorasQuery->paginate(15)->withQueryString()
            : $bitacorasQuery->get();

        $bitacorasPagina = $paginate ? $bitacoras->getCollection() : $bitacoras;
        $codEspecialesPagina = $bitacorasPagina
            ->pluck('cod_especial')
            ->map(fn ($codigo) => strtoupper(trim((string) $codigo)))
            ->filter()
            ->unique()
            ->values();

        $cn33LocationsPorCodEspecial = collect();
        if ($bitacorasPagina->isNotEmpty()) {
            $cn33Locations = $this->buildCn33LocationSubquery()
                ->whereIn('cod_especial_normalizado', $codEspecialesPagina);

            if ($paginate) {
                $cn33Locations = $this->joinReportLocations(Bitacora::query(), $cn33Locations)
                    ->whereKey($bitacorasPagina->modelKeys())
                    ->selectRaw('trim(upper(bitacoras.cod_especial)) as cod_especial_normalizado')
                    ->addSelect('cn33_locations.origen_departamento', 'cn33_locations.destino_departamento', 'cn33_locations.peso_total')
                    ->selectRaw(self::REPORT_ORIGIN . ' as ruta_origen')
                    ->selectRaw(self::REPORT_DESTINATION . ' as ruta_destino')
                    ->toBase();
            }

            $cn33LocationsPorCodEspecial = $cn33Locations->get()->keyBy('cod_especial_normalizado');
        }
        $cn33PackagesPorCodEspecial = $this->buildCn33PackagesPorCodEspecial($codEspecialesPagina);

        $detallesPorCodEspecial = Bitacora::query()
            ->with([
                'user:id,name',
                'paqueteEms:id,codigo,cod_especial,origen,ciudad',
                'paqueteContrato:id,codigo,cod_especial,origen,destino',
                'paqueteOrdi:id,codigo,cod_especial',
                'paqueteCerti:id,codigo,cod_especial',
            ])
            ->whereIn(DB::raw('trim(upper(cod_especial))'), $codEspecialesPagina)
            ->orderBy('id');
        $this->applyBitacoraDepartmentScope($detallesPorCodEspecial, $departmentScope);
        $detallesPorCodEspecial = $detallesPorCodEspecial->get()
            ->groupBy(fn (Bitacora $bitacora) => strtoupper(trim((string) $bitacora->cod_especial)));

        $users = User::query()
            ->when($departmentScope !== null, function ($query) use ($departmentScope) {
                $this->applyUserDepartmentScope($query, $departmentScope);
            })
            ->when($regional !== '', function ($query) use ($regional) {
                $this->applyUserRegionalFilter($query, $regional);
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        $regionales = $departmentScope ?? $this->departamentosFiltro();
        $origenesCn33 = $regionales;

        $provinciasQuery = Bitacora::query()
            ->select('provincia')
            ->whereNotNull('provincia')
            ->whereRaw("trim(provincia) <> ''")
            ->distinct()
            ->orderBy('provincia');
        $this->applyBitacoraDepartmentScope($provinciasQuery, $departmentScope);
        $provincias = $provinciasQuery->pluck('provincia');

        $transportadorasQuery = Bitacora::query()
            ->selectRaw('trim(upper(transportadora)) as transportadora')
            ->whereNotNull('transportadora')
            ->whereRaw("trim(transportadora) <> ''")
            ->distinct()
            ->orderBy('transportadora');
        $this->applyBitacoraDepartmentScope($transportadorasQuery, $departmentScope);
        $transportadoras = $transportadorasQuery->pluck('transportadora');

        $pendingCn33Alert = $paginate
            ? [
                'count' => 0,
                'grace_hours' => 24,
                'max_days_delay' => 0,
                'regional' => $regionalScope,
                'alert_start_date' => now(),
                'rows' => collect(),
            ]
            : $this->cn33Service->getPendingRegistrationAlert(regional: $regionalScope);

        $reportRows = collect();
        $reportByOrigin = collect();
        $reportByDestination = collect();
        $reportByTransportadora = collect();
        $reportTotals = [
            'total_registros' => 0,
            'total_precio' => 0,
            'total_peso' => 0,
            'origenes' => 0,
            'destinos' => 0,
            'transportadoras' => 0,
        ];
        $reportPreviewAvailable = !$paginate;

        if (!$paginate) {
            $reportRows = $this->buildDepartmentReportRows($latestIdsQuery);
            $reportByOrigin = $reportRows
                ->groupBy('origen_departamento')
                ->map(function ($rows, $origin) {
                    return (object) [
                        'departamento' => $origin,
                        'total_registros' => (int) $rows->sum('total_registros'),
                        'total_precio' => round((float) $rows->sum('total_precio'), 2),
                        'total_peso' => round((float) $rows->sum('total_peso'), 3),
                    ];
                })
                ->sortByDesc('total_precio')
                ->values();

            $reportByDestination = $reportRows
                ->groupBy('destino_departamento')
                ->map(function ($rows, $destination) {
                    return (object) [
                        'departamento' => $destination,
                        'total_registros' => (int) $rows->sum('total_registros'),
                        'total_precio' => round((float) $rows->sum('total_precio'), 2),
                        'total_peso' => round((float) $rows->sum('total_peso'), 3),
                    ];
                })
                ->sortByDesc('total_precio')
                ->values();

            $reportByTransportadora = $this->buildTransportadoraRankingRows($latestIdsQuery);

            $reportTotals = [
                'total_registros' => (int) $reportRows->sum('total_registros'),
                'total_precio' => round((float) $reportRows->sum('total_precio'), 2),
                'total_peso' => round((float) $reportRows->sum('total_peso'), 3),
                'origenes' => $reportByOrigin->count(),
                'destinos' => $reportByDestination->count(),
                'transportadoras' => $reportByTransportadora->count(),
            ];
        }

        return compact(
            'bitacoras',
            'detallesPorCodEspecial',
            'users',
            'provincias',
            'transportadoras',
            'regionales',
            'origenesCn33',
            'departamentosReporte',
            'departamentoOrigen',
            'departamentoDestino',
            'canFilterMissingRoute',
            'sinOrigenNiDestino',
            'fechaDesde',
            'fechaHasta',
            'q',
            'userId',
            'codEspecial',
            'provincia',
            'transportadora',
            'regional',
            'origenCn33',
            'pendingCn33Alert',
            'reportRows',
            'reportByOrigin',
            'reportByDestination',
            'reportByTransportadora',
            'reportTotals',
            'reportPreviewAvailable',
            'cn33LocationsPorCodEspecial',
            'cn33PackagesPorCodEspecial',
            'departmentScope'
        );
    }

    private function joinReportLocations(Builder $query, ?QueryBuilder $cn33Locations = null): Builder
    {
        return $query
            ->leftJoin('paquetes_ems as pe', 'pe.id', '=', 'bitacoras.paquetes_ems_id')
            ->leftJoin('paquetes_contrato as pc', 'pc.id', '=', 'bitacoras.paquetes_contrato_id')
            ->leftJoinSub($cn33Locations ?? $this->buildCn33LocationSubquery(), 'cn33_locations', function ($join) {
                $join->on('cn33_locations.cod_especial_normalizado', '=', DB::raw('trim(upper(bitacoras.cod_especial))'));
            });
    }

    private function buildDepartmentReportRows($latestIdsQuery)
    {
        $origenExpr = self::REPORT_ORIGIN;
        $destinoExpr = self::REPORT_DESTINATION;

        return $this->joinReportLocations(Bitacora::query())
            ->whereIn('bitacoras.id', $latestIdsQuery)
            ->selectRaw("
                {$origenExpr} as origen_departamento,
                {$destinoExpr} as destino_departamento,
                COUNT(*) as total_registros,
                MIN(bitacoras.created_at) as period_start,
                MAX(bitacoras.created_at) as period_end,
                COALESCE(SUM(bitacoras.precio_total), 0) as total_precio,
                COALESCE(SUM(COALESCE(bitacoras.peso, cn33_locations.peso_total, 0)), 0) as total_peso
            ")
            ->withCasts(['period_start' => 'datetime', 'period_end' => 'datetime'])
            ->groupByRaw("
                {$origenExpr},
                {$destinoExpr}
            ")
            ->orderByDesc('total_precio')
            ->get();
    }

    private function buildCn33LocationSubquery()
    {
        $ems = DB::table('paquetes_ems')
            ->selectRaw("
                trim(upper(cod_especial)) as cod_especial_normalizado,
                trim(upper(coalesce(origen, ''))) as origen_departamento,
                trim(upper(coalesce(ciudad, ''))) as destino_departamento,
                coalesce(peso, 0) as peso
            ")
            ->whereNotNull('cod_especial')
            ->whereRaw("trim(cod_especial) <> ''");

        $contratos = DB::table('paquetes_contrato')
            ->selectRaw("
                trim(upper(cod_especial)) as cod_especial_normalizado,
                trim(upper(coalesce(origen, ''))) as origen_departamento,
                trim(upper(coalesce(destino, ''))) as destino_departamento,
                coalesce(peso, 0) as peso
            ")
            ->whereNotNull('cod_especial')
            ->whereRaw("trim(cod_especial) <> ''");

        $ems->unionAll($contratos);

        return DB::query()
            ->fromSub($ems, 'cn33_source_locations')
            ->selectRaw("
                cod_especial_normalizado,
                max(nullif(origen_departamento, '')) as origen_departamento,
                max(nullif(destino_departamento, '')) as destino_departamento,
                sum(coalesce(peso, 0)) as peso_total
            ")
            ->groupBy('cod_especial_normalizado');
    }

    private function buildCn33PackagesPorCodEspecial($codEspeciales)
    {
        $codigos = collect($codEspeciales)
            ->map(fn ($codigo) => strtoupper(trim((string) $codigo)))
            ->filter()
            ->unique()
            ->values();

        if ($codigos->isEmpty()) {
            return collect();
        }

        $ems = DB::table('paquetes_ems')
            ->whereIn(DB::raw('trim(upper(cod_especial))'), $codigos)
            ->orderBy('id')
            ->get(['id', 'codigo', 'cod_especial', 'origen', 'ciudad', 'peso'])
            ->map(fn ($row) => (object) [
                'tipo' => 'EMS',
                'id' => (int) $row->id,
                'codigo' => (string) ($row->codigo ?? ''),
                'cod_especial' => strtoupper(trim((string) $row->cod_especial)),
                'origen' => strtoupper(trim((string) ($row->origen ?? ''))),
                'destino' => strtoupper(trim((string) ($row->ciudad ?? ''))),
                'peso' => $row->peso,
            ]);

        $contratos = DB::table('paquetes_contrato')
            ->whereIn(DB::raw('trim(upper(cod_especial))'), $codigos)
            ->orderBy('id')
            ->get(['id', 'codigo', 'cod_especial', 'origen', 'destino', 'peso'])
            ->map(fn ($row) => (object) [
                'tipo' => 'CONTRATO',
                'id' => (int) $row->id,
                'codigo' => (string) ($row->codigo ?? ''),
                'cod_especial' => strtoupper(trim((string) $row->cod_especial)),
                'origen' => strtoupper(trim((string) ($row->origen ?? ''))),
                'destino' => strtoupper(trim((string) ($row->destino ?? ''))),
                'peso' => $row->peso,
            ]);

        $ordinarios = DB::table('paquetes_ordi')
            ->whereIn(DB::raw('trim(upper(cod_especial))'), $codigos)
            ->orderBy('id')
            ->get(['id', 'codigo', 'cod_especial', 'ciudad', 'peso'])
            ->map(fn ($row) => (object) [
                'tipo' => 'ORDINARIO',
                'id' => (int) $row->id,
                'codigo' => (string) ($row->codigo ?? ''),
                'cod_especial' => strtoupper(trim((string) $row->cod_especial)),
                'origen' => '',
                'destino' => strtoupper(trim((string) ($row->ciudad ?? ''))),
                'peso' => $row->peso,
            ]);

        $certificados = DB::table('paquetes_certi')
            ->where(function ($query) use ($codigos) {
                $query->whereIn(DB::raw('trim(upper(cod_especial))'), $codigos)
                    ->orWhereIn(DB::raw('trim(upper(codigo))'), $codigos);
            })
            ->orderBy('id')
            ->get(['id', 'codigo', 'cod_especial', 'cuidad', 'peso'])
            ->map(fn ($row) => (object) [
                'tipo' => 'CERTIFICADO',
                'id' => (int) $row->id,
                'codigo' => (string) ($row->codigo ?? ''),
                'cod_especial' => strtoupper(trim((string) (($row->cod_especial ?? '') ?: ($row->codigo ?? '')))),
                'origen' => '',
                'destino' => strtoupper(trim((string) ($row->cuidad ?? ''))),
                'peso' => $row->peso,
            ]);

        return $ems
            ->concat($contratos)
            ->concat($ordinarios)
            ->concat($certificados)
            ->groupBy('cod_especial');
    }

    private function buildDepartmentReportPayload(array $data): array
    {
        $reportRows = $data['reportRows'];
        $periodStart = $reportRows->min('period_start');
        $periodEnd = $reportRows->max('period_end');
        $selectedFilters = array_filter([
            'Fecha desde' => $data['fechaDesde']?->format('d/m/Y'),
            'Fecha hasta' => $data['fechaHasta']?->format('d/m/Y'),
            'Departamento de origen' => $data['departamentoOrigen'],
            'Departamento de destino' => $data['departamentoDestino'],
            'Ruta' => $data['sinOrigenNiDestino'] ? 'Sin origen ni destino' : null,
        ]);

        return [
            'generatedAt' => now(),
            'reportPeriod' => $periodStart && $periodEnd
                ? 'Del ' . $periodStart->format('d/m/Y') . ' al ' . $periodEnd->format('d/m/Y')
                : 'Sin fechas de registro',
            'reportSelection' => $selectedFilters,
            'filters' => [
                'q' => (string) ($data['q'] ?? ''),
                'regional' => (string) ($data['regional'] ?? ''),
                'user' => optional(collect($data['users'] ?? [])->firstWhere('id', (int) ($data['userId'] ?? 0)))->name,
                'codEspecial' => (string) ($data['codEspecial'] ?? ''),
                'provincia' => (string) ($data['provincia'] ?? ''),
                'transportadora' => (string) ($data['transportadora'] ?? ''),
                'origenCn33' => (string) ($data['origenCn33'] ?? ''),
            ],
            'reportRows' => $reportRows,
            'reportByOrigin' => $data['reportByOrigin'] ?? collect(),
            'reportByDestination' => $data['reportByDestination'] ?? collect(),
            'reportByTransportadora' => $data['reportByTransportadora'] ?? collect(),
            'reportTotals' => $data['reportTotals'] ?? [],
        ];
    }

    private function buildTransportadoraRankingRows($latestIdsQuery)
    {
        return Bitacora::query()
            ->from('bitacoras as b')
            ->whereIn('b.id', $latestIdsQuery)
            ->selectRaw("
                COALESCE(NULLIF(trim(upper(COALESCE(b.transportadora, ''))), ''), 'SIN TRANSPORTADORA') as transportadora,
                COUNT(*) as total_registros,
                COALESCE(SUM(b.precio_total), 0) as total_precio,
                COALESCE(SUM(b.peso), 0) as total_peso
            ")
            ->groupByRaw("COALESCE(NULLIF(trim(upper(COALESCE(b.transportadora, ''))), ''), 'SIN TRANSPORTADORA')")
            ->orderByDesc('total_registros')
            ->orderByDesc('total_precio')
            ->get();
    }

    private function applyBitacoraFilters(
        $query,
        string $q,
        int $userId,
        string $codEspecial,
        string $provincia,
        string $regional,
        string $origenCn33,
        string $transportadora,
        ?array $departmentScope = null
    ): void
    {
        $query
            ->when($userId > 0, function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->when($regional !== '', function ($query) use ($regional) {
                $query->whereHas('user', function ($userQuery) use ($regional) {
                    $this->applyUserRegionalFilter($userQuery, $regional);
                });
            })
            ->when($codEspecial !== '', function ($query) use ($codEspecial) {
                $query->whereRaw('trim(upper(cod_especial)) = ?', [$codEspecial]);
            })
            ->when($provincia !== '', function ($query) use ($provincia) {
                $query->whereRaw('trim(upper(COALESCE(provincia, \'\'))) = ?', [$provincia]);
            })
            ->when($origenCn33 !== '', function ($query) use ($origenCn33) {
                $query->where(function ($sub) use ($origenCn33) {
                    $sub->whereHas('paqueteEms', function ($emsQuery) use ($origenCn33) {
                        $emsQuery->whereRaw('trim(upper(COALESCE(origen, \'\'))) = ?', [$origenCn33]);
                    })
                        ->orWhereHas('paqueteContrato', function ($contratoQuery) use ($origenCn33) {
                            $contratoQuery->whereRaw('trim(upper(COALESCE(origen, \'\'))) = ?', [$origenCn33]);
                        });
                });
            })
            ->when($transportadora !== '', function ($query) use ($transportadora) {
                $query->whereRaw("trim(upper(COALESCE(transportadora, ''))) = ?", [$transportadora]);
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('cod_especial', 'ILIKE', "%{$q}%")
                        ->orWhere('transportadora', 'ILIKE', "%{$q}%")
                        ->orWhere('provincia', 'ILIKE', "%{$q}%")
                        ->orWhere('factura', 'ILIKE', "%{$q}%")
                        ->orWhereHas('user', function ($userQuery) use ($q) {
                            $userQuery->where('name', 'ILIKE', "%{$q}%");
                        })
                        ->orWhereHas('paqueteEms', function ($emsQuery) use ($q) {
                            $emsQuery->where('codigo', 'ILIKE', "%{$q}%")
                                ->orWhere('cod_especial', 'ILIKE', "%{$q}%");
                        })
                        ->orWhereHas('paqueteContrato', function ($contratoQuery) use ($q) {
                            $contratoQuery->where('codigo', 'ILIKE', "%{$q}%")
                                ->orWhere('cod_especial', 'ILIKE', "%{$q}%");
                        })
                        ->orWhereHas('paqueteOrdi', function ($ordiQuery) use ($q) {
                            $ordiQuery->where('codigo', 'ILIKE', "%{$q}%")
                                ->orWhere('cod_especial', 'ILIKE', "%{$q}%");
                        })
                        ->orWhereHas('paqueteCerti', function ($certiQuery) use ($q) {
                            $certiQuery->where('codigo', 'ILIKE', "%{$q}%")
                                ->orWhere('cod_especial', 'ILIKE', "%{$q}%");
                        });
                });
            });

        $this->applyBitacoraDepartmentScope($query, $departmentScope);
    }

    private function applyBitacoraDepartmentScope($query, ?array $departments): void
    {
        if ($departments === null) {
            return;
        }

        $query->whereHas('user', function ($userQuery) use ($departments) {
            $this->applyUserDepartmentScope($userQuery, $departments);
        });
    }

    private function applyUserDepartmentScope($query, array $departments): void
    {
        if ($departments === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($departmentQuery) use ($departments) {
            foreach ($departments as $department) {
                $departmentQuery->orWhere(function ($regionalQuery) use ($department) {
                    $this->applyUserRegionalFilter($regionalQuery, $department);
                });
            }
        });
    }

    private function applyUserRegionalFilter($query, string $regional): void
    {
        $query->where(function ($sub) use ($regional) {
            $sub->whereRaw('trim(upper(COALESCE(ciudad, \'\'))) = ?', [$regional])
                ->orWhereJsonContains('regionales', $regional);
        });
    }

    private function departamentosFiltro(): array
    {
        return ['LA PAZ', 'COCHABAMBA', 'SANTA CRUZ', 'ORURO', 'POTOSI', 'TARIJA', 'SUCRE', 'TRINIDAD', 'COBIJA'];
    }

    public function create(): View
    {
        $regionalScope = $this->resolveRegionalScopeForUser(Auth::user());

        return view('bitacoras.create', [
            'bitacora' => new Bitacora(),
            'maxPesoKg' => self::MAX_PESO_KG,
            'pendingCn33Alert' => $this->cn33Service->getPendingRegistrationAlert(regional: $regionalScope, includePackages: false),
        ]);
    }

    public function cn33Summary(Request $request): JsonResponse
    {
        $codEspecial = strtoupper(trim((string) $request->query('cod_especial', '')));
        $regionalScope = $this->resolveRegionalScopeForUser($request->user());
        $summary = $this->cn33Service->getDispatchSummary($codEspecial, $regionalScope);

        return response()->json($summary);
    }

    public function extractFacturaQr(Request $request): JsonResponse
    {
        @set_time_limit(120);

        $request->validate([
            'imagen_factura' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);

        $file = $request->file('imagen_factura');
        $startedAt = microtime(true);

        Log::info('Bitacora QR: solicitud recibida.', [
            'file' => $file?->getClientOriginalName(),
            'mime' => $file?->getMimeType(),
            'size' => $file?->getSize(),
            'user_id' => $request->user()?->id,
        ]);

        $result = $this->facturaQrService->extractFromUploadedFile($file);

        Log::info('Bitacora QR: solicitud finalizada.', [
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        if (!($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        return $this->facturaQrJsonResponse($result);
    }

    public function extractFacturaQrText(Request $request): JsonResponse
    {
        $request->validate([
            'qr_text' => ['required', 'string', 'max:4096'],
        ]);

        $startedAt = microtime(true);
        $qrText = (string) $request->input('qr_text');

        Log::info('Bitacora QR: texto recibido desde camara.', [
            'user_id' => $request->user()?->id,
            'qr_preview' => \Illuminate\Support\Str::limit($qrText, 160),
        ]);

        $result = $this->facturaQrService->extractFromQrText($qrText);

        Log::info('Bitacora QR: texto de camara procesado.', [
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        if (!($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        return $this->facturaQrJsonResponse($result);
    }

    private function facturaQrJsonResponse(array $result): JsonResponse
    {
        $invoiceData = $result['invoice_data'] ?? [];

        return response()->json([
            'success' => true,
            'message' => $result['message'] ?? 'QR procesado correctamente.',
            'data' => [
                'qr_url' => $result['qr_url'] ?? null,
                'qr_texto' => $result['qr_text'] ?? null,
                'factura' => $invoiceData['numero_factura'] ?? null,
                'precio_total' => $invoiceData['monto_total'] ?? null,
                'factura_fecha_emision' => $invoiceData['fecha_emision'] ?? null,
                'factura_nit_emisor' => $invoiceData['nit_emisor'] ?? null,
                'factura_cuf' => $invoiceData['cuf'] ?? null,
                'factura_razon_social' => $invoiceData['razon_social_emisor'] ?? null,
                'factura_cliente' => $invoiceData['nombre_cliente'] ?? null,
                'factura_direccion' => $invoiceData['direccion_emisor'] ?? null,
                'qr_datos' => $invoiceData,
                'verificado' => (bool) ($invoiceData['verified'] ?? false),
            ],
        ]);
    }

    private function resolveRegionalScopeForUser($user): ?string
    {
        if (!$user) {
            return null;
        }

        if (method_exists($user, 'hasGlobalDepartmentAccess') && $user->hasGlobalDepartmentAccess()) {
            return null;
        }

        if (!method_exists($user, 'hasRole')) {
            return null;
        }

        if ($user->hasRole('encargado_ems') || $user->hasRole('cartero_ems')) {
            $regional = strtoupper(trim((string) ($user->ciudad ?? '')));

            return $regional !== '' ? $regional : null;
        }

        return null;
    }

    private function resolveBitacoraDepartmentScope($user): ?array
    {
        if ($this->canViewAllBitacoras($user)) {
            return null;
        }

        if (!$user) {
            return [];
        }

        $departments = method_exists($user, 'regionalesLista')
            ? $user->regionalesLista()
            : [(string) ($user->ciudad ?? '')];

        return collect($departments)
            ->map(fn ($department) => strtoupper(trim((string) $department)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function canViewAllBitacoras($user): bool
    {
        if (!$user) {
            return false;
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        if (!method_exists($user, 'hasRole')) {
            return false;
        }

        return $user->hasRole('administrador')
            || $user->hasRole('admin')
            || $user->hasRole('administrador_operaciones');
    }

    private function ensureBitacoraDepartmentAccess(Bitacora $bitacora, $user): void
    {
        $departmentScope = $this->resolveBitacoraDepartmentScope($user);
        if ($departmentScope === null) {
            return;
        }

        $query = Bitacora::query()->whereKey($bitacora->getKey());
        $this->applyBitacoraDepartmentScope($query, $departmentScope);

        abort_unless($query->exists(), 404);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateStoreData($request);
        try {
            $bitacora = $this->storeManualBitacora($payload);
        } catch (\Throwable $error) {
            if ($payload['imagen_factura'] !== null) {
                Storage::disk('public')->delete($payload['imagen_factura']);
            }

            throw $error;
        }

        return redirect()
            ->route('bitacoras.index')
            ->with('success', 'Bitacora manual registrada correctamente para el cod_especial ' . $bitacora->cod_especial . '.');
    }

    public function edit(Bitacora $bitacora): View
    {
        $user = Auth::user();
        $this->ensureBitacoraDepartmentAccess($bitacora, $user);

        $users = User::query();
        $departments = $this->resolveBitacoraDepartmentScope($user);
        if ($departments !== null) {
            $this->applyUserDepartmentScope($users, $departments);
        }

        foreach (self::EDIT_PACKAGE_LINKS as [, $relation]) {
            $bitacora->load("{$relation}:id,codigo");
        }

        return view('bitacoras.edit', [
            'bitacora' => $bitacora,
            'maxPesoKg' => max(self::MAX_PESO_KG, (float) $bitacora->peso),
            'responsables' => $users->orderBy('name')->get(['id', 'name']),
            'packageLinks' => self::EDIT_PACKAGE_LINKS,
        ]);
    }

    public function update(Request $request, Bitacora $bitacora): RedirectResponse
    {
        $this->ensureBitacoraDepartmentAccess($bitacora, $request->user());

        $data = $this->validateEditData($request, $bitacora);
        $newFile = null;
        if ($file = $request->file('imagen_factura')) {
            if ($data['leer_qr_archivo'] ?? true) {
                $extracted = array_filter($this->mergeQrFacturaData([], $file), fn ($value) => $value !== null);
                $manual = ($data['leer_qr_archivo'] ?? false)
                    ? array_filter($data, fn ($value) => $value !== null)
                    : $data;
                $data = array_replace($data, array_diff_key($extracted, $manual));
            }
            $newFile = $this->storeOptimizedFacturaFile($file);
        }

        $removeFile = $data['quitar_imagen_factura'] ?? false;
        unset($data['imagen_factura'], $data['quitar_imagen_factura'], $data['leer_qr_archivo']);
        if ($newFile !== null || $removeFile) {
            $data['imagen_factura'] = $newFile;
        }

        try {
            $save = function () use ($bitacora, $data, $request): array {
                $current = Bitacora::query()->lockForUpdate()->findOrFail($bitacora->getKey());
                $this->ensureBitacoraDepartmentAccess($current, $request->user());

                if (isset($data['cod_especial']) && $this->normalizeUpperOrNull($data['cod_especial']) !== $this->normalizeUpperOrNull($current->cod_especial)) {
                    BitacoraSpecialCode::ensureAvailable($data['cod_especial']);
                }

                $current->forceFill($data);
                $changed = $current->isDirty();
                $oldFile = $current->isDirty('imagen_factura') ? $current->getOriginal('imagen_factura') : null;

                if ($changed) {
                    $current->save();
                }

                return [$changed, $oldFile];
            };
            [$changed, $oldFile] = isset($data['cod_especial'])
                ? BitacoraSpecialCode::synchronized($data['cod_especial'], $save)
                : DB::transaction($save);
        } catch (\Throwable $error) {
            if ($newFile !== null) {
                Storage::disk('public')->delete($newFile);
            }

            throw $error;
        }

        if ($oldFile && !Bitacora::query()->where('imagen_factura', $oldFile)->exists()) {
            Storage::disk('public')->delete($oldFile);
        }

        return redirect()
            ->route('bitacoras.index')
            ->with('success', $changed ? 'Bitácora actualizada correctamente.' : 'La bitácora quedó sin cambios.');
    }

    public function destroy(Bitacora $bitacora): RedirectResponse
    {
        $this->ensureBitacoraDepartmentAccess($bitacora, Auth::user());

        if (!empty($bitacora->imagen_factura) && Storage::disk('public')->exists($bitacora->imagen_factura)) {
            Storage::disk('public')->delete($bitacora->imagen_factura);
        }

        $bitacora->delete();

        return redirect()
            ->route('bitacoras.index')
            ->with('success', 'Bitacora eliminada correctamente.');
    }

    private function validateStoreData(Request $request): array
    {
        $validator = Validator::make(
            $request->all(),
            [
                'cod_especial' => ['required', 'string', 'max:50'],
                'tipo_transporte' => ['required', 'in:aereo,terrestre'],
                'transportadora' => ['required_if:tipo_transporte,terrestre', 'nullable', 'string', 'max:255'],
                'provincia' => ['nullable', 'string', 'max:255'],
                'factura' => ['required', 'string', 'max:255'],
                'precio_total' => ['required', 'numeric', 'min:0'],
                'peso' => ['required', 'numeric', 'min:0', 'max:' . self::MAX_PESO_KG],
                'imagen_factura' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            ],
            [
                'peso.max' => 'El peso no puede ser mayor a :max kg.',
            ],
            [
                'cod_especial' => 'cod especial',
                'tipo_transporte' => 'tipo de transporte',
                'transportadora' => 'transportadora',
                'provincia' => 'provincia',
                'factura' => 'factura',
                'precio_total' => 'precio total',
                'peso' => 'peso',
                'imagen_factura' => 'imagen de factura',
            ]
        );

        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->has('cod_especial')) {
                return;
            }

            $codEspecial = strtoupper(trim((string) $request->input('cod_especial')));
            if ($codEspecial === '') {
                return;
            }

            if (BitacoraSpecialCode::exists($codEspecial)) {
                $validator->errors()->add('cod_especial', BitacoraSpecialCode::DUPLICATE_MESSAGE);

                return;
            }

            $emsExists = PaqueteEms::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                ->exists();

            $contratoExists = Recojo::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                ->exists();

            $ordiExists = PaqueteOrdi::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                ->exists();

            $certiExists = PaqueteCerti::query()
                ->where(function ($query) use ($codEspecial) {
                    $query->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                        ->orWhereRaw('trim(upper(COALESCE(codigo, \'\'))) = ?', [$codEspecial]);
                })
                ->exists();

            $intExists = PaqueteInt::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                ->exists();

            $solicitudExists = Schema::hasTable('solicitud_clientes') && SolicitudCliente::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codEspecial])
                ->exists();

            if (!$emsExists && !$contratoExists && !$ordiExists && !$certiExists && !$intExists && !$solicitudExists) {
                $validator->errors()->add('cod_especial', 'No existen paquetes EMS, contratos, ordinarios, certificados, INT, solicitudes o envios Delivery Express con ese codigo.');
            }
        });

        $data = $validator->validate();

        $codEspecial = strtoupper(trim((string) ($data['cod_especial'] ?? '')));
        $totales = $this->obtenerTotalesPorCodEspecial($codEspecial);
        $tipoTransporte = $data['tipo_transporte'];

        unset($data['tipo_transporte']);
        $data['cod_especial'] = $codEspecial;
        $data['user_id'] = (int) Auth::id();
        $data['transportadora'] = $tipoTransporte === 'aereo'
            ? 'BOA'
            : $this->normalizeUpperOrNull($data['transportadora'] ?? null);
        $data['provincia'] = $this->normalizeUpperOrNull($data['provincia'] ?? null);
        $data['factura'] = $this->emptyToNull($data['factura'] ?? null);
        $data['precio_total'] = $data['precio_total'] ?? ($totales['precio_total'] > 0 ? $totales['precio_total'] : null);
        $data['peso'] = $data['peso'] ?? $totales['peso'];
        $data['qr_url'] = null;
        $data['qr_texto'] = null;
        $data['qr_datos'] = null;
        $data['factura_fecha_emision'] = null;
        $data['factura_nit_emisor'] = null;
        $data['factura_cuf'] = null;
        $data['factura_razon_social'] = null;
        $data['factura_cliente'] = null;
        $data['factura_direccion'] = null;
        $data['imagen_factura'] = null;

        if ($request->hasFile('imagen_factura')) {
            $data = $this->mergeQrFacturaData($data, $request->file('imagen_factura'));
            $data['imagen_factura'] = $this->storeOptimizedFacturaFile($request->file('imagen_factura'));
        }

        return $data;
    }

    private function storeManualBitacora(array $payload): Bitacora
    {
        return BitacoraSpecialCode::create([
            'paquetes_ems_id' => null,
            'paquetes_contrato_id' => null,
            'paquetes_ordi_id' => null,
            'paquetes_certi_id' => null,
            'user_id' => $payload['user_id'],
            'cod_especial' => $payload['cod_especial'],
            'transportadora' => $payload['transportadora'],
            'provincia' => $payload['provincia'],
            'factura' => $payload['factura'],
            'precio_total' => $payload['precio_total'],
            'peso' => $payload['peso'],
            'qr_url' => $payload['qr_url'] ?? null,
            'qr_texto' => $payload['qr_texto'] ?? null,
            'qr_datos' => $payload['qr_datos'] ?? null,
            'factura_fecha_emision' => $payload['factura_fecha_emision'] ?? null,
            'factura_nit_emisor' => $payload['factura_nit_emisor'] ?? null,
            'factura_cuf' => $payload['factura_cuf'] ?? null,
            'factura_razon_social' => $payload['factura_razon_social'] ?? null,
            'factura_cliente' => $payload['factura_cliente'] ?? null,
            'factura_direccion' => $payload['factura_direccion'] ?? null,
            'imagen_factura' => $payload['imagen_factura'] ?? null,
        ]);
    }

    private function validateEditData(Request $request, Bitacora $bitacora): array
    {
        $departments = $this->resolveBitacoraDepartmentScope($request->user());
        $maxPesoKg = max(self::MAX_PESO_KG, (float) $bitacora->peso);
        $responsable = Rule::exists('users', 'id');
        if ($departments !== null) {
            $responsable->where(fn ($query) => $this->applyUserDepartmentScope($query, $departments));
        }

        $packageRules = [];
        $packageLabels = [];
        foreach (self::EDIT_PACKAGE_LINKS as $field => [$label, , $table, $departmentColumn]) {
            $packageLabels[$field] = $label;
            $packageRules[$field] = ['bail', 'nullable', 'integer', 'min:1'];
            $packageId = $request->input($field);
            if (is_scalar($packageId) && (string) $packageId === (string) $bitacora->{$field}) {
                continue;
            }

            $package = Rule::exists($table, 'id');
            if ($departments !== null) {
                $package->where(fn ($query) => $query->whereIn(DB::raw("trim(upper({$departmentColumn}))"), $departments));
            }
            $packageRules[$field][] = $package;
        }

        $data = $request->validate(
            [
                'cod_especial' => ['bail', 'sometimes', 'required', 'string', 'max:50', function ($attribute, $value, $fail) use ($bitacora) {
                    $code = $this->normalizeUpperOrNull($value);
                    if ($code !== $this->normalizeUpperOrNull($bitacora->cod_especial)
                        && BitacoraSpecialCode::exists($code)) {
                        $fail(BitacoraSpecialCode::DUPLICATE_MESSAGE);
                    }
                }],
                'user_id' => ['bail', 'sometimes', 'required', 'integer', $responsable],
                'created_at' => ['nullable', 'date'],
                ...$packageRules,
                'transportadora' => ['nullable', 'string', 'max:255'],
                'provincia' => ['nullable', 'string', 'max:255'],
                'factura' => ['nullable', 'string', 'max:255'],
                'precio_total' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
                'peso' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:' . $maxPesoKg],
                'qr_url' => ['nullable', 'url', 'max:255'],
                'qr_texto' => ['nullable', 'string'],
                'qr_datos' => ['bail', 'nullable', 'json', function ($attribute, $value, $fail) {
                    if (!is_array(json_decode($value, true))) {
                        $fail('Los datos del QR deben ser un objeto o una lista JSON.');
                    }
                }],
                'factura_fecha_emision' => ['nullable', 'date'],
                'factura_nit_emisor' => ['nullable', 'string', 'max:50'],
                'factura_cuf' => ['nullable', 'string', 'max:255'],
                'factura_razon_social' => ['nullable', 'string', 'max:255'],
                'factura_cliente' => ['nullable', 'string', 'max:255'],
                'factura_direccion' => ['nullable', 'string', 'max:255'],
                'imagen_factura' => ['nullable', 'prohibited_if:quitar_imagen_factura,true,1', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
                'quitar_imagen_factura' => ['boolean'],
                'leer_qr_archivo' => ['boolean'],
            ],
            [
                'peso.max' => 'El peso no puede ser mayor a :max kg.',
                'qr_datos.json' => 'Los datos del QR deben estar en formato JSON válido.',
                'imagen_factura.prohibited_if' => 'Elige entre reemplazar el archivo o quitarlo.',
            ],
            [
                'cod_especial' => 'código especial',
                'user_id' => 'usuario responsable',
                'created_at' => 'fecha de registro',
                ...$packageLabels,
                'transportadora' => 'transportadora',
                'provincia' => 'provincia',
                'factura' => 'factura',
                'precio_total' => 'precio total',
                'peso' => 'peso',
                'qr_url' => 'enlace del QR',
                'qr_texto' => 'texto del QR',
                'qr_datos' => 'datos del QR',
                'factura_fecha_emision' => 'fecha de emisión',
                'factura_nit_emisor' => 'NIT del emisor',
                'factura_cuf' => 'CUF',
                'factura_razon_social' => 'razón social',
                'factura_cliente' => 'cliente de factura',
                'factura_direccion' => 'dirección de factura',
                'imagen_factura' => 'archivo de factura',
            ]
        );

        foreach (['cod_especial', 'transportadora', 'provincia'] as $field) {
            if (array_key_exists($field, $data)) {
                $normalized = $this->normalizeUpperOrNull($data[$field]);
                $data[$field] = $normalized === $this->normalizeUpperOrNull($bitacora->{$field})
                    ? $bitacora->{$field}
                    : $normalized;
            }
        }

        foreach (['created_at', 'factura_fecha_emision'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->normalizeDateTimeOrNull($data[$field]);
            }
        }

        if (isset($data['qr_datos'])) {
            $data['qr_datos'] = json_decode($data['qr_datos']);
        }

        return $data;
    }

    private function obtenerTotalesPorCodEspecial(string $codEspecial): array
    {
        $codigo = strtoupper(trim($codEspecial));

        $pesoEms = (float) PaqueteEms::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('peso');

        $pesoContrato = (float) Recojo::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('peso');

        $pesoOrdi = (float) PaqueteOrdi::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('peso');

        $pesoCerti = (float) PaqueteCerti::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
                    ->orWhereRaw('trim(upper(COALESCE(codigo, \'\'))) = ?', [$codigo]);
            })
            ->sum('peso');

        $pesoSolicitud = Schema::hasTable('solicitud_clientes')
            ? (float) SolicitudCliente::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
                ->sum('peso')
            : 0.0;

        $pesoInt = (float) PaqueteInt::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('peso');

        $precioEms = (float) PaqueteEms::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('precio');

        $precioContrato = (float) Recojo::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('precio');

        $precioInt = (float) PaqueteInt::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
            ->sum('precio');

        $precioSolicitud = Schema::hasTable('solicitud_clientes')
            ? (float) SolicitudCliente::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigo])
                ->sum('precio')
            : 0.0;

        return [
            'peso' => round($pesoEms + $pesoContrato + $pesoOrdi + $pesoCerti + $pesoInt + $pesoSolicitud, 3),
            'precio_total' => round($precioEms + $precioContrato + $precioInt + $precioSolicitud, 2),
        ];
    }

    private function emptyToNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function normalizeUpperOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : strtoupper($text);
    }

    private function normalizeDateTimeOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($text)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function mergeQrFacturaData(array $data, UploadedFile $file): array
    {
        $result = $this->facturaQrService->extractFromUploadedFile($file);
        if (!($result['success'] ?? false)) {
            return $data;
        }

        $invoiceData = $result['invoice_data'] ?? [];

        $data['qr_url'] = $result['qr_url'] ?? ($data['qr_url'] ?? null);
        $data['qr_texto'] = $result['qr_text'] ?? ($data['qr_texto'] ?? null);
        $data['qr_datos'] = $invoiceData;
        $data['factura'] = $data['factura'] ?? ($invoiceData['numero_factura'] ?? null);
        $data['precio_total'] = $data['precio_total'] ?? ($invoiceData['monto_total'] ?? null);
        $data['factura_fecha_emision'] = $data['factura_fecha_emision'] ?? $this->normalizeDateTimeOrNull($invoiceData['fecha_emision'] ?? null);
        $data['factura_nit_emisor'] = $data['factura_nit_emisor'] ?? ($invoiceData['nit_emisor'] ?? null);
        $data['factura_cuf'] = $data['factura_cuf'] ?? ($invoiceData['cuf'] ?? null);
        $data['factura_razon_social'] = $data['factura_razon_social'] ?? ($invoiceData['razon_social_emisor'] ?? null);
        $data['factura_cliente'] = $data['factura_cliente'] ?? ($invoiceData['nombre_cliente'] ?? null);
        $data['factura_direccion'] = $data['factura_direccion'] ?? ($invoiceData['direccion_emisor'] ?? null);

        return $data;
    }

    private function storeOptimizedFacturaFile(UploadedFile $file): string
    {
        $optimized = $this->canOptimizeFacturaImage($file) ? $this->buildOptimizedFacturaImageBinary($file) : null;
        if ($optimized === null) {
            $path = $file->store('bitacoras/facturas', 'public');
            if ($path === false) {
                throw new \RuntimeException('No se pudo guardar el archivo de factura.');
            }

            return $path;
        }

        $relativePath = 'bitacoras/facturas/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . $optimized['extension'];
        if (!Storage::disk('public')->put($relativePath, $optimized['binary'])) {
            throw new \RuntimeException('No se pudo guardar el archivo de factura.');
        }

        return $relativePath;
    }

    private function canOptimizeFacturaImage(UploadedFile $file): bool
    {
        $mime = strtolower((string) $file->getMimeType());

        return str_starts_with($mime, 'image/') && function_exists('imagecreatefromstring');
    }

    private function buildOptimizedFacturaImageBinary(UploadedFile $file): ?array
    {
        $source = null;
        $canvas = null;

        try {
            $binary = $file->get();
            if ($binary === false || $binary === '') {
                return null;
            }

            $imageInfo = @getimagesizefromstring($binary) ?: [];
            $sourceWidth = (int) ($imageInfo[0] ?? 0);
            $sourceHeight = (int) ($imageInfo[1] ?? 0);
            if ($sourceWidth <= 0 || $sourceHeight <= 0 || ($sourceWidth * $sourceHeight) > self::FACTURA_IMAGE_MAX_PIXELS) {
                return null;
            }

            $source = @imagecreatefromstring($binary);
            if ($source === false) {
                return null;
            }

            [$targetWidth, $targetHeight] = $this->resolveFacturaImageDimensions($sourceWidth, $sourceHeight, self::FACTURA_IMAGE_MAX_SIDE);
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            $background = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $background);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

            imagedestroy($source);
            $source = null;

            $originalSize = (int) $file->getSize();
            $webpBinary = null;

            if (function_exists('imagewebp')) {
                $webpBinary = $this->encodeGdImage($canvas, 'webp', 74);
                if ($webpBinary !== null && strlen($webpBinary) < $originalSize) {
                    return [
                        'binary' => $webpBinary,
                        'extension' => 'webp',
                    ];
                }
            }

            $jpegBinary = $this->encodeGdImage($canvas, 'jpeg', 78);
            if ($jpegBinary !== null && strlen($jpegBinary) < $originalSize) {
                return [
                    'binary' => $jpegBinary,
                    'extension' => 'jpg',
                ];
            }

            return null;
        } catch (\Throwable $e) {
            Log::warning('Bitacora factura: no se pudo optimizar la imagen subida.', [
                'file' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'message' => $e->getMessage(),
            ]);

            return null;
        } finally {
            if ($source !== null && $source !== false) {
                imagedestroy($source);
            }

            if ($canvas !== null && $canvas !== false) {
                imagedestroy($canvas);
            }
        }
    }

    private function resolveFacturaImageDimensions(int $width, int $height, int $maxSide): array
    {
        if ($width <= $maxSide && $height <= $maxSide) {
            return [$width, $height];
        }

        $scale = min($maxSide / $width, $maxSide / $height);

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    private function encodeGdImage($image, string $format, int $quality): ?string
    {
        ob_start();
        $success = match ($format) {
            'webp' => imagewebp($image, null, $quality),
            default => imagejpeg($image, null, $quality),
        };
        $binary = ob_get_clean();

        if (!$success || !is_string($binary) || $binary === '') {
            return null;
        }

        return $binary;
    }
}
