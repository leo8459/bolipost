<div>
    <style>
        :root{
            --azul:#20539A;
            --dorado:#FECC36;
            --bg:#f5f7fb;
            --line:#e5e7eb;
            --muted:#6b7280;
        }

        .plantilla-wrap{ background: var(--bg); padding: 18px; border-radius: 16px; }
        .card-app{ border:0; border-radius:16px; box-shadow:0 12px 26px rgba(0,0,0,.08); overflow:hidden; }
        .header-app{ background: linear-gradient(90deg, var(--azul), #20539A); color:#fff; padding:18px 20px; }
        .header-shell{ display:flex; align-items:flex-start; justify-content:space-between; gap:24px; }
        .header-main{ flex:1 1 320px; min-width:260px; }
        .header-tools{ flex:1 1 620px; min-width:320px; display:flex; flex-direction:column; gap:12px; align-items:stretch; }
        .header-search-row{ display:flex; justify-content:flex-end; }
        .header-search-form{ width:min(100%, 760px); display:flex; align-items:center; gap:10px; }
        .header-search-form .search-input{ flex:1 1 auto; }
        .header-action-row{ display:flex; justify-content:flex-end; gap:12px; flex-wrap:wrap; }
        .search-input{ border-radius:12px; border:1px solid rgba(255,255,255,.45); padding:10px 12px; background: rgba(255,255,255,.95); }
        .btn-dorado{ background: var(--dorado); color:#fff; font-weight:800; border:none; border-radius:12px; padding:10px 14px; }
        .btn-dorado:hover{ filter:brightness(.95); color:#fff; }
        .btn-outline-light2{ border:1px solid rgba(255,255,255,.7); color:#fff; font-weight:800; border-radius:12px; padding:10px 14px; background:transparent; }
        .btn-outline-light2:hover{ background: rgba(255,255,255,.12); color:#fff; }
        .btn-azul{ background: var(--azul); color:#fff; font-weight:800; border:none; border-radius:12px; padding:10px 14px; }
        .btn-outline-azul{ border:1px solid rgba(52,68,124,.35); color: var(--azul); font-weight:800; border-radius:12px; padding:10px 14px; background:#fff; }
        .action-col{ width: 128px; min-width: 128px; text-align:center; }
        .action-stack{ display:flex; flex-direction:column; align-items:center; gap:8px; }
        .action-btn{
            width:48px;
            height:48px;
            padding:0;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            border-radius:14px;
            box-shadow:0 8px 18px rgba(32, 83, 154, .10);
        }
        .action-btn i{ font-size:16px; }
        .print-copy-dropdown .dropdown-menu{
            min-width:132px;
            border-radius:12px;
            border:1px solid rgba(52,68,124,.18);
            box-shadow:0 12px 26px rgba(0,0,0,.12);
            padding:6px;
        }
        .print-copy-dropdown .dropdown-item{
            border-radius:9px;
            color:var(--azul);
            font-weight:800;
            padding:8px 10px;
        }
        .print-copy-dropdown .dropdown-item:hover{
            background:rgba(52,68,124,.08);
            color:var(--azul);
        }
        .table thead th{ background: rgba(52,68,124,.08); color: var(--azul); font-weight:900; border-bottom:2px solid rgba(52,68,124,.2); white-space: nowrap; }
        .pill-id{ background: rgba(52,68,124,.12); color: var(--azul); font-weight:900; padding:4px 10px; border-radius:999px; display:inline-block; }
        .muted{ color:var(--muted); }
        .table td{ vertical-align: middle; }
        .modal-content{ border:0; border-radius:18px; box-shadow:0 20px 50px rgba(0,0,0,.2); }
        .modal-header{ background: linear-gradient(90deg, var(--azul), #20539A); color:#fff; border-bottom:0; padding:16px 20px; }
        .modal-title{ font-weight:800; }
        .modal-body{ padding:20px; background:#fff; }
        .modal-footer{ border-top:1px solid var(--line); padding:14px 20px; background:#fafafa; }
        .form-control, .custom-select, select.form-control{
            border-radius:10px;
            border:1px solid #d1d5db;
            box-shadow:none;
        }
        .form-control:focus, select.form-control:focus{
            border-color: var(--azul);
            box-shadow:0 0 0 0.15rem rgba(52,68,124,.15);
        }
        .form-group label{ font-weight:700; color:#1f2937; }

        @media (max-width: 991.98px){
            .header-shell{ flex-direction:column; }
            .header-tools{ width:100%; min-width:0; }
            .header-search-row,
            .header-action-row{ justify-content:flex-start; }
            .header-search-form{ width:100%; }
        }

        @media (max-width: 575.98px){
            .header-search-form,
            .header-action-row{ flex-direction:column; }
            .header-search-form > .btn,
            .header-action-row > .btn,
            .header-action-row > a{ width:100%; justify-content:center; }

            .print-copy-dropdown{
                width:100%;
            }
            .print-copy-dropdown > .dropdown-toggle{
                display:none !important;
            }
            .print-copy-dropdown > .dropdown-menu{
                position:static !important;
                inset:auto !important;
                transform:none !important;
                display:grid !important;
                float:none !important;
                width:100%;
                min-width:0;
                margin:0;
                gap:6px;
                box-shadow:none;
            }
            .print-copy-dropdown .dropdown-item{
                display:flex;
                min-height:42px;
                align-items:center;
                justify-content:center;
                border:1px solid rgba(52,68,124,.22);
                text-align:center;
            }
        }
    </style>

    <div class="plantilla-wrap">
        <div class="card card-app">
            <div class="header-app">
                <div class="header-shell">
                <div class="header-main">
                    <h4 class="fw-bold mb-0">
                        {{ $this->isAlmacenMode ? 'Almacen contratos' : 'Paquetes Contrato' }}
                    </h4>
                    @if ($this->isAlmacenMode)
                        <small class="text-white-50">
                            Filtrado por origen del usuario: <strong>{{ $this->userCity !== '' ? $this->userCity : 'SIN CIUDAD' }}</strong>
                            | Estado: <strong>ALMACEN</strong>
                        </small>
                    @endif
                </div>

                <div class="header-tools">
                    <div class="header-search-row">
                        <div class="header-search-form">
                            <input type="text" class="form-control search-input" placeholder="Buscar..." wire:model="search">
                            <button class="btn btn-outline-light2" type="button" wire:click="searchRecojos">Buscar</button>
                        </div>
                    </div>
                    <div class="header-action-row">
                        @if ($canRecojoReport)
                        <!-- <a class="btn btn-outline-light2" href="{{ route('paquetes-contrato.reporte-hoy', [], false) }}" target="_blank">
                            Imprimir generados hoy
                        </a> -->
                        @endif
                        @if (!$this->isAlmacenMode && \App\Support\ServiceAvailability::isEnabled('contratos'))
                            @if ($canCreateContratoTarifa)
                            <a class="btn btn-outline-light2" href="{{ route('paquetes-contrato.create-con-tarifa', [], false) }}">
                                Crear solicitud
                            </a>
                            @endif
                            @if ($canCreateContrato)
                            <a class="btn btn-dorado" href="{{ route('paquetes-contrato.create', [], false) }}">
                                Crear solicitud
                            </a>
                            @endif
                        @endif
                    </div>
                </div>
                </div>
            </div>

            @if (session()->has('success'))
                <div class="alert alert-success m-3">
                    <p class="mb-0">{{ session('success') }}</p>
                </div>
            @endif
            @if (session()->has('error'))
                <div class="alert alert-danger m-3">
                    <p class="mb-0">{{ session('error') }}</p>
                </div>
            @endif

            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="muted">
                        @if(!empty($searchQuery))
                            Resultados para: <strong>{{ $searchQuery }}</strong>
                        @else
                            Mostrando todos los registros
                        @endif
                    </div>
                    <div class="muted small">Total en pagina: <strong>{{ $recojos->count() }}</strong></div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Codigo</th>
                                <th>Estado</th>
                                <th>Origen</th>
                                <th>Destino</th>
                                <th>Remitente</th>
                                <th>Destinatario</th>
                                <th>Empresa</th>
                                <th>Cantidad</th>
                                <th>Peso</th>
                                <th>Fecha recojo</th>
                                <th>Usuario</th>
                                <th class="action-col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recojos as $recojo)
                                <tr>
                                    <td><span class="pill-id">{{ $recojo->codigo }}</span></td>
                                    <td>{{ optional($recojo->estadoRegistro)->nombre_estado ?? '-' }}</td>
                                    <td>{{ $recojo->origen }}</td>
                                    <td>{{ $recojo->destinoParaMostrar() }}</td>
                                    <td>{{ $recojo->nombre_r }}</td>
                                    <td>{{ $recojo->nombre_d }}</td>
                                    <td>
                                        {{ optional($recojo->empresa)->nombre ?? optional(optional($recojo->user)->empresa)->nombre ?? '-' }}
                                        @if(!empty(optional($recojo->empresa)->sigla))
                                            ({{ optional($recojo->empresa)->sigla }})
                                        @elseif(!empty(optional(optional($recojo->user)->empresa)->sigla))
                                            ({{ optional(optional($recojo->user)->empresa)->sigla }})
                                        @endif
                                    </td>
                                    <td>{{ $recojo->cantidad ?: '-' }}</td>
                                    <td>{{ $recojo->peso }}</td>
                                    <td>{{ optional($recojo->fecha_recojo)->format('d/m/Y H:i:s') ?? '-' }}</td>
                                    <td>{{ optional($recojo->user)->name ?? '-' }}</td>
                                    <td class="action-col">
                                        <div class="action-stack">
                                        @include('partials.rastreo-eventos-button', [
                                            'tipo' => 'contrato',
                                            'codigo' => $recojo->codigo,
                                        ])
                                        @if ($canRecojoPrint)
                                        <div class="dropdown print-copy-dropdown">
                                            <button type="button"
                                                class="btn btn-sm btn-outline-azul action-btn dropdown-toggle"
                                                data-toggle="dropdown"
                                                aria-haspopup="true"
                                                aria-expanded="false"
                                                title="Reimprimir rotulo">
                                                <i class="fas fa-print"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                @for ($i = 1; $i <= 3; $i++)
                                                    <a class="dropdown-item"
                                                       href="{{ route('paquetes-contrato.reporte', ['contrato' => $recojo->id, 'copias' => $i, 'reimpreso' => 1], false) }}"
                                                       target="_blank">
                                                        {{ $i }} {{ $i === 1 ? 'copia' : 'copias' }}
                                                    </a>
                                                @endfor
                                            </div>
                                        </div>
                                        @endif
                                        @if ($canRecojoEdit)
                                        <button wire:click="openEditModal({{ $recojo->id }})" class="btn btn-sm btn-azul action-btn" title="Editar">
                                            <i class="fas fa-pen"></i>
                                        </button>
                                        @endif
                                        @if ($canRecojoDelete)
                                        <button wire:click="delete({{ $recojo->id }})" class="btn btn-sm btn-outline-azul action-btn"
                                            title="Eliminar" onclick="return confirm('Seguro que deseas eliminar este contrato?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="12" class="text-center py-5">
                                        <div class="fw-bold" style="color:var(--azul);">No hay registros</div>
                                        <div class="muted">Prueba con otro texto de busqueda.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-end">
                    {{ $recojos->links() }}
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="recojoModal" tabindex="-1" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form wire:submit.prevent="save">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ $editingId ? 'Editar contrato' : 'Nuevo contrato' }}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>

                    <div class="modal-body">
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label>Usuario</label>
                                <select wire:model.defer="user_id" class="form-control">
                                    <option value="">Seleccione...</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                                @error('user_id') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-3">
                                <label>Codigo</label>
                                <input type="text" wire:model.defer="codigo" class="form-control">
                                @error('codigo') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-3">
                                <label>Fecha recojo</label>
                                <input type="datetime-local" wire:model.defer="fecha_recojo" class="form-control" step="1">
                                @error('fecha_recojo') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Origen</label>
                                <input type="text" wire:model.defer="origen" class="form-control">
                                @error('origen') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label>Destino</label>
                                <input type="text" wire:model.defer="destino" class="form-control">
                                @error('destino') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label>Provincia</label>
                                <input type="text" wire:model.defer="provincia" class="form-control">
                                @error('provincia') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label>Nombre remitente</label>
                                <input type="text" wire:model.defer="nombre_r" class="form-control">
                                @error('nombre_r') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-3">
                                <label>Telefono remitente</label>
                                <input type="text" wire:model.defer="telefono_r" class="form-control">
                                @error('telefono_r') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-3">
                                <label>Nombre destinatario</label>
                                <input type="text" wire:model.defer="nombre_d" class="form-control">
                                @error('nombre_d') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-3">
                                <label>Telefono destinatario</label>
                                <input type="text" wire:model.defer="telefono_d" class="form-control">
                                @error('telefono_d') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Direccion remitente</label>
                                <input type="text" wire:model.defer="direccion_r" class="form-control">
                                @error('direccion_r') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-6">
                                <label>Direccion destinatario</label>
                                <input type="text" wire:model.defer="direccion_d" class="form-control">
                                @error('direccion_d') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                @if(!$editingId)
                                    <x-peso-qz-field
                                        model="peso"
                                        input-id="peso-create-contrato"
                                        :required="true"
                                        :use-scale="true"
                                        :show-clear="true"
                                    />
                                @else
                                    <label>Peso</label>
                                    <input type="number" step="0.001" min="0" wire:model.defer="peso" class="form-control">
                                    @error('peso') <small class="text-danger">{{ $message }}</small> @enderror
                                @endif
                            </div>
                            <div class="form-group col-md-4">
                                <label>Cantidad</label>
                                <input type="text" wire:model.defer="cantidad" class="form-control">
                                @error('cantidad') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label>Mapa (URL o referencia)</label>
                                <input type="text" wire:model.defer="mapa" class="form-control">
                                @error('mapa') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label>Imagen de entrega (URL o referencia)</label>
                                <input type="text" wire:model.defer="imagen" class="form-control">
                                @error('imagen') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Contenido</label>
                            <textarea wire:model.defer="contenido" rows="2" class="form-control"></textarea>
                            @error('contenido') <small class="text-danger">{{ $message }}</small> @enderror
                        </div>
                        <div class="form-group">
                            <label>Observacion</label>
                            <textarea wire:model.defer="observacion" rows="2" class="form-control"></textarea>
                            @error('observacion') <small class="text-danger">{{ $message }}</small> @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label>Justificacion</label>
                            <textarea wire:model.defer="justificacion" rows="2" class="form-control"></textarea>
                            @error('justificacion') <small class="text-danger">{{ $message }}</small> @enderror
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">{{ $editingId ? 'Guardar cambios' : 'Crear' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    window.addEventListener('openRecojoModal', () => {
        $('#recojoModal').modal('show');
    });

    window.addEventListener('closeRecojoModal', () => {
        $('#recojoModal').modal('hide');
    });
</script>


