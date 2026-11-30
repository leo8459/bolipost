@extends('adminlte::page')
@section('title', 'Paquetes EMS - Encargado')
@section('template_title')
    Paquetes EMS - Encargado
@endsection

@section('content')
    <div class="ems-encargado-wrap">
        <div class="card ems-encargado-card">
            <div class="card-header">
                <div class="ems-encargado-header">
                    <div>
                        <div class="ems-header-kicker">Panel de control</div>
                        <h3 class="card-title mb-0">Encargado EMS</h3>
                        <div class="ems-encargado-subtitle">Consulta envios de CONTRATO, EMS, CERTI, ORDI y SOLICITUD con filtros rapidos y acciones mas entendibles.</div>
                    </div>
                    <div class="ems-encargado-total">
                        <span>Registros encontrados</span>
                        <strong>{{ \App\Support\BolivianNumber::format($paquetes->total()) }}</strong>
                    </div>
                </div>
            </div>
            <div class="card-body">
                @if (session('success') || session('error') || $errors->has('justificacion') || $errors->has('imagen'))
                    <div class="ems-alert-stack" id="emsAlertStack">
                        @if (session('success'))
                            <div class="ems-floating-alert is-success" data-alert-card>
                                <div class="ems-floating-alert__icon">OK</div>
                                <div class="ems-floating-alert__content">
                                    <div class="ems-floating-alert__title">Accion completada</div>
                                    <div class="ems-floating-alert__message">{{ session('success') }}</div>
                                </div>
                                <button type="button" class="ems-floating-alert__close" data-alert-close aria-label="Cerrar">&times;</button>
                                <div class="ems-floating-alert__progress"></div>
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="ems-floating-alert is-error" data-alert-card>
                                <div class="ems-floating-alert__icon">!</div>
                                <div class="ems-floating-alert__content">
                                    <div class="ems-floating-alert__title">Algo necesita revision</div>
                                    <div class="ems-floating-alert__message">{{ session('error') }}</div>
                                </div>
                                <button type="button" class="ems-floating-alert__close" data-alert-close aria-label="Cerrar">&times;</button>
                                <div class="ems-floating-alert__progress"></div>
                            </div>
                        @endif

                        @if ($errors->has('justificacion'))
                            <div class="ems-floating-alert is-error" data-alert-card>
                                <div class="ems-floating-alert__icon">!</div>
                                <div class="ems-floating-alert__content">
                                    <div class="ems-floating-alert__title">Justificacion requerida</div>
                                    <div class="ems-floating-alert__message">{{ $errors->first('justificacion') }}</div>
                                </div>
                                <button type="button" class="ems-floating-alert__close" data-alert-close aria-label="Cerrar">&times;</button>
                                <div class="ems-floating-alert__progress"></div>
                            </div>
                        @endif

                        @if ($errors->has('imagen'))
                            <div class="ems-floating-alert is-error" data-alert-card>
                                <div class="ems-floating-alert__icon">!</div>
                                <div class="ems-floating-alert__content">
                                    <div class="ems-floating-alert__title">Imagen no válida</div>
                                    <div class="ems-floating-alert__message">{{ $errors->first('imagen') }}</div>
                                </div>
                                <button type="button" class="ems-floating-alert__close" data-alert-close aria-label="Cerrar">&times;</button>
                                <div class="ems-floating-alert__progress"></div>
                            </div>
                        @endif
                    </div>
                @endif

                <form method="GET" action="{{ route('paquetes-ems.encargado') }}" class="ems-filters-shell">
                    <div class="row ems-encargado-toolbar">
                        <div class="col-xl-2 col-lg-3 col-md-6 mb-3">
                            <label for="servicio" class="ems-filter-label">Servicio</label>
                            <select name="servicio" id="servicio" class="form-control ems-filter-control">
                                <option value="">Todos</option>
                                @foreach ($servicios as $servicioItem)
                                    <option value="{{ $servicioItem }}" {{ $servicio === $servicioItem ? 'selected' : '' }}>
                                        {{ $servicioItem }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-4 col-lg-4 col-md-6 mb-3">
                            <label for="q" class="ems-filter-label">Buscar por codigo</label>
                            <input
                                type="text"
                                name="q"
                                id="q"
                                value="{{ $search }}"
                                class="form-control ems-filter-control"
                                placeholder="Codigo, cod especial o referencia"
                            >
                        </div>
                        <div class="col-xl-2 col-lg-2 col-md-6 mb-3">
                            <label for="from" class="ems-filter-label">Desde</label>
                            <input type="date" name="from" id="from" value="{{ $fechaDesde }}" class="form-control ems-filter-control">
                        </div>
                        <div class="col-xl-2 col-lg-2 col-md-6 mb-3">
                            <label for="to" class="ems-filter-label">Hasta</label>
                            <input type="date" name="to" id="to" value="{{ $fechaHasta }}" class="form-control ems-filter-control">
                        </div>
                        <div class="col-xl-2 col-lg-12 col-md-12 mb-3 d-flex align-items-end">
                            <div class="ems-filter-actions w-100">
                                <button type="submit" class="btn ems-btn-primary">Filtrar</button>
                                <a href="{{ route('paquetes-ems.encargado') }}" class="btn ems-btn-secondary">Limpiar</a>
                            </div>
                        </div>
                    </div>
                    <div class="ems-filter-summary">
                        <span class="ems-filter-chip">{{ $servicio !== '' ? $servicio : 'TODOS LOS SERVICIOS' }}</span>
                        <span class="ems-filter-chip">{{ $search !== '' ? $search : 'SIN BUSQUEDA' }}</span>
                        <span class="ems-filter-chip">{{ $fechaDesde !== '' ? $fechaDesde : 'SIN FECHA INICIO' }}</span>
                        <span class="ems-filter-chip">{{ $fechaHasta !== '' ? $fechaHasta : 'SIN FECHA FIN' }}</span>
                    </div>
                </form>

                <div class="table-responsive ems-table-shell">
                    <table class="table ems-encargado-table mb-0">
                        <thead>
                            <tr>
                                <th>Codigo</th>
                                <th>Detalle</th>
                                <th>Ruta</th>
                                <th>Valores</th>
                                <th>Seguimiento</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($paquetes as $paquete)
                                <tr>
                                    <td>
                                        <div class="ems-code-stack">
                                            <span class="pill-id">{{ $paquete->codigo ?: 'SIN CODIGO' }}</span>
                                            <span class="ems-code-caption">Cod. especial: {{ $paquete->cod_especial ?: 'N/A' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ems-detail-stack">
                                            <div class="ems-person-name">{{ $paquete->nombre_destinatario ?: 'SIN DESTINATARIO' }}</div>
                                            <div class="ems-person-meta">{{ $paquete->telefono_destinatario ?: 'Sin telefono' }}</div>
                                            <div class="ems-badge-row">
                                                <span class="ems-badge tipo-{{ strtolower($paquete->servicio ?: 'na') }}">{{ $paquete->servicio ?: '-' }}</span>
                                                <span class="ems-soft-pill">{{ $paquete->servicio_especial ?: 'Sin detalle' }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ems-route-stack">
                                            <div><span class="ems-route-label">Origen</span> {{ $paquete->origen ?: '-' }}</div>
                                            <div><span class="ems-route-label">Destino</span> {{ $paquete->ciudad ?: '-' }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ems-value-stack">
                                            <div class="ems-weight-value">{{ $paquete->peso !== null ? \App\Support\BolivianNumber::format((float) $paquete->peso, 3) . ' kg' : '-' }}</div>
                                            @if ($canUpdateWeightEncargado)
                                                <details class="ems-weight-editor">
                                                    <summary><i class="fas fa-pen" aria-hidden="true"></i> Editar peso</summary>
                                                <form method="POST" action="{{ route('paquetes-ems.encargado.actualizar-peso') }}" class="ems-weight-form">
                                                    @csrf
                                                    <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                    <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                    <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                    <input type="hidden" name="q" value="{{ $search }}">
                                                    <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                    <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                    <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                    <div class="ems-weight-form__row">
                                                        <input
                                                            type="text"
                                                            name="peso"
                                                            inputmode="decimal"
                                                            maxlength="7"
                                                            data-fixed-weight-input
                                                            data-weight-min="0.001"
                                                            data-weight-max="150"
                                                            value="{{ $paquete->peso !== null ? \App\Support\BolivianNumber::format((float) $paquete->peso, 3) : '' }}"
                                                            class="form-control ems-weight-input"
                                                            aria-label="Nuevo peso en kilogramos"
                                                            placeholder="0,000"
                                                            required
                                                        >
                                                        <button type="submit" class="btn btn-sm ems-btn-save-weight">Guardar</button>
                                                    </div>
                                                </form>
                                                </details>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ems-tracking-stack">
                                            <span class="ems-status-badge">{{ $paquete->estado_nombre }}</span>
                                            <div class="ems-date-text">Cartero: {{ $paquete->cartero_nombre ?: 'Sin cartero asignado' }}</div>
                                            <div class="ems-date-text">{{ optional($paquete->created_at)->format('d/m/Y H:i') }}</div>
                                        </div>
                                    </td>
                                    <td class="ems-actions-cell">
                                        <button type="button" class="ems-actions-trigger" data-open-actions
                                            data-actions-source="emsActions-{{ $paquete->servicio }}-{{ $paquete->id }}"
                                            data-codigo="{{ $paquete->codigo ?: 'SIN CODIGO' }}"
                                            data-servicio="{{ $paquete->servicio }}"
                                            aria-haspopup="dialog" aria-expanded="false" aria-controls="emsActionsModal"
                                            aria-label="Acciones del paquete {{ $paquete->codigo ?: 'SIN CODIGO' }}">
                                            <i class="fas fa-sliders-h" aria-hidden="true"></i> Acciones
                                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                        </button>
                                        <div id="emsActions-{{ $paquete->servicio }}-{{ $paquete->id }}" hidden>
                                        <div class="ems-action-stack">
                                            @php
                                                $hasCurrentImage = filled($paquete->imagen ?? null);
                                                $imageKind = $paquete->servicio === 'CONTRATO'
                                                    && in_array(mb_strtoupper(trim((string) $paquete->estado_nombre)), \App\Support\ContractDeliveryImage::RETURN_STATES, true)
                                                    ? 'devolucion'
                                                    : 'entrega';
                                                $reprintType = match ($paquete->servicio) {
                                                    'EMS' => 'ems',
                                                    'CONTRATO' => 'contrato',
                                                    'CERTI' => 'certi',
                                                    'ORDI' => 'ordi',
                                                    'SOLICITUD' => 'solicitud',
                                                    default => null,
                                                };
                                            @endphp

                                            <div class="ems-action-group-label">Documentos e imagen</div>

                                            <button
                                                type="button"
                                                class="btn btn-sm ems-btn-info ems-action-btn"
                                                data-change-image
                                                data-id="{{ $paquete->id }}"
                                                data-servicio="{{ $paquete->servicio }}"
                                                data-codigo="{{ $paquete->codigo ?: 'SIN CODIGO' }}"
                                                data-image-url="{{ route('delivery-images.package', ['type' => strtolower((string) $paquete->servicio), 'id' => $paquete->id, 'kind' => $imageKind]) }}"
                                                data-has-image="{{ $hasCurrentImage ? '1' : '0' }}"
                                            >
                                                <span><i class="far fa-image" aria-hidden="true"></i> Cambiar imagen</span>
                                                <small>{{ $hasCurrentImage ? 'Ver imagen actual o reemplazarla' : 'Sin imagen actual' }}</small>
                                            </button>

                                            @if (($canPrintEncargado ?? false) && $reprintType)
                                                @if ($paquete->servicio === 'EMS')
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm ems-btn-print ems-action-btn js-ems-print-options"
                                                        data-termica="{{ route('paquetes-ems.boleta', $paquete->id, false) }}"
                                                        data-carta="{{ route('paquetes-ems.boleta', ['paquete' => $paquete->id, 'formato' => 'carta'], false) }}"
                                                        title="Reimprimir boleta EMS"
                                                    >
                                                        <span><i class="fas fa-print" aria-hidden="true"></i> Reimprimir EMS</span>
                                                        <small>Termica o carta</small>
                                                    </button>
                                                @else
                                                    <a
                                                        href="{{ route('todos-paquetes.guia', ['type' => $reprintType, 'id' => $paquete->id]) }}"
                                                        class="btn btn-sm ems-btn-print ems-action-btn"
                                                        target="_blank"
                                                        title="Reimprimir guia"
                                                    >
                                                        <span><i class="fas fa-print" aria-hidden="true"></i> Reimprimir</span>
                                                        <small>Guia / reporte</small>
                                                    </a>
                                                @endif
                                            @endif

                                            @if ($canChangeCarteroEncargado || ($canRemoveCarteroEncargado ?? false))
                                                <div class="ems-action-group-label">Cartero</div>
                                            @endif
                                            @if ($canChangeCarteroEncargado)
                                                <button
                                                    type="button"
                                                    class="btn btn-sm ems-btn-info ems-action-btn"
                                                    data-change-cartero
                                                    data-id="{{ $paquete->id }}"
                                                    data-servicio="{{ $paquete->servicio }}"
                                                    data-codigo="{{ $paquete->codigo ?: 'SIN CODIGO' }}"
                                                    data-cartero="{{ $paquete->cartero_nombre ?: 'Sin cartero asignado' }}"
                                                    data-cartero-id="{{ (int) ($paquete->cartero_user_id ?? 0) }}"
                                                >
                                                    <span><i class="fas fa-user-edit" aria-hidden="true"></i> Cambiar cartero</span>
                                                    <small>Solo de tu ciudad</small>
                                                </button>
                                            @endif

                                            @if ($canRemoveCarteroEncargado ?? false)
                                                @if ((int) ($paquete->cartero_user_id ?? 0) > 0)
                                                    <form method="POST" action="{{ route('paquetes-ems.encargado.quitar-cartero') }}" class="ems-action-form" data-confirm-form data-confirm-variant="warning" data-confirm-title="Quitar cartero" data-confirm-message="El envio quedara sin cartero asignado. Su estado y datos de seguimiento se conservaran.">
                                                        @csrf
                                                        <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                        <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                        <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                        <input type="hidden" name="q" value="{{ $search }}">
                                                        <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                        <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                        <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                        <button type="submit" class="btn btn-sm ems-btn-warning ems-action-btn">
                                                            <span><i class="fas fa-user-minus" aria-hidden="true"></i> Quitar cartero</span>
                                                            <small>Dejar sin asignacion</small>
                                                        </button>
                                                    </form>
                                                @else
                                                    <button type="button" class="btn btn-sm ems-btn-warning ems-action-btn" disabled title="Este envio ya esta sin cartero asignado">
                                                        <span><i class="fas fa-user-minus" aria-hidden="true"></i> Quitar cartero</span>
                                                        <small>Ya esta sin asignacion</small>
                                                    </button>
                                                @endif
                                            @endif

                                            @if ((in_array($paquete->servicio, ['EMS', 'CONTRATO', 'SOLICITUD'], true) && ($canReturnOriginEncargado || $canReturnDestinationEncargado)) || (in_array($paquete->servicio, ['CERTI', 'ORDI'], true) && $canReturnWindowEncargado))
                                                <div class="ems-action-group-label">Devoluciones</div>
                                            @endif
                                            @if (in_array($paquete->servicio, ['EMS', 'CONTRATO', 'SOLICITUD'], true))
                                                @php($sinFechaRecojo = $paquete->servicio === 'CONTRATO' && blank($paquete->fecha_recojo))
                                                @if ($canReturnOriginEncargado)
                                                    <form method="POST" action="{{ route('paquetes-ems.encargado.devolver-envio') }}" class="ems-action-form" data-confirm-form data-confirm-variant="warning" data-confirm-title="Devolver a origen" data-confirm-message="Este envio volvera a ALMACEN de origen y se registrara el evento con tu usuario." data-requires-contract-weight="{{ $paquete->servicio === 'CONTRATO' && (float) $paquete->peso < 0.001 ? '1' : '0' }}" data-package-code="{{ $paquete->codigo ?: 'SIN CODIGO' }}">
                                                        @csrf
                                                        <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                        <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                        <input type="hidden" name="destino_accion" value="origen">
                                                        <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                        <input type="hidden" name="q" value="{{ $search }}">
                                                        <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                        <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                        <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                        <input type="hidden" name="peso" value="">
                                                        <button type="submit" class="btn btn-sm ems-btn-warning ems-action-btn" @disabled($sinFechaRecojo)>
                                                            <span><i class="fas fa-undo-alt" aria-hidden="true"></i> Devolver a origen</span>
                                                            <small>{{ $sinFechaRecojo ? 'Falta fecha de recojo' : 'Almacén de origen' }}</small>
                                                        </button>
                                                    </form>
                                                @endif
                                                @if ($canReturnDestinationEncargado)
                                                    <form method="POST" action="{{ route('paquetes-ems.encargado.devolver-envio') }}" class="ems-action-form" data-confirm-form data-confirm-variant="info" data-confirm-title="Devolver a destino" data-confirm-message="Este envio volvera a ALMACEN de destino en estado RECIBIDO y se registrara el evento con tu usuario." data-requires-contract-weight="{{ $paquete->servicio === 'CONTRATO' && (float) $paquete->peso < 0.001 ? '1' : '0' }}" data-package-code="{{ $paquete->codigo ?: 'SIN CODIGO' }}">
                                                        @csrf
                                                        <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                        <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                        <input type="hidden" name="destino_accion" value="destino">
                                                        <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                        <input type="hidden" name="q" value="{{ $search }}">
                                                        <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                        <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                        <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                        <input type="hidden" name="peso" value="">
                                                        <button type="submit" class="btn btn-sm ems-btn-info ems-action-btn" @disabled($sinFechaRecojo)>
                                                            <span><i class="fas fa-warehouse" aria-hidden="true"></i> Devolver a destino</span>
                                                            <small>{{ $sinFechaRecojo ? 'Falta fecha de recojo' : 'Almacén de destino' }}</small>
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif

                                            @if (in_array($paquete->servicio, ['CERTI', 'ORDI'], true) && $canReturnWindowEncargado)
                                                <form method="POST" action="{{ route('paquetes-ems.encargado.devolver-envio') }}" class="ems-action-form" data-confirm-form data-confirm-variant="warning" data-confirm-title="Devolver a ventanilla" data-confirm-message="Este envio volvera a VENTANILLA y se registrara el evento con tu usuario.">
                                                    @csrf
                                                    <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                    <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                    <input type="hidden" name="destino_accion" value="ventanilla">
                                                    <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                    <input type="hidden" name="q" value="{{ $search }}">
                                                    <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                    <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                    <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                    <button type="submit" class="btn btn-sm ems-btn-warning ems-action-btn">
                                                        <span><i class="fas fa-store" aria-hidden="true"></i> Devolver a ventanilla</span>
                                                        <small>Retorna a punto de entrega</small>
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($canCancelEncargado)
                                                <form method="POST" action="{{ route('paquetes-ems.encargado.cancelar-envio') }}" class="ems-action-form" data-confirm-form data-confirm-variant="danger" data-confirm-title="Cancelar envio" data-confirm-message="Se marcara este envio como CANCELADO y se registrara el evento con tu usuario.">
                                                    @csrf
                                                    <input type="hidden" name="id" value="{{ $paquete->id }}">
                                                    <input type="hidden" name="servicio" value="{{ $paquete->servicio }}">
                                                    <input type="hidden" name="current_servicio" value="{{ $servicio }}">
                                                    <input type="hidden" name="q" value="{{ $search }}">
                                                    <input type="hidden" name="from" value="{{ $fechaDesde }}">
                                                    <input type="hidden" name="to" value="{{ $fechaHasta }}">
                                                    <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
                                                    <input type="hidden" name="justificacion" value="">
                                                    <button type="submit" class="btn btn-sm ems-btn-danger ems-action-btn">
                                                        <span><i class="fas fa-ban" aria-hidden="true"></i> Cancelar envío</span>
                                                        <small>Requiere una justificación</small>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-5">
                                        No se encontraron paquetes con esos filtros.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-3 d-flex justify-content-end">
                    {{ $paquetes->links() }}
                </div>
            </div>
        </div>
    </div>

    <div class="ems-confirm-modal ems-actions-modal" id="emsActionsModal" aria-hidden="true" hidden>
        <div class="ems-confirm-modal__backdrop" data-actions-close></div>
        <div class="ems-confirm-modal__dialog ems-actions-dialog" role="dialog" aria-modal="true" aria-labelledby="emsActionsTitle" aria-describedby="emsActionsCode">
            <div class="ems-actions-heading">
                <div>
                    <h4 id="emsActionsTitle">Acciones del envío</h4>
                    <p><strong id="emsActionsCode"></strong><span id="emsActionsService"></span></p>
                </div>
                <button type="button" class="ems-actions-close" data-actions-close aria-label="Cerrar acciones">&times;</button>
            </div>
            <div id="emsActionsBody"></div>
        </div>
    </div>

    <div class="ems-confirm-modal" id="emsConfirmModal" aria-hidden="true">
        <div class="ems-confirm-modal__backdrop" data-confirm-close></div>
        <div class="ems-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="emsConfirmTitle">
            <div class="ems-confirm-modal__eyebrow">Confirmacion</div>
            <h4 class="ems-confirm-modal__title" id="emsConfirmTitle">Confirmar accion</h4>
            <p class="ems-confirm-modal__message" id="emsConfirmMessage">Confirma si deseas continuar con esta accion.</p>
            <div class="ems-confirm-modal__field ems-return-weight-field" id="emsReturnWeightField" hidden>
                <div class="ems-return-weight-alert">
                    <strong>Este paquete de contrato no tiene peso.</strong>
                    Ingrese el peso antes de devolverlo a almacen.
                </div>
                <div class="ems-return-weight-code">Codigo: <strong id="emsReturnWeightCode">-</strong></div>
                <label for="emsReturnWeight" class="ems-confirm-modal__label">Peso obligatorio (kg)</label>
                <div class="input-group">
                    <input
                        type="text"
                        id="emsReturnWeight"
                        class="form-control"
                        inputmode="decimal"
                        maxlength="7"
                        placeholder="Ej. 1,000"
                        data-fixed-weight-input
                        data-weight-min="0.001"
                        data-weight-max="150"
                    >
                    <div class="input-group-append">
                        <span class="input-group-text">kg</span>
                    </div>
                </div>
                <small class="ems-confirm-modal__hint" id="emsReturnWeightHint">Permitido: 0,001 a 150,000 kg.</small>
            </div>
            <div class="ems-confirm-modal__field" id="emsCancelJustificationField" hidden>
                <label for="emsCancelJustification" class="ems-confirm-modal__label">Justificacion</label>
                <textarea id="emsCancelJustification" class="form-control ems-confirm-modal__textarea" rows="4" maxlength="1000" placeholder="Escriba por que esta cancelando este envio"></textarea>
                <small class="ems-confirm-modal__hint" id="emsCancelJustificationHint">Este campo es obligatorio para cancelar.</small>
            </div>
            <div class="ems-confirm-modal__actions">
                <button type="button" class="ems-confirm-modal__btn is-secondary" data-confirm-close>Volver</button>
                <button type="button" class="ems-confirm-modal__btn is-primary" id="emsConfirmAccept">Si, continuar</button>
            </div>
        </div>
    </div>

    <div class="ems-confirm-modal" id="emsChangeCarteroModal" aria-hidden="true">
        <div class="ems-confirm-modal__backdrop" data-change-cartero-close></div>
        <form method="POST" action="{{ route('paquetes-ems.encargado.cambiar-cartero') }}" class="ems-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="emsChangeCarteroTitle">
            @csrf
            <input type="hidden" name="id" id="emsChangeCarteroId">
            <input type="hidden" name="servicio" id="emsChangeCarteroServicio">
            <input type="hidden" name="current_servicio" value="{{ $servicio }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="from" value="{{ $fechaDesde }}">
            <input type="hidden" name="to" value="{{ $fechaHasta }}">
            <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
            <div class="ems-confirm-modal__eyebrow">Asignacion</div>
            <h4 class="ems-confirm-modal__title" id="emsChangeCarteroTitle">Cambiar cartero</h4>
            <p class="ems-confirm-modal__message">
                Paquete: <strong id="emsChangeCarteroCodigo">-</strong><br>
                Cartero actual: <span id="emsChangeCarteroActual">Sin cartero asignado</span>
            </p>
            <div class="ems-change-cartero-field">
                <label for="emsChangeCarteroUser">Nuevo cartero</label>
                <select name="user_id" id="emsChangeCarteroUser" class="form-control" required @disabled(collect($carterosDisponibles ?? [])->isEmpty())>
                    <option value="">Seleccione cartero...</option>
                    @foreach (($carterosDisponibles ?? collect()) as $cartero)
                        <option value="{{ $cartero->id }}">
                            {{ $cartero->name }} - {{ $cartero->ciudad ?: 'SIN CIUDAD' }}
                        </option>
                    @endforeach
                </select>
                @if (collect($carterosDisponibles ?? [])->isEmpty())
                    <small>No hay carteros disponibles en tu ciudad.</small>
                @endif
            </div>
            <div class="ems-confirm-modal__actions">
                <button type="button" class="ems-confirm-modal__btn is-secondary" data-change-cartero-close>Volver</button>
                <button type="submit" class="ems-confirm-modal__btn is-primary" @disabled(collect($carterosDisponibles ?? [])->isEmpty())>Cambiar cartero</button>
            </div>
        </form>
    </div>

    <div class="ems-confirm-modal" id="emsChangeImageModal" aria-hidden="true">
        <div class="ems-confirm-modal__backdrop" data-change-image-close></div>
        <form method="POST" action="{{ route('paquetes-ems.encargado.cambiar-imagen') }}" enctype="multipart/form-data" class="ems-confirm-modal__dialog ems-image-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="emsChangeImageTitle">
            @csrf
            <input type="hidden" name="id" id="emsChangeImageId">
            <input type="hidden" name="servicio" id="emsChangeImageServicio">
            <input type="hidden" name="current_servicio" value="{{ $servicio }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="from" value="{{ $fechaDesde }}">
            <input type="hidden" name="to" value="{{ $fechaHasta }}">
            <input type="hidden" name="page" value="{{ $paquetes->currentPage() }}">
            <div class="ems-confirm-modal__eyebrow">Imagen del envio</div>
            <h4 class="ems-confirm-modal__title" id="emsChangeImageTitle">Cambiar imagen</h4>
            <p class="ems-confirm-modal__message">Paquete: <strong id="emsChangeImageCodigo">-</strong></p>
            <div class="ems-image-preview-frame" id="emsCurrentImageFrame" hidden>
                <img src="" alt="Imagen actual del paquete" id="emsCurrentImagePreview">
                <span>Imagen actual</span>
            </div>
            <div class="ems-image-empty" id="emsCurrentImageEmpty" hidden>No hay una imagen guardada para este paquete.</div>
            <div class="ems-confirm-modal__field">
                <label for="emsChangeImageFile" class="ems-confirm-modal__label">Selecciona la nueva imagen</label>
                <input type="file" id="emsChangeImageFile" name="imagen" class="form-control-file" accept="image/*,.heic,.heif" required>
                <small class="ems-image-help">JPG, PNG, WEBP o HEIC. Tamaño máximo: 10 MB.</small>
            </div>
            <div class="ems-image-preview-frame ems-image-preview-frame--new" id="emsNewImageFrame" hidden>
                <img src="" alt="Vista previa de la nueva imagen" id="emsNewImagePreview">
                <span>Imagen seleccionada</span>
            </div>
            <div class="ems-confirm-modal__actions">
                <button type="button" class="ems-confirm-modal__btn is-secondary" data-change-image-close>Cancelar</button>
                <button type="submit" class="ems-confirm-modal__btn is-primary">Guardar imagen</button>
            </div>
        </form>
    </div>

    <div class="ems-confirm-modal" id="emsPrintOptionsModal" aria-hidden="true">
        <div class="ems-confirm-modal__backdrop" data-print-options-close></div>
        <div class="ems-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="emsPrintOptionsTitle">
            <div class="ems-confirm-modal__eyebrow">Reimpresion</div>
            <h4 class="ems-confirm-modal__title" id="emsPrintOptionsTitle">Elegir formato</h4>
            <p class="ems-confirm-modal__message">Elige el formato para reimprimir la boleta EMS.</p>
            <div class="ems-change-cartero-field">
                <label for="emsPrintCopies">Numero de copias</label>
                <select id="emsPrintCopies">
                    @for ($i = 1; $i <= 5; $i++)
                        <option value="{{ $i }}">{{ $i }} {{ $i === 1 ? 'copia' : 'copias' }}</option>
                    @endfor
                </select>
                <small>Maximo 5 copias.</small>
            </div>
            <div class="ems-print-options">
                <a href="#" target="_blank" class="ems-confirm-modal__btn is-secondary" id="emsPrintTermicaLink">
                    Factura termica
                </a>
                <a href="#" target="_blank" class="ems-confirm-modal__btn is-secondary" id="emsPrintCartaLink">
                    Diseno carta
                </a>
            </div>
            <div class="ems-confirm-modal__actions">
                <button type="button" class="ems-confirm-modal__btn is-primary" data-print-options-close>Cerrar</button>
            </div>
        </div>
    </div>
@endsection

@section('css')
    <style>
        .ems-encargado-wrap,
        .ems-encargado-card,
        .ems-encargado-card .card-header,
        .ems-filters-shell,
        .ems-table-shell,
        .pill-id,
        .ems-badge,
        .ems-soft-pill,
        .ems-status-badge,
        .ems-action-btn,
        .ems-filter-chip,
        .ems-floating-alert,
        .ems-change-cartero-field {
            box-sizing: border-box;
        }

        .ems-alert-stack {
            display: grid;
            gap: 14px;
            margin-bottom: 1rem;
        }

        .ems-floating-alert {
            position: relative;
            display: flex;
            align-items: center;
            gap: 14px;
            overflow: hidden;
            padding: 1rem 1.1rem;
            border-radius: 18px;
            border: 1px solid transparent;
            box-shadow: 0 18px 34px rgba(23, 35, 68, 0.14);
            transform-origin: top center;
            animation: emsAlertEnter .45s cubic-bezier(.2, .8, .2, 1);
            backdrop-filter: blur(10px);
        }

        .ems-floating-alert.is-success {
            background: linear-gradient(135deg, rgba(232, 255, 242, 0.96) 0%, rgba(241, 255, 247, 0.98) 100%);
            border-color: rgba(31, 122, 90, 0.22);
        }

        .ems-floating-alert.is-error {
            background: linear-gradient(135deg, rgba(255, 239, 239, 0.97) 0%, rgba(255, 248, 248, 0.98) 100%);
            border-color: rgba(214, 69, 69, 0.24);
        }

        .ems-floating-alert__icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            font-weight: 900;
            flex: 0 0 auto;
        }

        .ems-floating-alert.is-success .ems-floating-alert__icon {
            background: linear-gradient(135deg, #1f7a5a 0%, #2f9d74 100%);
            color: #fff;
            box-shadow: 0 10px 20px rgba(31, 122, 90, 0.24);
        }

        .ems-floating-alert.is-error .ems-floating-alert__icon {
            background: linear-gradient(135deg, #d64545 0%, #ea6a6a 100%);
            color: #fff;
            box-shadow: 0 10px 20px rgba(214, 69, 69, 0.22);
        }

        .ems-floating-alert__content {
            flex: 1 1 auto;
            min-width: 0;
        }

        .ems-floating-alert__title {
            font-size: 0.96rem;
            font-weight: 900;
            color: #183153;
            margin-bottom: 0.18rem;
        }

        .ems-floating-alert__message {
            color: #4f5d74;
            line-height: 1.45;
            word-break: break-word;
        }

        .ems-floating-alert__close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.76);
            color: #43608f;
            font-size: 1.4rem;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform .18s ease, background .18s ease, color .18s ease;
        }

        .ems-floating-alert__close:hover {
            transform: scale(1.06);
            background: rgba(255, 255, 255, 0.96);
            color: #1c3158;
        }

        .ems-floating-alert__progress {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 4px;
            transform-origin: left center;
            animation: emsAlertProgress 5.6s linear forwards;
        }

        .ems-floating-alert.is-success .ems-floating-alert__progress {
            background: linear-gradient(90deg, #1f7a5a 0%, #44c28d 100%);
        }

        .ems-floating-alert.is-error .ems-floating-alert__progress {
            background: linear-gradient(90deg, #d64545 0%, #ff8a8a 100%);
        }

        .ems-floating-alert.is-leaving {
            animation: emsAlertExit .28s ease forwards;
        }

        @keyframes emsAlertEnter {
            0% {
                opacity: 0;
                transform: translateY(-12px) scale(.98);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @keyframes emsAlertExit {
            0% {
                opacity: 1;
                transform: translateY(0) scale(1);
                max-height: 180px;
                margin-bottom: 0;
            }
            100% {
                opacity: 0;
                transform: translateY(-10px) scale(.98);
                max-height: 0;
                margin-bottom: -8px;
                padding-top: 0;
                padding-bottom: 0;
            }
        }

        @keyframes emsAlertProgress {
            0% { transform: scaleX(1); }
            100% { transform: scaleX(0); }
        }

        .ems-encargado-wrap {
            background:
                radial-gradient(circle at top right, rgba(254, 204, 54, 0.18), transparent 24%),
                linear-gradient(180deg, #f8fbff 0%, #eef4ff 100%);
            border: 1px solid #dbe5f5;
            border-radius: 20px;
            padding: 18px;
        }

        .ems-encargado-card {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 20px 40px rgba(28, 45, 94, 0.12);
            overflow: hidden;
        }

        .ems-encargado-card .card-header {
            background: linear-gradient(100deg, #214e95 0%, #395ca8 55%, #4b6bb7 100%);
            color: #fff;
            border-bottom: 0;
            padding: 1.25rem 1.4rem;
        }

        .ems-encargado-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
        }

        .ems-header-kicker {
            display: inline-flex;
            align-items: center;
            padding: 0.22rem 0.62rem;
            margin-bottom: 0.55rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.16);
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .ems-encargado-subtitle {
            margin-top: 6px;
            color: rgba(255, 255, 255, 0.82);
            font-size: 0.95rem;
            max-width: 760px;
        }

        .ems-encargado-total {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: center;
            min-width: 170px;
            padding: 0.8rem 1rem;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.12);
            color: rgba(255, 255, 255, 0.9);
            font-weight: 700;
        }

        .ems-encargado-total strong {
            font-size: 1.65rem;
            line-height: 1;
            margin-top: 0.15rem;
        }

        .ems-filters-shell {
            background: linear-gradient(180deg, #ffffff 0%, #f7faff 100%);
            border: 1px solid #e3ebf8;
            border-radius: 18px;
            padding: 1rem 1rem 0.55rem;
            margin-bottom: 1.15rem;
        }

        .ems-encargado-toolbar {
            align-items: end;
            margin-bottom: 0;
        }

        .ems-filter-label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 700;
            color: #1f2a44;
        }

        .ems-filter-control {
            min-height: 48px;
            border-radius: 14px;
            border: 1px solid #d4ddef;
            box-shadow: none;
        }

        .ems-filter-control:focus {
            border-color: #3f6ec0;
            box-shadow: 0 0 0 0.16rem rgba(63, 110, 192, 0.14);
        }

        .ems-filter-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            width: 100%;
        }

        .ems-filter-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            padding: 0.2rem 0 0.7rem;
        }

        .ems-filter-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.4rem 0.8rem;
            border-radius: 999px;
            background: #eef3ff;
            color: #34508f;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .ems-btn-primary,
        .ems-btn-secondary,
        .ems-btn-danger {
            min-height: 44px;
            border-radius: 14px;
            font-weight: 800;
        }

        .ems-btn-primary {
            background: #FECC36;
            border: 0;
            color: #173b77;
        }

        .ems-btn-primary:hover {
            color: #173b77;
            filter: brightness(.96);
        }

        .ems-btn-secondary {
            background: #fff;
            border: 1px solid rgba(32, 83, 154, 0.22);
            color: #20539A;
        }

        .ems-btn-secondary:hover {
            color: #20539A;
            background: rgba(32, 83, 154, 0.05);
        }

        .ems-btn-warning {
            min-height: auto;
            padding: 0.45rem 0.8rem;
            background: #f0ad4e;
            border: 0;
            color: #fff;
        }

        .ems-btn-warning:hover {
            color: #fff;
            filter: brightness(.96);
        }

        .ems-btn-info {
            min-height: auto;
            padding: 0.45rem 0.8rem;
            background: #2d89ef;
            border: 0;
            color: #fff;
        }

        .ems-btn-info:hover {
            color: #fff;
            filter: brightness(.96);
        }

        .ems-btn-danger {
            min-height: auto;
            padding: 0.45rem 0.8rem;
            background: #d64545;
            border: 0;
            color: #fff;
        }

        .ems-btn-danger:hover {
            color: #fff;
            filter: brightness(.96);
        }

        .ems-table-shell {
            border: 1px solid #e5ebf7;
            border-radius: 18px;
            background: #fff;
            overflow: auto;
        }

        .ems-encargado-table {
            margin: 0;
            min-width: 1120px;
        }

        .ems-encargado-card .table thead th {
            border-top: 0;
            color: #20539A;
            font-size: 0.74rem;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            white-space: nowrap;
            background: #f6f8fc;
            border-bottom: 1px solid #dfe8f5;
            padding: 1rem 0.9rem;
        }

        .ems-encargado-table tbody td {
            padding: 1rem 0.9rem;
            vertical-align: top;
            border-color: #eef2f9;
            background: #fff;
        }

        .ems-encargado-table tbody tr:nth-child(even) td {
            background: #fbfcff;
        }

        .pill-id {
            display: inline-flex;
            align-items: center;
            padding: 0.4rem 0.82rem;
            border-radius: 999px;
            background: rgba(52, 68, 124, 0.1);
            color: #214e95;
            font-weight: 900;
            font-size: 0.86rem;
            line-height: 1.1;
        }

        .ems-code-stack,
        .ems-detail-stack,
        .ems-route-stack,
        .ems-value-stack,
        .ems-tracking-stack {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
        }

        .ems-code-caption,
        .ems-person-meta,
        .ems-date-text {
            color: #6c7a92;
            font-size: 0.82rem;
        }

        .ems-person-name {
            font-weight: 800;
            color: #203253;
            line-height: 1.35;
        }

        .ems-badge-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 0.2rem;
        }

        .ems-badge,
        .ems-soft-pill,
        .ems-status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.38rem 0.75rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 800;
            line-height: 1;
        }

        .ems-soft-pill {
            background: #f2f4f8;
            color: #5c6679;
            max-width: 280px;
        }

        .ems-badge.tipo-ems { background: #dbeafe; color: #1d4ed8; }
        .ems-badge.tipo-contrato { background: #dcfce7; color: #166534; }
        .ems-badge.tipo-certi { background: #fef3c7; color: #92400e; }
        .ems-badge.tipo-ordi { background: #fce7f3; color: #9d174d; }
        .ems-badge.tipo-solicitud { background: #ede9fe; color: #6d28d9; }

        .ems-route-label,
        .ems-value-label {
            display: inline-block;
            min-width: 62px;
            color: #6e7b90;
            font-size: 0.78rem;
            font-weight: 800;
            text-transform: uppercase;
        }

        .ems-status-badge {
            width: fit-content;
            background: #e8edf8;
            color: #28406d;
        }

        .ems-action-stack {
            display: grid;
            gap: 10px;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            min-width: 0;
        }

        .ems-action-form {
            margin: 0;
        }

        .ems-action-btn {
            width: 100%;
            min-height: 0;
            padding: 0.6rem 0.8rem;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
            border-radius: 14px;
        }

        .ems-action-btn small {
            font-size: 0.72rem;
            opacity: 0.9;
        }

        .ems-actions-cell { width: 145px; }
        .ems-actions-trigger {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            min-height: 40px;
            padding: 0.55rem 0.8rem;
            border: 1px solid #d6e1f1;
            border-radius: 10px;
            background: #f4f7fc;
            color: #28569b;
            font-size: 0.84rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .ems-actions-trigger:hover { background: #e9f0fb; border-color: #9eb8dc; }
        .ems-actions-trigger .fa-chevron-right { font-size: 0.65rem; margin-left: 3px; }
        .ems-actions-trigger:focus-visible,
        .ems-actions-close:focus-visible,
        .ems-action-stack .ems-action-btn:focus-visible,
        .ems-weight-editor summary:focus-visible { outline: 3px solid #8cb4ee; outline-offset: 3px; }
        .ems-actions-modal[hidden] { display: none; }
        .ems-actions-modal .ems-actions-dialog {
            width: min(600px, 100%);
            max-height: calc(100dvh - 48px);
            overflow-y: auto;
            background: #fff;
            border-radius: 18px;
        }
        .ems-actions-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .ems-actions-heading h4 { margin: 0 0 7px; font-size: 1.2rem; font-weight: 700; color: #203253; }
        .ems-actions-heading p { margin: 0; display: flex; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 0.85rem; color: #61718b; }
        #emsActionsService { padding: 3px 7px; border-radius: 5px; background: #edf2f8; font-size: 0.7rem; }
        .ems-actions-close { border: 0; border-radius: 8px; background: #f1f4f8; color: #61718b; width: 36px; height: 36px; flex-shrink: 0; font-size: 1.5rem; line-height: 1; }
        .ems-actions-close:hover { background: #e6ecf4; color: #203253; }
        .ems-action-group-label { grid-column: 1 / -1; padding-top: 9px; color: #7b8799; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; }
        .ems-action-group-label:first-child { padding-top: 0; }
        .ems-action-stack .ems-action-btn {
            height: 100%;
            min-height: 64px;
            padding: 11px 12px;
            gap: 5px;
            border: 1px solid #e1e7ef;
            border-radius: 10px;
            background: #fff;
            color: #304563;
            font-size: 0.85rem;
            font-weight: 600;
            text-align: left;
            white-space: normal;
            box-shadow: none;
            filter: none;
        }
        .ems-action-stack .ems-action-btn:hover:not(:disabled) { background: #f5f8fd; border-color: #a9c0e1; color: #244e8b; text-decoration: none; }
        .ems-action-stack .ems-action-btn span { display: flex; align-items: center; gap: 8px; }
        .ems-action-stack .ems-action-btn i { width: 18px; color: #5274a5; text-align: center; }
        .ems-action-stack .ems-action-btn small { color: #728096; opacity: 1; font-weight: 400; padding-left: 26px; }
        .ems-action-stack .ems-action-btn:disabled { opacity: 0.55; cursor: not-allowed; background: #f8fafc; }
        .ems-action-stack form[data-confirm-variant="danger"] { grid-column: 1 / -1; border-top: 1px solid #edf0f5; padding-top: 14px; margin-top: 8px; }
        .ems-action-stack .ems-btn-danger { background: #fff8f8; border-color: #f0dada; color: #af3636; }
        .ems-action-stack .ems-btn-danger i { color: #af3636; }
        .ems-action-stack .ems-btn-danger:hover:not(:disabled) { background: #fff0f0; border-color: #e0aaaa; color: #9f2b2b; }
        .ems-weight-value { white-space: nowrap; font-weight: 600; color: #304563; }
        .ems-weight-editor summary { width: fit-content; color: #5274a5; font-size: 0.76rem; cursor: pointer; list-style: none; }
        .ems-weight-editor summary::-webkit-details-marker { display: none; }
        .ems-weight-editor summary:hover { color: #214e95; text-decoration: underline; }
        .ems-weight-editor summary i { font-size: 0.65rem; margin-right: 3px; }
        .ems-weight-editor[open] .ems-weight-form { margin-top: 10px; }
        @media (max-width: 575px) {
            .ems-confirm-modal.ems-actions-modal { padding: 12px; }
            .ems-actions-modal .ems-actions-dialog { max-height: calc(100dvh - 24px); padding: 1rem; }
            .ems-action-stack { grid-template-columns: 1fr; }
        }

        .ems-weight-form {
            margin-top: 0.35rem;
        }

        .ems-weight-form__row {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .ems-weight-input {
            min-width: 110px;
            height: 38px;
            border-radius: 12px;
            border: 1px solid #d4ddef;
            font-size: 0.84rem;
        }

        .ems-btn-save-weight {
            height: 38px;
            padding: 0.45rem 0.8rem;
            border-radius: 12px;
            border: 0;
            background: #1f7a5a;
            color: #fff;
            font-weight: 800;
            white-space: nowrap;
        }

        .ems-btn-save-weight:hover {
            color: #fff;
            filter: brightness(.96);
        }

        .ems-confirm-modal {
            position: fixed;
            inset: 0;
            z-index: 2100;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            opacity: 0;
            pointer-events: none;
            transition: opacity .22s ease;
        }

        .ems-confirm-modal.is-open {
            opacity: 1;
            pointer-events: auto;
        }

        .ems-confirm-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(8, 15, 31, 0.52);
            backdrop-filter: blur(4px);
        }

        .ems-confirm-modal__dialog {
            position: relative;
            width: min(520px, 100%);
            border-radius: 24px;
            padding: 1.4rem;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
            box-shadow: 0 28px 60px rgba(13, 25, 51, 0.28);
            transform: translateY(18px) scale(.98);
            transition: transform .24s cubic-bezier(.2, .8, .2, 1);
            border: 1px solid rgba(214, 224, 241, 0.92);
        }

        .ems-confirm-modal.is-open .ems-confirm-modal__dialog {
            transform: translateY(0) scale(1);
        }

        .ems-image-modal__dialog {
            width: min(600px, 100%);
            max-height: calc(100vh - 48px);
            overflow-y: auto;
        }

        .ems-image-preview-frame {
            position: relative;
            display: flex;
            min-height: 120px;
            max-height: 360px;
            justify-content: center;
            align-items: center;
            margin-top: 1rem;
            padding: 12px;
            overflow: hidden;
            border: 1px solid #dce5f3;
            border-radius: 16px;
            background: #f2f6fc;
        }

        .ems-image-preview-frame[hidden],
        .ems-image-empty[hidden] {
            display: none;
        }

        .ems-image-preview-frame img {
            display: block;
            max-width: 100%;
            max-height: 330px;
            object-fit: contain;
        }

        .ems-image-preview-frame span {
            position: absolute;
            left: 18px;
            bottom: 16px;
            padding: 4px 9px;
            border-radius: 999px;
            background: rgba(20, 37, 66, .82);
            color: #fff;
            font-size: .72rem;
            font-weight: 800;
        }

        .ems-image-empty {
            margin-top: 1rem;
            padding: 1.25rem;
            border: 1px dashed #c9d5e8;
            border-radius: 14px;
            color: #687892;
            text-align: center;
        }

        .ems-image-help {
            display: block;
            margin-top: .45rem;
            color: #71809a;
        }

        .ems-confirm-modal__eyebrow {
            display: inline-flex;
            align-items: center;
            padding: 0.28rem 0.65rem;
            border-radius: 999px;
            background: #eef4ff;
            color: #33518f;
            font-size: 0.74rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 0.85rem;
        }

        .ems-confirm-modal__title {
            margin: 0 0 0.6rem;
            color: #162b4d;
            font-size: 1.4rem;
            font-weight: 900;
        }

        .ems-confirm-modal__message {
            margin: 0;
            color: #50607c;
            line-height: 1.6;
            font-size: 1rem;
        }

        .ems-confirm-modal__field {
            margin-top: 1rem;
        }

        .ems-confirm-modal__label {
            display: block;
            margin-bottom: 0.4rem;
            color: #162b4d;
            font-weight: 900;
        }

        .ems-return-weight-alert {
            margin-bottom: 0.8rem;
            padding: 0.8rem 0.9rem;
            border: 1px solid #f3cf72;
            border-radius: 12px;
            background: #fff7dc;
            color: #71520c;
        }

        .ems-return-weight-alert strong {
            display: block;
        }

        .ems-return-weight-code {
            margin-bottom: 0.65rem;
            color: #38507e;
        }

        .ems-return-weight-field .form-control {
            min-height: 44px;
            border-radius: 12px 0 0 12px;
            font-weight: 800;
        }

        .ems-return-weight-field .input-group-text {
            border-radius: 0 12px 12px 0;
            font-weight: 800;
        }

        .ems-confirm-modal__textarea {
            min-height: 108px;
            resize: vertical;
            border-radius: 14px;
            border-color: #d8e2f1;
        }

        .ems-confirm-modal__textarea.is-invalid {
            border-color: #d64545;
            box-shadow: 0 0 0 0.16rem rgba(214, 69, 69, 0.14);
        }

        .ems-confirm-modal__hint {
            display: block;
            margin-top: 0.45rem;
            color: #6a7790;
            font-size: 0.86rem;
        }

        .ems-confirm-modal__hint.is-error {
            color: #c83939;
            font-weight: 800;
        }

        .ems-confirm-modal__actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 1.3rem;
        }

        .ems-confirm-modal__btn {
            min-width: 132px;
            min-height: 46px;
            padding: 0.7rem 1rem;
            border: 0;
            border-radius: 14px;
            font-weight: 900;
            transition: transform .16s ease, filter .16s ease, background .16s ease;
        }

        .ems-confirm-modal__btn:hover {
            transform: translateY(-1px);
            filter: brightness(.98);
        }

        .ems-confirm-modal__btn.is-secondary {
            background: #eef2f8;
            color: #38507e;
        }

        .ems-confirm-modal__btn.is-primary {
            background: linear-gradient(135deg, #214e95 0%, #3468c4 100%);
            color: #fff;
        }

        .ems-confirm-modal__btn.is-primary.variant-danger {
            background: linear-gradient(135deg, #c83939 0%, #e25757 100%);
        }

        .ems-confirm-modal__btn.is-primary.variant-warning {
            background: linear-gradient(135deg, #d9901b 0%, #f0ad4e 100%);
        }

        .ems-confirm-modal__btn.is-primary.variant-info {
            background: linear-gradient(135deg, #256fd1 0%, #41a0ff 100%);
        }

        .ems-btn-print {
            background: linear-gradient(135deg, #334a68 0%, #506b8f 100%);
            color: #fff;
        }

        .ems-btn-print:hover {
            color: #fff;
            filter: brightness(.98);
        }

        .ems-print-options {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 1.1rem;
        }

        .ems-change-cartero-field {
            margin: 1rem 0 1.1rem;
        }

        .ems-change-cartero-field label {
            display: block;
            margin-bottom: 0.35rem;
            color: #1f2a44;
            font-weight: 800;
        }

        .ems-change-cartero-field .form-control {
            min-height: 44px;
            border-radius: 12px;
            border: 1px solid #d4ddef;
        }

        .ems-change-cartero-field small {
            display: block;
            margin-top: 0.45rem;
            color: #b91c1c;
            font-weight: 700;
        }

        @media (max-width: 991.98px) {
            .ems-encargado-total {
                align-items: flex-start;
            }

            .ems-filter-actions {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 767.98px) {
            .ems-encargado-wrap {
                padding: 10px;
                border-radius: 16px;
            }

            .ems-encargado-card .card-header,
            .ems-filters-shell {
                padding: 1rem;
            }

            .ems-encargado-subtitle {
                font-size: 0.88rem;
            }

            .ems-filter-summary {
                gap: 8px;
            }
        }
    </style>
@endsection

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const alerts = Array.from(document.querySelectorAll('[data-alert-card]'));
            const actionsModal = document.getElementById('emsActionsModal');
            const actionsBody = document.getElementById('emsActionsBody');
            let actionsSource = null;
            let actionsTrigger = null;
            let previousBodyOverflow = '';
            const confirmModal = document.getElementById('emsConfirmModal');
            const confirmTitle = document.getElementById('emsConfirmTitle');
            const confirmMessage = document.getElementById('emsConfirmMessage');
            const confirmAccept = document.getElementById('emsConfirmAccept');
            const confirmCloseButtons = Array.from(document.querySelectorAll('[data-confirm-close]'));
            const confirmForms = Array.from(document.querySelectorAll('[data-confirm-form]'));
            const cancelJustificationField = document.getElementById('emsCancelJustificationField');
            const cancelJustificationInput = document.getElementById('emsCancelJustification');
            const cancelJustificationHint = document.getElementById('emsCancelJustificationHint');
            const returnWeightField = document.getElementById('emsReturnWeightField');
            const returnWeightInput = document.getElementById('emsReturnWeight');
            const returnWeightCode = document.getElementById('emsReturnWeightCode');
            const returnWeightHint = document.getElementById('emsReturnWeightHint');
            const changeCarteroModal = document.getElementById('emsChangeCarteroModal');
            const changeCarteroButtons = Array.from(document.querySelectorAll('[data-change-cartero]'));
            const changeCarteroCloseButtons = Array.from(document.querySelectorAll('[data-change-cartero-close]'));
            const changeCarteroId = document.getElementById('emsChangeCarteroId');
            const changeCarteroServicio = document.getElementById('emsChangeCarteroServicio');
            const changeCarteroCodigo = document.getElementById('emsChangeCarteroCodigo');
            const changeCarteroActual = document.getElementById('emsChangeCarteroActual');
            const changeCarteroUser = document.getElementById('emsChangeCarteroUser');
            const changeImageModal = document.getElementById('emsChangeImageModal');
            const changeImageButtons = Array.from(document.querySelectorAll('[data-change-image]'));
            const changeImageCloseButtons = Array.from(document.querySelectorAll('[data-change-image-close]'));
            const changeImageId = document.getElementById('emsChangeImageId');
            const changeImageServicio = document.getElementById('emsChangeImageServicio');
            const changeImageCodigo = document.getElementById('emsChangeImageCodigo');
            const changeImageFile = document.getElementById('emsChangeImageFile');
            const currentImageFrame = document.getElementById('emsCurrentImageFrame');
            const currentImageEmpty = document.getElementById('emsCurrentImageEmpty');
            const currentImagePreview = document.getElementById('emsCurrentImagePreview');
            const newImageFrame = document.getElementById('emsNewImageFrame');
            const newImagePreview = document.getElementById('emsNewImagePreview');
            const printOptionsModal = document.getElementById('emsPrintOptionsModal');
            const printTermicaLink = document.getElementById('emsPrintTermicaLink');
            const printCartaLink = document.getElementById('emsPrintCartaLink');
            const printCopiesSelect = document.getElementById('emsPrintCopies');
            const printOptionsCloseButtons = Array.from(document.querySelectorAll('[data-print-options-close]'));
            let pendingForm = null;
            let newImagePreviewUrl = null;

            function closeActionsModal(restoreFocus = true) {
                if (actionsModal.hidden) return;
                const stack = actionsBody.querySelector('.ems-action-stack');
                if (stack && actionsSource) actionsSource.appendChild(stack);
                actionsModal.classList.remove('is-open');
                actionsModal.hidden = true;
                actionsModal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = previousBodyOverflow;
                if (actionsTrigger) {
                    actionsTrigger.setAttribute('aria-expanded', 'false');
                    if (restoreFocus) actionsTrigger.focus();
                }
                actionsSource = null;
            }

            document.querySelectorAll('[data-open-actions]').forEach(function (button) {
                button.addEventListener('click', function () {
                    closeActionsModal(false);
                    const source = document.getElementById(button.dataset.actionsSource);
                    const stack = source?.querySelector('.ems-action-stack');
                    if (!stack) return;
                    actionsSource = source;
                    actionsTrigger = button;
                    document.getElementById('emsActionsCode').textContent = button.dataset.codigo;
                    document.getElementById('emsActionsService').textContent = button.dataset.servicio;
                    // Move the original controls so their forms and listeners stay attached.
                    actionsBody.appendChild(stack);
                    previousBodyOverflow = document.body.style.overflow;
                    document.body.style.overflow = 'hidden';
                    actionsModal.hidden = false;
                    actionsModal.classList.add('is-open');
                    actionsModal.setAttribute('aria-hidden', 'false');
                    button.setAttribute('aria-expanded', 'true');
                    actionsModal.querySelector('button[data-actions-close]').focus();
                });
            });

            actionsModal.querySelectorAll('[data-actions-close]').forEach(function (button) {
                button.addEventListener('click', function () { closeActionsModal(); });
            });
            actionsBody.addEventListener('click', function (event) {
                if (event.target.closest('a[href]')) closeActionsModal();
            });
            actionsModal.addEventListener('keydown', function (event) {
                if (event.key !== 'Tab') return;
                const focusable = Array.from(actionsModal.querySelectorAll('button:not(:disabled), a[href], input:not([type="hidden"]):not(:disabled)'));
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });

            function closeAlert(card) {
                if (!card || card.classList.contains('is-leaving')) {
                    return;
                }

                card.classList.add('is-leaving');
                window.setTimeout(function () {
                    card.remove();
                }, 280);
            }

            alerts.forEach(function (card) {
                const closeButton = card.querySelector('[data-alert-close]');
                if (closeButton) {
                    closeButton.addEventListener('click', function () {
                        closeAlert(card);
                    });
                }

                window.setTimeout(function () {
                    closeAlert(card);
                }, 5600);
            });

            function closeConfirmModal() {
                if (!confirmModal) {
                    return;
                }

                confirmModal.classList.remove('is-open');
                confirmModal.setAttribute('aria-hidden', 'true');
                pendingForm = null;
                confirmAccept.classList.remove('variant-danger', 'variant-warning', 'variant-info');
                if (cancelJustificationField) {
                    cancelJustificationField.hidden = true;
                }
                if (cancelJustificationInput) {
                    cancelJustificationInput.value = '';
                    cancelJustificationInput.classList.remove('is-invalid');
                }
                if (cancelJustificationHint) {
                    cancelJustificationHint.textContent = 'Este campo es obligatorio para cancelar.';
                    cancelJustificationHint.classList.remove('is-error');
                }
                if (returnWeightField) {
                    returnWeightField.hidden = true;
                }
                if (returnWeightInput) {
                    returnWeightInput.value = '';
                    returnWeightInput.classList.remove('is-invalid');
                    returnWeightInput.setCustomValidity('');
                }
                if (returnWeightHint) {
                    returnWeightHint.textContent = 'Permitido: 0,001 a 150,000 kg.';
                    returnWeightHint.classList.remove('is-error');
                }
            }

            function parseReturnWeight(value) {
                const raw = String(value || '').trim().replace(/\s+/g, '');
                if (raw === '') {
                    return null;
                }

                const normalized = raw.includes(',')
                    ? raw.replace(/\./g, '').replace(',', '.')
                    : raw;
                const numeric = Number(normalized);

                return Number.isFinite(numeric) ? Math.round(numeric * 1000) / 1000 : null;
            }

            function openConfirmModal(form) {
                if (!confirmModal || !form) {
                    return;
                }

                closeActionsModal(false);

                pendingForm = form;
                confirmTitle.textContent = form.getAttribute('data-confirm-title') || 'Confirmar accion';
                confirmMessage.textContent = form.getAttribute('data-confirm-message') || 'Confirma si deseas continuar.';
                confirmAccept.classList.remove('variant-danger', 'variant-warning', 'variant-info');

                const variant = form.getAttribute('data-confirm-variant');
                if (variant) {
                    confirmAccept.classList.add('variant-' + variant);
                }

                const requiresJustification = form.querySelector('input[name="justificacion"]') !== null;
                if (cancelJustificationField) {
                    cancelJustificationField.hidden = !requiresJustification;
                }
                if (requiresJustification && cancelJustificationInput) {
                    cancelJustificationInput.value = '';
                    cancelJustificationInput.classList.remove('is-invalid');
                    window.setTimeout(function () {
                        cancelJustificationInput.focus();
                    }, 80);
                }

                const requiresContractWeight = form.getAttribute('data-requires-contract-weight') === '1';
                if (returnWeightField) {
                    returnWeightField.hidden = !requiresContractWeight;
                }
                if (returnWeightCode) {
                    returnWeightCode.textContent = form.getAttribute('data-package-code') || 'SIN CODIGO';
                }
                if (returnWeightInput) {
                    returnWeightInput.value = '';
                    returnWeightInput.classList.remove('is-invalid');
                    returnWeightInput.setCustomValidity('');
                }
                if (requiresContractWeight && returnWeightInput) {
                    window.setTimeout(function () {
                        returnWeightInput.focus();
                    }, 80);
                }

                confirmModal.classList.add('is-open');
                confirmModal.setAttribute('aria-hidden', 'false');
                if (!requiresJustification && !requiresContractWeight) confirmAccept.focus();
            }

            confirmForms.forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    openConfirmModal(form);
                });
            });

            confirmCloseButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    closeConfirmModal();
                });
            });

            if (confirmAccept) {
                confirmAccept.addEventListener('click', function () {
                    if (!pendingForm) {
                        closeConfirmModal();
                        return;
                    }

                    const targetForm = pendingForm;
                    const targetJustification = targetForm.querySelector('input[name="justificacion"]');
                    if (targetJustification) {
                        const justification = (cancelJustificationInput?.value || '').trim();
                        if (justification === '') {
                            if (cancelJustificationInput) {
                                cancelJustificationInput.classList.add('is-invalid');
                                cancelJustificationInput.focus();
                            }
                            if (cancelJustificationHint) {
                                cancelJustificationHint.textContent = 'Ingrese una justificacion antes de cancelar.';
                                cancelJustificationHint.classList.add('is-error');
                            }
                            return;
                        }

                        targetJustification.value = justification;
                    }

                    const targetWeight = targetForm.querySelector('input[name="peso"]');
                    const requiresContractWeight = targetForm.getAttribute('data-requires-contract-weight') === '1';
                    if (requiresContractWeight) {
                        const weight = parseReturnWeight(returnWeightInput?.value);
                        if (weight === null || weight < 0.001 || weight > 150) {
                            if (returnWeightInput) {
                                returnWeightInput.classList.add('is-invalid');
                                returnWeightInput.setCustomValidity('Ingrese un peso entre 0,001 y 150,000 kg.');
                                returnWeightInput.focus();
                                returnWeightInput.reportValidity();
                            }
                            if (returnWeightHint) {
                                returnWeightHint.textContent = 'El peso es obligatorio y debe estar entre 0,001 y 150,000 kg.';
                                returnWeightHint.classList.add('is-error');
                            }
                            return;
                        }

                        if (targetWeight) {
                            targetWeight.value = weight.toFixed(3);
                        }
                    }
                    closeConfirmModal();
                    targetForm.submit();
                });
            }

            function closePrintOptionsModal() {
                if (!printOptionsModal) {
                    return;
                }

                printOptionsModal.classList.remove('is-open');
                printOptionsModal.setAttribute('aria-hidden', 'true');
            }

            document.addEventListener('click', function (event) {
                const button = event.target.closest('.js-ems-print-options');

                if (!button) {
                    return;
                }

                event.preventDefault();

                const termicaUrl = button.dataset.termica || '#';
                closeActionsModal(false);
                const cartaUrl = button.dataset.carta || '#';
                const updatePrintLinks = function () {
                    const copies = Math.max(1, Math.min(5, Number.parseInt(printCopiesSelect?.value || '1', 10) || 1));
                    const addCopies = function (url) {
                        if (url === '#') return url;
                        const separator = url.includes('?') ? '&' : '?';
                        return `${url}${separator}copias=${copies}`;
                    };

                    if (printTermicaLink) printTermicaLink.href = addCopies(termicaUrl);
                    if (printCartaLink) printCartaLink.href = addCopies(cartaUrl);
                };

                if (printCopiesSelect) {
                    printCopiesSelect.value = '1';
                    printCopiesSelect.onchange = updatePrintLinks;
                }
                updatePrintLinks();

                if (printOptionsModal) {
                    printOptionsModal.classList.add('is-open');
                    printOptionsModal.setAttribute('aria-hidden', 'false');
                    printTermicaLink?.focus();
                }
            });

            printOptionsCloseButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    closePrintOptionsModal();
                });
            });

            function closeChangeCarteroModal() {
                if (!changeCarteroModal) {
                    return;
                }

                changeCarteroModal.classList.remove('is-open');
                changeCarteroModal.setAttribute('aria-hidden', 'true');
            }

            function openChangeCarteroModal(button) {
                if (!changeCarteroModal || !button) {
                    return;
                }

                closeActionsModal(false);

                if (changeCarteroId) {
                    changeCarteroId.value = button.getAttribute('data-id') || '';
                }

                if (changeCarteroServicio) {
                    changeCarteroServicio.value = button.getAttribute('data-servicio') || '';
                }

                if (changeCarteroCodigo) {
                    changeCarteroCodigo.textContent = button.getAttribute('data-codigo') || '-';
                }

                if (changeCarteroActual) {
                    changeCarteroActual.textContent = button.getAttribute('data-cartero') || 'Sin cartero asignado';
                }

                if (changeCarteroUser) {
                    const currentCarteroId = String(button.getAttribute('data-cartero-id') || '');
                    changeCarteroUser.value = '';
                    Array.from(changeCarteroUser.options).forEach(function (option) {
                        option.disabled = option.value !== '' && option.value === currentCarteroId;
                    });
                }

                changeCarteroModal.classList.add('is-open');
                changeCarteroModal.setAttribute('aria-hidden', 'false');
                changeCarteroUser?.focus();
            }

            changeCarteroButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    openChangeCarteroModal(button);
                });
            });

            changeCarteroCloseButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    closeChangeCarteroModal();
                });
            });

            function clearNewImagePreview() {
                if (newImagePreviewUrl) {
                    URL.revokeObjectURL(newImagePreviewUrl);
                    newImagePreviewUrl = null;
                }
                if (newImagePreview) {
                    newImagePreview.removeAttribute('src');
                }
                if (newImageFrame) {
                    newImageFrame.hidden = true;
                }
            }

            function closeChangeImageModal() {
                if (!changeImageModal) {
                    return;
                }

                changeImageModal.classList.remove('is-open');
                changeImageModal.setAttribute('aria-hidden', 'true');
                clearNewImagePreview();
                if (changeImageFile) {
                    changeImageFile.value = '';
                }
                if (currentImagePreview) {
                    currentImagePreview.removeAttribute('src');
                }
                if (currentImageFrame) {
                    currentImageFrame.hidden = true;
                }
                if (currentImageEmpty) {
                    currentImageEmpty.hidden = true;
                }
            }

            function openChangeImageModal(button) {
                if (!changeImageModal || !button) {
                    return;
                }

                closeActionsModal(false);

                if (changeImageId) {
                    changeImageId.value = button.getAttribute('data-id') || '';
                }
                if (changeImageServicio) {
                    changeImageServicio.value = button.getAttribute('data-servicio') || '';
                }
                if (changeImageCodigo) {
                    changeImageCodigo.textContent = button.getAttribute('data-codigo') || '-';
                }

                clearNewImagePreview();
                if (changeImageFile) {
                    changeImageFile.value = '';
                }

                const hasImage = button.getAttribute('data-has-image') === '1';
                const imageUrl = button.getAttribute('data-image-url') || '';
                if (currentImagePreview && currentImageFrame && currentImageEmpty) {
                    currentImageFrame.hidden = !hasImage;
                    currentImageEmpty.hidden = hasImage;
                    currentImagePreview.onerror = function () {
                        currentImageFrame.hidden = true;
                        currentImageEmpty.hidden = false;
                    };
                    currentImagePreview.onload = function () {
                        currentImageFrame.hidden = false;
                        currentImageEmpty.hidden = true;
                    };
                    if (hasImage) {
                        currentImagePreview.src = imageUrl + (imageUrl.includes('?') ? '&' : '?') + 'v=' + Date.now();
                    } else {
                        currentImagePreview.removeAttribute('src');
                    }
                }

                changeImageModal.classList.add('is-open');
                changeImageModal.setAttribute('aria-hidden', 'false');
                changeImageFile?.focus();
            }

            changeImageButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    openChangeImageModal(button);
                });
            });

            changeImageCloseButtons.forEach(function (button) {
                button.addEventListener('click', closeChangeImageModal);
            });

            if (changeImageFile) {
                changeImageFile.addEventListener('change', function () {
                    clearNewImagePreview();
                    const file = changeImageFile.files && changeImageFile.files[0];
                    if (!file || !newImageFrame || !newImagePreview) {
                        return;
                    }

                    newImagePreviewUrl = URL.createObjectURL(file);
                    newImagePreview.onload = function () {
                        newImageFrame.hidden = false;
                    };
                    newImagePreview.onerror = function () {
                        newImageFrame.hidden = true;
                    };
                    newImagePreview.src = newImagePreviewUrl;
                });
            }

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !actionsModal.hidden) {
                    closeActionsModal();
                    return;
                }
                if (event.key === 'Escape' && confirmModal && confirmModal.classList.contains('is-open')) {
                    closeConfirmModal();
                }

                if (event.key === 'Escape' && changeCarteroModal && changeCarteroModal.classList.contains('is-open')) {
                    closeChangeCarteroModal();
                }

                if (event.key === 'Escape' && changeImageModal && changeImageModal.classList.contains('is-open')) {
                    closeChangeImageModal();
                }
            });
        });
    </script>

    @php($fixedWeightJsVersion = file_exists(public_path('js/fixed-weight-input.js')) ? filemtime(public_path('js/fixed-weight-input.js')) : time())
    <script src="{{ asset('js/fixed-weight-input.js') }}?v={{ $fixedWeightJsVersion }}" defer></script>
@endsection
