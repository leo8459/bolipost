<?php

namespace App\Livewire;

use App\Models\Estado;
use App\Models\Evento as EventoModel;
use App\Models\Recojo as RecojoModel;
use App\Services\ContratoPickupService;
use App\Support\EncargadoEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class RecojoRecogerEnvios extends Component
{
    use WithPagination;

    public $search = '';

    public $searchQuery = '';

    public $userCity = '';

    public $estadoSolicitudId = null;

    public $estadoAlmacenId = null;

    public $rejectionRecojoId = null;

    public $rejectionCode = '';

    public $motivoRechazo = '';

    public $detalleRechazo = '';

    public $selectedRecojos = [];

    public $pickupRows = [];

    public $pickupWeights = [];

    public $missingWeightCodes = [];

    public $blockedPackageCode = '';

    public $blockedPackageState = '';

    protected $paginationTheme = 'bootstrap';

    public function mount()
    {
        $this->userCity = strtoupper(trim((string) optional(Auth::user())->ciudad));
        $this->estadoSolicitudId = (int) (Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['SOLICITUD'])
            ->value('id') ?? 0);
        $this->estadoAlmacenId = (int) (Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['ALMACEN'])
            ->value('id') ?? 0);
    }

    public function abrirModalRecojo(): void
    {
        $this->authorizePermission('feature.paquetes-contrato.recoger-envios.assign');
        $ids = collect($this->selectedRecojos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            session()->flash('error', 'Selecciona al menos un envio para mandar a ALMACEN.');

            return;
        }

        $hasGlobalDepartmentAccess = (bool) optional(Auth::user())->hasGlobalDepartmentAccess();
        $recojos = RecojoModel::query()
            ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', function ($query) {
                $query->whereRaw('trim(upper(origen)) = ?', [$this->userCity]);
            }, function ($query) use ($hasGlobalDepartmentAccess) {
                if (! $hasGlobalDepartmentAccess) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->when(! empty($this->estadoSolicitudId), function ($query) {
                $query->where('estados_id', (int) $this->estadoSolicitudId);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->whereIn('id', $ids)
            ->get([
                'id',
                'codigo',
                'origen',
                'destino',
                'nombre_r',
                'nombre_d',
                'peso',
            ])
            ->sortBy(fn ($recojo) => array_search((int) $recojo->id, $ids, true))
            ->values();

        if ($recojos->isEmpty()) {
            $estadoActual = RecojoModel::query()
                ->with('estadoRegistro:id,nombre_estado')
                ->whereIn('id', $ids)
                ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', fn ($query) => $query
                    ->whereRaw('trim(upper(origen)) = ?', [$this->userCity]), function ($query) use ($hasGlobalDepartmentAccess) {
                        if (! $hasGlobalDepartmentAccess) {
                            $query->whereRaw('1 = 0');
                        }
                    })
                ->first(['id', 'codigo', 'estados_id']);

            if ($estadoActual) {
                $this->mostrarEstadoNoPermitido(
                    (string) $estadoActual->codigo,
                    (string) (optional($estadoActual->estadoRegistro)->nombre_estado ?? 'DESCONOCIDO')
                );

                return;
            }

            session()->flash('error', 'Los envios seleccionados ya no estan disponibles para recoger.');

            return;
        }

        $this->resetValidation();
        $this->pickupRows = $recojos
            ->map(fn ($recojo) => [
                'id' => (int) $recojo->id,
                'codigo' => (string) $recojo->codigo,
                'origen' => (string) $recojo->origen,
                'destino' => (string) $recojo->destino,
                'remitente' => (string) $recojo->nombre_r,
                'destinatario' => (string) $recojo->nombre_d,
            ])
            ->all();
        $this->pickupWeights = $recojos
            ->mapWithKeys(fn ($recojo) => [
                (string) $recojo->id => (float) $recojo->peso > 0
                    ? number_format((float) $recojo->peso, 3, ',', '')
                    : '',
            ])
            ->all();
        $this->missingWeightCodes = $recojos
            ->filter(fn ($recojo) => (float) $recojo->peso < 0.001
                || (float) $recojo->peso > ContratoPickupService::PESO_MAXIMO_KG)
            ->pluck('codigo')
            ->map(fn ($codigo) => (string) $codigo)
            ->values()
            ->all();

        $this->dispatch('openPickupConfirmationModal');
    }

    public function mandarSeleccionadosAlmacen(ContratoPickupService $pickupService)
    {
        $this->authorizePermission('feature.paquetes-contrato.recoger-envios.assign');
        $actor = Auth::user();
        $ids = collect($this->pickupRows)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            session()->flash('error', 'Selecciona al menos un envio para mandar a ALMACEN.');

            return;
        }

        if (! $actor) {
            session()->flash('error', 'Usuario no autenticado para registrar evento.');

            return;
        }

        $codesById = collect($this->pickupRows)
            ->mapWithKeys(fn ($row) => [(int) ($row['id'] ?? 0) => (string) ($row['codigo'] ?? 'SIN CODIGO')]);
        $weights = [];
        $missingCodes = [];

        foreach ($ids as $id) {
            $rawWeight = str_replace(',', '.', trim((string) ($this->pickupWeights[$id] ?? '')));
            $normalizedWeight = is_numeric($rawWeight) ? round((float) $rawWeight, 3) : 0;

            if ($normalizedWeight < 0.001 || $normalizedWeight > ContratoPickupService::PESO_MAXIMO_KG) {
                $missingCodes[] = $codesById->get($id, 'SIN CODIGO');

                continue;
            }

            $weights[$id] = $normalizedWeight;
        }

        if (! empty($missingCodes)) {
            $this->missingWeightCodes = array_values(array_unique($missingCodes));
            $this->dispatch('openPickupConfirmationModal');

            return;
        }

        $this->missingWeightCodes = [];

        try {
            $resultado = $pickupService->recogerPorIdsConPesos($actor, $ids, $weights);
            $actualizados = $resultado['actualizados'];
        } catch (RuntimeException $exception) {
            session()->flash('error', $exception->getMessage());

            return;
        }

        $this->selectedRecojos = [];
        $this->pickupRows = [];
        $this->pickupWeights = [];
        $this->missingWeightCodes = [];
        $this->resetPage();

        if ($actualizados <= 0) {
            $idNoProcesado = (int) ($resultado['no_procesados'][0] ?? 0);
            $recojoEnOtroEstado = $idNoProcesado > 0
                ? RecojoModel::query()
                    ->with('estadoRegistro:id,nombre_estado')
                    ->when(! optional($actor)->hasGlobalDepartmentAccess() && $this->userCity !== '', fn ($query) => $query
                        ->whereRaw('trim(upper(origen)) = ?', [$this->userCity]), function ($query) use ($actor) {
                            if (! optional($actor)->hasGlobalDepartmentAccess()) {
                                $query->whereRaw('1 = 0');
                            }
                        })
                    ->whereKey($idNoProcesado)
                    ->first(['id', 'codigo', 'estados_id'])
                : null;

            if ($recojoEnOtroEstado) {
                $this->dispatch('closePickupConfirmationModal');
                $this->mostrarEstadoNoPermitido(
                    (string) $recojoEnOtroEstado->codigo,
                    (string) (optional($recojoEnOtroEstado->estadoRegistro)->nombre_estado ?? 'DESCONOCIDO')
                );
            } else {
                session()->flash('error', 'No se actualizo ningun envio. Verifica estado y ciudad.');
            }

            return;
        }

        $this->dispatch('closePickupConfirmationModal');
        session()->flash('success', $actualizados.' envio(s) enviado(s) a ALMACEN.');
    }

    public function abrirModalRechazo(int $id): void
    {
        $this->authorizePermission('feature.paquetes-contrato.recoger-envios.assign');

        $recojo = $this->solicitudesAccesiblesQuery()->whereKey($id)->first(['id', 'codigo']);

        if (! $recojo) {
            session()->flash('error', 'El envio ya no esta disponible para rechazar.');

            return;
        }

        $this->resetValidation();
        $this->rejectionRecojoId = (int) $recojo->id;
        $this->rejectionCode = (string) $recojo->codigo;
        $this->motivoRechazo = '';
        $this->detalleRechazo = '';

        $this->dispatch('openRejectModal');
    }

    public function rechazarEnvio(): void
    {
        $this->authorizePermission('feature.paquetes-contrato.recoger-envios.assign');

        $validated = $this->validate([
            'rejectionRecojoId' => ['required', 'integer', 'min:1'],
            'motivoRechazo' => ['required', 'in:MAL EMBALAJE,DIRECCION INCOMPLETA O INCORRECTA,GUIA DUPLICADA,OTRO'],
            'detalleRechazo' => ['required_if:motivoRechazo,OTRO', 'nullable', 'string', 'max:1000'],
        ], [
            'motivoRechazo.required' => 'Selecciona un motivo de rechazo.',
            'motivoRechazo.in' => 'Selecciona un motivo de rechazo valido.',
            'detalleRechazo.required_if' => 'Escribe el motivo del rechazo.',
            'detalleRechazo.max' => 'El motivo no puede superar los 1000 caracteres.',
        ]);

        $estadoCanceladoId = (int) (Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['CANCELADO'])
            ->value('id') ?? 0);

        if ($estadoCanceladoId <= 0) {
            session()->flash('error', 'No existe el estado CANCELADO en la tabla estados.');

            return;
        }

        $eventoCancelacionId = (int) (EventoModel::query()
            ->whereRaw('trim(upper(nombre_evento)) = ?', [mb_strtoupper(EncargadoEvent::CANCELADO)])
            ->value('id') ?? 0);

        if ($eventoCancelacionId <= 0) {
            session()->flash('error', 'No existe el evento de cancelacion para registrar el rastreo.');

            return;
        }

        $actor = Auth::user();
        if (! $actor) {
            session()->flash('error', 'Usuario no autenticado para registrar el evento de cancelacion.');

            return;
        }

        $motivo = $validated['motivoRechazo'] === 'OTRO'
            ? 'OTRO: '.trim((string) $validated['detalleRechazo'])
            : $validated['motivoRechazo'];
        $actorName = trim((string) $actor->name) ?: 'USUARIO DEL SISTEMA';
        $detalleEvento = 'Envio cancelado desde recoger envios por '.$actorName.'. Motivo de rechazo: '.$motivo.'.';

        $cancelado = DB::transaction(function () use (
            $validated,
            $estadoCanceladoId,
            $eventoCancelacionId,
            $actor,
            $motivo,
            $detalleEvento
        ): bool {
            $recojo = $this->solicitudesAccesiblesQuery()
                ->whereKey((int) $validated['rejectionRecojoId'])
                ->lockForUpdate()
                ->first();

            if (! $recojo) {
                return false;
            }

            $observacionAnterior = trim((string) $recojo->observacion);
            $recojo->estados_id = $estadoCanceladoId;
            $recojo->observacion = trim($observacionAnterior."\nRECHAZO: {$motivo}");
            $recojo->save();

            $evento = [
                'codigo' => (string) $recojo->codigo,
                'evento_id' => $eventoCancelacionId,
                'user_id' => (int) $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn('eventos_contrato', 'detalle_evento')) {
                $evento['detalle_evento'] = $detalleEvento;
            }

            DB::table('eventos_contrato')->insert($evento);

            return true;
        });

        if (! $cancelado) {
            session()->flash('error', 'El envio ya no esta disponible para rechazar.');

            return;
        }

        $this->selectedRecojos = collect($this->selectedRecojos)
            ->reject(fn ($id) => (int) $id === (int) $validated['rejectionRecojoId'])
            ->values()
            ->all();
        $this->reset(['rejectionRecojoId', 'rejectionCode', 'motivoRechazo', 'detalleRechazo']);
        $this->dispatch('closeRejectModal');
        session()->flash('success', 'Envio rechazado y CANCELADO. Se registro el usuario responsable en el rastreo.');
    }

    public function searchRecojos($seleccionarPorCodigo = false)
    {
        $this->searchQuery = $this->search;
        $this->resetPage();
        $hasGlobalDepartmentAccess = (bool) optional(Auth::user())->hasGlobalDepartmentAccess();

        if (! $seleccionarPorCodigo) {
            return;
        }

        $codigo = trim((string) $this->search);
        if ($codigo === '') {
            return;
        }

        $recojo = RecojoModel::query()
            ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', function ($query) {
                $query->whereRaw('trim(upper(origen)) = ?', [$this->userCity]);
            }, function ($query) use ($hasGlobalDepartmentAccess) {
                if ($hasGlobalDepartmentAccess) {
                    return;
                }

                $query->whereRaw('1 = 0');
            })
            ->when(! empty($this->estadoSolicitudId), function ($query) {
                $query->where('estados_id', (int) $this->estadoSolicitudId);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
            ->first(['id', 'codigo']);

        if (! $recojo) {
            $recojoEnOtroEstado = RecojoModel::query()
                ->with('estadoRegistro:id,nombre_estado')
                ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', fn ($query) => $query
                    ->whereRaw('trim(upper(origen)) = ?', [$this->userCity]), function ($query) use ($hasGlobalDepartmentAccess) {
                        if (! $hasGlobalDepartmentAccess) {
                            $query->whereRaw('1 = 0');
                        }
                    })
                ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
                ->first(['id', 'codigo', 'estados_id']);

            $this->search = '';
            $this->searchQuery = '';

            if ($recojoEnOtroEstado) {
                $this->mostrarEstadoNoPermitido(
                    (string) $recojoEnOtroEstado->codigo,
                    (string) (optional($recojoEnOtroEstado->estadoRegistro)->nombre_estado ?? 'DESCONOCIDO')
                );
            }

            return;
        }

        $this->selectedRecojos = collect($this->selectedRecojos)
            ->map(fn ($id) => (string) $id)
            ->push((string) $recojo->id)
            ->unique()
            ->values()
            ->all();

        $this->search = '';
        $this->searchQuery = '';
        $this->resetPage();
        session()->flash('success', 'Paquete '.$recojo->codigo.' autoseleccionado.');
    }

    public function render()
    {
        $q = trim((string) $this->searchQuery);
        $hasGlobalDepartmentAccess = (bool) optional(Auth::user())->hasGlobalDepartmentAccess();
        $selectedIds = collect($this->selectedRecojos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $recojos = RecojoModel::query()
            ->with([
                'empresa:id,nombre,sigla',
                'user:id,name,ciudad,empresa_id',
                'user.empresa:id,nombre,sigla',
                'estadoRegistro:id,nombre_estado',
            ])
            ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', function ($query) {
                $query->whereRaw('trim(upper(origen)) = ?', [$this->userCity]);
            }, function ($query) use ($hasGlobalDepartmentAccess) {
                if ($hasGlobalDepartmentAccess) {
                    return;
                }

                $query->whereRaw('1 = 0');
            })
            ->when(! empty($this->estadoSolicitudId), function ($query) {
                $query->where('estados_id', (int) $this->estadoSolicitudId);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('codigo', 'like', "%{$q}%")
                        ->orWhere('destino', 'like', "%{$q}%")
                        ->orWhere('nombre_r', 'like', "%{$q}%")
                        ->orWhere('nombre_d', 'like', "%{$q}%")
                        ->orWhere('telefono_r', 'like', "%{$q}%")
                        ->orWhere('telefono_d', 'like', "%{$q}%")
                        ->orWhereHas('user.empresa', function ($empresaQuery) use ($q) {
                            $empresaQuery->where('nombre', 'like', "%{$q}%")
                                ->orWhere('sigla', 'like', "%{$q}%");
                        })
                        ->orWhereHas('empresa', function ($empresaQuery) use ($q) {
                            $empresaQuery->where('nombre', 'like', "%{$q}%")
                                ->orWhere('sigla', 'like', "%{$q}%");
                        })
                        ->orWhereHas('estadoRegistro', function ($estadoQuery) use ($q) {
                            $estadoQuery->where('nombre_estado', 'like', "%{$q}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(10);

        $selectedPreview = collect();
        if ($selectedIds->isNotEmpty()) {
            $selectedPreview = RecojoModel::query()
                ->with([
                    'empresa:id,nombre,sigla',
                    'user:id,name,ciudad,empresa_id',
                    'user.empresa:id,nombre,sigla',
                    'estadoRegistro:id,nombre_estado',
                ])
                ->whereIn('id', $selectedIds->all())
                ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', function ($query) {
                    $query->whereRaw('trim(upper(origen)) = ?', [$this->userCity]);
                }, function ($query) use ($hasGlobalDepartmentAccess) {
                    if ($hasGlobalDepartmentAccess) {
                        return;
                    }

                    $query->whereRaw('1 = 0');
                })
                ->when(! empty($this->estadoSolicitudId), function ($query) {
                    $query->where('estados_id', (int) $this->estadoSolicitudId);
                }, function ($query) {
                    $query->whereRaw('1 = 0');
                })
                ->get([
                    'id',
                    'codigo',
                    'origen',
                    'destino',
                    'nombre_r',
                    'nombre_d',
                    'telefono_r',
                    'telefono_d',
                    'estados_id',
                    'empresa_id',
                    'user_id',
                    'created_at',
                ])
                ->sortBy(fn ($item) => $selectedIds->search((int) $item->id))
                ->values();
        }

        return view('livewire.recojo-recoger-envios', [
            'recojos' => $recojos,
            'selectedPreview' => $selectedPreview,
            'canContratoRecogerAssign' => $this->userCan('feature.paquetes-contrato.recoger-envios.assign'),
            'canContratoRecogerPrint' => $this->userCan('feature.paquetes-contrato.recoger-envios.print'),
        ]);
    }

    private function userCan(string $permission): bool
    {
        $user = auth()->user();

        return $user ? $user->can($permission) : false;
    }

    private function authorizePermission(string $permission): void
    {
        if (! $this->userCan($permission)) {
            abort(403, 'No tienes permiso para realizar esta accion.');
        }
    }

    private function mostrarEstadoNoPermitido(string $codigo, string $estado): void
    {
        $this->blockedPackageCode = $codigo;
        $this->blockedPackageState = $estado;
        $this->dispatch('openBlockedPackageModal');
    }

    private function solicitudesAccesiblesQuery()
    {
        $hasGlobalDepartmentAccess = (bool) optional(Auth::user())->hasGlobalDepartmentAccess();

        return RecojoModel::query()
            ->when(! $hasGlobalDepartmentAccess && $this->userCity !== '', function ($query) {
                $query->whereRaw('trim(upper(origen)) = ?', [$this->userCity]);
            }, function ($query) use ($hasGlobalDepartmentAccess) {
                if (! $hasGlobalDepartmentAccess) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->where('estados_id', (int) $this->estadoSolicitudId);
    }
}
