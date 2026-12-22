@extends('adminlte::page')

@section('title', !empty($isRegionalKardex) ? 'Kardex por Sucursal' : 'Kardex de facturación')

@section('content_header')
@stop

@section('content')
    @php
        $isRegionalKardex = (bool) ($isRegionalKardex ?? false);
        $cashierOptions = collect($cashierOptions ?? []);
        $selectedCashierIds = collect($selectedCashierIds ?? [])->map(fn ($id) => (string) $id)->all();
        $kardexIndexRoute = $isRegionalKardex ? 'mis-ventas.kardex-regional' : 'mis-ventas.kardex';
        $kardexPdfRoute = $isRegionalKardex ? 'mis-ventas.kardex-regional.export.pdf' : 'mis-ventas.kardex.export.pdf';
        $kardexExcelRoute = $isRegionalKardex ? 'mis-ventas.kardex-regional.export.excel' : 'mis-ventas.kardex.export.excel';
        $baseParams = [
            'q' => $filters['q'] ?? '',
            'estado_emision' => $filters['estado_emision'] ?? 'all',
            'from' => $filters['from'] ?? now()->toDateString(),
            'to' => $filters['to'] ?? now()->toDateString(),
        ];
        $manualDeliveryTicketRoute = $isRegionalKardex
            ? 'mis-ventas.kardex-regional.ticket-manual'
            : 'mis-ventas.kardex.ticket-manual';
    @endphp

    <div class="kardex-page">
        @if(!empty($kardexError))
            <div class="alert alert-warning">{{ $kardexError }}</div>
        @endif
        @if($isRegionalKardex && !empty($kardexPartialWarning))
            <div class="alert alert-warning">No se pudieron consultar las ventas de algunos cajeros de esta sucursal. El Kardex puede estar incompleto; actualiza la página para volver a consultar.</div>
        @endif
        @if(!$isRegionalKardex && !empty($kardexPartialWarning))
            <div class="alert alert-warning">{{ $kardexPartialWarning }}</div>
        @endif
        <form method="GET" action="{{ route($kardexIndexRoute) }}" id="kardexReportForm" class="card kardex-filter-card">
            <div class="card-body">
                <input type="hidden" name="scope" value="{{ $isRegionalKardex ? 'branch_kardex' : 'own' }}">
                @if($isRegionalKardex)
                    <input type="hidden" name="cashier_filter_applied" value="1">
                    <div class="kardex-cashier-filter mb-3">
                        <div class="kardex-cashier-filter__header">
                            <div>
                                <strong>Filtrar por cartero</strong>
                                <span><span id="kardexCashierSelectedCount">{{ count($selectedCashierIds) }}</span> de {{ $cashierOptions->count() }} seleccionados</span>
                            </div>
                            <div class="kardex-cashier-filter__actions">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="kardexCashierSelectAll">Seleccionar todos</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="kardexCashierClear">Limpiar selección</button>
                            </div>
                        </div>
                        @if($cashierOptions->isEmpty())
                            <div class="text-muted small">No hay carteros habilitados para consultar en esta sucursal.</div>
                        @else
                            <div class="kardex-cashier-filter__list" role="group" aria-label="Carteros incluidos en el Kardex">
                                @foreach($cashierOptions as $cashier)
                                    <label class="kardex-cashier-option">
                                        <input type="checkbox" name="cashier_ids[]" value="{{ $cashier->id }}" @checked(in_array((string) $cashier->id, $selectedCashierIds, true))>
                                        <span>{{ $cashier->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
                <div class="row align-items-end">
                    <div class="col-lg-3 col-md-6 mb-3"><label for="from">Desde</label><input type="date" id="from" name="from" value="{{ $baseParams['from'] }}" class="form-control"></div>
                    <div class="col-lg-3 col-md-6 mb-3"><label for="to">Hasta</label><input type="date" id="to" name="to" value="{{ $baseParams['to'] }}" class="form-control"></div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <label for="estado_emision">Estado factura</label>
                        <select id="estado_emision" name="estado_emision" class="form-control">
                            @foreach(['all' => 'Todos', 'FACTURADA' => 'Facturada', 'PENDIENTE' => 'Pendiente', 'RECHAZADA' => 'Rechazada', 'ANULADA' => 'Anulada', 'PENDIENTE_ANULACION' => 'Pendiente de anulación', 'ANULACION_OBSERVADA' => 'Anulación observada', 'NO_APLICA' => 'No aplica QR', 'ERROR' => 'Error'] as $value => $label)
                                <option value="{{ $value }}" @selected($baseParams['estado_emision'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3"><label for="q">Buscar</label><input type="search" id="q" name="q" value="{{ $baseParams['q'] }}" class="form-control" placeholder="Factura, guía o destino"></div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center mt-2">
                    <div class="kardex-downloads">
                        <button type="submit" formaction="{{ route($kardexPdfRoute) }}" class="btn btn-danger" data-kardex-download="pdf" data-kardex-download-label="PDF" data-pdf-modal-ignore @disabled(!empty($kardexError))><i class="fas fa-file-pdf mr-1"></i> {{ $isRegionalKardex ? 'Kardex por Sucursal PDF' : 'Kardex PDF' }}</button>
                        <button type="submit" formaction="{{ route($kardexExcelRoute) }}" class="btn btn-success" data-kardex-download="excel" data-kardex-download-label="Excel" data-pdf-modal-ignore @disabled(!empty($kardexError))><i class="fas fa-file-excel mr-1"></i> {{ $isRegionalKardex ? 'Kardex por Sucursal Excel' : 'Kardex Excel' }}</button>
                        @unless($isRegionalKardex)
                            <button type="submit" formaction="{{ route('mis-ventas.export.pdf') }}" class="btn btn-outline-primary" data-kardex-download="pdf" data-kardex-download-label="PDF Mis ventas" data-pdf-modal-ignore><i class="fas fa-file-pdf mr-1"></i> PDF Mis ventas</button>
                        @else
                            <button type="submit" formaction="{{ route('ventas-sucursal.export.pdf') }}" class="btn btn-outline-primary" data-kardex-download="pdf" data-kardex-download-label="PDF Mis ventas" data-pdf-modal-ignore><i class="fas fa-file-pdf mr-1"></i> PDF Mis ventas
                            </button>
                        @endunless
                        <button type="button" class="btn btn-outline-primary kardex-manual-ticket-trigger" id="kardexManualTicketOpen"><i class="fas fa-box-open mr-1" aria-hidden="true"></i>Ticket de entrega manual</button>
                        @if($isRegionalKardex && auth()->user()?->can('mis-ventas.kardex-regional'))
                            <a href="{{ route('ventas-sucursal.index', [
                                'from' => $baseParams['from'],
                                'to' => $baseParams['to'],
                                'estado_emision' => $baseParams['estado_emision'],
                                'q' => $baseParams['q'],
                                'per_page' => 100,
                                'cashier_filter_applied' => 1,
                                'cashier_ids' => $selectedCashierIds,
                            ]) }}" class="btn btn-outline-primary">
                                <i class="fas fa-users mr-1"></i> Mis ventas de cajeros seleccionados
                            </a>
                        @endif
                    </div>
                    <div class="mt-2 mt-md-0">
                        <a href="{{ route($kardexIndexRoute) }}" class="btn btn-outline-secondary">Limpiar</a>
                        <button type="submit" formaction="{{ route($kardexIndexRoute) }}" class="btn btn-primary"><i class="fas fa-search mr-1"></i> Filtrar</button>
                    </div>
                </div>
            </div>
        </form>
        @if($isRegionalKardex)
            <p class="text-muted small mt-n2 mb-3">Los movimientos se agrupan automáticamente en Admisiones y Entregas. Incluye {{ number_format(count($selectedCashierIds)) }} de {{ number_format((int) ($availableSucursalCashierCount ?? 0)) }} carteros de {{ $officePostal }} y mantiene separado el detalle de cada persona.</p>
        @else
            <p class="text-muted small mt-n2 mb-3">Los movimientos se agrupan automáticamente en Admisiones y Entregas. El Kardex contabiliza cobros QR confirmados; los QR pendientes de pago se consultan en Mis ventas.</p>
        @endif

        @if(empty($kardexError))
        <div class="row kardex-summary-row">
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card kardex-summary-card--sales"><span>Ventas cobradas</span><strong>{{ number_format((int) data_get($paymentMetrics, 'ventasCobradas', 0)) }}</strong><small>Bs {{ number_format((float) data_get($paymentMetrics, 'montoVentasCobradas', 0), 2, ',', '.') }} · incluye {{ number_format((int) data_get($paymentMetrics, 'ventasContingencia', 0)) }} en contingencia</small></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card"><span>Registros del rango</span><strong>{{ number_format($totalVentas) }}</strong><small>Bs {{ number_format($totalImporte, 2, ',', '.') }} · incluye registros no cobrados</small></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card kardex-summary-card--payments"><span>Efectivo</span><strong>{{ number_format($ventasEfectivo) }}</strong><small>Bs {{ number_format($montoEfectivo, 2, ',', '.') }}</small></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card kardex-summary-card--payments"><span>Pago QR confirmado</span><strong>{{ number_format($ventasQrPagadas) }}</strong><small>Bs {{ number_format($montoQr, 2, ',', '.') }}</small></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card kardex-summary-card--payments"><span>Tarjeta NFC confirmada</span><strong>{{ number_format($ventasTarjetaPagadas) }}</strong><small>Bs {{ number_format($montoTarjeta, 2, ',', '.') }}</small></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card"><span>Filas visibles</span><strong>{{ number_format($visibleRows->count()) }}</strong></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card"><span>Peso total</span><strong>{{ number_format($totalPeso, 3, ',', '.') }} kg</strong></div></div>
            <div class="col-md-4 col-sm-6 mb-3"><div class="kardex-summary-card"><span>Anuladas</span><strong class="text-danger">{{ number_format($totalAnuladas) }}</strong></div></div>
        </div>

        <div class="card kardex-report-card">
            <div class="card-header kardex-history-header">
                <div class="kardex-history-header__title">
                    <h3>{{ $isRegionalKardex ? 'Kardex por Sucursal' : 'Historial de Ventas' }}</h3>
                    <p>{{ $isRegionalKardex ? 'Detalle de emisiones de las cuentas de facturación asignadas a la sucursal ' . $officePostal . '.' : 'Detalle de emisiones registradas para tu cuenta.' }}</p>
                </div>
                <div class="kardex-history-header__count">
                    <strong>{{ number_format((int) $totalVentas) }} {{ (int) $totalVentas === 1 ? 'registro' : 'registros' }}</strong>
                    <span>{{ $totalVentas > 0 ? 'Mostrando 1 a ' . number_format((int) $totalVentas) : 'Sin registros visibles' }}</span>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive kardex-table-wrap">
                    <table class="table table-sm table-hover kardex-table mb-0">
                        <colgroup>
                            <col style="width:3%"><col style="width:7%"><col style="width:5%"><col style="width:5%"><col style="width:13%"><col style="width:14%"><col style="width:5%"><col style="width:15%"><col style="width:8%"><col style="width:8%"><col style="width:9%"><col style="width:8%">
                        </colgroup>
                        <thead>
                            <tr><th>N°</th><th>FECHA</th><th>CANTIDAD</th><th>REGIONAL</th><th>TIPO DE CORRESPONDENCIA</th><th>CÓDIGO DE ENVÍO</th><th>PESO</th><th class="kardex-table__location-heading">PAÍS/CIUDAD DE DESTINO<br>/ CIUDAD DE ORIGEN</th><th title="Admisión: envío aceptado en origen para despacho. Entrega: envío recibido del exterior para el destinatario.">OPERACIÓN</th><th>MEDIO DE PAGO</th><th>N° FACTURA</th><th>IMPORTE</th></tr>
                        </thead>
                        <tbody>
                            @forelse($visibleRows as $rowIndex => $row)
                                @php
                                    $saleGroupKey = trim((string) data_get($row, 'venta_group_key', ''));
                                    $previousSaleGroupKey = trim((string) data_get($visibleRows->get($rowIndex - 1), 'venta_group_key', ''));
                                    $nextSaleGroupKey = trim((string) data_get($visibleRows->get($rowIndex + 1), 'venta_group_key', ''));
                                    $operationGroupLabel = strtoupper(trim((string) data_get($row, 'operacion_grupo', 'ADMISIONES')));
                                    $previousOperationGroupLabel = strtoupper(trim((string) data_get($visibleRows->get($rowIndex - 1), 'operacion_grupo', '')));
                                    $isOperationGroupStart = !$isRegionalKardex && ($rowIndex === 0 || $operationGroupLabel !== $previousOperationGroupLabel);
                                    $isMultiDetailSale = $saleGroupKey !== '' && (int) data_get($row, 'venta_detalles_total', 1) > 1;
                                    $isSaleStart = $saleGroupKey !== '' && $previousSaleGroupKey !== $saleGroupKey;
                                    $isSaleGroupStart = $saleGroupKey !== '' && $previousSaleGroupKey !== $saleGroupKey;
                                    $isSaleGroupEnd = $saleGroupKey !== '' && $nextSaleGroupKey !== $saleGroupKey;

                                    $invoiceStatus = strtoupper(trim((string) data_get($row, 'estado_emision', '')));
                                    $paymentMethod = strtolower(trim((string) data_get($row, 'metodo_pago', '')));
                                    $paymentStatus = strtolower(trim((string) data_get($row, 'estado_pago', '')));
                                    $saleReference = strtoupper(trim((string) data_get($row, 'venta_referencia', '')));
                                    $qhantuyPaymentMethod = strtoupper(trim((string) data_get($row, 'qhantuy_payment_method', '')));
                                    $isCardPayment = $qhantuyPaymentMethod === 'T2P' || $paymentMethod === 'tarjeta';
                                    $isQrPayment = $isCardPayment || $paymentMethod === 'qr'
                                        || trim((string) data_get($row, 'qr_transaction_id', '')) !== ''
                                        || str_starts_with($saleReference, 'VQ-')
                                        || str_starts_with($saleReference, 'VQC-');
                                    $isManualDelivery = (bool) data_get($row, 'es_entrega_manual', false)
                                        || strtoupper(trim((string) data_get($row, 'origen_venta_tipo', ''))) === 'ENTREGA_MANUAL';
                                    $isOfficialSale = strtolower(trim((string) data_get($row, 'canal_emision', ''))) === 'oficial'
                                        || str_starts_with($saleReference, 'OFI-')
                                        || strtoupper(trim((string) data_get($row, 'cliente', ''))) === 'ENVIO OFICIAL';
                                    $isAnnulledSale = (bool) data_get($row, 'es_anulada');
                                    $cartId = (int) data_get($row, 'venta_id', 0);
                                    $pdfUrl = trim((string) data_get($row, 'pdf_url', ''));
                                    $invoiceNumber = trim((string) data_get($row, 'numero_factura', ''));
                                    $hasInvoiceNumber = !in_array($invoiceNumber, ['', '-', 'S/N'], true);
                                    $isFiscalContingency = $invoiceStatus === 'PENDIENTE'
                                        && strtoupper(trim((string) data_get($row, 'estado_sufe', ''))) === 'CONTINGENCIA_CREADA';
                                    $isProcessedWithoutInvoice = in_array($invoiceNumber, ['', '-', 'S/N'], true)
                                        && $invoiceStatus !== 'FACTURADA'
                                        && str_contains(strtoupper((string) data_get($row, 'mensaje_emision', '')), 'PROCESADO');
                                    $queryReference = $isQrPayment
                                        ? (trim((string) data_get($row, 'qr_transaction_id', '')) ?: trim((string) data_get($row, 'codigo_seguimiento', '')))
                                        : (trim((string) data_get($row, 'codigo_seguimiento_fiscal', '')) ?: trim((string) data_get($row, 'codigo_seguimiento', '')));
                                    $qrPaidStates = ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'];
                                    $isQrPaid = in_array($paymentStatus, $qrPaidStates, true);
                                    $canQuerySale = !$isAnnulledSale
                                        && $invoiceStatus !== 'FACTURADA'
                                        && $cartId > 0
                                        && !($isQrPayment && $paymentStatus === 'cancelado')
                                        && ($queryReference !== '' || $isQrPayment || $invoiceStatus === 'PENDIENTE');
                                    $canRecoverInvoice = !$isAnnulledSale
                                        && $invoiceStatus === 'FACTURADA'
                                        && $pdfUrl === ''
                                        && $cartId > 0
                                        && $queryReference !== '';
                                    $showQueryAction = $canQuerySale || $canRecoverInvoice;
                                    $autoEmitInvoice = $isQrPayment
                                        && $isQrPaid
                                        && in_array($invoiceStatus, ['', 'NO_APLICA'], true)
                                        && !$isAnnulledSale;
                                    $retryUncertainPaidQrInvoice = $isQrPayment
                                        && $isQrPaid
                                        && $invoiceStatus === 'EMISION_INCIERTA'
                                        && trim((string) data_get($row, 'qr_transaction_id', '')) !== ''
                                        && !$isAnnulledSale;
                                    $queryActionLabel = match (true) {
                                        $retryUncertainPaidQrInvoice => 'Reintentar factura',
                                        $canRecoverInvoice => 'Consultar factura',
                                        $isQrPayment && $paymentStatus === 'pendiente' => 'Ver QR',
                                        $autoEmitInvoice => 'Emitir factura',
                                        $invoiceStatus === 'PENDIENTE' && $hasInvoiceNumber => 'Consultar estado fiscal',
                                        $isQrPayment && $isQrPaid && $invoiceStatus !== 'FACTURADA' => 'Consultar estado',
                                        $isProcessedWithoutInvoice => 'Consultar estado',
                                        $invoiceStatus === 'PENDIENTE' => 'Actualizar estado',
                                        default => 'Consultar',
                                    };
                                    $queryActionRoute = $isQrPayment && $paymentStatus === 'pendiente'
                                        ? route('facturacion.cart.ver-qr')
                                        : route('facturacion.cart.consultar');

                                    $paymentLabel = (bool) data_get($row, 'es_cuenta_por_cobrar')
                                        ? 'CUENTA POR COBRAR'
                                        : ($isManualDelivery
                                            ? 'ENTREGA MANUAL'
                                            : ($isOfficialSale
                                            ? 'REGISTRO OFICIAL'
                                            : ($isCardPayment ? 'TARJETA NFC' : ($isQrPayment ? 'QR' : 'EFECTIVO'))));
                                    $paymentNote = (bool) data_get($row, 'es_cuenta_por_cobrar')
                                        ? 'No suma a caja'
                                        : ($isManualDelivery
                                            ? 'Sin factura · sin importe'
                                            : ($isQrPayment
                                            ? ($paymentStatus === 'cancelado' ? 'Cancelado · fuera de caja' : ($isQrPaid ? 'Confirmado · fuera de caja' : 'Pendiente · fuera de caja'))
                                            : ($isOfficialSale ? 'Registro interno' : 'Cobro en caja')));
                                    $billingLabel = $isFiscalContingency ? 'CONTINGENCIA FISCAL' : match ($invoiceStatus) {
                                        'FACTURADA' => $isCardPayment ? 'TARJETA PAGADA Y FACTURADA' : ($isQrPayment ? 'QR PAGADO Y FACTURADO' : 'FACTURADA'),
                                        'PENDIENTE' => $isCardPayment && $isQrPaid
                                            ? 'TARJETA PAGADA · FACTURA EN PROCESO'
                                            : ($isQrPayment && $isQrPaid ? 'QR PAGADO · FACTURA EN PROCESO' : 'PENDIENTE'),
                                        'RECHAZADA' => 'RECHAZADA',
                                        'ANULADA', 'ANULADO' => 'ANULADA',
                                        'PENDIENTE_ANULACION' => 'PENDIENTE DE ANULACIÓN',
                                        'ANULACION_OBSERVADA' => 'ANULACIÓN OBSERVADA',
                                        'NO_APLICA' => $isQrPayment
                                            ? ($paymentStatus === 'cancelado'
                                                ? ($isCardPayment ? 'TARJETA ANULADA' : 'QR ANULADO')
                                                : ($isQrPaid ? ($isCardPayment ? 'TARJETA PAGADA' : 'QR PAGADO') : ($isCardPayment ? 'TARJETA PENDIENTE' : 'QR PENDIENTE')))
                                            : 'NO APLICA',
                                        'ERROR' => 'ERROR',
                                        default => $invoiceStatus !== '' ? str_replace('_', ' ', $invoiceStatus) : 'SIN ESTADO',
                                    };
                                    $billingClass = match (true) {
                                        $invoiceStatus === 'FACTURADA' || ($invoiceStatus === 'NO_APLICA' && $isQrPayment && $isQrPaid) => 'success',
                                        in_array($invoiceStatus, ['PENDIENTE', 'PENDIENTE_ANULACION'], true) => 'warning',
                                        in_array($invoiceStatus, ['RECHAZADA', 'ANULADA', 'ANULADO', 'ANULACION_OBSERVADA'], true) => 'danger',
                                        $invoiceStatus === 'ERROR' => 'dark',
                                        default => 'muted',
                                    };
                                    $saleStateLabel = $isQrPayment && $paymentStatus === 'cancelado'
                                        ? 'ANULADO'
                                        : strtoupper(trim((string) data_get($row, 'estado_venta_label', 'SIN ESTADO')));
                                    $saleStateClass = $isAnnulledSale
                                        ? 'danger'
                                        : (in_array($saleStateLabel, ['ANULADO', 'PENDIENTE DE PAGO', 'BORRADOR'], true)
                                            ? (str_contains($saleStateLabel, 'ANULADO') ? 'danger' : 'warning')
                                            : ($saleStateLabel === 'EMITIDO' ? 'primary' : 'muted'));
                                    $customerName = trim((string) data_get($row, 'cliente', '')) ?: 'SIN NOMBRE';
                                    $customerDocument = trim((string) data_get($row, 'numero_documento', ''));
                                @endphp
                                @if($isOperationGroupStart)
                                    <tr class="kardex-table__operation-heading"><td colspan="12">{{ $operationGroupLabel }}</td></tr>
                                @endif
                                @if($isSaleStart)
                                    <tr class="kardex-table__sale-label {{ $saleGroupKey !== '' ? 'kardex-table__sale-label--grouped' : '' }}">
                                        <td colspan="12">
                                            <div class="kardex-sale-summary">
                                                <div class="kardex-sale-summary__identity">
                                                    <div class="kardex-sale-summary__customer-line">
                                                        <strong>{{ $customerName }}@if($customerDocument !== '') - {{ $customerDocument }}@endif</strong>
                                                    </div>
                                                </div>
                                                <div class="kardex-sale-summary__statuses">
                                                    <div class="kardex-sale-summary__item">
                                                        <span title="Método de pago" class="kardex-sale-summary__chip kardex-sale-summary__chip--{{ $isCardPayment ? 'card' : ($isQrPayment ? 'qr' : 'neutral') }}"><i class="fas {{ (bool) data_get($row, 'es_cuenta_por_cobrar') ? 'fa-file-invoice-dollar' : ($isOfficialSale ? 'fa-clipboard-list' : ($isCardPayment ? 'fa-credit-card' : ($isQrPayment ? 'fa-qrcode' : 'fa-money-bill-wave'))) }}" aria-hidden="true"></i>{{ $paymentLabel }}</span>
                                                        @if(!in_array($paymentNote, ['Cobro en caja', 'Confirmado · fuera de caja'], true))<small>{{ $paymentNote }}</small>@endif
                                                    </div>
                                                    <div class="kardex-sale-summary__item">
                                                        <span title="Estado de facturación" class="kardex-sale-summary__chip kardex-sale-summary__chip--{{ $billingClass }}"><i class="fas fa-file-invoice" aria-hidden="true"></i>{{ $billingLabel }}</span>
                                                    </div>
                                                    <div class="kardex-sale-summary__item">
                                                        <span title="Estado de venta" class="kardex-sale-summary__chip kardex-sale-summary__chip--{{ $saleStateClass }}"><i class="fas {{ $saleStateClass === 'danger' ? 'fa-times-circle' : ($saleStateClass === 'warning' ? 'fa-clock' : 'fa-check-circle') }}" aria-hidden="true"></i>{{ $saleStateLabel }}</span>
                                                    </div>
                                                </div>
                                                <div class="kardex-sale-summary__actions">
                                                    <div class="kardex-sale-summary__buttons">
                                                        @if($showQueryAction)
                                                            <form method="POST" action="{{ $queryActionRoute }}" class="kardex-sale-summary__action-form" @if($invoiceStatus === 'PENDIENTE' || $isQrPayment) data-pending-consult="true" @endif @if($retryUncertainPaidQrInvoice) data-retry-uncertain-invoice="true" @endif>
                                                                @csrf
                                                                <input type="hidden" name="cart_id" value="{{ $cartId }}">
                                                                <input type="hidden" name="codigo_seguimiento" value="{{ $queryReference }}">
                                                                @if($autoEmitInvoice)<input type="hidden" name="auto_emit_invoice" value="1">@endif
                                                                @if($retryUncertainPaidQrInvoice)<input type="hidden" name="reintentar_si_no_encontrada" value="1">@endif
                                                                <button type="submit" class="kardex-sale-summary__button kardex-sale-summary__button--primary">{{ $queryActionLabel }}</button>
                                                            </form>
                                                        @endif
                                                        @if($pdfUrl !== '' && !$isAnnulledSale)
                                                            <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="kardex-sale-summary__button"><i class="fas fa-file-pdf" aria-hidden="true"></i>Factura original</a>
                                                            <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('facturacion.factura-con-firma', now()->addDay(), array_filter(['url' => $pdfUrl, 'cart_id' => $cartId, 'source_user_id' => data_get($row, 'origen_usuario_id')])) }}" target="_blank" rel="noopener" class="kardex-sale-summary__button"><i class="fas fa-receipt" aria-hidden="true"></i>Factura ticket</a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                                <tr class="kardex-table__row {{ data_get($row, 'es_anulada') ? 'kardex-table__row-annulled' : '' }} {{ $saleGroupKey !== '' ? 'kardex-table__row-sale-group' : '' }} {{ $isSaleGroupStart ? 'kardex-table__row-sale-start' : '' }} {{ $isSaleGroupEnd ? 'kardex-table__row-sale-end' : '' }}">
                                    <td class="kardex-cell-number">{{ data_get($row, 'nro') }}</td>
                                    <td class="kardex-cell-date">{{ data_get($row, 'fecha') }}</td>
                                    <td class="kardex-cell-quantity">{{ number_format((int) data_get($row, 'cantidad', 0)) }}</td>
                                    <td class="kardex-cell-origin"><span>{{ data_get($row, 'origen') }}</span></td>
                                    @if(data_get($row, 'es_casilla'))
                                        <td colspan="4" class="text-center kardex-table__casilla">
                                            <div class="kardex-table__casilla-detail">
                                                <strong>{{ data_get($row, 'tipo_correspondencia') }}</strong>
                                                @if(trim((string) data_get($row, 'detalle_casilla', '')) !== '')
                                                    <span>{{ data_get($row, 'detalle_casilla') }}</span>
                                                @endif
                                            </div>
                                        </td>
                                    @else
                                        <td class="kardex-table__service">{{ data_get($row, 'tipo_correspondencia') }}</td>
                                        <td class="kardex-code {{ trim((string) data_get($row, 'guia_casilla', '')) === '-' ? 'kardex-code--empty' : '' }}"><span>{{ data_get($row, 'guia_casilla') }}</span></td>
                                        <td class="kardex-table__weight">{{ data_get($row, 'peso') !== null && data_get($row, 'peso') !== '' ? number_format((float) data_get($row, 'peso'), 3, ',', '.') : '' }}</td>
                                        <td class="kardex-table__destination">
                                            <span>{{ data_get($row, 'pais_ciudad') }}</span>
                                            @if(trim((string) data_get($row, 'ubicacion_tipo', '')) !== '')
                                                <small>{{ data_get($row, 'ubicacion_tipo') }}</small>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="kardex-table__delivery">
                                        @php($deliveryMode = (string) data_get($row, 'modalidad_entrega', '-'))
                                        @php($deliveryClass = match ($deliveryMode) {
                                            'ADMISIÓN' => 'kardex-table__delivery--admission',
                                            'ENTREGA' => 'kardex-table__delivery--non-domiciliary',
                                            'DISTRIBUCIÓN DOMICILIARIA' => 'kardex-table__delivery--domiciliary',
                                            'DISTRIBUCIÓN NO DOMICILIARIA' => 'kardex-table__delivery--non-domiciliary',
                                            default => 'kardex-table__delivery--empty',
                                        })
                                        @if($deliveryMode !== '-')
                                            <span class="{{ $deliveryClass }}" title="{{ data_get($row, 'operacion_detalle') }}">{{ $deliveryMode }}</span>
                                            @if(trim((string) data_get($row, 'operacion_detalle', '')) !== '')
                                                <small class="kardex-table__operation-detail">{{ data_get($row, 'operacion_detalle') }}</small>
                                            @endif
                                        @else
                                            <span class="kardex-table__delivery--empty">-</span>
                                        @endif
                                    </td>
                                    <td class="kardex-table__payment">{{ data_get($row, 'metodo_pago_label', 'EFECTIVO') }}</td>
                                    <td class="kardex-table__invoice {{ data_get($row, 'es_anulada') ? 'kardex-table__annulled' : '' }}">{{ data_get($row, 'numero_factura') }}</td>
                                    <td class="kardex-table__amount">Bs {{ number_format((float) data_get($row, 'importe', 0), 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="12" class="text-center text-muted py-4">No se encontraron datos para el Kardex con los filtros aplicados.</td></tr>
                            @endforelse
                        </tbody>
                        @if($visibleRows->isNotEmpty())
                            <tfoot>
                                <tr><th colspan="11" class="text-right">TOTAL REGISTROS</th><th class="text-right kardex-table__amount">Bs {{ number_format($totalImporte, 2, ',', '.') }}</th></tr>
                                <tr><th colspan="11" class="text-right">TOTAL VENTAS COBRADAS</th><th class="text-right kardex-table__amount">Bs {{ number_format((float) data_get($paymentMetrics, 'montoVentasCobradas', 0), 2, ',', '.') }}</th></tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>
        @else
            <div class="card kardex-report-card">
                <div class="card-body text-center py-5">
                    <i class="fas fa-clock text-warning fa-2x mb-3" aria-hidden="true"></i>
                    <h4 class="mb-2">No se pudieron actualizar los datos</h4>
                    <p class="text-muted mb-0">Los totales y las filas se mostrarán cuando el servicio de facturación vuelva a responder. Usa <strong>Filtrar</strong> para intentar de nuevo.</p>
                </div>
            </div>
        @endif
    </div>

    <div id="kardexManualTicketModal" class="kardex-ticket-modal" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="kardexManualTicketTitle" aria-describedby="kardexManualTicketDescription">
        <div class="kardex-ticket-modal__backdrop" data-kardex-ticket-close></div>
        <div class="kardex-ticket-modal__dialog" role="document">
            <div class="kardex-ticket-modal__header">
                <div class="kardex-ticket-modal__icon" aria-hidden="true"><i class="fas fa-box-open"></i></div>
                <div>
                    <span class="kardex-ticket-modal__eyebrow">EMISIÓN MANUAL</span>
                    <h2 id="kardexManualTicketTitle">Ticket de entrega</h2>
                </div>
                <button type="button" class="kardex-ticket-modal__close" aria-label="Cerrar" data-kardex-ticket-close>&times;</button>
            </div>
            <p id="kardexManualTicketDescription" class="kardex-ticket-modal__description">Ingresa el código de guía. Se consultará el peso en IPS; solo la opción Entregado guarda un registro en el Kardex y no registra un evento en IPS.</p>
            <form id="kardexManualTicketForm" method="POST" action="{{ route($manualDeliveryTicketRoute) }}">
                @csrf
                <input type="hidden" id="kardexManualTicketConfirmValue" name="confirmar_entrega" value="0">
                <input type="hidden" id="kardexManualTicketMode" name="modo" value="pre_entrega">
                <div id="kardexManualTicketCodeFields">
                    <label class="kardex-ticket-modal__label" for="kardexManualTicketCode">Código de guía</label>
                    <div class="kardex-ticket-modal__input-wrap"><i class="fas fa-barcode" aria-hidden="true"></i><input id="kardexManualTicketCode" name="codigo" type="text" maxlength="35" pattern="[A-Za-z0-9-]+" autocomplete="off" autocapitalize="characters" placeholder="Ej. EE000747552BO" required></div>
                    <small class="kardex-ticket-modal__hint">Puedes generar el comprobante aunque la entrega no esté asociada a una venta o factura.</small>
                </div>
                <div id="kardexManualTicketConfirmation" class="kardex-ticket-modal__confirmation" hidden role="alert">
                    <strong>Elige qué necesitas para este envío:</strong>
                    <code id="kardexManualTicketConfirmedCode"></code>
                    <span>Ambas opciones consultan el peso en IPS. <strong>Pre-entrega</strong> genera el ticket. <strong>Entregado</strong> registra la entrega en el Kardex.</span>
                </div>
                <div id="kardexManualTicketStatus" class="kardex-ticket-modal__status" hidden role="status" aria-live="polite"></div>
                <div class="kardex-ticket-modal__actions">
                    <button type="button" class="btn btn-light" data-kardex-ticket-close>Cancelar</button>
                    <button type="button" id="kardexManualTicketBack" class="btn btn-light" hidden>Volver al código</button>
                    <button type="submit" id="kardexManualTicketGenerate" class="btn btn-primary"><i class="fas fa-arrow-right mr-1" aria-hidden="true"></i>Continuar</button>
                    <button type="submit" id="kardexManualTicketPreDelivery" class="btn btn-outline-primary" data-manual-ticket-mode="pre_entrega" hidden><i class="fas fa-print mr-1" aria-hidden="true"></i>Pre-entrega</button>
                    <button type="submit" id="kardexManualTicketDelivery" class="btn btn-primary" data-manual-ticket-mode="entrega" hidden><i class="fas fa-check mr-1" aria-hidden="true"></i>Entregado</button>
                </div>
            </form>
        </div>
    </div>

    <div id="kardexDownloadModal" class="kardex-download-modal" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="kardexDownloadTitle" aria-describedby="kardexDownloadMessage">
        <div class="kardex-download-modal__backdrop"></div>
        <div class="kardex-download-modal__dialog" role="document">
            <div id="kardexDownloadIcon" class="kardex-download-modal__icon" aria-hidden="true"><i class="fas fa-circle-notch fa-spin"></i></div>
            <span id="kardexDownloadFormat" class="kardex-download-modal__format">PDF</span>
            <h2 id="kardexDownloadTitle">Preparando descarga</h2>
            <p id="kardexDownloadMessage" aria-live="polite">Estamos generando tu archivo. La descarga comenzará automáticamente.</p>
            <div class="kardex-download-modal__progress" aria-hidden="true"><span></span></div>
            <button type="button" id="kardexDownloadClose" class="btn btn-primary" hidden>Cerrar</button>
        </div>
    </div>
@stop

@section('css')
    <style>
    .kardex-page{padding-top:.85rem;--kardex-ink:#18324b;--kardex-muted:#718096;--kardex-line:#e7edf3;--kardex-blue:#1d4f7a;--kardex-gold:#e8b126}
    .kardex-filter-card,.kardex-report-card{overflow:hidden;border:1px solid #dce4ec;border-top:3px solid var(--kardex-gold);border-radius:12px;background:#fff;box-shadow:0 3px 12px rgba(24,50,75,.055)}
    .kardex-report-card{border-top:1px solid #dce4ec}
    .kardex-filter-card .card-body{padding:1.1rem 1.15rem}
    .kardex-filter-card label{display:block;margin-bottom:.38rem;color:#43576b;font-size:.75rem;font-weight:700;letter-spacing:.025em}
    .kardex-filter-card .form-control{height:39px;border:1px solid #d7e0e9;border-radius:7px;color:#263b50;font-size:.84rem;box-shadow:none}
    .kardex-filter-card .form-control:focus{border-color:#83a9c9;box-shadow:0 0 0 3px rgba(29,79,122,.10)}
    .kardex-downloads,.kardex-filter-card .mt-2.mt-md-0{display:flex;flex-wrap:wrap;gap:.45rem}
    .kardex-filter-card .btn{min-height:36px;border-radius:7px;font-size:.79rem;font-weight:700}
    .kardex-cashier-filter{padding:.85rem .95rem;border:1px solid #dce4ec;border-radius:9px;background:#f8fafc}
    .kardex-cashier-filter__header{display:flex;align-items:center;justify-content:space-between;gap:.8rem;margin-bottom:.65rem}
    .kardex-cashier-filter__header>div:first-child{display:flex;flex-direction:column;gap:.12rem}
    .kardex-cashier-filter__header strong{color:#29445d;font-size:.8rem}
    .kardex-cashier-filter__header span{color:#718096;font-size:.7rem}
    .kardex-cashier-filter__actions{display:flex;flex-wrap:wrap;gap:.35rem}
    .kardex-cashier-filter__actions .btn{min-height:30px;padding:.28rem .55rem;font-size:.68rem}
    .kardex-cashier-filter__list{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:.4rem;max-height:170px;overflow:auto;padding:.1rem .15rem .1rem 0}
    .kardex-cashier-option{display:flex!important;align-items:center;gap:.5rem;min-width:0;margin:0!important;padding:.48rem .58rem;border:1px solid #e1e8ef;border-radius:7px;background:#fff;cursor:pointer}
    .kardex-cashier-option input{flex:0 0 auto;width:15px;height:15px;margin:0;accent-color:#1d4f7a}
    .kardex-cashier-option span{overflow:hidden;color:#3f566d;font-size:.73rem;font-weight:600;text-overflow:ellipsis;white-space:nowrap}
    .kardex-summary-row{margin-top:1.6rem}
    .kardex-summary-card{position:relative;min-height:112px;padding:.9rem 1rem;border:1px solid #dce4ec;border-top:3px solid var(--kardex-gold);border-radius:11px;background:#fff;box-shadow:0 2px 7px rgba(24,50,75,.035)}
    .kardex-summary-card span{display:block;color:var(--kardex-muted);font-size:.72rem;font-weight:750;letter-spacing:.065em;text-transform:uppercase}
    .kardex-summary-card strong{display:block;margin-top:.35rem;color:var(--kardex-ink);font-size:1.55rem;font-variant-numeric:tabular-nums;font-weight:750;line-height:1.1}
    .kardex-summary-card strong.text-danger{color:#dc3545!important}
    .kardex-summary-card small{display:block;margin-top:.45rem;color:#718096;font-size:.74rem;line-height:1.3}
    .kardex-summary-card--payments small{color:#496680;font-weight:700;font-variant-numeric:tabular-nums}
    .kardex-history-header{display:flex;align-items:center;justify-content:space-between;gap:1rem;min-height:72px;padding:.85rem 1.15rem;border:0;border-bottom:1px solid #dce4ec;background:linear-gradient(110deg,#fff 0%,#f8fafc 100%)}
    .kardex-history-header__title h3{margin:0;color:#183b59;font-size:.98rem;font-weight:800;letter-spacing:.005em}
    .kardex-history-header__title p{margin:.24rem 0 0;color:#718096;font-size:.76rem}
    .kardex-history-header__count{display:flex;flex-direction:column;align-items:flex-end;gap:.14rem;margin-left:auto;white-space:nowrap;text-align:right}
    .kardex-history-header__count strong{color:#687f98;font-size:.77rem;font-weight:750}
    .kardex-history-header__count span{color:#98a9ba;font-size:.67rem;font-weight:650}
    .kardex-table-wrap{max-height:calc(100vh - 325px);overflow:auto;background:#fff;scrollbar-color:#b8c5d2 #f3f6f8;scrollbar-width:thin}
    .kardex-table{width:100%;min-width:1470px;margin:0;border:0;border-collapse:separate;border-spacing:0;table-layout:fixed;color:#304255;font-size:.79rem}
    .kardex-table thead th{position:sticky;top:0;z-index:4;height:44px;padding:.68rem .55rem;border:0;border-bottom:1px solid #d6e0e9;background:#edf2f6;color:#53677b;font-size:.64rem;font-weight:800;letter-spacing:.045em;text-align:center;white-space:nowrap}
    .kardex-table th,.kardex-table td{vertical-align:middle;line-height:1.4}
    .kardex-table tbody td{padding:.72rem .65rem;border:0;border-bottom:1px solid #edf1f5;background:#fff;text-align:center}
    .kardex-table tbody tr:nth-child(even) td{background:#fbfcfd}
    .kardex-table tbody tr:hover td{background:#f4f8fb}
    .kardex-table tbody tr.kardex-table__row-sale-group td{background:#fff}
    .kardex-table tbody tr.kardex-table__row-sale-group:hover td{background:#f7fafc}
    .kardex-table tbody tr.kardex-table__row-sale-group td:first-child{border-left:1px solid #dce4ec}
    .kardex-table tbody tr.kardex-table__row-sale-group td:last-child{border-right:1px solid #dce4ec}
    .kardex-table tbody tr.kardex-table__row-sale-start td{border-top:0}
    .kardex-table tbody tr.kardex-table__row-sale-end td{border-bottom:1px solid #dce4ec}
    .kardex-table tbody tr.kardex-table__row-sale-end td:first-child{border-bottom-left-radius:8px}
    .kardex-table tbody tr.kardex-table__row-sale-end td:last-child{border-bottom-right-radius:8px}
    .kardex-table tbody tr.kardex-table__sale-label td{padding:.78rem 0 0;border:0;background:transparent;text-align:left}
    .kardex-table tbody tr.kardex-table__sale-label--grouped td{padding-top:.9rem}
    .kardex-table tbody tr.kardex-table__person-heading td{padding:.7rem .9rem;border:0;background:#1d4f7a;color:#fff;font-size:.78rem;font-weight:800;letter-spacing:.06em;text-align:left}
    .kardex-table tbody tr.kardex-table__operation-heading td{padding:.55rem .9rem;border:0;border-bottom:1px solid #dce4ec;background:#eaf1f7;color:#294f70;font-size:.72rem;font-weight:800;letter-spacing:.055em;text-align:left}
    .kardex-sale-summary{display:grid;grid-template-columns:minmax(280px,34%) minmax(0,1fr) auto;align-items:center;gap:1rem;min-height:68px;padding:.72rem 1rem;border:1px solid #dce4ec;border-bottom:0;border-radius:8px 8px 0 0;background:#f7f9fb}
    .kardex-sale-summary__identity{display:flex;align-items:center;flex-wrap:wrap;gap:.55rem .75rem;min-width:0;padding-right:.9rem;border-right:1px solid #dce4ec}
    .kardex-sale-summary__customer-line{display:flex;align-items:baseline;gap:.38rem;max-width:100%;min-width:0;white-space:nowrap}
    .kardex-sale-summary__customer-line strong{overflow:hidden;color:#29445d;font-size:.75rem;font-weight:750;text-overflow:ellipsis}
    .kardex-sale-summary__statuses{display:flex;align-items:center;justify-content:flex-start;flex-wrap:wrap;gap:.45rem;min-width:0}
    .kardex-sale-summary__item{display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:.12rem;min-width:0;min-height:34px;padding:0 .2rem}
    .kardex-sale-summary__item strong{max-width:100%;overflow:hidden;color:#29445d;font-size:.73rem;font-weight:750;text-overflow:ellipsis;white-space:nowrap}
    .kardex-sale-summary__item small{color:#73869a;font-size:.68rem;line-height:1.15}
    .kardex-sale-summary__chip{display:inline-block;max-width:100%;padding:.24rem .46rem;border:1px solid transparent;border-radius:999px;font-size:.64rem;font-weight:800;line-height:1.2;text-align:left;white-space:normal;overflow-wrap:anywhere}
    .kardex-sale-summary__chip i,.kardex-sale-summary__button i{margin-right:.32rem;opacity:.82}
    .kardex-sale-summary__chip--success{border-color:#b9e2c6;background:#e6f4ea;color:#1d773c}
    .kardex-sale-summary__chip--warning{border-color:#f2dda7;background:#fff6df;color:#8a6500}
    .kardex-sale-summary__chip--danger{border-color:#efc1c5;background:#fff0f1;color:#a33e49}
    .kardex-sale-summary__chip--dark{border-color:#d5d9de;background:#eceff2;color:#48515a}
    .kardex-sale-summary__chip--muted,.kardex-sale-summary__chip--neutral{border-color:#dce4eb;background:#f5f7f9;color:#52677b}
    .kardex-sale-summary__chip--primary{border-color:#bfd7eb;background:#eaf3fa;color:#245d87}
    .kardex-sale-summary__chip--qr{border-color:#dce4eb;background:#f5f7f9;color:#52677b}
    .kardex-sale-summary__chip--card{border-color:#b8d5fb;background:#edf5ff;color:#1d4f91}
    .kardex-sale-summary__actions{display:flex;align-items:center;justify-content:flex-end;min-width:0;min-height:38px;padding-left:.9rem;border-left:1px solid #dce4ec}
    .kardex-sale-summary__buttons{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:.3rem;max-width:100%}
    .kardex-sale-summary__action-form{margin:0}
    .kardex-sale-summary__button{display:inline-flex;align-items:center;justify-content:center;min-height:31px;padding:.32rem .55rem;border:1px solid #d3dde6;border-radius:6px;background:#fff;color:#315773;font-size:.66rem;font-weight:750;line-height:1.2;text-align:center;text-decoration:none;white-space:nowrap;cursor:pointer}
    .kardex-sale-summary__button:hover{border-color:#7598b5;background:#f7fafc;color:#173e5e;text-decoration:none}
    .kardex-sale-summary__button--primary{border-color:#2d6590;background:#2d6590;color:#fff}
    .kardex-sale-summary__button--primary:hover{border-color:#214f73;background:#214f73;color:#fff}
    @media(max-width:1100px){.kardex-sale-summary{grid-template-columns:minmax(280px,34%) minmax(0,1fr)}.kardex-sale-summary__actions{grid-column:1/-1;justify-content:flex-start;min-height:0;padding:.55rem 0 0;border-top:1px solid #e1e7ed;border-left:0}.kardex-sale-summary__buttons{justify-content:flex-start}}
    .kardex-cell-number{color:#8997a5;font-size:.72rem;font-variant-numeric:tabular-nums;text-align:center}
    .kardex-cell-date{color:#52677b;font-size:.76rem;font-variant-numeric:tabular-nums;text-align:center;white-space:nowrap}
    .kardex-cell-quantity{color:#2d4359;font-variant-numeric:tabular-nums;font-weight:700;text-align:center}
    .kardex-cell-origin{text-align:center}
    .kardex-cell-origin span{display:inline-block;min-width:39px;padding:.23rem .42rem;border:1px solid #e1e8ef;border-radius:5px;background:#f5f7f9;color:#586b7e;font-size:.68rem;font-weight:700;letter-spacing:.025em}
    .kardex-table__service{color:#344a60;font-weight:600;text-align:center;overflow-wrap:anywhere}
    .kardex-code{color:#194c77;font-family:Consolas,Monaco,monospace;font-size:.71rem;font-variant-numeric:tabular-nums;text-align:center;text-transform:uppercase;overflow-wrap:anywhere}
    .kardex-code span{display:inline-block;padding:.24rem .4rem;border:1px solid #e1eaf2;border-radius:5px;background:#f3f7fa}.kardex-code--empty span{padding:0;border:0;background:transparent;color:#a1acb7;font-family:inherit}
    .kardex-code--empty{text-align:center}
    .kardex-table__weight{color:#52677b;font-size:.75rem;font-variant-numeric:tabular-nums;text-align:center;white-space:nowrap}
    .kardex-table__destination{color:#3e5368;font-size:.76rem;text-align:center;overflow-wrap:anywhere}
    .kardex-table__destination span,.kardex-table__destination small{display:block}
    .kardex-table__destination small{margin-top:.12rem;color:#8291a0;font-size:.61rem;font-weight:700;letter-spacing:.04em}
    .kardex-table__location-heading{min-width:190px;white-space:normal!important;line-height:1.2!important}
    .kardex-table__delivery{padding:.52rem .36rem!important;text-align:center}
    .kardex-table__delivery span{display:inline-block;padding:.28rem .42rem;border:1px solid transparent;border-radius:6px;font-size:.61rem;font-weight:750;line-height:1.25;overflow-wrap:anywhere}
    .kardex-table__delivery small{display:block;margin-top:.12rem;color:#8291a0;font-size:.58rem;line-height:1.2;overflow-wrap:anywhere}
    .kardex-table__delivery--admission{border-color:#d8dff1!important;background:#f2f4fb;color:#4e5f8f}
    .kardex-table__delivery--domiciliary{border-color:#cfe0ef!important;background:#f0f6fb;color:#315f83}
    .kardex-table__delivery--non-domiciliary{border-color:#cce8dc!important;background:#eff9f4;color:#28704e}
    .kardex-table__delivery--empty{padding:0!important;border:0!important;background:transparent!important;color:#9aa7b3;font-weight:500!important}
    .kardex-table__payment{color:#52677b;font-size:.68rem;font-weight:750;text-align:center;overflow-wrap:anywhere}
    .kardex-table__invoice{color:#198754;font-size:.75rem;font-variant-numeric:tabular-nums;font-weight:750;text-align:center;white-space:nowrap}
    .kardex-table__amount{color:#173b5d;font-size:.8rem;font-variant-numeric:tabular-nums;font-weight:750;text-align:center;white-space:nowrap}
    .kardex-table__casilla{background:#fcf8ef!important;color:#735f35;font-weight:650;letter-spacing:.015em;text-transform:uppercase;white-space:normal}
    .kardex-table__casilla-detail{display:flex;flex-direction:column;align-items:center;gap:.18rem;line-height:1.3}
    .kardex-table__casilla-detail strong{font-size:.72rem;font-weight:750}
    .kardex-table__casilla-detail span{color:#806f50;font-size:.68rem;font-weight:500;letter-spacing:0;overflow-wrap:anywhere}
    .kardex-table tbody tr.kardex-table__row-annulled td{background:#fff7f7!important;color:#853c46}
    .kardex-table tbody tr.kardex-table__row-annulled td:first-child{border-left:3px solid #cf727a}
    .kardex-table tbody tr.kardex-table__row-annulled .kardex-table__invoice{color:#a33e49;font-weight:800}
    .kardex-table tfoot th{padding:.74rem .65rem;border:0;border-top:1px solid #dce4ec;background:#f4f7f9;color:#53677b;font-size:.69rem;font-weight:800;letter-spacing:.035em}
    .kardex-table tfoot th:last-child{color:#173b5d;font-size:.8rem;font-variant-numeric:tabular-nums}
    .kardex-download-modal{position:fixed;inset:0;z-index:2050;display:flex;align-items:center;justify-content:center;padding:1rem}
    .kardex-download-modal[hidden]{display:none!important}
    .kardex-download-modal__backdrop{position:absolute;inset:0;background:rgba(13,30,49,.58);backdrop-filter:blur(3px)}
    .kardex-download-modal__dialog{position:relative;width:min(100%,420px);padding:2rem 2.1rem 1.8rem;border:1px solid #e1e8ef;border-radius:16px;background:#fff;box-shadow:0 22px 65px rgba(13,30,49,.28);text-align:center;animation:kardexDownloadAppear .22s ease-out}
    .kardex-download-modal__icon{display:grid;width:62px;height:62px;margin:0 auto 1rem;border-radius:18px;background:#edf4fa;color:#1d4f7a;font-size:1.65rem;place-items:center}
    .kardex-download-modal__format{display:inline-block;margin-bottom:.55rem;padding:.25rem .65rem;border-radius:999px;background:#fff6df;color:#856100;font-size:.68rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
    .kardex-download-modal__dialog h2{margin:0 0 .45rem;color:#18324b;font-size:1.15rem;font-weight:800}
    .kardex-download-modal__dialog p{margin:0;color:#65788c;font-size:.86rem;line-height:1.5}
    .kardex-download-modal__progress{height:6px;margin:1.3rem 0 .25rem;overflow:hidden;border-radius:999px;background:#e8edf2}
    .kardex-download-modal__progress span{display:block;width:35%;height:100%;border-radius:inherit;background:linear-gradient(90deg,#e8b126,#f5d56b);animation:kardexDownloadProgress 1.3s ease-in-out infinite}
    .kardex-download-modal.is-success .kardex-download-modal__icon{background:#e8f5ed;color:#198754}
    .kardex-download-modal.is-success .kardex-download-modal__progress span{width:100%;animation:none;background:#198754}
    .kardex-download-modal.is-error .kardex-download-modal__icon{background:#fff1e5;color:#c56b15}
    .kardex-download-modal.is-error .kardex-download-modal__progress span{width:100%;animation:none;background:#e8b126}
    .kardex-download-modal__dialog .btn{margin-top:1rem}
    .kardex-ticket-modal{position:fixed;inset:0;z-index:2060;display:flex;align-items:center;justify-content:center;padding:1rem}
    .kardex-ticket-modal[hidden]{display:none!important}
    .kardex-ticket-modal [hidden]{display:none!important}
    .kardex-ticket-modal__backdrop{position:absolute;inset:0;background:rgba(13,30,49,.62);backdrop-filter:blur(4px)}
    .kardex-ticket-modal__dialog{position:relative;width:min(100%,510px);padding:1.45rem;border:1px solid #e0e8ef;border-radius:17px;background:#fff;box-shadow:0 24px 70px rgba(13,30,49,.3);animation:kardexDownloadAppear .2s ease-out}
    .kardex-ticket-modal__header{display:flex;align-items:center;gap:.85rem}
    .kardex-ticket-modal__icon{display:grid;flex:0 0 48px;width:48px;height:48px;border-radius:14px;background:#edf7f0;color:#28704e;font-size:1.2rem;place-items:center}
    .kardex-ticket-modal__eyebrow{display:block;margin-bottom:.18rem;color:#708397;font-size:.63rem;font-weight:800;letter-spacing:.09em}
    .kardex-ticket-modal__header h2{margin:0;color:#18324b;font-size:1.14rem;font-weight:800}
    .kardex-ticket-modal__close{display:grid;width:36px;height:36px;margin-left:auto;border:1px solid #dbe4ec;border-radius:50%;background:#fff;color:#5c7083;font-size:1.35rem;line-height:1;place-items:center}
    .kardex-ticket-modal__close:hover{background:#f3f6f9;color:#18324b}
    .kardex-ticket-modal__description{margin:1.05rem 0;color:#65788c;font-size:.86rem;line-height:1.55}
    .kardex-ticket-modal__label{display:block;margin:0 0 .38rem;color:#42596f;font-size:.77rem;font-weight:750}
    .kardex-ticket-modal__input-wrap{position:relative}
    .kardex-ticket-modal__input-wrap i{position:absolute;top:50%;left:.9rem;transform:translateY(-50%);color:#6e879c}
    .kardex-ticket-modal__input-wrap input{width:100%;height:46px;padding:.65rem .85rem .65rem 2.6rem;border:1px solid #d5e0e9;border-radius:9px;background:#fff;color:#233e57;font-size:.92rem;font-weight:700;letter-spacing:.035em;outline:none}
    .kardex-ticket-modal__input-wrap input:focus{border-color:#6d9abd;box-shadow:0 0 0 3px rgba(29,79,122,.12)}
    .kardex-ticket-modal__hint{display:block;margin-top:.4rem;color:#788a9c;font-size:.73rem;line-height:1.45}
    .kardex-ticket-modal__confirmation{display:grid;gap:.55rem;margin-top:.8rem;padding:.85rem .9rem;border:1px solid #f0d37b;border-radius:9px;background:#fff9e7;color:#4d421c;font-size:.82rem;line-height:1.45}
    .kardex-ticket-modal__confirmation code{display:block;padding:.55rem .7rem;border:1px solid #e5d49a;border-radius:7px;background:#fff;color:#173d61;font-size:1rem;font-weight:800;letter-spacing:.06em;text-align:center}
    .kardex-ticket-modal__status{margin-top:.8rem;padding:.65rem .8rem;border:1px solid #d9e5ee;border-radius:9px;background:#f3f8fc;color:#315773;font-size:.79rem;line-height:1.45}
    .kardex-ticket-modal__status--success{border-color:#c5e5cf;background:#eff9f2;color:#25643c}
    .kardex-ticket-modal__status--error{border-color:#f0c8c8;background:#fff4f4;color:#a33e49}
    .kardex-ticket-modal__actions{display:flex;justify-content:flex-end;gap:.5rem;margin-top:1.15rem;padding-top:.95rem;border-top:1px solid #edf1f4}
    .kardex-ticket-modal__actions .btn{min-height:38px;border-radius:7px;font-size:.8rem;font-weight:750}
    .kardex-ticket-modal__actions .btn-primary{border-color:#1d4f7a;background:#1d4f7a}
    .kardex-ticket-modal__actions .btn-primary:hover{border-color:#153e63;background:#153e63}
    @keyframes kardexDownloadProgress{0%{transform:translateX(-115%)}100%{transform:translateX(300%)}}
    @keyframes kardexDownloadAppear{from{opacity:0;transform:translateY(6px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
    @media(prefers-reduced-motion:reduce){.kardex-download-modal__progress span{animation-duration:.01ms!important;animation-iteration-count:1!important}.kardex-download-modal__dialog{animation:none}}
    @media(max-width:767.98px){
        .kardex-filter-card .card-body{padding:.85rem}.kardex-filter-card .mt-2.mt-md-0{width:100%;margin-top:.8rem!important}
        .kardex-filter-card .mt-2.mt-md-0 .btn-primary{flex:1}.kardex-downloads .btn{flex:1}
        .kardex-cashier-filter__header{align-items:flex-start;flex-direction:column}.kardex-cashier-filter__actions{width:100%}.kardex-cashier-filter__actions .btn{flex:1}
        .kardex-summary-card{min-height:100px;padding:.75rem .8rem}.kardex-summary-card strong{font-size:1.25rem}.kardex-summary-card small{font-size:.68rem}
        .kardex-history-header{padding:.75rem .85rem}.kardex-history-header__title h3{font-size:.9rem}.kardex-history-header__count strong{font-size:.7rem}
        .kardex-table-wrap{max-height:calc(100vh - 355px)}.kardex-table{min-width:1370px}
        .kardex-ticket-modal__dialog{padding:1.15rem;border-radius:14px}.kardex-ticket-modal__header h2{font-size:1rem}.kardex-ticket-modal__actions{flex-direction:column-reverse}.kardex-ticket-modal__actions .btn{width:100%}
    }
</style>
@stop

@section('js')
    <script>
        (function () {
            const form = document.getElementById('kardexReportForm');
            const modal = document.getElementById('kardexDownloadModal');
            const formatLabel = document.getElementById('kardexDownloadFormat');
            const title = document.getElementById('kardexDownloadTitle');
            const message = document.getElementById('kardexDownloadMessage');
            const icon = document.getElementById('kardexDownloadIcon');
            const closeButton = document.getElementById('kardexDownloadClose');
            const manualTicketOpenButton = document.getElementById('kardexManualTicketOpen');
            const manualTicketModal = document.getElementById('kardexManualTicketModal');
            const manualTicketForm = document.getElementById('kardexManualTicketForm');
            const manualTicketCode = document.getElementById('kardexManualTicketCode');
            const manualTicketCodeFields = document.getElementById('kardexManualTicketCodeFields');
            const manualTicketConfirmation = document.getElementById('kardexManualTicketConfirmation');
            const manualTicketConfirmedCode = document.getElementById('kardexManualTicketConfirmedCode');
            const manualTicketConfirmValue = document.getElementById('kardexManualTicketConfirmValue');
            const manualTicketStatus = document.getElementById('kardexManualTicketStatus');
            const manualTicketGenerateButton = document.getElementById('kardexManualTicketGenerate');
            const manualTicketPreDeliveryButton = document.getElementById('kardexManualTicketPreDelivery');
            const manualTicketDeliveryButton = document.getElementById('kardexManualTicketDelivery');
            const manualTicketMode = document.getElementById('kardexManualTicketMode');
            const manualTicketBackButton = document.getElementById('kardexManualTicketBack');
            const cashierCheckboxes = Array.from(form?.querySelectorAll('input[name="cashier_ids[]"]') || []);
            const cashierSelectedCount = document.getElementById('kardexCashierSelectedCount');
            const cashierSelectAll = document.getElementById('kardexCashierSelectAll');
            const cashierClear = document.getElementById('kardexCashierClear');
            let isDownloading = false;
            let closeTimer = null;
            let isGeneratingManualTicket = false;
            let isConfirmingManualTicket = false;
            let manualTicketLastTrigger = null;

            const uncertainRetryForms = Array.from(document.querySelectorAll('form[data-retry-uncertain-invoice="true"]'));
            uncertainRetryForms.forEach((retryForm) => {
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

            if (!form || !modal) {
                return;
            }

            const updateCashierSelectionCount = () => {
                if (cashierSelectedCount) {
                    cashierSelectedCount.textContent = cashierCheckboxes.filter((checkbox) => checkbox.checked).length;
                }
            };
            cashierCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updateCashierSelectionCount));
            cashierSelectAll?.addEventListener('click', () => {
                cashierCheckboxes.forEach((checkbox) => { checkbox.checked = true; });
                updateCashierSelectionCount();
            });
            cashierClear?.addEventListener('click', () => {
                cashierCheckboxes.forEach((checkbox) => { checkbox.checked = false; });
                updateCashierSelectionCount();
            });

            const showModal = (label) => {
                window.clearTimeout(closeTimer);
                modal.classList.remove('is-success', 'is-error');
                formatLabel.textContent = label;
                title.textContent = 'Preparando descarga';
                message.textContent = 'Estamos generando tu archivo. La descarga comenzará automáticamente.';
                icon.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i>';
                closeButton.hidden = true;
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            };

            const hideModal = () => {
                window.clearTimeout(closeTimer);
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            };

            const filenameFromResponse = (response, fallback) => {
                const disposition = response.headers.get('Content-Disposition') || '';
                const match = disposition.match(/filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i);
                const encodedName = match?.[1] || match?.[2] || fallback;

                try {
                    return decodeURIComponent(encodedName).split(/[\\/]/).pop() || fallback;
                } catch (error) {
                    return encodedName.split(/[\\/]/).pop() || fallback;
                }
            };

            const validateFile = async (blob, format) => {
                if (!blob.size) {
                    throw new Error('El archivo recibido está vacío. Intenta nuevamente.');
                }

                if (format === 'pdf') {
                    const signature = await blob.slice(0, 5).text();
                    if (signature !== '%PDF-') {
                        throw new Error('El servidor no devolvió un archivo PDF válido.');
                    }
                    return;
                }

                const signature = new Uint8Array(await blob.slice(0, 4).arrayBuffer());
                if (signature[0] !== 0x50 || signature[1] !== 0x4b) {
                    throw new Error('El servidor no devolvió un archivo Excel válido.');
                }
            };

            const setManualTicketConfirmation = (confirming) => {
                isConfirmingManualTicket = confirming;
                manualTicketCodeFields.hidden = confirming;
                manualTicketConfirmation.hidden = !confirming;
                manualTicketBackButton.hidden = !confirming;
                manualTicketGenerateButton.hidden = confirming;
                manualTicketPreDeliveryButton.hidden = !confirming;
                manualTicketDeliveryButton.hidden = !confirming;
                manualTicketConfirmValue.value = confirming ? '1' : '0';
                manualTicketConfirmedCode.textContent = confirming ? manualTicketCode.value.trim().toUpperCase() : '';
                manualTicketGenerateButton.innerHTML = '<i class="fas fa-arrow-right mr-1" aria-hidden="true"></i>Continuar';
                manualTicketPreDeliveryButton.innerHTML = '<i class="fas fa-print mr-1" aria-hidden="true"></i>Pre-entrega';
                manualTicketDeliveryButton.innerHTML = '<i class="fas fa-check mr-1" aria-hidden="true"></i>Entregado';
            };

            const showManualTicketModal = () => {
                if (!manualTicketModal) {
                    return;
                }

                manualTicketLastTrigger = manualTicketOpenButton;
                setManualTicketConfirmation(false);
                manualTicketStatus.hidden = true;
                manualTicketStatus.className = 'kardex-ticket-modal__status';
                manualTicketStatus.textContent = '';
                manualTicketGenerateButton.disabled = false;
                manualTicketPreDeliveryButton.disabled = false;
                manualTicketDeliveryButton.disabled = false;
                manualTicketGenerateButton.innerHTML = '<i class="fas fa-arrow-right mr-1" aria-hidden="true"></i>Continuar';
                manualTicketModal.hidden = false;
                manualTicketModal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
                manualTicketCode.focus();
            };

            const hideManualTicketModal = () => {
                if (!manualTicketModal || isGeneratingManualTicket) {
                    return;
                }

                manualTicketModal.hidden = true;
                manualTicketModal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                if (manualTicketLastTrigger instanceof HTMLElement) {
                    manualTicketLastTrigger.focus();
                }
            };

            const generateManualDeliveryTicket = async (event) => {
                event.preventDefault();
                if (isGeneratingManualTicket) {
                    return;
                }

                if (!isConfirmingManualTicket) {
                    if (!manualTicketForm.reportValidity()) {
                        return;
                    }

                    setManualTicketConfirmation(true);
                    manualTicketStatus.hidden = true;
                    manualTicketStatus.textContent = '';
                    return;
                }

                if (manualTicketConfirmValue.value !== '1') {
                    return;
                }

                const mode = event.submitter?.dataset.manualTicketMode || '';
                if (!['pre_entrega', 'entrega'].includes(mode)) {
                    return;
                }
                manualTicketMode.value = mode;
                const formData = new FormData(manualTicketForm);
                formData.set('modo', mode);
                isGeneratingManualTicket = true;
                manualTicketPreDeliveryButton.disabled = true;
                manualTicketDeliveryButton.disabled = true;
                manualTicketCode.disabled = true;
                const activeButton = mode === 'pre_entrega' ? manualTicketPreDeliveryButton : manualTicketDeliveryButton;
                activeButton.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1" aria-hidden="true"></i>Procesando…';
                manualTicketStatus.hidden = false;
                manualTicketStatus.className = 'kardex-ticket-modal__status';
                manualTicketStatus.textContent = mode === 'pre_entrega'
                    ? 'Consultando el peso en IPS y generando ticket…'
                    : 'Consultando el peso en IPS, registrando en Kardex y generando ticket…';

                try {
                    const response = await fetch(manualTicketForm.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: formData,
                    });

                    if (!response.ok) {
                        const payload = await response.json().catch(() => ({}));
                        const messages = {
                            403: 'Tu cuenta no tiene permiso para generar este ticket.',
                            404: 'No encontramos esa guía en el sistema postal. Revisa el código e intenta nuevamente.',
                            422: 'Ingresa un código de guía válido para generar el ticket.',
                            502: 'No se pudo consultar el sistema postal en este momento. Intenta nuevamente.',
                        };
                        const errorMessage = response.status === 422
                            ? messages[422]
                            : (payload.message || messages[response.status] || 'No se pudo generar el ticket. Intenta nuevamente.');
                        throw new Error(String(errorMessage));
                    }

                    const alreadyInKardex = response.headers.get('X-Kardex-Record-Exists') === 'true';
                    const blob = await response.blob();
                    await validateFile(blob, 'pdf');
                    const objectUrl = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = objectUrl;
                    link.download = filenameFromResponse(response, 'ticket-entrega-' + manualTicketCode.value.trim().toUpperCase() + '.pdf');
                    link.style.display = 'none';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 10000);

                    manualTicketStatus.className = 'kardex-ticket-modal__status kardex-ticket-modal__status--success';
                    manualTicketStatus.textContent = mode === 'pre_entrega'
                        ? 'Ticket de pre-entrega descargado.'
                        : (alreadyInKardex
                            ? 'Ticket de entrega descargado.'
                            : 'Entrega registrada en el Kardex. Ticket descargado.');
                    activeButton.innerHTML = mode === 'pre_entrega'
                        ? '<i class="fas fa-redo mr-1" aria-hidden="true"></i>Reimprimir pre-entrega'
                        : '<i class="fas fa-redo mr-1" aria-hidden="true"></i>Reimprimir entrega';
                } catch (error) {
                    manualTicketStatus.className = 'kardex-ticket-modal__status kardex-ticket-modal__status--error';
                    manualTicketStatus.textContent = error.message || 'No se pudo generar el ticket. Intenta nuevamente.';
                    activeButton.innerHTML = mode === 'pre_entrega'
                        ? '<i class="fas fa-redo mr-1" aria-hidden="true"></i>Reintentar pre-entrega'
                        : '<i class="fas fa-redo mr-1" aria-hidden="true"></i>Reintentar entrega';
                } finally {
                    isGeneratingManualTicket = false;
                    manualTicketCode.disabled = false;
                    manualTicketPreDeliveryButton.disabled = false;
                    manualTicketDeliveryButton.disabled = false;
                    manualTicketGenerateButton.disabled = false;
                }
            };

            manualTicketOpenButton?.addEventListener('click', showManualTicketModal);
            manualTicketModal?.querySelectorAll('[data-kardex-ticket-close]').forEach((button) => {
                button.addEventListener('click', hideManualTicketModal);
            });
            manualTicketForm?.addEventListener('submit', generateManualDeliveryTicket);
            manualTicketBackButton?.addEventListener('click', () => {
                if (isGeneratingManualTicket) {
                    return;
                }

                setManualTicketConfirmation(false);
                manualTicketStatus.hidden = true;
                manualTicketStatus.className = 'kardex-ticket-modal__status';
                manualTicketStatus.textContent = '';
                manualTicketCode.focus();
            });
            manualTicketCode?.addEventListener('input', () => {
                manualTicketCode.value = manualTicketCode.value.toUpperCase().replace(/[^A-Z0-9-]/g, '');
                if (manualTicketStatus.classList.contains('kardex-ticket-modal__status--error')) {
                    manualTicketStatus.hidden = true;
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && manualTicketModal && !manualTicketModal.hidden) {
                    hideManualTicketModal();
                }
            });

            const beginDownload = async (button) => {
                if (isDownloading) {
                    return;
                }

                isDownloading = true;
                const format = button.dataset.kardexDownload || 'pdf';
                const label = button.dataset.kardexDownloadLabel || format.toUpperCase();
                const exportUrl = new URL(button.formAction || form.action, window.location.href);
                const formData = new FormData(form);
                const formKeys = new Set();
                formData.forEach((value, key) => {
                    if (typeof value === 'string') {
                        if (!formKeys.has(key)) {
                            exportUrl.searchParams.delete(key);
                            formKeys.add(key);
                        }
                        exportUrl.searchParams.append(key, value);
                    }
                });

                const exportButtons = Array.from(form.querySelectorAll('[data-kardex-download]'));
                exportButtons.forEach((item) => {
                    item.disabled = true;
                    item.setAttribute('aria-busy', 'true');
                });
                form.setAttribute('aria-busy', 'true');
                showModal(label);

                try {
                    const response = await fetch(exportUrl.toString(), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            Accept: format === 'excel'
                                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                                : 'application/pdf',
                            'X-Pdf-Modal-Ignore': 'true',
                        },
                    });

                    if (!response.ok) {
                        let detail = '';
                        try {
                            const payload = await response.json();
                            detail = payload.message || '';
                        } catch (error) {
                            detail = '';
                        }
                        throw new Error(detail || 'No se pudo generar el archivo. Intenta nuevamente.');
                    }

                    const blob = await response.blob();
                    await validateFile(blob, format);

                    const objectUrl = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = objectUrl;
                    link.download = filenameFromResponse(response, format === 'excel' ? 'kardex.xlsx' : 'kardex.pdf');
                    link.style.display = 'none';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 10000);

                    modal.classList.add('is-success');
                    icon.innerHTML = '<i class="fas fa-check"></i>';
                    title.textContent = 'Descarga iniciada';
                    message.textContent = 'El archivo terminó de cargarse y ya se envió a tu navegador.';
                    closeTimer = window.setTimeout(hideModal, 1100);
                } catch (error) {
                    modal.classList.add('is-error');
                    icon.innerHTML = '<i class="fas fa-exclamation"></i>';
                    title.textContent = 'No se pudo descargar';
                    message.textContent = error.message || 'Intenta nuevamente en unos momentos.';
                    closeButton.hidden = false;
                    closeButton.focus();
                } finally {
                    isDownloading = false;
                    exportButtons.forEach((item) => {
                        item.disabled = false;
                        item.removeAttribute('aria-busy');
                    });
                    form.removeAttribute('aria-busy');
                }
            };

            form.addEventListener('submit', (event) => {
                const button = event.submitter;
                if (!button?.matches('[data-kardex-download]')) {
                    return;
                }

                event.preventDefault();
                beginDownload(button);
            });

            closeButton.addEventListener('click', hideModal);
        })();
    </script>
@stop
