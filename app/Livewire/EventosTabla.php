<?php

namespace App\Livewire;

use App\Support\AutomaticCancellationEvent;
use App\Support\CodigoContinuacionEvent;
use App\Support\CarteroEvent;
use App\Support\ContractDeliveryImage;
use App\Support\EncargadoEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class EventosTabla extends Component
{
    use WithPagination;
    private const TIPO_ROUTE_PERMISSIONS = [
        'ems' => 'eventos-ems.index',
        'certi' => 'eventos-certi.index',
        'ordi' => 'eventos-ordi.index',
        'contrato' => 'eventos-contrato.index',
        'postal-shopper' => 'eventos-postal-shopper.index',
        'tiktoker' => 'eventos-tiktoker.index',
        'despacho' => 'eventos-despacho.index',
    ];

    public $tipo = 'ems';
    public $search = '';
    public $searchQuery = '';
    public $fecha_desde = '';
    public $fecha_hasta = '';
    public $descripcion_evento = '';
    public $fechaDesdeQuery = '';
    public $fechaHastaQuery = '';
    public $descripcionEventoQuery = '';
    public $editingId = null;
    public $codigo = '';
    public $evento_id = '';
    public $user_id = '';
    public $cliente_id = '';

    protected $paginationTheme = 'bootstrap';

    public function mount(string $tipo = 'ems'): void
    {
        $this->tipo = $this->normalizeTipo($tipo);
        $query = trim((string) request()->query('q', ''));

        if ($query !== '') {
            $this->search = $query;
            $this->searchQuery = $query;
        }
    }

    public function searchRegistros(): void
    {
        $this->searchQuery = trim((string) $this->search);
        $this->fechaDesdeQuery = trim((string) $this->fecha_desde);
        $this->fechaHastaQuery = trim((string) $this->fecha_hasta);
        $this->descripcionEventoQuery = trim((string) $this->descripcion_evento);

        if ($this->fechaDesdeQuery !== '' && $this->fechaHastaQuery !== '' && $this->fechaHastaQuery < $this->fechaDesdeQuery) {
            [$this->fechaDesdeQuery, $this->fechaHastaQuery] = [$this->fechaHastaQuery, $this->fechaDesdeQuery];
            [$this->fecha_desde, $this->fecha_hasta] = [$this->fechaDesdeQuery, $this->fechaHastaQuery];
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'searchQuery',
            'fecha_desde',
            'fecha_hasta',
            'descripcion_evento',
            'fechaDesdeQuery',
            'fechaHastaQuery',
            'descripcionEventoQuery',
        ]);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorizePermission($this->featurePermission('create'));
        $this->resetForm();
        if (in_array($this->tipo, ['contrato', 'postal-shopper'], true)) {
            $this->user_id = (string) (auth()->id() ?? '');
        }
        $this->editingId = null;
        $this->dispatch('openEventosTablaModal');
    }

    public function openEditModal(int $id): void
    {
        $this->authorizePermission($this->featurePermission('edit'));
        $registro = $this->scopedTableQuery()->where('id', $id)->first();

        if (!$registro) {
            return;
        }

        $this->editingId = (int) $registro->id;
        $this->codigo = (string) $registro->codigo;
        $this->evento_id = (string) $registro->evento_id;
        $this->user_id = (string) $registro->user_id;
        $this->cliente_id = property_exists($registro, 'cliente_id') && $registro->cliente_id !== null
            ? (string) $registro->cliente_id
            : '';

        if (in_array($this->tipo, ['contrato', 'postal-shopper'], true) && $this->user_id === '') {
            $this->user_id = (string) (auth()->id() ?? '');
        }

        $this->dispatch('openEventosTablaModal');
    }

    public function save(): void
    {
        $this->authorizePermission($this->featurePermission($this->editingId ? 'edit' : 'create'));
        $this->validate($this->rules());

        $payload = [
            'codigo' => trim((string) $this->codigo),
            'evento_id' => (int) $this->evento_id,
            'user_id' => $this->user_id !== '' ? (int) $this->user_id : null,
        ];

        if ($this->supportsClienteId()) {
            $payload['cliente_id'] = $this->cliente_id !== '' ? (int) $this->cliente_id : null;
        }

        if ($this->editingId) {
            DB::table($this->tableName())
                ->where('id', $this->editingId)
                ->update(array_merge($payload, ['updated_at' => now()]));

            session()->flash('success', $this->pageConfig()['singular'] . ' actualizado correctamente.');
        } else {
            DB::table($this->tableName())->insert(array_merge($payload, [
                'created_at' => now(),
                'updated_at' => now(),
            ]));

            session()->flash('success', $this->pageConfig()['singular'] . ' creado correctamente.');
        }

        $this->dispatch('closeEventosTablaModal');
        $this->resetForm();
    }

    public function delete(int $id): void
    {
        $this->authorizePermission($this->featurePermission('delete'));
        $deleted = $this->scopedTableQuery()->where('id', $id)->delete();

        if ($deleted === 0) {
            abort(403, 'No tienes permiso para eliminar este registro.');
        }

        session()->flash('success', $this->pageConfig()['singular'] . ' eliminado correctamente.');
    }

    public function resetForm(): void
    {
        $this->reset(['codigo', 'evento_id', 'user_id', 'cliente_id']);
        $this->resetValidation();
    }

    public function render()
    {
        $q = trim((string) $this->searchQuery);
        $fechaDesde = trim((string) $this->fechaDesdeQuery);
        $fechaHasta = trim((string) $this->fechaHastaQuery);
        $descripcionEvento = trim((string) $this->descripcionEventoQuery);
        $table = $this->tableName();
        $supportsClienteId = $this->supportsClienteId();
        $supportsCodigoRelacionado = Schema::hasColumn($table, 'codigo_relacionado');
        $supportsDetalleEvento = Schema::hasColumn($table, 'detalle_evento');
        $hasBastionEvents = $this->tipo === 'contrato' && Schema::hasTable('bastion_eventos');
        $hasBastionContracts = $this->tipo === 'contrato' && Schema::hasTable('bastion_contratos');
        $contratoBuscado = null;
        $usuarioNombreSelect = $this->tipo === 'ems'
            ? "COALESCE(
                (
                    SELECT u2.name
                    FROM paquetes_ems pe2
                    LEFT JOIN cartero c2 ON c2.id_paquetes_ems = pe2.id
                    LEFT JOIN users u2 ON u2.id = c2.id_user
                    WHERE TRIM(UPPER(pe2.codigo)) = TRIM(UPPER(t.codigo))
                        AND t.evento_id = 316
                    ORDER BY c2.updated_at DESC NULLS LAST, c2.id DESC
                    LIMIT 1
                ),
                u.name
            ) as usuario_nombre"
            : 'u.name as usuario_nombre';
        $empresaScope = $this->authenticatedEmpresaScope();
        $showEventUser = $this->shouldShowEventUser();

        $eventosBaseQuery = DB::table($table . ' as t');

        if ($hasBastionEvents) {
            $columnCodigoRelacionado = $supportsCodigoRelacionado
                ? 'codigo_relacionado'
                : 'CAST(NULL AS VARCHAR)';
            $columnDetalleEvento = $supportsDetalleEvento
                ? 'detalle_evento'
                : 'CAST(NULL AS VARCHAR)';

            $eventosActuales = DB::table('eventos_contrato')
                ->select(['id', 'codigo', 'evento_id', 'user_id', 'created_at'])
                ->selectRaw($columnCodigoRelacionado . ' as codigo_relacionado')
                ->selectRaw($columnDetalleEvento . ' as detalle_evento')
                ->selectRaw('false as es_bastion');

            $eventosArchivados = DB::table('bastion_eventos as be')
                ->where('be.tipo_paquete', 'CONTRATO')
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('eventos_contrato as ec')
                        ->whereColumn('ec.id', 'be.id_origen')
                        ->whereRaw('TRIM(UPPER(ec.codigo)) = TRIM(UPPER(be.codigo))');
                })
                ->selectRaw(
                    'be.id_origen as id, be.codigo, be.evento_id, be.user_id, be.created_at, '
                    . 'CAST(NULL AS VARCHAR) as codigo_relacionado, '
                    . 'CAST(NULL AS VARCHAR) as detalle_evento, true as es_bastion'
                );

            $eventosBaseQuery = DB::query()->fromSub(
                $eventosActuales->unionAll($eventosArchivados),
                't'
            );
        }

        $registrosQuery = $eventosBaseQuery
            ->leftJoin('eventos as e', 'e.id', '=', 't.evento_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->select([
                't.id',
                't.codigo',
                't.evento_id',
                't.user_id',
                't.created_at',
                'e.nombre_evento as evento_nombre',
                DB::raw($hasBastionEvents ? 't.es_bastion' : 'false as es_bastion'),
                DB::raw($supportsCodigoRelacionado ? 't.codigo_relacionado' : 'NULL as codigo_relacionado'),
                DB::raw($supportsDetalleEvento ? 't.detalle_evento' : 'NULL as detalle_evento'),
                DB::raw($usuarioNombreSelect),
            ])
            ->when($q !== '', function ($query) use ($q, $supportsClienteId, $supportsCodigoRelacionado, $supportsDetalleEvento, $table, $hasBastionContracts) {
                $query->where(function ($sub) use ($q, $supportsClienteId, $supportsCodigoRelacionado, $supportsDetalleEvento, $table, $hasBastionContracts) {
                    $sub->where('t.codigo', 'ILIKE', '%' . $q . '%')
                        ->orWhere('e.nombre_evento', 'ILIKE', '%' . $q . '%');

                    if ($table !== 'eventos_contrato') {
                        $sub->orWhere('u.name', 'ILIKE', '%' . $q . '%');
                    }

                    if ($supportsCodigoRelacionado) {
                        $sub->orWhere('t.codigo_relacionado', 'ILIKE', '%' . $q . '%');
                    }

                    if ($supportsDetalleEvento) {
                        $sub->orWhere('t.detalle_evento', 'ILIKE', '%' . $q . '%');
                    }

                    if (
                        $table === 'eventos_contrato'
                        && Schema::hasTable('paquetes_contrato')
                        && Schema::hasColumn('paquetes_contrato', 'codigo_madre')
                    ) {
                        $sub->orWhereIn('t.codigo', function ($childQuery) use ($q) {
                            $childQuery->select('codigo')
                                ->from('paquetes_contrato')
                                ->where('codigo_madre', 'ILIKE', '%' . $q . '%');
                        });
                    }

                    if (
                        $hasBastionContracts
                        && Schema::hasColumn('bastion_contratos', 'codigo_madre')
                    ) {
                        $sub->orWhereIn('t.codigo', function ($childQuery) use ($q) {
                            $childQuery->select('codigo')
                                ->from('bastion_contratos')
                                ->where('codigo_madre', 'ILIKE', '%' . $q . '%');
                        });
                    }

                    if (
                        $table === 'eventos_contrato'
                        && Schema::hasTable('paquetes_contrato')
                        && Schema::hasTable('empresa')
                        && Schema::hasColumn('empresa', 'codigo_cliente')
                    ) {
                        $codigoClienteBuscado = $this->normalizeCodigoCliente($q);

                        if ($codigoClienteBuscado !== '') {
                            $sub->orWhereExists(function ($packageQuery) use ($codigoClienteBuscado) {
                                $packageQuery->selectRaw('1')
                                    ->from('paquetes_contrato as pc_busqueda')
                                    ->join('empresa as emp_busqueda', 'emp_busqueda.id', '=', 'pc_busqueda.empresa_id')
                                    ->whereColumn('pc_busqueda.codigo', 't.codigo')
                                    ->whereRaw(
                                        "REPLACE(UPPER(TRIM(COALESCE(emp_busqueda.codigo_cliente, ''))), ' ', '') LIKE ?",
                                        ['%' . $codigoClienteBuscado . '%']
                                    );
                            });
                        }
                    }

                    if (
                        $hasBastionContracts
                        && Schema::hasTable('empresa')
                        && Schema::hasColumn('empresa', 'codigo_cliente')
                    ) {
                        $codigoClienteBuscado = $this->normalizeCodigoCliente($q);

                        if ($codigoClienteBuscado !== '') {
                            $sub->orWhereExists(function ($packageQuery) use ($codigoClienteBuscado) {
                                $packageQuery->selectRaw('1')
                                    ->from('bastion_contratos as bc_busqueda')
                                    ->join('empresa as emp_busqueda', 'emp_busqueda.id', '=', 'bc_busqueda.empresa_id')
                                    ->whereColumn('bc_busqueda.codigo', 't.codigo')
                                    ->whereRaw(
                                        "REPLACE(UPPER(TRIM(COALESCE(emp_busqueda.codigo_cliente, ''))), ' ', '') LIKE ?",
                                        ['%' . $codigoClienteBuscado . '%']
                                    );
                            });
                        }
                    }

                    if ($supportsClienteId) {
                        $sub->orWhere('c.name', 'ILIKE', '%' . $q . '%');
                    }
                });
            })
            ->when($fechaDesde !== '', function ($query) use ($fechaDesde) {
                $query->whereDate('t.created_at', '>=', $fechaDesde);
            })
            ->when($fechaHasta !== '', function ($query) use ($fechaHasta) {
                $query->whereDate('t.created_at', '<=', $fechaHasta);
            })
            ->when($this->tipo === 'contrato' && $descripcionEvento !== '', function ($query) use ($descripcionEvento) {
                $query->where('e.nombre_evento', 'ILIKE', '%' . $descripcionEvento . '%');
            })
            ->when($this->tipo === 'contrato' && $empresaScope['empresa_id'] > 0, function ($query) use ($empresaScope, $hasBastionContracts) {
                $query->where(function ($packageScope) use ($empresaScope, $hasBastionContracts): void {
                    $packageScope->whereExists(function ($subQuery) use ($empresaScope) {
                        $subQuery->selectRaw('1')
                            ->from('paquetes_contrato as pc')
                            ->whereColumn('pc.codigo', 't.codigo');

                        $this->scopeContratoPackagesByEmpresa($subQuery, $empresaScope, 'pc');
                    });

                    if ($hasBastionContracts) {
                        $packageScope->orWhereExists(function ($subQuery) use ($empresaScope) {
                            $subQuery->selectRaw('1')
                                ->from('bastion_contratos as bc')
                                ->whereColumn('bc.codigo', 't.codigo');

                            $this->scopeContratoPackagesByEmpresa($subQuery, $empresaScope, 'bc');
                        });
                    }
                });
            });

        if ($this->tipo === 'contrato') {
            $registrosQuery->addSelect('u.ciudad as usuario_ciudad');
        }

        if ($supportsClienteId) {
            $registrosQuery
                ->leftJoin('clientes as c', 'c.id', '=', 't.cliente_id')
                ->addSelect([
                    't.cliente_id',
                    DB::raw("COALESCE(NULLIF(TRIM(u.name), ''), NULLIF(TRIM(c.name), '')) as actor_nombre"),
                    'c.name as cliente_nombre',
                ]);
        }

        $registros = $registrosQuery
            ->orderByDesc('t.created_at')
            ->orderByDesc('t.id')
            ->paginate(100);

        $empresaUserIds = [];
        if ($this->tipo === 'contrato') {
            $this->attachContratoPageDetails($registros->getCollection(), $hasBastionContracts);
            $empresaUserIds = $this->empresaUserIdsForCancellationEvents($registros->getCollection());
            $imagenesPorCodigo = collect();
        } else {
            $imagenesPorCodigo = $this->resolveImageAvailability($registros->getCollection());
        }

        $registros->setCollection(
            $registros->getCollection()->map(function ($registro) use ($empresaUserIds, $imagenesPorCodigo) {
                if ($this->tipo !== 'contrato') {
                    $codigo = mb_strtoupper(trim((string) ($registro->codigo ?? '')));
                    $imagenes = $imagenesPorCodigo->get($codigo);
                    $registro->tiene_imagen_entrega = (bool) ($imagenes->entrega ?? false);
                    $registro->tiene_imagen_devolucion = (bool) ($imagenes->devolucion ?? false);
                }
                $registro->evento_nombre = CodigoContinuacionEvent::nombreMostrado(
                    (string) ($registro->evento_nombre ?? ''),
                    $registro->codigo_relacionado ?? null
                );
                $registro->evento_nombre = EncargadoEvent::nombreMostrado(
                    $registro->evento_nombre,
                    $registro->detalle_evento ?? null
                );
                $registro->evento_nombre = CarteroEvent::nombreMostrado(
                    $registro->evento_nombre,
                    $registro->detalle_evento ?? null
                );

                if ($this->tipo === 'contrato') {
                    $eventoNormalizado = mb_strtolower(Str::ascii((string) ($registro->evento_nombre ?? '')));
                    $registro->es_cancelacion = str_contains($eventoNormalizado, 'cancel');
                    $esCancelacionAutomatica = $registro->evento_nombre === AutomaticCancellationEvent::INACTIVITY;
                    $registro->es_cancelacion_empresa = $registro->es_cancelacion
                        && ! $esCancelacionAutomatica
                        && isset($empresaUserIds[(int) ($registro->user_id ?? 0)]);

                    if ($esCancelacionAutomatica) {
                        $registro->usuario_nombre = 'Sistema';
                    }

                    if ($registro->es_cancelacion_empresa) {
                        $registro->evento_nombre = 'Envío cancelado por usuario de empresa.';
                    }

                    $registro->paquete_justificacion = trim((string) ($registro->paquete_justificacion ?? ''));

                    $contexto = $this->buildContratoEventContext($registro);
                    $registro->evento_nombre_mostrado = $contexto['evento'];
                    $registro->ubicacion_evento = $contexto['ubicacion'];
                }

                return $registro;
            })
        );

        if ($this->tipo === 'contrato' && $q !== '') {
            $contratoBuscado = DB::table('paquetes_contrato as p')
                ->leftJoin('empresa as emp', 'emp.id', '=', 'p.empresa_id')
                ->select([
                    'p.id',
                    'p.codigo',
                    'p.codigo_madre',
                    'p.cod_especial',
                    'p.nombre_r',
                    'p.nombre_d',
                    'p.origen',
                    'p.provincia_origen',
                    'p.provincia',
                    'p.telefono_d',
                    'p.updated_at',
                    'emp.nombre as empresa_nombre',
                    'emp.sigla as empresa_sigla',
                    'emp.codigo_cliente as empresa_codigo_cliente',
                ])
                ->selectRaw($this->contratoDestinoExpression('paquetes_contrato', 'p.') . ' as destino')
                ->when(Schema::hasTable('cartero'), fn ($query) => $query->selectSub(
                    ContractDeliveryImage::forPackageColumn('p.id')->select(DB::raw('1')),
                    'tiene_imagen'
                ))
                ->where(function ($query) use ($q) {
                    $codigoClienteBuscado = $this->normalizeCodigoCliente($q);

                    $query->where('p.codigo', 'ILIKE', '%' . $q . '%')
                        ->orWhere('p.cod_especial', 'ILIKE', '%' . $q . '%');

                    if ($codigoClienteBuscado !== '') {
                        $query->orWhereRaw(
                            "REPLACE(UPPER(TRIM(COALESCE(emp.codigo_cliente, ''))), ' ', '') LIKE ?",
                            ['%' . $codigoClienteBuscado . '%']
                        );
                    }
                })
                ->when($empresaScope['empresa_id'] > 0, function ($query) use ($empresaScope) {
                    $this->scopeContratoPackagesByEmpresa($query, $empresaScope, 'p');
                })
                ->orderByRaw('CASE WHEN upper(trim(p.codigo)) = upper(trim(?)) THEN 0 ELSE 1 END', [$q])
                ->orderByDesc('p.updated_at')
                ->first();
        }

        return view('livewire.eventos-tabla', [
            'registros' => $registros,
            'eventos' => DB::table('eventos')->orderBy('nombre_evento')->get(['id', 'nombre_evento']),
            'users' => $this->tipo === 'contrato'
                ? collect()
                : DB::table('users')->orderBy('name')->get(['id', 'name']),
            'clientes' => $supportsClienteId
                ? DB::table('clientes')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'config' => $this->pageConfig(),
            'canEventosCreate' => $this->userCan($this->featurePermission('create')),
            'canEventosEdit' => $this->userCan($this->featurePermission('edit')),
            'canEventosDelete' => $this->userCan($this->featurePermission('delete')),
            'supportsClienteId' => $supportsClienteId,
            'contratoBuscado' => $contratoBuscado,
            'fechaDesdeQuery' => $fechaDesde,
            'fechaHastaQuery' => $fechaHasta,
            'descripcionEventoQuery' => $descripcionEvento,
            'showEventUser' => $showEventUser,
        ]);
    }

    protected function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:255'],
            'evento_id' => ['required', 'integer', Rule::exists('eventos', 'id')],
            'user_id' => $this->supportsClienteId()
                ? ['nullable', 'integer', Rule::exists('users', 'id')]
                : ['required', 'integer', Rule::exists('users', 'id')],
            'cliente_id' => $this->supportsClienteId()
                ? ['nullable', 'integer', Rule::exists('clientes', 'id')]
                : ['nullable'],
        ];
    }

    protected function tableName(): string
    {
        return $this->pageConfig()['table'];
    }

    protected function normalizeTipo(string $tipo): string
    {
        $tipo = strtolower(trim($tipo));
        return in_array($tipo, ['ems', 'certi', 'ordi', 'contrato', 'postal-shopper', 'tiktoker', 'despacho'], true) ? $tipo : 'ems';
    }

    protected function pageConfig(): array
    {
        return match ($this->tipo) {
            'certi' => [
                'title' => 'Eventos CERTI',
                'singular' => 'Registro CERTI',
                'table' => 'eventos_certi',
            ],
            'ordi' => [
                'title' => 'Eventos ORDI',
                'singular' => 'Registro ORDI',
                'table' => 'eventos_ordi',
            ],
            'contrato' => [
                'title' => 'Eventos CONTRATO',
                'singular' => 'Registro CONTRATO',
                'table' => 'eventos_contrato',
            ],
            'postal-shopper' => [
                'title' => 'Eventos Postal Shopper',
                'singular' => 'Registro Postal Shopper',
                'table' => 'eventos_postal_shopper',
            ],
            'tiktoker' => [
                'title' => 'Eventos Delivery Express',
                'singular' => 'Registro Delivery Express',
                'table' => 'eventos_tiktoker',
            ],
            'despacho' => [
                'title' => 'Eventos Despacho',
                'singular' => 'Registro Despacho',
                'table' => 'eventos_despacho',
            ],
            default => [
                'title' => 'Eventos EMS',
                'singular' => 'Registro EMS',
                'table' => 'eventos_ems',
            ],
        };
    }

    private function routePermission(): string
    {
        return self::TIPO_ROUTE_PERMISSIONS[$this->tipo] ?? self::TIPO_ROUTE_PERMISSIONS['ems'];
    }

    private function featurePermission(string $action): string
    {
        return 'feature.' . $this->routePermission() . '.' . $action;
    }

    private function userCan(string $permission): bool
    {
        $user = auth()->user();

        return $user ? $user->can($permission) : false;
    }

    private function supportsClienteId(): bool
    {
        return $this->tipo === 'tiktoker';
    }

    private function shouldShowEventUser(): bool
    {
        $user = auth()->user();

        return $this->tipo !== 'contrato'
            || ! ($user && method_exists($user, 'hasRole') && $user->hasRole('empresa'));
    }

    private function scopedTableQuery()
    {
        $query = DB::table($this->tableName());
        $empresaScope = $this->authenticatedEmpresaScope();

        if ($this->tipo === 'contrato' && $empresaScope['empresa_id'] > 0) {
            $query->whereExists(function ($subQuery) use ($empresaScope) {
                $subQuery->selectRaw('1')
                    ->from('paquetes_contrato as pc')
                    ->whereColumn('pc.codigo', $this->tableName() . '.codigo');

                $this->scopeContratoPackagesByEmpresa($subQuery, $empresaScope, 'pc');
            });
        }

        return $query;
    }

    private function authenticatedEmpresaId(): int
    {
        return (int) (auth()->user()?->empresa_id ?? 0);
    }

    private function authenticatedEmpresaScope(): array
    {
        $empresaId = $this->authenticatedEmpresaId();
        $codigoCliente = '';

        if (
            $empresaId > 0
            && Schema::hasTable('empresa')
            && Schema::hasColumn('empresa', 'codigo_cliente')
        ) {
            $codigoCliente = $this->normalizeCodigoCliente(
                DB::table('empresa')->where('id', $empresaId)->value('codigo_cliente')
            );
        }

        return [
            'empresa_id' => $empresaId,
            'codigo_cliente' => $codigoCliente,
        ];
    }

    private function scopeContratoPackagesByEmpresa($query, array $empresaScope, string $packageAlias): void
    {
        if ($empresaScope['codigo_cliente'] === '') {
            $query->where($packageAlias . '.empresa_id', $empresaScope['empresa_id']);

            return;
        }

        $query->whereIn($packageAlias . '.empresa_id', function ($empresaQuery) use ($empresaScope) {
            $empresaQuery->select('id')
                ->from('empresa')
                ->whereRaw(
                    "REPLACE(UPPER(TRIM(COALESCE(codigo_cliente, ''))), ' ', '') = ?",
                    [$empresaScope['codigo_cliente']]
                );
        });
    }

    private function normalizeCodigoCliente(?string $codigo): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim((string) $codigo))) ?? '';
    }

    private function empresaUserIdsForCancellationEvents($registros): array
    {
        $userIds = $registros
            ->filter(function ($registro): bool {
                $evento = mb_strtolower(Str::ascii((string) ($registro->evento_nombre ?? '')));

                return str_contains($evento, 'cancel');
            })
            ->pluck('user_id')
            ->filter(fn ($userId) => (int) $userId > 0)
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return [];
        }

        $assignmentsTable = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolesTable = (string) config('permission.table_names.roles', 'roles');
        $rolePivotKey = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $modelKey = (string) (config('permission.column_names.model_morph_key') ?: 'model_id');

        if (! Schema::hasTable($assignmentsTable) || ! Schema::hasTable($rolesTable)) {
            return [];
        }

        return DB::table($assignmentsTable . ' as mhr')
            ->join($rolesTable . ' as r', 'r.id', '=', 'mhr.' . $rolePivotKey)
            ->whereRaw('LOWER(r.name) = ?', ['empresa'])
            ->where('mhr.model_type', (new \App\Models\User())->getMorphClass())
            ->whereIn('mhr.' . $modelKey, $userIds)
            ->pluck('mhr.' . $modelKey)
            ->mapWithKeys(fn ($userId) => [(int) $userId => true])
            ->all();
    }

    private function attachContratoPageDetails($registros, bool $hasBastionContracts): void
    {
        $codigos = $registros
            ->map(fn ($registro) => mb_strtoupper(trim((string) ($registro->codigo ?? ''))))
            ->filter(fn ($codigo) => $codigo !== '')
            ->unique()
            ->values()
            ->all();

        if ($codigos === []) {
            return;
        }

        $loadRutas = function (string $table, bool $hasJustificacion) use ($codigos) {
            return DB::table($table)
                ->selectRaw('UPPER(TRIM(codigo)) as codigo_normalizado')
                ->selectRaw("MAX(NULLIF(TRIM(origen), '')) as origen")
                ->selectRaw("MAX(NULLIF(TRIM(provincia_origen), '')) as provincia_origen")
                ->selectRaw($this->contratoDestinoExpression($table, aggregate: true) . ' as destino')
                ->selectRaw("MAX(NULLIF(TRIM(provincia), '')) as provincia_destino")
                ->selectRaw($hasJustificacion
                    ? "MAX(NULLIF(TRIM(justificacion), '')) as justificacion"
                    : 'CAST(NULL AS VARCHAR) as justificacion')
                ->whereIn(DB::raw('UPPER(TRIM(codigo))'), $codigos)
                ->groupByRaw('UPPER(TRIM(codigo))')
                ->get()
                ->keyBy('codigo_normalizado');
        };

        $rutasContrato = Schema::hasTable('paquetes_contrato')
            ? $loadRutas('paquetes_contrato', Schema::hasColumn('paquetes_contrato', 'justificacion'))
            : collect();
        $rutasBastion = $hasBastionContracts
            ? $loadRutas('bastion_contratos', Schema::hasColumn('bastion_contratos', 'justificacion'))
            : collect();

        $imagenesPorCodigo = collect();
        if (
            Schema::hasTable('paquetes_contrato')
            && Schema::hasTable('cartero')
        ) {
            $imagenesPorCodigo = DB::table('paquetes_contrato as p')
                ->selectRaw(
                    'DISTINCT ON (UPPER(TRIM(p.codigo))) '
                    . 'UPPER(TRIM(p.codigo)) as codigo_normalizado'
                )
                ->selectSub(ContractDeliveryImage::forPackageColumn('p.id')->select(DB::raw('1')), 'entrega')
                ->selectSub(ContractDeliveryImage::forPackageColumn('p.id', 'devolucion')->select(DB::raw('1')), 'devolucion')
                ->whereIn(DB::raw('UPPER(TRIM(p.codigo))'), $codigos)
                ->orderByRaw('UPPER(TRIM(p.codigo)), p.id DESC')
                ->get()
                ->keyBy('codigo_normalizado');
        }

        foreach ($registros as $registro) {
            $codigoNormalizado = mb_strtoupper(trim((string) ($registro->codigo ?? '')));
            $rutaContrato = $rutasContrato->get($codigoNormalizado);
            $rutaBastion = $rutasBastion->get($codigoNormalizado);

            foreach ([
                'origen' => 'paquete_origen',
                'provincia_origen' => 'paquete_provincia_origen',
                'destino' => 'paquete_destino',
                'provincia_destino' => 'paquete_provincia_destino',
                'justificacion' => 'paquete_justificacion',
            ] as $field => $property) {
                $value = trim((string) ($rutaContrato->{$field} ?? ''));
                $registro->{$property} = $value !== ''
                    ? $value
                    : trim((string) ($rutaBastion->{$field} ?? ''));
            }

            $imagenes = $imagenesPorCodigo->get($codigoNormalizado);
            $registro->tiene_imagen_entrega = (bool) ($imagenes->entrega ?? false);
            $registro->tiene_imagen_devolucion = (bool) ($imagenes->devolucion ?? false);
        }
    }

    private function contratoDestinoExpression(string $table, string $prefix = '', bool $aggregate = false): string
    {
        $format = "NULLIF(TRIM({$prefix}%s), '')";
        if ($aggregate) {
            $format = "MAX($format)";
        }

        $destino = sprintf($format, 'destino');

        if (Schema::hasColumn($table, 'destino_registrado')) {
            $destinoRegistrado = sprintf($format, 'destino_registrado');

            return "COALESCE($destinoRegistrado, $destino)";
        }

        return $destino;
    }

    private function resolveImageAvailability(Collection $records): Collection
    {
        [$table, $assignmentColumn] = match ($this->tipo) {
            'ems' => ['paquetes_ems', 'id_paquetes_ems'],
            'certi' => ['paquetes_certi', 'id_paquetes_certi'],
            'ordi' => ['paquetes_ordi', 'id_paquetes_ordi'],
            'tiktoker' => ['solicitud_clientes', 'id_solicitud_cliente'],
            default => [null, null],
        };

        $codes = $records->map(fn ($record) => mb_strtoupper(trim((string) $record->codigo)))
            ->filter(fn (string $code) => $code !== '')->unique()->values()->all();

        if ($this->tipo === 'postal-shopper') {
            return $this->resolvePostalShopperImageAvailability($codes);
        }

        if ($table === null || $codes === [] || ! Schema::hasColumn($table, 'imagen')) {
            return collect();
        }

        if ($this->tipo === 'tiktoker') {
            $solicitudes = collect(['codigo_solicitud', 'barcode', 'cod_especial'])
                ->map(function (string $column) use ($table, $codes) {
                    $expression = "TRIM(UPPER(COALESCE({$column}, '')))";

                    return DB::table($table)->select(['id', 'imagen'])
                        ->selectRaw("{$expression} as codigo_normalizado")
                        ->whereIn(DB::raw($expression), $codes);
                });
            $packages = DB::query()->fromSub($solicitudes[0]->unionAll($solicitudes[1])->unionAll($solicitudes[2]), 'p');
            $packageCode = 'p.codigo_normalizado';
        } else {
            $packageCode = 'TRIM(UPPER(p.codigo))';
            $packages = DB::table($table . ' as p')->whereIn(DB::raw($packageCode), $codes);
        }

        $latestImages = $packages
            ->leftJoin('cartero as c', 'c.' . $assignmentColumn, '=', 'p.id')
            ->selectRaw("{$packageCode} as codigo_normalizado")
            ->selectRaw("CASE WHEN TRIM(COALESCE(c.imagen, p.imagen, '')) <> '' THEN 1 END as entrega")
            ->selectRaw("CASE WHEN TRIM(COALESCE(c.imagen_devolucion, '')) <> '' THEN 1 END as devolucion")
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY {$packageCode} ORDER BY c.updated_at DESC NULLS LAST, c.id DESC, p.id DESC) as photo_rank");

        return DB::query()->fromSub($latestImages, 'event_images')->where('photo_rank', 1)
            ->get()->keyBy('codigo_normalizado');
    }

    private function resolvePostalShopperImageAvailability(array $codes): Collection
    {
        if (
            $codes === []
            || ! Schema::hasTable('paquetes_int_postalshepper')
            || ! Schema::hasTable('cartero')
            || ! Schema::hasColumn('paquetes_int_postalshepper', 'codigo')
            || ! Schema::hasColumn('cartero', 'id_paquetes_int_postalshepper')
        ) {
            return collect();
        }

        $hasDeliveryImage = Schema::hasColumn('cartero', 'imagen');
        $hasReturnImage = Schema::hasColumn('cartero', 'imagen_devolucion');
        if (! $hasDeliveryImage && ! $hasReturnImage) {
            return collect();
        }

        $deliveryImage = $hasDeliveryImage
            ? "CASE WHEN TRIM(COALESCE(c.imagen, '')) <> '' THEN 1 ELSE 0 END"
            : '0';
        $returnImage = $hasReturnImage
            ? "CASE WHEN TRIM(COALESCE(c.imagen_devolucion, '')) <> '' THEN 1 ELSE 0 END"
            : '0';
        $packageCode = 'TRIM(UPPER(p.codigo))';

        $latestImages = DB::table('paquetes_int_postalshepper as p')
            ->leftJoin('cartero as c', 'c.id_paquetes_int_postalshepper', '=', 'p.id')
            ->whereIn(DB::raw($packageCode), $codes)
            ->selectRaw("{$packageCode} as codigo_normalizado")
            ->selectRaw("{$deliveryImage} as entrega")
            ->selectRaw("{$returnImage} as devolucion")
            ->selectRaw(
                "ROW_NUMBER() OVER (PARTITION BY {$packageCode} "
                . 'ORDER BY p.id DESC, c.updated_at DESC NULLS LAST, c.id DESC) as photo_rank'
            );

        return DB::query()->fromSub($latestImages, 'event_images')
            ->where('photo_rank', 1)
            ->get()
            ->keyBy('codigo_normalizado');
    }

    private function buildContratoEventContext(object $registro): array
    {
        $evento = trim((string) ($registro->evento_nombre ?? ('#' . ($registro->evento_id ?? ''))));
        $eventoNormalizado = mb_strtolower(Str::ascii($evento));
        $origen = trim((string) ($registro->paquete_origen ?? ''));
        $provinciaOrigen = trim((string) ($registro->paquete_provincia_origen ?? ''));
        $destino = trim((string) ($registro->paquete_destino ?? ''));
        $provinciaDestino = trim((string) ($registro->paquete_provincia_destino ?? ''));
        $ciudadUsuario = trim((string) ($registro->usuario_ciudad ?? ''));
        $origenDetalle = $origen . ($provinciaOrigen !== '' ? ' (' . $provinciaOrigen . ')' : '');
        $destinoDetalle = $destino . ($provinciaDestino !== '' ? ' (' . $provinciaDestino . ')' : '');

        $esSacaCreada = (int) ($registro->evento_id ?? 0) === 240
            || (str_contains($eventoNormalizado, 'saca') && str_contains($eventoNormalizado, 'cread'));
        $esMovimientoEnSaca = $esSacaCreada
            || (str_contains($eventoNormalizado, 'saca') && (
                str_contains($eventoNormalizado, 'enviad')
                || str_contains($eventoNormalizado, 'incluid')
                || str_contains($eventoNormalizado, 'cerrad')
            ));

        if ($esSacaCreada) {
            $evento = 'Saca creada';
        }

        if ($esMovimientoEnSaca) {
            return [
                'evento' => $evento,
                'ubicacion' => $destino !== ''
                    ? 'Camino a ' . $destinoDetalle
                    : 'En tránsito hacia el destino',
            ];
        }

        $esRecibido = str_contains($eventoNormalizado, 'recibid');
        if ($esRecibido) {
            if ($ciudadUsuario !== '') {
                $ciudadNormalizada = mb_strtoupper(Str::ascii($ciudadUsuario));
                $origenNormalizado = mb_strtoupper(Str::ascii($origen));
                $destinoNormalizado = mb_strtoupper(Str::ascii($destino));

                if ($destinoNormalizado !== '' && $ciudadNormalizada === $destinoNormalizado) {
                    return ['evento' => $evento, 'ubicacion' => 'Recibido en destino: ' . $destinoDetalle];
                }

                if ($origenNormalizado !== '' && $ciudadNormalizada === $origenNormalizado) {
                    return ['evento' => $evento, 'ubicacion' => 'Recibido en origen: ' . $origenDetalle];
                }
            }

            if (str_contains($eventoNormalizado, 'origen') || str_contains($eventoNormalizado, 'cliente')) {
                return [
                    'evento' => $evento,
                    'ubicacion' => $origen !== '' ? 'Recibido en origen: ' . $origenDetalle : 'Recibido en origen',
                ];
            }

            if (str_contains($eventoNormalizado, 'destino') || str_contains($eventoNormalizado, 'entrega')) {
                return [
                    'evento' => $evento,
                    'ubicacion' => $destino !== '' ? 'Recibido en destino: ' . $destinoDetalle : 'Recibido en destino',
                ];
            }

            if ($ciudadUsuario !== '') {
                return ['evento' => $evento, 'ubicacion' => 'Recibido en: ' . $ciudadUsuario];
            }

            return ['evento' => $evento, 'ubicacion' => 'Ubicación de recepción no registrada'];
        }

        if (str_contains($eventoNormalizado, 'entregado')) {
            return [
                'evento' => $evento,
                'ubicacion' => $destino !== '' ? 'Entregado en destino: ' . $destinoDetalle : 'Entregado en destino',
            ];
        }

        if (str_contains($eventoNormalizado, 'camino') || str_contains($eventoNormalizado, 'reparto')) {
            return [
                'evento' => $evento,
                'ubicacion' => $destino !== '' ? 'En reparto en: ' . $destinoDetalle : 'En reparto',
            ];
        }

        return [
            'evento' => $evento,
            'ubicacion' => $ciudadUsuario !== '' ? 'Registrado en: ' . $ciudadUsuario : null,
        ];
    }

    private function authorizePermission(string $permission): void
    {
        if (! $this->userCan($permission)) {
            abort(403, 'No tienes permiso para realizar esta accion.');
        }
    }
}

