@extends('adminlte::page')

@section('title', ($pageContext['page_title'] ?? 'Mis ventas'))

@section('content')
    @php
        $pageContext = array_merge([
            'page_title' => 'Mis ventas',
            'panel_title' => 'Historial de ventas',
            'panel_subtitle' => 'Detalle de emisiones registradas para tu cuenta.',
            'filter_route' => 'mis-ventas.index',
            'export_route' => 'mis-ventas.export.pdf',
            'show_cashier_column' => false,
            'scope' => 'own',
        ], $pageContext ?? []);
        $facturacionFeedback = session('facturacion_feedback');
        $cajaEstado = strtoupper(trim((string) data_get($cajaContext ?? [], 'estado', 'SIN_APERTURA')));
        $isCajaAbierta = in_array($cajaEstado, ['ABIERTA', 'ABIERTO'], true);
        $cajaMensaje = trim((string) data_get($cajaContext ?? [], 'mensaje', ''));
        $baseFilterParams = [
            'q' => $filters['q'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'per_page' => $filters['per_page'],
        ];
        $canViewBranchVentas = auth()->user()?->can('ventas-sucursal.export.pdf') || auth()->user()?->can('ventas-sucursal.index');
        $routeScope = (string) ($pageContext['route_scope'] ?? 'own');
        $isBranchScope = ($pageContext['scope'] ?? 'own') === 'branch';
        $ownViewParams = array_merge(request()->query(), ['scope' => 'own']);
        $branchViewParams = array_merge(request()->query(), ['scope' => 'branch']);
        $isServiceReferenceCode = static function (?string $reference): bool {
            $reference = strtoupper(trim((string) $reference));

            return $reference !== ''
                && (str_starts_with($reference, 'SRVE-')
                    || str_starts_with($reference, 'SERV-')
                    || str_starts_with($reference, 'SERVICIO-'));
        };
        $isPackageCartItem = static function ($item) use ($isServiceReferenceCode): bool {
            $references = collect([
                trim((string) data_get($item, 'codigo_paquete', '')),
                trim((string) data_get($item, 'resumen_origen.codigo_paquete', '')),
                trim((string) data_get($item, 'codigo', '')),
                trim((string) data_get($item, 'codigo_item', '')),
                trim((string) data_get($item, 'resumen_origen.codigo', '')),
                trim((string) data_get($item, 'resumen_origen.codigo_item', '')),
            ])->filter();

            if ($references->isEmpty()) {
                return false;
            }

            $originHints = strtoupper(trim(implode(' ', array_filter([
                (string) data_get($item, 'origen_tipo', ''),
                (string) data_get($item, 'titulo', ''),
                (string) data_get($item, 'nombre_servicio', ''),
                (string) data_get($item, 'resumen_origen.descripcion_servicio', ''),
                (string) data_get($item, 'resumen_origen.servicio_nombre', ''),
            ]))));

            $hasPackageReference = $references->contains(
                fn ($reference) => ! $isServiceReferenceCode($reference)
            );

            return $hasPackageReference
                && ! str_contains($originHints, 'SERVICIO')
                && ! str_contains($originHints, 'ADMISION')
                && ! str_contains($originHints, 'EXTRA');
        };
        $firstVisible = $carts->total() > 0 ? (($carts->currentPage() - 1) * $carts->perPage()) + 1 : 0;
        $lastVisible = $carts->total() > 0 ? min($carts->currentPage() * $carts->perPage(), $carts->total()) : 0;

        $summaryCards = [
            [
                'label' => 'Total ventas',
                'value' => \App\Support\BolivianNumber::format($summary['totalVentas'] ?? 0),
                'meta' => 'Ventas emitidas del rango seleccionado',
                'params' => array_merge($baseFilterParams, ['estado' => 'emitido', 'estado_emision' => 'all']),
                'active' => $filters['estado'] === 'emitido' && $filters['estado_emision'] === 'all',
                'accent' => false,
            ],
            [
                'label' => 'Efectivo',
                'value' => \App\Support\BolivianNumber::format($summary['efectivoCount'] ?? 0),
                'meta' => 'Bs ' . \App\Support\BolivianNumber::format((float) ($summary['montoEfectivo'] ?? 0), 2),
                'params' => $baseFilterParams,
                'active' => false,
                'accent' => false,
            ],
            [
                'label' => 'Pago QR',
                'value' => \App\Support\BolivianNumber::format($summary['qrPagados'] ?? 0),
                'meta' => 'Bs ' . \App\Support\BolivianNumber::format((float) ($summary['montoQr'] ?? 0), 2),
                'params' => $baseFilterParams,
                'active' => false,
                'accent' => false,
            ],
            [
                'label' => 'Tarjeta NFC',
                'value' => \App\Support\BolivianNumber::format($summary['tarjetaPagados'] ?? 0),
                'meta' => 'Bs ' . \App\Support\BolivianNumber::format((float) ($summary['montoTarjeta'] ?? 0), 2),
                'params' => $baseFilterParams,
                'active' => false,
                'accent' => false,
            ],
            [
                'label' => 'Pendientes',
                'value' => \App\Support\BolivianNumber::format($summary['pendientesOperativas'] ?? 0),
                'meta' => 'QR pendientes: ' . \App\Support\BolivianNumber::format($summary['qrPendientes'] ?? 0)
                    . ' | QR no facturados: ' . \App\Support\BolivianNumber::format($summary['qrNoFacturados'] ?? 0)
                    . ' | Tarjeta pendiente: ' . \App\Support\BolivianNumber::format($summary['tarjetaPendientes'] ?? 0)
                    . ' | Tarjeta no facturada: ' . \App\Support\BolivianNumber::format($summary['tarjetaNoFacturados'] ?? 0)
                    . ' | Ventas pendientes: ' . \App\Support\BolivianNumber::format($summary['pendientes'] ?? 0),
                'params' => $baseFilterParams,
                'active' => false,
                'accent' => false,
            ],
            [
                'label' => 'Anuladas',
                'value' => \App\Support\BolivianNumber::format($summary['anuladas'] ?? 0),
                'meta' => 'Bs ' . \App\Support\BolivianNumber::format((float) ($summary['montoAnulado'] ?? 0), 2),
                'params' => array_merge($baseFilterParams, ['estado' => 'all', 'estado_emision' => 'ANULADA']),
                'active' => $filters['estado'] === 'all' && $filters['estado_emision'] === 'ANULADA',
                'accent' => false,
            ],
            [
                'label' => 'Total en caja',
                'value' => 'Bs ' . \App\Support\BolivianNumber::format($summary['montoTotal'], 2),
                'meta' => 'Suma solo ventas en efectivo',
                'params' => array_merge($baseFilterParams, ['estado' => 'emitido', 'estado_emision' => 'all']),
                'active' => $filters['estado'] === 'emitido' && $filters['estado_emision'] === 'all',
                'accent' => true,
            ],
        ];
    @endphp

    <div class="ventas-page">
    @if (is_array($facturacionFeedback) && in_array((string) ($facturacionFeedback['action'] ?? ''), ['caja_abrir', 'caja_cerrar'], true))
        <div class="alert ventas-feedback-alert ventas-feedback-alert--{{ $facturacionFeedback['type'] ?? 'info' }}">
            <strong>{{ $facturacionFeedback['title'] ?? 'Caja diaria' }}</strong>
            <div>{{ $facturacionFeedback['message'] ?? '' }}</div>
            @if (!empty($facturacionFeedback['detail']))
                <small>{{ $facturacionFeedback['detail'] }}</small>
            @endif
        </div>
    @endif


    <div class="ventas-caja-card">
        <div class="ventas-caja-card__left">
            <div class="ventas-caja-card__label">Caja diaria</div>
            <div class="ventas-caja-card__state">
                Estado:
                <span class="ventas-caja-badge {{ $isCajaAbierta ? 'is-open' : 'is-closed' }}">
                    {{ $isCajaAbierta ? 'Caja abierta' : 'Sin apertura' }}
                </span>
            </div>
            <div class="ventas-caja-card__hint">
                {{ $cajaMensaje !== '' ? $cajaMensaje : ($isCajaAbierta ? 'Cierra caja al finalizar tu jornada.' : 'Abre caja para habilitar emision en facturacion.') }}
            </div>
        </div>
        <div class="ventas-caja-card__right">
            @if($isCajaAbierta)
                <form
                    method="POST"
                    action="{{ route('facturacion.cart.caja.cerrar') }}"
                    class="ventas-caja-confirm-form"
                    data-confirm-title="Cerrar caja"
                    data-confirm-message="Se cerrara la caja diaria de esta sesion."
                    data-confirm-detail="Asegurate de haber terminado tus operaciones antes de continuar."
                    data-confirm-cta="Si, cerrar caja"
                    data-processing-title="Cerrando caja"
                    data-processing-text="Estamos cerrando la caja diaria, espera un momento..."
                    data-requires-close-amount="true"
                    data-close-amount-suggested="{{ number_format((float) ($summary['montoTotal'] ?? 0), 2, '.', '') }}"
                >
                    @csrf
                    <input type="hidden" name="monto_cierre_declarado" value="{{ number_format((float) ($summary['montoTotal'] ?? 0), 2, '.', '') }}" data-caja-close-amount-hidden>
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="fas fa-door-closed mr-1"></i> Cerrar caja
                    </button>
                </form>
            @else
                <form
                    method="POST"
                    action="{{ route('facturacion.cart.caja.abrir') }}"
                    class="ventas-caja-confirm-form"
                    data-confirm-title="Abrir caja"
                    data-confirm-message="Se abrira una nueva caja diaria para esta sesion."
                    data-confirm-detail="Despues de abrirla ya podras emitir y consultar facturas."
                    data-confirm-cta="Si, abrir caja"
                    data-processing-title="Abriendo caja"
                    data-processing-text="Estamos preparando la caja diaria, espera un momento..."
                >
                    @csrf
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="fas fa-lock-open mr-1"></i> Abrir caja
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="card ventas-panel mb-4">
        <div class="card-header ventas-panel__header">
            <div>
                <strong>Filtros de consulta</strong>
                <div class="text-muted small">Ajusta criterios para encontrar ventas por codigo, cliente, fecha o estado.</div>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route($pageContext['filter_route']) }}" id="ventasFiltersForm">
                @if($isBranchScope && !empty($filters['cashier_filter_applied']))
                    <input type="hidden" name="cashier_filter_applied" value="1">
                    @foreach(($filters['cashier_ids'] ?? []) as $cashierId)
                        <input type="hidden" name="cashier_ids[]" value="{{ $cashierId }}">
                    @endforeach
                @endif
                <div class="row">
                    <div class="col-xl-4 col-lg-6 mb-3">
                        <label class="ventas-label">Buscar</label>
                        <input type="text" class="form-control ventas-control" name="q" value="{{ $filters['q'] }}" placeholder="Codigo, seguimiento, cliente o mensaje" data-auto-submit="search">
                    </div>
                    <div class="col-xl-2 col-lg-3 col-md-4 mb-3">
                        <label class="ventas-label">Estado</label>
                        <select class="form-control ventas-control" name="estado" data-auto-submit="change">
                            <option value="all" {{ $filters['estado'] === 'all' ? 'selected' : '' }}>Todos</option>
                            <option value="emitido" {{ $filters['estado'] === 'emitido' ? 'selected' : '' }}>Emitido</option>
                            <option value="pendiente_pago" {{ $filters['estado'] === 'pendiente_pago' ? 'selected' : '' }}>Pendiente de cobro</option>
                        </select>
                    </div>
                    <div class="col-xl-2 col-lg-3 col-md-4 mb-3">
                        <label class="ventas-label">Estado emision</label>
                        <select class="form-control ventas-control" name="estado_emision" data-auto-submit="change">
                            <option value="all" {{ $filters['estado_emision'] === 'all' ? 'selected' : '' }}>Todos</option>
                            <option value="FACTURADA" {{ $filters['estado_emision'] === 'FACTURADA' ? 'selected' : '' }}>Facturada</option>
                            <option value="PENDIENTE" {{ $filters['estado_emision'] === 'PENDIENTE' ? 'selected' : '' }}>Pendiente</option>
                            <option value="RECHAZADA" {{ $filters['estado_emision'] === 'RECHAZADA' ? 'selected' : '' }}>Rechazada</option>
                            <option value="ANULADA" {{ $filters['estado_emision'] === 'ANULADA' ? 'selected' : '' }}>Anulada</option>
                            <option value="PENDIENTE_ANULACION" {{ $filters['estado_emision'] === 'PENDIENTE_ANULACION' ? 'selected' : '' }}>Pendiente anulacion</option>
                            <option value="ANULACION_OBSERVADA" {{ $filters['estado_emision'] === 'ANULACION_OBSERVADA' ? 'selected' : '' }}>Anulacion observada</option>
                            <option value="NO_APLICA" {{ $filters['estado_emision'] === 'NO_APLICA' ? 'selected' : '' }}>No aplica</option>
                            <option value="ERROR" {{ $filters['estado_emision'] === 'ERROR' ? 'selected' : '' }}>Error</option>
                        </select>
                    </div>
                    <div class="col-xl-2 col-lg-3 col-md-4 mb-3">
                        <label class="ventas-label">Desde</label>
                        <input type="date" class="form-control ventas-control" name="from" value="{{ $filters['from'] }}" data-auto-submit="change">
                    </div>
                    <div class="col-xl-2 col-lg-3 col-md-4 mb-3">
                        <label class="ventas-label">Hasta</label>
                        <input type="date" class="form-control ventas-control" name="to" value="{{ $filters['to'] }}" data-auto-submit="change">
                    </div>
                    <div class="col-xl-2 col-lg-3 col-md-4 mb-3">
                        <label class="ventas-label">Registros</label>
                        <select class="form-control ventas-control" name="per_page" data-auto-submit="change">
                            <option value="10" {{ (int) $filters['per_page'] === 10 ? 'selected' : '' }}>10</option>
                            <option value="20" {{ (int) $filters['per_page'] === 20 ? 'selected' : '' }}>20</option>
                            <option value="50" {{ (int) $filters['per_page'] === 50 ? 'selected' : '' }}>50</option>
                            <option value="100" {{ (int) $filters['per_page'] === 100 ? 'selected' : '' }}>100</option>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap">
                    @if($routeScope === 'own' && $canViewBranchVentas && !$isBranchScope)
                        <a href="{{ route('mis-ventas.index', $branchViewParams) }}" class="btn btn-outline-info mr-2 mb-2">
                            <i class="fas fa-store mr-1"></i> Ver ventas sucursal
                        </a>
                    @elseif($routeScope === 'own' && $canViewBranchVentas && $isBranchScope && auth()->user()?->can('feature.dashboard.facturacion'))
                        <a href="{{ route('mis-ventas.index', $ownViewParams) }}" class="btn btn-outline-info mr-2 mb-2">
                            <i class="fas fa-user mr-1"></i> Mis ventas
                        </a>
                    @endif
                    @if($isBranchScope)
                        <a href="{{ route($pageContext['export_route'], request()->query()) }}" target="_blank" rel="noopener" class="btn btn-outline-primary mr-2 mb-2">
                            <i class="fas fa-file-pdf mr-1"></i> Reporte PDF sucursal
                        </a>
                    @elseif($routeScope === 'own')
                        <a href="{{ route($pageContext['export_route'], request()->query()) }}" target="_blank" rel="noopener" class="btn btn-outline-primary mr-2 mb-2">
                            <i class="fas fa-file-pdf mr-1"></i> PDF Mis ventas
                        </a>
                    @endif
                    <a href="{{ route($pageContext['filter_route']) }}" class="btn btn-outline-secondary mb-2">
                        <i class="fas fa-undo mr-1"></i> Reiniciar
                    </a>
                </div>
            </form>
        </div>
    </div>

    @if(($pageContext['scope'] ?? 'own') === 'branch' && collect($branchCashierSummary ?? [])->isNotEmpty())
        <div class="card ventas-panel mb-4">
            <div class="card-header ventas-panel__header">
                <div>
                    <strong>Cajeros de la sucursal</strong>
                    <div class="text-muted small">Resumen de ventas agrupadas por usuario facturador de tu sucursal.</div>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    @foreach(collect($branchCashierSummary)->take(6) as $cashier)
                        <div class="col-xl-4 col-md-6 mb-3">
                            <div class="ventas-branch-cashier-card">
                                <div class="ventas-branch-cashier-card__name">{{ $cashier['nombre'] }}</div>
                                @if(($cashier['email'] ?? '') !== '')
                                    <div class="ventas-branch-cashier-card__meta">{{ $cashier['email'] }}</div>
                                @endif
                                <div class="ventas-branch-cashier-card__stats">
                                    <span>{{ $cashier['cantidad_ventas'] }} venta(s)</span>
                                    <strong>Bs {{ \App\Support\BolivianNumber::format((float) $cashier['total_caja'], 2) }}</strong>
                                </div>
                                <div class="ventas-branch-cashier-card__meta">Emitido total: Bs {{ \App\Support\BolivianNumber::format((float) $cashier['total_vendido'], 2) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="ventas-summary-grid">
        @foreach($summaryCards as $card)
            <a
                href="{{ route($pageContext['filter_route'], $card['params']) }}"
                class="ventas-stat-card {{ $card['accent'] ? 'ventas-stat-card--accent' : '' }} {{ $card['active'] ? 'ventas-stat-card--active' : '' }}"
            >
                <div class="ventas-stat-card__label">{{ $card['label'] }}</div>
                <div class="ventas-stat-card__value">{{ $card['value'] }}</div>
                @if ($card['meta'] !== '')
                    <div class="ventas-stat-card__meta">{{ $card['meta'] }}</div>
                @endif
            </a>
        @endforeach
    </div>

    <div class="card ventas-panel">
        <div class="card-header ventas-panel__header d-flex justify-content-between align-items-center">
            <div>
                <strong>{{ $pageContext['panel_title'] }}</strong>
                <div class="text-muted small">{{ $pageContext['panel_subtitle'] }}</div>
            </div>
            <div class="text-right">
                <div class="ventas-table-count">{{ $carts->total() }} registros</div>
                @if($carts->total() > 0)
                    <div class="ventas-table-range">Mostrando {{ $firstVisible }} a {{ $lastVisible }}</div>
                @endif
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table ventas-table mb-0">
                    <thead>
                        <tr>
                            <th class="text-center">N°</th>
                            <th>Fecha</th>
                            <th>Numero de factura</th>
                            @if($pageContext['show_cashier_column'])
                                <th>Cajero</th>
                            @endif
                            <th>Cliente</th>
                            <th>Pago</th>
                            <th>Facturacion</th>
                            <th>Estado</th>
                            <th class="text-center">Detalle</th>
                            <th class="text-right">Total</th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($carts as $cart)
                            @php
                                $cart = is_array($cart) ? (object) $cart : $cart;
                                $rawCartItems = data_get($cart, 'items', []);
                                $cartItems = ($rawCartItems instanceof \Illuminate\Support\Collection
                                    ? $rawCartItems
                                    : (is_array($rawCartItems) ? collect($rawCartItems) : collect()))
                                    ->map(fn ($item) => is_array($item) ? (object) $item : $item)
                                    ->filter(fn ($item) => is_object($item))
                                    ->values();

                                $packageCodes = $cartItems
                                    ->filter(fn ($item) => $isPackageCartItem($item))
                                    ->map(function ($item) {
                                        return trim((string) (
                                            data_get($item, 'codigo_paquete')
                                            ?: data_get($item, 'resumen_origen.codigo_paquete')
                                            ?: data_get($item, 'codigo')
                                            ?: data_get($item, 'resumen_origen.codigo')
                                        ));
                                    })
                                    ->filter()
                                    ->unique()
                                    ->values();
                                $packageItemsCount = $cartItems->filter(fn ($item) => $isPackageCartItem($item))->count();
                                $serviceItemsCount = max(0, $cartItems->count() - $packageItemsCount);
                                $itemsBreakdown = collect([
                                    $packageItemsCount > 0 ? $packageItemsCount . ' paquete' . ($packageItemsCount === 1 ? '' : 's') : null,
                                    $serviceItemsCount > 0 ? $serviceItemsCount . ' servicio' . ($serviceItemsCount === 1 ? '' : 's') : null,
                                ])->filter()->implode(' + ');

                                $respuesta = (array) data_get($cart, 'respuesta_emision', []);
                                $pdfUrl = trim((string) (
                                    data_get($cart, 'pdf_url')
                                    ?: data_get($respuesta, 'factura.pdfUrl')
                                    ?: data_get($respuesta, 'factura.pdf_url')
                                    ?: ''
                                ));
                                $numeroFactura = trim((string) (
                                    data_get($cart, 'numero_factura')
                                    ?: data_get($respuesta, 'factura.nroFactura')
                                    ?: data_get($respuesta, 'factura.numeroFactura')
                                    ?: data_get($respuesta, 'nroFactura')
                                    ?: data_get($respuesta, 'numeroFactura')
                                    ?: data_get($respuesta, 'consultaSefe.nroFactura')
                                ));
                                $cufFactura = trim((string) (
                                    data_get($cart, 'cuf')
                                    ?: data_get($respuesta, 'factura.cuf')
                                    ?: data_get($respuesta, 'cuf')
                                    ?: ''
                                ));
                                $facturaEstado = strtoupper((string) data_get($cart, 'estado_emision', ''));
                                $estadoPago = strtolower(trim((string) data_get($cart, 'estado_pago', 'pendiente')));
                                $mensajeEmision = trim((string) data_get($cart, 'mensaje_emision', ''));
                                $mensajeEmisionMayusculas = strtoupper($mensajeEmision);
                                $esOrdenProcesadaSinFactura = $numeroFactura === ''
                                    && $facturaEstado !== 'FACTURADA'
                                    && str_contains($mensajeEmisionMayusculas, 'PROCESADO');
                                $cartId = (int) data_get($cart, 'id', 0);
                                $codigoOrden = trim((string) data_get($cart, 'codigo_orden', ''));
                                $numeroDocumento = trim((string) data_get($cart, 'numero_documento', ''));
                                $razonSocial = trim((string) data_get($cart, 'razon_social', ''));
                                $modalidadFacturacion = (string) data_get($cart, 'modalidad_facturacion', 'con_datos');
                                $esOficialMeta = (bool) data_get($cart, 'es_oficial', false);
                                $estadoSufeRaw = strtoupper(trim((string) (
                                    data_get($cart, 'estado_sufe')
                                    ?: data_get($cart, 'respuesta_emision.estadoSufe')
                                    ?: ''
                                )));
                                $canalEmision = strtolower(trim((string) data_get($cart, 'canal_emision', '')));
                                $metodoPago = strtolower(trim((string) data_get($cart, 'metodo_pago', $canalEmision === 'qr' ? 'qr' : 'efectivo')));
                                $qhantuyPaymentMethod = strtoupper(trim((string) data_get($cart, 'qhantuy_payment_method', '')));
                                $isCardPayment = $qhantuyPaymentMethod === 'T2P' || $metodoPago === 'tarjeta';
                                $paymentMethodLabel = $isCardPayment ? 'TARJETA NFC' : 'QR';
                                $isOficial = $esOficialMeta
                                    || str_starts_with($codigoOrden, 'OFI-')
                                    || strtoupper($razonSocial ?? '') === 'ENVIO OFICIAL'
                                    || $estadoSufeRaw === 'REGISTRADA_OFICIAL';
                                if ($canalEmision === '') {
                                    if ($isOficial) {
                                        $canalEmision = 'oficial';
                                    } elseif (str_starts_with($codigoOrden, 'VQ-') || str_starts_with($codigoOrden, 'VQC-')) {
                                        $canalEmision = 'qr';
                                    } elseif (str_starts_with($codigoOrden, 'VF-')) {
                                        $canalEmision = 'factura_electronica';
                                    }
                                }
                                $isQrPayment = $isCardPayment || $metodoPago === 'qr'
                                    || trim((string) data_get($cart, 'qr_transaction_id', '')) !== ''
                                    || $canalEmision === 'qr'
                                    || str_starts_with($codigoOrden, 'VQ-')
                                    || str_starts_with($codigoOrden, 'VQC-');
                                $hasFiscalInvoiceReference = $numeroFactura !== ''
                                    || $cufFactura !== ''
                                    || $pdfUrl !== ''
                                    || in_array($estadoSufeRaw, ['FACTURADA', 'PROCESADA'], true);
                                $facturadaSinDatosFiscales = $facturaEstado === 'FACTURADA' && !$hasFiscalInvoiceReference;
                                $isQrFacturado = $isQrPayment && $facturaEstado === 'FACTURADA' && $hasFiscalInvoiceReference;
                                $esCuentaPorCobrar = (bool) data_get($cart, 'es_cuenta_por_cobrar', false);
                                $empresaContrato = trim((string) data_get($cart, 'empresa_nombre', ''));

                                $canalBadgeLabel = $isQrPayment
                                    ? $paymentMethodLabel
                                    : ($canalEmision === 'oficial'
                                        ? 'Registro oficial'
                                        : ($esCuentaPorCobrar ? 'Cuenta por cobrar' : 'Efectivo'));
                                $canalBadgeClass = $isQrPayment
                                    ? 'ventas-channel-chip--qr'
                                    : 'ventas-channel-chip--factura';
                                $estadoCart = (string) data_get($cart, 'estado', '');
                                $normalizedEstadoCart = strtolower(trim($estadoCart));
                                $isAnnulledSale = $facturaEstado === 'ANULADA'
                                    || in_array($normalizedEstadoCart, ['anulado', 'descartado'], true);
                                $codigoSeguimiento = trim((string) data_get($cart, 'codigo_seguimiento', ''));
                                $codigoSeguimientoFiscal = trim((string) data_get($cart, 'codigo_seguimiento_fiscal', $codigoSeguimiento));
                                $qrTransactionId = trim((string) data_get($cart, 'qr_transaction_id', ''));
                                $referenciaConsulta = $canalEmision === 'qr'
                                    ? ($qrTransactionId !== '' ? $qrTransactionId : $codigoSeguimiento)
                                    : ($codigoSeguimientoFiscal !== '' ? $codigoSeguimientoFiscal : $codigoSeguimiento);
                                $referenciaLabel = $canalEmision === 'qr' ? ($isCardPayment ? 'Transacción NFC' : 'QR ref') : 'Fiscal';
                                $totalCart = (float) data_get($cart, 'total', 0);
                                $itemsCountApi = (int) data_get($cart, 'items_count', 0);
                                $fechaRaw = data_get($cart, 'emitido_en') ?: data_get($cart, 'created_at');
                                $fecha = null;
                                $showConsultAction = !$isAnnulledSale
                                    && $facturaEstado !== 'FACTURADA'
                                    && $cartId > 0
                                    && !($isQrPayment && $estadoPago === 'cancelado')
                                    && ($referenciaConsulta !== '' || $isQrPayment || $facturaEstado === 'PENDIENTE');
                                $consultActionLabel = 'Consultar';
                                $actionRoute = route('facturacion.cart.consultar');
                                $showPdfAction = $pdfUrl !== '' && !$isAnnulledSale;
                                $showPdfRecoveryAction = !$isAnnulledSale
                                    && $facturaEstado === 'FACTURADA'
                                    && $pdfUrl === ''
                                    && $cartId > 0
                                    && $referenciaConsulta !== '';
                                $showQrAction = false;
                                $showEmitQrAction = false;
                                $showStandardConsultAction = false;
                                $autoEmitInvoice = false;
                                $paidQrStates = ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'];
                                $isQrPaid = in_array($estadoPago, $paidQrStates, true);
                                $canAutoEmitPaidQrInvoice = $isQrPaid
                                    && in_array($facturaEstado, ['', 'NO_APLICA'], true);
                                $retryUncertainPaidQrInvoice = $isQrPayment
                                    && $isQrPaid
                                    && $facturaEstado === 'EMISION_INCIERTA'
                                    && $qrTransactionId !== ''
                                    && !$isAnnulledSale;

                                if ($fechaRaw instanceof \Carbon\CarbonInterface) {
                                    $fecha = $fechaRaw;
                                } elseif (!empty($fechaRaw)) {
                                    try {
                                        $fecha = \Carbon\Carbon::parse((string) $fechaRaw);
                                    } catch (\Throwable $e) {
                                        $fecha = null;
                                    }
                                }

                                if ($showPdfRecoveryAction) {
                                    $consultActionLabel = 'Consultar factura';
                                    $showStandardConsultAction = true;
                                } elseif ($retryUncertainPaidQrInvoice) {
                                    $showEmitQrAction = true;
                                    $consultActionLabel = 'Reintentar factura';
                                    $actionRoute = route('facturacion.cart.consultar');
                                    $autoEmitInvoice = true;
                                } elseif ($isQrPayment) {
                                    if (!$isAnnulledSale && $estadoPago === 'pendiente') {
                                        $showQrAction = true;
                                        $consultActionLabel = $isCardPayment ? 'Ver estado NFC' : 'Ver QR';
                                        $actionRoute = route('facturacion.cart.ver-qr');
                                    } elseif (
                                        !$isAnnulledSale
                                        && $isQrPaid
                                        && $facturaEstado !== 'FACTURADA'
                                    ) {
                                        $showEmitQrAction = true;
                                        $consultActionLabel = $canAutoEmitPaidQrInvoice
                                            ? 'Emitir factura'
                                            : 'Consultar estado';
                                        $actionRoute = route('facturacion.cart.consultar');
                                        $autoEmitInvoice = $canAutoEmitPaidQrInvoice;
                                    }
                                } elseif ($facturaEstado === 'PENDIENTE' || $esOrdenProcesadaSinFactura) {
                                    $consultActionLabel = $esOrdenProcesadaSinFactura ? 'Consultar estado' : 'Actualizar estado';
                                    $showStandardConsultAction = $showConsultAction;
                                } elseif ($showConsultAction) {
                                    $showStandardConsultAction = true;
                                }
                            @endphp
                            <tr>
                                <td class="text-center">
                                    <span class="ventas-row-number">{{ $firstVisible + $loop->index }}</span>
                                </td>
                                <td>
                                    <div class="ventas-table__primary">{{ $fecha ? $fecha->format('d/m/Y') : '-' }}</div>
                                    <div class="ventas-table__secondary">{{ $fecha ? $fecha->format('H:i') : '-' }}</div>
                                </td>
                                <td>
                                    <div class="ventas-table__primary">{{ $numeroFactura !== '' ? $numeroFactura : 'S/N' }}</div>
                                    @if ($isOficial)
                                        <div class="ventas-table__secondary">Registro oficial</div>
                                    @endif
                                </td>
                                @if($pageContext['show_cashier_column'])
                                    <td>
                                        <div class="ventas-table__primary">{{ trim((string) data_get($cart, 'origen_usuario_nombre', 'Sin usuario')) }}</div>
                                        <div class="ventas-table__secondary">{{ trim((string) data_get($cart, 'origen_usuario_email', '')) }}</div>
                                    </td>
                                @endif
                                <td>
                                    <div class="ventas-table__primary">{{ $razonSocial !== '' ? $razonSocial : 'SIN NOMBRE' }}</div>
                                    <div class="ventas-table__secondary">{{ $isOficial ? 'Registro interno' : ('Doc: ' . ($numeroDocumento !== '' ? $numeroDocumento : 'S/N')) }}</div>
                                    @if($esCuentaPorCobrar)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            Facturada como cuenta por cobrar{{ $empresaContrato !== '' ? ' para ' . $empresaContrato : '' }}. No suma a caja.
                                        </div>
                                    @endif
                                    @if($isQrFacturado)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            Cobrado por {{ $paymentMethodLabel }} y transformado a factura. No suma a caja.
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="ventas-channel-chip {{ $canalBadgeClass }}">{{ $canalBadgeLabel }}</span>
                                    @if($isQrPayment && $estadoPago === 'pendiente')
                                        <div class="ventas-table__secondary mt-1">Pendiente de pago {{ $isCardPayment ? 'con tarjeta' : 'QR' }}.</div>
                                    @elseif($isQrPayment && $estadoPago === 'cancelado')
                                        <div class="ventas-table__secondary mt-1">Pago {{ $isCardPayment ? 'con tarjeta' : 'QR' }} cancelado.</div>
                                    @elseif($isQrPayment && in_array($estadoPago, ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'], true) && $qrTransactionId === '')
                                        <div class="ventas-table__secondary mt-1">Marcado pagado; falta referencia de transacción {{ $isCardPayment ? 'NFC' : 'QR' }}.</div>
                                    @elseif($isQrPayment)
                                        <div class="ventas-table__secondary mt-1">Pago {{ $isCardPayment ? 'con tarjeta' : 'QR' }} confirmado.</div>
                                    @elseif($esCuentaPorCobrar)
                                        <div class="ventas-table__secondary mt-1">No suma a caja.</div>
                                    @else
                                        <div class="ventas-table__secondary mt-1">Cobro en caja.</div>
                                    @endif
                                </td>
                                <td>
                                    @if($facturadaSinDatosFiscales)
                                        <span class="ventas-status-chip ventas-status-chip--warning">SIN FACTURA VINCULADA</span>
                                    @elseif($isQrPayment && $facturaEstado === 'FACTURADA' && $hasFiscalInvoiceReference)
                                        <span class="ventas-status-chip ventas-status-chip--success">{{ $isCardPayment ? 'TARJETA PAGADA Y FACTURADA' : 'QR PAGADO Y FACTURADO' }}</span>
                                    @elseif($isQrPayment && $facturaEstado === 'PENDIENTE')
                                        <span class="ventas-status-chip ventas-status-chip--warning">{{ $isCardPayment ? 'TARJETA PAGADA - FACTURA EN PROCESO' : 'QR PAGADO - FACTURA EN PROCESO' }}</span>
                                    @elseif($isQrPayment && $facturaEstado === 'RECHAZADA')
                                        <span class="ventas-status-chip ventas-status-chip--danger">FACTURA RECHAZADA</span>
                                    @elseif($isQrPayment && $facturaEstado === 'ERROR')
                                        <span class="ventas-status-chip ventas-status-chip--dark">ERROR DE FACTURA</span>
                                    @elseif($isQrPayment && $facturaEstado === 'NO_APLICA' && $estadoPago === 'pagado')
                                        <span class="ventas-status-chip ventas-status-chip--success">{{ $isCardPayment ? 'TARJETA PAGADA' : 'QR PAGADO' }}</span>
                                    @elseif($isQrPayment && $facturaEstado === 'NO_APLICA' && $estadoPago === 'cancelado')
                                        <span class="ventas-status-chip ventas-status-chip--danger">{{ $isCardPayment ? 'TARJETA ANULADA' : 'QR ANULADO' }}</span>
                                    @elseif($isQrPayment && $facturaEstado === 'NO_APLICA')
                                        <span class="ventas-status-chip ventas-status-chip--warning">{{ $isCardPayment ? 'TARJETA PENDIENTE DE PAGO' : 'QR PENDIENTE DE PAGO' }}</span>
                                    @elseif($facturaEstado === 'FACTURADA' && $hasFiscalInvoiceReference)
                                        <span class="ventas-status-chip ventas-status-chip--success">FACTURADA</span>
                                    @elseif($esOrdenProcesadaSinFactura)
                                        <span class="ventas-status-chip ventas-status-chip--warning">PROCESADA - SIN FACTURA</span>
                                    @elseif($facturaEstado === 'PENDIENTE')
                                        <span class="ventas-status-chip ventas-status-chip--warning">PENDIENTE</span>
                                    @elseif($facturaEstado === 'RECHAZADA')
                                        <span class="ventas-status-chip ventas-status-chip--danger">RECHAZADA</span>
                                    @elseif($facturaEstado === 'ANULADA')
                                        <span class="ventas-status-chip ventas-status-chip--danger">VENTA ANULADA</span>
                                    @elseif($facturaEstado === 'PENDIENTE_ANULACION')
                                        <span class="ventas-status-chip ventas-status-chip--warning">PENDIENTE ANULACION</span>
                                    @elseif($facturaEstado === 'ANULACION_OBSERVADA')
                                        <span class="ventas-status-chip ventas-status-chip--danger">ANULACION OBSERVADA</span>
                                    @elseif($facturaEstado === 'NO_APLICA')
                                        <span class="ventas-status-chip ventas-status-chip--muted">NO APLICA</span>
                                    @elseif($facturaEstado === 'ERROR')
                                        <span class="ventas-status-chip ventas-status-chip--dark">ERROR</span>
                                    @else
                                        <span class="ventas-status-chip ventas-status-chip--muted">{{ $facturaEstado !== '' ? $facturaEstado : 'SIN ESTADO' }}</span>
                                    @endif
                                    @if($facturadaSinDatosFiscales)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            El carrito está marcado como facturado, pero no tiene número, CUF ni constancia fiscal vinculados. Requiere verificación y sincronización.
                                        </div>
                                    @elseif($esOrdenProcesadaSinFactura)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            La orden quedó procesada, pero no tiene número de factura. Consulta el estado antes de emitir nuevamente.
                                        </div>
                                    @elseif($facturaEstado === 'PENDIENTE' && $canalEmision !== 'qr')
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            Si fue por contingencia, usa actualizar estado hasta que llegue la factura.
                                        </div>
                                    @elseif($isQrPayment && $facturaEstado === 'NO_APLICA' && $estadoPago === 'pendiente')
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            {{ $isCardPayment ? 'El cobro con tarjeta aún no se confirmó. Consulta su estado antes de reintentar.' : 'Si el cliente cerró la ventana o no completó el pago, la venta seguirá pendiente hasta volver a consultar.' }}
                                        </div>
                                    @elseif($isQrPayment && $facturaEstado === 'PENDIENTE')
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            El pago {{ $isCardPayment ? 'con tarjeta' : 'QR' }} ya fue confirmado y la factura se encuentra en proceso ante SEFE.
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="ventas-status-chip {{ $estadoCart === 'emitido' ? 'ventas-status-chip--primary' : ($estadoCart === 'pendiente_pago' && $isQrPayment && $estadoPago === 'cancelado' ? 'ventas-status-chip--danger' : ($estadoCart === 'pendiente_pago' ? 'ventas-status-chip--warning' : 'ventas-status-chip--muted')) }}">
                                        {{ $estadoCart === 'pendiente_pago' && $isQrPayment && $estadoPago === 'cancelado' ? 'ANULADO' : strtoupper($estadoCart !== '' ? $estadoCart : 'sin estado') }}
                                    </span>
                                    @if($estadoCart === 'pendiente_pago' && $isQrPayment && $estadoPago === 'pendiente')
                                        <div class="ventas-table__secondary mt-1">Pago {{ $isCardPayment ? 'con tarjeta' : 'QR' }} pendiente de confirmación.</div>
                                    @elseif($esCuentaPorCobrar)
                                        <div class="ventas-table__secondary mt-1">Facturada y registrada como cuenta por cobrar. No se contabiliza en caja.</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($cartItems->isNotEmpty() || $itemsCountApi > 0)
                                        <div class="ventas-items-cell">
                                            <button
                                                type="button"
                                                class="ventas-count-pill ventas-count-pill--button"
                                                data-toggle="modal"
                                                data-target="#ventasItemsModal-{{ $cartId }}"
                                                data-ventas-detail-trigger="true"
                                                data-detail-url="{{ route('mis-ventas.detail', ['cart' => $cartId, 'source_user_id' => data_get($cart, 'origen_usuario_id'), 'scope' => $pageContext['scope']]) }}"
                                                aria-label="Ver {{ $cartItems->count() }} items de la venta {{ $codigoOrden !== '' ? $codigoOrden : $cartId }}"
                                            >
                                                {{ $itemsCountApi > 0 ? $itemsCountApi : $cartItems->count() }}
                                            </button>
                                            @if($itemsBreakdown !== '')
                                                <div class="ventas-table__secondary mt-1">{{ $itemsBreakdown }}</div>
                                            @endif
                                        </div>
                                    @else
                                        <div class="ventas-items-cell">
                                            <span class="ventas-count-pill">{{ $itemsCountApi > 0 ? $itemsCountApi : 0 }}</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="ventas-table__amount">Bs {{ \App\Support\BolivianNumber::format($totalCart, 2) }}</div>
                                    @if($isQrPayment)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">
                                            Origen de cobro: {{ $paymentMethodLabel }}
                                        </div>
                                    @endif
                                    @if($isQrFacturado)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">{{ $paymentMethodLabel }} facturado fuera de caja</div>
                                    @elseif($esCuentaPorCobrar)
                                        <div class="ventas-table__secondary ventas-table__secondary--hint">Cuenta por cobrar fuera de caja</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="ventas-actions-grid">
                                        @if(($showQrAction || $showEmitQrAction || $showStandardConsultAction) && ($pageContext['scope'] ?? 'own') !== 'branch')
                                            <form
                                                method="POST"
                                                action="{{ $actionRoute }}"
                                                class="ventas-actions-grid__item"
                                                @if($facturaEstado === 'PENDIENTE' || $isQrPayment)
                                                    data-pending-consult="true"
                                                @endif
                                                @if($retryUncertainPaidQrInvoice)
                                                    data-retry-uncertain-invoice="true"
                                                @endif
                                            >
                                                @csrf
                                                <input type="hidden" name="cart_id" value="{{ $cartId }}">
                                                <input type="hidden" name="codigo_seguimiento" value="{{ $referenciaConsulta }}">
                                                @if($autoEmitInvoice)
                                                    <input type="hidden" name="auto_emit_invoice" value="1">
                                                @endif
                                                @if($retryUncertainPaidQrInvoice)
                                                    <input type="hidden" name="reintentar_si_no_encontrada" value="1">
                                                @endif
                                                <button type="submit" class="btn btn-xs btn-outline-secondary btn-block">
                                                    {{ $consultActionLabel }}
                                                </button>
                                            </form>
                                        @endif
                                        @if($showPdfAction)
                                            <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="btn btn-xs btn-outline-primary ventas-actions-grid__item ventas-actions-grid__invoice">Factura Original</a>
                                            <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('facturacion.factura-con-firma', now()->addDay(), array_filter(['url' => $pdfUrl, 'cart_id' => $cartId, 'source_user_id' => data_get($cart, 'origen_usuario_id')])) }}" target="_blank" rel="noopener" class="btn btn-xs btn-outline-secondary ventas-actions-grid__item" title="Descargar factura con formulario de entrega">Factura Ticket</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $pageContext['show_cashier_column'] ? 10 : 9 }}" class="text-center py-5 text-muted">No se encontraron ventas con los filtros aplicados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($carts->hasPages() || $carts->total() > 0)
            <div class="card-footer ventas-table-footer">
                <div class="ventas-table-footer__meta">
                    @if($carts->total() > 0)
                        Mostrando {{ $firstVisible }} a {{ $lastVisible }} de {{ $carts->total() }} registros
                    @else
                        Sin resultados para los filtros actuales
                    @endif
                </div>
                @if($carts->hasPages())
                    <div class="ventas-table-footer__pagination">
                        {{ $carts->appends(request()->except('page'))->links('pagination::bootstrap-4') }}
                    </div>
                @endif
            </div>
        @endif
    </div>

    @foreach($carts as $cart)
        @php
            $cart = is_array($cart) ? (object) $cart : $cart;
            $rawCartItems = data_get($cart, 'items', []);
            $cartItems = ($rawCartItems instanceof \Illuminate\Support\Collection
                ? $rawCartItems
                : (is_array($rawCartItems) ? collect($rawCartItems) : collect()))
                ->map(fn ($item) => is_array($item) ? (object) $item : $item)
                ->filter(fn ($item) => is_object($item))
                ->values();
            $packageCodes = $cartItems
                ->filter(fn ($item) => $isPackageCartItem($item))
                ->map(function ($item) {
                    return trim((string) (
                        data_get($item, 'codigo_paquete')
                        ?: data_get($item, 'resumen_origen.codigo_paquete')
                        ?: data_get($item, 'codigo')
                        ?: data_get($item, 'resumen_origen.codigo')
                    ));
                })
                ->filter()
                ->unique()
                ->values();
            $packageItemsCount = $cartItems->filter(fn ($item) => $isPackageCartItem($item))->count();
            $serviceItemsCount = max(0, $cartItems->count() - $packageItemsCount);
            $itemsBreakdown = collect([
                $packageItemsCount > 0 ? $packageItemsCount . ' paquete' . ($packageItemsCount === 1 ? '' : 's') : null,
                $serviceItemsCount > 0 ? $serviceItemsCount . ' servicio' . ($serviceItemsCount === 1 ? '' : 's') : null,
            ])->filter()->implode(' + ');
            $cartId = (int) data_get($cart, 'id', 0);
            $codigoOrden = trim((string) data_get($cart, 'codigo_orden', ''));
            $totalCart = (float) data_get($cart, 'total', 0);
            $modalItemsCount = max((int) data_get($cart, 'items_count', 0), $cartItems->count());
        @endphp
        @if($cartItems->isNotEmpty() || data_get($cart, 'items_count', 0) > 0)
            <div class="modal fade ventas-items-modal" id="ventasItemsModal-{{ $cartId }}" tabindex="-1" role="dialog" aria-labelledby="ventasItemsModalLabel-{{ $cartId }}" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                    <div class="modal-content">
                        <div class="modal-header ventas-items-modal__header">
                            <div>
                                <h5 class="modal-title" id="ventasItemsModalLabel-{{ $cartId }}">Detalle de venta</h5>
                                <div class="ventas-items-modal__subtitle">
                                    Venta {{ $codigoOrden !== '' ? $codigoOrden : ('#' . $cartId) }} · {{ $modalItemsCount }} concepto(s)
                                    @if($itemsBreakdown !== '')
                                        · {{ $itemsBreakdown }}
                                    @endif
                                </div>
                            </div>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body p-0">
                            <div class="ventas-items-modal__loading" {{ $cartItems->isNotEmpty() ? 'hidden' : '' }}>
                                Cargando detalle de la venta...
                            </div>
                            <div class="ventas-items-modal__error" hidden></div>
                            <div class="table-responsive" {{ $cartItems->isEmpty() ? 'hidden' : '' }}>
                                <table class="table ventas-items-table mb-0" data-ventas-items-table="true">
                                    <thead>
                                        <tr>
                                            <th>Codigo / referencia</th>
                                            <th>Detalle</th>
                                            <th class="text-center">Cant.</th>
                                            <th class="text-right">Base</th>
                                            <th class="text-right">Extras</th>
                                            <th class="text-right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody data-ventas-items-body="true">
                                        @foreach($cartItems as $item)
                                            @php
                                                $item = is_array($item) ? (object) $item : $item;
                                                $itemId = (int) data_get($item, 'id', 0);
                                                $itemCodigo = trim((string) data_get($item, 'codigo', ''));
                                                $itemOrigenTipo = trim((string) data_get($item, 'origen_tipo', ''));
                                                $itemOrigenNormalizado = strtolower(preg_replace('/[^a-z0-9]/i', '', $itemOrigenTipo) ?? '');
                                                $itemEsConceptoManual = str_contains($itemOrigenNormalizado, 'conceptofacturacion');
                                                $itemVersionManual = (array) data_get($item, 'tarifario_manual_referencia', data_get($item, 'resumen_origen.tarifario_manual_referencia', []));
                                                $itemTitulo = trim((string) data_get($item, 'titulo', ''));
                                                $itemServicio = trim((string) data_get($item, 'nombre_servicio', ''));
                                                $itemDestinatario = trim((string) data_get($item, 'nombre_destinatario', ''));
                                                $itemResumenCodigo = trim((string) data_get($item, 'resumen_origen.codigo', data_get($item, 'resumen_origen.codigo_paquete', '')));
                                                $itemCodigoReferencia = collect([
                                                    trim((string) data_get($item, 'resumen_origen.codigo_detalle_enviado', '')),
                                                    trim((string) data_get($item, 'codigo_detalle_enviado', '')),
                                                    trim((string) data_get($item, 'codigo_paquete', '')),
                                                    trim((string) data_get($item, 'resumen_origen.codigo_paquete', '')),
                                                    trim((string) data_get($item, 'resumen_origen.codigo', '')),
                                                    trim((string) data_get($item, 'resumen_origen.codigo_item', '')),
                                                    trim((string) data_get($item, 'codigo', '')),
                                                    trim((string) data_get($item, 'codigo_item', '')),
                                                ])->first(fn ($code) => $code !== '' && ! $isServiceReferenceCode($code));
                                                $itemCantidad = (int) data_get($item, 'cantidad', 0);
                                                $itemMontoBase = (float) data_get($item, 'monto_base', 0);
                                                $itemMontoExtras = (float) data_get($item, 'monto_extras', 0);
                                                $itemTotalLinea = (float) data_get($item, 'total_linea', 0);
                                                $itemReferencia = is_string($itemCodigoReferencia) && $itemCodigoReferencia !== ''
                                                    ? $itemCodigoReferencia
                                                    : 'Sin codigo de paquete';
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="ventas-table__primary">{{ $itemReferencia }}</div>
                                                    @if($itemResumenCodigo !== '' && $itemResumenCodigo !== $itemCodigo && $itemResumenCodigo !== $itemReferencia)
                                                        <div class="ventas-table__secondary">Origen: {{ $itemResumenCodigo }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    <div class="ventas-table__primary">{{ $itemTitulo !== '' ? $itemTitulo : 'Sin titulo' }}</div>
                                                    <div class="ventas-table__secondary">{{ $itemServicio !== '' ? $itemServicio : 'Sin servicio registrado' }}</div>
                                                    <div class="ventas-table__secondary">{{ $itemDestinatario !== '' ? $itemDestinatario : 'Sin destinatario' }}</div>
                                                    @if($itemEsConceptoManual)
                                                        <div class="ventas-table__secondary">Versión de referencia: {{ $itemVersionManual['version_codigo'] ?? 'Sin versión registrada' }}@if(!empty($itemVersionManual['version_nombre'])) · {{ $itemVersionManual['version_nombre'] }}@endif</div>
                                                    @endif
                                                </td>
                                                <td class="text-center">
                                                    <span class="ventas-items-table__qty">{{ $itemCantidad }}</span>
                                                </td>
                                                <td class="text-right">Bs {{ \App\Support\BolivianNumber::format($itemMontoBase, 2) }}</td>
                                                <td class="text-right">Bs {{ \App\Support\BolivianNumber::format($itemMontoExtras, 2) }}</td>
                                                <td class="text-right ventas-items-table__total">Bs {{ \App\Support\BolivianNumber::format($itemTotalLinea, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer ventas-items-modal__footer">
                            <div class="ventas-items-modal__summary" data-ventas-items-summary="true">
                                Total venta: Bs {{ \App\Support\BolivianNumber::format($totalCart, 2) }}
                            </div>
                            <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
    </div>

    <div class="ventas-confirm-modal" id="ventasCajaConfirmModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ventasCajaConfirmTitle">
        <div class="ventas-confirm-modal__backdrop" data-close-ventas-caja-confirm="true"></div>
        <div class="ventas-confirm-modal__panel" role="document">
            <div class="ventas-confirm-modal__eyebrow">Caja diaria</div>
            <h4 id="ventasCajaConfirmTitle" class="ventas-confirm-modal__title">Confirmar accion</h4>
            <p class="ventas-confirm-modal__message" id="ventasCajaConfirmMessage">Esta accion actualizara el estado de la caja diaria.</p>
            <div class="ventas-confirm-modal__detail" id="ventasCajaConfirmDetail" hidden></div>
            <div class="ventas-confirm-modal__field" id="ventasCajaCloseAmountField" hidden>
                <label for="ventasCajaCloseAmountInput" class="ventas-confirm-modal__label">Monto de cierre declarado</label>
                <input type="number" min="0" step="0.01" id="ventasCajaCloseAmountInput" class="form-control ventas-confirm-modal__input" inputmode="decimal">
                <small class="ventas-confirm-modal__hint">Puedes ajustarlo antes de confirmar el cierre.</small>
            </div>
            <div class="ventas-confirm-modal__actions">
                <button type="button" class="btn btn-light" id="ventasCajaConfirmCancel">Cancelar</button>
                <button type="button" class="btn btn-primary" id="ventasCajaConfirmAccept">Confirmar</button>
            </div>
        </div>
    </div>

    <div class="ventas-processing-overlay" id="ventasCajaProcessingOverlay" aria-hidden="true" hidden>
        <div class="ventas-processing-overlay__card" role="status" aria-live="polite">
            <div class="ventas-processing-overlay__spinner" aria-hidden="true"></div>
            <strong id="ventasCajaProcessingTitle">Procesando caja</strong>
            <span id="ventasCajaProcessingText">Espera un momento...</span>
        </div>
    </div>
@stop

@section('css')
    <style>
        .ventas-page {
            padding-top: 1rem;
        }

        .ventas-feedback-alert {
            border-radius: 12px;
            border: 1px solid transparent;
        }

        .ventas-feedback-alert--success {
            background: #edf9f1;
            border-color: #cfead8;
            color: #1f6a3e;
        }

        .ventas-feedback-alert--error {
            background: #fff1f0;
            border-color: #f2cfca;
            color: #a33e34;
        }

        .ventas-feedback-alert--warning {
            background: #fff7ec;
            border-color: #f6dec0;
            color: #9a5a00;
        }

        .ventas-feedback-alert--info {
            background: #eef5ff;
            border-color: #d5e4fb;
            color: #20539a;
        }

        .ventas-caja-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.1rem;
            border-radius: 12px;
            border: 1px solid rgba(32, 83, 154, 0.14);
            background: #fff;
            box-shadow: 0 8px 20px rgba(16, 43, 84, 0.05);
            margin-bottom: 1rem;
        }

        .ventas-caja-confirm-form.is-submitting button {
            pointer-events: none;
            opacity: .72;
        }

        .ventas-caja-card__label {
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #6a7f9e;
            margin-bottom: .2rem;
        }

        .ventas-caja-card__state {
            font-weight: 700;
            color: #173b73;
            margin-bottom: .2rem;
        }

        .ventas-caja-card__hint {
            color: #70839f;
            font-size: .86rem;
        }

        .ventas-caja-badge {
            display: inline-flex;
            align-items: center;
            padding: .25rem .6rem;
            border-radius: 999px;
            font-size: .76rem;
            font-weight: 700;
            margin-left: .35rem;
        }

        .ventas-caja-badge.is-open {
            background: rgba(40, 167, 69, 0.14);
            color: #1f7a35;
        }

        .ventas-caja-badge.is-closed {
            background: rgba(255, 193, 7, 0.22);
            color: #9a6b00;
        }

        .ventas-summary-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 1rem;
            margin-bottom: 1.25rem;
        }

        .ventas-stat-card {
            display: block;
            background: #fff;
            border: 1px solid rgba(32, 83, 154, 0.12);
            border-top: 4px solid #fecc36;
            border-radius: 12px;
            padding: 1rem 1.05rem;
            box-shadow: 0 8px 24px rgba(16, 43, 84, 0.06);
            min-height: 142px;
            text-decoration: none;
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease, background-color .18s ease;
        }

        .ventas-stat-card:hover,
        .ventas-stat-card:focus {
            text-decoration: none;
            transform: translateY(-2px);
            box-shadow: 0 14px 28px rgba(16, 43, 84, 0.12);
            border-color: rgba(32, 83, 154, 0.24);
        }

        .ventas-stat-card--active {
            background: linear-gradient(180deg, #fffdf5 0%, #fff6d8 100%);
            border-color: rgba(254, 204, 54, 0.42);
            box-shadow: 0 16px 30px rgba(254, 204, 54, 0.22);
        }

        .ventas-stat-card--accent {
            border-top-color: #20539a;
            background: linear-gradient(180deg, #ffffff 0%, #f6f9ff 100%);
        }

        .ventas-stat-card--accent.ventas-stat-card--active {
            background: linear-gradient(180deg, #f7fbff 0%, #e8f1ff 100%);
            border-color: rgba(32, 83, 154, 0.32);
        }

        .ventas-stat-card__label {
            color: #5f7290;
            font-size: .82rem;
            font-weight: 700;
            letter-spacing: .02em;
            text-transform: uppercase;
            margin-bottom: .65rem;
        }

        .ventas-stat-card__value {
            color: #173b73;
            font-size: 2rem;
            line-height: 1;
            font-weight: 800;
            margin-bottom: .7rem;
        }

        .ventas-stat-card__meta {
            color: #74839b;
            font-size: .82rem;
            line-height: 1.35;
        }

        .ventas-panel {
            border: 1px solid rgba(32, 83, 154, 0.12);
            border-radius: 14px;
            box-shadow: 0 8px 24px rgba(16, 43, 84, 0.05);
            overflow: hidden;
        }

        .ventas-panel__header {
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border-bottom: 1px solid rgba(32, 83, 154, 0.1);
            padding: 1rem 1.25rem;
        }

        .ventas-label {
            color: #294b7c;
            font-size: .82rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .02em;
        }

        .ventas-control {
            min-height: 44px;
            border-radius: 10px;
            border-color: rgba(32, 83, 154, 0.18);
            box-shadow: none;
        }

        .ventas-control:focus {
            border-color: rgba(32, 83, 154, 0.42);
            box-shadow: 0 0 0 .18rem rgba(32, 83, 154, 0.09);
        }

        .ventas-table-count {
            color: #6f819d;
            font-size: .86rem;
            font-weight: 600;
        }

        .ventas-table-range {
            color: #97a7bf;
            font-size: .78rem;
            margin-top: .15rem;
        }

        .ventas-table thead th {
            background: #f7f9fc;
            border-bottom: 1px solid rgba(32, 83, 154, 0.1);
            color: #38557f;
            font-size: .79rem;
            font-weight: 800;
            letter-spacing: .02em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .ventas-table td {
            vertical-align: top;
            border-top: 1px solid rgba(32, 83, 154, 0.08);
            padding-top: 1rem;
            padding-bottom: 1rem;
        }

        .ventas-row-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 34px;
            padding: 0 .55rem;
            border-radius: 999px;
            background: #eef4ff;
            color: #1f4f96;
            font-weight: 800;
            font-size: .8rem;
        }

        .ventas-table__primary {
            color: #173b73;
            font-weight: 700;
        }

        .ventas-table__secondary {
            color: #74839b;
            font-size: .83rem;
            margin-top: .25rem;
        }
        .ventas-table__secondary--hint {
            color: #9a6b00;
        }
        .ventas-channel-chip {
            display: inline-flex;
            align-items: center;
            padding: .24rem .52rem;
            border-radius: 999px;
            font-size: .68rem;
            font-weight: 800;
            letter-spacing: .03em;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        .ventas-channel-chip--factura {
            background: #eaf2ff;
            border-color: #cfe0ff;
            color: #1f4f96;
        }
        .ventas-channel-chip--qr {
            background: #fff4dd;
            border-color: #f4d694;
            color: #9a6400;
        }

        .ventas-table__amount {
            color: #0f2f61;
            font-weight: 800;
            font-size: 1.05rem;
        }

        .ventas-actions-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .45rem;
            align-items: stretch;
            width: 100%;
            max-width: 280px;
            margin: 0 auto;
        }

        .ventas-actions-grid__item {
            width: 100%;
            margin: 0;
        }

        .ventas-actions-grid__invoice {
            grid-column: 1;
        }

        .ventas-actions-grid .btn {
            width: 100%;
            white-space: nowrap;
        }

        .ventas-branch-cashier-card {
            height: 100%;
            padding: 1rem 1.05rem;
            border: 1px solid rgba(32, 83, 154, 0.12);
            border-radius: 18px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            box-shadow: 0 10px 24px rgba(15, 28, 52, 0.05);
        }

        .ventas-branch-cashier-card__name {
            color: #173b73;
            font-weight: 800;
        }

        .ventas-branch-cashier-card__meta {
            margin-top: .2rem;
            color: #74839b;
            font-size: .85rem;
        }

        .ventas-branch-cashier-card__stats {
            margin-top: .75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            color: #4f6280;
            font-size: .92rem;
        }

        .ventas-branch-cashier-card__stats strong {
            color: #173b73;
            font-size: 1rem;
        }

        .ventas-count-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 34px;
            padding: 0 .6rem;
            border-radius: 999px;
            background: rgba(32, 83, 154, 0.08);
            color: #20539a;
            font-weight: 800;
        }

        .ventas-count-pill--button {
            border: 1px solid transparent;
            transition: transform .18s ease, box-shadow .18s ease, background-color .18s ease;
            cursor: pointer;
        }

        .ventas-count-pill--button:hover,
        .ventas-count-pill--button:focus {
            background: rgba(32, 83, 154, 0.14);
            box-shadow: 0 8px 20px rgba(32, 83, 154, 0.16);
            transform: translateY(-1px);
            outline: none;
        }

        .ventas-items-cell {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: .2rem;
        }

        .ventas-status-chip {
            display: inline-flex;
            align-items: center;
            padding: .28rem .58rem;
            border-radius: 999px;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .02em;
            border: 1px solid transparent;
        }

        .ventas-status-chip--primary {
            background: rgba(254, 204, 54, 0.18);
            color: #7c5b00;
            border-color: rgba(254, 204, 54, 0.45);
        }

        .ventas-status-chip--success {
            background: rgba(40, 167, 69, 0.14);
            color: #1f7a35;
            border-color: rgba(40, 167, 69, 0.28);
        }

        .ventas-status-chip--warning {
            background: rgba(255, 193, 7, 0.18);
            color: #9a6b00;
            border-color: rgba(255, 193, 7, 0.3);
        }

        .ventas-status-chip--danger {
            background: rgba(220, 53, 69, 0.12);
            color: #b02a37;
            border-color: rgba(220, 53, 69, 0.24);
        }

        .ventas-status-chip--dark {
            background: rgba(52, 58, 64, 0.1);
            color: #343a40;
            border-color: rgba(52, 58, 64, 0.2);
        }

        .ventas-status-chip--muted {
            background: rgba(108, 117, 125, 0.1);
            color: #66707a;
            border-color: rgba(108, 117, 125, 0.22);
        }

        .ventas-items-modal__header {
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border-bottom: 1px solid rgba(32, 83, 154, 0.1);
            align-items: flex-start;
        }

        .ventas-items-modal__subtitle {
            margin-top: .25rem;
            color: #74839b;
            font-size: .85rem;
        }

        .ventas-items-modal__loading,
        .ventas-items-modal__error {
            padding: 1rem 1.25rem;
            color: #5d7396;
            font-size: .92rem;
        }

        .ventas-items-modal__error {
            color: #b02a37;
        }

        .ventas-items-table thead th {
            background: #f7f9fc;
            color: #38557f;
            border-bottom: 1px solid rgba(32, 83, 154, 0.1);
            font-size: .78rem;
            font-weight: 800;
            letter-spacing: .02em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .ventas-items-table td {
            vertical-align: top;
            border-top: 1px solid rgba(32, 83, 154, 0.08);
            padding-top: .9rem;
            padding-bottom: .9rem;
        }

        .ventas-item-kind {
            display: inline-flex;
            align-items: center;
            padding: .28rem .58rem;
            border-radius: 999px;
            background: rgba(32, 83, 154, 0.08);
            color: #20539a;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .02em;
        }

        .ventas-items-table__qty {
            display: inline-flex;
            min-width: 30px;
            height: 30px;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: rgba(254, 204, 54, 0.22);
            color: #7c5b00;
            font-weight: 800;
        }

        .ventas-items-table__total {
            color: #173b73;
            font-weight: 800;
        }

        .ventas-items-modal__footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .ventas-items-modal__summary {
            color: #173b73;
            font-weight: 800;
        }

        .ventas-table-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            background: #fbfcfe;
        }

        .ventas-table-footer__meta {
            color: #70839f;
            font-size: .86rem;
            font-weight: 600;
        }

        .ventas-table-footer__pagination .pagination {
            margin-bottom: 0;
        }

        .ventas-confirm-modal,
        .ventas-processing-overlay {
            position: fixed;
            inset: 0;
            z-index: 2055;
            opacity: 1;
            visibility: visible;
            transition: opacity .18s ease, visibility .18s ease;
        }

        .ventas-confirm-modal[aria-hidden="true"],
        .ventas-processing-overlay[aria-hidden="true"] {
            pointer-events: none;
            opacity: 0;
            visibility: hidden;
        }

        .ventas-confirm-modal__backdrop,
        .ventas-processing-overlay {
            background: rgba(15, 28, 52, 0.46);
            backdrop-filter: blur(6px);
        }

        .ventas-confirm-modal {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
        }

        .ventas-confirm-modal__panel {
            width: min(100%, 460px);
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 24px 70px rgba(15, 28, 52, 0.24);
            padding: 1.4rem;
            position: relative;
            z-index: 1;
        }

        .ventas-confirm-modal__eyebrow {
            font-size: .76rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #6a7f9e;
            margin-bottom: .55rem;
        }

        .ventas-confirm-modal__title {
            margin: 0 0 .55rem;
            color: #173b73;
            font-weight: 800;
        }

        .ventas-confirm-modal__message {
            margin: 0;
            color: #4c6285;
        }

        .ventas-confirm-modal__detail {
            margin-top: .85rem;
            padding: .9rem 1rem;
            border-radius: 14px;
            background: #f7f9fc;
            color: #667c9e;
            font-size: .9rem;
        }

        .ventas-confirm-modal__actions {
            display: flex;
            justify-content: flex-end;
            gap: .75rem;
            margin-top: 1.2rem;
        }

        .ventas-confirm-modal__field {
            margin-top: .9rem;
            text-align: left;
        }

        .ventas-confirm-modal__label {
            display: block;
            margin-bottom: .45rem;
            font-size: .86rem;
            font-weight: 700;
            color: #284572;
        }

        .ventas-confirm-modal__input {
            min-height: 44px;
            border-radius: 12px;
            border-color: #cfdcf4;
        }

        .ventas-confirm-modal__hint {
            display: block;
            margin-top: .45rem;
            color: #667c9e;
            font-size: .84rem;
        }

        .ventas-processing-overlay {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
        }

        .ventas-processing-overlay__card {
            width: min(100%, 360px);
            background: rgba(255, 255, 255, 0.98);
            border-radius: 24px;
            box-shadow: 0 24px 70px rgba(15, 28, 52, 0.24);
            padding: 1.5rem 1.3rem;
            text-align: center;
            display: grid;
            gap: .55rem;
            justify-items: center;
        }

        .ventas-processing-overlay__spinner {
            width: 54px;
            height: 54px;
            border-radius: 999px;
            border: 4px solid rgba(32, 83, 154, 0.14);
            border-top-color: #20539a;
            border-right-color: #fecc36;
            animation: ventasCajaSpin .9s linear infinite;
        }

        .ventas-processing-overlay__card strong {
            color: #173b73;
            font-size: 1.15rem;
        }

        .ventas-processing-overlay__card span {
            color: #5d7396;
        }

        @keyframes ventasCajaSpin {
            to {
                transform: rotate(360deg);
            }
        }

        @media (max-width: 1399.98px) {
            .ventas-summary-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 767.98px) {
            .ventas-summary-grid {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }

            .ventas-caja-card {
                flex-direction: column;
                align-items: flex-start;
            }

            .ventas-stat-card {
                min-height: auto;
            }

            .ventas-items-modal__footer {
                flex-direction: column;
                align-items: stretch;
            }

            .ventas-confirm-modal__actions {
                flex-direction: column-reverse;
            }

            .ventas-table-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .ventas-actions-grid {
                max-width: 100%;
            }
        }
    </style>
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('ventasFiltersForm');
            const pendingConsultForms = Array.from(document.querySelectorAll('form[data-pending-consult="true"]'));
            const cajaForms = Array.from(document.querySelectorAll('.ventas-caja-confirm-form'));
            const detailTriggers = Array.from(document.querySelectorAll('[data-ventas-detail-trigger="true"]'));
            const cajaConfirmModal = document.getElementById('ventasCajaConfirmModal');
            const cajaConfirmTitle = document.getElementById('ventasCajaConfirmTitle');
            const cajaConfirmMessage = document.getElementById('ventasCajaConfirmMessage');
            const cajaConfirmDetail = document.getElementById('ventasCajaConfirmDetail');
            const cajaCloseAmountField = document.getElementById('ventasCajaCloseAmountField');
            const cajaCloseAmountInput = document.getElementById('ventasCajaCloseAmountInput');
            const cajaConfirmCancel = document.getElementById('ventasCajaConfirmCancel');
            const cajaConfirmAccept = document.getElementById('ventasCajaConfirmAccept');
            const cajaProcessingOverlay = document.getElementById('ventasCajaProcessingOverlay');
            const cajaProcessingTitle = document.getElementById('ventasCajaProcessingTitle');
            const cajaProcessingText = document.getElementById('ventasCajaProcessingText');
            let pendingCajaForm = null;
            let isCajaSubmitting = false;

            pendingConsultForms
                .filter((pendingForm) => pendingForm.dataset.retryUncertainInvoice === 'true')
                .forEach((retryForm) => {
                    retryForm.addEventListener('submit', async (event) => {
                        if (retryForm.dataset.retryUncertainConfirmed === 'true') {
                            return;
                        }

                        event.preventDefault();
                        if (retryForm.dataset.retryConfirmationPending === 'true') {
                            return;
                        }
                        retryForm.dataset.retryConfirmationPending = 'true';

                        const message = 'SAFE consultará primero la misma orden en SEFE. Si ya existe una factura, la vinculará. Solo si SEFE confirma que no existe, reintentará esa orden con el pago ya registrado. No se realizará otro cobro.';
                        let confirmed = false;
                        if (window.Swal && typeof window.Swal.fire === 'function') {
                            const result = await window.Swal.fire({
                                icon: 'warning',
                                title: 'Verificar y reintentar factura',
                                text: message,
                                showCancelButton: true,
                                confirmButtonText: 'Verificar y reintentar',
                                cancelButtonText: 'Cancelar',
                                reverseButtons: true
                            });
                            confirmed = Boolean(result.isConfirmed);
                        } else {
                            confirmed = window.confirm(message);
                        }

                        retryForm.dataset.retryConfirmationPending = 'false';
                        if (!confirmed) {
                            return;
                        }

                        retryForm.dataset.retryUncertainConfirmed = 'true';
                        retryForm.requestSubmit();
                    });
                });

            if (!form) {
                return;
            }

            let searchTimer = null;
            let isSubmitting = false;
            const detailCache = new Map();

            const escapeHtml = (value) => String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            const isServiceReferenceCode = (reference) => {
                const normalized = String(reference || '').trim().toUpperCase();

                return normalized !== ''
                    && (normalized.startsWith('SRVE-')
                        || normalized.startsWith('SERV-')
                        || normalized.startsWith('SERVICIO-'));
            };

            const resolveItemReference = (item) => {
                const references = [
                    item.codigo_referencia,
                    item.resumen_origen?.codigo_detalle_enviado,
                    item.codigo_detalle_enviado,
                    item.codigo_paquete,
                    item.resumen_origen?.codigo_paquete,
                    item.resumen_origen?.codigo,
                    item.resumen_origen?.codigo_item,
                    item.codigo,
                    item.codigo_item,
                ].map((value) => String(value || '').trim()).filter(Boolean);

                return references.find((reference) => !isServiceReferenceCode(reference)) || 'Sin codigo de paquete';
            };

            const renderDetailRows = (items) => items.map((item) => {
                const itemTitle = String(item.titulo || 'Sin titulo').trim();
                const itemService = String(item.nombre_servicio || '').trim();
                const itemDest = String(item.nombre_destinatario || '').trim();
                const itemOrigin = String(item.origen_tipo || '').toLowerCase().replace(/[^a-z0-9]/g, '');
                const isManualConcept = itemOrigin.includes('conceptofacturacion');
                const manualVersion = item.tarifario_manual_referencia || item.resumen_origen?.tarifario_manual_referencia || {};
                const manualVersionLabel = isManualConcept
                    ? `Versión de referencia: ${manualVersion.version_codigo || 'Sin versión registrada'}${manualVersion.version_nombre ? ` · ${manualVersion.version_nombre}` : ''}`
                    : '';
                const itemReference = resolveItemReference(item);
                const base = window.BolivianNumber.format(item.monto_base || 0, 2);
                const extras = window.BolivianNumber.format(item.monto_extras || 0, 2);
                const total = window.BolivianNumber.format(item.total_linea || 0, 2);
                const qty = Number(item.cantidad || 0);

                return `
                    <tr>
                        <td>
                            <div class="ventas-table__primary">${escapeHtml(itemReference)}</div>
                        </td>
                        <td>
                            <div class="ventas-table__primary">${escapeHtml(itemTitle)}</div>
                            <div class="ventas-table__secondary">${escapeHtml(itemService || 'Sin servicio registrado')}</div>
                            <div class="ventas-table__secondary">${escapeHtml(itemDest || 'Sin destinatario')}</div>
                            ${manualVersionLabel ? `<div class="ventas-table__secondary">${escapeHtml(manualVersionLabel)}</div>` : ''}
                        </td>
                        <td class="text-center">
                            <span class="ventas-items-table__qty">${escapeHtml(qty)}</span>
                        </td>
                        <td class="text-right">Bs ${base}</td>
                        <td class="text-right">Bs ${extras}</td>
                        <td class="text-right ventas-items-table__total">Bs ${total}</td>
                    </tr>
                `;
            }).join('');

            const hydrateDetailModal = async (trigger) => {
                const targetSelector = trigger.getAttribute('data-target');
                const detailUrl = trigger.getAttribute('data-detail-url');
                const modal = targetSelector ? document.querySelector(targetSelector) : null;
                if (!modal || !detailUrl) {
                    return;
                }

                const loadingNode = modal.querySelector('.ventas-items-modal__loading');
                const errorNode = modal.querySelector('.ventas-items-modal__error');
                const tableWrap = modal.querySelector('.table-responsive');
                const tbody = modal.querySelector('[data-ventas-items-body="true"]');
                const summary = modal.querySelector('[data-ventas-items-summary="true"]');

                if (!tbody || !tableWrap) {
                    return;
                }

                if (detailCache.has(detailUrl)) {
                    const cached = detailCache.get(detailUrl);
                    tbody.innerHTML = renderDetailRows(cached.items || []);
                    if (summary) {
                        summary.textContent = `Total venta: Bs ${window.BolivianNumber.format(cached.cart?.total || 0, 2)}`;
                    }
                    if (loadingNode) {
                        loadingNode.hidden = true;
                    }
                    if (errorNode) {
                        errorNode.hidden = true;
                        errorNode.textContent = '';
                    }
                    tableWrap.hidden = false;
                    return;
                }

                if (loadingNode) {
                    loadingNode.hidden = false;
                }
                if (errorNode) {
                    errorNode.hidden = true;
                    errorNode.textContent = '';
                }
                tableWrap.hidden = true;

                try {
                    const response = await fetch(detailUrl, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                    });

                    const payload = await response.json();
                    if (!response.ok) {
                        throw new Error(payload.message || 'No se pudo cargar el detalle.');
                    }

                    detailCache.set(detailUrl, payload);
                    tbody.innerHTML = renderDetailRows(payload.items || []);
                    if (summary) {
                        summary.textContent = `Total venta: Bs ${window.BolivianNumber.format(payload.cart?.total || 0, 2)}`;
                    }
                    tableWrap.hidden = false;
                } catch (error) {
                    if (errorNode) {
                        errorNode.hidden = false;
                        errorNode.textContent = error instanceof Error ? error.message : 'No se pudo cargar el detalle de la venta.';
                    }
                } finally {
                    if (loadingNode) {
                        loadingNode.hidden = true;
                    }
                }
            };

            const submitFilters = () => {
                if (isSubmitting) {
                    return;
                }

                isSubmitting = true;
                form.submit();
            };

            form.querySelectorAll('[data-auto-submit="change"]').forEach(function (field) {
                field.addEventListener('change', submitFilters);
            });

            form.querySelectorAll('[data-auto-submit="search"]').forEach(function (field) {
                field.addEventListener('input', function () {
                    window.clearTimeout(searchTimer);
                    searchTimer = window.setTimeout(submitFilters, 450);
                });

                field.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        window.clearTimeout(searchTimer);
                        submitFilters();
                    }
                });
            });

            detailTriggers.forEach((trigger) => {
                trigger.addEventListener('click', function () {
                    hydrateDetailModal(trigger);
                });
            });

            const openCajaConfirm = (targetForm) => {
                if (!(targetForm instanceof HTMLFormElement) || !cajaConfirmModal) {
                    targetForm?.submit();
                    return;
                }

                const confirmTitle = String(
                    targetForm.getAttribute('data-confirm-title')
                    || targetForm.dataset.confirmTitle
                    || 'Confirmar accion'
                );
                const confirmMessage = String(
                    targetForm.getAttribute('data-confirm-message')
                    || targetForm.dataset.confirmMessage
                    || 'Esta accion actualizara el estado de la caja diaria.'
                );
                const confirmDetail = String(
                    targetForm.getAttribute('data-confirm-detail')
                    || targetForm.dataset.confirmDetail
                    || ''
                ).trim();
                const confirmCta = String(
                    targetForm.getAttribute('data-confirm-cta')
                    || targetForm.dataset.confirmCta
                    || 'Confirmar'
                );
                const requiresCloseAmount = String(
                    targetForm.getAttribute('data-requires-close-amount')
                    || targetForm.dataset.requiresCloseAmount
                    || ''
                ) === 'true';
                const suggestedCloseAmount = String(
                    targetForm.getAttribute('data-close-amount-suggested')
                    || targetForm.dataset.closeAmountSuggested
                    || '0.00'
                );

                pendingCajaForm = targetForm;
                if (cajaConfirmTitle) {
                    cajaConfirmTitle.textContent = confirmTitle;
                }
                if (cajaConfirmMessage) {
                    cajaConfirmMessage.textContent = confirmMessage;
                }
                if (cajaConfirmDetail) {
                    cajaConfirmDetail.textContent = confirmDetail;
                    cajaConfirmDetail.hidden = confirmDetail === '';
                }
                if (cajaConfirmAccept) {
                    cajaConfirmAccept.textContent = confirmCta;
                }
                if (cajaCloseAmountField) {
                    cajaCloseAmountField.hidden = !requiresCloseAmount;
                }
                if (cajaCloseAmountInput) {
                    cajaCloseAmountInput.value = suggestedCloseAmount;
                }

                cajaConfirmModal.setAttribute('aria-hidden', 'false');
                window.setTimeout(() => {
                    if (requiresCloseAmount && cajaCloseAmountInput) {
                        cajaCloseAmountInput.focus();
                        cajaCloseAmountInput.select();
                        return;
                    }

                    cajaConfirmAccept?.focus();
                }, 30);
            };

            const closeCajaConfirm = () => {
                pendingCajaForm = null;
                if (!cajaConfirmModal) {
                    return;
                }
                cajaConfirmModal.setAttribute('aria-hidden', 'true');
                if (cajaCloseAmountField) {
                    cajaCloseAmountField.hidden = true;
                }
            };

            const setCajaProcessing = (active, targetForm = null) => {
                isCajaSubmitting = active;

                cajaForms.forEach((candidate) => {
                    const button = candidate.querySelector('button[type="submit"]');
                    candidate.classList.toggle('is-submitting', active && candidate === targetForm);
                    if (button instanceof HTMLButtonElement) {
                        button.dataset.originalText = button.dataset.originalText || button.textContent.trim();
                        button.disabled = active;
                        button.textContent = active && candidate === targetForm
                            ? 'Procesando...'
                            : (button.dataset.originalText || button.textContent);
                    }
                });

                if (cajaConfirmAccept instanceof HTMLButtonElement) {
                    cajaConfirmAccept.disabled = active;
                }
                if (cajaConfirmCancel instanceof HTMLButtonElement) {
                    cajaConfirmCancel.disabled = active;
                }

                if (cajaProcessingOverlay) {
                    cajaProcessingOverlay.hidden = !active;
                    cajaProcessingOverlay.setAttribute('aria-hidden', active ? 'false' : 'true');
                }

                if (active && targetForm instanceof HTMLFormElement) {
                    const processingTitle = String(
                        targetForm.getAttribute('data-processing-title')
                        || targetForm.dataset.processingTitle
                        || 'Procesando caja'
                    );
                    const processingText = String(
                        targetForm.getAttribute('data-processing-text')
                        || targetForm.dataset.processingText
                        || 'Espera un momento...'
                    );

                    if (cajaProcessingTitle) {
                        cajaProcessingTitle.textContent = processingTitle;
                    }
                    if (cajaProcessingText) {
                        cajaProcessingText.textContent = processingText;
                    }
                } else {
                    if (cajaProcessingTitle) {
                        cajaProcessingTitle.textContent = 'Procesando caja';
                    }
                    if (cajaProcessingText) {
                        cajaProcessingText.textContent = 'Espera un momento...';
                    }
                }
            };

            cajaForms.forEach((targetForm) => {
                targetForm.addEventListener('submit', (event) => {
                    if (isCajaSubmitting) {
                        event.preventDefault();
                        return;
                    }

                    event.preventDefault();
                    openCajaConfirm(targetForm);
                });
            });

            cajaConfirmCancel?.addEventListener('click', closeCajaConfirm);
            cajaConfirmAccept?.addEventListener('click', () => {
                if (!(pendingCajaForm instanceof HTMLFormElement)) {
                    closeCajaConfirm();
                    return;
                }

                if (cajaCloseAmountField && !cajaCloseAmountField.hidden) {
                    const hiddenInput = pendingCajaForm.querySelector('[data-caja-close-amount-hidden]');
                    const enteredValue = cajaCloseAmountInput ? cajaCloseAmountInput.value.trim() : '';

                    if (enteredValue === '' || Number.isNaN(Number(enteredValue)) || Number(enteredValue) < 0) {
                        cajaCloseAmountInput?.focus();
                        return;
                    }

                    if (hiddenInput instanceof HTMLInputElement) {
                        hiddenInput.value = Number(enteredValue).toFixed(2);
                    }
                }

                const targetForm = pendingCajaForm;
                closeCajaConfirm();
                setCajaProcessing(true, targetForm);
                targetForm.submit();
            });

            cajaConfirmModal?.addEventListener('click', (event) => {
                const target = event.target;
                if (target instanceof HTMLElement && target.dataset.closeVentasCajaConfirm === 'true' && !isCajaSubmitting) {
                    closeCajaConfirm();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && cajaConfirmModal?.getAttribute('aria-hidden') === 'false' && !isCajaSubmitting) {
                    closeCajaConfirm();
                }
            });

            window.addEventListener('pageshow', () => {
                setCajaProcessing(false);
            });

        });
    </script>
@stop



