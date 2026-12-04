@once('facturacion-shortcut-global')
@php
    $hideFacturacionShortcut = request()->routeIs('users.empresas', 'users.empresas.*');
    $canOpenFacturacionShortcut = ! $hideFacturacionShortcut && auth()->check() && (auth()->user()?->can('feature.dashboard.facturacion') ?? false);
    try {
        $facturacionContext = $canOpenFacturacionShortcut
            ? app(\App\Services\FacturacionCartService::class)->getRemoteContextForUser(auth()->user())
            : ['draft' => null, 'last' => null];
    } catch (\Throwable $e) {
        $facturacionContext = ['draft' => null, 'last' => null];
    }
    try {
        $facturacionCajaContext = $canOpenFacturacionShortcut
            ? app(\App\Services\FacturacionCartService::class)->fetchCajaEstado(auth()->user())
            : ['estado' => 'SIN_APERTURA', 'mensaje' => '', 'caja' => []];
    } catch (\Throwable $e) {
        $facturacionCajaContext = ['estado' => 'SIN_APERTURA', 'mensaje' => 'No se pudo consultar el estado de caja.', 'caja' => []];
    }
    $facturacionConceptos = $canOpenFacturacionShortcut && \Illuminate\Support\Facades\Schema::hasTable('conceptos_facturacion')
        ? \App\Models\ConceptoFacturacion::query()->where('activo', true)->orderBy('nombre')->get()
        : collect();
    $facturacionVersionManualActual = $canOpenFacturacionShortcut && \Illuminate\Support\Facades\Schema::hasTable('tarifario_referencias_manuales')
        ? \App\Models\TarifarioReferenciaManual::actual()
        : null;
    $facturacionModePolicy = app(\App\Support\FacturacionModePolicy::class);
    $facturacionModeUser = auth()->user();
    $showFacturaElectronicaButton = $canOpenFacturacionShortcut && $facturacionModeUser && $facturacionModePolicy->allows($facturacionModeUser, 'efectivo');
    $showQrFacturaButton = $canOpenFacturacionShortcut && $facturacionModeUser && $facturacionModePolicy->allows($facturacionModeUser, 'qr_factura');
    $showQrSoloButton = $canOpenFacturacionShortcut && $facturacionModeUser && $facturacionModePolicy->allows($facturacionModeUser, 'qr_solo');
    $showTarjetaNfcButton = $canOpenFacturacionShortcut && $facturacionModeUser && $facturacionModePolicy->allows($facturacionModeUser, 'tarjeta_nfc');
    $facturacionMonitorDefaultUrl = \App\Models\AppSetting::getValue('facturacion.monitor_default_url', '');
    $activeFacturacionCart = $facturacionContext['draft'] ?? null;
    $ultimaFacturacionEmitida = $facturacionContext['last'] ?? null;
    $facturacionItems = collect($activeFacturacionCart?->items ?? []);
    $facturacionExtractCodeFamily = function (string $code): string {
        $code = trim($code);
        if ($code === '') {
            return '';
        }

        return preg_replace('/\.\d+$/', '', $code) ?: $code;
    };
    $facturacionBuildAlternateCode = function (string $baseCode, int $position) use ($facturacionExtractCodeFamily): string {
        $baseCode = $facturacionExtractCodeFamily($baseCode);
        if ($baseCode === '') {
            return '';
        }

        return $baseCode . '.' . max(1, $position - 1);
    };
    $facturacionItems = $facturacionItems
        ->values()
        ->groupBy(function ($item) use ($facturacionExtractCodeFamily) {
            $codigo = trim((string) data_get($item, 'codigo', ''));
            if ($codigo === '') {
                return '__empty__';
            }

            $conceptoId = (int) data_get(
                $item,
                'resumen_origen.concepto_facturacion_id',
                data_get($item, 'origen_id', data_get($item, 'id', 0))
            );

            return implode('|', [
                ltrim((string) data_get($item, 'origen_tipo', ''), '\\'),
                $conceptoId,
                mb_strtolower($facturacionExtractCodeFamily($codigo)),
            ]);
        })
        ->flatMap(function ($group, $groupKey) use ($facturacionExtractCodeFamily, $facturacionBuildAlternateCode) {
            $ordered = collect($group)
                ->sortBy(fn ($item) => (int) data_get($item, 'id', 0))
                ->values();

            if ($groupKey === '__empty__' || $ordered->count() <= 1) {
                return $ordered;
            }

            $baseCode = $facturacionExtractCodeFamily((string) data_get($ordered->first(), 'codigo', ''));
            if ($baseCode === '') {
                return $ordered;
            }

            return $ordered->map(function ($item, $index) use ($baseCode, $facturacionBuildAlternateCode) {
                $item = is_object($item) ? clone $item : $item;
                $item->codigo = $index === 0
                    ? $baseCode
                    : $facturacionBuildAlternateCode($baseCode, $index + 1);

                return $item;
            });
        })
        ->values();
    $facturacionResolveUnitBase = function ($item) {
        $montoBase = round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2);
        if ($montoBase > 0) {
            return $montoBase;
        }

        $cantidadExplicita = max(1, (int) data_get($item, 'cantidad', 1));
        $montoExtras = round((float) data_get($item, 'monto_extras', 0), 2);
        $totalLinea = round((float) data_get($item, 'total_linea', 0), 2);

        if ($totalLinea <= 0) {
            return $montoBase;
        }

        $montoDerivado = round(($totalLinea / $cantidadExplicita) - $montoExtras, 2);

        return $montoDerivado > 0 ? $montoDerivado : $montoBase;
    };
    $facturacionResolveQuantity = function ($item) use ($facturacionResolveUnitBase) {
        $cantidadExplicita = max(1, (int) data_get($item, 'cantidad', 1));
        $montoBase = $facturacionResolveUnitBase($item);
        $montoExtras = round((float) data_get($item, 'monto_extras', 0), 2);
        $totalLinea = round((float) data_get($item, 'total_linea', 0), 2);
        $montoUnitario = round($montoBase + $montoExtras, 2);

        if ($montoUnitario <= 0 || $totalLinea <= 0) {
            return $cantidadExplicita;
        }

        return max($cantidadExplicita, (int) round($totalLinea / $montoUnitario), 1);
    };
    $facturacionItemsCount = (int) $facturacionItems->sum(fn ($item) => $facturacionResolveQuantity($item));
    $facturacionCartTotal = (float) ($activeFacturacionCart?->total ?? 0);
    $billingDocumentTypes = \App\Models\Cliente::tiposDocumentoIdentidad();
    $activeBillingMode = (string) ($activeFacturacionCart?->modalidad_facturacion ?? 'con_datos');
    $activeInvoiceChannel = (string) ($activeFacturacionCart?->canal_emision ?? 'factura_electronica');
    if (!in_array($activeInvoiceChannel, ['factura_electronica', 'qr'], true)) {
        $activeInvoiceChannel = 'factura_electronica';
    }
    $activeQrPaymentMethod = strtoupper(trim((string) old('qr_payment_method', $activeFacturacionCart?->qhantuy_payment_method ?? 'QRSIMPLE')));
    if (!in_array($activeQrPaymentMethod, ['QRSIMPLE', 'T2P'], true)) {
        $activeQrPaymentMethod = 'QRSIMPLE';
    }
    $activeAutoEmitInvoice = old('auto_emit_invoice', session('facturacion_qr_auto_emit_invoice'));
    if ($activeAutoEmitInvoice === null || $activeAutoEmitInvoice === '') {
        $activeAutoEmitInvoice = $activeInvoiceChannel === 'qr' ? '1' : '1';
    }
    $activeAutoEmitInvoice = (string) $activeAutoEmitInvoice;
    if (!in_array($activeAutoEmitInvoice, ['0', '1'], true)) {
        $activeAutoEmitInvoice = '1';
    }
    $activeInvoiceMode = match (true) {
        $activeInvoiceChannel === 'qr' && $activeAutoEmitInvoice === '0' => 'qr_solo',
        $activeInvoiceChannel === 'qr' && $activeQrPaymentMethod === 'T2P' => 't2p_factura',
        $activeInvoiceChannel === 'qr' => 'qr_factura',
        default => 'factura_electronica',
    };
    $draftEstado = strtolower(trim((string) ($activeFacturacionCart?->estado ?? 'borrador')));
    $draftEstadoPago = strtolower(trim((string) ($activeFacturacionCart?->estado_pago ?? ($activeInvoiceChannel === 'qr' ? 'pendiente' : 'pagado'))));
    $draftEstadoEmision = strtoupper(trim((string) ($activeFacturacionCart?->estado_emision ?? '')));
    $activeQrAttemptExists = trim((string) ($activeFacturacionCart?->qr_transaction_id ?? '')) !== ''
        || ($draftEstado === 'pendiente_pago' && $draftEstadoPago === 'pendiente');
    $activeQrPaymentMethodLocked = $activeInvoiceChannel === 'qr'
        && $activeQrAttemptExists
        && in_array($draftEstadoPago, ['pendiente', 'pagado'], true);
    $availableInvoiceModes = collect([
        'factura_electronica' => $showFacturaElectronicaButton,
        'qr_factura' => $showQrFacturaButton,
        'qr_solo' => $showQrSoloButton,
        't2p_factura' => $showTarjetaNfcButton,
    ])->filter()->keys()->values();
    $hasAvailableInvoiceMode = $availableInvoiceModes->isNotEmpty();
    if (!$availableInvoiceModes->contains($activeInvoiceMode) && $availableInvoiceModes->isNotEmpty() && !$activeQrPaymentMethodLocked) {
        $activeInvoiceMode = (string) $availableInvoiceModes->first();
        [$activeInvoiceChannel, $activeAutoEmitInvoice] = match ($activeInvoiceMode) {
            'qr_factura', 't2p_factura' => ['qr', '1'],
            'qr_solo' => ['qr', '0'],
            default => ['factura_electronica', '1'],
        };
        $activeQrPaymentMethod = $activeInvoiceMode === 't2p_factura' ? 'T2P' : 'QRSIMPLE';
    }
    $activeDocumentType = (string) ($activeFacturacionCart?->tipo_documento ?? '');
    $defaultBillingEmail = 'safe@correos.gob.bo';
    $storedBillingEmail = trim((string) ($activeFacturacionCart?->correo_facturacion ?? ''));
    $loggedUserEmail = strtolower(trim((string) (auth()->user()?->email ?? '')));
    $hasCustomBillingEmail = $storedBillingEmail !== ''
        && strtolower($storedBillingEmail) !== $defaultBillingEmail
        && strtolower($storedBillingEmail) !== $loggedUserEmail;
    $activeBillingEmail = $hasCustomBillingEmail ? $storedBillingEmail : $defaultBillingEmail;
    $resultadoEmision = (array) ($ultimaFacturacionEmitida?->respuesta_emision ?? []);
    $draftEmissionResponse = (array) ($activeFacturacionCart?->respuesta_emision ?? []);
    $draftEmissionErrors = (array) data_get($draftEmissionResponse, 'errors', []);
    $facturacionItemsForValidation = $facturacionItems->values();
    $validationFieldLabels = [
        'actividadEconomica' => 'Actividad economica',
        'codigoSin' => 'Codigo SIN',
        'codigo' => 'Codigo de producto',
        'descripcion' => 'Descripcion del servicio',
        'unidadMedida' => 'Unidad de medida',
        'montoBase' => 'Precio',
        'monto_base' => 'Precio',
        'precio' => 'Precio',
        'totalLinea' => 'Precio',
        'total_linea' => 'Precio',
    ];
    $draftEmissionIssues = collect(\Illuminate\Support\Arr::dot($draftEmissionErrors))
        ->map(function ($messages, $path) use ($facturacionItemsForValidation, $validationFieldLabels) {
            if (!preg_match('/^detalle\.(\d+)\.([A-Za-z0-9_]+)$/', (string) $path, $matches)) {
                return null;
            }

            $itemIndex = (int) $matches[1];
            $field = (string) $matches[2];
            $item = $facturacionItemsForValidation->get($itemIndex);

            if (!$item) {
                return null;
            }

            $message = is_array($messages) ? (string) ($messages[0] ?? '') : (string) $messages;

            return [
                'item' => $item,
                'item_index' => $itemIndex,
                'field' => $field,
                'field_label' => $validationFieldLabels[$field] ?? $field,
                'message' => $message !== '' ? $message : 'El valor enviado no fue aceptado por Facturacion.',
            ];
        })
        ->filter()
        ->values();
    $facturaEmitida = (array) ($resultadoEmision['factura'] ?? []);
    $facturacionFeedback = session('facturacion_feedback');
    $facturacionDownloadPdf = session('facturacion_download_pdf');
    $facturacionQrData = session('facturacion_qr_data');
    $facturacionQrForceOpen = session('facturacion_qr_force_open');
    $facturacionFeedbackAction = is_array($facturacionFeedback) ? (string) ($facturacionFeedback['action'] ?? '') : '';
    $isCajaShortcutFeedback = in_array($facturacionFeedbackAction, ['caja_abrir', 'caja_cerrar'], true);
    $shouldRenderShortcutFeedback = is_array($facturacionFeedback) && !$isCajaShortcutFeedback;
    $shouldOpenShortcutWithFeedback = $shouldRenderShortcutFeedback && $facturacionFeedbackAction !== 'consultar';
    $shouldOpenConsultFeedbackModal = is_array($facturacionFeedback) && $facturacionFeedbackAction === 'consultar';
    $shouldOpenFacturacionScanner = (bool) session('facturacion_scanner_open') || old('scan_code') !== null;
    $shouldOpenFacturacionAddPanel = $shouldOpenFacturacionScanner;
    $isRejectedDraft = $activeFacturacionCart && ($activeFacturacionCart->estado_emision ?? null) === 'RECHAZADA';
    $lastEmissionReason = (string) ($resultadoEmision['razon'] ?? '');
    $lastEmissionAttempts = (int) ($resultadoEmision['_meta']['intentos'] ?? 0);
    $hasActiveFacturacionItems = $facturacionItems->isNotEmpty();
    $visibleInvoiceModeCount = collect([
        $showFacturaElectronicaButton,
        $showQrFacturaButton,
        $showQrSoloButton,
        $showTarjetaNfcButton,
    ])->filter()->count();
    $hasLastEmissionData = $ultimaFacturacionEmitida
        && (
            trim((string) ($ultimaFacturacionEmitida->estado_emision ?? '')) !== ''
            || trim((string) ($ultimaFacturacionEmitida->mensaje_emision ?? '')) !== ''
            || trim((string) ($ultimaFacturacionEmitida->codigo_orden ?? '')) !== ''
            || trim((string) ($ultimaFacturacionEmitida->codigo_seguimiento ?? '')) !== ''
            || trim((string) ($facturaEmitida['nroFactura'] ?? '')) !== ''
        );
    $isQrFlowShortcut = $activeInvoiceChannel === 'qr';
    $emitActionLabel = $isQrFlowShortcut
        ? ($draftEstado === 'pendiente_pago' && !empty($activeFacturacionCart?->qr_transaction_id)
            ? 'Emitir'
            : 'Emitir')
        : ($isRejectedDraft ? 'Reintentar emision' : 'Emitir venta');
    $emitConfirmTitle = $isQrFlowShortcut
        ? (in_array($activeInvoiceMode, ['qr_factura', 't2p_factura'], true)
            ? ($activeQrPaymentMethod === 'T2P' ? 'Preparar tarjeta NFC + factura' : 'Preparar QR + factura')
            : ($activeQrPaymentMethod === 'T2P' ? 'Preparar cobro con tarjeta NFC' : 'Preparar cobro QR'))
        : ($isRejectedDraft ? 'Reintentar emision' : 'Emitir factura');
    $emitConfirmMessage = $isQrFlowShortcut
        ? (in_array($activeInvoiceMode, ['qr_factura', 't2p_factura'], true)
            ? ($activeQrPaymentMethod === 'T2P'
                ? 'Se enviará una solicitud a QPOS. Cuando el cliente acerque su tarjeta y Qhantuy confirme el pago, continuará la factura electrónica.'
                : 'Se generará o reutilizará un QR de cobro y, cuando el pago se confirme, continuará la factura electrónica.')
            : ($activeQrPaymentMethod === 'T2P'
                ? 'Se enviará una solicitud de pago a QPOS para cobrar con tarjeta sin contacto.'
                : 'Se generará o reutilizará un QR de cobro para esta venta.'))
        : 'La venta se enviara al flujo de facturacion electronica.';
    $emitConfirmNote = $isQrFlowShortcut
        ? ($activeQrPaymentMethod === 'T2P'
            ? 'El cobro queda pendiente hasta que Qhantuy confirme la operación. No entregues el servicio antes de esa confirmación.'
            : 'El pago QR no sumará a caja. Quedará como cobro referencial hasta que Qhantuy confirme el pago.')
        : 'La factura electronica sumara a caja si la emision concluye correctamente.';
    $emitConfirmCta = $isQrFlowShortcut
        ? ($activeQrPaymentMethod === 'T2P' ? 'Sí, continuar con NFC' : 'Sí, continuar con QR')
        : ($isRejectedDraft ? 'Si, reenviar' : 'Si, emitir');
    $workflowTitle = $isQrFlowShortcut
        ? ($activeQrPaymentMethod === 'T2P' ? 'Cobro con tarjeta guiado' : 'Cobro QR guiado')
        : 'Facturacion electronica guiada';
    $workflowNextStep = $isQrFlowShortcut
        ? match (true) {
            !$hasActiveFacturacionItems => $activeQrPaymentMethod === 'T2P'
                ? 'Agrega items al carrito para preparar el cobro con tarjeta.'
                : 'Agrega items al carrito para generar el QR.',
            $draftEstadoPago === 'pagado' => 'El pago ya fue confirmado. Puedes revisar la venta en el historial.',
            $draftEstado === 'pendiente_pago' && !empty($activeFacturacionCart?->qr_transaction_id) => $activeQrPaymentMethod === 'T2P'
                ? 'Abre la solicitud en QPOS, pide al cliente acercar su tarjeta y actualiza el pago.'
                : 'Comparte o reabre el QR vigente y luego actualiza el pago.',
            default => $activeQrPaymentMethod === 'T2P'
                ? 'Envía la solicitud a QPOS y espera la confirmación del pago.'
                : 'Genera el QR y espera la confirmacion del proveedor.',
        }
        : match (true) {
            !$hasActiveFacturacionItems => 'Agrega items al carrito antes de emitir.',
            $draftEstadoEmision === 'RECHAZADA' => 'Corrige los datos observados y reintenta la emision.',
            $draftEstadoEmision === 'PENDIENTE' => 'Actualiza el estado de emision en unos segundos.',
            default => 'Verifica cliente, documento y correo antes de emitir.',
        };
    $workflowAccountingText = $isQrFlowShortcut
        ? ($activeQrPaymentMethod === 'T2P'
            ? 'Cobro de tarjeta en QPOS. Se registra cuando Qhantuy confirma la transacción.'
            : 'Cobro fuera de caja. Se reporta por separado como QR referencial.')
        : 'Venta en caja. Se contabiliza economicamente cuando la emision concluye.';
    $workflowStatusLabel = $isQrFlowShortcut
        ? match ($draftEstadoPago) {
            'pagado' => 'Pago confirmado',
            'cancelado' => 'QR cancelado',
            default => !empty($activeFacturacionCart?->qr_transaction_id) ? 'QR vigente' : 'Listo para generar QR',
        }
        : match ($draftEstadoEmision) {
            'FACTURADA' => 'Factura emitida',
            'PENDIENTE' => 'Factura en proceso',
            'RECHAZADA' => 'Requiere correccion',
            default => 'Listo para emitir',
        };
    $workflowSteps = $isQrFlowShortcut
        ? [
            ['label' => 'Carrito listo', 'state' => $hasActiveFacturacionItems ? 'done' : 'active'],
            ['label' => 'QR generado', 'state' => !empty($activeFacturacionCart?->qr_transaction_id) ? 'done' : ($hasActiveFacturacionItems ? 'active' : 'pending')],
            ['label' => 'Pago confirmado', 'state' => $draftEstadoPago === 'pagado' ? 'done' : ($draftEstado === 'pendiente_pago' ? 'active' : 'pending')],
        ]
        : [
            ['label' => 'Carrito listo', 'state' => $hasActiveFacturacionItems ? 'done' : 'active'],
            ['label' => 'Enviado a facturacion', 'state' => in_array($draftEstadoEmision, ['PENDIENTE', 'FACTURADA'], true) ? 'done' : ($hasActiveFacturacionItems ? 'active' : 'pending')],
            ['label' => 'Factura emitida', 'state' => $draftEstadoEmision === 'FACTURADA' ? 'done' : ($draftEstadoEmision === 'PENDIENTE' ? 'active' : 'pending')],
        ];
    $estadoCaja = strtoupper(trim((string) ($facturacionCajaContext['estado'] ?? 'SIN_APERTURA')));
    $isCajaAbierta = in_array($estadoCaja, ['ABIERTA', 'ABIERTO'], true);
    $activeBillingMode = 'con_datos';
@endphp

@if ($canOpenFacturacionShortcut)
    <button
        type="button"
        class="global-facturacion-fab"
        id="openFacturacionShortcut"
        aria-controls="facturacionShortcutModal"
        aria-expanded="false"
        aria-label="Abrir accesos de Facturacion"
    >
        <span class="global-facturacion-fab__icon">
            <i class="fas fa-file-invoice-dollar"></i>
        </span>
        <span class="global-facturacion-fab__text">Facturacion</span>
        @if ($facturacionItemsCount > 0)
            <span class="global-facturacion-fab__badge">{{ $facturacionItemsCount }}</span>
        @endif
    </button>

    <div
        class="global-shortcut-modal"
        id="facturacionShortcutModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionShortcutTitle"
    >
        <div class="global-shortcut-modal__backdrop" data-close-facturacion-modal="true"></div>
        <div class="global-shortcut-modal__panel" role="document">
            <div class="global-shortcut-modal__body">
            <div class="global-shortcut-modal__head">
                <div>
                    <h3 id="facturacionShortcutTitle" class="global-shortcut-modal__title">Facturacion</h3>
                </div>
                <div class="global-shortcut-modal__head-actions">
                    <button type="button" class="global-shortcut-monitor-btn" id="facturacionMonitorConfigBtn">
                        <i class="fas fa-desktop"></i>
                        <span>Pantalla QR</span>
                    </button>
                    <button type="button" class="global-shortcut-modal__close" id="closeFacturacionShortcut" aria-label="Cerrar modal de Facturacion">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            @if ($shouldRenderShortcutFeedback)
                <div class="global-shortcut-feedback global-shortcut-feedback--{{ $facturacionFeedback['type'] ?? 'info' }}" id="facturacionFeedbackAlert">
                    <div class="global-shortcut-feedback__icon">
                        <i class="fas @if(($facturacionFeedback['type'] ?? '') === 'success') fa-check-circle @elseif(($facturacionFeedback['type'] ?? '') === 'warning') fa-exclamation-triangle @elseif(($facturacionFeedback['type'] ?? '') === 'error') fa-times-circle @else fa-info-circle @endif"></i>
                    </div>
                    <div class="global-shortcut-feedback__body">
                        <strong>{{ $facturacionFeedback['title'] ?? 'Resultado de Facturacion' }}</strong>
                        <p>{{ $facturacionFeedback['message'] ?? '' }}</p>
                        @if (!empty($facturacionFeedback['detail']))
                            <span>{{ $facturacionFeedback['detail'] }}</span>
                        @endif
                    </div>
                </div>
            @endif

            @if (!$isCajaAbierta)
                <section class="global-shortcut-closed-mode">
                    <div class="global-shortcut-closed-mode__icon">
                        <i class="fas fa-lock"></i>
                    </div>
                    <h4>Caja cerrada</h4>
                    <p>La interfaz de Facturacion esta deshabilitada. Para continuar, abre caja diaria.</p>
                </section>
            @endif

            @if ($isCajaAbierta && $isRejectedDraft)
                <div class="global-shortcut-edit-hint">
                    <strong>Corrige antes de reenviar</strong>
                    <p>Puedes editar cliente, emision y los items del borrador antes de volver a intentar.</p>
                    <span>Cuando aparezca el mensaje de cambios guardados, ya puedes usar <b>Reintentar emision</b>.</span>
                </div>
            @endif

            @if ($isCajaAbierta && $draftEmissionIssues->isNotEmpty())
                <div class="global-shortcut-issue-box">
                    <strong>Campos observados por Facturacion</strong>
                    <p>Corrige solo los datos marcados abajo. Cada boton abre el item exacto y enfoca el campo rechazado.</p>
                    <div class="global-shortcut-issue-list">
                        @foreach ($draftEmissionIssues as $issue)
                            @php
                                $issueItem = $issue['item'];
                            @endphp
                            <div class="global-shortcut-issue-card">
                                <div class="global-shortcut-issue-card__body">
                                    <span class="global-shortcut-issue-card__label">Item {{ $issue['item_index'] + 1 }} | {{ $issue['field_label'] }}</span>
                                    <strong>{{ $issueItem->codigo ?: ($issueItem->titulo ?: 'Item sin codigo') }}</strong>
                                    <p>{{ $issue['message'] }}</p>
                                </div>
                                <button
                                    type="button"
                                    class="global-shortcut-secondary-btn global-shortcut-secondary-btn--link"
                                    data-edit-facturacion-item="true"
                                    data-focus-field="{{ $issue['field'] }}"
                                    data-item-id="{{ $issueItem->id }}"
                                    data-item-origen-tipo="{{ (string) ($issueItem->origen_tipo ?? '') }}"
                                    data-item-servicio-familia="{{ (string) data_get($issueItem->resumen_origen, 'servicio_familia', '') }}"
                                    data-item-codigo="{{ $issueItem->codigo }}"
                                    data-item-titulo="{{ $issueItem->titulo }}"
                                    data-item-servicio="{{ $issueItem->nombre_servicio }}"
                                    data-item-destinatario="{{ $issueItem->nombre_destinatario }}"
                                    data-item-contenido="{{ (string) data_get($issueItem->resumen_origen, 'contenido', '') }}"
                                    data-item-direccion="{{ (string) data_get($issueItem->resumen_origen, 'direccion', '') }}"
                                    data-item-ciudad="{{ (string) data_get($issueItem->resumen_origen, 'ciudad', '') }}"
                                    data-item-peso="{{ (string) data_get($issueItem->resumen_origen, 'peso', '') }}"
                                    data-item-codigo-paquete="{{ (string) data_get($issueItem->resumen_origen, 'codigo_paquete', '') }}"
                                    data-item-codigo-servicio="{{ (string) data_get($issueItem->resumen_origen, 'codigo_servicio', '') }}"
                                    data-item-precio="{{ number_format((float) $facturacionResolveUnitBase($issueItem), 2, '.', '') }}"
                                    data-item-cantidad="{{ $facturacionResolveQuantity($issueItem) }}"
                                    data-item-actividad-economica="{{ (string) data_get($issueItem->resumen_origen, 'actividad_economica', '') }}"
                                    data-item-codigo-sin="{{ (string) data_get($issueItem->resumen_origen, 'codigo_sin', '') }}"
                                    data-item-codigo-producto="{{ (string) data_get($issueItem->resumen_origen, 'codigo_producto', '') }}"
                                    data-item-descripcion-servicio="{{ (string) data_get($issueItem->resumen_origen, 'descripcion_servicio', '') }}"
                                    data-item-unidad-medida="{{ (string) data_get($issueItem->resumen_origen, 'unidad_medida', '') }}"
                                >
                                    Corregir {{ $issue['field_label'] }}
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="global-shortcut-operacion @if(!$isCajaAbierta) is-hidden-locked @endif">
            <form
                method="POST"
                action="{{ route('facturacion.cart.billing.update') }}"
                class="global-shortcut-billing-inline"
                id="facturacionBillingInlineForm"
                data-autosave="true"
            >
                @csrf
                @method('PUT')
                <input type="hidden" name="cart_id" value="{{ (string) ($activeFacturacionCart?->id ?? '') }}">
                <input type="hidden" name="modalidad_facturacion" id="facturacionBillingModeInput" value="con_datos">
                <input type="hidden" name="canal_emision" id="facturacionInvoiceChannelInput" value="{{ $activeInvoiceChannel }}">
                <input type="hidden" name="qr_payment_method" id="facturacionQrPaymentMethodInput" value="{{ $activeQrPaymentMethod }}">
                <input type="hidden" id="facturacionAutoEmitInvoiceInput" value="{{ $activeAutoEmitInvoice }}">
                <input type="hidden" name="tipo_documento" id="facturacionBillingDocumentTypeHidden" value="{{ (string) ($activeFacturacionCart?->tipo_documento ?? '') }}">

                <div class="global-shortcut-selector-block">
                    <div class="global-shortcut-selector-group">
                        <span class="global-shortcut-selector-label">Emision</span>
                        <div class="global-shortcut-choice-row global-shortcut-choice-row--invoice-channel {{ $visibleInvoiceModeCount <= 1 ? 'global-shortcut-choice-row--single' : ($visibleInvoiceModeCount === 2 ? 'global-shortcut-choice-row--double' : ($visibleInvoiceModeCount === 3 ? 'global-shortcut-choice-row--triple' : 'global-shortcut-choice-row--quad')) }}" role="tablist" aria-label="Modo de emisión y cobro">
                            @if($showFacturaElectronicaButton)
                            <button type="button" class="global-shortcut-choice-btn @if($activeInvoiceMode === 'factura_electronica') is-active @endif" data-invoice-channel-choice="factura_electronica" @disabled(!$isCajaAbierta || $activeQrPaymentMethodLocked)>
                                <span class="global-shortcut-choice-btn__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <path d="M7 3.75h7.5L19.25 8.5V19a1.25 1.25 0 0 1-1.25 1.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                        <path d="M14.5 3.75V8.5h4.75" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                        <path d="M8.75 12h6.5M8.75 15.25h6.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                                    </svg>
                                </span>
                                <span class="global-shortcut-choice-btn__content">
                                    <span class="global-shortcut-choice-btn__title">Factura electronica</span>
                                    <span class="global-shortcut-choice-btn__meta">Emision fiscal</span>
                                </span>
                            </button>
                            @endif
                            @if($showQrFacturaButton)
                            <button type="button" class="global-shortcut-choice-btn @if($activeInvoiceMode === 'qr_factura') is-active @endif" data-invoice-channel-choice="qr_factura" @disabled(!$isCajaAbierta || $activeQrPaymentMethodLocked)>
                                <span class="global-shortcut-choice-btn__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <path d="M4.75 4.75h5.5v5.5h-5.5zM13.75 4.75h5.5v5.5h-5.5zM4.75 13.75h5.5v5.5h-5.5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                        <path d="M15 13.75h1.5v1.5H15zM18 16.25h1.25v3H16.5V18h1.5v-1.75ZM13.75 18h1.75v1.25h-1.75z" fill="currentColor"/>
                                    </svg>
                                </span>
                                <span class="global-shortcut-choice-btn__content">
                                    <span class="global-shortcut-choice-btn__title">QR + factura</span>
                                    <span class="global-shortcut-choice-btn__meta">Cobro y luego fiscal</span>
                                </span>
                            </button>
                            @endif
                            @if($showQrSoloButton)
                            <button type="button" class="global-shortcut-choice-btn @if($activeInvoiceMode === 'qr_solo') is-active @endif" data-invoice-channel-choice="qr_solo" @disabled(!$isCajaAbierta || $activeQrPaymentMethodLocked)>
                                <span class="global-shortcut-choice-btn__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <path d="M4.75 4.75h5.5v5.5h-5.5zM13.75 4.75h5.5v5.5h-5.5zM4.75 13.75h5.5v5.5h-5.5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                                        <path d="M15 13.75h1.5v1.5H15zM18 16.25h1.25v3H16.5V18h1.5v-1.75ZM13.75 18h1.75v1.25h-1.75z" fill="currentColor"/>
                                    </svg>
                                </span>
                                <span class="global-shortcut-choice-btn__content">
                                    <span class="global-shortcut-choice-btn__title">QR solo pago</span>
                                    <span class="global-shortcut-choice-btn__meta">Cobro QR sin emitir factura automaticamente</span>
                                </span>
                            </button>
                            @endif
                            @if($showTarjetaNfcButton)
                            <button type="button" class="global-shortcut-choice-btn @if($activeInvoiceMode === 't2p_factura') is-active @endif" data-invoice-channel-choice="t2p_factura" @disabled(!$isCajaAbierta || $activeQrPaymentMethodLocked)>
                                <span class="global-shortcut-choice-btn__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <rect x="3.75" y="5.5" width="16.5" height="13" rx="2" stroke="currentColor" stroke-width="1.7"/>
                                        <path d="M4.5 9h15M7 14.5h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                                        <path d="M14.5 12.5c1.1.7 1.1 2.3 0 3M16.5 11c2.1 1.4 2.1 4.6 0 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                                    </svg>
                                </span>
                                <span class="global-shortcut-choice-btn__content">
                                    <span class="global-shortcut-choice-btn__title">Tarjeta NFC + factura</span>
                                    <span class="global-shortcut-choice-btn__meta">QPOS activa; factura al confirmar</span>
                                </span>
                            </button>
                            @endif
                        </div>
                        @if($activeQrPaymentMethodLocked)
                            <small class="text-warning">Este carrito ya tiene un cobro Qhantuy {{ $draftEstadoPago === 'pagado' ? 'confirmado' : 'pendiente' }}; el flujo queda bloqueado para conservar el medio asociado.</small>
                        @endif
                        @unless($hasAvailableInvoiceMode)
                            <div class="alert alert-warning mt-3 mb-0" role="status">
                                Tu rol no tiene un metodo de cobro habilitado. Solicita al administrador que configure los permisos de Facturacion.
                            </div>
                        @endunless
                    </div>
                </div>

                <div class="global-shortcut-billing-inline__grid" id="facturacionBillingFields">
                    <div class="global-shortcut-field global-shortcut-field--full">
                        <label for="facturacionBillingFrequentDemoSearch">Buscar cliente frecuente</label>
                        <input
                            type="text"
                            id="facturacionBillingFrequentDemoSearch"
                            data-demo-billing-search
                            placeholder="Busca por NIT o CI. Ej. 4316"
                            autocomplete="off"
                            @disabled(!$isCajaAbierta)
                        >
                        <div id="facturacionBillingFrequentDemoResults" data-demo-billing-results style="margin-top:8px;"></div>
                    </div>
                    <div class="global-shortcut-field">
                        <label for="facturacionBillingDocumentNumber">Numero de documento</label>
                        <input
                            type="text"
                            id="facturacionBillingDocumentNumber"
                            name="numero_documento"
                            value="{{ $activeFacturacionCart?->numero_documento }}"
                            placeholder="Ej. 1003579028"
                            @disabled(!$isCajaAbierta)
                        >
                    </div>
                    <div class="global-shortcut-field" id="facturacionBillingComplementField">
                        <label for="facturacionBillingDocumentComplement">Complemento</label>
                        <input
                            type="text"
                            id="facturacionBillingDocumentComplement"
                            name="complemento_documento"
                            value="{{ $activeFacturacionCart?->complemento_documento }}"
                            @disabled(!$isCajaAbierta)
                        >
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full">
                        <label for="facturacionBillingName">Razon social</label>
                        <input
                            type="text"
                            id="facturacionBillingName"
                            name="razon_social"
                            value="{{ $activeFacturacionCart?->razon_social }}"
                            placeholder="NOMBRE O RAZON SOCIAL"
                            style="text-transform: uppercase;"
                            @readonly(trim((string) ($activeFacturacionCart?->numero_documento ?? '')) === '99002')
                            @disabled(!$isCajaAbierta)
                        >
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full">
                        <div class="global-shortcut-field-head">
                            <label for="facturacionBillingEmail">Correo factura</label>
                            <label class="global-shortcut-email-toggle" for="facturacionBillingEmailToggle">
                                <input
                                    type="checkbox"
                                    id="facturacionBillingEmailToggle"
                                    data-billing-email-toggle="true"
                                    @checked($hasCustomBillingEmail)
                                    @disabled(!$isCajaAbierta)
                                >
                                <span>Editar correo cliente</span>
                            </label>
                        </div>
                        <input
                            type="email"
                            id="facturacionBillingEmail"
                            name="correo_facturacion"
                            value="{{ $activeBillingEmail }}"
                            placeholder="correo@dominio.com"
                            autocomplete="email"
                            data-default-email="{{ $defaultBillingEmail }}"
                            @readonly(!$hasCustomBillingEmail)
                            @disabled(!$isCajaAbierta)
                        >
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full">
                        <label for="facturacionBillingDocumentType">Documentacion</label>
                        <select id="facturacionBillingDocumentType" disabled aria-disabled="true">
                            <option value="">Selecciona</option>
                            @foreach ($billingDocumentTypes as $value => $label)
                                <option value="{{ $value }}" @selected(($activeFacturacionCart?->tipo_documento ?? null) == $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>

            <div class="global-shortcut-cart-summary">
                <div class="global-shortcut-cart-summary__metric">
                    <span>Items</span>
                    <strong>{{ $facturacionItemsCount }}</strong>
                </div>
                <div class="global-shortcut-cart-summary__metric">
                    <span>Total</span>
                    <strong>Bs {{ \App\Support\BolivianNumber::format($facturacionCartTotal, 2) }}</strong>
                </div>
            </div>

            <div class="global-shortcut-cart-block">
                <div class="global-shortcut-cart-block__head">
                    <strong>Detalle de venta</strong>
                    <div class="global-shortcut-cart-block__actions">
                        @if ($activeFacturacionCart)
                            <form
                                method="POST"
                                action="{{ route('facturacion.cart.clear') }}"
                                class="global-shortcut-confirm-form"
                                data-confirm-title="{{ $facturacionItems->isNotEmpty() ? 'Vaciar carrito' : 'Eliminar borrador' }}"
                                data-confirm-message="{{ $facturacionItems->isNotEmpty()
                                    ? 'Se eliminaran todos los items del borrador de Facturacion. Puedes volver a agregarlos despues si hace falta.'
                                    : 'Se eliminara el borrador actual de Facturacion para que puedas empezar de nuevo o cerrar caja.' }}"
                                data-confirm-note="Se conservaran intactos los registros operativos. Solo se limpiara el borrador actual del carrito."
                                data-confirm-cta="{{ $facturacionItems->isNotEmpty() ? 'Si, vaciar' : 'Si, eliminar' }}"
                            >
                                @csrf
                                <button type="submit" class="global-shortcut-link-btn">
                                    {{ $facturacionItems->isNotEmpty() ? 'Vaciar carrito' : 'Eliminar borrador' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($facturacionItems->isEmpty())
                    <div class="global-shortcut-cart-empty">
                        <div class="global-shortcut-cart-empty__icon" aria-hidden="true">
                            <i class="fas fa-shopping-basket"></i>
                        </div>
                        <strong>{{ $activeFacturacionCart ? 'Borrador sin items' : 'Carrito vacio' }}</strong>
                        <p>{{ $activeFacturacionCart ? 'Este borrador sigue activo aunque ya no tenga items. Puedes eliminarlo si ya no lo necesitas.' : 'No agregaste items para Facturacion.' }}</p>
                    </div>
                @else
                    <div class="global-shortcut-cart-list">
                        @foreach ($facturacionItems->sortByDesc('id') as $item)
                            @php
                                $itemCantidad = $facturacionResolveQuantity($item);
                                $itemServiceCode = strtoupper(trim((string) data_get($item->resumen_origen, 'codigo_servicio', '')));
                                if (!in_array($itemServiceCode, ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'], true)) {
                                    preg_match('/^(SRVE-(?:2|3|4|12))(?:\.|\s*-|$)/i', (string) ($item->codigo ?? ''), $itemServiceCodeMatch);
                                    $itemServiceCode = strtoupper($itemServiceCodeMatch[1] ?? '');
                                }
                                $itemPricePending = in_array($itemServiceCode, ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'], true)
                                    && (float) $facturacionResolveUnitBase($item) <= 0;
                            @endphp
                            <article class="global-shortcut-cart-item">
                                <div class="global-shortcut-cart-item__top">
                                    <strong>{{ $item->titulo }}</strong>
                                    @if($itemCantidad > 1)
                                        <span class="global-shortcut-cart-item__quantity">x{{ $itemCantidad }}</span>
                                    @endif
                                    <span class="global-shortcut-cart-item__amount">Bs {{ \App\Support\BolivianNumber::format((float) $item->total_linea, 2) }}</span>
                                </div>
                                <div class="global-shortcut-cart-item__meta">
                                    <span>{{ $item->codigo ?: 'Sin codigo' }}</span>
                                    <span>{{ $item->nombre_servicio ?: 'Servicio no identificado' }}</span>
                                </div>
                                @if ($itemPricePending)
                                    <div class="global-shortcut-cart-item__price-pending">Precio pendiente · Completa antes de emitir</div>
                                @endif
                                @if ($itemCantidad > 1)
                                    <div class="global-shortcut-cart-item__quantity-note">
                                        Cantidad en carrito: x{{ $itemCantidad }}
                                    </div>
                                @endif
                                @if (!empty($item->nombre_destinatario))
                                    <div class="global-shortcut-cart-item__recipient">
                                        Destinatario: {{ $item->nombre_destinatario }}
                                    </div>
                                @endif
                                @php
                                    $visibleExtras = collect((array) $item->servicios_extra)
                                        ->filter(fn ($extra) => (float) ($extra['amount'] ?? 0) > 0);
                                @endphp
                                @if ($visibleExtras->isNotEmpty())
                                    <div class="global-shortcut-cart-item__extras">
                                        @foreach ($visibleExtras as $extra)
                                            <span class="global-shortcut-chip">
                                                {{ $extra['name'] ?? 'Extra' }} | Bs {{ \App\Support\BolivianNumber::format((float) ($extra['amount'] ?? 0), 2) }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="global-shortcut-cart-item__actions">
                                    <button
                                        type="button"
                                        class="global-shortcut-link-btn"
                                        data-edit-facturacion-item="true"
                                        data-item-id="{{ $item->id }}"
                                        data-item-origen-tipo="{{ (string) ($item->origen_tipo ?? '') }}"
                                        data-item-servicio-familia="{{ (string) data_get($item->resumen_origen, 'servicio_familia', '') }}"
                                        data-item-codigo="{{ $item->codigo }}"
                                        data-item-titulo="{{ $item->titulo }}"
                                        data-item-servicio="{{ $item->nombre_servicio }}"
                                        data-item-destinatario="{{ $item->nombre_destinatario }}"
                                        data-item-contenido="{{ (string) data_get($item->resumen_origen, 'contenido', '') }}"
                                        data-item-direccion="{{ (string) data_get($item->resumen_origen, 'direccion', '') }}"
                                        data-item-ciudad="{{ (string) data_get($item->resumen_origen, 'ciudad', '') }}"
                                        data-item-peso="{{ (string) data_get($item->resumen_origen, 'peso', '') }}"
                                        data-item-codigo-paquete="{{ (string) data_get($item->resumen_origen, 'codigo_paquete', '') }}"
                                        data-item-codigo-servicio="{{ (string) data_get($item->resumen_origen, 'codigo_servicio', '') }}"
                                        data-item-precio="{{ number_format((float) $facturacionResolveUnitBase($item), 2, '.', '') }}"
                                        data-item-cantidad="{{ $itemCantidad }}"
                                        data-item-actividad-economica="{{ (string) data_get($item->resumen_origen, 'actividad_economica', '') }}"
                                        data-item-codigo-sin="{{ (string) data_get($item->resumen_origen, 'codigo_sin', '') }}"
                                        data-item-codigo-producto="{{ (string) data_get($item->resumen_origen, 'codigo_producto', '') }}"
                                        data-item-descripcion-servicio="{{ (string) data_get($item->resumen_origen, 'descripcion_servicio', '') }}"
                                        data-item-unidad-medida="{{ (string) data_get($item->resumen_origen, 'unidad_medida', '') }}"
                                    >
                                        Editar
                                    </button>
                                    <form
                                        method="POST"
                                        action="{{ route('facturacion.cart.items.destroy', $item->id) }}"
                                        class="global-shortcut-confirm-form"
                                        data-confirm-title="Quitar item"
                                        data-confirm-message="Este item se quitara del borrador de Facturacion. No afectara ninguna factura final."
                                        data-confirm-note="Si fue un error, luego puedes volver a agregarlo desde la operacion correspondiente."
                                        data-confirm-cta="Si, quitar"
                                        data-remove-item-quantity="{{ $itemCantidad }}"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="cantidad" value="1">
                                        <input type="hidden" name="current_quantity" value="{{ $itemCantidad }}">
                                        <button type="submit" class="global-shortcut-link-btn global-shortcut-link-btn--danger">
                                            Quitar
                                        </button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            <details class="global-shortcut-scan-panel global-shortcut-scan-panel--entry" @if($shouldOpenFacturacionAddPanel) open @endif>
                <summary class="global-shortcut-scan-panel__summary">
                    <span class="global-shortcut-scan-panel__summary-main">
                        <span class="global-shortcut-scan-panel__summary-icon" aria-hidden="true">
                            <i class="fas fa-plus"></i>
                        </span>
                        <span class="global-shortcut-scan-panel__summary-copy">
                            <span class="global-shortcut-scan-panel__title">Agregar item</span>
                        </span>
                    </span>
                </summary>
                <div class="global-shortcut-scan-panel__body">
                    <div class="global-shortcut-add-compact">
                        <section class="global-shortcut-add-compact__section">
                            <label for="facturacionScanCode" class="global-shortcut-add-compact__label">Codigo</label>
                    <form
                        method="POST"
                        action="{{ route('facturacion.cart.scan-add') }}"
                        class="global-shortcut-scan-form"
                        id="facturacionScanForm"
                        data-processing-pill="Carrito en actualizacion"
                        data-processing-title="Agregando al carrito"
                        data-processing-text="Estamos agregando el paquete al carrito, espera un momento..."
                    >
                        @csrf
                        <input type="hidden" name="selected_match_type" id="facturacionSelectedMatchType" value="">
                        <input type="hidden" name="selected_match_id" id="facturacionSelectedMatchId" value="">
                        <div class="global-shortcut-scan-form__row">
                            <input
                                type="text"
                                name="scan_code"
                                id="facturacionScanCode"
                                value="{{ old('scan_code') }}"
                                placeholder="Escanea aqui el codigo"
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                @disabled(!$isCajaAbierta)
                            >
                            <button type="submit" class="global-shortcut-secondary-btn" @disabled(!$isCajaAbierta)>
                                Agregar
                            </button>
                        </div>
                    </form>
                        </section>

                        @if ($facturacionConceptos->isNotEmpty())
                            <section class="global-shortcut-add-compact__section">
                                <label for="facturacionConceptoSelect" class="global-shortcut-add-compact__label">Cobro extra</label>
                        <form
                            method="POST"
                            action="{{ route('facturacion.cart.conceptos.store') }}"
                            class="global-shortcut-scan-form"
                            id="facturacionConceptoForm"
                            data-processing-pill="Carrito en actualizacion"
                            data-processing-title="Agregando cobro"
                            data-processing-text="Estamos agregando el cobro adicional al carrito, espera un momento..."
                        >
                            @csrf
                            <div class="facturacion-concepto-picker">
                                <div class="global-shortcut-field global-shortcut-field--full facturacion-concepto-picker__select">
                                    <select
                                        id="facturacionConceptoSelect"
                                        @disabled(!$isCajaAbierta)
                                    >
                                        <option value="">Selecciona un concepto facturable</option>
                                        @foreach ($facturacionConceptos as $conceptoFacturable)
                                            <option
                                                value="{{ $conceptoFacturable->id }}"
                                                data-precio-base="{{ number_format((float) $conceptoFacturable->precio_base, 2, '.', '') }}"
                                                data-concepto-nombre="{{ $conceptoFacturable->nombre }}"
                                                data-concepto-codigo="{{ $conceptoFacturable->codigo }}"
                                                data-concepto-descripcion="{{ $conceptoFacturable->descripcion ?? $conceptoFacturable->nombre }}"
                                            >
                                                {{ $conceptoFacturable->nombre }} | {{ $conceptoFacturable->codigo }} | Bs {{ \App\Support\BolivianNumber::format((float) $conceptoFacturable->precio_base, 2) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="facturacion-concepto-picker__actions">
                                    <button type="button" id="facturacionConceptoOpenModal" class="global-shortcut-secondary-btn facturacion-concepto-picker__submit" @disabled(!$isCajaAbierta)>
                                        Agregar cobro
                                    </button>
                                </div>
                                <p class="facturacion-concepto-picker__hint">Al continuar se abrira un modal para definir cantidad, precio unitario y descripcion antes de agregar el cobro al carrito.</p>
                            </div>
                            <div class="global-shortcut-scan-form__row global-shortcut-scan-form__row--select facturacion-concepto-picker__legacy-submit" hidden>
                                <button type="submit" class="global-shortcut-secondary-btn" @disabled(!$isCajaAbierta)>
                                    Agregar cobro
                                </button>
                            </div>
                        </form>
                            </section>
                        @endif
                    </div>
                </div>
            </details>

            </div>

            </div>

            <div class="global-shortcut-footer-action">
                @if (!$isCajaAbierta)
                    <div class="global-shortcut-footer-action__row global-shortcut-footer-action__row--closed">
                        <form
                            method="POST"
                            action="{{ route('facturacion.cart.caja.abrir') }}"
                            class="global-shortcut-confirm-form"
                            data-confirm-title="Abrir caja"
                            data-confirm-message="Se abrira una caja diaria."
                            data-confirm-cta="Si, abrir caja"
                            data-confirm-icon="fa-lock-open"
                            data-processing-pill="Caja diaria"
                            data-processing-title="Abriendo caja"
                            data-processing-text="Estamos preparando la caja diaria, espera un momento..."
                        >
                            @csrf
                            <button type="submit" class="global-shortcut-secondary-btn global-shortcut-secondary-btn--open-caja">
                                <i class="fas fa-lock-open" aria-hidden="true"></i>
                                <span>Abrir caja</span>
                            </button>
                        </form>
                    </div>
                @else
                    @if ($ultimaFacturacionEmitida && !empty($ultimaFacturacionEmitida->codigo_seguimiento))
                        @if ($facturacionItems->isNotEmpty())
                            <form
                                method="POST"
                                action="{{ route('facturacion.cart.emitir') }}"
                                class="global-shortcut-confirm-form"
                                data-confirm-title="{{ $emitConfirmTitle }}"
                                data-confirm-message="{{ $emitConfirmMessage }}"
                                data-confirm-note="{{ $emitConfirmNote }}"
                                data-confirm-cta="{{ $emitConfirmCta }}"
                                data-processing-pill="Preparando ticket"
                                data-processing-title="Preparando comprobante"
                                data-processing-text="La venta fue registrada. Estamos preparando el comprobante para imprimir..."
                            >
                                @csrf
                                <input type="hidden" name="cart_id" value="{{ (string) ($activeFacturacionCart?->id ?? '') }}">
                                <input type="hidden" name="modalidad_facturacion" value="con_datos" data-emit-sync-field="modalidad_facturacion">
                                <input type="hidden" name="canal_emision" value="{{ $activeInvoiceChannel }}" data-emit-sync-field="canal_emision">
                                <input type="hidden" name="qr_payment_method" value="{{ $activeQrPaymentMethod }}" data-emit-sync-field="qr_payment_method">
                                <input type="hidden" name="auto_emit_invoice" value="{{ $activeAutoEmitInvoice }}" data-emit-sync-field="auto_emit_invoice">
                                <input type="hidden" name="tipo_documento" value="{{ (string) ($activeFacturacionCart?->tipo_documento ?? '') }}" data-emit-sync-field="tipo_documento">
                                <input type="hidden" name="numero_documento" value="{{ (string) ($activeFacturacionCart?->numero_documento ?? '') }}" data-emit-sync-field="numero_documento">
                                <input type="hidden" name="complemento_documento" value="{{ (string) ($activeFacturacionCart?->complemento_documento ?? '') }}" data-emit-sync-field="complemento_documento">
                                <input type="hidden" name="razon_social" value="{{ (string) ($activeFacturacionCart?->razon_social ?? '') }}" data-emit-sync-field="razon_social">
                                <input type="hidden" name="correo_facturacion" value="{{ (string) $activeBillingEmail }}" data-emit-sync-field="correo_facturacion">
                                <button
                                    type="submit"
                                    class="global-shortcut-emit-btn"
                                    @disabled($facturacionItems->isEmpty() || !$hasAvailableInvoiceMode)
                                >
                                    {{ $isRejectedDraft ? 'Reintentar emision' : 'Emitir nueva factura' }}
                                </button>
                            </form>
                        @endif
                    @else
                        @if ($facturacionItems->isNotEmpty())
                            <form
                                method="POST"
                                action="{{ route('facturacion.cart.emitir') }}"
                                class="global-shortcut-confirm-form"
                                data-confirm-title="{{ $emitConfirmTitle }}"
                                data-confirm-message="{{ $emitConfirmMessage }}"
                                data-confirm-note="{{ $emitConfirmNote }}"
                                data-confirm-cta="{{ $emitConfirmCta }}"
                                data-processing-pill="Preparando ticket"
                                data-processing-title="Preparando comprobante"
                                data-processing-text="La venta fue registrada. Estamos preparando el comprobante para imprimir..."
                            >
                                @csrf
                                <input type="hidden" name="cart_id" value="{{ (string) ($activeFacturacionCart?->id ?? '') }}">
                                <input type="hidden" name="modalidad_facturacion" value="con_datos" data-emit-sync-field="modalidad_facturacion">
                                <input type="hidden" name="canal_emision" value="{{ $activeInvoiceChannel }}" data-emit-sync-field="canal_emision">
                                <input type="hidden" name="qr_payment_method" value="{{ $activeQrPaymentMethod }}" data-emit-sync-field="qr_payment_method">
                                <input type="hidden" name="auto_emit_invoice" value="{{ $activeAutoEmitInvoice }}" data-emit-sync-field="auto_emit_invoice">
                                <input type="hidden" name="tipo_documento" value="{{ (string) ($activeFacturacionCart?->tipo_documento ?? '') }}" data-emit-sync-field="tipo_documento">
                                <input type="hidden" name="numero_documento" value="{{ (string) ($activeFacturacionCart?->numero_documento ?? '') }}" data-emit-sync-field="numero_documento">
                                <input type="hidden" name="complemento_documento" value="{{ (string) ($activeFacturacionCart?->complemento_documento ?? '') }}" data-emit-sync-field="complemento_documento">
                                <input type="hidden" name="razon_social" value="{{ (string) ($activeFacturacionCart?->razon_social ?? '') }}" data-emit-sync-field="razon_social">
                                <input type="hidden" name="correo_facturacion" value="{{ (string) $activeBillingEmail }}" data-emit-sync-field="correo_facturacion">
                                <button
                                    type="submit"
                                    class="global-shortcut-emit-btn"
                                    @disabled(!$hasAvailableInvoiceMode)
                                >
                                    {{ $emitActionLabel }}
                                </button>
                            </form>
                        @else
                            <button
                                type="button"
                                class="global-shortcut-emit-btn"
                                disabled
                                aria-disabled="true"
                                title="Agrega al menos un item al carrito para emitir."
                            >
                                {{ $emitActionLabel }}
                            </button>
                        @endif
                    @endif
                @endif
            </div>

        </div>
    </div>

    <div class="global-shortcut-processing-overlay" id="facturacionProcessingState" aria-live="polite" data-preview-mode="false" hidden>
        <div class="global-shortcut-processing-overlay__card" role="status" aria-label="Procesando emision">
            <div class="global-shortcut-processing-overlay__art" aria-hidden="true">
                <div class="global-shortcut-processing-overlay__glow"></div>
                <svg viewBox="0 0 360 180" class="global-shortcut-processing-overlay__svg" focusable="false">
                    <defs>
                        <linearGradient id="facturacionStageBg" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#f7fbff"/>
                            <stop offset="100%" stop-color="#eef4fb"/>
                        </linearGradient>
                        <linearGradient id="facturacionStageLine" x1="0%" y1="0%" x2="100%" y2="0%">
                            <stop offset="0%" stop-color="#20539a"/>
                            <stop offset="100%" stop-color="#4f7ec0"/>
                        </linearGradient>
                        <linearGradient id="facturacionStageAccent" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#ffd36b"/>
                            <stop offset="100%" stop-color="#ffb53f"/>
                        </linearGradient>
                    </defs>
                    <rect x="28" y="24" width="304" height="132" rx="28" fill="url(#facturacionStageBg)"/>
                    <rect x="52" y="112" width="256" height="10" rx="5" fill="#dbe6f3"/>
                    <g class="global-shortcut-processing-overlay__doc global-shortcut-processing-overlay__doc--source">
                        <rect x="80" y="54" width="78" height="94" rx="18" fill="#ffffff" stroke="#d7e3f1" stroke-width="3"/>
                        <rect x="98" y="74" width="42" height="8" rx="4" fill="#20539a" opacity=".16"/>
                        <rect x="98" y="90" width="34" height="8" rx="4" fill="#20539a" opacity=".11"/>
                        <rect x="98" y="106" width="46" height="8" rx="4" fill="#20539a" opacity=".11"/>
                        <rect x="98" y="124" width="28" height="10" rx="5" fill="url(#facturacionStageAccent)"/>
                    </g>
                    <g class="global-shortcut-processing-overlay__flow">
                        <path d="M158 102h44" fill="none" stroke="url(#facturacionStageLine)" stroke-width="6" stroke-linecap="round" opacity=".22"/>
                        <path d="M163 102h34" fill="none" stroke="url(#facturacionStageLine)" stroke-width="6" stroke-linecap="round" stroke-dasharray="12 12"/>
                        <circle cx="180" cy="102" r="8" fill="#20539a"/>
                    </g>
                    <g class="global-shortcut-processing-overlay__doc global-shortcut-processing-overlay__doc--target">
                        <rect x="204" y="44" width="86" height="104" rx="20" fill="#ffffff" stroke="#d7e3f1" stroke-width="3"/>
                        <rect x="224" y="66" width="48" height="8" rx="4" fill="#20539a" opacity=".16"/>
                        <rect x="224" y="82" width="39" height="8" rx="4" fill="#20539a" opacity=".11"/>
                        <rect x="224" y="98" width="52" height="8" rx="4" fill="#20539a" opacity=".11"/>
                        <rect x="224" y="118" width="32" height="10" rx="5" fill="url(#facturacionStageAccent)"/>
                    </g>
                    <g class="global-shortcut-processing-overlay__seal">
                        <circle cx="282" cy="58" r="20" fill="#eef5ff"/>
                        <circle cx="282" cy="58" r="13" fill="#ffffff"/>
                        <path d="M276 58l4 4 8-10" fill="none" stroke="#20539a" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                    </g>
                    <g class="global-shortcut-processing-overlay__ring">
                        <circle cx="180" cy="44" r="20" fill="none" stroke="#d7e3f1" stroke-width="6"/>
                        <circle cx="180" cy="44" r="20" fill="none" stroke="url(#facturacionStageAccent)" stroke-width="6" stroke-linecap="round" stroke-dasharray="54 72"/>
                    </g>
                </svg>
            </div>
            <div class="global-shortcut-processing-overlay__pill" id="facturacionProcessingPill">
                Facturacion en curso
            </div>
            <strong id="facturacionProcessingTitle">Emitiendo factura</strong>
            <span id="facturacionProcessingText">Procesando emision, espera un momento...</span>
            <small id="facturacionProcessingHint" hidden>Haz clic para cerrar esta vista previa.</small>
        </div>
    </div>

    <div
        class="global-shortcut-confirm"
        id="facturacionItemEditModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionItemEditTitle"
    >
        <div class="global-shortcut-confirm__backdrop" data-close-facturacion-item-edit="true"></div>
        <div class="global-shortcut-confirm__panel global-shortcut-confirm__panel--wide" role="document">
            <div class="global-shortcut-confirm__header">
                <div class="global-shortcut-confirm__icon">
                    <i class="fas fa-pen"></i>
                </div>
                <div class="global-shortcut-confirm__eyebrow">Correccion de item</div>
            </div>
            <h4 id="facturacionItemEditTitle" class="global-shortcut-confirm__title">Corregir item antes de reenviar</h4>
            <p class="global-shortcut-confirm__message" id="facturacionItemEditMessage">
                Ajusta los datos permitidos del item y guarda los cambios para volver a intentar la emision.
            </p>
            <form method="POST" action="" id="facturacionItemEditForm" class="global-shortcut-item-edit-form">
                @csrf
                @method('PUT')
                <input type="hidden" id="facturacionEditItemTitulo" name="titulo" required>
                <input type="hidden" id="facturacionEditItemServicio" name="nombre_servicio">
                <input type="hidden" id="facturacionEditItemDestinatario" name="nombre_destinatario">
                <input type="hidden" id="facturacionEditItemContenido" name="contenido">
                <input type="hidden" id="facturacionEditItemDireccion" name="direccion">
                <input type="hidden" id="facturacionEditItemCiudad" name="ciudad">
                <input type="hidden" id="facturacionEditItemPeso" name="peso">
                <input type="hidden" id="facturacionEditItemCantidad" name="cantidad" value="1">
                <input type="hidden" id="facturacionEditItemActividadEconomica" name="actividad_economica">
                <input type="hidden" id="facturacionEditItemCodigoSin" name="codigo_sin">
                <input type="hidden" id="facturacionEditItemCodigoProducto" name="codigo_producto">
                <input type="hidden" id="facturacionEditItemUnidadMedida" name="unidad_medida">
                <div class="facturacion-item-edit-hint is-hidden" id="facturacionItemEditSplitHint">
                    Este item esta agrupado. Si cambias la cantidad a un valor menor que el total, separaremos esa parte en una nueva linea para que puedas corregir sus datos.
                </div>
                <div class="facturacion-item-edit-batch is-hidden" id="facturacionItemEditBatch"></div>
                <div class="facturacion-item-edit-service-summary is-hidden" id="facturacionItemEditServiceSummary">
                    <span class="facturacion-item-edit-service-summary__icon" id="facturacionItemEditServiceIcon"><i class="fas fa-box" aria-hidden="true"></i></span>
                    <div><span>Codigo</span><strong id="facturacionItemEditServiceCode">-</strong></div>
                    <div><span>Precio base</span><strong id="facturacionItemEditServicePrice">Bs 0.00</strong></div>
                    <div class="facturacion-item-edit-service-summary__quantity">
                        <label for="facturacionEditItemServiceCantidad">Cantidad</label>
                        <input type="number" id="facturacionEditItemServiceCantidad" min="1" max="999" step="1" inputmode="numeric">
                        <label for="facturacionEditItemServicePrecio">Precio unitario</label>
                        <input type="number" id="facturacionEditItemServicePrecio" min="0" step="0.01" inputmode="decimal">
                    </div>
                </div>
                <div class="facturacion-item-edit-code-summary is-hidden" id="facturacionItemEditCodeSummary">
                    <span class="facturacion-item-edit-code-summary__icon"><i class="fas fa-barcode" aria-hidden="true"></i></span>
                    <div class="facturacion-item-edit-code-summary__code">
                        <label for="facturacionEditItemCodeCodigo">Codigo</label>
                        <input type="text" id="facturacionEditItemCodeCodigo" maxlength="120" placeholder="Codigo del item" readonly>
                    </div>
                    <div class="facturacion-item-edit-code-summary__amount">
                        <div class="facturacion-item-edit-code-summary__metric">
                            <label for="facturacionEditItemCodeCantidad">Cantidad</label>
                            <input type="number" id="facturacionEditItemCodeCantidad" min="1" max="999" step="1" inputmode="numeric" readonly>
                        </div>
                        <div class="facturacion-item-edit-code-summary__metric">
                            <label for="facturacionEditItemCodePeso">Peso (kg)</label>
                            <input type="number" id="facturacionEditItemCodePeso" min="0" step="0.001" inputmode="decimal" placeholder="0.000" readonly>
                        </div>
                        <div class="facturacion-item-edit-code-summary__metric">
                            <label for="facturacionEditItemCodePrecio">Precio unitario</label>
                            <input type="number" id="facturacionEditItemCodePrecio" min="0" step="0.01" inputmode="decimal">
                        </div>
                    </div>
                </div>
                <div class="global-shortcut-item-edit-summary" id="facturacionItemEditSummary">
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Codigo</span>
                        <strong id="facturacionEditItemCodigoResumen">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Titulo</span>
                        <strong id="facturacionEditItemTituloResumen">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Servicio</span>
                        <strong id="facturacionEditItemServicioResumen">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Destinatario</span>
                        <strong id="facturacionEditItemDestinatarioResumen">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Contenido</span>
                        <strong id="facturacionEditItemContenidoResumen">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row">
                        <span>Direccion</span>
                        <strong id="facturacionEditItemDireccionResumen">-</strong>
                    </div>
                <div class="global-shortcut-item-edit-summary__row">
                    <span>Ciudad</span>
                    <strong id="facturacionEditItemCiudadResumen">-</strong>
                </div>
                <div class="global-shortcut-item-edit-summary__row">
                    <span>Cantidad</span>
                    <strong id="facturacionEditItemCantidadResumen">1</strong>
                </div>
                </div>
                <div class="global-shortcut-item-edit-grid" id="facturacionItemEditSingleGrid">
                    <div class="global-shortcut-field global-shortcut-field--full" data-edit-field-key="codigo">
                        <label for="facturacionEditItemCodigo">Codigo del item</label>
                        <input type="text" id="facturacionEditItemCodigo" name="codigo" maxlength="120" required placeholder="Ingresa un codigo unico para esta linea">
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full" data-edit-field-key="descripcion_servicio">
                        <label for="facturacionEditItemDescripcionServicio">Descripcion del item</label>
                        <input type="hidden" id="facturacionEditItemDescripcionServicio" name="descripcion_servicio">
                        <div
                            id="facturacionEditItemDescripcionServicioLockedBox"
                            data-description-lock-container
                            class="global-shortcut-description-lock is-hidden"
                        >
                            <span class="global-shortcut-description-lock__label">Servicio base</span>
                            <strong
                                id="facturacionEditItemDescripcionServicioLocked"
                                class="global-shortcut-description-lock__value"
                            ></strong>
                        </div>
                        <textarea id="facturacionEditItemDescripcionServicioEditable" rows="3" maxlength="255" placeholder="Agrega el detalle complementario del servicio"></textarea>
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full" data-edit-field-key="precio">
                        <label for="facturacionEditItemPrecio">Precio</label>
                        <input type="number" id="facturacionEditItemPrecio" name="precio" min="0" step="0.01" required>
                    </div>
                </div>
                <section class="facturacion-item-edit-casilla is-hidden" id="facturacionItemEditCasillaFields">
                    <div class="facturacion-item-edit-casilla__grid">
                        <div class="global-shortcut-field">
                            <label for="facturacionEditItemCasillaTamano">Tamaño de casilla</label>
                            <select id="facturacionEditItemCasillaTamano">
                                <option value="">Selecciona un tamaño</option>
                                <option value="Pequeño">Pequeño</option>
                                <option value="Mediano">Mediano</option>
                                <option value="Gabeta">Gabeta</option>
                                <option value="Cajon">Cajon</option>
                            </select>
                        </div>
                        <div class="global-shortcut-field">
                            <label for="facturacionEditItemCasillaNumero">Número de casilla</label>
                            <input type="text" id="facturacionEditItemCasillaNumero" maxlength="30" inputmode="numeric" placeholder="Escribe el número">
                        </div>
                    </div>
                    <div class="global-shortcut-field">
                        <label>Descripción del servicio</label>
                        <input type="hidden" id="facturacionEditItemCasillaDescripcion" name="descripcion_servicio">
                        <div class="global-shortcut-description-lock">
                            <span class="global-shortcut-description-lock__label">Vista previa de la descripción</span>
                            <strong class="global-shortcut-description-lock__value" id="facturacionEditItemCasillaPreview">Servicio Casilla</strong>
                        </div>
                        <textarea id="facturacionEditItemCasillaPago" rows="3" maxlength="255" placeholder="Describa el tiempo del pago de la casilla."></textarea>
                    </div>
                </section>
                <section class="facturacion-item-edit-ems is-hidden" id="facturacionItemEditEmsFields">
                    <span class="facturacion-item-edit-ems__eyebrow" id="facturacionEditItemEmsEyebrow">Datos del paquete internacional</span>
                    <div class="global-shortcut-description-lock">
                        <span class="global-shortcut-description-lock__label">Descripcion final (no editable)</span>
                        <strong class="global-shortcut-description-lock__value" id="facturacionEditItemEmsDescripcion">Servicio EMS Internacional - Entrega/Envio de Paqueteria</strong>
                    </div>
                    <div class="facturacion-item-edit-ems__grid">
                        <div class="global-shortcut-field facturacion-item-edit-ems__code-field">
                            <label for="facturacionEditItemEmsCodigoPaquete">Codigo del paquete</label>
                            <div class="facturacion-ems-package-code">
                                <span id="facturacionEditItemPackageServicePrefix">SRVE-3 -</span>
                                <input type="text" id="facturacionEditItemEmsCodigoPaquete" name="codigo_paquete" maxlength="120" required placeholder="Ej. EMS-0001">
                            </div>
                        </div>
                        <div class="global-shortcut-field">
                            <label for="facturacionEditItemEmsPeso">Peso (kg)</label>
                            <input type="number" id="facturacionEditItemEmsPeso" name="peso" min="0.001" step="0.001" inputmode="decimal" required>
                        </div>
                        <div class="global-shortcut-field">
                            <label for="facturacionEditItemEmsPrecio">Precio unitario</label>
                            <input type="number" id="facturacionEditItemEmsPrecio" name="precio" min="0.01" step="0.01" inputmode="decimal" required>
                        </div>
                    </div>
                </section>
                <div class="global-shortcut-confirm__actions">
                    <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--ghost" id="facturacionItemEditCancel">
                        Cancelar
                    </button>
                    <button type="submit" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--primary" id="facturacionItemEditSubmit">
                        Guardar item
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div
        class="global-shortcut-confirm"
        id="facturacionConceptoModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionConceptoModalTitle"
    >
        <div class="global-shortcut-confirm__backdrop" data-close-facturacion-concepto="true"></div>
        <div class="global-shortcut-confirm__panel global-shortcut-confirm__panel--wide" role="document">
            <div class="global-shortcut-confirm__header">
                <div class="global-shortcut-confirm__icon">
                    <i class="fas fa-receipt"></i>
                </div>
                <div class="global-shortcut-confirm__eyebrow">Nuevo cobro</div>
            </div>
            <h4 id="facturacionConceptoModalTitle" class="global-shortcut-confirm__title">Configurar cobro antes de agregar</h4>
            <div class="small text-muted mb-3" id="facturacionConceptoManualVersionReference">
                Versión de referencia:
                <strong>{{ $facturacionVersionManualActual ? $facturacionVersionManualActual->codigo . ' · ' . $facturacionVersionManualActual->nombre : 'Sin versión registrada' }}</strong>.
                El flujo actual de precios se mantiene.
            </div>
            <form
                method="POST"
                action="{{ route('facturacion.cart.conceptos.store') }}"
                id="facturacionConceptoModalForm"
                class="global-shortcut-item-edit-form"
                novalidate
            >
                @csrf
                <input type="hidden" name="concepto_facturacion_id" id="facturacionConceptoModalConceptId" value="">
                <div class="facturacion-concepto-main-column">
                <div class="global-shortcut-item-edit-summary" id="facturacionConceptoModalResumen">
                    <div class="global-shortcut-item-edit-summary__row global-shortcut-item-edit-summary__row--name">
                        <span id="facturacionConceptoModalResumenNombreLabel">Concepto</span>
                        <strong id="facturacionConceptoModalResumenNombre">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row global-shortcut-item-edit-summary__row--code">
                        <span>Codigo</span>
                        <strong id="facturacionConceptoModalResumenCodigo">-</strong>
                    </div>
                    <div class="global-shortcut-item-edit-summary__row global-shortcut-item-edit-summary__row--price">
                        <span>Precio base</span>
                        <strong id="facturacionConceptoModalResumenPrecio">Bs 0.00</strong>
                    </div>
                    <div class="facturacion-concepto-summary__quantity" id="facturacionConceptoModalQuantitySlot"></div>
                </div>
                <div class="global-shortcut-item-edit-grid" id="facturacionConceptoFields">
                    <div class="global-shortcut-field" id="facturacionConceptoCantidadField">
                        <label for="facturacionConceptoCantidad">Cantidad</label>
                        <input type="number" name="cantidad" id="facturacionConceptoCantidad" value="1" min="1" max="999" step="1" placeholder="1" inputmode="numeric">
                    </div>
                    <div class="global-shortcut-field" id="facturacionConceptoPrecioField">
                        <label for="facturacionConceptoPrecio">Precio unitario</label>
                        <input type="number" name="precio" id="facturacionConceptoPrecio" value="" min="0.01" step="0.01" placeholder="0.01" inputmode="decimal" required>
                    </div>
                    <div class="global-shortcut-field global-shortcut-field--full" id="facturacionConceptoDescripcionField">
                        <label for="facturacionConceptoDescripcion">Descripcion del servicio</label>
                        <input type="hidden" id="facturacionConceptoDescripcionValor" name="descripcion_servicio">
                        <div
                            id="facturacionConceptoDescripcionBaseBox"
                            data-description-lock-container
                            class="global-shortcut-description-lock is-hidden"
                        >
                            <span id="facturacionConceptoDescripcionBaseLabel" class="global-shortcut-description-lock__label">Descripcion base (no editable)</span>
                            <strong
                                id="facturacionConceptoDescripcionBase"
                                class="global-shortcut-description-lock__value"
                            ></strong>
                        </div>
                        <textarea id="facturacionConceptoDescripcion" name="detalle_servicio" rows="3" maxlength="255" aria-label="Detalle editable de la descripcion" placeholder="Detalle editable del servicio" required></textarea>
                    </div>
                    <div class="global-shortcut-field facturacion-concepto-casilla-field is-hidden">
                        <label for="facturacionConceptoCasillaTamano">Tamaño de casilla</label>
                        <select name="casilla_tamano" id="facturacionConceptoCasillaTamano">
                            <option value="">Selecciona un tamaño</option>
                            <option value="Pequeño">Pequeño</option>
                            <option value="Mediano">Mediano</option>
                            <option value="Gabeta">Gabeta</option>
                            <option value="Cajon">Cajon</option>
                        </select>
                    </div>
                    <div class="global-shortcut-field facturacion-concepto-casilla-field is-hidden">
                        <label for="facturacionConceptoCasillaNumero">Número de casilla</label>
                        <input type="text" name="casilla_numero" id="facturacionConceptoCasillaNumero" maxlength="30" inputmode="numeric" placeholder="Escribe el número">
                    </div>
                </div>
                <section class="facturacion-ems-registration-summary is-hidden" id="facturacionEmsRegistrationSummary" aria-live="polite">
                    <span class="facturacion-ems-registration-summary__label">Resumen del registro</span>
                    <div class="facturacion-ems-registration-summary__metrics">
                        <div><span>Paquetes</span><strong id="facturacionEmsSummaryCount">0</strong></div>
                        <div><span>Peso total</span><strong id="facturacionEmsSummaryWeight">0.00 kg</strong></div>
                        <div><span>Total</span><strong id="facturacionEmsSummaryTotal">Bs 0.00</strong></div>
                    </div>
                </section>
                <aside class="facturacion-ems-packages-panel is-hidden" id="facturacionEmsPackagesPanel">
                    <div class="facturacion-ems-packages-panel__head">
                        <span class="facturacion-ems-packages-panel__icon"><i class="fas fa-box" aria-hidden="true"></i></span>
                        <div>
                            <strong id="facturacionEmsPackagesTitle">Paquetes EMS</strong>
                            <p>Registra codigo, peso y precio de cada paquete.</p>
                        </div>
                    </div>
                    <div class="facturacion-ems-packages-panel__list" id="facturacionEmsPackagesList"></div>
                </aside>
                <div class="global-shortcut-confirm__actions">
                    <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--ghost" id="facturacionConceptoModalCancel">
                        Cancelar
                    </button>
                    <button type="submit" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--primary" id="facturacionConceptoModalSubmit">
                        Agregar cobro al carrito
                    </button>
                </div>
                </div>
            </form>
        </div>
    </div>

    <div
        class="global-shortcut-confirm"
        id="facturacionActionConfirmModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionActionConfirmTitle"
    >
        <div class="global-shortcut-confirm__backdrop" data-close-facturacion-confirm="true"></div>
        <div class="global-shortcut-confirm__panel" role="document">
                <div class="global-shortcut-confirm__header">
                    <div class="global-shortcut-confirm__icon">
                        <i class="fas fa-circle-check" id="facturacionActionConfirmIcon"></i>
                    </div>
                    <div class="global-shortcut-confirm__eyebrow">Confirmacion de carrito</div>
                </div>
            <h4 id="facturacionActionConfirmTitle" class="global-shortcut-confirm__title">Confirmar accion</h4>
            <p class="global-shortcut-confirm__message" id="facturacionActionConfirmMessage">
                Esta accion actualizara tu borrador de Facturacion.
            </p>
            <div class="facturacion-emit-preview is-hidden" id="facturacionEmitPreviewBox">
                <div class="facturacion-emit-preview__header">
                    <strong>Verifica con el cliente antes de continuar</strong>
                    <span>Resumen previo de emision</span>
                </div>
                <div class="facturacion-emit-preview__grid" id="facturacionEmitPreviewGrid"></div>
                <div class="facturacion-emit-preview__items">
                    <div class="facturacion-emit-preview__items-head">
                        <strong>Detalle de venta</strong>
                        <span id="facturacionEmitPreviewItemsMeta">0 items</span>
                    </div>
                    <div class="facturacion-emit-preview__items-list" id="facturacionEmitPreviewItems"></div>
                </div>
            </div>
            <div class="global-shortcut-confirm__note" id="facturacionActionConfirmNoteBox">
                <span class="global-shortcut-confirm__note-label">Importante</span>
                <p id="facturacionActionConfirmNote">
                    Solo se modificara el borrador actual del carrito.
                </p>
            </div>
            <div class="global-shortcut-confirm__quantity is-hidden" id="facturacionActionConfirmQuantityBox">
                <label for="facturacionActionConfirmQuantityInput">Cantidad a quitar</label>
                <input type="number" id="facturacionActionConfirmQuantityInput" min="1" step="1" value="1">
                <small id="facturacionActionConfirmQuantityHint">Puedes quitar solo una parte del grupo.</small>
            </div>
            <div class="global-shortcut-confirm__actions">
                <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--ghost" id="facturacionActionConfirmCancel">
                    Cancelar
                </button>
                <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--danger" id="facturacionActionConfirmAccept">
                    Confirmar
                </button>
            </div>
        </div>
    </div>

    <div
        class="global-shortcut-confirm"
        id="facturacionScanSelectionModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionScanSelectionTitle"
    >
        <div class="global-shortcut-confirm__backdrop" data-close-facturacion-scan-select="true"></div>
        <div class="global-shortcut-confirm__panel global-shortcut-confirm__panel--wide" role="document">
            <div class="global-shortcut-confirm__header">
                <div class="global-shortcut-confirm__icon">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div class="global-shortcut-confirm__eyebrow">Coincidencias del codigo</div>
            </div>
            <h4 id="facturacionScanSelectionTitle" class="global-shortcut-confirm__title">Selecciona el registro correcto</h4>
            <p class="global-shortcut-confirm__message" id="facturacionScanSelectionMessage">
                El codigo aparece en varios modulos. Elige cual deseas agregar al carrito.
            </p>
            <div class="facturacion-scan-select__list" id="facturacionScanSelectionList"></div>
            <div class="global-shortcut-confirm__actions">
                <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--ghost" id="facturacionScanSelectionCancel">
                    Cancelar
                </button>
            </div>
        </div>
    </div>

    <div
        class="global-shortcut-confirm"
        id="facturacionPaidSolicitudModal"
        aria-hidden="true"
        role="dialog"
        aria-modal="true"
        aria-labelledby="facturacionPaidSolicitudTitle"
        aria-describedby="facturacionPaidSolicitudMessage"
    >
        <div class="global-shortcut-confirm__backdrop" data-close-facturacion-paid-solicitud="true"></div>
        <div class="global-shortcut-confirm__panel" role="document">
            <div class="global-shortcut-confirm__header">
                <div class="global-shortcut-confirm__icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="global-shortcut-confirm__eyebrow">Verifica la venta existente</div>
            </div>
            <h4 id="facturacionPaidSolicitudTitle" class="global-shortcut-confirm__title">Registro ya pagado o facturado</h4>
            <p id="facturacionPaidSolicitudMessage" class="global-shortcut-confirm__message"></p>
            <div class="global-shortcut-confirm__note" id="facturacionPaidSolicitudExistingBox">
                <span class="global-shortcut-confirm__note-label">Venta existente</span>
                <p id="facturacionPaidSolicitudExisting"></p>
            </div>
            <div class="global-shortcut-confirm__actions">
                <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--ghost" id="facturacionPaidSolicitudCancel">
                    Cancelar
                </button>
                <button type="button" class="global-shortcut-confirm__btn global-shortcut-confirm__btn--danger" id="facturacionPaidSolicitudAccept">
                    Agregar de todas formas
                </button>
            </div>
        </div>
    </div>

    <div class="facturacion-result-modal" id="facturacionResultModal" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="facturacion-result-modal__backdrop" data-close-facturacion-result="true"></div>
        <div class="facturacion-result-modal__panel" role="document">
            <button type="button" class="facturacion-result-modal__close" id="facturacionResultModalClose" aria-label="Cerrar resultado">x</button>
            <div class="facturacion-result-modal__icon facturacion-result-modal__icon--{{ $facturacionFeedback['type'] ?? 'info' }}" id="facturacionResultModalIcon">
                <i class="fas @if(($facturacionFeedback['type'] ?? '') === 'success') fa-check-circle @elseif(($facturacionFeedback['type'] ?? '') === 'warning') fa-exclamation-triangle @elseif(($facturacionFeedback['type'] ?? '') === 'error') fa-times-circle @else fa-info-circle @endif" id="facturacionResultModalIconGlyph"></i>
            </div>
            <h4 class="facturacion-result-modal__title" id="facturacionResultModalTitle">{{ $facturacionFeedback['title'] ?? 'Resultado de facturacion' }}</h4>
            <p class="facturacion-result-modal__message" id="facturacionResultModalMessage">{{ $facturacionFeedback['message'] ?? '' }}</p>
            <div class="facturacion-result-modal__meta-grid{{ empty($facturacionFeedback['meta']) ? ' is-hidden' : '' }}" id="facturacionResultModalMeta"></div>
            <div class="facturacion-result-modal__detail{{ empty($facturacionFeedback['detail']) ? ' is-hidden' : '' }}" id="facturacionResultModalDetail">{{ $facturacionFeedback['detail'] ?? '' }}</div>
            <div class="facturacion-result-modal__actions">
                <button type="button" class="global-shortcut-primary-btn" id="facturacionResultModalAccept">Entendido</button>
            </div>
        </div>
    </div>

    @php
        $initialQrImage = '';
        $initialQrStatus = 'HOLDING';
        $initialQrMessage = 'Escanee este QR para completar el pago.';
        $initialQrPaymentMethod = 'QRSIMPLE';
        $initialQrTransactionId = '';
        $initialQrInternalCode = '';
        $initialQrCartId = '';

        if (is_array($facturacionQrData)) {
            $initialQrPaymentMethod = strtoupper(trim((string) ($facturacionQrData['payment_method'] ?? 'QRSIMPLE')));
            if (!in_array($initialQrPaymentMethod, ['QRSIMPLE', 'T2P'], true)) {
                $initialQrPaymentMethod = 'QRSIMPLE';
            }
            $initialQrImage = trim((string) ($facturacionQrData['image_data'] ?? ''));
            $initialQrStatus = strtoupper((string) ($facturacionQrData['payment_status'] ?? 'holding'));
            $initialQrMessage = (string) ($facturacionQrData['message'] ?? $initialQrMessage);
            $initialQrTransactionId = trim((string) ($facturacionQrData['transaction_id'] ?? ''));
            $initialQrInternalCode = trim((string) ($facturacionQrData['internal_code'] ?? ''));
            $initialQrCartId = (string) ($activeFacturacionCart?->id ?? '');
        }
    @endphp
    <div class="facturacion-qr-viewer" id="facturacionQrViewer" aria-hidden="true" role="dialog" aria-modal="true">
            <div class="facturacion-qr-viewer__backdrop" data-close-facturacion-qr="true"></div>
            <div class="facturacion-qr-viewer__panel" role="document">
                <button type="button" class="facturacion-qr-viewer__close" id="facturacionQrViewerClose" aria-label="Cerrar QR">x</button>
                <h4 class="facturacion-qr-viewer__title" id="facturacionQrViewerTitle">{{ $initialQrPaymentMethod === 'T2P' ? 'Pago con tarjeta sin contacto' : 'QR de pago' }}</h4>
                <p class="facturacion-qr-viewer__subtitle" id="facturacionQrViewerSubtitle">
                    {{ $initialQrMessage }}
                </p>
                <div class="facturacion-qr-viewer__status">
                    Estado:
                    <strong id="facturacionQrViewerStatus">{{ $initialQrStatus }}</strong>
                    <span class="facturacion-qr-viewer__meta @if ($initialQrTransactionId === '') is-hidden @endif" id="facturacionQrViewerTransactionMeta">| Tx: {{ $initialQrTransactionId }}</span>
                    <span class="facturacion-qr-viewer__meta @if ($initialQrInternalCode === '') is-hidden @endif" id="facturacionQrViewerOrderMeta">| Orden: {{ $initialQrInternalCode }}</span>
                </div>
                @php
                    $qrSrc = $initialQrImage;
                    if ($initialQrImage !== '' && !str_starts_with($initialQrImage, 'data:image') && !preg_match('/^https?:\/\//i', $initialQrImage)) {
                        $qrSrc = 'data:image/png;base64,' . $initialQrImage;
                    }
                @endphp
                <div class="facturacion-qr-viewer__image-wrap @if ($initialQrImage === '') is-hidden @endif" id="facturacionQrViewerImageWrap">
                    <img src="{{ $initialQrImage !== '' ? $qrSrc : '' }}" alt="QR de pago" class="facturacion-qr-viewer__image" id="facturacionQrViewerImage">
                </div>
                <div class="facturacion-qr-viewer__empty @if ($initialQrImage !== '') is-hidden @endif" id="facturacionQrViewerEmpty">
                    @if ($initialQrPaymentMethod === 'T2P')
                        Revisa la notificación de cobro en QPOS del teléfono asignado a esta caja y pide al cliente acercar su tarjeta.
                    @else
                        El proveedor recibió la venta, pero todavía no devolvió una imagen QR. Usa “Actualizar pago/factura” para consultar el estado.
                    @endif
                </div>
                <div class="facturacion-qr-viewer__guide">
                    <div class="facturacion-qr-viewer__guide-step">
                        <span>1</span>
                        <strong id="facturacionQrViewerStepOne">{{ $initialQrPaymentMethod === 'T2P' ? 'Abre la solicitud en QPOS' : 'Comparte el QR con el cliente' }}</strong>
                    </div>
                    <div class="facturacion-qr-viewer__guide-step">
                        <span>2</span>
                        <strong id="facturacionQrViewerStepTwo">{{ $initialQrPaymentMethod === 'T2P' ? 'Pide al cliente acercar su tarjeta' : 'Espera el callback o actualiza el pago' }}</strong>
                    </div>
                    <div class="facturacion-qr-viewer__guide-step">
                        <span>3</span>
                        <strong id="facturacionQrViewerStepThree">{{ $initialQrPaymentMethod === 'T2P' ? 'Espera la confirmación antes de entregar' : 'El monto se reporta fuera de caja' }}</strong>
                    </div>
                </div>
                <form method="POST" action="{{ route('facturacion.cart.consultar') }}" class="facturacion-qr-viewer__actions">
                    @csrf
                    <input type="hidden" name="cart_id" id="facturacionQrViewerCartId" value="{{ $initialQrCartId }}">
                    <input type="hidden" name="auto_emit_invoice" id="facturacionQrViewerAutoEmitInvoice" value="{{ $activeAutoEmitInvoice }}">
                    <button type="submit" class="global-shortcut-primary-btn">Actualizar pago/factura</button>
                </form>
            </div>
        </div>

    <style>
        .global-facturacion-fab {
            position: fixed;
            right: 24px;
            bottom: 24px;
            z-index: 1080;
            border: none;
            border-radius: 999px;
            padding: 0 18px 0 14px;
            min-height: 58px;
            display: inline-flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(135deg, #20539a 0%, #0f3f78 100%);
            color: #fff;
            box-shadow: 0 18px 38px rgba(15, 63, 120, .28);
            font-weight: 700;
            letter-spacing: .01em;
            transition: transform .18s ease, box-shadow .18s ease, opacity .18s ease;
        }
        .global-facturacion-fab:hover,
        .global-facturacion-fab:focus {
            color: #fff;
            outline: none;
            transform: translateY(-2px);
            box-shadow: 0 22px 44px rgba(15, 63, 120, .34);
        }
        .global-facturacion-fab__icon {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, .16);
            font-size: 1rem;
            flex-shrink: 0;
        }
        .global-facturacion-fab__text {
            white-space: nowrap;
        }
        .facturacion-emit-preview {
            margin: 20px 22px 0;
            padding: 18px;
            border: 1px solid #d8e3f0;
            border-radius: 18px;
            background: linear-gradient(180deg, #fbfdff 0%, #f3f7fc 100%);
        }
        .facturacion-emit-preview.is-hidden {
            display: none;
        }
        .facturacion-emit-preview__header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }
        .facturacion-emit-preview__header strong {
            color: #173962;
            font-size: 1rem;
        }
        .facturacion-emit-preview__header span {
            color: #6d809d;
            font-size: .82rem;
            text-align: right;
        }
        .facturacion-emit-preview__grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .facturacion-emit-preview__card {
            padding: 14px 15px;
            border-radius: 14px;
            background: #fff;
            border: 1px solid #e0e8f3;
        }
        .facturacion-emit-preview__label {
            display: block;
            margin-bottom: 4px;
            color: #6d809d;
            font-size: .74rem;
            text-transform: uppercase;
            letter-spacing: .05em;
        }
        .facturacion-emit-preview__value {
            color: #173962;
            font-size: .98rem;
            font-weight: 700;
            line-height: 1.35;
            word-break: break-word;
        }
        .facturacion-emit-preview__items {
            border-top: 1px solid #dce6f2;
            padding-top: 14px;
        }
        .facturacion-emit-preview__items-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        .facturacion-emit-preview__items-head strong {
            color: #173962;
        }
        .facturacion-emit-preview__items-head span {
            color: #6d809d;
            font-size: .82rem;
        }
        .facturacion-emit-preview__items-list {
            display: grid;
            gap: 10px;
            max-height: 220px;
            overflow-y: auto;
        }
        .facturacion-emit-preview__item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #fff;
            border: 1px solid #e5edf7;
        }
        .facturacion-emit-preview__item-main {
            min-width: 0;
        }
        .facturacion-emit-preview__item-title {
            color: #173962;
            font-weight: 700;
            line-height: 1.35;
        }
        .facturacion-emit-preview__item-meta {
            margin-top: 2px;
            color: #6d809d;
            font-size: .84rem;
            line-height: 1.4;
        }
        .facturacion-emit-preview__item-amount {
            color: #173962;
            font-weight: 800;
            white-space: nowrap;
        }
        .global-facturacion-fab__badge {
            min-width: 24px;
            height: 24px;
            padding: 0 6px;
            border-radius: 999px;
            background: #fecc36;
            color: #173962;
            font-size: .79rem;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(0, 0, 0, .16);
        }
        .global-shortcut-modal {
            position: fixed;
            inset: 0;
            z-index: 1090;
            display: flex;
            align-items: flex-end;
            justify-content: flex-end;
            pointer-events: none;
            opacity: 0;
            transition: opacity .2s ease;
        }
        .global-shortcut-modal.is-open {
            opacity: 1;
            pointer-events: auto;
        }
        .global-shortcut-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(8, 24, 50, .45);
            backdrop-filter: blur(3px);
        }
        .global-shortcut-modal__panel {
            position: relative;
            width: min(500px, calc(100vw - 32px));
            margin: 0 24px 24px;
            border-radius: 22px;
            background: #ffffff;
            border: 1px solid rgba(32, 83, 154, .12);
            box-shadow: 0 18px 36px rgba(8, 24, 50, .2);
            max-height: calc(100vh - 32px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            transform: translateY(18px) scale(.98);
            transition: transform .22s ease;
        }
        .global-shortcut-modal.is-open .global-shortcut-modal__panel {
            transform: translateY(0) scale(1);
        }
        .facturacion-qr-viewer {
            position: fixed;
            inset: 0;
            z-index: 1400;
            display: none;
            align-items: center;
            justify-content: center;
        }
        .facturacion-qr-viewer.is-open {
            display: flex;
        }
        .facturacion-qr-viewer__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(9, 22, 44, .6);
            backdrop-filter: blur(3px);
        }
        .facturacion-qr-viewer__panel {
            position: relative;
            width: min(520px, calc(100vw - 34px));
            border-radius: 16px;
            background: #fff;
            border: 1px solid #d6e4f4;
            box-shadow: 0 20px 40px rgba(6, 20, 40, .35);
            padding: 18px 18px 16px;
            text-align: center;
        }
        .facturacion-qr-viewer__close {
            position: absolute;
            right: 10px;
            top: 10px;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            background: #eef4fd;
            color: #1d467a;
            font-weight: 800;
        }
        .facturacion-qr-viewer__title {
            margin: 4px 0 4px;
            font-size: 1.3rem;
            color: #133b6e;
            font-weight: 800;
        }
        .facturacion-qr-viewer__subtitle {
            margin: 0 0 10px;
            color: #496386;
            font-size: .92rem;
        }
        .facturacion-qr-viewer__status {
            margin-bottom: 12px;
            color: #2e4f79;
            font-size: .87rem;
        }
        .facturacion-qr-viewer__guide {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin: 0 0 14px;
            text-align: left;
        }
        .facturacion-qr-viewer__guide-step {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 12px 11px;
            border-radius: 13px;
            border: 1px solid #dce7f6;
            background: #f8fbff;
        }
        .facturacion-qr-viewer__guide-step span {
            flex: 0 0 auto;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #20539a;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: .78rem;
            font-weight: 800;
        }
        .facturacion-qr-viewer__guide-step strong {
            color: #21456f;
            font-size: .81rem;
            line-height: 1.45;
            font-weight: 700;
        }
        .facturacion-qr-viewer__meta {
            color: #6f83a3;
            font-weight: 600;
        }
        .facturacion-qr-viewer__image-wrap {
            border: 1px solid #d9e7f7;
            border-radius: 12px;
            background: #f8fbff;
            padding: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 280px;
            margin-bottom: 14px;
        }
        .facturacion-qr-viewer__image-wrap.is-hidden,
        .facturacion-qr-viewer__empty.is-hidden,
        .facturacion-qr-viewer__meta.is-hidden {
            display: none;
        }
        .facturacion-qr-viewer__image {
            max-width: min(360px, 80vw);
            width: 100%;
            height: auto;
            border-radius: 8px;
            background: #fff;
        }
        .facturacion-qr-viewer__empty {
            border: 1px dashed #c6d7ec;
            border-radius: 12px;
            background: #f8fbff;
            padding: 18px 16px;
            margin-bottom: 14px;
            color: #496386;
            font-size: .92rem;
            text-align: center;
        }
        .facturacion-qr-viewer__actions {
            display: flex;
            justify-content: center;
        }
        .facturacion-result-modal {
            position: fixed;
            inset: 0;
            z-index: 1390;
            display: none;
            align-items: center;
            justify-content: center;
        }
        .facturacion-result-modal.is-open {
            display: flex;
        }
        .facturacion-result-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(9, 22, 44, .56);
            backdrop-filter: blur(3px);
        }
        .facturacion-result-modal__panel {
            position: relative;
            width: min(460px, calc(100vw - 32px));
            border-radius: 18px;
            background: #fff;
            border: 1px solid #d6e4f4;
            box-shadow: 0 22px 46px rgba(6, 20, 40, .28);
            padding: 24px 22px 20px;
            text-align: center;
        }
        .facturacion-result-modal__close {
            position: absolute;
            right: 10px;
            top: 10px;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            background: #eef4fd;
            color: #1d467a;
            font-weight: 800;
        }
        .facturacion-result-modal__icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 12px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        .facturacion-result-modal__icon--success {
            background: #e9f8ee;
            color: #23924d;
        }
        .facturacion-result-modal__icon--warning {
            background: #fff4dd;
            color: #b7791f;
        }
        .facturacion-result-modal__icon--error {
            background: #fde8e8;
            color: #c23d3d;
        }
        .facturacion-result-modal__icon--info {
            background: #eaf2ff;
            color: #2155a3;
        }
        .facturacion-result-modal__title {
            margin: 0 0 8px;
            font-size: 1.24rem;
            color: #133b6e;
            font-weight: 800;
        }
        .facturacion-result-modal__message {
            margin: 0;
            color: #2e4f79;
            font-size: .98rem;
        }
        .facturacion-result-modal__meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-top: 14px;
            text-align: left;
        }
        .facturacion-result-modal__meta-card {
            border: 1px solid #d9e7f7;
            border-radius: 12px;
            background: #f8fbff;
            padding: 12px 13px;
        }
        .facturacion-result-modal__meta-label {
            display: block;
            margin-bottom: 4px;
            color: #6d84a5;
            font-size: .76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
        }
        .facturacion-result-modal__meta-value {
            display: block;
            color: #133b6e;
            font-size: .96rem;
            line-height: 1.25;
            word-break: break-word;
        }
        .facturacion-result-modal__meta-link {
            color: #20539a;
            font-size: .92rem;
            font-weight: 700;
            text-decoration: none;
        }
        .facturacion-result-modal__meta-link:hover,
        .facturacion-result-modal__meta-link:focus {
            text-decoration: underline;
            color: #143d74;
        }
        .facturacion-result-modal__detail {
            margin-top: 12px;
            border-radius: 12px;
            padding: 12px 14px;
            background: #f5f9ff;
            color: #577097;
            font-size: .9rem;
        }
        .facturacion-result-modal__actions {
            display: flex;
            justify-content: center;
            margin-top: 16px;
        }
        .facturacion-scan-select__list {
            display: grid;
            gap: 12px;
            padding: 18px 22px 6px;
        }
        .facturacion-scan-select__option {
            width: 100%;
            text-align: left;
            border: 1px solid #dbe7f6;
            border-radius: 18px;
            background:
                linear-gradient(135deg, #ffffff 0%, #f7fbff 100%);
            padding: 15px 16px;
            box-shadow: 0 10px 20px rgba(17, 47, 92, .06);
            transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
        }
        .facturacion-scan-select__option:hover,
        .facturacion-scan-select__option:focus {
            outline: none;
            transform: translateY(-1px);
            border-color: #bcd0eb;
            box-shadow: 0 14px 26px rgba(17, 47, 92, .12);
        }
        .facturacion-scan-select__option-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }
        .facturacion-scan-select__option-title {
            margin: 0;
            color: #173962;
            font-size: 1rem;
            font-weight: 800;
        }
        .facturacion-scan-select__option-chip {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 28px;
            padding: 0 10px;
            border-radius: 999px;
            background: #eef4ff;
            color: #20539a;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .facturacion-scan-select__option-code {
            margin-top: 8px;
            color: #35577f;
            font-size: .89rem;
            font-weight: 700;
            word-break: break-word;
        }
        .facturacion-scan-select__option-meta {
            margin-top: 10px;
            color: #7187a4;
            font-size: .8rem;
            line-height: 1.45;
        }
        .global-shortcut-modal__body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            padding: 20px 20px 14px;
        }
        .global-shortcut-modal__head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 14px;
        }
        .global-shortcut-modal__head-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .global-shortcut-monitor-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 42px;
            padding: 0 14px;
            border-radius: 999px;
            border: 1px solid #d8e3f4;
            background: linear-gradient(180deg, #ffffff, #f6f9ff);
            color: #204d95;
            font-size: .88rem;
            font-weight: 700;
            box-shadow: 0 10px 20px rgba(17, 47, 92, .06);
            transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
        }
        .global-shortcut-monitor-btn:hover,
        .global-shortcut-monitor-btn:focus {
            outline: none;
            transform: translateY(-1px);
            border-color: #bbd0ee;
            box-shadow: 0 14px 24px rgba(17, 47, 92, .10);
        }
        .global-shortcut-monitor-btn.is-active {
            border-color: #cfe1a2;
            color: #2b6d16;
            background: linear-gradient(180deg, #f7ffe8, #eef9d1);
        }
        .global-shortcut-modal__eyebrow {
            margin: 0 0 6px;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #20539a;
        }
        .global-shortcut-modal__title {
            margin: 0;
            font-size: 1.4rem;
            font-weight: 700;
            color: #14345f;
        }
        .global-shortcut-feedback {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 14px;
            padding: 13px 14px;
            border-radius: 16px;
            border: 1px solid transparent;
            position: relative;
        }
        .global-shortcut-feedback--success {
            background: #edf9f1;
            border-color: #cfead8;
            color: #1f6a3e;
        }
        .global-shortcut-feedback--warning {
            background: #fff7ec;
            border-color: #f6dec0;
            color: #9a5a00;
        }
        .global-shortcut-feedback--error {
            background: #fff1f0;
            border-color: #f2cfca;
            color: #a33e34;
        }
        .global-shortcut-feedback--info {
            background: #eef5ff;
            border-color: #d5e4fb;
            color: #20539a;
        }
        .global-shortcut-feedback.is-dismissing {
            opacity: 0;
            transform: translateY(-6px);
            transition: opacity .25s ease, transform .25s ease;
            pointer-events: none;
        }
        .global-shortcut-feedback__icon {
            width: 36px;
            height: 36px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, .72);
            font-size: 1rem;
            flex: 0 0 auto;
        }
        .global-shortcut-feedback__body {
            min-width: 0;
        }
        .global-shortcut-feedback__body strong {
            display: block;
            font-size: .94rem;
            font-weight: 800;
        }
        .global-shortcut-feedback__body p {
            margin: 3px 0 0;
            font-size: .88rem;
            line-height: 1.5;
        }
        .global-shortcut-feedback__body span {
            display: block;
            margin-top: 6px;
            font-size: .82rem;
            line-height: 1.45;
            opacity: .92;
        }
        .global-shortcut-feedback__close {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 28px;
            height: 28px;
            border: none;
            border-radius: 999px;
            background: rgba(255, 255, 255, .74);
            color: currentColor;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform .18s ease, background .18s ease, opacity .18s ease;
        }
        .global-shortcut-feedback__close:hover,
        .global-shortcut-feedback__close:focus {
            background: rgba(255, 255, 255, .94);
            opacity: 1;
            outline: none;
            transform: scale(1.04);
        }
        .global-shortcut-edit-hint {
            margin-bottom: 12px;
            padding: 12px 14px;
            border-radius: 16px;
            background: #fff8e8;
            border: 1px solid #f4dfb3;
            color: #8a5300;
        }
        .global-shortcut-edit-hint strong {
            display: block;
            font-size: .92rem;
            font-weight: 800;
        }
        .global-shortcut-edit-hint p {
            margin: 4px 0 0;
            font-size: .87rem;
            line-height: 1.45;
        }
        .global-shortcut-edit-hint span {
            display: block;
            margin-top: 6px;
            font-size: .81rem;
            line-height: 1.4;
        }
        .global-shortcut-workflow-board {
            margin-bottom: 14px;
            padding: 16px;
            border-radius: 18px;
            border: 1px solid #dbe7f5;
            background:
                radial-gradient(circle at top left, rgba(255, 196, 64, .16), transparent 32%),
                linear-gradient(135deg, #ffffff 0%, #f7fbff 100%);
            box-shadow: 0 12px 30px rgba(17, 47, 92, .08);
        }
        .global-shortcut-workflow-board.is-muted {
            opacity: .84;
        }
        .global-shortcut-workflow-board__hero {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 14px;
        }
        .global-shortcut-workflow-board__copy strong {
            display: block;
            margin: 0;
            color: #14345f;
            font-size: 1rem;
            font-weight: 800;
        }
        .global-shortcut-workflow-board__copy p {
            margin: 6px 0 0;
            color: #557095;
            font-size: .87rem;
            line-height: 1.5;
        }
        .global-shortcut-workflow-board__eyebrow {
            display: inline-flex;
            align-items: center;
            margin-bottom: 8px;
            padding: 5px 10px;
            border-radius: 999px;
            background: #edf4ff;
            color: #20539a;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .global-shortcut-workflow-board__badge {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            padding: 8px 12px;
            border-radius: 999px;
            background: #fff7e8;
            color: #9a5a00;
            border: 1px solid #f3ddb1;
            font-size: .74rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .05em;
        }
        .global-shortcut-workflow-board__grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }
        .global-shortcut-workflow-card {
            min-height: 88px;
            padding: 13px 14px;
            border-radius: 15px;
            border: 1px solid #deebf8;
            background: rgba(255, 255, 255, .92);
        }
        .global-shortcut-workflow-card span {
            display: block;
            margin-bottom: 6px;
            color: #7890ae;
            font-size: .72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
        }
        .global-shortcut-workflow-card strong {
            display: block;
            color: #14345f;
            font-size: .9rem;
            line-height: 1.45;
            font-weight: 800;
        }
        .global-shortcut-workflow-track {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
        }
        .global-shortcut-workflow-track__step {
            position: relative;
            padding: 12px 12px 12px 40px;
            border-radius: 14px;
            border: 1px solid #dde8f6;
            background: #f9fbfe;
            min-height: 62px;
        }
        .global-shortcut-workflow-track__step strong {
            display: block;
            color: #24456f;
            font-size: .84rem;
            line-height: 1.4;
            font-weight: 800;
        }
        .global-shortcut-workflow-track__dot {
            position: absolute;
            left: 14px;
            top: 50%;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            transform: translateY(-50%);
            border: 3px solid #b8cbe3;
            background: #fff;
        }
        .global-shortcut-workflow-track__step.is-done {
            background: linear-gradient(135deg, #effaf3 0%, #f8fcfa 100%);
            border-color: #cde8d6;
        }
        .global-shortcut-workflow-track__step.is-done .global-shortcut-workflow-track__dot {
            border-color: #2e9d5f;
            background: #2e9d5f;
            box-shadow: 0 0 0 4px rgba(46, 157, 95, .12);
        }
        .global-shortcut-workflow-track__step.is-active {
            background: linear-gradient(135deg, #fff8e9 0%, #fffdf7 100%);
            border-color: #f1d9a2;
        }
        .global-shortcut-workflow-track__step.is-active .global-shortcut-workflow-track__dot {
            border-color: #f0a400;
            background: #f0a400;
            box-shadow: 0 0 0 4px rgba(240, 164, 0, .15);
        }
        .global-shortcut-workflow-track__step.is-pending .global-shortcut-workflow-track__dot {
            background: #eef4fb;
        }
        .global-shortcut-closed-mode {
            margin-bottom: 12px;
            padding: 18px 16px;
            border-radius: 16px;
            background: linear-gradient(180deg, #fff7ec 0%, #fff2df 100%);
            border: 1px solid #f0ce9f;
            color: #8a5300;
            text-align: center;
        }
        .global-shortcut-closed-mode__icon {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 8px;
            font-size: 1rem;
            background: rgba(255, 255, 255, .86);
            color: #9b5e07;
            border: 1px solid #eecb99;
        }
        .global-shortcut-closed-mode h4 {
            margin: 0;
            color: #7f4b00;
            font-size: 1rem;
            font-weight: 800;
        }
        .global-shortcut-closed-mode p {
            margin: 6px 0 0;
            color: #8a5a14;
            font-size: .84rem;
            line-height: 1.45;
        }
        .global-shortcut-operacion.is-hidden-locked {
            display: none;
        }
        .global-shortcut-operacion {
            display: grid;
            gap: 16px;
        }
        .global-shortcut-autosave-state {
            min-height: 20px;
            margin: 8px 2px 12px;
            font-size: .79rem;
            color: #5f7290;
        }
        .global-shortcut-autosave-state.is-saving {
            color: #9a5a00;
        }
        .global-shortcut-autosave-state.is-saved {
            color: #1f6a3e;
        }
        .global-shortcut-autosave-state.is-error {
            color: #a33e34;
        }
        .global-shortcut-issue-box {
            margin-bottom: 14px;
            padding: 14px 16px;
            border-radius: 18px;
            background: #fff8ef;
            border: 1px solid #ffd8a8;
        }
        .global-shortcut-issue-box strong {
            display: block;
            color: #9a5a00;
            font-size: .94rem;
            font-weight: 800;
        }
        .global-shortcut-issue-box p {
            margin: 6px 0 0;
            color: #856338;
            font-size: .85rem;
            line-height: 1.45;
        }
        .global-shortcut-issue-list {
            display: grid;
            gap: 10px;
            margin-top: 12px;
        }
        .global-shortcut-issue-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 16px;
            background: rgba(255, 255, 255, .92);
            border: 1px solid #ffe3bd;
        }
        .global-shortcut-issue-card__body {
            min-width: 0;
        }
        .global-shortcut-issue-card__label {
            display: inline-flex;
            margin-bottom: 4px;
            color: #b16a0a;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .global-shortcut-issue-card__body strong {
            color: #173962;
            font-size: .9rem;
        }
        .global-shortcut-issue-card__body p {
            margin: 4px 0 0;
            color: #6e5b3b;
            font-size: .82rem;
            line-height: 1.4;
        }
        .global-shortcut-modal__subtitle {
            margin: 6px 0 0;
            color: #607089;
            font-size: .93rem;
            line-height: 1.45;
        }
        .global-shortcut-modal__close {
            width: 40px;
            height: 40px;
            border: 1px solid #d7e3f3;
            border-radius: 50%;
            background: #fff;
            color: #20539a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .global-shortcut-cart-summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 0;
        }
        .global-shortcut-last-emission {
            margin: 0;
            border: 1px solid #e6edf8;
            border-radius: 12px;
            background: #fcfdff;
            overflow: hidden;
        }
        .global-shortcut-last-emission__summary {
            list-style: none;
            cursor: pointer;
            padding: 10px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .global-shortcut-last-emission__summary::-webkit-details-marker {
            display: none;
        }
        .global-shortcut-last-emission__label {
            color: #60738f;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .global-shortcut-last-emission__state {
            border-radius: 999px;
            padding: 4px 10px;
            font-size: .74rem;
            font-weight: 800;
            background: #eef3fb;
            color: #4f6580;
            white-space: nowrap;
        }
        .global-shortcut-last-emission__state.is-ok {
            background: #e8f7ee;
            color: #1f7a42;
        }
        .global-shortcut-last-emission__state.is-warn {
            background: #fff2e7;
            color: #b86a00;
        }
        .global-shortcut-last-emission__content {
            border-top: 1px solid #edf3fb;
            padding: 10px 14px 12px;
            display: grid;
            gap: 8px;
        }
        .global-shortcut-last-emission__content p {
            margin: 0;
            color: #667b97;
            font-size: .82rem;
            line-height: 1.45;
        }
        .global-shortcut-last-emission__links {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .global-shortcut-last-emission__links a {
            color: #20539a;
            font-size: .79rem;
            font-weight: 700;
            text-decoration: none;
        }
        .global-shortcut-last-emission__links a:hover,
        .global-shortcut-last-emission__links a:focus {
            color: #163f74;
            text-decoration: underline;
            outline: none;
        }
        .global-shortcut-caja-state {
            margin-bottom: 14px;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1px solid #e4ecf7;
            background: #fff;
        }
        .global-shortcut-caja-state__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .global-shortcut-caja-state__label {
            color: #647a98;
            font-size: .76rem;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
        }
        .global-shortcut-caja-state__badge {
            border-radius: 999px;
            padding: 5px 10px;
            font-size: .72rem;
            font-weight: 800;
            white-space: nowrap;
            background: #eef3fb;
            color: #506680;
        }
        .global-shortcut-caja-state__badge.is-open {
            background: #e8f7ee;
            color: #1f7a42;
        }
        .global-shortcut-caja-state__badge.is-closed {
            background: #fff2e7;
            color: #b86a00;
        }
        .global-shortcut-caja-state__badge.is-idle {
            background: #eef2f7;
            color: #627389;
        }
        .global-shortcut-caja-state__meta {
            margin-top: 8px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px 12px;
            color: #4f6580;
            font-size: .82rem;
            font-weight: 600;
        }
        .global-shortcut-caja-state__message {
            margin: 7px 0 0;
            color: #6e7f95;
            font-size: .8rem;
            line-height: 1.45;
        }
        .global-shortcut-emision-card {
            margin-bottom: 0;
            border: 1px solid #e7eef7;
            border-radius: 12px;
            background: #fbfdff;
            overflow: hidden;
        }
        .global-shortcut-emision-card[open] {
            border-color: #d9e7fa;
        }
        .global-shortcut-emision-card__summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            list-style: none;
            cursor: pointer;
            padding: 16px 18px;
        }
        .global-shortcut-emision-card__summary::-webkit-details-marker {
            display: none;
        }
        .global-shortcut-emision-card__summary-main {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .global-shortcut-emision-card__eyebrow {
            display: block;
            color: #73839a;
            font-size: .74rem;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .global-shortcut-emision-card__summary-main strong {
            color: #1e2f45;
            font-size: .94rem;
            font-weight: 800;
        }
        .global-shortcut-emision-card__summary-text {
            margin-top: 4px;
            color: #6a7d95;
            font-size: .82rem;
            line-height: 1.45;
        }
        .global-shortcut-emision-card__summary-side {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }
        .global-shortcut-emision-card__badge {
            border-radius: 999px;
            padding: 6px 10px;
            font-size: .74rem;
            font-weight: 800;
            white-space: nowrap;
            background: #eef3fb;
            color: #516780;
        }
        .global-shortcut-emision-card__badge.is-ok {
            background: #e8f7ee;
            color: #1f7a42;
        }
        .global-shortcut-emision-card__badge.is-warn {
            background: #fff2e7;
            color: #b86a00;
        }
        .global-shortcut-emision-card__toggle {
            color: #20539a;
            font-size: .78rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .global-shortcut-emision-card__content {
            padding: 0 18px 18px;
            border-top: 1px solid #edf3fb;
        }
        .global-shortcut-emision-card__reason {
            margin: 12px 0 0;
            color: #b86a00;
            font-size: .85rem;
            font-weight: 600;
            line-height: 1.55;
        }
        .global-shortcut-emision-card__meta {
            margin-top: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px 12px;
            color: #657891;
            font-size: .79rem;
        }
        .global-shortcut-emision-card__cuf {
            margin-top: 10px;
            color: #415775;
            font-size: .78rem;
            line-height: 1.45;
            word-break: break-all;
        }
        .global-shortcut-emision-card__links {
            margin-top: 12px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .global-shortcut-emision-card__links a {
            color: #20539a;
            font-size: .82rem;
            font-weight: 700;
            text-decoration: none;
        }
        .global-shortcut-emision-card__links a:hover,
        .global-shortcut-emision-card__links a:focus {
            color: #163f74;
            text-decoration: underline;
            outline: none;
        }
        .global-shortcut-emision-card.is-compact .global-shortcut-emision-card__summary {
            padding-top: 12px;
            padding-bottom: 12px;
        }
        .global-shortcut-cart-summary__metric {
            padding: 14px 16px;
            border-radius: 10px;
            background: #fbfdff;
            border: 1px solid #e7eef7;
        }
        .global-shortcut-cart-summary__metric span {
            display: block;
            color: #73839a;
            font-size: .78rem;
            letter-spacing: .02em;
            margin-bottom: 6px;
        }
        .global-shortcut-cart-summary__metric strong {
            font-size: 1.18rem;
            color: #173962;
            font-weight: 800;
        }
        .global-shortcut-billing-inline {
            margin-bottom: 0;
            padding: 16px;
            border: 1px solid #e3ebf6;
            border-radius: 12px;
            background: #fbfdff;
        }
        .global-shortcut-selector-block {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
            margin-bottom: 16px;
        }
        .global-shortcut-selector-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }
        .global-shortcut-selector-label {
            color: #4f627e;
            font-size: .83rem;
            font-weight: 700;
        }
        .global-shortcut-choice-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .global-shortcut-choice-row--single {
            grid-template-columns: 1fr;
        }
        .global-shortcut-choice-row--double {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .global-shortcut-choice-row--triple {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .global-shortcut-choice-row--quad {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .global-shortcut-choice-row--invoice-channel {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            align-items: stretch;
            width: 100%;
            max-width: 100%;
        }
        .global-shortcut-choice-row--invoice-channel.global-shortcut-choice-row--double {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .global-shortcut-choice-row--invoice-channel.global-shortcut-choice-row--quad {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .global-shortcut-choice-row--invoice-channel.global-shortcut-choice-row--single {
            grid-template-columns: 1fr;
        }
        .global-shortcut-choice-btn {
            width: 100%;
            min-height: 64px;
            border-radius: 16px;
            border: 1px solid #d6e2f2;
            background: linear-gradient(180deg, #fbfdff 0%, #f2f7fd 100%);
            color: #20539a;
            font-size: .85rem;
            font-weight: 700;
            line-height: 1.2;
            text-align: left;
            padding: 12px 14px;
            white-space: normal;
            word-break: keep-all;
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: flex-start;
            gap: 10px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .75);
            transition: border-color .16s ease, box-shadow .16s ease, background .16s ease, transform .16s ease, color .16s ease;
        }
        .global-shortcut-choice-btn__icon {
            width: 38px;
            height: 38px;
            flex: 0 0 38px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(32, 83, 154, .08);
            color: currentColor;
        }
        .global-shortcut-choice-btn__icon svg {
            width: 20px;
            height: 20px;
            display: block;
        }
        .global-shortcut-choice-btn__content {
            min-width: 0;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 2px;
        }
        .global-shortcut-choice-btn__title {
            display: block;
            font-size: .98rem;
            line-height: 1.08;
        }
        .global-shortcut-choice-btn__meta {
            display: block;
            font-size: .72rem;
            font-weight: 700;
            line-height: 1.1;
            opacity: .72;
            letter-spacing: .01em;
        }
        .global-shortcut-choice-btn:hover,
        .global-shortcut-choice-btn:focus {
            outline: none;
            transform: translateY(-1px);
            border-color: #aac4e8;
            box-shadow: 0 10px 22px rgba(32, 83, 154, .12);
        }
        .global-shortcut-choice-btn.is-active {
            background: linear-gradient(135deg, #20539a 0%, #0f3f78 100%);
            border-color: #0f3f78;
            color: #fff;
            box-shadow: 0 12px 26px rgba(15, 63, 120, .22);
        }
        .global-shortcut-choice-btn.is-active .global-shortcut-choice-btn__icon {
            background: rgba(255, 255, 255, .16);
        }
        .global-shortcut-anonymous-note {
            margin-bottom: 12px;
            padding: 11px 12px;
            border-radius: 12px;
            background: #f8fbff;
            border: 1px solid #dce8f8;
            color: #5c6f89;
            font-size: .84rem;
            line-height: 1.45;
        }
        .global-shortcut-sin-cliente {
            margin-bottom: 12px;
            padding: 12px;
            border-radius: 12px;
            border: 1px solid #e3ebf6;
            background: #fbfdff;
        }
        .global-shortcut-sin-cliente__head {
            color: #4f627e;
            font-size: .82rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .global-shortcut-billing-inline__grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .global-shortcut-field.is-hidden {
            display: none;
        }
        .global-shortcut-billing-inline__grid.is-hidden,
        .global-shortcut-anonymous-note.is-hidden,
        .global-shortcut-sin-cliente.is-hidden {
            display: none;
        }
        .global-shortcut-scan-panel {
            margin-top: 16px;
            border: 1px solid #e2eaf5;
            border-radius: 14px;
            background: #fff;
            overflow: hidden;
        }
        .global-shortcut-scan-panel[open] {
            border-color: #cfddee;
            box-shadow: 0 8px 20px rgba(17, 47, 92, .06);
        }
        .global-shortcut-scan-panel__summary {
            list-style: none;
            cursor: pointer;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .global-shortcut-scan-panel__summary::-webkit-details-marker {
            display: none;
        }
        .global-shortcut-scan-panel__summary-main {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1 1 auto;
        }
        .global-shortcut-scan-panel__summary-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            background: #edf4fc;
            color: #20539a;
            box-shadow: inset 0 0 0 1px rgba(32, 83, 154, .08);
        }
        .global-shortcut-scan-panel__summary-copy {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }
        .global-shortcut-scan-panel__title {
            color: #173962;
            font-size: .92rem;
            font-weight: 800;
            line-height: 1.25;
        }
        .global-shortcut-scan-panel__body {
            padding: 0 16px 14px;
            border-top: 1px solid #e7eff8;
        }
        .global-shortcut-scan-panel--entry .global-shortcut-scan-panel__summary {
            padding-bottom: 13px;
        }
        .global-shortcut-add-compact {
            display: grid;
            gap: 12px;
            margin-top: 12px;
        }
        .global-shortcut-add-compact__section {
            display: grid;
            gap: 8px;
        }
        .global-shortcut-add-compact__label {
            color: #5b6f8e;
            font-size: .79rem;
            font-weight: 700;
        }
        .global-shortcut-scan-form {
            margin-top: 0;
        }
        .global-shortcut-scan-form__row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 10px;
            align-items: center;
        }
        .global-shortcut-scan-form__row input {
            width: 100%;
            min-height: 46px;
            border-radius: 12px;
            border: 1px solid #d6e3f3;
            background: #fff;
            color: #173962;
            font-size: .95rem;
            padding: 0 14px;
        }
        .global-shortcut-scan-form__row input:focus {
            outline: none;
            border-color: #8eb2e2;
            box-shadow: 0 0 0 3px rgba(32, 83, 154, .12);
        }
        .global-shortcut-scan-form__row--select {
            grid-template-columns: auto;
            justify-content: end;
            margin-top: 10px;
        }
        .facturacion-concepto-picker {
            display: grid;
            gap: 10px;
        }
        .facturacion-concepto-picker__select {
            margin-bottom: 0 !important;
        }
        .facturacion-concepto-picker__actions {
            display: flex;
            justify-content: flex-end;
        }
        .facturacion-concepto-picker__qty-label {
            color: #4f627e;
            font-size: .8rem;
            font-weight: 800;
            letter-spacing: .01em;
            white-space: nowrap;
        }
        .facturacion-concepto-picker__qty-input {
            width: 100%;
            min-height: 44px;
            border-radius: 12px;
            border: 1px solid #d8e4f3;
            background: #fbfdff;
            padding: 10px 12px;
            color: #18385f;
            text-align: center;
            font-weight: 700;
            transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .facturacion-concepto-picker__qty-input:focus {
            outline: none;
            border-color: #7ea7dd;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(32, 83, 154, .1);
        }
        .facturacion-concepto-picker__submit {
            width: 100%;
            justify-content: center;
        }
        .facturacion-concepto-picker__hint {
            margin: 0;
            color: #6c809b;
            font-size: .76rem;
            line-height: 1.4;
        }
        .facturacion-item-edit-hint {
            margin-bottom: 14px;
            padding: 14px 16px;
            border-radius: 16px;
            border: 1px solid #dbe7f7;
            background:
                radial-gradient(circle at top right, rgba(255, 203, 89, 0.16), transparent 32%),
                linear-gradient(180deg, #f8fbff 0%, #f2f7fe 100%);
            color: #35547b;
            font-size: .83rem;
            line-height: 1.55;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.7);
        }
        .facturacion-item-edit-hint.is-hidden {
            display: none;
        }
        .facturacion-item-edit-service-summary {
            display: grid;
            grid-template-columns: 58px max-content max-content minmax(110px, 1fr);
            align-items: center;
            gap: 16px;
            min-height: 88px;
            margin-bottom: 16px;
            padding: 14px 18px;
            border: 1px solid #dbe7f7;
            border-radius: 18px;
            background: #fbfdff;
        }
        .facturacion-item-edit-service-summary.is-hidden {
            display: none;
        }
        .facturacion-item-edit-code-summary {
            display: grid;
            grid-template-columns: 48px minmax(0, 1fr);
            align-items: center;
            gap: 14px;
            min-height: 124px;
            margin-bottom: 16px;
            padding: 14px 18px;
            border: 1px solid #dbe7f7;
            border-radius: 18px;
            background: #fbfdff;
        }
        .facturacion-item-edit-code-summary.is-hidden {
            display: none;
        }
        .facturacion-item-edit-code-summary__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            color: #1768b5;
            font-size: 1.45rem;
            grid-row: span 2;
        }
        .facturacion-item-edit-code-summary__code,
        .facturacion-item-edit-code-summary__amount {
            display: grid;
            gap: 4px;
        }
        .facturacion-item-edit-code-summary label {
            color: #516987;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .045em;
            text-transform: uppercase;
        }
        .facturacion-item-edit-code-summary input {
            width: 100%;
            min-height: 38px;
            padding: 7px 10px;
            border: 1px solid #d3e1f2;
            border-radius: 12px;
            outline: 0;
            background: #fbfdff;
            color: #183d6a;
            font: inherit;
        }
        .facturacion-item-edit-code-summary input:focus {
            border-color: #77a9ef;
            box-shadow: 0 0 0 3px rgba(69, 133, 222, .14);
        }
        .facturacion-item-edit-code-summary input[readonly] {
            background: #eef4fb;
            color: #587191;
            cursor: not-allowed;
        }
        .facturacion-item-edit-code-summary__amount {
            grid-column: 1 / -1;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid #dce8f8;
        }
        .facturacion-item-edit-code-summary__metric {
            display: grid;
            gap: 6px;
        }
        .facturacion-item-edit-code-summary__amount input {
            text-align: center;
        }
        .facturacion-item-edit-code-summary__amount input[readonly] {
            background: #eef4fb;
            color: #587191;
            cursor: not-allowed;
        }
        @media (max-width: 760px) {
            .facturacion-item-edit-code-summary {
                grid-template-columns: 42px minmax(0, 1fr);
            }
            .facturacion-item-edit-code-summary__icon {
                grid-row: span 2;
            }
            .facturacion-item-edit-code-summary__amount {
                grid-column: 1 / -1;
            }
            .facturacion-item-edit-code-summary__amount {
                grid-template-columns: 1fr;
                padding: 12px 0 0;
                border-top: 1px solid #dce8f8;
                border-left: 0;
            }
        }
        .facturacion-item-edit-service-summary__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            color: #1768b5;
            font-size: 1.7rem;
        }
        .facturacion-item-edit-service-summary > div {
            display: grid;
            gap: 4px;
        }
        .facturacion-item-edit-service-summary span:not(.facturacion-item-edit-service-summary__icon) {
            color: #6981a2;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .045em;
            text-transform: uppercase;
        }
        .facturacion-item-edit-service-summary strong {
            color: #173b68;
            font-size: .94rem;
            white-space: nowrap;
        }
        .facturacion-item-edit-service-summary__quantity {
            display: grid !important;
            gap: 7px !important;
            padding-left: 16px;
            border-left: 1px solid #dce8f8;
        }
        .facturacion-item-edit-service-summary__quantity label {
            color: #516987;
            font-size: .72rem;
            font-weight: 800;
        }
        .facturacion-item-edit-service-summary__quantity input {
            width: 100%;
            min-height: 38px;
            padding: 7px 10px;
            border: 1px solid #d3e1f2;
            border-radius: 12px;
            outline: 0;
            background: #fbfdff;
            color: #183d6a;
            font: inherit;
            text-align: center;
            box-shadow: none;
        }
        .facturacion-item-edit-service-summary__quantity input:focus {
            border-color: #77a9ef;
            box-shadow: 0 0 0 3px rgba(69, 133, 222, .14);
        }
        .facturacion-item-edit-service-summary__quantity input[readonly] {
            background: #eef4fb;
            color: #587191;
            cursor: not-allowed;
        }
        #facturacionItemEditModal.is-service-item #facturacionItemEditSummary,
        #facturacionItemEditModal.is-service-item [data-edit-field-key="codigo"],
        #facturacionItemEditModal.is-service-item [data-edit-field-key="precio"] {
            display: none;
        }
        #facturacionItemEditModal.is-service-item .global-shortcut-item-edit-grid {
            gap: 14px;
        }
        #facturacionItemEditModal.is-service-airline [data-edit-field-key="descripcion_servicio"] textarea {
            display: none;
        }
        #facturacionItemEditModal.is-service-casilla #facturacionItemEditSingleGrid [data-edit-field-key="descripcion_servicio"] {
            display: none;
        }
        #facturacionItemEditModal.is-ems-item #facturacionItemEditSingleGrid [data-edit-field-key="descripcion_servicio"] {
            display: none;
        }
        #facturacionItemEditModal.is-ems-item .facturacion-item-edit-service-summary {
            grid-template-columns: 58px max-content minmax(110px, 1fr);
        }
        #facturacionItemEditModal.is-ems-item .facturacion-item-edit-service-summary > div:nth-of-type(2) {
            display: none;
        }
        #facturacionItemEditModal.is-code-item [data-edit-field-key="codigo"],
        #facturacionItemEditModal.is-code-item [data-edit-field-key="precio"] {
            display: none;
        }
        #facturacionItemEditModal.is-code-item [data-edit-field-key="codigo"] {
            order: initial;
        }
        .facturacion-item-edit-casilla {
            display: grid;
            gap: 14px;
            margin-top: 14px;
        }
        .facturacion-item-edit-casilla.is-hidden {
            display: none;
        }
        .facturacion-item-edit-casilla__grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .facturacion-item-edit-batch {
            display: grid;
            gap: 14px;
            margin-bottom: 14px;
        }
        .facturacion-item-edit-batch.is-hidden {
            display: none;
        }
        .facturacion-item-edit-batch__card {
            position: relative;
            border: 1px solid #dbe7f7;
            border-radius: 18px;
            background:
                linear-gradient(180deg, rgba(255,255,255,.98) 0%, rgba(248,251,255,.98) 100%);
            padding: 14px 14px 12px;
            display: grid;
            gap: 12px;
            box-shadow: 0 14px 28px rgba(20, 59, 108, .06);
            overflow: hidden;
        }
        .facturacion-item-edit-batch__card::before {
            content: "";
            position: absolute;
            inset: 0 auto 0 0;
            width: 4px;
            background: linear-gradient(180deg, #ffbf47 0%, #20539a 100%);
        }
        .facturacion-item-edit-batch__head {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: flex-start;
        }
        .facturacion-item-edit-batch__title {
            color: #22436f;
            font-size: .92rem;
            font-weight: 800;
        }
        .facturacion-item-edit-batch__eyebrow {
            display: block;
            margin-bottom: 4px;
            color: #6f86a5;
            font-size: .69rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .facturacion-item-edit-batch__badge {
            color: #20539a;
            background: linear-gradient(180deg, #edf4ff 0%, #e6f0ff 100%);
            border-radius: 999px;
            padding: 6px 10px;
            font-size: .72rem;
            font-weight: 800;
            border: 1px solid #d7e6fb;
            white-space: nowrap;
        }
        .facturacion-item-edit-batch__grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(130px, .65fr);
            gap: 12px;
        }
        .facturacion-item-edit-batch__grid .global-shortcut-field--description,
        .facturacion-item-edit-batch__grid .facturacion-item-edit-batch__help,
        .facturacion-item-edit-batch__grid .facturacion-item-edit-batch__meta {
            grid-column: 1 / -1;
        }
        .facturacion-item-edit-batch__meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .facturacion-item-edit-batch__chip {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 0 10px;
            border-radius: 999px;
            background: #f4f8ff;
            color: #4f6788;
            border: 1px solid #deebfb;
            font-size: .71rem;
            font-weight: 700;
        }
        .facturacion-item-edit-batch__help {
            margin: -1px 0 0;
            padding-top: 2px;
            color: #6c809b;
            font-size: .74rem;
            line-height: 1.45;
        }
        .global-shortcut-item-edit-summary {
            margin: 0 0 16px;
            padding: 14px 16px;
            border-radius: 18px;
            border: 1px solid #e2ebf7;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 16px;
        }
        .global-shortcut-item-edit-summary.is-hidden {
            display: none;
        }
        .global-shortcut-item-edit-summary__row {
            display: grid;
            gap: 2px;
        }
        .global-shortcut-item-edit-summary__row span {
            color: #6f84a0;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
        }
        .global-shortcut-item-edit-summary__row strong {
            color: #18385f;
            font-size: .93rem;
            line-height: 1.35;
            word-break: break-word;
        }
        .global-shortcut-item-edit-summary--airline {
            grid-template-columns: 62px max-content max-content minmax(132px, 1fr);
            align-items: center;
            min-height: 84px;
            gap: 0 18px;
            background: #fbfdff;
        }
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--name {
            grid-column: 1;
            grid-row: 1;
            align-self: center;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--name strong {
            display: none;
        }
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--code,
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--price {
            grid-row: 1;
            text-align: left;
            padding-left: 0;
            border-left: 0;
        }
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--code {
            grid-column: 2;
        }
        .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--price {
            grid-column: 3;
        }
        .global-shortcut-item-edit-summary--airline .facturacion-concepto-summary__quantity {
            grid-column: 4;
            grid-row: 1;
            min-width: 132px;
            padding-left: 18px;
            border-left: 1px solid #dce8f8;
            display: grid;
            gap: 11px;
        }
        .global-shortcut-item-edit-summary--airline .facturacion-concepto-summary__quantity .global-shortcut-field label {
            margin-bottom: 5px;
            font-size: .72rem;
        }
        .global-shortcut-item-edit-summary--airline .facturacion-concepto-summary__quantity .global-shortcut-field input {
            min-height: 38px;
            padding: 7px 10px;
            text-align: center;
        }
        #facturacionConceptoFields.is-airline-layout .global-shortcut-field:not(.global-shortcut-field--full):not(.facturacion-concepto-casilla-field) {
            grid-column: 1 / -1;
        }
        #facturacionConceptoFields.is-airline-layout .facturacion-concepto-casilla-field {
            order: -1;
        }
        .global-shortcut-item-edit-summary .global-shortcut-item-edit-summary__airline-icon {
            width: 60px;
            height: 60px;
            flex: 0 0 60px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 0;
            background: transparent;
            border: 0;
            color: #1464ae;
            font-size: 2.6rem;
            box-shadow: none;
        }
        .global-shortcut-confirm__btn.is-hidden {
            display: none;
        }
        .global-shortcut-field--full {
            grid-column: 1 / -1;
        }
        .global-shortcut-field label {
            display: block;
            margin-bottom: 8px;
            color: #4f627e;
            font-size: .83rem;
            font-weight: 700;
        }
        .global-shortcut-field-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
        }
        .global-shortcut-field-head label {
            margin-bottom: 0;
        }
        .global-shortcut-email-toggle {
            display: inline-flex !important;
            align-items: center;
            gap: 6px;
            color: #20539a !important;
            font-size: .76rem !important;
            font-weight: 800 !important;
            white-space: nowrap;
            cursor: pointer;
        }
        .global-shortcut-email-toggle input {
            width: 15px !important;
            min-height: 15px !important;
            height: 15px;
            padding: 0 !important;
            margin: 0;
            cursor: pointer;
        }
        .global-shortcut-field input[readonly] {
            background: #eef4fb;
            color: #52657f;
            cursor: not-allowed;
        }
        .global-shortcut-field input,
        .global-shortcut-field select,
        .global-shortcut-field textarea {
            width: 100%;
            min-height: 44px;
            border-radius: 12px;
            border: 1px solid #d8e4f3;
            background: #fbfdff;
            padding: 10px 12px;
            color: #18385f;
            transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .global-shortcut-field textarea {
            min-height: 96px;
            resize: vertical;
            line-height: 1.45;
        }
        #facturacionConceptoDescripcion.is-hidden {
            display: none;
        }
        .global-shortcut-description-lock {
            display: grid;
            gap: 6px;
            margin: 0 0 10px;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1px solid #d7e3f7;
            background: linear-gradient(180deg, #f8fbff 0%, #eef5ff 100%);
        }
        .global-shortcut-description-lock.is-hidden {
            display: none;
        }
        .global-shortcut-description-lock__label {
            color: #5f7697;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
        }
        .global-shortcut-description-lock__value {
            color: #18385f;
            font-size: .96rem;
            line-height: 1.4;
            font-weight: 700;
        }
        .global-shortcut-field input:focus,
        .global-shortcut-field select:focus,
        .global-shortcut-field textarea:focus {
            outline: none;
            border-color: #7ea7dd;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(32, 83, 154, .1);
        }
        .global-shortcut-cart-block {
            margin-bottom: 0;
            border: 1px solid #e7eef7;
            border-radius: 12px;
            background: #fbfdff;
            overflow: hidden;
        }
        .global-shortcut-cart-block__head {
            padding: 16px 18px;
            background: #fff;
            border-bottom: 1px solid #edf2f8;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .global-shortcut-cart-block__head strong {
            color: #1e2f45;
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: -.01em;
        }
        .global-shortcut-cart-block__head small {
            color: #6b7a90;
        }
        .global-shortcut-cart-block__actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .global-shortcut-cart-empty {
            min-height: 112px;
            padding: 16px 18px 18px;
            display: grid;
            place-items: center;
            gap: 6px;
            text-align: center;
            background: linear-gradient(180deg, #fbfdff 0%, #f6f9fe 100%);
        }
        .global-shortcut-cart-empty__icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #edf3fc;
            border: 1px solid #dbe7f7;
            color: #4d6890;
            font-size: .88rem;
        }
        .global-shortcut-cart-empty strong {
            color: #314866;
            font-size: .92rem;
            font-weight: 800;
            letter-spacing: .01em;
        }
        .global-shortcut-cart-empty p {
            margin: 0;
            color: #6f8098;
            font-size: .82rem;
            line-height: 1.45;
        }
        .global-shortcut-cart-empty .global-shortcut-secondary-btn {
            margin-top: 4px;
        }
        .global-shortcut-cart-list {
            max-height: none;
            overflow: visible;
        }
        .global-shortcut-cart-item {
            padding: 16px;
            border-top: 1px solid #f0f4f9;
        }
        .global-shortcut-cart-item:first-child {
            border-top: none;
        }
        .global-shortcut-cart-item__top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            color: #1f3658;
        }
        .global-shortcut-cart-item__top strong {
            font-size: .98rem;
            font-weight: 800;
            line-height: 1.3;
        }
        .global-shortcut-cart-item__quantity {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 38px;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(25, 85, 156, 0.12);
            color: #1f4f8f;
            font-size: .78rem;
            font-weight: 800;
            line-height: 1;
            white-space: nowrap;
        }
        .global-shortcut-cart-item__amount {
            font-size: .95rem;
            font-weight: 800;
            color: #173962;
            white-space: nowrap;
        }
        .global-shortcut-cart-item__meta {
            margin-top: 6px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            color: #6f8097;
            font-size: .8rem;
            line-height: 1.45;
        }
        .global-shortcut-cart-item__quantity-note {
            margin-top: 8px;
            color: #1f4f8f;
            font-size: .8rem;
            font-weight: 700;
        }
        .global-shortcut-cart-item__price-pending {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 8px;
            border-radius: 6px;
            background: #fff4d6;
            color: #805500;
            font-size: .76rem;
            font-weight: 800;
        }
        .global-shortcut-cart-item__recipient {
            margin-top: 10px;
            color: #586c87;
            font-size: .84rem;
        }
        .global-shortcut-cart-item__extras {
            margin-top: 8px;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .global-shortcut-cart-item__actions {
            margin-top: 12px;
            display: flex;
            align-items: center;
            gap: 14px;
            justify-content: flex-end;
        }
        .global-shortcut-footer-action {
            flex: 0 0 auto;
            padding: 14px 20px 20px;
            background: #ffffff;
            border-top: 1px solid #e3ebf6;
        }
        .global-shortcut-processing-overlay {
            position: fixed;
            inset: 0;
            z-index: 1200;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(8, 24, 50, 0.38);
            backdrop-filter: blur(6px);
        }
        .global-shortcut-processing-overlay__card {
            position: relative;
            width: min(100%, 430px);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            padding: 26px 28px 22px;
            border-radius: 28px;
            border: 1px solid rgba(207, 220, 238, 0.95);
            background:
                radial-gradient(circle at top center, rgba(79, 126, 192, 0.08), transparent 38%),
                linear-gradient(180deg, #ffffff 0%, #f9fbfe 100%);
            box-shadow:
                0 28px 58px rgba(8, 24, 50, 0.18),
                0 10px 24px rgba(28, 61, 108, 0.08);
            text-align: center;
            color: #445872;
            overflow: hidden;
        }
        .global-shortcut-processing-overlay.is-preview {
            cursor: pointer;
        }
        .global-shortcut-processing-overlay__art {
            position: relative;
            width: 100%;
            padding: 8px 0 4px;
        }
        .global-shortcut-processing-overlay__glow {
            position: absolute;
            inset: 6px 44px 18px;
            border-radius: 999px;
            background: radial-gradient(circle, rgba(79, 126, 192, 0.14) 0%, rgba(79, 126, 192, 0) 72%);
            filter: blur(14px);
        }
        .global-shortcut-processing-overlay__svg {
            width: 100%;
            height: auto;
            display: block;
        }
        .global-shortcut-processing-overlay__pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 30px;
            padding: 0 14px;
            border-radius: 999px;
            background: #edf3fb;
            color: #20539a;
            border: 1px solid #dbe6f3;
            font-size: .74rem;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
        }
        .global-shortcut-processing-overlay__card strong {
            font-size: 1.55rem;
            font-weight: 800;
            color: #173962;
            line-height: 1.08;
        }
        .global-shortcut-processing-overlay__card span:last-child {
            max-width: 26ch;
            font-size: .98rem;
            line-height: 1.6;
            font-weight: 500;
            color: #5d718d;
        }
        .global-shortcut-processing-overlay__card small {
            font-size: .76rem;
            line-height: 1.4;
            color: #7a8ea8;
            font-weight: 700;
        }
        .global-shortcut-processing-overlay__ring {
            transform-origin: 180px 44px;
            animation: facturacion-ring-spin 1.3s linear infinite;
        }
        .global-shortcut-processing-overlay__flow {
            animation: facturacion-flow-move 1.5s linear infinite;
        }
        .global-shortcut-processing-overlay__doc--source {
            animation: facturacion-doc-source 2.2s ease-in-out infinite;
        }
        .global-shortcut-processing-overlay__doc--target {
            animation: facturacion-doc-target 2.2s ease-in-out infinite;
        }
        .global-shortcut-processing-overlay__seal {
            transform-origin: 282px 58px;
            animation: facturacion-seal-pulse 1.8s ease-in-out infinite;
        }
        .global-shortcut-footer-action__row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
        }
        .global-shortcut-footer-action__row--closed {
            margin-bottom: 0;
        }
        .global-shortcut-footer-action__row--closed .global-shortcut-confirm-form {
            width: 100%;
        }
        .global-shortcut-turno-row {
            width: 100%;
            border: 1px solid #e5edf8;
            border-radius: 12px;
            background: #fbfdff;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .global-shortcut-turno-row__copy {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .global-shortcut-turno-row__copy strong {
            color: #4f627d;
            font-size: .77rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        .global-shortcut-turno-row__copy span {
            margin-top: 4px;
            color: #637892;
            font-size: .8rem;
            line-height: 1.35;
        }
        .global-shortcut-turno-row__copy small {
            margin-top: 4px;
            color: #9a5a00;
            font-size: .75rem;
            font-weight: 700;
        }
        .global-shortcut-secondary-btn {
            min-height: 42px;
            border: 1px solid #d8e4f3;
            border-radius: 12px;
            padding: 0 14px;
            background: #fff;
            color: #20539a;
            font-size: .84rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
        }
        .global-shortcut-secondary-btn:hover,
        .global-shortcut-secondary-btn:focus {
            outline: none;
            color: #163f74;
            border-color: #b7cae6;
            box-shadow: 0 10px 20px rgba(15, 63, 120, .08);
            transform: translateY(-1px);
            text-decoration: none;
        }
        .global-shortcut-secondary-btn--link {
            cursor: pointer;
        }
        .global-shortcut-secondary-btn--turno-close {
            min-height: 34px;
            border-radius: 10px;
            border-color: #e3c8c6;
            background: #fff7f6;
            color: #8f3b34;
            font-size: .74rem;
            font-weight: 800;
            padding: 0 12px;
            gap: 7px;
        }
        .global-shortcut-secondary-btn--turno-close i {
            font-size: .76rem;
        }
        .global-shortcut-secondary-btn--turno-close:hover,
        .global-shortcut-secondary-btn--turno-close:focus {
            color: #7a2f29;
            border-color: #d5a7a3;
            background: #fff0ee;
            box-shadow: 0 10px 16px rgba(122, 47, 41, .12);
        }
        .global-shortcut-secondary-btn--turno-close:disabled {
            opacity: .55;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }
        .global-shortcut-secondary-btn--open-caja {
            width: 100%;
            min-height: 50px;
            border-radius: 14px;
            border-color: #0f3f78;
            background: linear-gradient(135deg, #20539a 0%, #0f3f78 100%);
            color: #fff;
            font-size: .95rem;
            font-weight: 800;
            letter-spacing: .01em;
            gap: 8px;
            box-shadow: 0 14px 24px rgba(15, 63, 120, .22);
        }
        .global-shortcut-secondary-btn--open-caja i {
            font-size: .9rem;
            opacity: .95;
        }
        .global-shortcut-secondary-btn--open-caja:hover,
        .global-shortcut-secondary-btn--open-caja:focus {
            color: #fff;
            border-color: #0b3261;
            box-shadow: 0 18px 30px rgba(15, 63, 120, .28);
            transform: translateY(-1px);
        }
        .global-shortcut-secondary-btn--open-caja:active {
            transform: translateY(0);
            box-shadow: 0 10px 18px rgba(15, 63, 120, .2);
        }
        .global-shortcut-emit-btn {
            width: 100%;
            min-height: 50px;
            border: none;
            border-radius: 16px;
            background: linear-gradient(135deg, #fe9d22 0%, #f07c00 100%);
            color: #fff;
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: .01em;
            box-shadow: 0 18px 30px rgba(240, 124, 0, .22);
            transition: transform .16s ease, box-shadow .16s ease, opacity .16s ease;
        }
        .global-shortcut-emit-btn:hover,
        .global-shortcut-emit-btn:focus {
            outline: none;
            transform: translateY(-1px);
            box-shadow: 0 22px 36px rgba(240, 124, 0, .28);
        }
        .global-shortcut-emit-btn:disabled {
            opacity: .55;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        .global-shortcut-confirm-form.is-submitting,
        .global-shortcut-confirm-form.is-submitting button {
            pointer-events: none;
        }
        .global-shortcut-confirm-form.is-submitting .global-shortcut-emit-btn,
        .global-shortcut-confirm-form.is-submitting .global-shortcut-secondary-btn,
        .global-shortcut-confirm-form.is-submitting .global-shortcut-link-btn {
            opacity: .68;
            filter: saturate(.75);
        }
        .global-shortcut-chip {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 4px 9px;
            background: #eef5ff;
            color: #20539a;
            font-size: .75rem;
            font-weight: 600;
        }
        .global-shortcut-link-btn {
            border: none;
            background: transparent;
            color: #20539a;
            font-size: .82rem;
            font-weight: 700;
            padding: 0;
            cursor: pointer;
        }
        .global-shortcut-link-btn:hover,
        .global-shortcut-link-btn:focus {
            color: #163f74;
            outline: none;
            text-decoration: none;
        }
        .global-shortcut-link-btn--danger {
            color: #c44b39;
        }
        .global-shortcut-link-btn--danger:hover,
        .global-shortcut-link-btn--danger:focus {
            color: #a63c2d;
        }
        .global-shortcut-confirm {
            position: fixed;
            inset: 0;
            z-index: 1100;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            pointer-events: none;
            transition: opacity .18s ease;
        }
        .global-shortcut-confirm.is-open {
            opacity: 1;
            pointer-events: auto;
        }
        .global-shortcut-confirm__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(8, 24, 50, .45);
            backdrop-filter: blur(4px);
        }
        .global-shortcut-confirm__panel {
            position: relative;
            width: min(460px, calc(100vw - 26px));
            max-height: calc(100vh - 28px);
            padding: 0;
            border-radius: 24px;
            background: #ffffff;
            border: 1px solid rgba(32, 83, 154, .12);
            box-shadow: 0 18px 36px rgba(8, 24, 50, .2);
            overflow-x: hidden;
            overflow-y: auto;
            transform: translateY(10px) scale(.97);
            transition: transform .2s ease;
            scrollbar-gutter: stable;
        }
        .global-shortcut-confirm__panel--wide {
            width: min(620px, calc(100vw - 26px));
        }
        .global-shortcut-confirm.is-open .global-shortcut-confirm__panel {
            transform: translateY(0) scale(1);
        }
        .global-shortcut-confirm__header {
            padding: 20px 24px 16px;
            background:
                radial-gradient(circle at top left, rgba(254, 204, 54, .18), transparent 42%),
                linear-gradient(135deg, #f7fbff 0%, #eef5ff 100%);
            border-bottom: 1px solid #e2ebf7;
            text-align: center;
        }
        .global-shortcut-confirm__icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 12px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #fff2d7 0%, #ffe4ad 100%);
            color: #b86a00;
            font-size: 1.25rem;
            box-shadow: inset 0 0 0 1px rgba(184, 106, 0, .08);
        }
        .global-shortcut-confirm__eyebrow {
            color: #20539a;
            font-size: .76rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .global-shortcut-confirm__title {
            margin: 0;
            padding: 20px 24px 0;
            color: #173962;
            font-size: 1.3rem;
            font-weight: 800;
            text-align: center;
        }
        #facturacionConceptoModal .global-shortcut-confirm__title {
            padding-bottom: 18px;
        }
        #facturacionConceptoModal .global-shortcut-confirm__panel--wide {
            width: min(680px, calc(100vw - 26px));
        }
        #facturacionConceptoModal.is-ems-packages .global-shortcut-confirm__panel--wide {
            width: min(760px, calc(100vw - 26px));
        }
        #facturacionConceptoModal.is-ems-packages .global-shortcut-item-edit-form {
            display: block;
        }
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column {
            display: grid;
            gap: 14px;
            align-content: start;
        }
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column > .global-shortcut-item-edit-summary,
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column > .global-shortcut-item-edit-grid {
            margin: 0;
        }
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column .global-shortcut-confirm__actions {
            grid-template-columns: 1fr 1fr;
            margin-top: 4px;
        }
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column .global-shortcut-confirm__btn--ghost {
            width: min(280px, 100%);
            justify-self: start;
        }
        #facturacionConceptoModal.is-ems-packages .facturacion-concepto-main-column .global-shortcut-confirm__btn--primary {
            width: min(320px, 100%);
            justify-self: end;
        }
        #facturacionConceptoModal.is-ems-packages #facturacionConceptoDescripcionField > label {
            display: none;
        }
        .facturacion-ems-packages-panel {
            display: grid;
            gap: 14px;
            padding: 16px;
            border: 1px solid #dbe7f7;
            border-radius: 18px;
            background: linear-gradient(180deg, #fafdff 0%, #f3f8ff 100%);
        }
        .facturacion-ems-packages-panel.is-hidden {
            display: none;
        }
        .facturacion-ems-registration-summary {
            display: grid;
            gap: 10px;
            padding: 14px 16px;
            border: 1px solid #d8e5f5;
            border-radius: 16px;
            background: linear-gradient(135deg, #f8fbff 0%, #eef5ff 100%);
        }
        .facturacion-ems-registration-summary.is-hidden {
            display: none;
        }
        .facturacion-ems-registration-summary__label {
            color: #5a7598;
            font-size: .73rem;
            font-weight: 800;
            letter-spacing: .055em;
            text-transform: uppercase;
        }
        .facturacion-ems-registration-summary__metrics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .facturacion-ems-registration-summary__metrics > div {
            display: grid;
            gap: 3px;
            min-width: 0;
            padding: 0 12px;
            border-left: 1px solid #d6e3f3;
        }
        .facturacion-ems-registration-summary__metrics > div:first-child {
            padding-left: 0;
            border-left: 0;
        }
        .facturacion-ems-registration-summary__metrics > div:last-child {
            padding-right: 0;
        }
        .facturacion-ems-registration-summary__metrics span {
            color: #607a9b;
            font-size: .72rem;
            font-weight: 700;
        }
        .facturacion-ems-registration-summary__metrics strong {
            overflow: hidden;
            color: #173b68;
            font-size: .98rem;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .facturacion-ems-packages-panel__head {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 1px solid #dce8f8;
        }
        .facturacion-ems-packages-panel__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #e4f0ff;
            color: #1768b5;
        }
        .facturacion-ems-packages-panel__head strong {
            display: block;
            color: #18385f;
            font-size: .92rem;
        }
        .facturacion-ems-packages-panel__head p {
            margin: 2px 0 0;
            color: #6b809c;
            font-size: .73rem;
            line-height: 1.35;
        }
        .facturacion-ems-packages-panel__list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 12px;
        }
        .facturacion-ems-package-card {
            display: grid;
            gap: 9px;
            padding: 12px;
            border: 1px solid #d8e4f3;
            border-radius: 14px;
            background: #fff;
        }
        .facturacion-ems-package-card__fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 9px;
        }
        .facturacion-ems-package-card__fields .global-shortcut-field:first-child {
            grid-column: 1 / -1;
        }
        .facturacion-ems-package-code {
            display: flex;
            min-height: 40px;
            overflow: hidden;
            border: 1px solid #d8e4f3;
            border-radius: 12px;
            background: #fbfdff;
        }
        .facturacion-ems-package-code span {
            display: inline-flex;
            align-items: center;
            padding: 0 9px;
            border-right: 1px solid #d8e4f3;
            background: #eef4fb;
            color: #46617f;
            font-size: .78rem;
            font-weight: 800;
            white-space: nowrap;
        }
        .facturacion-ems-package-code input {
            min-width: 0;
            min-height: 38px !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }
        .facturacion-ems-package-card__number {
            color: #20539a;
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .facturacion-ems-package-card .global-shortcut-field label {
            margin-bottom: 5px;
            font-size: .74rem;
        }
        .facturacion-ems-package-card .global-shortcut-field input {
            min-height: 40px;
            padding: 8px 10px;
        }
        .facturacion-item-edit-ems {
            display: grid;
            gap: 14px;
            margin-top: 18px;
            padding: 16px;
            border: 1px solid #d8e5f5;
            border-radius: 18px;
            background: linear-gradient(180deg, #fafdff 0%, #f3f8ff 100%);
        }
        .facturacion-item-edit-ems.is-hidden {
            display: none;
        }
        .facturacion-item-edit-ems__eyebrow {
            color: #20539a;
            font-size: .76rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        .facturacion-item-edit-ems__grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .facturacion-item-edit-ems__code-field {
            grid-column: auto;
        }
        #facturacionItemEditModal.is-ems-item #facturacionItemEditSingleGrid {
            display: none;
        }
        #facturacionItemEditModal.is-ems-item .global-shortcut-confirm__message {
            max-width: 560px;
        }
        @media (max-width: 560px) {
            .facturacion-item-edit-ems__grid {
                grid-template-columns: 1fr;
            }
            .facturacion-item-edit-service-summary {
                grid-template-columns: 48px 1fr 1fr;
                gap: 12px;
            }
            .facturacion-item-edit-service-summary__quantity {
                grid-column: 2 / -1;
                padding-top: 10px;
                padding-left: 0;
                border-top: 1px solid #dce8f8;
                border-left: 0;
            }
        }
        #facturacionConceptoModal .global-shortcut-item-edit-form {
            padding: 0 28px 30px;
        }
        #facturacionConceptoModal .global-shortcut-item-edit-summary {
            margin-bottom: 22px;
            padding: 18px 20px;
        }
        #facturacionConceptoModal .global-shortcut-item-edit-grid {
            gap: 16px;
            margin-top: 20px;
        }
        .global-shortcut-confirm__message {
            margin: 12px 0 0;
            padding: 0 24px;
            color: #5f718b;
            font-size: .95rem;
            line-height: 1.55;
            text-align: center;
        }
        .global-shortcut-confirm__note {
            margin: 16px 22px 0;
            padding: 14px 15px;
            border-radius: 16px;
            background: #f8fbff;
            border: 1px solid #dce8f8;
        }
        .global-shortcut-confirm__note-label {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 4px 10px;
            background: #e8f1ff;
            color: #20539a;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .global-shortcut-confirm__note p {
            margin: 10px 0 0;
            color: #4f627e;
            font-size: .89rem;
            line-height: 1.5;
            text-align: left;
        }
        .global-shortcut-confirm__quantity {
            margin: 16px 24px 0;
            display: grid;
            gap: 8px;
        }
        .global-shortcut-confirm__quantity.is-hidden {
            display: none;
        }
        .global-shortcut-confirm__quantity label {
            color: #4f627e;
            font-size: .83rem;
            font-weight: 700;
        }
        .global-shortcut-confirm__quantity input {
            width: 100%;
            min-height: 44px;
            border-radius: 12px;
            border: 1px solid #d8e4f3;
            background: #fbfdff;
            padding: 10px 12px;
            color: #18385f;
            font-weight: 700;
        }
        .global-shortcut-confirm__quantity input:focus {
            outline: none;
            border-color: #7ea7dd;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(32, 83, 154, .1);
        }
        .global-shortcut-confirm__quantity small {
            color: #6c809b;
            font-size: .76rem;
            line-height: 1.4;
        }
        .global-shortcut-confirm__actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 20px;
            padding: 0 24px 24px;
        }
        .global-shortcut-confirm__btn {
            min-height: 46px;
            border-radius: 14px;
            font-weight: 700;
            border: 1px solid transparent;
            transition: transform .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .global-shortcut-confirm__btn:hover,
        .global-shortcut-confirm__btn:focus {
            transform: translateY(-1px);
            outline: none;
        }
        .global-shortcut-confirm__btn--ghost {
            background: #f4f8ff;
            border-color: #dce8f8;
            color: #20539a;
        }
        .global-shortcut-confirm__btn--ghost:hover,
        .global-shortcut-confirm__btn--ghost:focus {
            box-shadow: 0 10px 20px rgba(32, 83, 154, .12);
        }
        .global-shortcut-confirm__btn--danger {
            background: linear-gradient(135deg, #d94b3d 0%, #ba3427 100%);
            color: #fff;
            box-shadow: 0 14px 28px rgba(186, 52, 39, .24);
        }
        .global-shortcut-confirm__btn--danger:hover,
        .global-shortcut-confirm__btn--danger:focus {
            box-shadow: 0 18px 32px rgba(186, 52, 39, .3);
        }
        .global-shortcut-confirm__btn--primary {
            background: linear-gradient(135deg, #20539a 0%, #173d73 100%);
            color: #fff;
            box-shadow: 0 14px 28px rgba(23, 61, 115, .24);
        }
        .global-shortcut-confirm__btn--primary:hover,
        .global-shortcut-confirm__btn--primary:focus {
            box-shadow: 0 18px 32px rgba(23, 61, 115, .3);
        }
        .global-shortcut-item-edit-form {
            padding: 0 22px 22px;
        }
        .global-shortcut-item-edit-alert {
            margin-top: 18px;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1px solid #ffd8a8;
            background: #fff8ef;
            color: #9a5a00;
            font-size: .88rem;
            line-height: 1.45;
        }
        .global-shortcut-item-edit-alert.is-hidden {
            display: none;
        }
        .global-shortcut-item-edit-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-top: 18px;
            align-content: start;
        }
        .global-shortcut-item-edit-grid.is-hidden {
            display: none;
        }
        .global-shortcut-confirm__panel--wide.is-batch-edit .global-shortcut-confirm__title,
        .global-shortcut-confirm__panel--wide.is-batch-edit .global-shortcut-confirm__message {
            text-align: left;
        }
        .global-shortcut-confirm__panel--wide.is-batch-edit .global-shortcut-confirm__message {
            margin-top: 8px;
            font-size: .91rem;
        }
        .global-shortcut-confirm__panel--wide.is-batch-edit .global-shortcut-item-edit-form {
            padding-top: 2px;
        }
        .global-shortcut-item-edit-grid .global-shortcut-field.is-hidden {
            display: none;
        }
        body.global-shortcut-open {
            overflow: hidden;
        }
        @media (max-width: 768px) {
            .facturacion-emit-preview__grid {
                grid-template-columns: 1fr;
            }
            .facturacion-emit-preview__header,
            .facturacion-emit-preview__items-head,
            .facturacion-emit-preview__item {
                flex-direction: column;
            }
            .facturacion-emit-preview__header span,
            .facturacion-emit-preview__items-head span {
                text-align: left;
            }
            .global-facturacion-fab {
                right: 14px;
                bottom: 14px;
                min-height: 52px;
                padding: 0 14px 0 12px;
                gap: 10px;
            }
            .global-facturacion-fab__text {
                font-size: .92rem;
            }
            .global-shortcut-modal {
                align-items: flex-end;
                justify-content: center;
            }
            .global-shortcut-modal__panel {
                width: calc(100vw - 12px);
                margin: 0 6px 6px;
                border-radius: 20px 20px 16px 16px;
                max-height: calc(100vh - 12px);
            }
            .global-shortcut-modal__body {
                padding: 16px 14px 10px;
            }
            .global-shortcut-modal__head {
                gap: 10px;
                align-items: center;
            }
            .global-shortcut-modal__title {
                font-size: 1.18rem;
            }
            .global-shortcut-selector-block {
                grid-template-columns: 1fr;
            }
            .global-shortcut-choice-row {
                grid-template-columns: 1fr;
            }
            .global-shortcut-choice-row--invoice-channel {
                grid-template-columns: 1fr;
                max-width: none;
            }
            .global-shortcut-workflow-board__hero,
            .global-shortcut-workflow-board__grid,
            .global-shortcut-workflow-track,
            .facturacion-qr-viewer__guide {
                grid-template-columns: 1fr;
            }
            .global-shortcut-workflow-board__hero {
                display: grid;
            }
            .global-shortcut-choice-row--triple {
                grid-template-columns: 1fr;
            }
            .global-shortcut-issue-card {
                flex-direction: column;
                align-items: stretch;
            }
            .global-shortcut-billing-inline__grid {
                grid-template-columns: 1fr;
            }
            .global-shortcut-scan-panel__summary {
                flex-direction: column;
                align-items: stretch;
            }
            .global-shortcut-scan-form__row {
                grid-template-columns: 1fr;
            }
            .facturacion-concepto-picker__actions {
                justify-content: stretch;
            }
            .global-shortcut-field--full {
                grid-column: auto;
            }
            .global-shortcut-field-head {
                flex-direction: column;
                align-items: flex-start;
            }
            .global-shortcut-email-toggle {
                white-space: normal;
                line-height: 1.35;
            }
            .global-shortcut-confirm__panel {
                width: calc(100vw - 18px);
                max-height: calc(100vh - 18px);
                border-radius: 20px;
            }
            .global-shortcut-confirm__panel--wide {
                width: calc(100vw - 18px);
            }
            .global-shortcut-confirm__header {
                padding: 18px 16px 12px;
            }
            .global-shortcut-confirm__title {
                padding: 16px 16px 0;
                font-size: 1.14rem;
            }
            .global-shortcut-confirm__message {
                padding: 0 16px;
                font-size: .92rem;
            }
            .facturacion-emit-preview {
                margin: 16px 16px 0;
                padding: 16px;
            }
            .global-shortcut-confirm__note {
                margin: 14px 16px 0;
                padding: 12px 13px;
            }
            .global-shortcut-confirm__actions {
                grid-template-columns: 1fr;
                padding: 0 16px 16px;
                position: sticky;
                bottom: 0;
                margin-top: 14px;
                background: linear-gradient(180deg, rgba(255,255,255,0) 0%, #ffffff 18%, #ffffff 100%);
            }
            .global-shortcut-item-edit-form {
                padding: 0 16px 16px;
            }
            .global-shortcut-item-edit-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .global-shortcut-item-edit-summary {
                grid-template-columns: 1fr;
                gap: 8px;
            }
            .facturacion-item-edit-batch__grid {
                grid-template-columns: 1fr;
            }
            .global-shortcut-footer-action {
                padding: 10px 16px 16px;
            }
            .global-shortcut-footer-action__row {
                flex-direction: column;
            }
            .global-shortcut-secondary-btn {
                width: 100%;
            }
            .global-shortcut-emision-card__summary {
                align-items: flex-start;
            }
            .global-shortcut-emision-card__summary-side {
                width: 100%;
                justify-content: space-between;
            }
        }
        @media (max-width: 560px) {
            .facturacion-result-modal__meta-grid {
                grid-template-columns: 1fr;
            }
            .global-shortcut-modal__panel {
                width: calc(100vw - 8px);
                margin: 0 4px 4px;
                max-height: calc(100vh - 8px);
            }
            .global-shortcut-confirm__panel {
                width: calc(100vw - 8px);
                max-height: calc(100vh - 8px);
                border-radius: 18px;
            }
            .global-shortcut-confirm__panel--wide {
                width: calc(100vw - 8px);
            }
            #facturacionConceptoModal .global-shortcut-item-edit-summary--airline {
                grid-template-columns: 52px minmax(0, 1fr) minmax(0, 1fr);
                gap: 12px;
            }
            #facturacionConceptoModal .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--name {
                grid-column: 1;
            }
            #facturacionConceptoModal .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--code {
                grid-column: 2;
            }
            #facturacionConceptoModal .global-shortcut-item-edit-summary--airline .global-shortcut-item-edit-summary__row--price {
                grid-column: 3;
            }
            #facturacionConceptoModal .global-shortcut-item-edit-summary--airline .facturacion-concepto-summary__quantity {
                grid-column: 1 / -1;
                grid-row: 2;
                min-width: 0;
                padding: 12px 0 0;
                border-left: 0;
                border-top: 1px solid #dce8f8;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            #facturacionConceptoModal.is-ems-packages .global-shortcut-item-edit-form {
                grid-template-columns: 1fr;
            }
            #facturacionConceptoModal.is-ems-packages .facturacion-ems-packages-panel {
                grid-column: 1;
                grid-row: auto;
                max-height: none;
            }
            .global-shortcut-selector-block {
                grid-template-columns: 1fr;
            }
            .global-shortcut-choice-row--invoice-channel {
                grid-template-columns: 1fr;
                max-width: none;
            }
            .global-shortcut-choice-row--triple {
                grid-template-columns: 1fr;
            }
            .global-shortcut-workflow-board {
                padding: 14px;
            }
            .global-shortcut-workflow-track__step {
                padding-left: 38px;
            }
            .facturacion-qr-viewer__guide-step {
                padding: 11px;
            }
            .global-shortcut-choice-btn {
                min-height: 44px;
                font-size: .8rem;
                padding: 9px 10px;
                gap: 8px;
            }
            .global-shortcut-choice-btn__icon {
                width: 32px;
                height: 32px;
                flex-basis: 32px;
                border-radius: 10px;
            }
            .global-shortcut-choice-btn__title {
                font-size: .88rem;
            }
            .global-shortcut-choice-btn__meta {
                font-size: .66rem;
            }
            .global-shortcut-scan-panel__summary-main {
                gap: 10px;
            }
            .global-shortcut-scan-panel__summary-icon {
                width: 38px;
                height: 38px;
                border-radius: 12px;
            }
            .global-shortcut-scan-panel__title {
                font-size: .92rem;
            }
            .global-shortcut-cart-summary {
                grid-template-columns: 1fr;
            }
            .global-shortcut-confirm__header {
                padding: 16px 14px 10px;
            }
            .global-shortcut-confirm__title {
                padding: 14px 14px 0;
                font-size: 1.03rem;
            }
            .global-shortcut-confirm__message {
                padding: 0 14px;
                font-size: .88rem;
                line-height: 1.45;
            }
            .facturacion-emit-preview {
                margin: 14px 14px 0;
                padding: 14px;
            }
            .global-shortcut-item-edit-form {
                padding: 0 14px 14px;
            }
            .global-shortcut-item-edit-grid {
                gap: 10px;
            }
            .global-shortcut-confirm__actions {
                padding: 0 14px 14px;
            }
            .facturacion-scan-select__list {
                padding: 14px 14px 2px;
            }
            .global-shortcut-confirm__btn {
                min-height: 44px;
            }
            .global-shortcut-turno-row {
                flex-direction: column;
                align-items: stretch;
            }
            .global-shortcut-turno-row .global-shortcut-confirm-form {
                width: 100%;
            }
            .global-shortcut-secondary-btn--turno-close {
                width: 100%;
            }
        }
        @keyframes facturacion-spin {
            to {
                transform: rotate(360deg);
            }
        }
        @keyframes facturacion-ring-spin {
            to {
                transform: rotate(360deg);
            }
        }
        @keyframes facturacion-flow-move {
            0%, 100% {
                transform: translateX(0);
                opacity: .85;
            }
            50% {
                transform: translateX(5px);
                opacity: 1;
            }
        }
        @keyframes facturacion-doc-source {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(3px);
            }
        }
        @keyframes facturacion-doc-target {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-3px);
            }
        }
        @keyframes facturacion-seal-pulse {
            0%, 100% {
                transform: scale(1);
                opacity: .96;
            }
            50% {
                transform: scale(1.06);
                opacity: 1;
            }
        }
    </style>

    <script>
        const initializeFacturacionShortcut = function () {
            const facturacionShortcutModal = document.getElementById('facturacionShortcutModal');
            const openFacturacionShortcutBtn = document.getElementById('openFacturacionShortcut');
            const closeFacturacionShortcutBtn = document.getElementById('closeFacturacionShortcut');
            const facturacionActionConfirmModal = document.getElementById('facturacionActionConfirmModal');
            const facturacionActionConfirmTitle = document.getElementById('facturacionActionConfirmTitle');
            const facturacionActionConfirmMessage = document.getElementById('facturacionActionConfirmMessage');
            const facturacionActionConfirmNoteBox = document.getElementById('facturacionActionConfirmNoteBox');
            const facturacionActionConfirmNote = document.getElementById('facturacionActionConfirmNote');
            const facturacionActionConfirmQuantityBox = document.getElementById('facturacionActionConfirmQuantityBox');
            const facturacionActionConfirmQuantityInput = document.getElementById('facturacionActionConfirmQuantityInput');
            const facturacionActionConfirmQuantityHint = document.getElementById('facturacionActionConfirmQuantityHint');
            const facturacionActionConfirmIcon = document.getElementById('facturacionActionConfirmIcon');
            const facturacionActionConfirmAccept = document.getElementById('facturacionActionConfirmAccept');
            const facturacionActionConfirmCancel = document.getElementById('facturacionActionConfirmCancel');
            const facturacionActionConfirmEyebrow = document.querySelector('.global-shortcut-confirm__eyebrow');
            const facturacionEmitPreviewBox = document.getElementById('facturacionEmitPreviewBox');
            const facturacionEmitPreviewGrid = document.getElementById('facturacionEmitPreviewGrid');
            const facturacionEmitPreviewItems = document.getElementById('facturacionEmitPreviewItems');
            const facturacionEmitPreviewItemsMeta = document.getElementById('facturacionEmitPreviewItemsMeta');
            const FACTURACION_CONFIRM_DEFAULTS = {
                eyebrow: 'Confirmacion de carrito',
                title: 'Confirmar accion',
                message: 'Esta accion actualizara tu borrador de Facturacion.',
                note: 'Solo se modificara el borrador actual del carrito.',
            };
            const FACTURACION_EMIT_ACTION_PATH = '/facturacion/cart/emitir';
            const facturacionPreviewCurrencyFormatter = new Intl.NumberFormat('es-BO', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });

            const escapeFacturacionPreviewHtml = (value) => String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            const formatFacturacionPreviewCurrency = (value) => 'Bs ' + facturacionPreviewCurrencyFormatter.format(Number(value || 0));

            const resolveFacturacionEmitModeLabel = (channel, autoEmitInvoice, qrPaymentMethod) => {
                const normalizedChannel = String(channel || '').trim().toLowerCase();

                if (normalizedChannel === 'qr') {
                    return String(qrPaymentMethod || '').trim().toUpperCase() === 'T2P'
                        ? 'Tarjeta sin contacto (NFC)'
                        : 'QR bancario';
                }

                return 'Efectivo';
            };

            const buildFacturacionEmitPreviewState = (form) => {
                const isEmitAction = String(form.getAttribute('action') || '').includes(FACTURACION_EMIT_ACTION_PATH);
                if (!isEmitAction) {
                    return null;
                }

                const billingDocumentNumberField = document.getElementById('facturacionBillingDocumentNumber');
                const billingComplementField = document.getElementById('facturacionBillingDocumentComplement');
                const billingNameField = document.getElementById('facturacionBillingName');
                const billingEmailField = document.getElementById('facturacionBillingEmail');
                const billingDocumentTypeField = document.getElementById('facturacionBillingDocumentType');
                const invoiceChannelInput = form.querySelector('input[name="canal_emision"]');
                const autoEmitInput = form.querySelector('input[name="auto_emit_invoice"]');
                const qrPaymentMethodInput = form.querySelector('input[name="qr_payment_method"]');
                const itemNodes = Array.from(document.querySelectorAll('.global-shortcut-cart-item'));

                const documentTypeLabel = billingDocumentTypeField instanceof HTMLSelectElement
                    ? String(billingDocumentTypeField.options[billingDocumentTypeField.selectedIndex]?.text || 'Sin documentacion').trim()
                    : 'Sin documentacion';
                const documentNumber = billingDocumentNumberField instanceof HTMLInputElement
                    ? String(billingDocumentNumberField.value || '').trim()
                    : '';
                const documentComplement = billingComplementField instanceof HTMLInputElement
                    ? String(billingComplementField.value || '').trim()
                    : '';
                const razonSocial = billingNameField instanceof HTMLInputElement
                    ? String(billingNameField.value || '').trim()
                    : '';
                const correoFacturacion = billingEmailField instanceof HTMLInputElement
                    ? String(billingEmailField.value || '').trim()
                    : '';
                const modeLabel = resolveFacturacionEmitModeLabel(
                    invoiceChannelInput instanceof HTMLInputElement ? invoiceChannelInput.value : '',
                    autoEmitInput instanceof HTMLInputElement ? autoEmitInput.value : '',
                    qrPaymentMethodInput instanceof HTMLInputElement ? qrPaymentMethodInput.value : ''
                );
                const quantityCount = itemNodes.reduce((sum, node) => {
                    const quantityBadge = node.querySelector('.global-shortcut-cart-item__quantity');
                    const quantityText = quantityBadge ? String(quantityBadge.textContent || '').replace(/[^\d]/g, '') : '1';
                    const quantity = Math.max(1, Number(quantityText || '1'));
                    return sum + (Number.isFinite(quantity) ? quantity : 1);
                }, 0);
                const totalAmount = itemNodes.reduce((sum, node) => {
                    const amountNode = node.querySelector('.global-shortcut-cart-item__amount');
                    const amountText = amountNode ? String(amountNode.textContent || '').replace(/[^0-9.,-]/g, '').replace(',', '.') : '0';
                    const amount = Number(amountText || '0');
                    return sum + (Number.isFinite(amount) ? amount : 0);
                }, 0);

                return {
                    mode: 'preview',
                    title: 'Confirma tus datos',
                    message: 'Verifica con el cliente la informacion antes de continuar con la emision.',
                    emission_label: modeLabel,
                    document_type_label: documentTypeLabel,
                    document_number: documentNumber !== '' ? documentNumber : 'Sin documento',
                    document_complement: documentComplement,
                    razon_social: razonSocial !== '' ? razonSocial : 'Sin razon social',
                    correo_facturacion: correoFacturacion !== '' ? correoFacturacion : 'Sin correo',
                    items_count: quantityCount,
                    total: totalAmount,
                    items: itemNodes.map((node) => {
                        const title = String(node.querySelector('.global-shortcut-cart-item__top strong')?.textContent || 'Item sin nombre').trim();
                        const amount = String(node.querySelector('.global-shortcut-cart-item__amount')?.textContent || 'Bs 0.00').trim();
                        const meta = Array.from(node.querySelectorAll('.global-shortcut-cart-item__meta span'))
                            .map((metaNode) => String(metaNode.textContent || '').trim())
                            .filter(Boolean)
                            .join(' | ');
                        const recipientNode = node.querySelector('.global-shortcut-cart-item__recipient');
                        const recipient = recipientNode ? String(recipientNode.textContent || '').trim() : '';

                        return {
                            title,
                            amount,
                            meta,
                            recipient,
                        };
                    }),
                };
            };

            const populateFacturacionEmitPreview = (form) => {
                if (!(facturacionEmitPreviewBox instanceof HTMLElement)
                    || !(facturacionEmitPreviewGrid instanceof HTMLElement)
                    || !(facturacionEmitPreviewItems instanceof HTMLElement)
                    || !(facturacionEmitPreviewItemsMeta instanceof HTMLElement)) {
                    return null;
                }

                const previewState = buildFacturacionEmitPreviewState(form);
                if (!previewState) {
                    facturacionEmitPreviewBox.classList.add('is-hidden');
                    facturacionEmitPreviewGrid.innerHTML = '';
                    facturacionEmitPreviewItems.innerHTML = '';
                    facturacionEmitPreviewItemsMeta.textContent = '0 items';
                    return null;
                }

                const previewCards = [
                    ['Emision', previewState.emission_label],
                    ['Documentacion', previewState.document_type_label],
                    ['Documento', previewState.document_complement !== '' ? previewState.document_number + ' - ' + previewState.document_complement : previewState.document_number],
                    ['Razon social', previewState.razon_social],
                    ['Correo factura', previewState.correo_facturacion],
                    ['Total', formatFacturacionPreviewCurrency(previewState.total)],
                ];

                facturacionEmitPreviewGrid.innerHTML = previewCards.map(([label, value]) => `
                    <div class="facturacion-emit-preview__card">
                        <span class="facturacion-emit-preview__label">${escapeFacturacionPreviewHtml(label)}</span>
                        <div class="facturacion-emit-preview__value">${escapeFacturacionPreviewHtml(value)}</div>
                    </div>
                `).join('');

                facturacionEmitPreviewItemsMeta.textContent = previewState.items_count + (previewState.items_count === 1 ? ' item' : ' items');
                facturacionEmitPreviewItems.innerHTML = previewState.items.length > 0
                    ? previewState.items.map((item) => {
                        return `
                            <div class="facturacion-emit-preview__item">
                                <div class="facturacion-emit-preview__item-main">
                                    <div class="facturacion-emit-preview__item-title">${escapeFacturacionPreviewHtml(item.title)}</div>
                                    <div class="facturacion-emit-preview__item-meta">${escapeFacturacionPreviewHtml([item.meta, item.recipient].filter(Boolean).join(' | ') || 'Sin detalle adicional')}</div>
                                </div>
                                <div class="facturacion-emit-preview__item-amount">${escapeFacturacionPreviewHtml(item.amount)}</div>
                            </div>
                        `;
                    }).join('')
                    : '<div class="facturacion-emit-preview__item"><div class="facturacion-emit-preview__item-main"><div class="facturacion-emit-preview__item-title">No hay items en el carrito</div></div></div>';

                facturacionEmitPreviewBox.classList.remove('is-hidden');
                return previewState;
            };
            const facturacionItemEditModal = document.getElementById('facturacionItemEditModal');
            const facturacionItemEditForm = document.getElementById('facturacionItemEditForm');
            const facturacionItemEditCancel = document.getElementById('facturacionItemEditCancel');
            let facturacionItemEditButtons = [];
            const facturacionItemEditSubmit = document.getElementById('facturacionItemEditSubmit');
            const facturacionItemEditFields = document.querySelectorAll('[data-edit-field-key]');
            const facturacionItemEditTitle = document.getElementById('facturacionItemEditTitle');
            const facturacionItemEditMessage = document.getElementById('facturacionItemEditMessage');
            const facturacionItemEditSplitHint = document.getElementById('facturacionItemEditSplitHint');
            const facturacionItemEditBatch = document.getElementById('facturacionItemEditBatch');
            const facturacionItemEditSingleGrid = document.getElementById('facturacionItemEditSingleGrid');
            const facturacionItemEditSummary = document.getElementById('facturacionItemEditSummary');
            const facturacionItemEditServiceSummary = document.getElementById('facturacionItemEditServiceSummary');
            const facturacionItemEditServiceIcon = document.getElementById('facturacionItemEditServiceIcon');
            const facturacionItemEditServiceCode = document.getElementById('facturacionItemEditServiceCode');
            const facturacionItemEditServicePrice = document.getElementById('facturacionItemEditServicePrice');
            const facturacionEditItemServiceCantidad = document.getElementById('facturacionEditItemServiceCantidad');
            const facturacionEditItemServicePrecio = document.getElementById('facturacionEditItemServicePrecio');
            const facturacionItemEditCodeSummary = document.getElementById('facturacionItemEditCodeSummary');
            const facturacionEditItemCodeCodigo = document.getElementById('facturacionEditItemCodeCodigo');
            const facturacionEditItemCodeTitulo = document.getElementById('facturacionEditItemCodeTitulo');
            const facturacionEditItemCodeDestinatario = document.getElementById('facturacionEditItemCodeDestinatario');
            const facturacionEditItemCodeCantidad = document.getElementById('facturacionEditItemCodeCantidad');
            const facturacionEditItemCodePeso = document.getElementById('facturacionEditItemCodePeso');
            const facturacionEditItemCodePrecio = document.getElementById('facturacionEditItemCodePrecio');
            const facturacionItemEditCasillaFields = document.getElementById('facturacionItemEditCasillaFields');
            const facturacionEditItemCasillaTamano = document.getElementById('facturacionEditItemCasillaTamano');
            const facturacionEditItemCasillaNumero = document.getElementById('facturacionEditItemCasillaNumero');
            const facturacionEditItemCasillaPago = document.getElementById('facturacionEditItemCasillaPago');
            const facturacionEditItemCasillaDescripcion = document.getElementById('facturacionEditItemCasillaDescripcion');
            const facturacionEditItemCasillaPreview = document.getElementById('facturacionEditItemCasillaPreview');
            const facturacionItemEditEmsFields = document.getElementById('facturacionItemEditEmsFields');
            const facturacionEditItemEmsCodigoPaquete = document.getElementById('facturacionEditItemEmsCodigoPaquete');
            const facturacionEditItemEmsPeso = document.getElementById('facturacionEditItemEmsPeso');
            const facturacionEditItemEmsPrecio = document.getElementById('facturacionEditItemEmsPrecio');
            const facturacionEditItemEmsDescripcion = document.getElementById('facturacionEditItemEmsDescripcion');
            const facturacionEditItemEmsEyebrow = document.getElementById('facturacionEditItemEmsEyebrow');
            const facturacionEditItemPackageServicePrefix = document.getElementById('facturacionEditItemPackageServicePrefix');
            const facturacionEditItemDescripcionServicioInput = document.getElementById('facturacionEditItemDescripcionServicio');
            const facturacionEditItemDescripcionServicioEditable = document.getElementById('facturacionEditItemDescripcionServicioEditable');
            const facturacionEditItemDescripcionServicioLocked = document.getElementById('facturacionEditItemDescripcionServicioLocked');
            const facturacionEditItemDescripcionServicioLockedBox = document.getElementById('facturacionEditItemDescripcionServicioLockedBox');
            const facturacionItemEditPanel = facturacionItemEditModal
                ? facturacionItemEditModal.querySelector('.global-shortcut-confirm__panel--wide')
                : null;
            const facturacionScanSelectionModal = document.getElementById('facturacionScanSelectionModal');
            const facturacionScanSelectionTitle = document.getElementById('facturacionScanSelectionTitle');
            const facturacionScanSelectionMessage = document.getElementById('facturacionScanSelectionMessage');
            const facturacionScanSelectionList = document.getElementById('facturacionScanSelectionList');
            const facturacionScanSelectionCancel = document.getElementById('facturacionScanSelectionCancel');
            const facturacionPaidSolicitudModal = document.getElementById('facturacionPaidSolicitudModal');
            const facturacionPaidSolicitudTitle = document.getElementById('facturacionPaidSolicitudTitle');
            const facturacionPaidSolicitudMessage = document.getElementById('facturacionPaidSolicitudMessage');
            const facturacionPaidSolicitudExistingBox = document.getElementById('facturacionPaidSolicitudExistingBox');
            const facturacionPaidSolicitudExisting = document.getElementById('facturacionPaidSolicitudExisting');
            const facturacionPaidSolicitudCancel = document.getElementById('facturacionPaidSolicitudCancel');
            const facturacionPaidSolicitudAccept = document.getElementById('facturacionPaidSolicitudAccept');
            let facturacionPaidSolicitudRetry = null;
            const facturacionBillingInlineForm = document.getElementById('facturacionBillingInlineForm');
            const facturacionBillingModeInput = document.getElementById('facturacionBillingModeInput');
            const facturacionInvoiceChannelInput = document.getElementById('facturacionInvoiceChannelInput');
            const facturacionAutoEmitInvoiceInput = document.getElementById('facturacionAutoEmitInvoiceInput');
            const facturacionBillingFields = document.getElementById('facturacionBillingFields');
            let facturacionScanForm = document.getElementById('facturacionScanForm');
            let facturacionScanCodeInput = document.getElementById('facturacionScanCode');
            let facturacionSelectedMatchTypeInput = document.getElementById('facturacionSelectedMatchType');
            let facturacionSelectedMatchIdInput = document.getElementById('facturacionSelectedMatchId');
            let facturacionScanPanel = facturacionScanForm
                ? facturacionScanForm.closest('.global-shortcut-scan-panel')
                : null;
            let facturacionConceptoForm = document.getElementById('facturacionConceptoForm');
            let facturacionConceptoSelect = document.getElementById('facturacionConceptoSelect');
            let facturacionConceptoOpenModalButton = document.getElementById('facturacionConceptoOpenModal');
            const facturacionConceptoModal = document.getElementById('facturacionConceptoModal');
            const facturacionConceptoModalForm = document.getElementById('facturacionConceptoModalForm');
            const facturacionConceptoModalCancel = document.getElementById('facturacionConceptoModalCancel');
            const facturacionConceptoModalSubmit = document.getElementById('facturacionConceptoModalSubmit');
            const facturacionConceptoModalConceptId = document.getElementById('facturacionConceptoModalConceptId');
            const facturacionConceptoModalResumenNombre = document.getElementById('facturacionConceptoModalResumenNombre');
            const facturacionConceptoModalResumen = document.getElementById('facturacionConceptoModalResumen');
            const facturacionConceptoModalResumenNombreLabel = document.getElementById('facturacionConceptoModalResumenNombreLabel');
            const facturacionConceptoModalQuantitySlot = document.getElementById('facturacionConceptoModalQuantitySlot');
            const facturacionConceptoFields = document.getElementById('facturacionConceptoFields');
            const facturacionConceptoCantidadField = document.getElementById('facturacionConceptoCantidadField');
            const facturacionConceptoPrecioField = document.getElementById('facturacionConceptoPrecioField');
            const facturacionConceptoDescripcionField = document.getElementById('facturacionConceptoDescripcionField');
            const facturacionConceptoCasillaFields = document.querySelectorAll('.facturacion-concepto-casilla-field');
            const facturacionConceptoCasillaTamano = document.getElementById('facturacionConceptoCasillaTamano');
            const facturacionConceptoCasillaNumero = document.getElementById('facturacionConceptoCasillaNumero');
            const facturacionEmsPackagesPanel = document.getElementById('facturacionEmsPackagesPanel');
            const facturacionEmsPackagesList = document.getElementById('facturacionEmsPackagesList');
            const facturacionEmsPackagesTitle = document.getElementById('facturacionEmsPackagesTitle');
            const facturacionEmsRegistrationSummary = document.getElementById('facturacionEmsRegistrationSummary');
            const facturacionEmsSummaryCount = document.getElementById('facturacionEmsSummaryCount');
            const facturacionEmsSummaryWeight = document.getElementById('facturacionEmsSummaryWeight');
            const facturacionEmsSummaryTotal = document.getElementById('facturacionEmsSummaryTotal');
            const facturacionConceptoModalResumenCodigo = document.getElementById('facturacionConceptoModalResumenCodigo');
            const facturacionConceptoModalResumenPrecio = document.getElementById('facturacionConceptoModalResumenPrecio');
            const facturacionConceptoDescripcionInput = document.getElementById('facturacionConceptoDescripcionValor');
            const facturacionConceptoDescripcionBase = document.getElementById('facturacionConceptoDescripcionBase');
            const facturacionConceptoDescripcionBaseLabel = document.getElementById('facturacionConceptoDescripcionBaseLabel');
            let facturacionConceptoCantidad = document.getElementById('facturacionConceptoCantidad');
            let facturacionConceptoPrecio = document.getElementById('facturacionConceptoPrecio');
            let facturacionConceptoDescripcion = document.getElementById('facturacionConceptoDescripcion');
            const FACTURACION_DESCRIPTION_LOCK_SEPARATOR = ' - ';

            if (facturacionActionConfirmEyebrow) {
                facturacionActionConfirmEyebrow.textContent = FACTURACION_CONFIRM_DEFAULTS.eyebrow;
            }
            if (facturacionActionConfirmTitle) {
                facturacionActionConfirmTitle.textContent = FACTURACION_CONFIRM_DEFAULTS.title;
            }

            const splitLockedFacturacionDescription = (value) => {
                const description = String(value || '').trim();
                const separatorIndex = description.indexOf(FACTURACION_DESCRIPTION_LOCK_SEPARATOR);

                if (separatorIndex === -1) {
                    return {
                        lockedPart: description,
                        editablePart: '',
                    };
                }

                return {
                    lockedPart: description.slice(0, separatorIndex).trimEnd(),
                    editablePart: description.slice(separatorIndex + FACTURACION_DESCRIPTION_LOCK_SEPARATOR.length).trimStart(),
                };
            };

            const buildLockedFacturacionDescription = (lockedPart, editablePart) => {
                const locked = String(lockedPart || '').trim();
                const editable = String(editablePart || '').trim();

                if (locked !== '' && editable !== '') {
                    return locked + FACTURACION_DESCRIPTION_LOCK_SEPARATOR + editable;
                }

                return locked !== '' ? locked : editable;
            };

            const normalizeFacturacionDescriptionForService = (rawValue, serviceName) => {
                let description = String(rawValue || '').trim();
                const service = String(serviceName || '').trim();
                const suffix = FACTURACION_DESCRIPTION_LOCK_SEPARATOR + service;

                if (description !== '' && service !== '' && description.toLocaleLowerCase().endsWith(suffix.toLocaleLowerCase())) {
                    const withoutRepeatedService = description.slice(0, -suffix.length).trimEnd();
                    description = withoutRepeatedService !== '' ? withoutRepeatedService : description;
                }

                const parts = splitLockedFacturacionDescription(description);
                if (parts.lockedPart === '' || parts.editablePart === '') {
                    return description;
                }

                const lockedPart = parts.lockedPart.toLocaleLowerCase();
                const editablePart = parts.editablePart
                    .split(FACTURACION_DESCRIPTION_LOCK_SEPARATOR)
                    .map((part) => part.trim())
                    .filter((part) => part !== '' && part.toLocaleLowerCase() !== lockedPart)
                    .join(FACTURACION_DESCRIPTION_LOCK_SEPARATOR);

                return buildLockedFacturacionDescription(parts.lockedPart, editablePart);
            };

            const applyLockedDescriptionField = (hiddenInput, editableInput, lockedNode, rawValue) => {
                if (!(hiddenInput instanceof HTMLInputElement) || !(editableInput instanceof HTMLTextAreaElement)) {
                    return;
                }

                const parts = splitLockedFacturacionDescription(rawValue);
                editableInput.value = parts.editablePart;
                editableInput.dataset.lockedPart = parts.lockedPart;
                editableInput.dataset.baseDescription = buildLockedFacturacionDescription(parts.lockedPart, parts.editablePart);
                hiddenInput.value = buildLockedFacturacionDescription(parts.lockedPart, parts.editablePart);

                if (lockedNode instanceof HTMLElement) {
                    const lockContainer = lockedNode.closest('[data-description-lock-container]');

                    if (parts.lockedPart !== '') {
                        lockedNode.textContent = parts.lockedPart;
                        if (lockContainer instanceof HTMLElement) {
                            lockContainer.classList.remove('is-hidden');
                        }
                    } else {
                        lockedNode.textContent = '';
                        if (lockContainer instanceof HTMLElement) {
                            lockContainer.classList.add('is-hidden');
                        }
                    }
                }
            };

            const syncLockedDescriptionField = (hiddenInput, editableInput) => {
                if (!(hiddenInput instanceof HTMLInputElement) || !(editableInput instanceof HTMLTextAreaElement)) {
                    return;
                }

                hiddenInput.value = buildLockedFacturacionDescription(
                    editableInput.dataset.lockedPart || '',
                    editableInput.value
                );
            };

            const prepareFacturacionDescriptionForReplacement = (editableInput) => {
                if (!(editableInput instanceof HTMLTextAreaElement)) {
                    return;
                }

                editableInput.dataset.selectOnFocus = 'true';
                if (editableInput.dataset.selectOnFocusBound === 'true') {
                    return;
                }

                editableInput.dataset.selectOnFocusBound = 'true';
                editableInput.addEventListener('focus', () => {
                    if (editableInput.dataset.selectOnFocus !== 'true') {
                        return;
                    }

                    window.requestAnimationFrame(() => editableInput.select());
                    editableInput.dataset.selectOnFocus = 'false';
                });
            };

            const showFacturacionConceptoValidation = (title, message) => {
                renderFacturacionShortcutFeedback({
                    type: 'warning',
                    title,
                    message,
                    detail: '',
                    action: 'concepto_add',
                });
            };

            if (facturacionActionConfirmMessage) {
                facturacionActionConfirmMessage.textContent = FACTURACION_CONFIRM_DEFAULTS.message;
            }
            if (facturacionActionConfirmNote) {
                facturacionActionConfirmNote.textContent = FACTURACION_CONFIRM_DEFAULTS.note;
            }
            const facturacionAutosaveState = document.getElementById('facturacionAutosaveState');
            const facturacionProcessingState = document.getElementById('facturacionProcessingState');
            const facturacionProcessingPill = document.getElementById('facturacionProcessingPill');
            const facturacionProcessingTitle = document.getElementById('facturacionProcessingTitle');
            const facturacionProcessingText = document.getElementById('facturacionProcessingText');
            const facturacionProcessingHint = document.getElementById('facturacionProcessingHint');
            const facturacionFeedbackAlert = document.getElementById('facturacionFeedbackAlert');
            const facturacionQrViewer = document.getElementById('facturacionQrViewer');
            const facturacionQrViewerClose = document.getElementById('facturacionQrViewerClose');
            const facturacionQrViewerTitle = document.getElementById('facturacionQrViewerTitle');
            const facturacionQrViewerSubtitle = document.getElementById('facturacionQrViewerSubtitle');
            const facturacionQrViewerStatus = document.getElementById('facturacionQrViewerStatus');
            const facturacionQrViewerTransactionMeta = document.getElementById('facturacionQrViewerTransactionMeta');
            const facturacionQrViewerOrderMeta = document.getElementById('facturacionQrViewerOrderMeta');
            const facturacionQrViewerImageWrap = document.getElementById('facturacionQrViewerImageWrap');
            const facturacionQrViewerImage = document.getElementById('facturacionQrViewerImage');
            const facturacionQrViewerEmpty = document.getElementById('facturacionQrViewerEmpty');
            const facturacionQrViewerStepOne = document.getElementById('facturacionQrViewerStepOne');
            const facturacionQrViewerStepTwo = document.getElementById('facturacionQrViewerStepTwo');
            const facturacionQrViewerStepThree = document.getElementById('facturacionQrViewerStepThree');
            const facturacionQrViewerCartId = document.getElementById('facturacionQrViewerCartId');
            const facturacionQrViewerAutoEmitInvoice = document.getElementById('facturacionQrViewerAutoEmitInvoice');
            const facturacionMonitorConfigBtn = document.getElementById('facturacionMonitorConfigBtn');
            const facturacionResultModal = document.getElementById('facturacionResultModal');
            const facturacionResultModalClose = document.getElementById('facturacionResultModalClose');
            const facturacionResultModalAccept = document.getElementById('facturacionResultModalAccept');
            const facturacionResultModalIcon = document.getElementById('facturacionResultModalIcon');
            const facturacionResultModalIconGlyph = document.getElementById('facturacionResultModalIconGlyph');
            const facturacionResultModalTitle = document.getElementById('facturacionResultModalTitle');
            const facturacionResultModalMessage = document.getElementById('facturacionResultModalMessage');
            const facturacionResultModalMeta = document.getElementById('facturacionResultModalMeta');
            const facturacionResultModalDetail = document.getElementById('facturacionResultModalDetail');
            const invoiceChannelButtons = document.querySelectorAll('[data-invoice-channel-choice]');
            const facturacionQrPaymentMethodLocked = @json($activeQrPaymentMethodLocked);
            const facturacionFlashFeedback = @json($facturacionFeedback);
            const facturacionDownloadPdf = @json($facturacionDownloadPdf);
            const facturacionQrData = @json($facturacionQrData);
            const facturacionQrForceOpen = @json($facturacionQrForceOpen);
            const facturacionMonitorDefaultUrl = @json($facturacionMonitorDefaultUrl);
            const facturacionMonitorUserId = @json((string) (auth()->id() ?? 'guest'));
            const facturacionMonitorSignedUrlRoute = @json(route('facturacion.monitor.signed-url'));
            const facturacionItemUpdateRouteTemplate = @json(route('facturacion.cart.items.update', ['itemId' => '__ITEM__']));
            const facturacionItemCustomizeGroupedRouteTemplate = @json(route('facturacion.cart.items.customize-grouped', ['itemId' => '__ITEM__']));
            const facturacionConsultarRoute = @json(route('facturacion.cart.consultar'));
            const facturacionFrequentClientsSearchRoute = @json(route('facturacion.frequent-clients.search'));
            const facturacionInitialFeedbackKey = facturacionFlashFeedback && typeof facturacionFlashFeedback === 'object'
                ? JSON.stringify({
                    action: String(facturacionFlashFeedback.action || ''),
                    title: String(facturacionFlashFeedback.title || ''),
                    message: String(facturacionFlashFeedback.message || ''),
                    detail: String(facturacionFlashFeedback.detail || ''),
                })
                : '';
            const facturacionInitialQrKey = facturacionQrData && typeof facturacionQrData === 'object'
                ? JSON.stringify({
                    transaction_id: String(facturacionQrData.transaction_id || ''),
                    internal_code: String(facturacionQrData.internal_code || ''),
                    payment_status: String(facturacionQrData.payment_status || ''),
                })
                : '';
            if (!facturacionShortcutModal || !openFacturacionShortcutBtn || !closeFacturacionShortcutBtn) {
                return;
            }

            let facturacionShortcutLastFocus = null;
            let pendingConfirmForm = null;
            let isFacturacionSubmitting = false;
            let facturacionQrPollingTimer = null;
            let facturacionQrPollingRequest = null;
            let facturacionQrPollingErrorCount = 0;
            let facturacionDraftAutosaveEnabled = @json($hasActiveFacturacionItems);
            let billingAutosaveTimeout = null;
            let facturacionProcessingPreviewTimer = null;
            let facturacionPendingEmitPollTimer = null;
            let facturacionPendingEmitState = null;
            let facturacionCurrentResultKey = facturacionInitialFeedbackKey;
            let facturacionCurrentQrKey = facturacionInitialQrKey;
            let facturacionCurrentQrState = null;
            let facturacionPreviewRestoreState = null;
            const FACTURACION_PROCESSING_DEFAULTS = {
                pill: 'Preparando ticket',
                title: 'Preparando comprobante',
                text: 'La venta fue registrada. Estamos preparando el comprobante para imprimir...',
            };
            const FACTURACION_CART_PROCESSING_DEFAULTS = {
                pill: 'Carrito en actualizacion',
                title: 'Actualizando carrito',
                text: 'Estamos guardando los cambios en tu carrito, espera un momento...',
            };
            const FACTURACION_QR_POLL_INTERVAL_MS = 15000;
            const FACTURACION_EMIT_PREVIEW_DELAY_MS = 7000;
            const FACTURACION_EMIT_FINAL_WAIT_ATTEMPTS = 4;
            const FACTURACION_EMIT_FINAL_WAIT_INTERVAL_MS = 2200;
            const FACTURACION_BACKGROUND_POLL_INTERVAL_MS = 8000;
            const FACTURACION_BACKGROUND_POLL_MAX_DURATION_MS = 120000;
            const FACTURACION_PENDING_STORAGE_KEY = 'facturacion-pending-emit';
            const FACTURACION_INVOICE_MODE_STORAGE_KEY = 'facturacion-invoice-mode';
            const FACTURACION_RESULT_MODAL_DISMISSED_PREFIX = 'facturacion-result-dismissed:';
            const FACTURACION_QR_VIEWER_DISMISSED_PREFIX = 'facturacion-qr-dismissed:';
            const FACTURACION_QR_FINAL_STATUSES = ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed', 'cancelado', 'cancelled', 'rejected', 'failed', 'expired'];
            const FACTURACION_MONITOR_CONFIG_STORAGE_KEY = 'facturacion-monitor-config:' + facturacionMonitorUserId;
            const FACTURACION_MONITOR_BROADCAST_NAME = 'facturacion-qr-monitor';
            let facturacionMonitorChannel = null;
            let facturacionMonitorWindow = null;

            const readFacturacionMonitorConfig = () => {
                try {
                    const raw = window.localStorage.getItem(FACTURACION_MONITOR_CONFIG_STORAGE_KEY);
                    if (!raw) {
                        return {
                            enabled: false,
                            url: String(facturacionMonitorDefaultUrl || '').trim(),
                        };
                    }

                    const parsed = JSON.parse(raw);
                    return {
                        enabled: parsed && parsed.enabled === true,
                        url: String(parsed && parsed.url ? parsed.url : facturacionMonitorDefaultUrl || '').trim(),
                    };
                } catch (error) {
                    return {
                        enabled: false,
                        url: String(facturacionMonitorDefaultUrl || '').trim(),
                    };
                }
            };

            const persistFacturacionMonitorConfig = (config) => {
                try {
                    window.localStorage.setItem(FACTURACION_MONITOR_CONFIG_STORAGE_KEY, JSON.stringify({
                        enabled: !!(config && config.enabled),
                        url: String(config && config.url ? config.url : '').trim(),
                    }));
                } catch (error) {
                    // Ignora errores de storage.
                }
            };

            const isValidFacturacionMonitorUrl = (url) => {
                const normalizedUrl = String(url || '').trim();
                if (normalizedUrl === '') {
                    return false;
                }

                try {
                    const parsed = new URL(normalizedUrl, window.location.origin);
                    const expiresAt = Number(parsed.searchParams.get('expires') || 0);
                    return /\/facturacion\/monitor\/display\/[^/?#]+/i.test(parsed.pathname)
                        && parsed.searchParams.has('signature')
                        && Number.isFinite(expiresAt)
                        && expiresAt > Math.floor(Date.now() / 1000);
                } catch (error) {
                    return false;
                }
            };

            const normalizeFacturacionMonitorUrl = (url) => {
                const normalizedUrl = String(url || '').trim();
                if (normalizedUrl === '') {
                    return '';
                }

                try {
                    const parsed = new URL(normalizedUrl, window.location.origin);
                    if (parsed.origin !== window.location.origin) {
                        return '';
                    }

                    return parsed.pathname + parsed.search;
                } catch (error) {
                    return '';
                }
            };

            const resolveFacturacionMonitorConfig = () => {
                const config = readFacturacionMonitorConfig();
                const url = String(config.url || '').trim();
                const valid = isValidFacturacionMonitorUrl(url);
                const normalizedUrl = normalizeFacturacionMonitorUrl(url);

                if (config.enabled && url !== '' && (!valid || normalizedUrl === '')) {
                    persistFacturacionMonitorConfig({ enabled: false, url: '' });
                }

                return {
                    enabled: config.enabled && valid && normalizedUrl !== '',
                    url: valid && normalizedUrl !== '' ? normalizedUrl : '',
                };
            };

            const setFacturacionMonitorButtonState = () => {
                if (!(facturacionMonitorConfigBtn instanceof HTMLButtonElement)) {
                    return;
                }

                const config = resolveFacturacionMonitorConfig();
                facturacionMonitorConfigBtn.classList.toggle('is-active', config.enabled);
                facturacionMonitorConfigBtn.setAttribute('title', config.enabled
                    ? 'Pantalla QR activa en este navegador'
                    : 'Configurar pantalla QR externa');
            };

            const extractFacturacionMonitorKeyFromUrl = (url) => {
                try {
                    const parsed = new URL(String(url || ''), window.location.origin);
                    const match = parsed.pathname.match(/\/facturacion\/monitor\/display\/([^/?#]+)/i);
                    return match ? String(match[1] || '').trim() : '';
                } catch (error) {
                    return '';
                }
            };

            const getFacturacionMonitorStorageKey = (monitorKey) => {
                return monitorKey ? 'facturacion-monitor-state:' + monitorKey : '';
            };

            const getFacturacionMonitorEnvelope = (state, urlOverride = '') => {
                const config = resolveFacturacionMonitorConfig();
                const effectiveUrl = String(urlOverride || config.url || '').trim();
                if (!config.enabled || effectiveUrl === '') {
                    return null;
                }

                let parsedUrl;
                try {
                    parsedUrl = new URL(effectiveUrl, window.location.origin);
                } catch (error) {
                    return null;
                }

                if (parsedUrl.origin !== window.location.origin) {
                    return null;
                }

                const monitorKey = extractFacturacionMonitorKeyFromUrl(parsedUrl.href);
                if (monitorKey === '') {
                    return null;
                }

                return {
                    monitor_key: monitorKey,
                    state: {
                        ...(state || {}),
                        updated_at: state && state.updated_at ? state.updated_at : new Date().toISOString(),
                    },
                };
            };

            const ensureFacturacionMonitorChannel = () => {
                if (facturacionMonitorChannel || !('BroadcastChannel' in window)) {
                    return facturacionMonitorChannel;
                }

                facturacionMonitorChannel = new BroadcastChannel(FACTURACION_MONITOR_BROADCAST_NAME);
                return facturacionMonitorChannel;
            };

            const publishFacturacionMonitorState = (state, urlOverride = '') => {
                const envelope = getFacturacionMonitorEnvelope(state, urlOverride);
                if (!envelope) {
                    return false;
                }

                const storageKey = getFacturacionMonitorStorageKey(envelope.monitor_key);
                if (storageKey !== '') {
                    try {
                        window.localStorage.setItem(storageKey, JSON.stringify(envelope.state));
                    } catch (error) {
                        // Ignora errores de storage.
                    }
                }

                const channel = ensureFacturacionMonitorChannel();
                if (channel) {
                    channel.postMessage(envelope);
                }

                return true;
            };

            const publishFacturacionMonitorAdsState = () => {
                // El modo de espera no debe conservar un QR anterior para una
                // futura activacion de la pantalla.
                facturacionCurrentQrState = null;
                publishFacturacionMonitorState({
                    mode: 'ads',
                    title: 'Pagos QR',
                    message: 'Escanea o acerca tu codigo QR para realizar el pago.',
                });
            };

            const publishFacturacionMonitorTerminalState = (payload = {}, success = true) => {
                publishFacturacionMonitorState({
                    mode: 'terminal',
                    subtitle: success ? 'Pago actualizado' : 'Estado actualizado',
                    title: success ? 'Pago confirmado' : 'Estado final del QR',
                    message: success
                        ? 'La transaccion fue validada. La pantalla volvera automaticamente al modo de espera.'
                        : 'El estado del QR cambio. La pantalla volvera automaticamente al modo de espera.',
                    transaction_id: String(payload.transaction_id || '').trim(),
                    internal_code: String(payload.internal_code || '').trim(),
                    payment_status: String(payload.payment_status || '').trim(),
                    amount: payload.amount || 0,
                    terminal_status: String(payload.payment_status || '').trim(),
                    auto_reset_ms: 9000,
                });
            };

            const publishFacturacionMonitorPreviewState = (payload = {}) => {
                publishFacturacionMonitorState({
                    mode: 'preview',
                    title: String(payload.title || 'Confirma tus datos').trim(),
                    message: String(payload.message || 'Verifica con el cliente la informacion antes de continuar con la emision.').trim(),
                    emission_label: String(payload.emission_label || '').trim(),
                    document_type_label: String(payload.document_type_label || '').trim(),
                    document_number: String(payload.document_number || '').trim(),
                    document_complement: String(payload.document_complement || '').trim(),
                    razon_social: String(payload.razon_social || '').trim(),
                    correo_facturacion: String(payload.correo_facturacion || '').trim(),
                    items_count: Number(payload.items_count || 0),
                    total: Number(payload.total || 0),
                    items: Array.isArray(payload.items) ? payload.items : [],
                });
            };

            const readCurrentFacturacionMonitorState = () => {
                const config = resolveFacturacionMonitorConfig();
                if (!config.enabled || String(config.url || '').trim() === '') {
                    return null;
                }

                const monitorKey = extractFacturacionMonitorKeyFromUrl(config.url);
                const storageKey = getFacturacionMonitorStorageKey(monitorKey);
                if (storageKey === '') {
                    return null;
                }

                try {
                    const raw = window.localStorage.getItem(storageKey);
                    if (!raw) {
                        return null;
                    }

                    const parsed = JSON.parse(raw);
                    return parsed && typeof parsed === 'object' ? parsed : null;
                } catch (error) {
                    return null;
                }
            };

            const restoreFacturacionMonitorState = () => {
                if (facturacionPreviewRestoreState && typeof facturacionPreviewRestoreState === 'object') {
                    publishFacturacionMonitorState(facturacionPreviewRestoreState);
                } else {
                    publishFacturacionMonitorAdsState();
                }

                facturacionPreviewRestoreState = null;
            };

            const publishFacturacionMonitorEmitResultState = (feedback = {}, cart = null, success = true) => {
                publishFacturacionMonitorState({
                    mode: 'terminal',
                    flow_kind: 'factura',
                    title: String(feedback.title || (success ? 'Factura emitida' : 'Emision observada')).trim(),
                    message: String(feedback.message || (success
                        ? 'La factura fue procesada correctamente.'
                        : 'La emision requiere revision o no pudo completarse.')).trim(),
                    transaction_id: '',
                    internal_code: String((cart && cart.codigo_orden) || '').trim(),
                    payment_status: success ? 'confirmed' : 'failed',
                    amount: Number((cart && cart.total) || 0),
                    terminal_status: success ? 'confirmed' : 'failed',
                    auto_reset_ms: 9000,
                });
            };

            const reserveFacturacionMonitorWindow = () => {
                if (facturacionMonitorWindow && !facturacionMonitorWindow.closed) {
                    return facturacionMonitorWindow;
                }

                try {
                    const displayWindow = window.open('about:blank', 'facturacionQrMonitorDisplay');
                    if (!displayWindow) {
                        return null;
                    }

                    facturacionMonitorWindow = displayWindow;
                    return displayWindow;
                } catch (error) {
                    return null;
                }
            };

            const activateFacturacionMonitor = (urlOverride = '', displayWindow = null, showFeedback = true) => {
                const normalizedUrl = String(urlOverride || '').trim();
                if (normalizedUrl === '') {
                    return false;
                }

                const monitorUrl = normalizeFacturacionMonitorUrl(normalizedUrl);
                if (monitorUrl === '') {
                    return false;
                }

                persistFacturacionMonitorConfig({ enabled: true, url: monitorUrl });
                setFacturacionMonitorButtonState();
                if (displayWindow && !displayWindow.closed) {
                    try {
                        displayWindow.location.replace(monitorUrl);
                        displayWindow.opener = null;
                    } catch (error) {
                        return false;
                    }
                } else {
                    return false;
                }

                if (facturacionCurrentQrState && facturacionCurrentQrState.image_data) {
                    publishFacturacionMonitorState(facturacionCurrentQrState, monitorUrl);
                } else {
                    publishFacturacionMonitorAdsState();
                }

                if (showFeedback) {
                    renderFacturacionShortcutFeedback({
                        type: 'success',
                        title: 'Pantalla QR activada',
                        message: 'Este navegador replicara el QR en la pantalla configurada.',
                        detail: monitorUrl,
                    });
                }

                return true;
            };

            const fetchFacturacionMonitorSignedUrl = async () => {
                const response = await fetch(facturacionMonitorSignedUrlRoute, {
                    method: 'GET',
                    credentials: 'include',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(String(payload && payload.message ? payload.message : 'No se pudo generar la URL del monitor QR.'));
                }

                const signedUrl = String(payload && payload.url ? payload.url : '').trim();
                if (signedUrl === '') {
                    throw new Error('El servidor no devolvio una URL valida para el monitor QR.');
                }

                return signedUrl;
            };

            const configureFacturacionMonitor = async () => {
                const displayWindow = reserveFacturacionMonitorWindow();
                if (!displayWindow) {
                    renderFacturacionShortcutFeedback({
                        type: 'warning',
                        title: 'No se pudo abrir la pantalla QR',
                        message: 'El navegador bloqueo la ventana del monitor QR.',
                        detail: 'Permite las ventanas emergentes de este sitio y vuelve a tocar el boton Pantalla QR.',
                    });
                    return;
                }

                if (facturacionMonitorConfigBtn instanceof HTMLButtonElement) {
                    facturacionMonitorConfigBtn.disabled = true;
                }

                try {
                    // La URL guardada puede haber vencido o haber sido firmada
                    // antes de una rotacion de clave. Solicita una firma nueva
                    // cada vez que se activa el monitor.
                    const signedUrl = await fetchFacturacionMonitorSignedUrl();
                    if (!activateFacturacionMonitor(signedUrl, displayWindow, true)) {
                        throw new Error('No se pudo cargar el monitor QR en la ventana abierta.');
                    }
                } catch (error) {
                    if (displayWindow && !displayWindow.closed) {
                        displayWindow.close();
                    }
                    facturacionMonitorWindow = null;
                    renderFacturacionShortcutFeedback({
                        type: 'warning',
                        title: 'Pantalla QR no disponible',
                        message: String(error && error.message ? error.message : 'No se pudo activar automaticamente la pantalla QR.'),
                        detail: 'Revisa la sesion y vuelve a intentarlo. La URL firmada se renovara al activar el monitor.',
                    });
                } finally {
                    if (facturacionMonitorConfigBtn instanceof HTMLButtonElement) {
                        facturacionMonitorConfigBtn.disabled = false;
                    }
                }
            };

            const resolveProcessingCopy = (form = null) => {
                if (!(form instanceof HTMLFormElement)) {
                    return FACTURACION_PROCESSING_DEFAULTS;
                }

                const action = String(form.getAttribute('action') || '').toLowerCase();

                if (action.includes('/facturacion/cart/caja/abrir')) {
                    return {
                        pill: 'Caja diaria',
                        title: 'Abriendo caja',
                        text: 'Estamos preparando la caja diaria, espera un momento...',
                    };
                }

                if (action.includes('/facturacion/cart/caja/cerrar')) {
                    return {
                        pill: 'Caja diaria',
                        title: 'Cerrando caja',
                        text: 'Estamos cerrando la caja diaria, espera un momento...',
                    };
                }

                if (action.includes('/facturacion/cart/')
                    && !action.includes('/facturacion/cart/emitir')
                    && !action.includes('/facturacion/cart/caja/')
                    && !action.includes('/facturacion/cart/consultar')) {
                    return {
                        pill: String(form.dataset.processingPill || FACTURACION_CART_PROCESSING_DEFAULTS.pill),
                        title: String(form.dataset.processingTitle || FACTURACION_CART_PROCESSING_DEFAULTS.title),
                        text: String(form.dataset.processingText || FACTURACION_CART_PROCESSING_DEFAULTS.text),
                    };
                }

                return {
                    pill: String(form.dataset.processingPill || FACTURACION_PROCESSING_DEFAULTS.pill),
                    title: String(form.dataset.processingTitle || FACTURACION_PROCESSING_DEFAULTS.title),
                    text: String(form.dataset.processingText || FACTURACION_PROCESSING_DEFAULTS.text),
                };
            };

            const setFacturacionProcessingOverlay = (active, options = {}) => {
                const {
                    pill = FACTURACION_PROCESSING_DEFAULTS.pill,
                    title = FACTURACION_PROCESSING_DEFAULTS.title,
                    text = FACTURACION_PROCESSING_DEFAULTS.text,
                    previewMode = false,
                } = options;

                if (facturacionProcessingState) {
                    facturacionProcessingState.hidden = !active;
                    facturacionProcessingState.dataset.previewMode = previewMode ? 'true' : 'false';
                    facturacionProcessingState.classList.toggle('is-preview', active && previewMode);
                }

                if (facturacionProcessingPill) {
                    facturacionProcessingPill.textContent = pill;
                }

                if (facturacionProcessingTitle) {
                    facturacionProcessingTitle.textContent = title;
                }

                if (facturacionProcessingText) {
                    facturacionProcessingText.textContent = text;
                }

                if (facturacionProcessingHint) {
                    facturacionProcessingHint.hidden = !active || !previewMode;
                }
            };

            const setFacturacionSubmittingState = (form, active) => {
                isFacturacionSubmitting = active;
                const processingCopy = active
                    ? resolveProcessingCopy(form)
                    : FACTURACION_PROCESSING_DEFAULTS;

                document.querySelectorAll('.global-shortcut-confirm-form').forEach((candidate) => {
                    const submitButton = candidate.querySelector('button[type="submit"]');
                    candidate.classList.toggle('is-submitting', active && candidate === form);

                    if (submitButton instanceof HTMLButtonElement) {
                        submitButton.dataset.originalText = submitButton.dataset.originalText || submitButton.textContent.trim();
                        submitButton.disabled = active;

                        if (active && candidate === form) {
                            submitButton.textContent = 'Procesando...';
                        } else if (!active && submitButton.dataset.originalText) {
                            submitButton.textContent = submitButton.dataset.originalText;
                        }
                    }
                });

                if (facturacionActionConfirmAccept instanceof HTMLButtonElement) {
                    facturacionActionConfirmAccept.dataset.originalText = facturacionActionConfirmAccept.dataset.originalText || facturacionActionConfirmAccept.textContent.trim();
                    facturacionActionConfirmAccept.disabled = active;
                    facturacionActionConfirmAccept.textContent = active
                        ? 'Procesando...'
                        : (facturacionActionConfirmAccept.dataset.originalText || 'Confirmar');
                }

                if (facturacionActionConfirmCancel instanceof HTMLButtonElement) {
                    facturacionActionConfirmCancel.disabled = active;
                }

                if (!active && facturacionProcessingPreviewTimer) {
                    window.clearTimeout(facturacionProcessingPreviewTimer);
                    facturacionProcessingPreviewTimer = null;
                }

                setFacturacionProcessingOverlay(active, {
                    pill: processingCopy.pill,
                    title: processingCopy.title,
                    text: processingCopy.text,
                    previewMode: false,
                });
            };

            const normalizeQrImageSrc = (rawValue) => {
                const imageValue = String(rawValue || '').trim();
                if (imageValue === '') {
                    return '';
                }

                if (imageValue.startsWith('data:image') || /^https?:\/\//i.test(imageValue)) {
                    return imageValue;
                }

                return 'data:image/png;base64,' + imageValue;
            };

            const bindFacturacionConfirmForms = () => {
                document.querySelectorAll('.global-shortcut-confirm-form').forEach((form) => {
                    if (!(form instanceof HTMLFormElement) || form.dataset.facturacionBound === 'true') {
                        return;
                    }

                    form.dataset.facturacionBound = 'true';
                    form.addEventListener('submit', function (event) {
                        if (isFacturacionSubmitting) {
                            event.preventDefault();
                            return;
                        }

                        event.preventDefault();
                        openFacturacionActionConfirm(form);
                    });
                });
            };

            const bindFacturacionItemEditButtons = () => {
                facturacionItemEditButtons = Array.from(document.querySelectorAll('[data-edit-facturacion-item="true"]'));

                facturacionItemEditButtons.forEach((button) => {
                    if (!(button instanceof HTMLButtonElement) || button.dataset.facturacionBound === 'true') {
                        return;
                    }

                    button.dataset.facturacionBound = 'true';
                    button.addEventListener('click', function () {
                        openFacturacionItemEditModal(button);
                    });
                });
            };

            const refreshFacturacionActionElements = () => {
                facturacionScanForm = document.getElementById('facturacionScanForm');
                facturacionScanCodeInput = document.getElementById('facturacionScanCode');
                facturacionSelectedMatchTypeInput = document.getElementById('facturacionSelectedMatchType');
                facturacionSelectedMatchIdInput = document.getElementById('facturacionSelectedMatchId');
                facturacionScanPanel = facturacionScanForm
                    ? facturacionScanForm.closest('.global-shortcut-scan-panel')
                    : null;
                facturacionConceptoForm = document.getElementById('facturacionConceptoForm');
                facturacionConceptoSelect = document.getElementById('facturacionConceptoSelect');
                facturacionConceptoOpenModalButton = document.getElementById('facturacionConceptoOpenModal');
                facturacionConceptoCantidad = document.getElementById('facturacionConceptoCantidad');
                facturacionConceptoPrecio = document.getElementById('facturacionConceptoPrecio');
                facturacionConceptoDescripcion = document.getElementById('facturacionConceptoDescripcion');
            };

            const selectedFacturacionConceptoOption = () => {
                if (!(facturacionConceptoSelect instanceof HTMLSelectElement)) {
                    return null;
                }

                const selected = facturacionConceptoSelect.selectedOptions[0];
                return selected instanceof HTMLOptionElement && selected.value ? selected : null;
            };

            const configureFacturacionConceptoLayout = (isCompact) => {
                if (
                    !(facturacionConceptoCantidadField instanceof HTMLElement)
                    || !(facturacionConceptoPrecioField instanceof HTMLElement)
                    || !(facturacionConceptoFields instanceof HTMLElement)
                ) {
                    return;
                }

                if (isCompact && facturacionConceptoModalQuantitySlot instanceof HTMLElement) {
                    facturacionConceptoModalQuantitySlot.appendChild(facturacionConceptoCantidadField);
                    facturacionConceptoModalQuantitySlot.appendChild(facturacionConceptoPrecioField);
                } else {
                    facturacionConceptoFields.prepend(facturacionConceptoCantidadField);
                    facturacionConceptoCantidadField.after(facturacionConceptoPrecioField);
                }

                facturacionConceptoFields.classList.toggle('is-airline-layout', isCompact);
            };

            const configureFacturacionConceptoCasillaFields = (isCasilla) => {
                if (facturacionConceptoDescripcionField instanceof HTMLElement) {
                    facturacionConceptoDescripcionField.classList.remove('is-hidden');
                }
                facturacionConceptoCasillaFields.forEach((field) => field.classList.toggle('is-hidden', !isCasilla));

                if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                    facturacionConceptoDescripcion.required = true;
                }
                if (facturacionConceptoCasillaTamano instanceof HTMLSelectElement) {
                    facturacionConceptoCasillaTamano.required = isCasilla;
                    facturacionConceptoCasillaTamano.value = '';
                }
                if (facturacionConceptoCasillaNumero instanceof HTMLInputElement) {
                    facturacionConceptoCasillaNumero.required = isCasilla;
                    facturacionConceptoCasillaNumero.value = '';
                }
            };

            const updateFacturacionEmsRegistrationSummary = () => {
                if (!(facturacionEmsPackagesList instanceof HTMLElement)) {
                    return;
                }

                const packageCards = facturacionEmsPackagesList.querySelectorAll('.facturacion-ems-package-card');
                const totalWeight = Array.from(facturacionEmsPackagesList.querySelectorAll('input[name$="[peso]"]'))
                    .reduce((total, input) => total + (Number.parseFloat(input.value) || 0), 0);
                const totalPrice = Array.from(facturacionEmsPackagesList.querySelectorAll('input[name$="[precio]"]'))
                    .reduce((total, input) => total + (Number.parseFloat(input.value) || 0), 0);

                if (facturacionEmsSummaryCount instanceof HTMLElement) {
                    facturacionEmsSummaryCount.textContent = String(packageCards.length);
                }
                if (facturacionEmsSummaryWeight instanceof HTMLElement) {
                    facturacionEmsSummaryWeight.textContent = window.BolivianNumber.format(totalWeight, 2) + ' kg';
                }
                if (facturacionEmsSummaryTotal instanceof HTMLElement) {
                    facturacionEmsSummaryTotal.textContent = 'Bs ' + window.BolivianNumber.format(totalPrice, 2);
                }
            };

            const validateFacturacionInternationalPackageCodes = () => {
                if (!(facturacionEmsPackagesList instanceof HTMLElement)) {
                    return;
                }

                const seenCodes = new Map();
                const codeInputs = Array.from(facturacionEmsPackagesList.querySelectorAll('input[name$="[codigo]"]'));
                codeInputs.forEach((input) => input.setCustomValidity(''));

                codeInputs.forEach((input) => {
                    const code = input.value.trim().toUpperCase();
                    if (code === '') {
                        return;
                    }

                    const firstInput = seenCodes.get(code);
                    if (firstInput instanceof HTMLInputElement) {
                        const message = 'El codigo de paquete no puede repetirse.';
                        firstInput.setCustomValidity(message);
                        input.setCustomValidity(message);
                        return;
                    }

                    seenCodes.set(code, input);
                });
            };

            const configureFacturacionEmsPackages = (isEmsInternacional, cantidad = 1, serviceCode = 'SRVE-3', serviceName = 'EMS Internacional') => {
                const totalPaquetes = Math.max(1, Math.min(999, Number.parseInt(String(cantidad), 10) || 1));

                if (facturacionConceptoModal instanceof HTMLElement) {
                    facturacionConceptoModal.classList.toggle('is-ems-packages', isEmsInternacional);
                }
                if (facturacionConceptoPrecioField instanceof HTMLElement) {
                    facturacionConceptoPrecioField.classList.toggle('is-hidden', isEmsInternacional);
                }
                if (facturacionConceptoPrecio instanceof HTMLInputElement) {
                    facturacionConceptoPrecio.required = !isEmsInternacional;
                    facturacionConceptoPrecio.disabled = isEmsInternacional;
                }
                if (facturacionEmsPackagesPanel instanceof HTMLElement) {
                    facturacionEmsPackagesPanel.classList.toggle('is-hidden', !isEmsInternacional);
                }
                if (facturacionEmsRegistrationSummary instanceof HTMLElement) {
                    facturacionEmsRegistrationSummary.classList.toggle('is-hidden', !isEmsInternacional);
                }
                if (facturacionEmsPackagesTitle instanceof HTMLElement) {
                    facturacionEmsPackagesTitle.textContent = isEmsInternacional
                        ? 'Paquetes ' + serviceName + ' (' + totalPaquetes + ')'
                        : 'Paquetes internacionales';
                }
                if (!(facturacionEmsPackagesList instanceof HTMLElement)) {
                    return;
                }

                if (!isEmsInternacional) {
                    facturacionEmsPackagesList.innerHTML = '';
                    return;
                }

                facturacionEmsPackagesList.innerHTML = Array.from({ length: totalPaquetes }, (_, index) => {
                    const position = index + 1;
                    return `
                        <section class="facturacion-ems-package-card">
                            <span class="facturacion-ems-package-card__number">Paquete ${position}</span>
                            <div class="facturacion-ems-package-card__fields">
                                <div class="global-shortcut-field">
                                    <label for="facturacionEmsPackageCode${position}">Codigo del paquete</label>
                                    <div class="facturacion-ems-package-code">
                                        <span>${serviceCode} -</span>
                                        <input type="text" id="facturacionEmsPackageCode${position}" name="paquetes[${index}][codigo]" maxlength="120" required placeholder="Ej. ${serviceCode}-000${position}">
                                    </div>
                                </div>
                                <div class="global-shortcut-field">
                                    <label for="facturacionEmsPackageWeight${position}">Peso (kg)</label>
                                    <input type="number" id="facturacionEmsPackageWeight${position}" name="paquetes[${index}][peso]" min="0.001" step="0.001" inputmode="decimal" required placeholder="0.001">
                                </div>
                                <div class="global-shortcut-field">
                                    <label for="facturacionEmsPackagePrice${position}">Precio unitario</label>
                                    <input type="number" id="facturacionEmsPackagePrice${position}" name="paquetes[${index}][precio]" min="0.01" step="0.01" inputmode="decimal" required placeholder="0.01">
                                </div>
                            </div>
                        </section>`;
                }).join('');
                updateFacturacionEmsRegistrationSummary();
                validateFacturacionInternationalPackageCodes();
            };

            const syncFacturacionConceptoCasillaBase = () => {
                if (!(facturacionConceptoDescripcion instanceof HTMLTextAreaElement)) {
                    return;
                }

                const serviceBase = String(
                    facturacionConceptoDescripcion.dataset.casillaServiceBase
                    || facturacionConceptoDescripcion.dataset.lockedPart
                    || 'Servicio Casilla'
                ).replace(/\s*-\s*$/, '').trim();
                const tamano = facturacionConceptoCasillaTamano instanceof HTMLSelectElement
                    ? facturacionConceptoCasillaTamano.value.trim()
                    : '';
                const numero = facturacionConceptoCasillaNumero instanceof HTMLInputElement
                    ? facturacionConceptoCasillaNumero.value.trim()
                    : '';
                const pago = facturacionConceptoDescripcion.value.trim();
                const detail = [
                    tamano !== '' ? 'Tamaño: ' + tamano : '',
                    numero !== '' ? 'N°: ' + numero : '',
                    'Pago:',
                ].filter(Boolean).join(' ');
                const lockedPart = serviceBase + ' - ' + detail;

                facturacionConceptoDescripcion.dataset.lockedPart = lockedPart;
                syncLockedDescriptionField(facturacionConceptoDescripcionInput, facturacionConceptoDescripcion);

                if (facturacionConceptoDescripcionBase instanceof HTMLElement) {
                    facturacionConceptoDescripcionBase.textContent = pago !== ''
                        ? lockedPart + ' ' + pago
                        : lockedPart;
                    facturacionConceptoDescripcionBase.closest('[data-description-lock-container]')?.classList.remove('is-hidden');
                }
            };

            const syncFacturacionConceptoContratosPreview = () => {
                if (!(facturacionConceptoDescripcion instanceof HTMLTextAreaElement)) {
                    return;
                }

                const lockedPart = String(
                    facturacionConceptoDescripcion.dataset.contratosServiceBase
                    || facturacionConceptoDescripcion.dataset.lockedPart
                    || 'Servicio Contratos'
                ).trim();
                const detalle = facturacionConceptoDescripcion.value.trim();

                syncLockedDescriptionField(facturacionConceptoDescripcionInput, facturacionConceptoDescripcion);

                if (facturacionConceptoDescripcionBase instanceof HTMLElement) {
                    facturacionConceptoDescripcionBase.textContent = detalle !== ''
                        ? lockedPart + ' ' + detalle
                        : lockedPart;
                    facturacionConceptoDescripcionBase.closest('[data-description-lock-container]')?.classList.remove('is-hidden');
                }
            };

            const syncFacturacionConceptoEcaPreview = () => {
                if (!(facturacionConceptoDescripcion instanceof HTMLTextAreaElement)) {
                    return;
                }

                const lockedPart = String(
                    facturacionConceptoDescripcion.dataset.ecaServiceBase
                    || facturacionConceptoDescripcion.dataset.encomiendaServiceBase
                    || facturacionConceptoDescripcion.dataset.estampillasServiceBase
                    || facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase
                    || facturacionConceptoDescripcion.dataset.lockedPart
                    || 'Servicio Venta de Tarjeta Postal'
                ).trim();
                const detalle = facturacionConceptoDescripcion.value.trim();

                syncLockedDescriptionField(facturacionConceptoDescripcionInput, facturacionConceptoDescripcion);

                if (facturacionConceptoDescripcionBase instanceof HTMLElement) {
                    facturacionConceptoDescripcionBase.textContent = detalle !== ''
                        ? lockedPart + ' - ' + detalle
                        : lockedPart;
                    facturacionConceptoDescripcionBase.closest('[data-description-lock-container]')?.classList.remove('is-hidden');
                }
            };

            const closeFacturacionConceptoModal = () => {
                if (!(facturacionConceptoModal instanceof HTMLElement)) {
                    return;
                }

                if (facturacionConceptoModalForm instanceof HTMLFormElement) {
                    facturacionConceptoModalForm.reset();
                }
                if (facturacionConceptoModalConceptId instanceof HTMLInputElement) {
                    facturacionConceptoModalConceptId.value = '';
                }
                if (facturacionConceptoModalResumenNombre instanceof HTMLElement) {
                    facturacionConceptoModalResumenNombre.textContent = '-';
                }
                if (facturacionConceptoModalResumen instanceof HTMLElement) {
                    facturacionConceptoModalResumen.classList.remove('global-shortcut-item-edit-summary--airline');
                }
                configureFacturacionConceptoLayout(false);
                configureFacturacionConceptoCasillaFields(false);
                configureFacturacionEmsPackages(false);
                if (facturacionConceptoModalResumenNombreLabel instanceof HTMLElement) {
                    facturacionConceptoModalResumenNombreLabel.textContent = 'Concepto';
                    facturacionConceptoModalResumenNombreLabel.classList.remove('global-shortcut-item-edit-summary__airline-icon');
                    facturacionConceptoModalResumenNombreLabel.removeAttribute('aria-label');
                }
                if (facturacionConceptoModalResumenCodigo instanceof HTMLElement) {
                    facturacionConceptoModalResumenCodigo.textContent = '-';
                }
                if (facturacionConceptoModalResumenPrecio instanceof HTMLElement) {
                    facturacionConceptoModalResumenPrecio.textContent = 'Bs 0.00';
                }
                if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                    facturacionConceptoDescripcionBaseLabel.textContent = 'Descripcion base (no editable)';
                }
                if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                    facturacionConceptoDescripcion.classList.remove('is-hidden');
                }
                applyLockedDescriptionField(
                    facturacionConceptoDescripcionInput,
                    facturacionConceptoDescripcion,
                    facturacionConceptoDescripcionBase,
                    ''
                );

                facturacionConceptoModal.classList.remove('is-open');
                facturacionConceptoModal.setAttribute('aria-hidden', 'true');
            };

            const openFacturacionConceptoModal = () => {
                const selected = selectedFacturacionConceptoOption();
                if (!selected) {
                    renderFacturacionShortcutFeedback({
                        type: 'warning',
                        title: 'Selecciona un concepto',
                        message: 'Debes elegir un concepto facturable antes de continuar.',
                        detail: 'Luego podras definir cantidad, precio y descripcion en el siguiente paso.',
                        action: 'concepto_add',
                    });
                    return;
                }

                const basePrice = String(selected.dataset.precioBase || '').trim() || '0.00';
                const nombre = String(selected.dataset.conceptoNombre || selected.textContent || '').trim();
                const codigo = String(selected.dataset.conceptoCodigo || '').trim();
                const descripcionBase = String(selected.dataset.conceptoDescripcion || '').trim();
                const isAerolinea = codigo === 'SRVE-0';
                const isCasilla = codigo === 'SRVE-5';
                const isContratos = codigo === 'SRVE-7';
                const isEcaInternacional = codigo === 'SRVE-8';
                const isEmsInternacional = ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'].includes(codigo);
                const isEncomienda = codigo === 'SRVE-9';
                const isEstampillas = codigo === 'SRVE-6';
                const isTarjetaPostal = codigo === 'SRVE-1';
                const isCompact = isAerolinea || isCasilla || isContratos || isEcaInternacional || isEmsInternacional || isEncomienda || isEstampillas || isTarjetaPostal;

                if (facturacionConceptoModalResumen instanceof HTMLElement) {
                    facturacionConceptoModalResumen.classList.toggle('global-shortcut-item-edit-summary--airline', isCompact);
                }
                configureFacturacionConceptoLayout(isCompact);
                configureFacturacionConceptoCasillaFields(isCasilla);
                configureFacturacionEmsPackages(isEmsInternacional, 1, codigo, nombre);
                if (facturacionConceptoModalResumenNombreLabel instanceof HTMLElement) {
                    if (isAerolinea || isCasilla || isContratos || isEcaInternacional || isEmsInternacional || isEncomienda || isEstampillas || isTarjetaPostal) {
                        facturacionConceptoModalResumenNombreLabel.innerHTML = isAerolinea
                            ? '<i class="fas fa-plane" aria-hidden="true"></i>'
                            : (isCasilla
                                ? '<i class="fas fa-inbox" aria-hidden="true"></i>'
                                : (isContratos
                                    ? '<i class="fas fa-file-contract" aria-hidden="true"></i>'
                                    : (isEstampillas
                                        ? '<i class="fas fa-stamp" aria-hidden="true"></i>'
                                        : '<i class="fas fa-box" aria-hidden="true"></i>')));
                        facturacionConceptoModalResumenNombreLabel.classList.add('global-shortcut-item-edit-summary__airline-icon');
                        facturacionConceptoModalResumenNombreLabel.setAttribute(
                            'aria-label',
                            isAerolinea
                                ? 'Aerolínea'
                                : (isCasilla ? 'Casilla' : (isContratos ? 'Contratos' : (isEcaInternacional ? 'ECA Internacional' : nombre)))
                        );
                    } else {
                        facturacionConceptoModalResumenNombreLabel.textContent = 'Concepto';
                        facturacionConceptoModalResumenNombreLabel.classList.remove('global-shortcut-item-edit-summary__airline-icon');
                        facturacionConceptoModalResumenNombreLabel.removeAttribute('aria-label');
                    }
                }

                if (facturacionConceptoModalConceptId instanceof HTMLInputElement) {
                    facturacionConceptoModalConceptId.value = selected.value;
                }
                if (facturacionConceptoCantidad instanceof HTMLInputElement) {
                    facturacionConceptoCantidad.value = '1';
                    facturacionConceptoCantidad.readOnly = isCasilla || isContratos || isEcaInternacional;
                }
                if (facturacionConceptoPrecio instanceof HTMLInputElement) {
                    facturacionConceptoPrecio.value = basePrice;
                    facturacionConceptoPrecio.readOnly = isAerolinea;
                }
                applyLockedDescriptionField(
                    facturacionConceptoDescripcionInput,
                    facturacionConceptoDescripcion,
                    facturacionConceptoDescripcionBase,
                    descripcionBase
                );
                if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                    if (isCasilla) {
                        facturacionConceptoDescripcion.dataset.casillaServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio Casilla';
                        delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                        delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.encomiendaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.estampillasServiceBase;
                        delete facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase;
                        if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                            facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                        }
                        syncFacturacionConceptoCasillaBase();
                    } else if (isAerolinea) {
                        delete facturacionConceptoDescripcion.dataset.casillaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                        delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.encomiendaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.estampillasServiceBase;
                        delete facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase;
                        if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                            facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                        }
                        if (facturacionConceptoDescripcionBase instanceof HTMLElement) {
                            facturacionConceptoDescripcionBase.textContent = descripcionBase;
                        }
                        facturacionConceptoDescripcion.classList.add('is-hidden');
                    } else if (isEmsInternacional) {
                        delete facturacionConceptoDescripcion.dataset.casillaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                        delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.encomiendaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.estampillasServiceBase;
                        delete facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase;
                        if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                            facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                        }
                        if (facturacionConceptoDescripcionBase instanceof HTMLElement) {
                            facturacionConceptoDescripcionBase.textContent = descripcionBase;
                        }
                        facturacionConceptoDescripcion.classList.add('is-hidden');
                    } else {
                        delete facturacionConceptoDescripcion.dataset.casillaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.encomiendaServiceBase;
                        delete facturacionConceptoDescripcion.dataset.estampillasServiceBase;
                        delete facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase;
                        if (isContratos) {
                            facturacionConceptoDescripcion.dataset.contratosServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio Contratos';
                            delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                            if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                                facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                            }
                            syncFacturacionConceptoContratosPreview();
                        } else if (isEncomienda) {
                            delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                            delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                            facturacionConceptoDescripcion.dataset.encomiendaServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio Encomienda';
                            if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                                facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                            }
                            syncFacturacionConceptoEcaPreview();
                        } else if (isEstampillas) {
                            delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                            delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                            facturacionConceptoDescripcion.dataset.estampillasServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio Venta de Estampillas';
                            if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                                facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                            }
                            syncFacturacionConceptoEcaPreview();
                        } else if (isTarjetaPostal) {
                            delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                            delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                            facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio Venta de Tarjeta Postal';
                            if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                                facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                            }
                            syncFacturacionConceptoEcaPreview();
                        } else if (isEcaInternacional) {
                            delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                            facturacionConceptoDescripcion.dataset.ecaServiceBase = facturacionConceptoDescripcion.dataset.lockedPart || 'Servicio ECA Internacional';
                            if (facturacionConceptoDescripcionBaseLabel instanceof HTMLElement) {
                                facturacionConceptoDescripcionBaseLabel.textContent = 'Vista previa de la descripcion';
                            }
                            syncFacturacionConceptoEcaPreview();
                        } else {
                            delete facturacionConceptoDescripcion.dataset.contratosServiceBase;
                            delete facturacionConceptoDescripcion.dataset.ecaServiceBase;
                        }
                    }
                    facturacionConceptoDescripcion.readOnly = isAerolinea;
                    facturacionConceptoDescripcion.required = !(isAerolinea || isEmsInternacional);
                    facturacionConceptoDescripcion.placeholder = descripcionBase !== ''
                        ? (isCasilla
                            ? 'Describa el tiempo del pago de la casilla.'
                            : (isContratos
                                ? 'Describa el tiempo (mes/meses) de pago del servicio de contratos.'
                                : 'Edita el texto que va despues del guion.'))
                        : 'Escribe el detalle que identificara este cobro dentro del carrito';
                    prepareFacturacionDescriptionForReplacement(facturacionConceptoDescripcion);
                }
                if (facturacionConceptoModalResumenNombre instanceof HTMLElement) {
                    facturacionConceptoModalResumenNombre.textContent = nombre || '-';
                }
                if (facturacionConceptoModalResumenCodigo instanceof HTMLElement) {
                    facturacionConceptoModalResumenCodigo.textContent = codigo || '-';
                }
                if (facturacionConceptoModalResumenPrecio instanceof HTMLElement) {
                    facturacionConceptoModalResumenPrecio.textContent = 'Bs ' + window.BolivianNumber.format(basePrice || 0, 2);
                }
                if (facturacionConceptoModal instanceof HTMLElement) {
                    facturacionConceptoModal.classList.add('is-open');
                    facturacionConceptoModal.setAttribute('aria-hidden', 'false');
                }
                if (facturacionConceptoCantidad instanceof HTMLInputElement) {
                    window.setTimeout(() => {
                        facturacionConceptoCantidad.focus();
                        facturacionConceptoCantidad.select();
                    }, 40);
                }
            };

            const submitFacturacionScanForm = async (form, options = {}) => {
                if (!(form instanceof HTMLFormElement)) {
                    return;
                }

                refreshFacturacionActionElements();

                const scanInput = form.querySelector('#facturacionScanCode');
                const scanPanel = form.closest('.global-shortcut-scan-panel');

                if (isFacturacionSubmitting) {
                    return;
                }

                setFacturacionSubmittingState(form, true);

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                if (!options.preserveSelection) {
                    clearFacturacionScanSelection();
                }
                const formData = new FormData(form);
                if (options.confirmDuplicate) {
                    formData.set('confirmar_reagregar', '1');
                } else {
                    formData.delete('confirmar_reagregar');
                }
                const scanSubmitButton = form.querySelector('button[type="submit"]');
                if (scanSubmitButton instanceof HTMLButtonElement) {
                    scanSubmitButton.dataset.originalText = scanSubmitButton.dataset.originalText || scanSubmitButton.textContent.trim();
                    scanSubmitButton.disabled = true;
                    scanSubmitButton.textContent = 'Agregando...';
                }
                if (scanInput instanceof HTMLInputElement) {
                    scanInput.disabled = true;
                }

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: formData,
                        credentials: 'include',
                    });
                    const data = await response.json().catch(() => null);
                    if (!response.ok || !data || data.ok === false) {
                        if (response.status === 409 && data && data.requires_selection) {
                            openFacturacionScanSelectionModal(data);
                            return;
                        }
                        if (response.status === 409 && data && data.requires_confirmation) {
                            facturacionPaidSolicitudRetry = { type: 'scan', form };
                            openFacturacionPaidSolicitudModal(data);
                            return;
                        }

                        const message = data && data.feedback && data.feedback.detail
                            ? data.feedback.detail
                            : 'No se pudo agregar el paquete al carrito.';
                        throw new Error(message);
                    }

                    if (data.feedback) {
                        renderFacturacionShortcutFeedback(data.feedback);
                        renderFacturacionResultModal(data.feedback);
                    }

                    if (data.cart) {
                        applyFacturacionCartPayloadToUi(data.cart);
                    }

                    const syncOk = await syncFacturacionShortcutAfterMutation();
                    if (!syncOk) {
                        window.location.reload();
                        return;
                    }
                    facturacionDraftAutosaveEnabled = true;
                    if (typeof setAutosaveState === 'function') {
                        setAutosaveState('is-saved', 'Cambios guardados. Ya puedes seguir agregando o emitir.');
                    }

                    clearFacturacionScanSelection();
                    form.reset();
                    if (scanPanel instanceof HTMLDetailsElement) {
                        scanPanel.open = true;
                    }
                    if (scanInput instanceof HTMLInputElement) {
                        window.setTimeout(() => {
                            scanInput.focus();
                            scanInput.select();
                        }, 50);
                    }
                } catch (error) {
                    renderFacturacionShortcutFeedback({
                        type: 'warning',
                        title: 'No se pudo agregar el codigo',
                        message: 'El escaneo no pudo agregarse al carrito de Facturacion.',
                        detail: error instanceof Error ? error.message : 'Ocurrio un error inesperado.',
                        action: 'scan_add',
                    });
                } finally {
                    setFacturacionSubmittingState(null, false);
                    if (scanSubmitButton instanceof HTMLButtonElement) {
                        scanSubmitButton.disabled = false;
                        scanSubmitButton.textContent = scanSubmitButton.dataset.originalText || 'Agregar';
                    }
                    if (scanInput instanceof HTMLInputElement) {
                        scanInput.disabled = false;
                    }
                }
            };

            const bindFacturacionScanForm = () => {
                refreshFacturacionActionElements();
                if (!(facturacionScanForm instanceof HTMLFormElement) || facturacionScanForm.dataset.facturacionBound === 'true') {
                    return;
                }

                facturacionScanForm.dataset.facturacionBound = 'true';
                facturacionScanForm.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    await submitFacturacionScanForm(event.currentTarget);
                });
            };

            const bindFacturacionConceptoForm = () => {
                refreshFacturacionActionElements();
                if (!(facturacionConceptoForm instanceof HTMLFormElement) || facturacionConceptoForm.dataset.facturacionBound === 'true') {
                    return;
                }

                facturacionConceptoForm.dataset.facturacionBound = 'true';

                if (facturacionConceptoSelect instanceof HTMLSelectElement && facturacionConceptoSelect.dataset.facturacionBound !== 'true') {
                    facturacionConceptoSelect.dataset.facturacionBound = 'true';
                    facturacionConceptoSelect.addEventListener('change', function () {
                        if (facturacionConceptoOpenModalButton instanceof HTMLButtonElement) {
                            facturacionConceptoOpenModalButton.disabled = !selectedFacturacionConceptoOption();
                        }
                    });
                }

                if (facturacionConceptoCantidad instanceof HTMLInputElement && facturacionConceptoCantidad.dataset.facturacionBound !== 'true') {
                    facturacionConceptoCantidad.dataset.facturacionBound = 'true';
                    facturacionConceptoCantidad.addEventListener('input', function () {
                        const numericValue = Number.parseInt(facturacionConceptoCantidad.value || '1', 10);
                        if (!Number.isFinite(numericValue) || numericValue < 1) {
                            return;
                        }

                        if (numericValue > 999) {
                            facturacionConceptoCantidad.value = '999';
                        }

                        const selected = selectedFacturacionConceptoOption();
                        const serviceCode = String(selected?.dataset.conceptoCodigo || '').trim();
                        if (['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'].includes(serviceCode)) {
                            configureFacturacionEmsPackages(
                                true,
                                facturacionConceptoCantidad.value,
                                serviceCode,
                                String(selected?.dataset.conceptoNombre || selected?.textContent || '').trim()
                            );
                        }
                    });
                }

                if (facturacionEmsPackagesList instanceof HTMLElement && facturacionEmsPackagesList.dataset.facturacionBound !== 'true') {
                    facturacionEmsPackagesList.dataset.facturacionBound = 'true';
                    facturacionEmsPackagesList.addEventListener('input', () => {
                        updateFacturacionEmsRegistrationSummary();
                        validateFacturacionInternationalPackageCodes();
                    });
                }

                if (facturacionConceptoPrecio instanceof HTMLInputElement && facturacionConceptoPrecio.dataset.facturacionBound !== 'true') {
                    facturacionConceptoPrecio.dataset.facturacionBound = 'true';
                    preventNumberInputWheelChange(facturacionConceptoPrecio);
                    facturacionConceptoPrecio.addEventListener('input', function () {
                        const numericValue = Number.parseFloat(facturacionConceptoPrecio.value || '0');
                        if (!Number.isFinite(numericValue)) {
                            return;
                        }

                        if (numericValue < 0) {
                            facturacionConceptoPrecio.value = '0.00';
                        }
                    });
                }

                if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement && facturacionConceptoDescripcion.dataset.facturacionBound !== 'true') {
                    facturacionConceptoDescripcion.dataset.facturacionBound = 'true';
                    facturacionConceptoDescripcion.addEventListener('input', function () {
                        if (facturacionConceptoDescripcion.dataset.casillaServiceBase) {
                            syncFacturacionConceptoCasillaBase();
                            return;
                        }
                        if (facturacionConceptoDescripcion.dataset.contratosServiceBase) {
                            syncFacturacionConceptoContratosPreview();
                            return;
                        }
                        if (facturacionConceptoDescripcion.dataset.ecaServiceBase) {
                            syncFacturacionConceptoEcaPreview();
                            return;
                        }
                        if (facturacionConceptoDescripcion.dataset.encomiendaServiceBase) {
                            syncFacturacionConceptoEcaPreview();
                            return;
                        }
                        if (facturacionConceptoDescripcion.dataset.estampillasServiceBase) {
                            syncFacturacionConceptoEcaPreview();
                            return;
                        }
                        if (facturacionConceptoDescripcion.dataset.tarjetaPostalServiceBase) {
                            syncFacturacionConceptoEcaPreview();
                            return;
                        }

                        syncLockedDescriptionField(facturacionConceptoDescripcionInput, facturacionConceptoDescripcion);
                    });
                }

                if (facturacionConceptoOpenModalButton instanceof HTMLButtonElement) {
                    facturacionConceptoOpenModalButton.disabled = !selectedFacturacionConceptoOption() || facturacionConceptoOpenModalButton.disabled;
                    facturacionConceptoOpenModalButton.addEventListener('click', function () {
                        openFacturacionConceptoModal();
                    });
                }

                if (!(facturacionConceptoModalForm instanceof HTMLFormElement) || facturacionConceptoModalForm.dataset.facturacionBound === 'true') {
                    return;
                }

                facturacionConceptoModalForm.dataset.facturacionBound = 'true';
                if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                    facturacionConceptoDescripcion.addEventListener('input', () => {
                        facturacionConceptoDescripcion.setCustomValidity('');
                    });
                }
                if (facturacionConceptoCasillaTamano instanceof HTMLSelectElement) {
                    facturacionConceptoCasillaTamano.addEventListener('change', syncFacturacionConceptoCasillaBase);
                }
                if (facturacionConceptoCasillaNumero instanceof HTMLInputElement) {
                    facturacionConceptoCasillaNumero.addEventListener('input', syncFacturacionConceptoCasillaBase);
                }
                facturacionConceptoModalForm.addEventListener('submit', async function (event) {
                    event.preventDefault();

                    if (isFacturacionSubmitting) {
                        return;
                    }

                    if (!(facturacionConceptoCantidad instanceof HTMLInputElement)) {
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'Cantidad no disponible',
                            message: 'No se encontro el campo de cantidad para este cobro.',
                            detail: 'Actualiza la interfaz e intentalo nuevamente.',
                            action: 'concepto_add',
                        });
                        return;
                    }

                    if (!(facturacionConceptoModalConceptId instanceof HTMLInputElement) || !facturacionConceptoModalConceptId.value) {
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'Concepto no disponible',
                            message: 'No encontramos el concepto que querias agregar.',
                            detail: 'Vuelve a seleccionarlo y abre de nuevo el modal.',
                            action: 'concepto_add',
                        });
                        return;
                    }

                    if (!(facturacionConceptoPrecio instanceof HTMLInputElement)) {
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'Precio no disponible',
                            message: 'No se encontro el campo de precio para este cobro.',
                            detail: 'Actualiza la interfaz e intentalo nuevamente.',
                            action: 'concepto_add',
                        });
                        return;
                    }

                    const cantidadTexto = facturacionConceptoCantidad.value.trim();
                    if (cantidadTexto === '') {
                        showFacturacionConceptoValidation('Cantidad requerida', 'Debes indicar una cantidad mayor o igual a 1.');
                        facturacionConceptoCantidad.focus();
                        return;
                    }

                    const cantidadSolicitada = Number.parseInt(cantidadTexto, 10);
                    if (!Number.isFinite(cantidadSolicitada) || cantidadSolicitada < 1) {
                        showFacturacionConceptoValidation('Cantidad invalida', 'Debes indicar una cantidad mayor o igual a 1.');
                        facturacionConceptoCantidad.focus();
                        facturacionConceptoCantidad.select();
                        return;
                    }

                    const selectedConcepto = selectedFacturacionConceptoOption();
                    const isEmsInternacional = ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'].includes(
                        String(selectedConcepto?.dataset.conceptoCodigo || '').trim()
                    );
                    const precioTexto = facturacionConceptoPrecio.value.trim();
                    let precioSolicitado = 0;

                    if (!isEmsInternacional) {
                        if (precioTexto === '') {
                            showFacturacionConceptoValidation('Precio requerido', 'Debes indicar un precio mayor que 0.');
                            facturacionConceptoPrecio.focus();
                            return;
                        }

                        precioSolicitado = Number.parseFloat(precioTexto);
                        if (!Number.isFinite(precioSolicitado) || precioSolicitado <= 0) {
                            showFacturacionConceptoValidation('Precio invalido', 'Debes indicar un precio mayor que 0.');
                            facturacionConceptoPrecio.focus();
                            facturacionConceptoPrecio.select();
                            return;
                        }
                    } else {
                        const packageCards = Array.from(facturacionEmsPackagesList?.querySelectorAll('.facturacion-ems-package-card') || []);
                        if (packageCards.length !== cantidadSolicitada) {
                            showFacturacionConceptoValidation('Paquetes incompletos', 'Registra un codigo, peso y precio para cada paquete.');
                            return;
                        }

                        const seenPackageCodes = new Set();

                        for (const [index, card] of packageCards.entries()) {
                            const codeInput = card.querySelector('input[name$="[codigo]"]');
                            const weightInput = card.querySelector('input[name$="[peso]"]');
                            const priceInput = card.querySelector('input[name$="[precio]"]');
                            const codeValue = String(codeInput?.value || '').trim();
                            const normalizedCode = codeValue.toUpperCase();
                            const weightValue = Number.parseFloat(String(weightInput?.value || '').replace(',', '.'));
                            const priceValue = Number.parseFloat(String(priceInput?.value || '').replace(',', '.'));

                            if (codeValue === '') {
                                showFacturacionConceptoValidation('Codigo requerido', 'Escribe el codigo del paquete ' + (index + 1) + '.');
                                codeInput?.focus();
                                return;
                            }

                            if (seenPackageCodes.has(normalizedCode)) {
                                showFacturacionConceptoValidation('Codigo repetido', 'El codigo del paquete ' + (index + 1) + ' ya fue usado en este registro.');
                                codeInput?.focus();
                                codeInput?.select?.();
                                return;
                            }
                            seenPackageCodes.add(normalizedCode);

                            if (!Number.isFinite(weightValue) || weightValue <= 0) {
                                showFacturacionConceptoValidation('Peso requerido', 'Ingresa un peso mayor que 0 en el paquete ' + (index + 1) + '.');
                                weightInput?.focus();
                                weightInput?.select?.();
                                return;
                            }

                            if (!Number.isFinite(priceValue) || priceValue <= 0) {
                                showFacturacionConceptoValidation('Precio requerido', 'Ingresa un precio mayor que 0 en el paquete ' + (index + 1) + '.');
                                priceInput?.focus();
                                priceInput?.select?.();
                                return;
                            }
                        }
                    }

                    const detalleServicio = facturacionConceptoDescripcion instanceof HTMLTextAreaElement
                        ? facturacionConceptoDescripcion.value.trim()
                        : '';
                    if (!isEmsInternacional && detalleServicio === '') {
                        facturacionConceptoDescripcion?.setCustomValidity('Debes escribir la descripcion del cobro antes de agregarlo al carrito.');
                        facturacionConceptoDescripcion?.reportValidity();
                        return;
                    }

                    setFacturacionSubmittingState(facturacionConceptoModalForm, true);

                    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                    const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                    facturacionConceptoCantidad.value = String(Math.min(999, Math.max(1, cantidadSolicitada)));
                    facturacionConceptoPrecio.value = Number(Math.max(0, precioSolicitado)).toFixed(2);
                    syncLockedDescriptionField(
                        facturacionConceptoDescripcionInput,
                        facturacionConceptoDescripcion
                    );
                    const formData = new FormData(facturacionConceptoModalForm);
                    const confirmDuplicateCode = facturacionConceptoModalForm.dataset.confirmarReagregarCodigo || '';
                    if (confirmDuplicateCode !== '') {
                        formData.set('confirmar_reagregar_codigo', confirmDuplicateCode);
                    } else {
                        formData.delete('confirmar_reagregar_codigo');
                    }
                    facturacionConceptoModalForm.dataset.confirmarReagregarCodigo = '';
                    if (facturacionConceptoModalSubmit instanceof HTMLButtonElement) {
                        facturacionConceptoModalSubmit.dataset.originalText = facturacionConceptoModalSubmit.dataset.originalText || facturacionConceptoModalSubmit.textContent.trim();
                        facturacionConceptoModalSubmit.disabled = true;
                        facturacionConceptoModalSubmit.textContent = 'Agregando...';
                    }
                    facturacionConceptoSelect.disabled = true;
                    facturacionConceptoCantidad.disabled = true;
                    facturacionConceptoPrecio.disabled = true;
                    if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                        facturacionConceptoDescripcion.disabled = true;
                    }

                    try {
                        const response = await fetch(facturacionConceptoModalForm.action, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: formData,
                            credentials: 'include',
                        });

                        const responseText = await response.text();
                        let data = null;

                        try {
                            data = responseText ? JSON.parse(responseText) : null;
                        } catch (parseError) {
                            data = null;
                        }

                        if (!response.ok || !data || data.ok === false) {
                            if (response.status === 409 && data && data.requires_confirmation) {
                                facturacionConceptoModalForm.dataset.confirmarReagregarCodigo = String(data.item_codigo || '');
                                facturacionPaidSolicitudRetry = { type: 'concepto', form: facturacionConceptoModalForm };
                                openFacturacionPaidSolicitudModal(data);
                                return;
                            }

                            const rawSnippet = String(responseText || '')
                                .replace(/<[^>]+>/g, ' ')
                                .replace(/\s+/g, ' ')
                                .trim()
                                .slice(0, 220);
                            const message = data && data.feedback && data.feedback.detail
                                ? data.feedback.detail
                                : (rawSnippet || 'No se pudo agregar el cobro al carrito.');
                            throw new Error(message);
                        }

                        if (data.feedback) {
                            renderFacturacionShortcutFeedback(data.feedback);
                            renderFacturacionResultModal(data.feedback);
                        }

                        if (data.cart) {
                            applyFacturacionCartPayloadToUi(data.cart);
                        }

                        await syncFacturacionShortcutAfterMutation();
                        facturacionDraftAutosaveEnabled = true;
                        if (typeof setAutosaveState === 'function') {
                            setAutosaveState('is-saved', 'Cobro agregado. El precio queda registrado para este cobro.');
                        }

                        closeFacturacionConceptoModal();
                    } catch (error) {
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'No se pudo agregar el cobro',
                            message: 'El concepto facturable no pudo agregarse al carrito.',
                            detail: error instanceof Error ? error.message : 'Ocurrio un error inesperado.',
                            action: 'concepto_add',
                        });
                    } finally {
                        setFacturacionSubmittingState(null, false);
                        if (facturacionConceptoModalSubmit instanceof HTMLButtonElement) {
                            facturacionConceptoModalSubmit.disabled = false;
                            facturacionConceptoModalSubmit.textContent = facturacionConceptoModalSubmit.dataset.originalText || 'Agregar cobro al carrito';
                        }
                        if (facturacionConceptoSelect instanceof HTMLSelectElement) {
                            facturacionConceptoSelect.disabled = false;
                        }
                        if (facturacionConceptoCantidad instanceof HTMLInputElement) {
                            facturacionConceptoCantidad.disabled = false;
                        }
                        if (facturacionConceptoPrecio instanceof HTMLInputElement) {
                            facturacionConceptoPrecio.disabled = false;
                        }
                        if (facturacionConceptoDescripcion instanceof HTMLTextAreaElement) {
                            facturacionConceptoDescripcion.disabled = false;
                        }
                    }
                });
            };

            const syncFacturacionShortcutSectionsFromDocument = (sourceDoc) => {
                if (!(sourceDoc instanceof Document)) {
                    return;
                }

                // Preserve the live billing inputs, but always rebind the form to the server's active draft.
                const currentBillingCartId = facturacionBillingInlineForm?.querySelector('input[name="cart_id"]');
                const incomingBillingCartId = sourceDoc.querySelector('#facturacionBillingInlineForm input[name="cart_id"]');
                if (currentBillingCartId instanceof HTMLInputElement && incomingBillingCartId instanceof HTMLInputElement) {
                    currentBillingCartId.value = incomingBillingCartId.value;
                }

                const replaceSection = (selector) => {
                    const current = document.querySelector(selector);
                    const incoming = sourceDoc.querySelector(selector);

                    if (current instanceof HTMLElement && incoming instanceof HTMLElement) {
                        current.replaceWith(incoming.cloneNode(true));
                    }
                };

                replaceSection('.global-shortcut-cart-summary');
                replaceSection('.global-shortcut-cart-block');
                replaceSection('.global-shortcut-scan-panel--entry');
                replaceSection('.global-shortcut-footer-action');
                replaceSection('.global-shortcut-edit-hint');
                replaceSection('.global-shortcut-issue-box');

                const currentBadge = openFacturacionShortcutBtn
                    ? openFacturacionShortcutBtn.querySelector('.global-facturacion-fab__badge')
                    : null;
                const incomingBadge = sourceDoc.querySelector('#openFacturacionShortcut .global-facturacion-fab__badge');

                if (currentBadge instanceof HTMLElement) {
                    currentBadge.remove();
                }

                if (incomingBadge instanceof HTMLElement && openFacturacionShortcutBtn instanceof HTMLElement) {
                    openFacturacionShortcutBtn.appendChild(incomingBadge.cloneNode(true));
                }

                bindFacturacionConfirmForms();
                bindFacturacionItemEditButtons();
                bindFacturacionScanForm();
                bindFacturacionConceptoForm();
            };

            const fetchAndSyncFacturacionShortcutSections = async () => {
                const response = await fetch(@json(route('facturacion.shortcut', absolute: false)), {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    credentials: 'include',
                });

                if (!response.ok) {
                    throw new Error('No se pudo sincronizar el carrito actual.');
                }

                const html = await response.text();
                const parser = new DOMParser();
                const sourceDoc = parser.parseFromString(html, 'text/html');
                syncFacturacionShortcutSectionsFromDocument(sourceDoc);
            };

            const syncFacturacionShortcutAfterMutation = async () => {
                try {
                    await fetchAndSyncFacturacionShortcutSections();
                    return true;
                } catch (error) {
                    window.setTimeout(() => {
                        window.location.reload();
                    }, 120);

                    return false;
                }
            };

            window.syncFacturacionShortcutSections = async () => {
                await fetchAndSyncFacturacionShortcutSections();
            };

            const facturacionDestroyItemRouteTemplate = @json(route('facturacion.cart.items.destroy', ['itemId' => '__ITEM__']));
            const facturacionClearCartRoute = @json(route('facturacion.cart.clear'));

            const escapeFacturacionHtml = (value) => {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            };

            const formatFacturacionMoney = (value) => {
                return 'Bs ' + window.BolivianNumber.format(value || 0, 2);
            };

            const buildFacturacionDeleteFormHtml = (itemId, quantityValue = 1) => {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const action = String(facturacionDestroyItemRouteTemplate).replace('__ITEM__', String(itemId || '0'));

                return `
                    <form
                        method="POST"
                        action="${escapeFacturacionHtml(action)}"
                        class="global-shortcut-confirm-form"
                        data-confirm-title="Quitar item"
                        data-confirm-message="Este item se quitara del borrador de Facturacion. No afectara ninguna factura final."
                        data-confirm-note="Si fue un error, luego puedes volver a agregarlo desde la operacion correspondiente."
                        data-confirm-cta="Si, quitar"
                        data-remove-item-quantity="${escapeFacturacionHtml(quantityValue)}"
                    >
                        <input type="hidden" name="_token" value="${escapeFacturacionHtml(csrfToken)}">
                        <input type="hidden" name="_method" value="DELETE">
                        <input type="hidden" name="cantidad" value="1">
                        <input type="hidden" name="current_quantity" value="${escapeFacturacionHtml(quantityValue)}">
                        <button type="submit" class="global-shortcut-link-btn global-shortcut-link-btn--danger">Quitar</button>
                    </form>
                `;
            };

            const buildFacturacionEditButtonHtml = (item) => {
                const resumen = item && typeof item.resumen_origen === 'object' && item.resumen_origen ? item.resumen_origen : {};
                const quantityValue = Math.max(1, Number((item && item.cantidad) || 1));
                const baseAmountRaw = Number((item && item.monto_base) ?? (item && item.precio) ?? 0);
                const extrasAmountRaw = Number((item && item.monto_extras) ?? 0);
                const totalAmountRaw = Number((item && item.total_linea) ?? 0);
                const derivedBaseAmount = quantityValue > 0
                    ? ((totalAmountRaw / quantityValue) - extrasAmountRaw)
                    : 0;
                const resolvedBaseAmount = baseAmountRaw > 0
                    ? baseAmountRaw
                    : (derivedBaseAmount > 0 ? derivedBaseAmount : totalAmountRaw);
                const priceValue = Number(resolvedBaseAmount || 0).toFixed(2);

                return `
                    <button
                        type="button"
                        class="global-shortcut-link-btn"
                        data-edit-facturacion-item="true"
                        data-item-id="${escapeFacturacionHtml(item && item.id ? item.id : '')}"
                        data-item-codigo="${escapeFacturacionHtml(item && item.codigo ? item.codigo : '')}"
                        data-item-titulo="${escapeFacturacionHtml(item && item.titulo ? item.titulo : '')}"
                        data-item-servicio="${escapeFacturacionHtml(item && item.nombre_servicio ? item.nombre_servicio : '')}"
                        data-item-destinatario="${escapeFacturacionHtml(item && item.nombre_destinatario ? item.nombre_destinatario : '')}"
                        data-item-contenido="${escapeFacturacionHtml(resumen.contenido || '')}"
                        data-item-direccion="${escapeFacturacionHtml(resumen.direccion || '')}"
                        data-item-ciudad="${escapeFacturacionHtml(resumen.ciudad || '')}"
                        data-item-peso="${escapeFacturacionHtml(resumen.peso || '')}"
                        data-item-codigo-paquete="${escapeFacturacionHtml(resumen.codigo_paquete || '')}"
                        data-item-codigo-servicio="${escapeFacturacionHtml(resumen.codigo_servicio || '')}"
                        data-item-precio="${escapeFacturacionHtml(priceValue)}"
                        data-item-cantidad="${escapeFacturacionHtml(quantityValue)}"
                        data-item-actividad-economica="${escapeFacturacionHtml(resumen.actividad_economica || '')}"
                        data-item-codigo-sin="${escapeFacturacionHtml(resumen.codigo_sin || '')}"
                        data-item-codigo-producto="${escapeFacturacionHtml(resumen.codigo_producto || '')}"
                        data-item-descripcion-servicio="${escapeFacturacionHtml(resumen.descripcion_servicio || '')}"
                        data-item-unidad-medida="${escapeFacturacionHtml(resumen.unidad_medida || '')}"
                    >
                        Editar
                    </button>
                `;
            };

            const renderFacturacionCartItemHtml = (item) => {
                const extras = Array.isArray(item && item.servicios_extra) ? item.servicios_extra : [];
                const visibleExtras = extras.filter((extra) => Number((extra && extra.amount) || 0) > 0);
                const quantity = Math.max(1, Number((item && item.cantidad) || 1));
                const recipientHtml = item && item.nombre_destinatario
                    ? `<div class="global-shortcut-cart-item__recipient">Destinatario: ${escapeFacturacionHtml(item.nombre_destinatario)}</div>`
                    : '';
                const extrasHtml = visibleExtras.length > 0
                    ? `<div class="global-shortcut-cart-item__extras">${visibleExtras.map((extra) => `
                        <span class="global-shortcut-chip">${escapeFacturacionHtml((extra && extra.name) || 'Extra')} | ${formatFacturacionMoney((extra && extra.amount) || 0)}</span>
                    `).join('')}</div>`
                    : '';
                const quantityBadgeHtml = quantity > 1
                    ? `<span class="global-shortcut-cart-item__quantity">x${quantity}</span>`
                    : '';
                const quantityNoteHtml = quantity > 1
                    ? `<div class="global-shortcut-cart-item__quantity-note">Cantidad en carrito: x${quantity}</div>`
                    : '';

                return `
                    <article class="global-shortcut-cart-item">
                        <div class="global-shortcut-cart-item__top">
                            <strong>${escapeFacturacionHtml((item && item.titulo) || 'Item de facturacion')}</strong>
                            ${quantityBadgeHtml}
                            <span class="global-shortcut-cart-item__amount">${formatFacturacionMoney((item && item.total_linea) || 0)}</span>
                        </div>
                        <div class="global-shortcut-cart-item__meta">
                            <span>${escapeFacturacionHtml((item && item.codigo) || 'Sin codigo')}</span>
                            <span>${escapeFacturacionHtml((item && item.nombre_servicio) || 'Servicio no identificado')}</span>
                        </div>
                        ${quantityNoteHtml}
                        ${recipientHtml}
                        ${extrasHtml}
                        <div class="global-shortcut-cart-item__actions">
                            ${buildFacturacionEditButtonHtml(item)}
                            ${buildFacturacionDeleteFormHtml(item && item.id ? item.id : 0, quantity)}
                        </div>
                    </article>
                `;
            };

            const applyFacturacionCartPayloadToUi = (cartData) => {
                if (!cartData || typeof cartData !== 'object' || !(facturacionShortcutModal instanceof HTMLElement)) {
                    return;
                }

                const billingCartIdField = facturacionBillingInlineForm?.querySelector('input[name="cart_id"]');
                if (billingCartIdField instanceof HTMLInputElement && cartData.id !== undefined && cartData.id !== null) {
                    const cartId = Number(cartData.id);
                    billingCartIdField.value = Number.isFinite(cartId) && cartId > 0 ? String(cartId) : '';
                }

                const items = Array.isArray(cartData.items) ? cartData.items.slice() : [];
                const orderedItems = items.sort((left, right) => Number((right && right.id) || 0) - Number((left && left.id) || 0));
                const quantityCount = orderedItems.reduce((sum, item) => sum + Math.max(1, Number((item && item.cantidad) || 1)), 0);

                facturacionShortcutModal.querySelectorAll('.global-shortcut-cart-summary__metric strong').forEach((metric, index) => {
                    if (!(metric instanceof HTMLElement)) {
                        return;
                    }

                    metric.textContent = index === 0
                        ? String(Number(cartData.cantidad_items || quantityCount || orderedItems.length || 0))
                        : formatFacturacionMoney(cartData.total || 0);
                });

                const cartBlock = facturacionShortcutModal.querySelector('.global-shortcut-cart-block');
                if (!(cartBlock instanceof HTMLElement)) {
                    return;
                }

                cartBlock.querySelector('.global-shortcut-cart-list')?.remove();
                cartBlock.querySelector('.global-shortcut-cart-empty')?.remove();

                const actionsWrap = cartBlock.querySelector('.global-shortcut-cart-block__actions');
                if (actionsWrap instanceof HTMLElement) {
                    actionsWrap.innerHTML = orderedItems.length > 0 ? `
                        <form
                            method="POST"
                            action="${escapeFacturacionHtml(facturacionClearCartRoute)}"
                            class="global-shortcut-confirm-form"
                            data-confirm-title="Vaciar carrito"
                            data-confirm-message="Se eliminaran todos los items del borrador de Facturacion. Puedes volver a agregarlos despues si hace falta."
                            data-confirm-note="Se conservaran intactos los registros operativos. Solo se limpiara el borrador actual del carrito."
                            data-confirm-cta="Si, vaciar"
                        >
                            <input type="hidden" name="_token" value="${escapeFacturacionHtml(document.querySelector('meta[name="csrf-token"]')?.content || '')}">
                            <button type="submit" class="global-shortcut-link-btn">Vaciar carrito</button>
                        </form>
                    ` : '';
                }

                if (orderedItems.length === 0) {
                    const emptyState = document.createElement('div');
                    emptyState.className = 'global-shortcut-cart-empty';
                    emptyState.innerHTML = `
                        <div class="global-shortcut-cart-empty__icon" aria-hidden="true">
                            <i class="fas fa-shopping-basket"></i>
                        </div>
                        <strong>Borrador sin items</strong>
                        <p>Este borrador sigue activo aunque ya no tenga items. Puedes eliminarlo si ya no lo necesitas.</p>
                    `;
                    cartBlock.appendChild(emptyState);
                } else {
                    const list = document.createElement('div');
                    list.className = 'global-shortcut-cart-list';
                    list.innerHTML = orderedItems.map((item) => renderFacturacionCartItemHtml(item)).join('');
                    cartBlock.appendChild(list);
                }

                bindFacturacionConfirmForms();
                bindFacturacionItemEditButtons();
            };

            const submitFacturacionCartMutationForm = async (form) => {
                if (!(form instanceof HTMLFormElement)) {
                    return false;
                }

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: new FormData(form),
                    credentials: 'include',
                });

                const data = await response.json().catch(() => null);
                if (!response.ok || !data || data.ok === false) {
                    const message = data && data.feedback && data.feedback.detail
                        ? data.feedback.detail
                        : 'No se pudo actualizar el carrito.';
                    throw new Error(message);
                }

                if (data.feedback) {
                    renderFacturacionShortcutFeedback(data.feedback);
                }

                await syncFacturacionShortcutAfterMutation();

                const hasBadge = openFacturacionShortcutBtn
                    && openFacturacionShortcutBtn.querySelector('.global-facturacion-fab__badge');
                facturacionDraftAutosaveEnabled = !!hasBadge;
                if (typeof setAutosaveState === 'function') {
                    setAutosaveState(
                        'is-saved',
                        facturacionDraftAutosaveEnabled
                            ? 'Cambios guardados. Ya puedes seguir agregando o emitir.'
                            : 'Sin borrador activo. Agrega un item para iniciar una nueva facturacion.'
                    );
                }

                return true;
            };

            const renderFacturacionShortcutFeedback = (feedback) => {
                if (!feedback || typeof feedback !== 'object') {
                    return;
                }

                const modalBody = facturacionShortcutModal.querySelector('.global-shortcut-modal__body');
                if (!(modalBody instanceof HTMLElement)) {
                    return;
                }

                if (facturacionFeedbackAlert instanceof HTMLElement) {
                    facturacionFeedbackAlert.remove();
                }

                const alertBox = document.createElement('div');
                alertBox.className = 'global-shortcut-feedback global-shortcut-feedback--' + String(feedback.type || 'info');
                alertBox.id = 'facturacionFeedbackAlert';
                alertBox.innerHTML = `
                    <button type="button" class="global-shortcut-feedback__close" aria-label="Cerrar aviso">
                        <i class="fas fa-times"></i>
                    </button>
                    <div class="global-shortcut-feedback__icon">
                        <i class="fas ${String(feedback.type || '') === 'success' ? 'fa-check-circle' : String(feedback.type || '') === 'warning' ? 'fa-exclamation-triangle' : String(feedback.type || '') === 'error' ? 'fa-times-circle' : 'fa-info-circle'}"></i>
                    </div>
                    <div class="global-shortcut-feedback__body">
                        <strong>${String(feedback.title || 'Resultado de Facturacion')}</strong>
                        <p>${String(feedback.message || '')}</p>
                        ${feedback.detail ? `<span>${String(feedback.detail)}</span>` : ''}
                    </div>
                `;

                modalBody.insertBefore(alertBox, modalBody.firstChild);

                const dismissAlert = () => {
                    if (!alertBox.isConnected || alertBox.classList.contains('is-dismissing')) {
                        return;
                    }

                    alertBox.classList.add('is-dismissing');
                    window.setTimeout(() => {
                        if (alertBox.isConnected) {
                            alertBox.remove();
                        }
                    }, 260);
                };

                const closeButton = alertBox.querySelector('.global-shortcut-feedback__close');
                if (closeButton instanceof HTMLButtonElement) {
                    closeButton.addEventListener('click', dismissAlert);
                }

                window.setTimeout(dismissAlert, 3000);
            };

            const renderFacturacionResultModal = (feedback) => {
                if (!feedback || typeof feedback !== 'object') {
                    return;
                }

                facturacionCurrentResultKey = JSON.stringify({
                    title: String(feedback.title || ''),
                    message: String(feedback.message || ''),
                    detail: String(feedback.detail || ''),
                    meta: Array.isArray(feedback.meta)
                        ? feedback.meta.map((item) => ({
                            label: String(item && item.label ? item.label : ''),
                            value: String(item && item.value ? item.value : ''),
                        }))
                        : [],
                });

                const feedbackType = String(feedback.type || 'info');
                const iconClass = feedbackType === 'success'
                    ? 'fa-check-circle'
                    : feedbackType === 'warning'
                        ? 'fa-exclamation-triangle'
                        : feedbackType === 'error'
                            ? 'fa-times-circle'
                            : 'fa-info-circle';

                if (facturacionResultModalIcon instanceof HTMLElement) {
                    facturacionResultModalIcon.className = 'facturacion-result-modal__icon facturacion-result-modal__icon--' + feedbackType;
                }

                if (facturacionResultModalIconGlyph instanceof HTMLElement) {
                    facturacionResultModalIconGlyph.className = 'fas ' + iconClass;
                }

                if (facturacionResultModalTitle instanceof HTMLElement) {
                    facturacionResultModalTitle.textContent = String(feedback.title || 'Resultado de facturacion');
                }

                if (facturacionResultModalMessage instanceof HTMLElement) {
                    facturacionResultModalMessage.textContent = String(feedback.message || '');
                }

                if (facturacionResultModalMeta instanceof HTMLElement) {
                    const metaItems = Array.isArray(feedback.meta) ? feedback.meta : [];
                    facturacionResultModalMeta.innerHTML = '';

                    metaItems.forEach((metaItem) => {
                        if (!metaItem || typeof metaItem !== 'object') {
                            return;
                        }

                        const metaLabel = String(metaItem.label || 'Dato').trim();
                        const metaValue = String(metaItem.value || '').trim();
                        const metaType = String(metaItem.type || 'text').trim();

                        if (metaValue === '') {
                            return;
                        }

                        const metaCard = document.createElement('div');
                        metaCard.className = 'facturacion-result-modal__meta-card';

                        const labelEl = document.createElement('span');
                        labelEl.className = 'facturacion-result-modal__meta-label';
                        labelEl.textContent = metaLabel;
                        metaCard.appendChild(labelEl);

                        if (metaType === 'link') {
                            const linkEl = document.createElement('a');
                            linkEl.href = metaValue;
                            linkEl.target = '_blank';
                            linkEl.rel = 'noopener';
                            linkEl.className = 'facturacion-result-modal__meta-link';
                            linkEl.textContent = 'Abrir documento';
                            metaCard.appendChild(linkEl);
                        } else {
                            const valueEl = document.createElement('strong');
                            valueEl.className = 'facturacion-result-modal__meta-value';
                            valueEl.textContent = metaValue;
                            metaCard.appendChild(valueEl);
                        }

                        facturacionResultModalMeta.appendChild(metaCard);
                    });

                    facturacionResultModalMeta.classList.toggle('is-hidden', facturacionResultModalMeta.children.length === 0);
                }

                if (facturacionResultModalDetail instanceof HTMLElement) {
                    const detailText = String(feedback.detail || '').trim();
                    facturacionResultModalDetail.textContent = detailText;
                    facturacionResultModalDetail.classList.toggle('is-hidden', detailText === '');
                }
            };

            const updateFacturacionQrViewer = (qrData = null, cartData = null) => {
                if (!qrData || typeof qrData !== 'object') {
                    return;
                }

                facturacionCurrentQrKey = JSON.stringify({
                    transaction_id: String(qrData.transaction_id || ''),
                    internal_code: String(qrData.internal_code || (cartData && cartData.codigo_orden) || ''),
                    payment_status: String(qrData.payment_status || ''),
                });

                const paymentMethod = String(
                    qrData.payment_method
                    || qrData.qhantuy_payment_method
                    || (cartData && cartData.qhantuy_payment_method)
                    || 'QRSIMPLE'
                ).trim().toUpperCase() === 'T2P' ? 'T2P' : 'QRSIMPLE';
                const isT2P = paymentMethod === 'T2P';
                const paymentStatus = String(qrData.payment_status || 'holding').trim().toUpperCase();
                const transactionId = String(qrData.transaction_id || '').trim();
                const internalCode = String(qrData.internal_code || (cartData && cartData.codigo_orden) || '').trim();
                const message = String(qrData.message || (isT2P
                    ? 'Solicitud enviada a QPOS. Espera la confirmación del pago con tarjeta.'
                    : 'Escanee este QR para completar el pago.')).trim();
                const imageSrc = normalizeQrImageSrc(qrData.image_data || '');
                const monitorAmount = Number(
                    qrData.amount
                    || qrData.checkout_amount
                    || (cartData && cartData.total)
                    || (cartData && cartData.total_linea)
                    || 0
                );
                facturacionCurrentQrState = {
                    mode: isT2P ? 't2p' : 'qr',
                    payment_method: paymentMethod,
                    subtitle: isT2P ? 'Cobro con tarjeta sin contacto' : 'Cobro QR activo',
                    title: isT2P ? 'Acerca la tarjeta al teléfono POS' : 'Escanea para pagar',
                    message,
                    image_data: String(qrData.image_data || '').trim(),
                    transaction_id: transactionId,
                    internal_code: internalCode,
                    payment_status: paymentStatus !== '' ? paymentStatus : 'HOLDING',
                    amount: Number.isFinite(monitorAmount) ? monitorAmount : 0,
                };

                if (facturacionQrViewerTitle instanceof HTMLElement) {
                    facturacionQrViewerTitle.textContent = isT2P ? 'Pago con tarjeta sin contacto' : 'QR de pago';
                }
                if (facturacionQrViewerSubtitle instanceof HTMLElement) {
                    facturacionQrViewerSubtitle.textContent = message;
                }
                if (facturacionQrViewerStatus instanceof HTMLElement) {
                    facturacionQrViewerStatus.textContent = paymentStatus !== '' ? paymentStatus : 'HOLDING';
                }
                if (facturacionQrViewerTransactionMeta instanceof HTMLElement) {
                    facturacionQrViewerTransactionMeta.textContent = '| Tx: ' + transactionId;
                    facturacionQrViewerTransactionMeta.classList.toggle('is-hidden', transactionId === '');
                }
                if (facturacionQrViewerOrderMeta instanceof HTMLElement) {
                    facturacionQrViewerOrderMeta.textContent = '| Orden: ' + internalCode;
                    facturacionQrViewerOrderMeta.classList.toggle('is-hidden', internalCode === '');
                }
                if (facturacionQrViewerStepOne instanceof HTMLElement) {
                    facturacionQrViewerStepOne.textContent = isT2P ? 'Abre la solicitud en QPOS' : 'Comparte el QR con el cliente';
                }
                if (facturacionQrViewerStepTwo instanceof HTMLElement) {
                    facturacionQrViewerStepTwo.textContent = isT2P ? 'Pide al cliente acercar su tarjeta' : 'Espera el callback o actualiza el pago';
                }
                if (facturacionQrViewerStepThree instanceof HTMLElement) {
                    facturacionQrViewerStepThree.textContent = isT2P ? 'Espera la confirmación antes de entregar' : 'El monto se reporta fuera de caja';
                }
                if (facturacionQrViewerCartId instanceof HTMLInputElement) {
                    facturacionQrViewerCartId.value = String((cartData && cartData.id) || facturacionQrViewerCartId.value || '');
                }
                if (facturacionQrViewerAutoEmitInvoice instanceof HTMLInputElement && cartData && Object.prototype.hasOwnProperty.call(cartData, 'auto_emit_invoice')) {
                    facturacionQrViewerAutoEmitInvoice.value = String(cartData.auto_emit_invoice || '') === '0' ? '0' : '1';
                }

                if (imageSrc !== '') {
                    if (facturacionQrViewerImage instanceof HTMLImageElement) {
                        facturacionQrViewerImage.src = imageSrc;
                    }
                    if (facturacionQrViewerImageWrap instanceof HTMLElement) {
                        facturacionQrViewerImageWrap.classList.remove('is-hidden');
                    }
                    if (facturacionQrViewerEmpty instanceof HTMLElement) {
                        facturacionQrViewerEmpty.classList.add('is-hidden');
                    }
                } else {
                    if (facturacionQrViewerImageWrap instanceof HTMLElement) {
                        facturacionQrViewerImageWrap.classList.add('is-hidden');
                    }
                    if (facturacionQrViewerEmpty instanceof HTMLElement) {
                        facturacionQrViewerEmpty.textContent = isT2P
                            ? 'Revisa la notificación de cobro en QPOS del teléfono asignado a esta caja y pide al cliente acercar su tarjeta.'
                            : 'El proveedor recibió la venta, pero todavía no devolvió una imagen QR. Usa “Actualizar pago/factura” para consultar el estado.';
                        facturacionQrViewerEmpty.classList.remove('is-hidden');
                    }
                }

                publishFacturacionMonitorState(facturacionCurrentQrState);
            };

            const handleFacturacionDownloadPdf = (downloadPdf) => {
                if (!downloadPdf || typeof downloadPdf !== 'object' || !downloadPdf.url) {
                    return Promise.resolve(false);
                }

                const downloadKey = 'facturacion-pdf:' + (downloadPdf.key || downloadPdf.url);
                const runDownload = () => {
                    setFacturacionProcessingOverlay(true, {
                        pill: 'Generando PDF',
                        title: 'Preparando comprobante',
                        text: 'Estamos preparando el comprobante para imprimir. Ya casi esta...',
                        previewMode: false,
                    });

                    return triggerFacturacionPdfDownload(downloadPdf.url, downloadPdf.filename || '');
                };

                try {
                    if (!window.sessionStorage.getItem(downloadKey)) {
                        window.sessionStorage.setItem(downloadKey, '1');
                        return new Promise((resolve) => {
                            window.setTimeout(() => {
                                runDownload().then(resolve).catch(resolve);
                            }, 180);
                        });
                    }

                    return Promise.resolve(false);
                } catch (error) {
                    return new Promise((resolve) => {
                        window.setTimeout(() => {
                            runDownload().then(resolve).catch(resolve);
                        }, 180);
                    });
                }
            };

            const resolveFacturacionPdfFilename = (url, explicitFilename = '') => {
                const cleanExplicit = String(explicitFilename || '').trim();
                if (cleanExplicit !== '') {
                    return cleanExplicit.toLowerCase().endsWith('.pdf') ? cleanExplicit : cleanExplicit + '.pdf';
                }

                try {
                    const parsedUrl = new URL(String(url || ''), window.location.origin);
                    const pathname = String(parsedUrl.pathname || '');
                    const basename = pathname.split('/').filter(Boolean).pop() || 'factura-electronica.pdf';
                    return basename.toLowerCase().endsWith('.pdf') ? basename : basename + '.pdf';
                } catch (error) {
                    return 'factura-electronica.pdf';
                }
            };

            const triggerFacturacionPdfDownload = async (url, explicitFilename = '') => {
                const filename = resolveFacturacionPdfFilename(url, explicitFilename);

                try {
                    const response = await fetch(url, {
                        method: 'GET',
                        credentials: 'include',
                    });

                    if (!response.ok) {
                        throw new Error('No se pudo descargar el PDF.');
                    }

                    const blob = await response.blob();
                    const objectUrl = window.URL.createObjectURL(blob);
                    const tempLink = document.createElement('a');
                    tempLink.href = objectUrl;
                    tempLink.download = filename;
                    tempLink.rel = 'noopener noreferrer';
                    document.body.appendChild(tempLink);
                    tempLink.click();
                    tempLink.remove();
                    window.setTimeout(() => {
                        window.URL.revokeObjectURL(objectUrl);
                    }, 1200);
                    return true;
                } catch (error) {
                    const tempLink = document.createElement('a');
                    tempLink.href = url;
                    tempLink.download = filename;
                    tempLink.rel = 'noopener noreferrer';
                    document.body.appendChild(tempLink);
                    tempLink.click();
                    tempLink.remove();
                    return true;
                }
            };

            const resetFacturacionShortcutDraftUi = () => {
                facturacionDraftAutosaveEnabled = false;
                window.clearTimeout(billingAutosaveTimeout);
                const billingCartIdField = facturacionBillingInlineForm?.querySelector('input[name="cart_id"]');
                if (billingCartIdField instanceof HTMLInputElement) {
                    billingCartIdField.value = '';
                }
                storeInvoiceMode('');
                const fabBadge = openFacturacionShortcutBtn
                    ? openFacturacionShortcutBtn.querySelector('.global-facturacion-fab__badge')
                    : null;
                if (fabBadge instanceof HTMLElement) {
                    fabBadge.remove();
                }

                document.querySelectorAll('.global-shortcut-cart-summary__metric strong').forEach((metric, index) => {
                    if (!(metric instanceof HTMLElement)) {
                        return;
                    }

                    metric.textContent = index === 0 ? '0' : 'Bs 0.00';
                });

                const cartBlock = facturacionShortcutModal.querySelector('.global-shortcut-cart-block');
                if (cartBlock instanceof HTMLElement) {
                    const actionsWrap = cartBlock.querySelector('.global-shortcut-cart-block__actions');
                    if (actionsWrap instanceof HTMLElement) {
                        actionsWrap.innerHTML = '';
                    }

                    const currentList = cartBlock.querySelector('.global-shortcut-cart-list');
                    if (currentList instanceof HTMLElement) {
                        currentList.remove();
                    }

                    let emptyState = cartBlock.querySelector('.global-shortcut-cart-empty');
                    if (!(emptyState instanceof HTMLElement)) {
                        emptyState = document.createElement('div');
                        emptyState.className = 'global-shortcut-cart-empty';
                        emptyState.innerHTML = `
                            <div class="global-shortcut-cart-empty__icon" aria-hidden="true">
                                <i class="fas fa-shopping-basket"></i>
                            </div>
                            <strong>Carrito vacio</strong>
                            <p>No agregaste items para Facturacion.</p>
                        `;
                        cartBlock.appendChild(emptyState);
                    }
                }

                facturacionShortcutModal.querySelectorAll('.global-shortcut-edit-hint, .global-shortcut-issue-box').forEach((element) => {
                    if (element instanceof HTMLElement) {
                        element.remove();
                    }
                });

                facturacionShortcutModal.querySelectorAll('.global-shortcut-confirm-form, .global-shortcut-emit-btn').forEach((element) => {
                    if (element instanceof HTMLFormElement) {
                        const action = String(element.getAttribute('action') || '');
                        if (action.includes('/facturacion/cart/emitir') || action.includes('/facturacion/cart/clear')) {
                            element.remove();
                        }
                    } else if (element instanceof HTMLButtonElement && element.classList.contains('global-shortcut-emit-btn')) {
                        element.disabled = true;
                        element.setAttribute('aria-disabled', 'true');
                        element.textContent = 'Carrito vacio';
                    }
                });

                if (facturacionAutosaveState) {
                    facturacionAutosaveState.classList.remove('is-saving', 'is-error');
                    facturacionAutosaveState.classList.add('is-saved');
                    facturacionAutosaveState.textContent = 'Venta finalizada. Agrega otro item para iniciar una nueva facturacion.';
                }
            };

            const submitQrEmitForm = async (form) => {
                if (!(form instanceof HTMLFormElement)) {
                    return false;
                }

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                const formData = new FormData(form);
                const autoEmitInvoice = String(formData.get('auto_emit_invoice') || '') === '0' ? '0' : '1';

                if (facturacionQrViewerAutoEmitInvoice instanceof HTMLInputElement) {
                    facturacionQrViewerAutoEmitInvoice.value = autoEmitInvoice;
                }

                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });

                const data = await response.json().catch(() => null);
                if (!response.ok || !data || data.ok === false) {
                    const errorMessage = data && data.feedback && data.feedback.detail
                        ? data.feedback.detail
                        : 'No se pudo generar el QR de pago.';
                    throw new Error(errorMessage);
                }

                if (data.feedback) {
                    renderFacturacionShortcutFeedback(data.feedback);
                }
                if (data.download_pdf) {
                    await handleFacturacionDownloadPdf(data.download_pdf);
                }
                if (data.qr_data) {
                    updateFacturacionQrViewer(data.qr_data, data.cart || null);
                    if (data.cart && String(data.cart.canal_emision || '').toLowerCase() === 'qr') {
                        resetFacturacionShortcutDraftUi();
                    }
                    openFacturacionQrViewer();
                }

                return true;
            };

            const submitFacturacionEmitForm = async (form) => {
                if (!(form instanceof HTMLFormElement)) {
                    return false;
                }

                const emitChannelInput = form.querySelector('input[name="canal_emision"]');
                const emitChannel = String(emitChannelInput instanceof HTMLInputElement ? emitChannelInput.value : '').toLowerCase();

                if (emitChannel === 'qr') {
                    return submitQrEmitForm(form);
                }

                const previewCopy = resolveProcessingCopy(form);
                if (facturacionProcessingPreviewTimer) {
                    window.clearTimeout(facturacionProcessingPreviewTimer);
                }
                facturacionProcessingPreviewTimer = window.setTimeout(() => {
                    setFacturacionProcessingOverlay(true, {
                        pill: previewCopy.pill,
                        title: 'La emision sigue en proceso',
                        text: 'Puedes cerrar esta vista. La factura seguira procesandose y se descargara cuando el sistema responda.',
                        previewMode: true,
                    });
                }, FACTURACION_EMIT_PREVIEW_DELAY_MS);

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                const formData = new FormData(form);

                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });

                const data = await response.json().catch(() => null);
                if (!response.ok || !data || data.ok === false) {
                    const errorMessage = data && data.feedback && data.feedback.detail
                        ? data.feedback.detail
                        : 'No se pudo emitir la factura electronica.';
                    throw new Error(errorMessage);
                }

                const shouldWaitForFacturaResult = shouldKeepFacturaPolling(data)
                    && String(data.cart.estado_emision || '').trim().toUpperCase() !== 'EMISION_INCIERTA';

                const finalData = shouldWaitForFacturaResult
                    ? await waitForFacturaEmitResult(data.cart.id, data)
                    : data;

                if (finalData.feedback) {
                    renderFacturacionShortcutFeedback(finalData.feedback);
                    renderFacturacionResultModal(finalData.feedback);
                }
                publishFacturacionMonitorEmitResultState(
                    finalData.feedback || {},
                    finalData.cart || null,
                    !['RECHAZADA', 'ERROR'].includes(String((finalData.cart && finalData.cart.estado_emision) || '').trim().toUpperCase())
                );
                if (finalData.download_pdf) {
                    await handleFacturacionDownloadPdf(finalData.download_pdf);
                }
                if (finalData.qr_data) {
                    updateFacturacionQrViewer(finalData.qr_data, finalData.cart || null);
                    openFacturacionQrViewer();
                    return true;
                }

                if (shouldKeepFacturaPolling(finalData)) {
                    startFacturaBackgroundTracking(finalData);
                } else {
                    clearFacturaBackgroundTracking();
                }

                if (finalData.cart) {
                    resetFacturacionShortcutDraftUi();
                }

                openFacturacionResultModal();
                return true;
            };

            const waitForFacturaEmitResult = async (cartId, fallbackData) => {
                const resolvedCartId = Number(cartId || 0);
                if (!Number.isFinite(resolvedCartId) || resolvedCartId <= 0) {
                    return fallbackData;
                }

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';

                for (let attempt = 0; attempt < FACTURACION_EMIT_FINAL_WAIT_ATTEMPTS; attempt += 1) {
                    await new Promise((resolve) => window.setTimeout(resolve, FACTURACION_EMIT_FINAL_WAIT_INTERVAL_MS));

                    const consultFormData = new FormData();
                    consultFormData.set('_token', csrfToken);
                    consultFormData.set('cart_id', String(resolvedCartId));

                    let response;
                    let data;

                    try {
                        response = await fetch(facturacionConsultarRoute, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: consultFormData,
                        });
                        data = await response.json().catch(() => null);
                    } catch (error) {
                        continue;
                    }

                    if (!response.ok || !data || data.ok === false) {
                        continue;
                    }

                    const emissionStatus = String((data.cart && data.cart.estado_emision) || '').trim().toUpperCase();
                    const hasPdf = !!data.download_pdf;
                    const isFinal = hasPdf || ['FACTURADA', 'RECHAZADA', 'ERROR'].includes(emissionStatus);

                    if (isFinal) {
                        return data;
                    }
                }

                return fallbackData;
            };

            const shouldKeepFacturaPolling = (data) => {
                if (!data || typeof data !== 'object' || !data.cart) {
                    return false;
                }

                if (data.download_pdf || data.qr_data) {
                    return false;
                }

                if (String(data.cart.canal_emision || '').toLowerCase() === 'qr') {
                    return false;
                }

                const emissionStatus = String(data.cart.estado_emision || '').trim().toUpperCase();
                return ['PENDIENTE', 'PROCESADA', 'EMITIENDO', 'EMISION_INCIERTA', ''].includes(emissionStatus);
            };

            const isQrPaymentConfirmed = (data) => {
                if (!data || typeof data !== 'object') {
                    return false;
                }

                const paymentStatus = String(
                    (data.qr_data && data.qr_data.payment_status)
                    || (data.cart && data.cart.estado_pago)
                    || ''
                ).trim().toLowerCase();

                return ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'].includes(paymentStatus);
            };

            const shouldAutoEmitQrInvoice = (data) => {
                if (data && data.cart && Object.prototype.hasOwnProperty.call(data.cart, 'auto_emit_invoice')) {
                    return String(data.cart.auto_emit_invoice || '') !== '0';
                }

                if (facturacionQrViewerAutoEmitInvoice instanceof HTMLInputElement) {
                    return String(facturacionQrViewerAutoEmitInvoice.value || '') !== '0';
                }

                return true;
            };

            const readStoredInvoiceMode = () => {
                try {
                    return String(window.sessionStorage.getItem(FACTURACION_INVOICE_MODE_STORAGE_KEY) || '').trim().toLowerCase();
                } catch (error) {
                    return '';
                }
            };

            const storeInvoiceMode = (mode) => {
                try {
                    if (!mode) {
                        window.sessionStorage.removeItem(FACTURACION_INVOICE_MODE_STORAGE_KEY);
                        return;
                    }

                    window.sessionStorage.setItem(FACTURACION_INVOICE_MODE_STORAGE_KEY, String(mode));
                } catch (error) {
                    // Ignora errores de storage.
                }
            };

            const continueAutomaticQrFacturaFlow = async (data) => {
                const isT2P = String(
                    (data && data.qr_data && data.qr_data.payment_method)
                    || (data && data.cart && data.cart.qhantuy_payment_method)
                    || ''
                ).trim().toUpperCase() === 'T2P';
                const paymentLabel = isT2P ? 'tarjeta sin contacto' : 'QR';

                if (!shouldAutoEmitQrInvoice(data)) {
                    publishFacturacionMonitorTerminalState(data && data.qr_data ? data.qr_data : {}, true);
                    closeFacturacionQrViewer();

                    const qrOnlyFeedback = data && data.feedback ? data.feedback : {
                        type: 'success',
                        title: 'Pago con ' + paymentLabel + ' confirmado',
                        message: 'El cobro fue confirmado correctamente.',
                        detail: 'La venta quedó registrada sin factura electrónica automática.',
                    };

                    renderFacturacionShortcutFeedback(qrOnlyFeedback);
                    if (data && data.cart) {
                        resetFacturacionShortcutDraftUi();
                    }
                    if (facturacionShortcutModal instanceof HTMLElement && !facturacionShortcutModal.classList.contains('is-open')) {
                        openFacturacionShortcutModal();
                    }
                    renderFacturacionResultModal(qrOnlyFeedback);
                    openFacturacionResultModal();
                    return true;
                }

                publishFacturacionMonitorTerminalState(data && data.qr_data ? data.qr_data : {}, true);
                closeFacturacionQrViewer();

                renderFacturacionShortcutFeedback({
                    type: 'success',
                    title: 'Pago con ' + paymentLabel + ' confirmado',
                    message: 'El pago fue confirmado automáticamente.',
                    detail: 'Continuamos con la solicitud de factura electronica.',
                });

                if (shouldKeepFacturaPolling(data)) {
                    setFacturacionProcessingOverlay(true, {
                        pill: 'FACTURACION EN CURSO',
                        title: 'Solicitando factura',
                        text: 'El pago ya fue confirmado. Estamos continuando con la facturacion electronica.',
                        previewMode: false,
                    });

                    startFacturaBackgroundTracking(data, null, {
                        feedback: {
                            type: 'info',
                            title: 'Solicitando factura',
                            message: 'El cobro fue confirmado y la factura electronica se esta procesando automaticamente.',
                            detail: 'Puedes seguir trabajando. El sistema consultara la respuesta hasta descargar el PDF o mostrar el estado final.',
                        },
                    });
                    return true;
                }

                if (data.feedback) {
                    renderFacturacionShortcutFeedback(data.feedback);
                }

                if (data.download_pdf) {
                    await handleFacturacionDownloadPdf(data.download_pdf);
                }

                if (data.cart) {
                    resetFacturacionShortcutDraftUi();
                }

                if (facturacionShortcutModal instanceof HTMLElement && !facturacionShortcutModal.classList.contains('is-open')) {
                    openFacturacionShortcutModal();
                }

                if (data.feedback) {
                    renderFacturacionResultModal(data.feedback);
                    openFacturacionResultModal();
                }

                return true;
            };

            const persistFacturaPendingState = () => {
                if (!facturacionPendingEmitState) {
                    return;
                }

                try {
                    window.sessionStorage.setItem(FACTURACION_PENDING_STORAGE_KEY, JSON.stringify(facturacionPendingEmitState));
                } catch (error) {
                    // Ignora errores de storage y continua con el seguimiento en memoria.
                }
            };

            const clearFacturaPendingStorage = () => {
                try {
                    window.sessionStorage.removeItem(FACTURACION_PENDING_STORAGE_KEY);
                } catch (error) {
                    // Ignora errores de storage.
                }
            };

            const clearFacturaBackgroundTracking = () => {
                if (facturacionPendingEmitPollTimer) {
                    window.clearTimeout(facturacionPendingEmitPollTimer);
                    facturacionPendingEmitPollTimer = null;
                }

                facturacionPendingEmitState = null;
                clearFacturaPendingStorage();
                setFacturacionProcessingOverlay(false, {
                    pill: '',
                    title: '',
                    text: '',
                    previewMode: false,
                });
            };

            const readFacturaPendingStorage = () => {
                try {
                    const rawValue = window.sessionStorage.getItem(FACTURACION_PENDING_STORAGE_KEY);
                    if (!rawValue) {
                        return null;
                    }

                    const parsed = JSON.parse(rawValue);
                    return parsed && typeof parsed === 'object' ? parsed : null;
                } catch (error) {
                    return null;
                }
            };

            const fetchFacturaConsultData = async (cartId) => {
                const resolvedCartId = Number(cartId || 0);
                if (!Number.isFinite(resolvedCartId) || resolvedCartId <= 0) {
                    return null;
                }

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                const consultFormData = new FormData();
                consultFormData.set('_token', csrfToken);
                consultFormData.set('cart_id', String(resolvedCartId));

                const response = await fetch(facturacionConsultarRoute, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: consultFormData,
                });

                const data = await response.json().catch(() => null);
                if (!response.ok || !data || data.ok === false) {
                    throw new Error(data && data.feedback && data.feedback.detail
                        ? data.feedback.detail
                        : 'No se pudo consultar el estado de la factura.');
                }

                return data;
            };

            const handleFacturaBackgroundResolved = async (data) => {
                clearFacturaBackgroundTracking();

                if (data.feedback) {
                    renderFacturacionShortcutFeedback(data.feedback);
                    renderFacturacionResultModal(data.feedback);
                }

                if (data.download_pdf) {
                    await handleFacturacionDownloadPdf(data.download_pdf);
                }

                setFacturacionProcessingOverlay(false, {
                    pill: '',
                    title: '',
                    text: '',
                    previewMode: false,
                });

                if (data.cart) {
                    resetFacturacionShortcutDraftUi();
                }

                if (facturacionShortcutModal instanceof HTMLElement && !facturacionShortcutModal.classList.contains('is-open')) {
                    openFacturacionShortcutModal();
                }

                openFacturacionResultModal();
            };

            const pollFacturaBackgroundStatus = async () => {
                if (!facturacionPendingEmitState) {
                    return;
                }

                const elapsedMs = Date.now() - Number(facturacionPendingEmitState.startedAt || Date.now());
                if (elapsedMs >= FACTURACION_BACKGROUND_POLL_MAX_DURATION_MS) {
                    renderFacturacionShortcutFeedback({
                        type: 'info',
                        title: 'Factura aun en proceso',
                        message: 'Seguimos esperando la respuesta final de facturacion.',
                        detail: 'La venta ya fue enviada. Puedes continuar trabajando y usar "Actualizar estado" si el comprobante tarda mas de lo habitual.',
                    });
                    clearFacturaBackgroundTracking();
                    return;
                }

                try {
                    const data = await fetchFacturaConsultData(facturacionPendingEmitState.cartId);
                    if (shouldKeepFacturaPolling(data)) {
                        facturacionPendingEmitState.lastCheckedAt = Date.now();
                        persistFacturaPendingState();
                        facturacionPendingEmitPollTimer = window.setTimeout(pollFacturaBackgroundStatus, FACTURACION_BACKGROUND_POLL_INTERVAL_MS);
                        return;
                    }

                    await handleFacturaBackgroundResolved(data);
                } catch (error) {
                    facturacionPendingEmitState.lastCheckedAt = Date.now();
                    persistFacturaPendingState();
                    facturacionPendingEmitPollTimer = window.setTimeout(pollFacturaBackgroundStatus, FACTURACION_BACKGROUND_POLL_INTERVAL_MS);
                }
            };

            const startFacturaBackgroundTracking = (data, restoredState = null, options = {}) => {
                const cartId = Number(restoredState && restoredState.cartId ? restoredState.cartId : data && data.cart ? data.cart.id : 0);
                if (!Number.isFinite(cartId) || cartId <= 0) {
                    return;
                }

                if (facturacionPendingEmitPollTimer) {
                    window.clearTimeout(facturacionPendingEmitPollTimer);
                    facturacionPendingEmitPollTimer = null;
                }

                facturacionPendingEmitState = {
                    cartId,
                    startedAt: Number(restoredState && restoredState.startedAt ? restoredState.startedAt : Date.now()),
                    lastCheckedAt: Date.now(),
                };
                persistFacturaPendingState();

                renderFacturacionShortcutFeedback(options.feedback || {
                    type: 'info',
                    title: 'Factura en proceso',
                    message: 'La venta fue enviada correctamente. Seguiremos consultando el resultado automaticamente.',
                    detail: 'Puedes continuar con otra venta. El PDF se descargara apenas Facturacion lo devuelva.',
                });

                facturacionPendingEmitPollTimer = window.setTimeout(pollFacturaBackgroundStatus, FACTURACION_BACKGROUND_POLL_INTERVAL_MS);
            };

            const restoreFacturaBackgroundTracking = () => {
                const storedState = readFacturaPendingStorage();
                if (!storedState || !storedState.cartId) {
                    return;
                }

                const elapsedMs = Date.now() - Number(storedState.startedAt || Date.now());
                if (elapsedMs >= FACTURACION_BACKGROUND_POLL_MAX_DURATION_MS) {
                    clearFacturaBackgroundTracking();
                    return;
                }

                startFacturaBackgroundTracking(null, storedState);
            };

            const scheduleFacturacionQrPolling = (delayMs = FACTURACION_QR_POLL_INTERVAL_MS) => {
                if (!(facturacionQrViewer instanceof HTMLElement) || !facturacionQrViewer.classList.contains('is-open')) {
                    return;
                }

                if (!(facturacionQrViewerCartId instanceof HTMLInputElement) || String(facturacionQrViewerCartId.value || '').trim() === '') {
                    return;
                }

                if (facturacionQrPollingTimer) {
                    window.clearTimeout(facturacionQrPollingTimer);
                }

                facturacionQrPollingTimer = window.setTimeout(() => {
                    pollFacturacionQrStatus();
                }, delayMs);
            };

            const pollFacturacionQrStatus = async () => {
                if (!(facturacionQrViewer instanceof HTMLElement) || !facturacionQrViewer.classList.contains('is-open')) {
                    return;
                }

                if (!(facturacionQrViewerCartId instanceof HTMLInputElement) || facturacionQrPollingRequest) {
                    return;
                }

                const cartId = String(facturacionQrViewerCartId.value || '').trim();
                if (cartId === '') {
                    return;
                }

                const manualForm = facturacionQrViewer.querySelector('form.facturacion-qr-viewer__actions');
                if (!(manualForm instanceof HTMLFormElement)) {
                    return;
                }

                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';
                const formData = new FormData(manualForm);
                formData.set('cart_id', cartId);
                let retryAfterMs = 0;

                facturacionQrPollingRequest = fetch(manualForm.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });

                try {
                    const response = await facturacionQrPollingRequest;
                    const retryAfterHeader = String(response.headers.get('Retry-After') || '').trim();
                    if (retryAfterHeader !== '') {
                        const retryAfterSeconds = Number(retryAfterHeader);
                        retryAfterMs = Number.isFinite(retryAfterSeconds)
                            ? Math.max(0, retryAfterSeconds * 1000)
                            : Math.max(0, Date.parse(retryAfterHeader) - Date.now());
                    }
                    const data = await response.json().catch(() => null);

                    if (!response.ok || !data || data.ok === false) {
                        throw new Error(data && data.feedback && data.feedback.detail ? data.feedback.detail : 'No se pudo actualizar el estado del QR.');
                    }

                    if (data.qr_data) {
                        updateFacturacionQrViewer(data.qr_data, data.cart || null);
                    }
                    if (data.download_pdf) {
                        await handleFacturacionDownloadPdf(data.download_pdf);
                    }
                    facturacionQrPollingErrorCount = 0;

                    const paymentStatus = String(
                        (data.qr_data && data.qr_data.payment_status)
                        || (data.cart && data.cart.estado_pago)
                        || ''
                    ).trim().toLowerCase();
                    const emissionStatus = String(
                        (data.cart && data.cart.estado_emision)
                        || ''
                    ).trim().toUpperCase();
                    const shouldCloseQrViewer = FACTURACION_QR_FINAL_STATUSES.includes(paymentStatus)
                        || ['PENDIENTE', 'FACTURADA', 'RECHAZADA', 'ERROR'].includes(emissionStatus)
                        || !!data.download_pdf;

                    if (shouldCloseQrViewer) {
                        if (data.qr_data) {
                            publishFacturacionMonitorTerminalState(
                                data.qr_data,
                                ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'].includes(paymentStatus)
                            );
                        } else {
                            publishFacturacionMonitorAdsState();
                        }

                        if (isQrPaymentConfirmed(data)) {
                            await continueAutomaticQrFacturaFlow(data);
                            return;
                        }

                        closeFacturacionQrViewer();
                        if (data.feedback) {
                            renderFacturacionShortcutFeedback(data.feedback);
                        }
                        if (facturacionShortcutModal instanceof HTMLElement && !facturacionShortcutModal.classList.contains('is-open')) {
                            openFacturacionShortcutModal();
                        }
                        return;
                    }

                    scheduleFacturacionQrPolling();
                } catch (error) {
                    facturacionQrPollingErrorCount += 1;
                    const errorMessage = error instanceof Error && error.message
                        ? error.message
                        : 'Revisa la conexión con Facturación e intenta nuevamente.';
                    if (/QR_AMOUNT_MISMATCH|diferencia de monto|importe distinto/i.test(errorMessage)) {
                        if (facturacionQrViewerImage instanceof HTMLImageElement) facturacionQrViewerImage.removeAttribute('src');
                        if (facturacionQrViewerImageWrap instanceof HTMLElement) facturacionQrViewerImageWrap.classList.add('is-hidden');
                        if (facturacionQrViewerEmpty instanceof HTMLElement) {
                            facturacionQrViewerEmpty.textContent = 'QR bloqueado por diferencia de monto. No lo pagues; contacta soporte.';
                            facturacionQrViewerEmpty.classList.remove('is-hidden');
                        }
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'QR bloqueado por diferencia de monto',
                            message: 'No pagues este QR. El estado requiere revisión manual.',
                            detail: errorMessage,
                        });
                        closeFacturacionQrViewer();
                        return;
                    }

                    if (facturacionQrPollingErrorCount >= 2) {
                        renderFacturacionShortcutFeedback({
                            type: 'warning',
                            title: 'No se pudo actualizar el QR',
                            message: 'El estado del pago no pudo consultarse automaticamente.',
                            detail: errorMessage,
                        });
                    }

                    const exponentialDelayMs = Math.min(
                        60000,
                        FACTURACION_QR_POLL_INTERVAL_MS * (2 ** Math.min(facturacionQrPollingErrorCount - 1, 2))
                    );
                    scheduleFacturacionQrPolling(Math.max(retryAfterMs, exponentialDelayMs));
                } finally {
                    facturacionQrPollingRequest = null;
                }
            };

            const resolveScopedBillingForm = (contextElement) => {
                if (!(contextElement instanceof HTMLElement)) {
                    return facturacionBillingInlineForm;
                }

                const panel = contextElement.closest('.global-shortcut-modal__panel');
                if (!(panel instanceof HTMLElement)) {
                    return facturacionBillingInlineForm;
                }

                return panel.querySelector('#facturacionBillingInlineForm') || facturacionBillingInlineForm;
            };

            const syncEmitFormsWithBillingState = (contextElement = facturacionBillingInlineForm) => {
                const scopedBillingForm = resolveScopedBillingForm(contextElement);
                if (!(scopedBillingForm instanceof HTMLFormElement)) {
                    return;
                }

                const panel = scopedBillingForm.closest('.global-shortcut-modal__panel');
                const scopedConfirmForms = panel instanceof HTMLElement
                    ? panel.querySelectorAll('.global-shortcut-confirm-form')
                    : document.querySelectorAll('.global-shortcut-confirm-form');

                const billingData = {
                    modalidad_facturacion: 'con_datos',
                    canal_emision: 'factura_electronica',
                    qr_payment_method: 'QRSIMPLE',
                    auto_emit_invoice: '1',
                    tipo_documento: '',
                    numero_documento: '',
                    complemento_documento: '',
                    razon_social: '',
                    correo_facturacion: '',
                };

                const formFieldMap = {
                    canal_emision: 'input[name="canal_emision"]',
                    qr_payment_method: 'input[name="qr_payment_method"]',
                    auto_emit_invoice: '#facturacionAutoEmitInvoiceInput',
                    tipo_documento: 'input[name="tipo_documento"]',
                    numero_documento: 'input[name="numero_documento"]',
                    complemento_documento: 'input[name="complemento_documento"]',
                    razon_social: 'input[name="razon_social"]',
                    correo_facturacion: 'input[name="correo_facturacion"]',
                };

                Object.entries(formFieldMap).forEach(([key, selector]) => {
                    const field = scopedBillingForm.querySelector(selector);
                    if (field instanceof HTMLInputElement) {
                        billingData[key] = String(field.value || '');
                    }
                });

                billingData.canal_emision = String(billingData.canal_emision || 'factura_electronica').toLowerCase() === 'qr'
                    ? 'qr'
                    : 'factura_electronica';
                billingData.qr_payment_method = String(billingData.qr_payment_method || '').trim().toUpperCase() === 'T2P'
                    ? 'T2P'
                    : 'QRSIMPLE';
                billingData.auto_emit_invoice = String(billingData.auto_emit_invoice || '') === '0' ? '0' : '1';

                scopedConfirmForms.forEach((form) => {
                    if (!(form instanceof HTMLFormElement)) {
                        return;
                    }

                    form.querySelectorAll('[data-emit-sync-field]').forEach((field) => {
                        if (!(field instanceof HTMLInputElement)) {
                            return;
                        }

                        const syncField = String(field.dataset.emitSyncField || '').trim();
                        if (syncField === '' || !(syncField in billingData)) {
                            return;
                        }

                        field.value = billingData[syncField];
                    });
                });

                if (facturacionQrViewerAutoEmitInvoice instanceof HTMLInputElement) {
                    facturacionQrViewerAutoEmitInvoice.value = billingData.auto_emit_invoice;
                }
            };

            const syncQrPaymentMethodForInvoiceMode = (contextElement = facturacionBillingInlineForm) => {
                const scopedBillingForm = resolveScopedBillingForm(contextElement);
                const panel = scopedBillingForm instanceof HTMLFormElement
                    ? scopedBillingForm.closest('.global-shortcut-modal__panel')
                    : null;
                const scopedMethod = scopedBillingForm instanceof HTMLFormElement
                    ? scopedBillingForm.querySelector('input[name="qr_payment_method"]')
                    : null;
                const selectedModeButton = panel instanceof HTMLElement
                    ? panel.querySelector('[data-invoice-channel-choice].is-active')
                    : document.querySelector('[data-invoice-channel-choice].is-active');
                const selectedMode = String(selectedModeButton?.dataset.invoiceChannelChoice || '').toLowerCase();

                if (scopedMethod instanceof HTMLInputElement && !facturacionQrPaymentMethodLocked) {
                    scopedMethod.value = selectedMode === 't2p_factura' ? 'T2P' : 'QRSIMPLE';
                }
            };

            const validateEmitBillingData = (contextElement = facturacionBillingInlineForm) => {
                const scopedBillingForm = resolveScopedBillingForm(contextElement);
                if (!(scopedBillingForm instanceof HTMLFormElement)) {
                    return { ok: true };
                }

                const documentField = scopedBillingForm.querySelector('input[name="numero_documento"]');
                const razonSocialField = scopedBillingForm.querySelector('input[name="razon_social"]');
                const channelField = scopedBillingForm.querySelector('input[name="canal_emision"]');
                const autoEmitField = scopedBillingForm.querySelector('#facturacionAutoEmitInvoiceInput');
                const qrPaymentMethodField = scopedBillingForm.querySelector('input[name="qr_payment_method"]');
                const isPaymentOnlyQr = channelField instanceof HTMLInputElement
                    && String(channelField.value || '').toLowerCase() === 'qr'
                    && autoEmitField instanceof HTMLInputElement
                    && String(autoEmitField.value || '') === '0'
                    && (!(qrPaymentMethodField instanceof HTMLInputElement) || String(qrPaymentMethodField.value || '').toUpperCase() !== 'T2P');

                if (isPaymentOnlyQr) {
                    return { ok: true };
                }

                const missingFields = [];

                if (!(documentField instanceof HTMLInputElement) || String(documentField.value || '').trim() === '') {
                    missingFields.push('Numero de documento');
                }

                if (!(razonSocialField instanceof HTMLInputElement) || String(razonSocialField.value || '').trim() === '') {
                    missingFields.push('Razon social');
                }

                if (missingFields.length === 0) {
                    return { ok: true };
                }

                return {
                    ok: false,
                    feedback: {
                        type: 'warning',
                        title: 'Completa los datos del cliente',
                        message: 'No se puede emitir la venta con datos fiscales incompletos.',
                        detail: 'Completa: ' + missingFields.join(', ') + '.',
                    },
                };
            };

            if (facturacionProcessingState instanceof HTMLElement) {
                facturacionProcessingState.addEventListener('click', function () {
                    if (facturacionProcessingState.dataset.previewMode !== 'true') {
                        return;
                    }

                    setFacturacionProcessingOverlay(false, {
                        pill: FACTURACION_PROCESSING_DEFAULTS.pill,
                        title: FACTURACION_PROCESSING_DEFAULTS.title,
                        text: FACTURACION_PROCESSING_DEFAULTS.text,
                        previewMode: false,
                    });
                });
            }

            const openFacturacionShortcutModal = () => {
                facturacionShortcutLastFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                facturacionShortcutModal.classList.add('is-open');
                facturacionShortcutModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('global-shortcut-open');
                openFacturacionShortcutBtn.setAttribute('aria-expanded', 'true');

                window.setTimeout(() => {
                    if (facturacionScanPanel instanceof HTMLDetailsElement && facturacionScanPanel.open && facturacionScanCodeInput instanceof HTMLInputElement) {
                        facturacionScanCodeInput.focus();
                        facturacionScanCodeInput.select();
                        return;
                    }

                    closeFacturacionShortcutBtn.focus();
                }, 30);
            };

            const openFacturacionAddPanel = () => {
                const addPanel = facturacionShortcutModal.querySelector('.global-shortcut-scan-panel--entry');
                if (addPanel instanceof HTMLDetailsElement) {
                    addPanel.open = true;
                    window.setTimeout(() => {
                        addPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        if (facturacionScanCodeInput instanceof HTMLInputElement && !facturacionScanCodeInput.disabled) {
                            facturacionScanCodeInput.focus();
                            facturacionScanCodeInput.select();
                        }
                    }, 50);
                }
            };

            const closeFacturacionShortcutModal = () => {
                facturacionShortcutModal.classList.remove('is-open');
                facturacionShortcutModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('global-shortcut-open');
                openFacturacionShortcutBtn.setAttribute('aria-expanded', 'false');

                if (facturacionShortcutLastFocus) {
                    facturacionShortcutLastFocus.focus();
                }
            };

            const openFacturacionQrViewer = (force = false) => {
                if (!facturacionQrViewer) {
                    return;
                }
                if (!force && isFacturacionQrViewerDismissed(facturacionCurrentQrKey)) {
                    return;
                }
                if (force && facturacionCurrentQrKey !== '') {
                    try {
                        window.sessionStorage.removeItem(FACTURACION_QR_VIEWER_DISMISSED_PREFIX + facturacionCurrentQrKey);
                    } catch (error) {
                        // Ignora errores de storage.
                    }
                }
                facturacionQrViewer.classList.add('is-open');
                facturacionQrViewer.setAttribute('aria-hidden', 'false');
                document.body.classList.add('global-shortcut-open');
                scheduleFacturacionQrPolling(2500);
            };

            const closeFacturacionQrViewer = () => {
                if (!facturacionQrViewer) {
                    return;
                }
                if (facturacionQrPollingTimer) {
                    window.clearTimeout(facturacionQrPollingTimer);
                    facturacionQrPollingTimer = null;
                }
                facturacionQrPollingErrorCount = 0;
                facturacionQrViewer.classList.remove('is-open');
                facturacionQrViewer.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('global-shortcut-open');

                if (facturacionCurrentQrKey !== '') {
                    try {
                        window.sessionStorage.setItem(FACTURACION_QR_VIEWER_DISMISSED_PREFIX + facturacionCurrentQrKey, '1');
                    } catch (error) {
                        // Ignora errores de storage.
                    }
                }
            };

            setFacturacionMonitorButtonState();
            if (facturacionMonitorConfigBtn instanceof HTMLButtonElement) {
                facturacionMonitorConfigBtn.addEventListener('click', configureFacturacionMonitor);
            }

            const openFacturacionResultModal = () => {
                if (!facturacionResultModal) {
                    return;
                }
                if (isFacturacionResultDismissed(facturacionCurrentResultKey)) {
                    return;
                }
                facturacionResultModal.classList.add('is-open');
                facturacionResultModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('global-shortcut-open');

                window.setTimeout(() => {
                    if (facturacionResultModalAccept instanceof HTMLElement) {
                        facturacionResultModalAccept.focus();
                    }
                }, 30);
            };

            const closeFacturacionResultModal = () => {
                if (!facturacionResultModal) {
                    return;
                }
                facturacionResultModal.classList.remove('is-open');
                facturacionResultModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('global-shortcut-open');

                if (facturacionCurrentResultKey !== '') {
                    try {
                        window.sessionStorage.setItem(FACTURACION_RESULT_MODAL_DISMISSED_PREFIX + facturacionCurrentResultKey, '1');
                    } catch (error) {
                        // Ignora errores de storage.
                    }
                }
            };

            const isFacturacionResultDismissed = (resultKey) => {
                if (!resultKey) {
                    return false;
                }

                try {
                    return window.sessionStorage.getItem(FACTURACION_RESULT_MODAL_DISMISSED_PREFIX + resultKey) === '1';
                } catch (error) {
                    return false;
                }
            };

            const isFacturacionQrViewerDismissed = (qrKey) => {
                if (!qrKey) {
                    return false;
                }

                try {
                    return window.sessionStorage.getItem(FACTURACION_QR_VIEWER_DISMISSED_PREFIX + qrKey) === '1';
                } catch (error) {
                    return false;
                }
            };

            const preventNumberInputWheelChange = (input) => {
                if (!(input instanceof HTMLInputElement) || input.dataset.wheelGuardAttached === 'true') {
                    return;
                }

                input.addEventListener('wheel', (event) => {
                    if (document.activeElement === input) {
                        event.preventDefault();
                    }
                }, { passive: false });

                input.dataset.wheelGuardAttached = 'true';
            };

            preventNumberInputWheelChange(document.getElementById('facturacionEditItemPrecio'));
            preventNumberInputWheelChange(facturacionEditItemEmsPeso);
            preventNumberInputWheelChange(facturacionEditItemEmsPrecio);
            preventNumberInputWheelChange(facturacionEditItemServiceCantidad);
            preventNumberInputWheelChange(facturacionEditItemServicePrecio);

            if (facturacionEditItemServiceCantidad instanceof HTMLInputElement) {
                const syncFacturacionEditServiceQuantity = function () {
                    const quantity = Math.max(1, Math.min(999, Number.parseInt(this.value || '1', 10) || 1));
                    const hiddenQuantity = document.getElementById('facturacionEditItemCantidad');
                    if (hiddenQuantity instanceof HTMLInputElement) {
                        hiddenQuantity.value = String(quantity);
                    }
                };
                facturacionEditItemServiceCantidad.addEventListener('input', syncFacturacionEditServiceQuantity);
                facturacionEditItemServiceCantidad.addEventListener('change', syncFacturacionEditServiceQuantity);
            }
            if (facturacionEditItemServicePrecio instanceof HTMLInputElement) {
                const syncFacturacionEditServicePrice = function () {
                    const genericPrice = document.getElementById('facturacionEditItemPrecio');
                    if (genericPrice instanceof HTMLInputElement) {
                        genericPrice.value = this.value;
                    }
                };
                facturacionEditItemServicePrecio.addEventListener('input', syncFacturacionEditServicePrice);
                facturacionEditItemServicePrecio.addEventListener('change', syncFacturacionEditServicePrice);
            }
            if (facturacionEditItemCodeCodigo instanceof HTMLInputElement) {
                facturacionEditItemCodeCodigo.addEventListener('input', function () {
                    const genericCode = document.getElementById('facturacionEditItemCodigo');
                    if (genericCode instanceof HTMLInputElement) {
                        genericCode.value = this.value;
                    }
                });
            }
            if (facturacionEditItemCodePrecio instanceof HTMLInputElement) {
                facturacionEditItemCodePrecio.addEventListener('input', function () {
                    const genericPrice = document.getElementById('facturacionEditItemPrecio');
                    if (genericPrice instanceof HTMLInputElement) {
                        genericPrice.value = this.value;
                    }
                });
            }
            if (facturacionEditItemCodePeso instanceof HTMLInputElement) {
                facturacionEditItemCodePeso.addEventListener('input', function () {
                    const genericWeight = document.getElementById('facturacionEditItemPeso');
                    if (genericWeight instanceof HTMLInputElement) {
                        genericWeight.value = this.value;
                    }
                });
            }

            const buildSuggestedGroupedCode = (baseCode, index) => {
                const cleanBase = String(baseCode || '').trim();
                if (cleanBase === '') {
                    return '';
                }

                return cleanBase.replace(/\.\d+$/, '') + '.' + (index + 1);
            };

            const renderFacturacionGroupedEditBatch = (trigger, groupedQuantity, isPriceLocked = false) => {
                if (!(facturacionItemEditBatch instanceof HTMLElement)) {
                    return;
                }

                const baseCode = String(trigger.dataset.itemCodigo || '').trim();
                const baseDescription = normalizeFacturacionDescriptionForService(
                    trigger.dataset.itemDescripcionServicio || '',
                    trigger.dataset.itemServicio || ''
                );
                const basePrice = String(trigger.dataset.itemPrecio || '').trim() || '0.00';
                facturacionItemEditBatch.innerHTML = '';

                for (let index = 0; index < groupedQuantity; index++) {
                    const card = document.createElement('div');
                    card.className = 'facturacion-item-edit-batch__card';
                    card.innerHTML = `
                        <div class="facturacion-item-edit-batch__head">
                            <div>
                                <span class="facturacion-item-edit-batch__eyebrow">Unidad editable</span>
                                <span class="facturacion-item-edit-batch__title">Espacio ${index + 1}</span>
                            </div>
                            <span class="facturacion-item-edit-batch__badge">1 unidad</span>
                        </div>
                        <div class="facturacion-item-edit-batch__grid">
                            <div class="facturacion-item-edit-batch__meta">
                                <span class="facturacion-item-edit-batch__chip">Codigo base: ${escapeFacturacionHtml(baseCode || 'Sin codigo')}</span>
                                <span class="facturacion-item-edit-batch__chip">Precio actual: Bs ${escapeFacturacionHtml(basePrice)}</span>
                            </div>
                            <div class="global-shortcut-field">
                                <label>Codigo</label>
                                <input type="text" name="entries[${index}][codigo]" maxlength="120" value="${escapeFacturacionHtml(baseCode)}" data-base-code="${escapeFacturacionHtml(baseCode)}" data-suggested-code="${escapeFacturacionHtml(buildSuggestedGroupedCode(baseCode, index))}">
                            </div>
                            <div class="global-shortcut-field">
                                <label>Precio</label>
                                <input type="number" name="entries[${index}][precio]" min="0" step="0.01" value="${escapeFacturacionHtml(basePrice)}" data-base-price="${escapeFacturacionHtml(basePrice)}" ${isPriceLocked ? 'readonly' : ''}>
                            </div>
                            <div class="global-shortcut-field global-shortcut-field--description">
                                <label>Descripcion</label>
                                <input type="hidden" name="entries[${index}][descripcion_servicio]">
                                <div
                                    class="global-shortcut-description-lock is-hidden"
                                    data-description-lock-container
                                >
                                    <span class="global-shortcut-description-lock__label">Servicio base</span>
                                    <strong
                                        class="global-shortcut-description-lock__value"
                                        data-description-locked
                                    ></strong>
                                </div>
                                <textarea
                                    rows="2"
                                    maxlength="255"
                                    data-description-editable="true"
                                    placeholder="Agrega el detalle adicional para esta unidad"
                                ></textarea>
                                <small class="global-shortcut-field__hint">La base se conserva. Aqui solo agregas o ajustas el detalle adicional.</small>
                            </div>
                            <p class="facturacion-item-edit-batch__help">${isPriceLocked ? 'El precio queda fijado al agregar el cobro. La descripcion puede variar sin separar la linea.' : 'Las unidades se mantienen agrupadas mientras conserven el mismo codigo y precio. La descripcion puede variar sin separar la linea.'}</p>
                        </div>
                    `;
                    facturacionItemEditBatch.appendChild(card);
                }

                facturacionItemEditBatch.querySelectorAll('.facturacion-item-edit-batch__card').forEach((card) => {
                    const priceInput = card.querySelector('input[name$="[precio]"]');
                    const codeInput = card.querySelector('input[name$="[codigo]"]');
                    const descriptionHiddenInput = card.querySelector('input[name$="[descripcion_servicio]"]');
                    const descriptionInput = card.querySelector('textarea[data-description-editable="true"]');
                    const descriptionLockedNode = card.querySelector('[data-description-locked]');

                    if (!(priceInput instanceof HTMLInputElement) || !(codeInput instanceof HTMLInputElement)) {
                        return;
                    }

                    preventNumberInputWheelChange(priceInput);

                    applyLockedDescriptionField(descriptionHiddenInput, descriptionInput, descriptionLockedNode, baseDescription);
                    if (descriptionInput instanceof HTMLTextAreaElement) {
                        descriptionInput.addEventListener('input', () => {
                            syncLockedDescriptionField(descriptionHiddenInput, descriptionInput);
                        });
                    }
                    syncLockedDescriptionField(descriptionHiddenInput, descriptionInput);
                });
            };

            const syncFacturacionEditCasillaDescription = () => {
                const tamano = facturacionEditItemCasillaTamano instanceof HTMLSelectElement
                    ? facturacionEditItemCasillaTamano.value.trim()
                    : '';
                const numero = facturacionEditItemCasillaNumero instanceof HTMLInputElement
                    ? facturacionEditItemCasillaNumero.value.trim()
                    : '';
                const pago = facturacionEditItemCasillaPago instanceof HTMLTextAreaElement
                    ? facturacionEditItemCasillaPago.value.trim()
                    : '';
                const descripcion = 'Servicio Casilla - Tamaño: ' + tamano + ' N°: ' + numero + ' Pago: ' + pago;

                if (facturacionEditItemCasillaDescripcion instanceof HTMLInputElement) {
                    facturacionEditItemCasillaDescripcion.value = descripcion;
                }
                if (facturacionEditItemCasillaPreview instanceof HTMLElement) {
                    facturacionEditItemCasillaPreview.textContent = descripcion;
                }
            };

            const populateFacturacionEditCasillaFields = (description) => {
                const match = String(description || '').match(/Tama[^:]*:\s*(.*?)\s+N[^:]*:\s*(.*?)\s+Pago:\s*(.*)$/i);
                if (facturacionEditItemCasillaTamano instanceof HTMLSelectElement) {
                    facturacionEditItemCasillaTamano.value = match?.[1]?.trim() || '';
                }
                if (facturacionEditItemCasillaNumero instanceof HTMLInputElement) {
                    facturacionEditItemCasillaNumero.value = match?.[2]?.trim() || '';
                }
                if (facturacionEditItemCasillaPago instanceof HTMLTextAreaElement) {
                    facturacionEditItemCasillaPago.value = match?.[3]?.trim() || '';
                }
                syncFacturacionEditCasillaDescription();
            };

            const syncFacturacionEditServiceDescriptionPreview = () => {
                if (
                    !(facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement)
                    || !(facturacionEditItemDescripcionServicioLocked instanceof HTMLElement)
                ) {
                    return;
                }

                const base = String(facturacionEditItemDescripcionServicioEditable.dataset.lockedPart || '').trim();
                const detail = facturacionEditItemDescripcionServicioEditable.value.trim();
                const separator = ' - ';

                facturacionEditItemDescripcionServicioLocked.textContent = detail !== ''
                    ? base + separator + detail
                    : base;
            };

            const openFacturacionItemEditModal = (trigger) => {
                if (!facturacionItemEditModal || !facturacionItemEditForm || !(trigger instanceof HTMLElement)) {
                    return;
                }

                const itemId = trigger.dataset.itemId || '';
                if (!itemId) {
                    return;
                }

                facturacionItemEditForm.action = facturacionItemUpdateRouteTemplate.replace('__ITEM__', itemId);
                if (facturacionItemEditForm instanceof HTMLFormElement) {
                    facturacionItemEditForm.dataset.itemId = itemId;
                }
                const groupedQuantity = Math.max(1, Number(trigger.dataset.itemCantidad || '1'));
                const normalizedDescription = normalizeFacturacionDescriptionForService(
                    trigger.dataset.itemDescripcionServicio || '',
                    trigger.dataset.itemServicio || ''
                );
                const itemCode = String(trigger.dataset.itemCodigo || '').trim();
                const originType = String(trigger.dataset.itemOrigenTipo || '').trim().replace(/\\/g, '/');
                const isPaqueteEmsOrigin = originType === 'App/Models/PaqueteEms' || originType.endsWith('/PaqueteEms');
                const isConceptoFacturacionOrigin = originType === 'App/Models/ConceptoFacturacion' || originType.endsWith('/ConceptoFacturacion');
                const originServiceFamily = String(trigger.dataset.itemServicioFamilia || '').trim().toUpperCase();
                const deliverySourceText = [trigger.dataset.itemTitulo, trigger.dataset.itemServicio].join(' ').toUpperCase();
                const isDeliveryExpressOrigin = originType === 'cliente_online'
                    || (
                        (originType === 'App/Models/SolicitudCliente' || originType.endsWith('/SolicitudCliente'))
                        && (originServiceFamily === 'DELIVERY_EXPRESS' || /DELIVERY|PUERTA A PUERTA|PUERTA A VENTANILLA|VENTANILLA A VENTANILLA/.test(deliverySourceText))
                    );
                const serviceCode = String(trigger.dataset.itemCodigoServicio || '').trim().toUpperCase();
                const resolvedItemServiceCode = /^SRVE-[0-9]+(?:\.|\s*-|$)/i.test(itemCode)
                    ? (itemCode.match(/^SRVE-[0-9]+/i)?.[0]?.toUpperCase() || serviceCode)
                    : serviceCode;
                const internationalPackageServiceCodes = ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'];
                const packageCodeFromItemMatch = itemCode.match(/^SRVE-(?:2|3|4|11|12)\s*-\s*(.+)$/i)?.[1]?.trim() || '';
                const packageCodeFromSource = String(trigger.dataset.itemCodigoPaquete || '').trim();
                const isEditableInternationalConceptPrice = isConceptoFacturacionOrigin
                    && ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'].includes(resolvedItemServiceCode);
                const isLockedOriginPrice = (isPaqueteEmsOrigin || isConceptoFacturacionOrigin || isDeliveryExpressOrigin)
                    && !isEditableInternationalConceptPrice;
                const isEmsItem = isPaqueteEmsOrigin || (
                    isConceptoFacturacionOrigin
                    && internationalPackageServiceCodes.includes(resolvedItemServiceCode)
                    && (packageCodeFromSource !== '' || packageCodeFromItemMatch !== '')
                );
                const isServiceItem = /^SRVE-[0-9]+$/.test(resolvedItemServiceCode) && !isEmsItem;
                const isCasillaItem = resolvedItemServiceCode === 'SRVE-5';
                const isCodeItem = !isServiceItem && !isEmsItem && groupedQuantity <= 1;
                const resolvedServiceCode = internationalPackageServiceCodes.includes(resolvedItemServiceCode)
                    ? resolvedItemServiceCode
                    : (itemCode.match(/^SRVE-(?:2|3|4|11|12)/i)?.[0]?.toUpperCase() || 'SRVE-3');
                const packageServiceNames = {
                    'SRVE-2': 'Ordinarias Internacional',
                    'SRVE-3': 'EMS Internacional',
                    'SRVE-4': 'Encomienda Internacional',
                    'SRVE-11': 'Certificado',
                    'SRVE-12': 'Certificado Internacional',
                };

                const fieldMap = {
                    facturacionEditItemCodigo: trigger.dataset.itemCodigo || '',
                    facturacionEditItemTitulo: trigger.dataset.itemTitulo || '',
                    facturacionEditItemServicio: trigger.dataset.itemServicio || '',
                    facturacionEditItemDestinatario: trigger.dataset.itemDestinatario || '',
                    facturacionEditItemContenido: trigger.dataset.itemContenido || '',
                    facturacionEditItemDireccion: trigger.dataset.itemDireccion || '',
                    facturacionEditItemCiudad: trigger.dataset.itemCiudad || '',
                    facturacionEditItemPeso: trigger.dataset.itemPeso || '',
                    facturacionEditItemPrecio: trigger.dataset.itemPrecio || '',
                    facturacionEditItemCantidad: trigger.dataset.itemCantidad || '1',
                    facturacionEditItemActividadEconomica: trigger.dataset.itemActividadEconomica || '',
                    facturacionEditItemCodigoSin: trigger.dataset.itemCodigoSin || '',
                    facturacionEditItemCodigoProducto: trigger.dataset.itemCodigoProducto || '',
                    facturacionEditItemUnidadMedida: trigger.dataset.itemUnidadMedida || '',
                    facturacionEditItemDescripcionServicio: normalizedDescription,
                };

                const summaryMap = {
                    facturacionEditItemCodigoResumen: trigger.dataset.itemCodigo || '',
                    facturacionEditItemTituloResumen: trigger.dataset.itemTitulo || '',
                    facturacionEditItemServicioResumen: trigger.dataset.itemServicio || '',
                    facturacionEditItemDestinatarioResumen: trigger.dataset.itemDestinatario || '',
                    facturacionEditItemContenidoResumen: trigger.dataset.itemContenido || '',
                    facturacionEditItemDireccionResumen: trigger.dataset.itemDireccion || '',
                    facturacionEditItemCiudadResumen: trigger.dataset.itemCiudad || '',
                    facturacionEditItemCantidadResumen: trigger.dataset.itemCantidad || '1',
                };

                Object.entries(fieldMap).forEach(([fieldId, value]) => {
                    const input = document.getElementById(fieldId);
                    if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
                        input.value = value;
                    }
                });

                applyLockedDescriptionField(
                    facturacionEditItemDescripcionServicioInput,
                    facturacionEditItemDescripcionServicioEditable,
                    facturacionEditItemDescripcionServicioLocked,
                    normalizedDescription
                );
                prepareFacturacionDescriptionForReplacement(facturacionEditItemDescripcionServicioEditable);
                if (facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement) {
                    facturacionEditItemDescripcionServicioEditable.dataset.serviceCode = resolvedItemServiceCode;
                    facturacionEditItemDescripcionServicioEditable.placeholder = resolvedItemServiceCode === 'SRVE-7'
                        ? 'Describa el tiempo (mes/meses) de pago del servicio de contratos.'
                        : 'Edita el texto que va despues del guion.';
                    if (
                        (isCodeItem || (isServiceItem && !isCasillaItem && !isEmsItem && resolvedItemServiceCode !== 'SRVE-0'))
                    ) {
                        syncFacturacionEditServiceDescriptionPreview();
                    }
                }

                if (facturacionEditItemDescripcionServicioInput instanceof HTMLInputElement) {
                    facturacionEditItemDescripcionServicioInput.disabled = isCasillaItem;
                }
                if (facturacionItemEditCasillaFields instanceof HTMLElement) {
                    facturacionItemEditCasillaFields.classList.toggle('is-hidden', !isCasillaItem);
                }
                if (facturacionEditItemCasillaDescripcion instanceof HTMLInputElement) {
                    facturacionEditItemCasillaDescripcion.disabled = !isCasillaItem;
                }
                if (facturacionEditItemCasillaTamano instanceof HTMLSelectElement) {
                    facturacionEditItemCasillaTamano.required = isCasillaItem;
                }
                if (facturacionEditItemCasillaNumero instanceof HTMLInputElement) {
                    facturacionEditItemCasillaNumero.required = isCasillaItem;
                }
                if (facturacionEditItemCasillaPago instanceof HTMLTextAreaElement) {
                    facturacionEditItemCasillaPago.required = isCasillaItem;
                }
                if (isCasillaItem) {
                    populateFacturacionEditCasillaFields(normalizedDescription);
                }

                if (facturacionItemEditEmsFields instanceof HTMLElement) {
                    facturacionItemEditEmsFields.classList.toggle('is-hidden', !isEmsItem);
                }
                if (facturacionItemEditModal instanceof HTMLElement) {
                    facturacionItemEditModal.classList.toggle('is-ems-item', isEmsItem);
                    facturacionItemEditModal.classList.toggle('is-service-item', isServiceItem);
                    facturacionItemEditModal.classList.toggle('is-service-airline', resolvedItemServiceCode === 'SRVE-0');
                    facturacionItemEditModal.classList.toggle('is-service-casilla', isCasillaItem);
                    facturacionItemEditModal.classList.toggle('is-code-item', isCodeItem);
                }
                if (facturacionItemEditServiceSummary instanceof HTMLElement) {
                    facturacionItemEditServiceSummary.classList.toggle('is-hidden', !isServiceItem);
                }
                if (facturacionItemEditCodeSummary instanceof HTMLElement) {
                    facturacionItemEditCodeSummary.classList.toggle('is-hidden', !isCodeItem);
                }
                if (facturacionEditItemCodeCodigo instanceof HTMLInputElement) {
                    facturacionEditItemCodeCodigo.value = itemCode;
                }
                if (facturacionEditItemCodeTitulo instanceof HTMLElement) {
                    facturacionEditItemCodeTitulo.textContent = String(trigger.dataset.itemTitulo || trigger.dataset.itemServicio || 'Cobro por codigo');
                }
                if (facturacionEditItemCodeDestinatario instanceof HTMLElement) {
                    const destinatario = String(trigger.dataset.itemDestinatario || '').trim();
                    facturacionEditItemCodeDestinatario.textContent = destinatario !== '' ? destinatario : 'Sin destinatario';
                }
                if (facturacionEditItemCodeCantidad instanceof HTMLInputElement) {
                    facturacionEditItemCodeCantidad.value = String(groupedQuantity);
                }
                if (facturacionEditItemCodePeso instanceof HTMLInputElement) {
                    facturacionEditItemCodePeso.value = String(trigger.dataset.itemPeso || '');
                }
                if (facturacionEditItemCodePrecio instanceof HTMLInputElement) {
                    facturacionEditItemCodePrecio.value = String(trigger.dataset.itemPrecio || '0.00');
                    facturacionEditItemCodePrecio.readOnly = isLockedOriginPrice;
                }
                if (facturacionItemEditServiceCode instanceof HTMLElement) {
                    facturacionItemEditServiceCode.textContent = itemCode || '-';
                }
                if (facturacionItemEditServicePrice instanceof HTMLElement) {
                    facturacionItemEditServicePrice.textContent = 'Bs ' + (trigger.dataset.itemPrecio || '0.00');
                }
                if (facturacionEditItemServiceCantidad instanceof HTMLInputElement) {
                    facturacionEditItemServiceCantidad.value = trigger.dataset.itemCantidad || '1';
                    facturacionEditItemServiceCantidad.disabled = isEmsItem;
                    facturacionEditItemServiceCantidad.readOnly = ['SRVE-5', 'SRVE-7', 'SRVE-8'].includes(resolvedItemServiceCode) || isEmsItem;
                    facturacionEditItemServiceCantidad.required = !facturacionEditItemServiceCantidad.readOnly;
                }
                if (facturacionEditItemServicePrecio instanceof HTMLInputElement) {
                    facturacionEditItemServicePrecio.value = trigger.dataset.itemPrecio || '0.00';
                    facturacionEditItemServicePrecio.disabled = isEmsItem;
                    facturacionEditItemServicePrecio.readOnly = resolvedItemServiceCode === 'SRVE-0'
                        || (isEmsItem && !isEditableInternationalConceptPrice)
                        || isLockedOriginPrice;
                    facturacionEditItemServicePrecio.required = !facturacionEditItemServicePrecio.readOnly;
                }
                if (facturacionItemEditServiceIcon instanceof HTMLElement) {
                    const iconClass = resolvedItemServiceCode === 'SRVE-0'
                        ? 'fa-plane'
                        : (resolvedItemServiceCode === 'SRVE-5'
                            ? 'fa-inbox'
                            : (resolvedItemServiceCode === 'SRVE-7'
                                ? 'fa-file-contract'
                                : (resolvedItemServiceCode === 'SRVE-6' ? 'fa-stamp' : 'fa-box')));
                    facturacionItemEditServiceIcon.innerHTML = '<i class="fas ' + iconClass + '" aria-hidden="true"></i>';
                }
                if (facturacionEditItemEmsCodigoPaquete instanceof HTMLInputElement) {
                    const packageCodeFromItem = itemCode.match(/^SRVE-(?:2|3|4|11|12)\s*-\s*(.+)$/i)?.[1]?.trim() || '';
                    const packageCodeSource = String(trigger.dataset.itemCodigoPaquete || '').trim();
                    const packageCodeFromSource = packageCodeSource.match(/^SRVE-(?:2|3|4|11|12)\s*-\s*(.+)$/i)?.[1]?.trim()
                        || packageCodeSource;
                    facturacionEditItemEmsCodigoPaquete.value = packageCodeFromSource || packageCodeFromItem;
                    facturacionEditItemEmsCodigoPaquete.disabled = !isEmsItem;
                }
                if (facturacionEditItemEmsPeso instanceof HTMLInputElement) {
                    facturacionEditItemEmsPeso.value = trigger.dataset.itemPeso || '';
                    facturacionEditItemEmsPeso.disabled = !isEmsItem;
                }
                if (facturacionEditItemEmsPrecio instanceof HTMLInputElement) {
                    facturacionEditItemEmsPrecio.value = trigger.dataset.itemPrecio || '';
                    facturacionEditItemEmsPrecio.disabled = !isEmsItem;
                    facturacionEditItemEmsPrecio.readOnly = isLockedOriginPrice;
                }
                const genericPriceInput = document.getElementById('facturacionEditItemPrecio');
                const genericWeightInput = document.getElementById('facturacionEditItemPeso');
                if (genericPriceInput instanceof HTMLInputElement) {
                    genericPriceInput.disabled = isEmsItem;
                    genericPriceInput.readOnly = resolvedItemServiceCode === 'SRVE-0' || isLockedOriginPrice;
                }
                if (genericWeightInput instanceof HTMLInputElement) {
                    genericWeightInput.disabled = isEmsItem;
                }
                if (facturacionEditItemEmsDescripcion instanceof HTMLElement) {
                    facturacionEditItemEmsDescripcion.textContent = normalizedDescription || String(trigger.dataset.itemServicio || trigger.dataset.itemTitulo || 'Servicio internacional');
                }
                if (facturacionEditItemEmsEyebrow instanceof HTMLElement) {
                    facturacionEditItemEmsEyebrow.textContent = 'Datos del paquete ' + (packageServiceNames[resolvedServiceCode] || 'internacional');
                }
                if (facturacionEditItemDescripcionServicioLockedBox instanceof HTMLElement && (isServiceItem || isCodeItem)) {
                    const label = facturacionEditItemDescripcionServicioLockedBox.querySelector('.global-shortcut-description-lock__label');
                    if (label instanceof HTMLElement) {
                        label.textContent = 'Vista previa de la descripcion';
                    }
                }
                const descriptionFieldLabel = document.querySelector('[data-edit-field-key="descripcion_servicio"] > label');
                if (descriptionFieldLabel instanceof HTMLElement) {
                    descriptionFieldLabel.textContent = isServiceItem ? 'Descripcion del servicio' : 'Descripcion del item';
                }
                if (facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement) {
                    facturacionEditItemDescripcionServicioEditable.readOnly = resolvedItemServiceCode === 'SRVE-0' || isCasillaItem;
                }
                if (facturacionEditItemPackageServicePrefix instanceof HTMLElement) {
                    facturacionEditItemPackageServicePrefix.textContent = resolvedServiceCode + ' -';
                }

                Object.entries(summaryMap).forEach(([fieldId, value]) => {
                    const summary = document.getElementById(fieldId);
                    if (summary instanceof HTMLElement) {
                        summary.textContent = value || '-';
                    }
                });

                if (facturacionItemEditTitle instanceof HTMLElement) {
                    facturacionItemEditTitle.textContent = isEmsItem
                        ? 'Corregir paquete internacional antes de reenviar'
                        : (isServiceItem
                        ? 'Corregir servicio antes de reenviar'
                        : (groupedQuantity > 1
                        ? 'Editar grupo o separar unidades'
                        : 'Corregir cobro antes de reenviar'));
                }

                if (facturacionItemEditMessage instanceof HTMLElement) {
                    facturacionItemEditMessage.textContent = isLockedOriginPrice
                        ? (isPaqueteEmsOrigin
                            ? 'El precio del paquete EMS se calcula con el tarifario y no se puede cambiar. Puedes corregir los demás datos antes de reenviar.'
                            : (isDeliveryExpressOrigin
                                ? 'El precio de Delivery Express queda fijado por la tarifa cotizada y no se puede cambiar. Puedes corregir los demás datos antes de reenviar.'
                                : 'El precio del concepto facturable queda registrado al agregarlo y no se puede cambiar en el carrito. Puedes corregir la descripcion antes de reenviar.'))
                        : isEditableInternationalConceptPrice
                        ? 'Puedes editar el precio unitario de este paquete internacional antes de guardar.'
                        : isServiceItem
                        ? 'Revisa el precio y la descripcion usando el mismo formato con el que agregaste el servicio.'
                        : (isEmsItem
                        ? 'Actualiza los datos reales del paquete. El codigo combinado del servicio se conserva para el carrito.'
                        : (groupedQuantity > 1
                        ? 'Este registro representa varias unidades agrupadas. Aqui mismo puedes editar las ' + groupedQuantity + ' unidades de una vez, cada una con su propio codigo, descripcion y precio.'
                        : 'El codigo y el peso se conservan. Revisa el precio y la descripcion registrados al agregar este cobro.'));
                }

                if (facturacionItemEditSplitHint instanceof HTMLElement) {
                    facturacionItemEditSplitHint.classList.toggle('is-hidden', groupedQuantity <= 1 || isServiceItem);
                    facturacionItemEditSplitHint.textContent = isLockedOriginPrice
                        ? 'Este item esta agrupado. Si cambias la cantidad, separaremos las unidades y conservaremos el precio registrado para cada una.'
                        : 'Este item esta agrupado. Si cambias la cantidad a un valor menor que el total, separaremos esa parte en una nueva linea para que puedas darle otro detalle, precio o descripcion.';
                }
                if (facturacionItemEditSummary instanceof HTMLElement) {
                    facturacionItemEditSummary.classList.toggle('is-hidden', isServiceItem || isEmsItem || isCodeItem || (groupedQuantity > 1 && !isEmsItem));
                }
                if (facturacionItemEditPanel instanceof HTMLElement) {
                    facturacionItemEditPanel.classList.toggle('is-batch-edit', groupedQuantity > 1 && !isServiceItem);
                }
                if (facturacionItemEditBatch instanceof HTMLElement && facturacionItemEditSingleGrid instanceof HTMLElement) {
                    if (groupedQuantity > 1 && !isServiceItem) {
                        renderFacturacionGroupedEditBatch(trigger, groupedQuantity, isLockedOriginPrice);
                        facturacionItemEditBatch.classList.remove('is-hidden');
                        facturacionItemEditSingleGrid.classList.add('is-hidden');
                    } else {
                        facturacionItemEditBatch.innerHTML = '';
                        facturacionItemEditBatch.classList.add('is-hidden');
                        facturacionItemEditSingleGrid.classList.remove('is-hidden');
                    }
                }
                if (facturacionItemEditSubmit instanceof HTMLButtonElement) {
                    facturacionItemEditSubmit.textContent = isEmsItem
                        ? 'Guardar paquete'
                        : (isServiceItem
                        ? 'Guardar servicio'
                        : (groupedQuantity > 1
                        ? 'Guardar ' + groupedQuantity + ' items'
                        : 'Guardar cobro'));
                }

                facturacionItemEditModal.classList.add('is-open');
                facturacionItemEditModal.setAttribute('aria-hidden', 'false');

                window.setTimeout(() => {
                    const codeField = isEmsItem
                        ? facturacionEditItemEmsCodigoPaquete
                        : (isCasillaItem
                            ? facturacionEditItemCasillaTamano
                            : (isCodeItem
                                ? facturacionEditItemCodePrecio
                                : document.getElementById('facturacionEditItemCodigo')));
                    if (codeField instanceof HTMLInputElement || codeField instanceof HTMLSelectElement) {
                        codeField.focus();
                        if (codeField instanceof HTMLInputElement) {
                            codeField.select();
                        }
                    }
                }, 30);
            };

            const closeFacturacionItemEditModal = () => {
                if (!facturacionItemEditModal) {
                    return;
                }

                if (facturacionItemEditForm instanceof HTMLFormElement) {
                    facturacionItemEditForm.dataset.itemId = '';
                }
                if (facturacionItemEditSubmit instanceof HTMLButtonElement) {
                    facturacionItemEditSubmit.textContent = 'Guardar item';
                }
                if (facturacionItemEditBatch instanceof HTMLElement) {
                    facturacionItemEditBatch.innerHTML = '';
                    facturacionItemEditBatch.classList.add('is-hidden');
                }
                if (facturacionEditItemDescripcionServicioInput instanceof HTMLInputElement) {
                    facturacionEditItemDescripcionServicioInput.value = '';
                    facturacionEditItemDescripcionServicioInput.disabled = false;
                }
                if (facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement) {
                    facturacionEditItemDescripcionServicioEditable.value = '';
                    facturacionEditItemDescripcionServicioEditable.dataset.lockedPart = '';
                    facturacionEditItemDescripcionServicioEditable.dataset.baseDescription = '';
                    facturacionEditItemDescripcionServicioEditable.dataset.serviceCode = '';
                }
                if (facturacionEditItemDescripcionServicioLocked instanceof HTMLElement) {
                    facturacionEditItemDescripcionServicioLocked.textContent = '';
                }
                if (facturacionEditItemDescripcionServicioLockedBox instanceof HTMLElement) {
                    facturacionEditItemDescripcionServicioLockedBox.classList.add('is-hidden');
                }
                if (facturacionItemEditSingleGrid instanceof HTMLElement) {
                    facturacionItemEditSingleGrid.classList.remove('is-hidden');
                }
                if (facturacionItemEditSummary instanceof HTMLElement) {
                    facturacionItemEditSummary.classList.remove('is-hidden');
                }
                if (facturacionItemEditPanel instanceof HTMLElement) {
                    facturacionItemEditPanel.classList.remove('is-batch-edit');
                }
                if (facturacionItemEditEmsFields instanceof HTMLElement) {
                    facturacionItemEditEmsFields.classList.add('is-hidden');
                }
                if (facturacionItemEditCasillaFields instanceof HTMLElement) {
                    facturacionItemEditCasillaFields.classList.add('is-hidden');
                }
                if (facturacionEditItemCasillaTamano instanceof HTMLSelectElement) {
                    facturacionEditItemCasillaTamano.value = '';
                    facturacionEditItemCasillaTamano.required = false;
                }
                if (facturacionEditItemCasillaNumero instanceof HTMLInputElement) {
                    facturacionEditItemCasillaNumero.value = '';
                    facturacionEditItemCasillaNumero.required = false;
                }
                if (facturacionEditItemCasillaPago instanceof HTMLTextAreaElement) {
                    facturacionEditItemCasillaPago.value = '';
                    facturacionEditItemCasillaPago.required = false;
                }
                if (facturacionEditItemCasillaDescripcion instanceof HTMLInputElement) {
                    facturacionEditItemCasillaDescripcion.value = '';
                    facturacionEditItemCasillaDescripcion.disabled = true;
                }
                if (facturacionEditItemCasillaPreview instanceof HTMLElement) {
                    facturacionEditItemCasillaPreview.textContent = 'Servicio Casilla';
                }
                if (facturacionItemEditServiceSummary instanceof HTMLElement) {
                    facturacionItemEditServiceSummary.classList.add('is-hidden');
                }
                if (facturacionItemEditCodeSummary instanceof HTMLElement) {
                    facturacionItemEditCodeSummary.classList.add('is-hidden');
                }
                [facturacionEditItemCodeCodigo, facturacionEditItemCodeCantidad, facturacionEditItemCodePeso, facturacionEditItemCodePrecio].forEach((field) => {
                    if (field instanceof HTMLInputElement) {
                        field.value = '';
                    }
                });
                if (facturacionEditItemCodePrecio instanceof HTMLInputElement) {
                    facturacionEditItemCodePrecio.readOnly = false;
                }
                if (facturacionEditItemCodeTitulo instanceof HTMLElement) {
                    facturacionEditItemCodeTitulo.textContent = '-';
                }
                if (facturacionEditItemCodeDestinatario instanceof HTMLElement) {
                    facturacionEditItemCodeDestinatario.textContent = 'Sin destinatario';
                }
                if (facturacionItemEditModal instanceof HTMLElement) {
                    facturacionItemEditModal.classList.remove('is-ems-item');
                    facturacionItemEditModal.classList.remove('is-service-item', 'is-service-airline', 'is-service-casilla', 'is-code-item');
                }
                [facturacionEditItemEmsCodigoPaquete, facturacionEditItemEmsPeso, facturacionEditItemEmsPrecio].forEach((field) => {
                    if (field instanceof HTMLInputElement) {
                        field.value = '';
                        field.disabled = true;
                        field.readOnly = false;
                    }
                });
                const genericPriceInput = document.getElementById('facturacionEditItemPrecio');
                const genericWeightInput = document.getElementById('facturacionEditItemPeso');
                if (genericPriceInput instanceof HTMLInputElement) {
                    genericPriceInput.disabled = false;
                    genericPriceInput.readOnly = false;
                }
                if (genericWeightInput instanceof HTMLInputElement) {
                    genericWeightInput.disabled = false;
                }
                if (facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement) {
                    facturacionEditItemDescripcionServicioEditable.readOnly = false;
                }
                if (facturacionEditItemDescripcionServicioLockedBox instanceof HTMLElement) {
                    const label = facturacionEditItemDescripcionServicioLockedBox.querySelector('.global-shortcut-description-lock__label');
                    if (label instanceof HTMLElement) {
                        label.textContent = 'Servicio base';
                    }
                }

                facturacionItemEditModal.classList.remove('is-open');
                facturacionItemEditModal.setAttribute('aria-hidden', 'true');
            };

            const clearFacturacionScanSelection = () => {
                if (facturacionSelectedMatchTypeInput instanceof HTMLInputElement) {
                    facturacionSelectedMatchTypeInput.value = '';
                }
                if (facturacionSelectedMatchIdInput instanceof HTMLInputElement) {
                    facturacionSelectedMatchIdInput.value = '';
                }
            };

            const closeFacturacionScanSelectionModal = () => {
                if (!facturacionScanSelectionModal) {
                    return;
                }

                facturacionScanSelectionModal.classList.remove('is-open');
                facturacionScanSelectionModal.setAttribute('aria-hidden', 'true');
            };

            const closeFacturacionPaidSolicitudModal = (preserveRetry = false) => {
                if (!facturacionPaidSolicitudModal) {
                    return;
                }

                if (!preserveRetry && facturacionPaidSolicitudRetry) {
                    if (
                        facturacionPaidSolicitudRetry.type === 'concepto'
                        && facturacionPaidSolicitudRetry.form instanceof HTMLFormElement
                    ) {
                        facturacionPaidSolicitudRetry.form.dataset.confirmarReagregarCodigo = '';
                    }
                    facturacionPaidSolicitudRetry = null;
                }

                facturacionPaidSolicitudModal.classList.remove('is-open');
                facturacionPaidSolicitudModal.setAttribute('aria-hidden', 'true');
            };

            const openFacturacionPaidSolicitudModal = (payload) => {
                if (!facturacionPaidSolicitudModal) {
                    return;
                }

                const feedback = payload && payload.feedback ? payload.feedback : {};
                const existing = payload && payload.existing && typeof payload.existing === 'object' ? payload.existing : {};
                if (facturacionPaidSolicitudTitle instanceof HTMLElement) {
                    facturacionPaidSolicitudTitle.textContent = String(feedback.title || 'Paquete ya pagado o facturado');
                }
                if (facturacionPaidSolicitudMessage instanceof HTMLElement) {
                    facturacionPaidSolicitudMessage.textContent = String(feedback.message || 'Este paquete ya registra un pago o una factura. ¿Estás seguro de que deseas agregarlo al carrito? Puedes continuar si confirmas.');
                }

                const existingDetails = [
                    existing.codigo_orden ? 'Orden ' + String(existing.codigo_orden) : '',
                    existing.numero_factura ? 'Factura ' + String(existing.numero_factura) : '',
                    existing.estado_pago ? 'Pago: ' + String(existing.estado_pago) : '',
                    existing.estado_emision ? 'Estado: ' + String(existing.estado_emision) : '',
                ].filter(Boolean);
                if (facturacionPaidSolicitudExisting instanceof HTMLElement) {
                    facturacionPaidSolicitudExisting.textContent = existingDetails.join(' · ') || String(feedback.detail || 'Se encontró una venta anterior asociada a este registro.');
                }
                if (facturacionPaidSolicitudExistingBox instanceof HTMLElement) {
                    facturacionPaidSolicitudExistingBox.classList.toggle('is-hidden', existingDetails.length === 0 && !feedback.detail);
                }

                facturacionPaidSolicitudModal.classList.add('is-open');
                facturacionPaidSolicitudModal.setAttribute('aria-hidden', 'false');
                window.setTimeout(() => {
                    facturacionPaidSolicitudAccept?.focus();
                }, 30);
            };

            const openFacturacionScanSelectionModal = (payload) => {
                if (!facturacionScanSelectionModal || !facturacionScanSelectionList) {
                    return;
                }

                const choices = Array.isArray(payload && payload.choices) ? payload.choices : [];
                facturacionScanSelectionList.innerHTML = '';

                if (facturacionScanSelectionTitle instanceof HTMLElement && payload && payload.feedback) {
                    facturacionScanSelectionTitle.textContent = String(payload.feedback.title || 'Selecciona el registro correcto');
                }
                if (facturacionScanSelectionMessage instanceof HTMLElement && payload && payload.feedback) {
                    facturacionScanSelectionMessage.textContent = String(payload.feedback.message || 'El codigo aparece en varios modulos. Elige cual deseas agregar al carrito.');
                }

                choices.forEach((choice, index) => {
                    if (!choice || typeof choice !== 'object') {
                        return;
                    }

                    const optionButton = document.createElement('button');
                    optionButton.type = 'button';
                    optionButton.className = 'facturacion-scan-select__option';
                    optionButton.dataset.matchType = String(choice.type || '');
                    optionButton.dataset.matchId = String(choice.record_id || '');

                    const head = document.createElement('span');
                    head.className = 'facturacion-scan-select__option-head';

                    const title = document.createElement('span');
                    title.className = 'facturacion-scan-select__option-title';
                    title.textContent = String(choice.label || 'Registro');

                    const chip = document.createElement('span');
                    chip.className = 'facturacion-scan-select__option-chip';
                    chip.textContent = String(choice.match_source_label || 'Codigo');

                    const code = document.createElement('span');
                    code.className = 'facturacion-scan-select__option-code';
                    code.textContent = String(choice.code || payload.scan_code || '');

                    const meta = document.createElement('span');
                    meta.className = 'facturacion-scan-select__option-meta';
                    meta.textContent = 'Se agregara el registro encontrado en ' + String(choice.label || 'el modulo seleccionado') + '.';

                    head.appendChild(title);
                    head.appendChild(chip);
                    optionButton.appendChild(head);
                    optionButton.appendChild(code);
                    optionButton.appendChild(meta);

                    optionButton.addEventListener('click', async function () {
                        if (!(facturacionScanForm instanceof HTMLFormElement)) {
                            return;
                        }

                        if (facturacionSelectedMatchTypeInput instanceof HTMLInputElement) {
                            facturacionSelectedMatchTypeInput.value = String(choice.type || '');
                        }
                        if (facturacionSelectedMatchIdInput instanceof HTMLInputElement) {
                            facturacionSelectedMatchIdInput.value = String(choice.record_id || '');
                        }

                        closeFacturacionScanSelectionModal();
                        await submitFacturacionScanForm(facturacionScanForm, { preserveSelection: true });
                    });

                    facturacionScanSelectionList.appendChild(optionButton);

                    if (index === 0) {
                        window.setTimeout(() => {
                            optionButton.focus();
                        }, 30);
                    }
                });

                facturacionScanSelectionModal.classList.add('is-open');
                facturacionScanSelectionModal.setAttribute('aria-hidden', 'false');
            };

            const openFacturacionActionConfirm = (form) => {
                if (!facturacionActionConfirmModal || !facturacionActionConfirmTitle || !facturacionActionConfirmMessage || !facturacionActionConfirmAccept) {
                    form.submit();
                    return;
                }

                pendingConfirmForm = form;
                const isEmitAction = String(form.getAttribute('action') || '').includes(FACTURACION_EMIT_ACTION_PATH);
                facturacionActionConfirmTitle.textContent = form.dataset.confirmTitle || FACTURACION_CONFIRM_DEFAULTS.title;
                facturacionActionConfirmMessage.textContent = form.dataset.confirmMessage || FACTURACION_CONFIRM_DEFAULTS.message;
                if (facturacionActionConfirmNote && facturacionActionConfirmNoteBox) {
                    const hasCustomNote = form.hasAttribute('data-confirm-note');
                    const noteText = (form.dataset.confirmNote || '').trim();

                    if (!isEmitAction && hasCustomNote && noteText !== '') {
                        facturacionActionConfirmNote.textContent = noteText;
                        facturacionActionConfirmNoteBox.hidden = false;
                    } else {
                        facturacionActionConfirmNote.textContent = '';
                        facturacionActionConfirmNoteBox.hidden = true;
                    }
                }
                if (facturacionActionConfirmIcon) {
                    const iconClass = (form.dataset.confirmIcon || 'fa-circle-check').trim();
                    facturacionActionConfirmIcon.className = 'fas ' + iconClass;
                }
                if (facturacionActionConfirmQuantityBox && facturacionActionConfirmQuantityInput) {
                    const maxQuantity = Math.max(1, Number(form.dataset.removeItemQuantity || '1'));
                    const quantityField = form.querySelector('input[name="cantidad"]');
                    const initialQuantity = quantityField instanceof HTMLInputElement
                        ? Math.max(1, Math.min(maxQuantity, Number(quantityField.value || '1')))
                        : 1;

                    if (maxQuantity > 1) {
                        facturacionActionConfirmQuantityBox.classList.remove('is-hidden');
                        facturacionActionConfirmQuantityInput.min = '1';
                        facturacionActionConfirmQuantityInput.max = String(maxQuantity);
                        facturacionActionConfirmQuantityInput.value = String(initialQuantity);
                        if (facturacionActionConfirmQuantityHint instanceof HTMLElement) {
                            facturacionActionConfirmQuantityHint.textContent = 'Puedes quitar de 1 a ' + maxQuantity + ' unidades de esta linea.';
                        }
                    } else {
                        facturacionActionConfirmQuantityBox.classList.add('is-hidden');
                        facturacionActionConfirmQuantityInput.value = '1';
                        facturacionActionConfirmQuantityInput.removeAttribute('max');
                    }
                }
                facturacionActionConfirmAccept.textContent = form.dataset.confirmCta || 'Confirmar';
                const previewState = populateFacturacionEmitPreview(form);
                if (previewState) {
                    facturacionPreviewRestoreState = readCurrentFacturacionMonitorState();
                    publishFacturacionMonitorPreviewState(previewState);
                } else {
                    publishFacturacionMonitorAdsState();
                }
                facturacionActionConfirmModal.classList.add('is-open');
                facturacionActionConfirmModal.setAttribute('aria-hidden', 'false');

                window.setTimeout(() => {
                    if (facturacionActionConfirmQuantityBox && !facturacionActionConfirmQuantityBox.classList.contains('is-hidden') && facturacionActionConfirmQuantityInput) {
                        facturacionActionConfirmQuantityInput.focus();
                        facturacionActionConfirmQuantityInput.select();
                        return;
                    }

                    facturacionActionConfirmAccept.focus();
                }, 30);
            };

            const closeFacturacionActionConfirm = () => {
                pendingConfirmForm = null;

                if (!facturacionActionConfirmModal) {
                    return;
                }

                facturacionActionConfirmModal.classList.remove('is-open');
                facturacionActionConfirmModal.setAttribute('aria-hidden', 'true');
                if (facturacionActionConfirmQuantityBox) {
                    facturacionActionConfirmQuantityBox.classList.add('is-hidden');
                }
                if (facturacionActionConfirmQuantityInput) {
                    facturacionActionConfirmQuantityInput.value = '1';
                    facturacionActionConfirmQuantityInput.removeAttribute('max');
                }
                if (facturacionEmitPreviewBox instanceof HTMLElement) {
                    facturacionEmitPreviewBox.classList.add('is-hidden');
                }
                if (facturacionEmitPreviewGrid instanceof HTMLElement) {
                    facturacionEmitPreviewGrid.innerHTML = '';
                }
                if (facturacionEmitPreviewItems instanceof HTMLElement) {
                    facturacionEmitPreviewItems.innerHTML = '';
                }
                if (facturacionEmitPreviewItemsMeta instanceof HTMLElement) {
                    facturacionEmitPreviewItemsMeta.textContent = '0 items';
                }
                restoreFacturacionMonitorState();
            };

            openFacturacionShortcutBtn.addEventListener('click', openFacturacionShortcutModal);
            closeFacturacionShortcutBtn.addEventListener('click', closeFacturacionShortcutModal);

            facturacionShortcutModal.addEventListener('click', function (event) {
                const target = event.target;
                if (target instanceof HTMLElement && target.dataset.closeFacturacionModal === 'true') {
                    closeFacturacionShortcutModal();
                    return;
                }

                const openAddPanelTrigger = target instanceof HTMLElement
                    ? target.closest('[data-open-facturacion-add-panel="true"]')
                    : null;
                if (openAddPanelTrigger instanceof HTMLElement) {
                    openFacturacionAddPanel();
                }
            });

            bindFacturacionConfirmForms();
            bindFacturacionItemEditButtons();

            if (facturacionItemEditCancel) {
                facturacionItemEditCancel.addEventListener('click', closeFacturacionItemEditModal);
            }

            if (facturacionEditItemDescripcionServicioEditable instanceof HTMLTextAreaElement) {
                facturacionEditItemDescripcionServicioEditable.addEventListener('input', function () {
                    syncLockedDescriptionField(
                        facturacionEditItemDescripcionServicioInput,
                        facturacionEditItemDescripcionServicioEditable
                    );
                    syncFacturacionEditServiceDescriptionPreview();
                });
            }

            if (facturacionEditItemCasillaTamano instanceof HTMLSelectElement) {
                facturacionEditItemCasillaTamano.addEventListener('change', syncFacturacionEditCasillaDescription);
            }
            [facturacionEditItemCasillaNumero, facturacionEditItemCasillaPago].forEach((field) => {
                if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
                    field.addEventListener('input', syncFacturacionEditCasillaDescription);
                }
            });

            if (facturacionItemEditForm) {
                facturacionItemEditForm.addEventListener('submit', async function (event) {
                    event.preventDefault();

                    syncLockedDescriptionField(
                        facturacionEditItemDescripcionServicioInput,
                        facturacionEditItemDescripcionServicioEditable
                    );

                    const isCasillaEdit = facturacionItemEditCasillaFields instanceof HTMLElement
                        && !facturacionItemEditCasillaFields.classList.contains('is-hidden');
                    if (isCasillaEdit) {
                        syncFacturacionEditCasillaDescription();
                    }

                    const isServiceEdit = facturacionItemEditServiceSummary instanceof HTMLElement
                        && !facturacionItemEditServiceSummary.classList.contains('is-hidden');
                    if (isServiceEdit) {
                        const hiddenQuantity = document.getElementById('facturacionEditItemCantidad');
                        if (
                            facturacionEditItemServiceCantidad instanceof HTMLInputElement
                            && hiddenQuantity instanceof HTMLInputElement
                        ) {
                            const quantity = Math.max(1, Math.min(999, Number.parseInt(facturacionEditItemServiceCantidad.value || '1', 10) || 1));
                            facturacionEditItemServiceCantidad.value = String(quantity);
                            hiddenQuantity.value = String(quantity);
                        }
                        const genericPrice = document.getElementById('facturacionEditItemPrecio');
                        if (
                            facturacionEditItemServicePrecio instanceof HTMLInputElement
                            && genericPrice instanceof HTMLInputElement
                            && !facturacionEditItemServicePrecio.readOnly
                        ) {
                            genericPrice.value = facturacionEditItemServicePrecio.value;
                        }
                    }

                    const isCodeEdit = facturacionItemEditCodeSummary instanceof HTMLElement
                        && !facturacionItemEditCodeSummary.classList.contains('is-hidden');
                    if (isCodeEdit) {
                        const genericCode = document.getElementById('facturacionEditItemCodigo');
                        const genericPrice = document.getElementById('facturacionEditItemPrecio');
                        if (facturacionEditItemCodeCodigo instanceof HTMLInputElement && genericCode instanceof HTMLInputElement) {
                            genericCode.value = facturacionEditItemCodeCodigo.value.trim();
                        }
                        if (facturacionEditItemCodePrecio instanceof HTMLInputElement && genericPrice instanceof HTMLInputElement) {
                            genericPrice.value = facturacionEditItemCodePrecio.value;
                        }
                        const genericWeight = document.getElementById('facturacionEditItemPeso');
                        if (facturacionEditItemCodePeso instanceof HTMLInputElement && genericWeight instanceof HTMLInputElement) {
                            genericWeight.value = facturacionEditItemCodePeso.value;
                        }
                    }

                    if (!facturacionItemEditForm.reportValidity()) {
                        return;
                    }

                    if (facturacionItemEditSubmit instanceof HTMLButtonElement) {
                        facturacionItemEditSubmit.disabled = true;
                        facturacionItemEditSubmit.textContent = 'Guardando...';
                    }

                    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                    const csrfToken = tokenMeta instanceof HTMLMetaElement ? tokenMeta.content : '';

                    try {
                        const isBatchMode = facturacionItemEditBatch instanceof HTMLElement
                            && !facturacionItemEditBatch.classList.contains('is-hidden')
                            && facturacionItemEditBatch.querySelectorAll('[name^="entries["]').length > 0;
                        const actionUrl = isBatchMode
                            ? String(facturacionItemCustomizeGroupedRouteTemplate).replace(
                                '__ITEM__',
                                String((facturacionItemEditForm.dataset.itemId || '') || '')
                            )
                            : facturacionItemEditForm.action;
                        const formData = isBatchMode
                            ? new FormData()
                            : new FormData(facturacionItemEditForm);

                        if (isBatchMode && facturacionItemEditBatch instanceof HTMLElement) {
                            facturacionItemEditBatch.querySelectorAll('input, textarea').forEach((field) => {
                                if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement)) {
                                    return;
                                }
                                formData.append(field.name, field.value);
                            });
                        }

                        const response = await fetch(actionUrl, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: formData,
                            credentials: 'include',
                        });

                        const data = await response.json().catch(() => null);
                        if (!response.ok || !data || data.ok === false) {
                            const validationMessage = data && data.errors
                                ? Object.values(data.errors).flat()[0]
                                : '';
                            const message = data && data.feedback && data.feedback.detail
                                ? data.feedback.detail
                                : (validationMessage || 'No se pudo actualizar el item.');
                            throw new Error(message);
                        }

                        if (data.feedback) {
                            renderFacturacionShortcutFeedback(data.feedback);
                            renderFacturacionResultModal(data.feedback);
                        }

                        if (data.cart) {
                            applyFacturacionCartPayloadToUi(data.cart);
                        }

                        await syncFacturacionShortcutAfterMutation();
                        closeFacturacionItemEditModal();
                        facturacionDraftAutosaveEnabled = true;
                        if (typeof setAutosaveState === 'function') {
                            setAutosaveState('is-saved', 'Cambios guardados. Ya puedes reenviar.');
                        }
                    } catch (error) {
                        renderFacturacionShortcutFeedback({
                            type: 'error',
                            title: 'No se pudo actualizar el item',
                            message: 'La correccion no pudo guardarse.',
                            detail: String(error && error.message ? error.message : 'Ocurrio un error inesperado.'),
                        });
                    } finally {
                        if (facturacionItemEditSubmit instanceof HTMLButtonElement) {
                            facturacionItemEditSubmit.disabled = false;
                            facturacionItemEditSubmit.textContent = 'Guardar cambios';
                        }
                    }
                });
            }

            bindFacturacionScanForm();
            bindFacturacionConceptoForm();
            if (!window.__facturacionDelegatedScanBinding) {
                window.__facturacionDelegatedScanBinding = true;

                document.addEventListener('submit', function (event) {
                    const form = event.target instanceof HTMLFormElement
                        ? event.target
                        : null;

                    if (!form || form.id !== 'facturacionScanForm' || form.dataset.facturacionDelegatedRunning === 'true') {
                        return;
                    }

                    event.preventDefault();
                    form.dataset.facturacionDelegatedRunning = 'true';
                    submitFacturacionScanForm(form)
                        .finally(() => {
                            delete form.dataset.facturacionDelegatedRunning;
                        });
                }, true);
            }

            if (facturacionItemEditModal) {
                facturacionItemEditModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (target instanceof HTMLElement && target.dataset.closeFacturacionItemEdit === 'true') {
                        closeFacturacionItemEditModal();
                    }
                });
            }

            if (facturacionConceptoModal) {
                facturacionConceptoModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (target instanceof HTMLElement && target.dataset.closeFacturacionConcepto === 'true') {
                        closeFacturacionConceptoModal();
                    }
                });
            }

            if (facturacionConceptoModalCancel) {
                facturacionConceptoModalCancel.addEventListener('click', closeFacturacionConceptoModal);
            }

            if (facturacionScanSelectionCancel) {
                facturacionScanSelectionCancel.addEventListener('click', function () {
                    clearFacturacionScanSelection();
                    closeFacturacionScanSelectionModal();
                });
            }

            if (facturacionPaidSolicitudCancel) {
                facturacionPaidSolicitudCancel.addEventListener('click', closeFacturacionPaidSolicitudModal);
            }

            if (facturacionPaidSolicitudAccept) {
                facturacionPaidSolicitudAccept.addEventListener('click', async function () {
                    const retry = facturacionPaidSolicitudRetry;
                    closeFacturacionPaidSolicitudModal(true);
                    facturacionPaidSolicitudRetry = null;

                    if (retry && retry.type === 'concepto' && retry.form instanceof HTMLFormElement) {
                        retry.form.requestSubmit();
                        return;
                    }

                    if (retry && retry.type === 'scan' && retry.form instanceof HTMLFormElement) {
                        await submitFacturacionScanForm(retry.form, {
                            preserveSelection: true,
                            confirmDuplicate: true,
                        });
                        return;
                    }

                    if (facturacionScanForm instanceof HTMLFormElement) {
                        await submitFacturacionScanForm(facturacionScanForm, {
                            preserveSelection: true,
                            confirmDuplicate: true,
                        });
                    }
                });
            }

            if (facturacionScanSelectionModal) {
                facturacionScanSelectionModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (target instanceof HTMLElement && target.dataset.closeFacturacionScanSelect === 'true') {
                        clearFacturacionScanSelection();
                        closeFacturacionScanSelectionModal();
                    }
                });
            }

            if (facturacionPaidSolicitudModal) {
                facturacionPaidSolicitudModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (target instanceof HTMLElement && target.dataset.closeFacturacionPaidSolicitud === 'true') {
                        closeFacturacionPaidSolicitudModal();
                    }
                });
            }

            if (facturacionFlashFeedback && typeof facturacionFlashFeedback === 'object' && facturacionFlashFeedback.action !== 'consultar') {
                openFacturacionShortcutModal();

                if (facturacionFeedbackAlert instanceof HTMLElement) {
                    window.setTimeout(() => {
                        facturacionFeedbackAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }, 120);

                    window.setTimeout(() => {
                        facturacionFeedbackAlert.classList.add('is-dismissing');
                        window.setTimeout(() => {
                            facturacionFeedbackAlert.remove();
                        }, 260);
                    }, 5200);
                }
            }

            if (facturacionFlashFeedback && typeof facturacionFlashFeedback === 'object') {
                renderFacturacionResultModal(facturacionFlashFeedback);
            }

            if (
                facturacionFlashFeedback
                && typeof facturacionFlashFeedback === 'object'
                && facturacionFlashFeedback.action === 'consultar'
                && !isFacturacionResultDismissed(facturacionInitialFeedbackKey)
            ) {
                openFacturacionResultModal();
            }

            restoreFacturaBackgroundTracking();

            if (facturacionDownloadPdf && typeof facturacionDownloadPdf === 'object' && facturacionDownloadPdf.url) {
                const downloadKey = 'facturacion-pdf:' + (facturacionDownloadPdf.key || facturacionDownloadPdf.url);

                try {
                    if (!window.sessionStorage.getItem(downloadKey)) {
                        window.sessionStorage.setItem(downloadKey, '1');
                        window.setTimeout(() => {
                            triggerFacturacionPdfDownload(facturacionDownloadPdf.url, facturacionDownloadPdf.filename || '');
                        }, 180);
                    }
                } catch (error) {
                    window.setTimeout(() => {
                        triggerFacturacionPdfDownload(facturacionDownloadPdf.url, facturacionDownloadPdf.filename || '');
                    }, 180);
                }
            }

            if (
                facturacionQrData
                && typeof facturacionQrData === 'object'
                && (facturacionQrData.image_data || facturacionQrData.transaction_id)
                && (String(facturacionQrForceOpen || '') === '1' || !isFacturacionQrViewerDismissed(facturacionInitialQrKey))
            ) {
                updateFacturacionQrViewer(facturacionQrData, null);
                openFacturacionQrViewer(String(facturacionQrForceOpen || '') === '1');
            } else {
                publishFacturacionMonitorAdsState();
            }

            if (facturacionQrViewerClose) {
                facturacionQrViewerClose.addEventListener('click', closeFacturacionQrViewer);
            }
            if (facturacionQrViewer) {
                facturacionQrViewer.addEventListener('click', function (event) {
                    const target = event.target;
                    if (!(target instanceof HTMLElement)) {
                        return;
                    }
                    if (target.matches('[data-close-facturacion-qr]')) {
                        closeFacturacionQrViewer();
                    }
                });
            }
            const facturacionQrViewerManualForm = facturacionQrViewer
                ? facturacionQrViewer.querySelector('form.facturacion-qr-viewer__actions')
                : null;
            if (facturacionQrViewerManualForm instanceof HTMLFormElement) {
                facturacionQrViewerManualForm.addEventListener('submit', function (event) {
                    event.preventDefault();

                    if (facturacionQrPollingTimer) {
                        window.clearTimeout(facturacionQrPollingTimer);
                        facturacionQrPollingTimer = null;
                    }

                    pollFacturacionQrStatus();
                });
            }
            if (facturacionScanPanel instanceof HTMLDetailsElement && facturacionScanCodeInput instanceof HTMLInputElement) {
                facturacionScanPanel.addEventListener('toggle', function () {
                    if (!facturacionScanPanel.open) {
                        return;
                    }

                    window.setTimeout(() => {
                        facturacionScanCodeInput.focus();
                        facturacionScanCodeInput.select();
                    }, 40);
                });
            }
            if (facturacionResultModalClose) {
                facturacionResultModalClose.addEventListener('click', closeFacturacionResultModal);
            }
            if (facturacionResultModalAccept) {
                facturacionResultModalAccept.addEventListener('click', closeFacturacionResultModal);
            }
            if (facturacionResultModal) {
                facturacionResultModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (!(target instanceof HTMLElement)) {
                        return;
                    }
                    if (target.matches('[data-close-facturacion-result]')) {
                        closeFacturacionResultModal();
                    }
                });
            }

            if (facturacionBillingInlineForm) {
                let billingAutosavePromise = null;
                const billingFields = facturacionBillingInlineForm.querySelectorAll('input:not([data-billing-email-toggle]), select');
                const billingFrequentDemoSearchField = document.getElementById('facturacionBillingFrequentDemoSearch');
                const billingFrequentDemoResults = document.getElementById('facturacionBillingFrequentDemoResults');
                const billingDocumentTypeField = document.getElementById('facturacionBillingDocumentType');
                const billingDocumentTypeHiddenField = document.getElementById('facturacionBillingDocumentTypeHidden');
                const billingDocumentNumberField = document.getElementById('facturacionBillingDocumentNumber');
                const billingDocumentComplementField = document.getElementById('facturacionBillingDocumentComplement');
                const billingNameField = document.getElementById('facturacionBillingName');
                const billingEmailField = document.getElementById('facturacionBillingEmail');
                const billingEmailToggle = document.getElementById('facturacionBillingEmailToggle');
                let billingFrequentSearchTimeout = null;
                let billingFrequentSearchRequestId = 0;
                let billingFrequentSearchResults = [];

                const setAutosaveState = (state, message) => {
                    if (!facturacionAutosaveState) {
                        return;
                    }

                    facturacionAutosaveState.classList.remove('is-saving', 'is-saved', 'is-error');
                    if (state) {
                        facturacionAutosaveState.classList.add(state);
                    }
                    facturacionAutosaveState.textContent = message;
                };

                const submitBillingInlineForm = (targetForm = facturacionBillingInlineForm) => {
                    if (!(targetForm instanceof HTMLFormElement)) {
                        return Promise.resolve(false);
                    }

                    if (!facturacionDraftAutosaveEnabled) {
                        setAutosaveState('is-saved', 'Sin borrador activo. Agrega un item para iniciar una nueva facturacion.');
                        return Promise.resolve(true);
                    }

                    const formData = new FormData(targetForm);
                    setAutosaveState('is-saving', 'Guardando cambios...');

                    billingAutosavePromise = fetch(targetForm.action, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: formData,
                    })
                        .then((response) => response.json().catch(() => ({})).then((data) => ({ response, data })))
                        .then(({ response, data }) => {
                            if (!response.ok) {
                                if (response.status === 409 && data && data.code === 'cart_billing_locked') {
                                    window.clearTimeout(billingAutosaveTimeout);
                                    facturacionDraftAutosaveEnabled = false;
                                    setAutosaveState('is-error', 'La venta ya fue cerrada. Actualiza la página para iniciar otra.');
                                    return false;
                                }

                                throw new Error('No se pudo guardar');
                            }

                            if (data && data.draft_missing) {
                                facturacionDraftAutosaveEnabled = false;
                                setAutosaveState('is-saved', 'Sin borrador activo. Agrega un item para iniciar una nueva facturacion.');
                                return true;
                            }

                            facturacionDraftAutosaveEnabled = true;
                            setAutosaveState('is-saved', 'Cambios guardados. Ya puedes reenviar.');
                            return true;
                        })
                        .catch(() => {
                            setAutosaveState('is-error', 'No se pudieron guardar los cambios. Revisa los datos e intenta otra vez.');
                            return false;
                        });

                    return billingAutosavePromise;
                };

                const syncHiddenDocumentType = () => {
                    if (billingDocumentTypeHiddenField && billingDocumentTypeField) {
                        billingDocumentTypeHiddenField.value = billingDocumentTypeField.value || '';
                }
            };

                const syncControlTributarioRule = () => {
                    if (!(billingDocumentNumberField instanceof HTMLInputElement) || !(billingNameField instanceof HTMLInputElement)) {
                        return false;
                    }

                    const numero = String(billingDocumentNumberField.value || '').trim();
                    const mustLock = numero === '99002';
                    let changed = false;

                    if (mustLock) {
                        if (String(billingNameField.value || '').trim().toUpperCase() !== 'CONTROL TRIBUTARIO') {
                            billingNameField.value = 'CONTROL TRIBUTARIO';
                            changed = true;
                        }
                        billingNameField.readOnly = true;
                        billingNameField.setAttribute('aria-readonly', 'true');
                    } else {
                        billingNameField.readOnly = false;
                        billingNameField.setAttribute('aria-readonly', 'false');
                    }

                    return changed;
                };

                const inferDocumentTypeFromNumber = (rawValue) => {
                    const value = String(rawValue || '').trim().toUpperCase();
                    if (value === '') {
                        return '';
                    }

                    const compact = value.replace(/\s+/g, '');
                    const digitsOnly = compact.replace(/\D+/g, '');
                    const hasLetters = /[A-Z]/.test(compact);
                    const nitDocType = '5';

                    if (digitsOnly === '99002' || digitsOnly === '99001') {
                        return nitDocType;
                    }

                    // NIT usual: solo digitos y longitud alta
                    if (/^\d{9,15}$/.test(compact)) {
                        return nitDocType;
                    }

                    // CEX: prefijos tipicos de extranjero
                    if (/^(CEX|EXT|E-)/.test(compact)) {
                        return '2';
                    }

                    // CI: numerico corto
                    if (/^\d{5,8}$/.test(compact)) {
                        return '1';
                    }

                    // PAS: alfanumerico con letras (sin prefijos CEX)
                    if (/^[A-Z0-9]{6,12}$/.test(compact) && hasLetters) {
                        return '3';
                    }

                    // OD: fallback para formatos no estandar
                    return '4';
                };

                const syncComplementVisibility = () => {
                    const currentDocumentType = billingDocumentTypeField ? billingDocumentTypeField.value : '';
                    const shouldEnableComplement = ['1', '2'].includes(currentDocumentType);

                    if (billingDocumentComplementField) {
                        billingDocumentComplementField.disabled = !shouldEnableComplement;
                        billingDocumentComplementField.setAttribute('aria-disabled', shouldEnableComplement ? 'false' : 'true');
                    }

                    if (!shouldEnableComplement && billingDocumentComplementField) {
                        billingDocumentComplementField.value = '';
                    }
                };

                const syncBillingEmailMode = (shouldSubmit = false) => {
                    if (!(billingEmailField instanceof HTMLInputElement)) {
                        return;
                    }

                    const defaultEmail = String(billingEmailField.dataset.defaultEmail || 'safe@correos.gob.bo').trim().toLowerCase();
                    const useClientEmail = billingEmailToggle instanceof HTMLInputElement && billingEmailToggle.checked;

                    if (useClientEmail) {
                        billingEmailField.readOnly = false;
                        billingEmailField.setAttribute('aria-readonly', 'false');
                        if (String(billingEmailField.value || '').trim().toLowerCase() === defaultEmail) {
                            billingEmailField.value = '';
                        }
                        billingEmailField.focus();
                    } else {
                        billingEmailField.value = defaultEmail;
                        billingEmailField.readOnly = true;
                        billingEmailField.setAttribute('aria-readonly', 'true');
                    }

                    if (shouldSubmit) {
                        window.clearTimeout(billingAutosaveTimeout);
                        submitBillingInlineForm();
                    }
                };

                const renderFrequentBillingResults = (matches, emptyMessage = '') => {
                    if (!(billingFrequentDemoResults instanceof HTMLElement)) {
                        return;
                    }

                    if (!Array.isArray(matches) || matches.length === 0) {
                        billingFrequentDemoResults.innerHTML = emptyMessage !== ''
                            ? `<div class="small text-muted" style="padding:8px 2px;">${emptyMessage}</div>`
                            : '';
                        return;
                    }

                    billingFrequentDemoResults.innerHTML = matches.map((client) => {
                        const complementLabel = String(client.complemento_documento || '').trim() !== '' ? ` | Comp. ${client.complemento_documento}` : '';
                        const docLabel = String(client.tipo_documento_label || client.tipo_documento || '');

                        return `<button type="button" class="btn btn-sm btn-outline-primary" data-frequent-billing-pick="${client.id}" style="display:block; width:100%; text-align:left; margin-bottom:6px; white-space:normal;">
                            <strong>${client.numero_documento}</strong> | ${docLabel}${complementLabel}<br>
                            <span>${client.razon_social}</span>
                        </button>`;
                    }).join('');
                };

                const applyFrequentBillingClient = (selectedClient) => {
                    if (!selectedClient) {
                        return;
                    }

                    if (billingDocumentTypeField instanceof HTMLSelectElement) {
                        billingDocumentTypeField.value = selectedClient.tipo_documento;
                    }

                    if (billingDocumentNumberField instanceof HTMLInputElement) {
                        billingDocumentNumberField.value = selectedClient.numero_documento;
                    }

                    if (billingDocumentComplementField instanceof HTMLInputElement) {
                        billingDocumentComplementField.value = selectedClient.complemento_documento || '';
                    }

                    if (billingNameField instanceof HTMLInputElement) {
                        billingNameField.value = String(selectedClient.razon_social || '').toUpperCase();
                    }

                    if (billingEmailToggle instanceof HTMLInputElement) {
                        billingEmailToggle.checked = String(selectedClient.correo_facturacion || '').trim() !== '';
                    }

                    if (billingEmailField instanceof HTMLInputElement) {
                        billingEmailField.value = String(selectedClient.correo_facturacion || '').toLowerCase();
                    }

                    if (billingFrequentDemoSearchField instanceof HTMLInputElement) {
                        billingFrequentDemoSearchField.value = selectedClient.numero_documento;
                    }

                    syncHiddenDocumentType();
                    syncComplementVisibility();
                    syncControlTributarioRule();
                    syncBillingEmailMode(false);
                    syncEmitFormsWithBillingState();
                    window.clearTimeout(billingAutosaveTimeout);
                    submitBillingInlineForm();
                };

                const searchFrequentBillingClients = (query) => {
                    const normalizedQuery = String(query || '').trim();
                    if (normalizedQuery === '') {
                        billingFrequentSearchResults = [];
                        renderFrequentBillingResults([], '');
                        return;
                    }

                    if (normalizedQuery.length < 3) {
                        billingFrequentSearchResults = [];
                        renderFrequentBillingResults([], 'Escribe al menos 3 caracteres del documento para buscar.');
                        return;
                    }

                    const requestId = ++billingFrequentSearchRequestId;
                    const url = new URL(facturacionFrequentClientsSearchRoute, window.location.origin);
                    url.searchParams.set('q', normalizedQuery);

                    fetch(url.toString(), {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    })
                        .then((response) => response.json().catch(() => ({})).then((data) => ({ response, data })))
                        .then(({ response, data }) => {
                            if (requestId !== billingFrequentSearchRequestId) {
                                return;
                            }

                            if (!response.ok) {
                                throw new Error('No se pudo buscar clientes frecuentes.');
                            }

                            const results = Array.isArray(data.results) ? data.results : [];
                            billingFrequentSearchResults = results;
                            renderFrequentBillingResults(results, String(data.message || ''));
                        })
                        .catch(() => {
                            if (requestId !== billingFrequentSearchRequestId) {
                                return;
                            }

                            billingFrequentSearchResults = [];
                            renderFrequentBillingResults([], 'No se pudo consultar clientes frecuentes en este momento.');
                        });
                };

                billingFields.forEach((field) => {
                    field.addEventListener('input', function () {
                        syncEmitFormsWithBillingState();
                        window.clearTimeout(billingAutosaveTimeout);
                        billingAutosaveTimeout = window.setTimeout(submitBillingInlineForm, 450);
                    });

                    field.addEventListener('change', function () {
                        syncEmitFormsWithBillingState();
                        window.clearTimeout(billingAutosaveTimeout);
                        submitBillingInlineForm();
                    });
                });

                if (billingDocumentTypeField) {
                    billingDocumentTypeField.addEventListener('change', function () {
                        syncComplementVisibility();
                        syncEmitFormsWithBillingState();
                    });
                }

                if (billingDocumentNumberField) {
                    billingDocumentNumberField.addEventListener('input', function () {
                        if (!billingDocumentTypeField) {
                            return;
                        }

                        const inferredType = inferDocumentTypeFromNumber(billingDocumentNumberField.value);
                        if (inferredType !== '') {
                            billingDocumentTypeField.value = inferredType;
                            syncHiddenDocumentType();
                            syncComplementVisibility();
                        }

                        syncControlTributarioRule();
                        syncEmitFormsWithBillingState();
                    });
                }

                if (billingNameField) {
                    billingNameField.addEventListener('input', function () {
                        const upperName = String(billingNameField.value || '').toUpperCase();
                        if (billingNameField.value !== upperName) {
                            billingNameField.value = upperName;
                        }

                        if (billingNameField.readOnly) {
                            return;
                        }

                        if (!billingDocumentTypeField || !billingDocumentNumberField) {
                            return;
                        }

                        const numberEmpty = String(billingDocumentNumberField.value || '').trim() === '';
                        const rawName = String(billingNameField.value || '').trim().toUpperCase();

                        // Soporte cuando el usuario pega el documento en "Razon social"
                        if (!numberEmpty || rawName === '') {
                            return;
                        }

                        if (!/^[A-Z0-9-]{5,15}$/.test(rawName)) {
                            return;
                        }

                        const inferredType = inferDocumentTypeFromNumber(rawName);
                        if (inferredType !== '') {
                            billingDocumentTypeField.value = inferredType;
                            syncHiddenDocumentType();
                            syncComplementVisibility();
                        }

                        syncEmitFormsWithBillingState();
                    });
                }

                if (billingEmailField) {
                    billingEmailField.addEventListener('input', function () {
                        const normalizedEmail = String(billingEmailField.value || '').trim().toLowerCase();
                        if (billingEmailField.value !== normalizedEmail) {
                            billingEmailField.value = normalizedEmail;
                        }

                        syncEmitFormsWithBillingState();
                    });
                }

                if (billingEmailToggle) {
                    billingEmailToggle.addEventListener('change', function () {
                        syncBillingEmailMode(true);
                    });
                }

                if (billingFrequentDemoSearchField instanceof HTMLInputElement) {
                    billingFrequentDemoSearchField.addEventListener('input', function () {
                        const query = String(billingFrequentDemoSearchField.value || '').trim();
                        window.clearTimeout(billingFrequentSearchTimeout);
                        billingFrequentSearchTimeout = window.setTimeout(function () {
                            searchFrequentBillingClients(query);
                        }, 250);
                    });
                }

                if (billingFrequentDemoResults instanceof HTMLElement) {
                    billingFrequentDemoResults.addEventListener('click', function (event) {
                        const target = event.target;
                        if (!(target instanceof HTMLElement)) {
                            return;
                        }

                        const button = target.closest('[data-frequent-billing-pick]');
                        if (!(button instanceof HTMLElement)) {
                            return;
                        }

                        const selectedId = Number(button.dataset.frequentBillingPick || '0');
                        const selectedClient = billingFrequentSearchResults.find((client) => Number(client.id || '0') === selectedId);
                        if (!selectedClient) {
                            return;
                        }

                        applyFrequentBillingClient(selectedClient);
                        billingFrequentSearchResults = [];
                        renderFrequentBillingResults([], '');
                    });
                }

                if (facturacionBillingModeInput) {
                    facturacionBillingModeInput.value = 'con_datos';
                }
                if (facturacionInvoiceChannelInput) {
                    const initialChannel = String(facturacionInvoiceChannelInput.value || 'factura_electronica').toLowerCase();
                    facturacionInvoiceChannelInput.value = initialChannel === 'qr' ? 'qr' : 'factura_electronica';
                }
                if (facturacionAutoEmitInvoiceInput) {
                    facturacionAutoEmitInvoiceInput.value = String(facturacionAutoEmitInvoiceInput.value || '') === '0' ? '0' : '1';
                }
                const visibleInvoiceModes = new Set(Array.from(invoiceChannelButtons)
                    .map((button) => String(button.dataset.invoiceChannelChoice || '').toLowerCase())
                    .filter((mode) => ['factura_electronica', 'qr_factura', 'qr_solo', 't2p_factura'].includes(mode)));
                const storedInvoiceMode = facturacionQrPaymentMethodLocked ? '' : readStoredInvoiceMode();
                if (visibleInvoiceModes.has(storedInvoiceMode)) {
                    if (facturacionInvoiceChannelInput instanceof HTMLInputElement) {
                        facturacionInvoiceChannelInput.value = storedInvoiceMode === 'factura_electronica' ? 'factura_electronica' : 'qr';
                    }
                    if (facturacionAutoEmitInvoiceInput instanceof HTMLInputElement) {
                        facturacionAutoEmitInvoiceInput.value = storedInvoiceMode === 'qr_solo' ? '0' : '1';
                    }
                    invoiceChannelButtons.forEach((candidate) => {
                        if (candidate instanceof HTMLElement) {
                            candidate.classList.toggle('is-active', String(candidate.dataset.invoiceChannelChoice || '').toLowerCase() === storedInvoiceMode);
                        }
                    });
                } else {
                    const fallbackButton = Array.from(invoiceChannelButtons).find((button) => button.classList.contains('is-active'))
                        || invoiceChannelButtons[0];
                    const fallbackMode = String(fallbackButton?.dataset.invoiceChannelChoice || '').toLowerCase();
                    if (visibleInvoiceModes.has(fallbackMode)) {
                        if (facturacionInvoiceChannelInput instanceof HTMLInputElement) {
                            facturacionInvoiceChannelInput.value = fallbackMode === 'factura_electronica' ? 'factura_electronica' : 'qr';
                        }
                        if (facturacionAutoEmitInvoiceInput instanceof HTMLInputElement) {
                            facturacionAutoEmitInvoiceInput.value = fallbackMode === 'qr_solo' ? '0' : '1';
                        }
                        invoiceChannelButtons.forEach((candidate) => {
                            if (candidate instanceof HTMLElement) {
                                candidate.classList.toggle('is-active', candidate === fallbackButton);
                            }
                        });
                        storeInvoiceMode(fallbackMode);
                    }
                }

                invoiceChannelButtons.forEach((button) => {
                    if (!(button instanceof HTMLButtonElement)) {
                        return;
                    }
                    button.addEventListener('click', function () {
                        const mode = String(button.dataset.invoiceChannelChoice || '').toLowerCase();
                        if (!['factura_electronica', 'qr_factura', 'qr_solo', 't2p_factura'].includes(mode)) {
                            return;
                        }
                        const channel = mode === 'factura_electronica' ? 'factura_electronica' : 'qr';
                        const autoEmitInvoice = mode === 'qr_solo' ? '0' : '1';
                        storeInvoiceMode(mode);

                        const panel = button.closest('.global-shortcut-modal__panel');
                        const scopedInput = panel instanceof HTMLElement
                            ? panel.querySelector('#facturacionInvoiceChannelInput')
                            : facturacionInvoiceChannelInput;
                        const scopedAutoEmitInput = panel instanceof HTMLElement
                            ? panel.querySelector('#facturacionAutoEmitInvoiceInput')
                            : facturacionAutoEmitInvoiceInput;
                        const scopedButtons = panel instanceof HTMLElement
                            ? panel.querySelectorAll('[data-invoice-channel-choice]')
                            : invoiceChannelButtons;
                        const scopedForm = panel instanceof HTMLElement
                            ? panel.querySelector('#facturacionBillingInlineForm')
                            : facturacionBillingInlineForm;
                        const scopedMethod = scopedForm instanceof HTMLFormElement
                            ? scopedForm.querySelector('input[name="qr_payment_method"]')
                            : null;

                        if (scopedInput instanceof HTMLInputElement) {
                            scopedInput.value = channel;
                        }
                        if (scopedAutoEmitInput instanceof HTMLInputElement) {
                            scopedAutoEmitInput.value = autoEmitInvoice;
                        }
                        if (scopedMethod instanceof HTMLInputElement && !facturacionQrPaymentMethodLocked) {
                            scopedMethod.value = mode === 't2p_factura' ? 'T2P' : 'QRSIMPLE';
                        }

                        scopedButtons.forEach((candidate) => {
                            if (candidate instanceof HTMLElement) {
                                candidate.classList.toggle('is-active', candidate === button);
                            }
                        });

                        syncQrPaymentMethodForInvoiceMode(scopedForm instanceof HTMLFormElement ? scopedForm : facturacionBillingInlineForm);
                        syncEmitFormsWithBillingState(scopedForm instanceof HTMLFormElement ? scopedForm : facturacionBillingInlineForm);
                        window.clearTimeout(billingAutosaveTimeout);
                        submitBillingInlineForm(scopedForm instanceof HTMLFormElement ? scopedForm : facturacionBillingInlineForm);
                    });
                });

                syncHiddenDocumentType();
                syncComplementVisibility();
                syncBillingEmailMode(false);
                const controlTributarioAdjustedOnLoad = syncControlTributarioRule();
                syncQrPaymentMethodForInvoiceMode();
                syncEmitFormsWithBillingState();
                if (controlTributarioAdjustedOnLoad) {
                    window.clearTimeout(billingAutosaveTimeout);
                    submitBillingInlineForm();
                }
            }

                if (facturacionActionConfirmModal && facturacionActionConfirmCancel && facturacionActionConfirmAccept) {
                facturacionActionConfirmCancel.addEventListener('click', closeFacturacionActionConfirm);

                facturacionActionConfirmAccept.addEventListener('click', async function () {
                    if (!pendingConfirmForm) {
                        closeFacturacionActionConfirm();
                        return;
                    }

                    const form = pendingConfirmForm;
                    if (facturacionActionConfirmQuantityBox && !facturacionActionConfirmQuantityBox.classList.contains('is-hidden') && facturacionActionConfirmQuantityInput) {
                        const quantityField = form.querySelector('input[name="cantidad"]');
                        const maxQuantity = Math.max(1, Number(form.dataset.removeItemQuantity || '1'));
                        const resolvedQuantity = Math.max(1, Math.min(maxQuantity, Number(facturacionActionConfirmQuantityInput.value || '1')));

                        if (quantityField instanceof HTMLInputElement) {
                            quantityField.value = String(resolvedQuantity);
                        }
                    }
                    pendingConfirmForm = null;
                    facturacionActionConfirmModal.classList.remove('is-open');
                    facturacionActionConfirmModal.setAttribute('aria-hidden', 'true');
                    setFacturacionSubmittingState(form, true);
                    syncEmitFormsWithBillingState(form);

                    const isEmitAction = String(form.getAttribute('action') || '').includes('/facturacion/cart/emitir');
                    if (isEmitAction) {
                        const emitValidation = validateEmitBillingData(form);
                        if (!emitValidation.ok) {
                            setFacturacionSubmittingState(null, false);
                            if (emitValidation.feedback) {
                                renderFacturacionShortcutFeedback(emitValidation.feedback);
                            }
                            return;
                        }
                    }

                    if (form.dataset.requiresBillingSync === 'true') {
                        const scopedBillingForm = resolveScopedBillingForm(form);
                        const syncOk = await submitBillingInlineForm(scopedBillingForm instanceof HTMLFormElement ? scopedBillingForm : facturacionBillingInlineForm);
                        if (!syncOk) {
                            setFacturacionSubmittingState(null, false);
                            return;
                        }
                    }

                    const isCartMutationAction = String(form.getAttribute('action') || '').includes('/facturacion/cart/clear')
                        || String(form.getAttribute('action') || '').includes('/facturacion/cart/items/');

                    if (isEmitAction) {
                        try {
                            await submitFacturacionEmitForm(form);
                        } catch (error) {
                            publishFacturacionMonitorEmitResultState({
                                title: 'No se pudo emitir',
                                message: 'La venta no pudo completar el flujo de facturacion.',
                            }, null, false);
                            renderFacturacionShortcutFeedback({
                                type: 'error',
                                title: 'No se pudo completar la emision',
                                message: 'La venta no pudo completar el flujo de facturacion.',
                                detail: String(error && error.message ? error.message : 'Ocurrio un error inesperado.'),
                            });
                        } finally {
                            setFacturacionSubmittingState(null, false);
                        }

                        return;
                    }

                    if (isCartMutationAction) {
                        try {
                            await submitFacturacionCartMutationForm(form);
                        } catch (error) {
                            renderFacturacionShortcutFeedback({
                                type: 'warning',
                                title: 'No se pudo actualizar el carrito',
                                message: 'La accion no pudo completarse.',
                                detail: String(error && error.message ? error.message : 'Ocurrio un error inesperado.'),
                            });
                        } finally {
                            setFacturacionSubmittingState(null, false);
                        }

                        return;
                    }

                    form.submit();
                });

                facturacionActionConfirmModal.addEventListener('click', function (event) {
                    const target = event.target;
                    if (target instanceof HTMLElement && target.dataset.closeFacturacionConfirm === 'true') {
                        closeFacturacionActionConfirm();
                    }
                });
            }

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && facturacionActionConfirmModal && facturacionActionConfirmModal.classList.contains('is-open')) {
                    if (isFacturacionSubmitting) {
                        return;
                    }
                    closeFacturacionActionConfirm();
                    return;
                }

                if (event.key === 'Escape' && facturacionScanSelectionModal && facturacionScanSelectionModal.classList.contains('is-open')) {
                    if (isFacturacionSubmitting) {
                        return;
                    }
                    clearFacturacionScanSelection();
                    closeFacturacionScanSelectionModal();
                    return;
                }

                if (event.key === 'Escape' && facturacionPaidSolicitudModal && facturacionPaidSolicitudModal.classList.contains('is-open')) {
                    if (isFacturacionSubmitting) {
                        return;
                    }
                    closeFacturacionPaidSolicitudModal();
                    return;
                }

                if (event.key === 'Escape' && facturacionItemEditModal && facturacionItemEditModal.classList.contains('is-open')) {
                    closeFacturacionItemEditModal();
                    return;
                }

                if (event.key === 'Escape' && facturacionConceptoModal && facturacionConceptoModal.classList.contains('is-open')) {
                    closeFacturacionConceptoModal();
                    return;
                }

                if (event.key === 'Escape' && facturacionQrViewer && facturacionQrViewer.classList.contains('is-open')) {
                    closeFacturacionQrViewer();
                    return;
                }

                if (event.key === 'Escape' && facturacionShortcutModal.classList.contains('is-open')) {
                    if (isFacturacionSubmitting) {
                        return;
                    }
                    closeFacturacionShortcutModal();
                }
            });

            window.addEventListener('pageshow', function () {
                setFacturacionSubmittingState(null, false);
                restoreFacturaBackgroundTracking();
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initializeFacturacionShortcut, { once: true });
        } else {
            initializeFacturacionShortcut();
        }
    </script>
@endif


@endonce







