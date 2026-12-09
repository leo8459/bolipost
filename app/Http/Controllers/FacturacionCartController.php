<?php

namespace App\Http\Controllers;

use App\Exceptions\FacturacionScanConflictException;
use App\Exceptions\FacturacionCartRemoteException;
use App\Exceptions\FacturacionSolicitudConfirmationRequired;
use App\Models\ConceptoFacturacion;
use App\Services\FacturacionCartService;
use App\Services\FacturacionClienteFrecuenteService;
use App\Services\SitraIpsClient;
use App\Support\FacturacionModePolicy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacturacionCartController extends Controller
{
    public function shortcut(Request $request): \Illuminate\View\View
    {
        $this->authorizeFacturacionAccess($request->user('web'));

        return view('partials.facturacion-shortcut');
    }

    public function searchFrequentClients(Request $request, FacturacionClienteFrecuenteService $frequentClients): JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        if ($query === '') {
            return response()->json([
                'ok' => true,
                'results' => [],
                'message' => '',
            ]);
        }

        if (mb_strlen($query) < 3) {
            return response()->json([
                'ok' => true,
                'results' => [],
                'message' => 'Escribe al menos 3 caracteres del documento para buscar.',
            ]);
        }

        $results = $frequentClients->searchByDocument($query)
            ->map(function ($client) {
                return [
                    'id' => (int) $client->id,
                    'tipo_documento' => (string) $client->tipo_documento,
                    'tipo_documento_label' => $client->tipoDocumentoLabel(),
                    'numero_documento' => (string) $client->numero_documento,
                    'complemento_documento' => (string) ($client->complemento_documento ?? ''),
                    'razon_social' => (string) $client->razon_social,
                    'correo_facturacion' => (string) ($client->correo_facturacion ?? ''),
                    'ultima_venta_id' => (int) ($client->ultima_venta_id ?? 0),
                    'usos' => (int) ($client->usos ?? 0),
                ];
            })
            ->values();

        return response()->json([
            'ok' => true,
            'results' => $results,
            'message' => $results->isEmpty()
                ? 'No encontramos clientes guardados con ese documento. Puedes continuar manualmente y lo guardaremos al emitir.'
                : '',
        ]);
    }

    public function updateBillingData(Request $request, FacturacionCartService $service, FacturacionModePolicy $modePolicy)
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $validated = $request->validate([
            'cart_id' => ['nullable', 'integer', 'min:1'],
            'modalidad_facturacion' => ['nullable', 'in:con_datos,sin_cliente'],
            'canal_emision' => ['nullable', 'in:factura_electronica,qr'],
            'qr_payment_method' => ['nullable', Rule::in(['QRSIMPLE', 'T2P'])],
            'tipo_documento' => ['nullable', 'string', 'max:20', Rule::in(array_keys(\App\Models\Cliente::tiposDocumentoIdentidad()))],
            'numero_documento' => ['nullable', 'string', 'max:80'],
            'complemento_documento' => ['nullable', 'string', 'max:30'],
            'razon_social' => ['nullable', 'string', 'max:255'],
            'correo_facturacion' => ['nullable', 'email', 'max:50'],
        ]);

        $qrPaymentMethod = strtoupper(trim((string) ($validated['qr_payment_method'] ?? 'QRSIMPLE')));
        unset($validated['qr_payment_method']);
        if (($validated['canal_emision'] ?? null) !== 'qr') {
            $qrPaymentMethod = 'QRSIMPLE';
        }

        if (($validated['canal_emision'] ?? null) === 'factura_electronica') {
            $this->authorizeFacturacionMode($user, $modePolicy, 'efectivo');
        } elseif (($validated['canal_emision'] ?? null) === 'qr') {
            $qrModeAllowed = $qrPaymentMethod === 'T2P'
                ? $modePolicy->allows($user, 'tarjeta_nfc')
                : $modePolicy->allowsAnyQr($user);
            if (! $qrModeAllowed) {
                throw ValidationException::withMessages([
                    'canal_emision' => $qrPaymentMethod === 'T2P'
                        ? 'Tarjeta NFC no está habilitada para este usuario.'
                        : 'Tu rol no tiene habilitado ningun modo de cobro por QR.',
                ]);
            }
        }

        $cartId = isset($validated['cart_id']) ? (int) $validated['cart_id'] : null;
        try {
            $cart = $service->updateDraftBillingData($user, $validated, $cartId);
        } catch (FacturacionCartRemoteException $e) {
            return $this->remoteFailureResponse($request, $e, 'guardar');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'cart_id' => $cart?->id,
                'draft_missing' => $cart === null,
            ]);
        }

        return back()->with(
            'success',
            $cart
                ? 'Datos de facturacion actualizados.'
                : 'No habia un borrador activo. Agrega un item para iniciar una nueva venta.'
        );
    }

    public function removeItem(Request $request, int $itemId, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);
        $validated = $request->validate([
            'cantidad' => ['nullable', 'integer', 'min:1', 'max:999'],
            'current_quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        $cantidad = isset($validated['cantidad']) ? max(1, (int) $validated['cantidad']) : null;
        $currentQuantity = isset($validated['current_quantity']) ? max(1, (int) $validated['current_quantity']) : null;

        try {
            $cart = $service->removeItem($user, $itemId, $cantidad, $currentQuantity);

            $feedback = [
                'type' => 'success',
                'title' => 'Item actualizado',
                'message' => $cantidad !== null && $cantidad > 1
                    ? 'Se quitaron ' . $cantidad . ' unidades del carrito.'
                    : 'El item fue retirado correctamente.',
                'detail' => 'Puedes seguir agregando items o emitir la factura.',
                'action' => 'remove_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'cart' => $this->buildCartPayload($cart),
                ]);
            }

            return back()->with('success', 'Item eliminado del borrador de facturacion.');
        } catch (ModelNotFoundException) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo quitar el item',
                'message' => 'No se encontro el item que querias quitar.',
                'detail' => 'Actualiza el carrito e intenta nuevamente.',
                'action' => 'remove_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 404);
            }

            return back()->with('error', 'No se encontro el item que querias quitar.');
        }
    }

    public function updateItem(Request $request, int $itemId, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:120'],
            'codigo_paquete' => ['nullable', 'string', 'max:120'],
            'titulo' => ['required', 'string', 'max:255'],
            'nombre_servicio' => ['nullable', 'string', 'max:255'],
            'nombre_destinatario' => ['nullable', 'string', 'max:255'],
            'contenido' => ['nullable', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:255'],
            'peso' => ['nullable', 'numeric', 'min:0'],
            'precio' => ['required', 'numeric', 'min:0'],
            'cantidad' => ['nullable', 'integer', 'min:1', 'max:999'],
            'actividad_economica' => ['nullable', 'string', 'max:6'],
            'codigo_sin' => ['nullable', 'string', 'max:50'],
            'codigo_producto' => ['nullable', 'string', 'max:50'],
            'descripcion_servicio' => ['nullable', 'string', 'max:255'],
            'unidad_medida' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $payload = $validated;
            $cantidad = max(1, (int) ($payload['cantidad'] ?? 1));
            $codigoServicio = strtoupper((string) preg_replace('/(?:\.\d+|\s*-.*)?$/', '', trim((string) ($payload['codigo'] ?? ''))));
            if (in_array($codigoServicio, ['SRVE-5', 'SRVE-7', 'SRVE-8'], true)) {
                $cantidad = 1;
            }
            $payload['monto_base'] = (float) $payload['precio'];
            $payload['cantidad'] = $cantidad;
            $payload['total_linea'] = round((float) $payload['precio'] * $cantidad, 2);
            $payload['precio'] = (float) $payload['precio'];

            if (preg_match('/^(SRVE-(?:2|3|4|11|12))(?:\.\d+|\s*-)/i', trim((string) $payload['codigo']), $matches)) {
                $codigoPaquete = trim((string) ($payload['codigo_paquete'] ?? ''));
                if ($codigoPaquete === '' || (float) ($payload['peso'] ?? 0) <= 0 || (float) $payload['precio'] <= 0) {
                    throw ValidationException::withMessages([
                        'codigo_paquete' => 'El paquete internacional requiere codigo, peso y precio mayor que 0.',
                    ]);
                }

                $payload['cantidad'] = 1;
                $payload['total_linea'] = round((float) $payload['precio'], 2);
                $payload['codigo_paquete'] = $codigoPaquete;
                $payload['codigo'] = strtoupper($matches[1]) . '-' . $codigoPaquete;
                $payload['codigo_producto'] = $payload['codigo'];
                $payload['codigo_detalle_enviado'] = $payload['codigo'];
                $payload['codigo_producto_fiscal'] = $payload['codigo'];
            }

            $resultado = $service->reviseDraftItem($user, $itemId, $payload);
            $separoLinea = (bool) ($resultado['split'] ?? false);
            $cantidadSeparada = max(0, (int) ($resultado['split_quantity'] ?? 0));

            $feedback = [
                'type' => 'success',
                'title' => $separoLinea ? 'Item separado y actualizado' : 'Item actualizado',
                'message' => $separoLinea
                    ? 'Se creo una linea independiente para este ajuste.'
                    : 'El item del borrador fue corregido.',
                'detail' => $separoLinea
                    ? 'Se separo ' . $cantidadSeparada . ' unidad(es) con el nuevo detalle y el resto quedo agrupado en la linea original.'
                    : 'Ya puedes revisar los cambios y reintentar la emision.',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'cart' => $this->buildCartPayload($resultado['cart'] ?? null),
                ]);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (ModelNotFoundException) {
            $feedback = [
                'type' => 'error',
                'title' => 'No se pudo actualizar el item',
                'message' => 'No se encontro el item que querias corregir.',
                'detail' => 'Vuelve a abrir el acceso rapido y revisa el borrador.',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 404);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (\InvalidArgumentException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'Codigo de paquete duplicado',
                'message' => 'No se pudo guardar el paquete porque su codigo ya esta en uso.',
                'detail' => $e->getMessage(),
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }
    }

    public function clear(Request $request, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $cart = $service->clearDraftCart($user);

        $feedback = [
            'type' => $cart ? 'success' : 'info',
            'title' => $cart ? 'Carrito vaciado' : 'Carrito ya vacio',
            'message' => $cart ? 'Se eliminaron todos los items del borrador.' : 'No habia items en el carrito borrador.',
            'detail' => $cart
                ? 'Puedes volver a agregar items cuando lo necesites.'
                : 'Agrega un item para iniciar una nueva facturacion.',
            'action' => 'clear_cart',
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'feedback' => $feedback,
            ]);
        }

        return back()->with(
            $cart ? 'success' : 'info',
            $cart ? 'Carrito borrador vaciado correctamente.' : 'No habia items en el carrito borrador.'
        );
    }

    public function explodeItem(Request $request, int $itemId, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        try {
            $cart = $service->explodeDraftItemIntoSingleUnits($user, $itemId);

            $feedback = [
                'type' => 'success',
                'title' => 'Grupo desglosado',
                'message' => 'El item agrupado se separo en lineas individuales.',
                'detail' => 'Ahora puedes editar solo las lineas que realmente cambian sin hacerlo una por una desde el grupo.',
                'action' => 'explode_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'cart' => $this->buildCartPayload($cart),
                ]);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (ModelNotFoundException) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo desglosar',
                'message' => 'No encontramos el item agrupado que querias separar.',
                'detail' => 'Actualiza el carrito e intenta nuevamente.',
                'action' => 'explode_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 404);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (\RuntimeException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo desglosar',
                'message' => 'El item no pudo separarse en lineas individuales.',
                'detail' => trim($e->getMessage()),
                'action' => 'explode_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }
    }

    public function customizeGroupedItem(Request $request, int $itemId, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:2', 'max:50'],
            'entries.*.codigo' => ['required', 'string', 'max:120'],
            'entries.*.descripcion_servicio' => ['nullable', 'string', 'max:255'],
            'entries.*.precio' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $cart = $service->customizeGroupedDraftItemUnits($user, $itemId, (array) ($validated['entries'] ?? []));

            $feedback = [
                'type' => 'success',
                'title' => 'Grupo actualizado',
                'message' => 'Solo se separaron las unidades que realmente cambiaste.',
                'detail' => 'Las unidades sin cambios se mantienen agrupadas y solo las editadas pasan a su propia linea.',
                'action' => 'customize_grouped_item',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'cart' => $this->buildCartPayload($cart),
                ]);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (ModelNotFoundException) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No encontramos el grupo',
                'message' => 'El item agrupado ya no esta disponible.',
                'detail' => 'Actualiza el carrito e intenta nuevamente.',
                'action' => 'customize_grouped_item',
            ];

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 404);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (\RuntimeException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo individualizar',
                'message' => 'No logramos guardar todos los espacios del grupo.',
                'detail' => trim($e->getMessage()),
                'action' => 'customize_grouped_item',
            ];

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }
    }

    public function scanAdd(Request $request, FacturacionCartService $service, SitraIpsClient $ipsClient): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);
        $expectsJson = $request->expectsJson() || $request->wantsJson() || $request->ajax();

        try {
            $validated = $request->validate([
                'scan_code' => ['required', 'string', 'max:120'],
                'selected_match_type' => ['nullable', 'string', 'in:contrato,ordinario,certificado,interno,ems,solicitud_ems'],
                'selected_match_id' => ['nullable', 'integer', 'min:1'],
                'confirmar_reagregar' => ['nullable', 'boolean'],
            ]);

            $resultado = $service->addScannedItemByCode(
                $user,
                $ipsClient,
                (string) $validated['scan_code'],
                isset($validated['selected_match_type']) ? (string) $validated['selected_match_type'] : null,
                isset($validated['selected_match_id']) ? (int) $validated['selected_match_id'] : null,
                (bool) ($validated['confirmar_reagregar'] ?? false)
            );
            $item = (array) ($resultado['item'] ?? []);
            $cart = $resultado['cart'] ?? null;
            $cantidadItem = max(1, (int) ($item['cantidad'] ?? 1));
            $cantidadDetalle = $cantidadItem > 1 ? ' Cantidad actual en carrito: x' . $cantidadItem . '.' : '';

            $feedback = [
                'type' => 'success',
                'title' => 'Item agregado al carrito',
                'message' => trim((string) ($item['label'] ?? 'Paquete')) . ' agregado correctamente.',
                'detail' => 'Codigo detectado: ' . trim((string) ($item['code'] ?? 'SIN CODIGO')) . '.' . $cantidadDetalle . ' Ya puedes seguir escaneando o emitir la factura.',
                'action' => 'scan_add',
            ];

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'item' => $item,
                    'cart' => $this->buildCartPayload($cart),
                ]);
            }

            return back()
                ->with('facturacion_feedback', $feedback)
                ->with('facturacion_scanner_open', true);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'Codigo invalido',
                'message' => 'No se recibio un codigo valido para agregar al carrito.',
                'detail' => $e->validator->errors()->first('scan_code') ?: 'La solicitud no contiene un codigo escaneado valido.',
                'action' => 'scan_add',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        } catch (FacturacionSolicitudConfirmationRequired $e) {
            $existing = $e->existing();
            $itemLabel = trim($e->itemLabel()) ?: 'Solicitud';
            $itemCode = $e->solicitudCodigo() ?: trim((string) ($validated['scan_code'] ?? ''));
            $isSolicitud = str_starts_with(mb_strtolower($itemLabel), 'solicitud');
            $subject = ($isSolicitud ? 'La ' : 'El ') . mb_strtolower($itemLabel);
            $addPronoun = $isSolicitud ? 'agregarla' : 'agregarlo';
            $details = array_values(array_filter([
                !empty($existing['codigo_orden']) ? 'Orden ' . trim((string) $existing['codigo_orden']) : null,
                !empty($existing['numero_factura']) ? 'Factura ' . trim((string) $existing['numero_factura']) : null,
            ]));
            $feedback = [
                'type' => 'warning',
                'title' => $isSolicitud ? 'Solicitud ya pagada o facturada' : 'Paquete ya pagado o facturado',
                'message' => $subject . ($itemCode !== '' ? ' ' . $itemCode : '') . ' ya registra un pago o una factura. ¿Estás seguro de que deseas ' . $addPronoun . ' al carrito? Puedes continuar si confirmas.',
                'detail' => $details !== [] ? implode(' · ', $details) : trim($e->getMessage()),
                'action' => 'scan_add_confirm_duplicate',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'requires_confirmation' => true,
                    'item_codigo' => $itemCode,
                    'item_tipo' => $itemLabel,
                    'solicitud_codigo' => $isSolicitud ? $itemCode : null,
                    'existing' => $existing,
                    'feedback' => $feedback,
                ], 409);
            }

            return back()
                ->withInput()
                ->with('facturacion_feedback', $feedback)
                ->with('facturacion_scanner_open', true);
        } catch (FacturacionScanConflictException $e) {
            Log::warning('Escaneo con multiples coincidencias en facturacion.', [
                'user_id' => $user?->id,
                'scan_code' => (string) ($validated['scan_code'] ?? ''),
                'expects_json' => $expectsJson,
                'matches' => $e->matches(),
            ]);

            $feedback = [
                'type' => 'warning',
                'title' => 'Selecciona el registro correcto',
                'message' => 'El codigo aparece en varios modulos y necesita una seleccion manual.',
                'detail' => trim($e->getMessage()),
                'action' => 'scan_add_select',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'requires_selection' => true,
                    'feedback' => $feedback,
                    'choices' => $e->matches(),
                    'scan_code' => (string) ($validated['scan_code'] ?? ''),
                ], 409);
            }

            return back()
                ->withInput()
                ->with('facturacion_feedback', $feedback)
                ->with('facturacion_scanner_open', true);
        } catch (\RuntimeException $e) {
            Log::warning('No se pudo agregar codigo al carrito de facturacion.', [
                'user_id' => $user?->id,
                'scan_code' => (string) ($validated['scan_code'] ?? ''),
                'expects_json' => $expectsJson,
                'error' => $e->getMessage(),
            ]);

            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo agregar el codigo',
                'message' => 'El escaneo no pudo agregarse al carrito de Facturacion.',
                'detail' => trim($e->getMessage()),
                'action' => 'scan_add',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 422);
            }

            return back()
                ->withInput()
                ->with('facturacion_feedback', $feedback)
                ->with('facturacion_scanner_open', true);
        } catch (\Throwable $e) {
            Log::error('Error inesperado al agregar codigo al carrito de facturacion.', [
                'user_id' => $user?->id,
                'scan_code' => (string) ($validated['scan_code'] ?? ''),
                'expects_json' => $expectsJson,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $feedback = [
                'type' => 'error',
                'title' => 'No se pudo agregar el codigo',
                'message' => 'Ocurrio un error inesperado al agregar el paquete al carrito de Facturacion.',
                'detail' => 'Revisa storage/logs/laravel.log para ver el motivo exacto del rechazo.',
                'action' => 'scan_add',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 500);
            }

            return back()
                ->withInput()
                ->with('facturacion_feedback', $feedback)
                ->with('facturacion_scanner_open', true);
        }
    }

    public function emitir(
        Request $request,
        FacturacionCartService $service,
        FacturacionClienteFrecuenteService $frequentClients,
        FacturacionModePolicy $modePolicy
    ): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $billingSnapshot = $request->validate([
            'cart_id' => ['nullable', 'integer', 'min:1'],
            'modalidad_facturacion' => ['nullable', 'in:con_datos,sin_cliente'],
            'canal_emision' => ['required', 'in:factura_electronica,qr'],
            'qr_payment_method' => ['nullable', Rule::in(['QRSIMPLE', 'T2P'])],
            'tipo_documento' => ['nullable', 'string', 'max:20', Rule::in(array_keys(\App\Models\Cliente::tiposDocumentoIdentidad()))],
            'numero_documento' => ['nullable', 'string', 'max:80'],
            'complemento_documento' => ['nullable', 'string', 'max:30'],
            'razon_social' => ['nullable', 'string', 'max:255'],
            'correo_facturacion' => ['nullable', 'email', 'max:50'],
        ]);
        $qrPaymentMethod = strtoupper(trim((string) ($billingSnapshot['qr_payment_method'] ?? 'QRSIMPLE')));
        unset($billingSnapshot['qr_payment_method']);
        if (!in_array($qrPaymentMethod, ['QRSIMPLE', 'T2P'], true)) {
            $qrPaymentMethod = 'QRSIMPLE';
        }
        if (($billingSnapshot['canal_emision'] ?? null) !== 'qr') {
            $qrPaymentMethod = 'QRSIMPLE';
        }
        $autoEmitInvoice = $qrPaymentMethod === 'T2P'
            || (
                $request->has('auto_emit_invoice')
                    ? $request->boolean('auto_emit_invoice')
                    : strtolower((string) ($billingSnapshot['canal_emision'] ?? 'factura_electronica')) !== 'qr'
            );
        $requiresFiscalData = ($billingSnapshot['canal_emision'] ?? null) !== 'qr' || $autoEmitInvoice;
        if ($requiresFiscalData) {
            $missingBillingFields = [];
            if (trim((string) ($billingSnapshot['numero_documento'] ?? '')) === '') {
                $missingBillingFields['numero_documento'] = 'El campo numero de documento es obligatorio.';
            }
            if (trim((string) ($billingSnapshot['razon_social'] ?? '')) === '') {
                $missingBillingFields['razon_social'] = 'El campo razon social es obligatorio.';
            }
            if ($missingBillingFields !== []) {
                throw ValidationException::withMessages($missingBillingFields);
            }
        }
        $requestedCartId = isset($billingSnapshot['cart_id']) ? (int) $billingSnapshot['cart_id'] : null;
        $mode = $modePolicy->modeFor((string) $billingSnapshot['canal_emision'], $autoEmitInvoice, $qrPaymentMethod);
        $this->authorizeFacturacionMode($user, $modePolicy, $mode);

        $billingSnapshot = array_filter($billingSnapshot, static fn ($value) => $value !== null);
        if ($billingSnapshot !== []) {
            try {
                $service->updateDraftBillingData($user, $billingSnapshot, $requestedCartId);
                Log::debug('Snapshot de facturacion sincronizado antes de emitir.', [
                    'user_id' => $user?->id,
                    'canal_emision' => $billingSnapshot['canal_emision'] ?? null,
                ]);
            } catch (FacturacionCartRemoteException $e) {
                Log::warning('No se pudo sincronizar snapshot de facturacion antes de emitir.', [
                    'user_id' => $user?->id,
                    'upstream_status' => $e->httpStatus(),
                    'upstream_code' => $e->upstreamCode(),
                    'connection_failure' => $e->isConnectionFailure(),
                ]);

                return $this->remoteFailureResponse($request, $e, 'emitir');
            } catch (\Throwable $e) {
                Log::warning('No se pudo sincronizar snapshot de facturacion antes de emitir.', [
                    'user_id' => $user?->id,
                    'error_type' => class_basename($e),
                ]);

                $feedback = $this->buildRuntimeFeedback(
                    'No se pudo sincronizar los datos fiscales antes de emitir. Corrige el formulario y vuelve a intentar.',
                    'emitir'
                );

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => false,
                        'feedback' => $feedback,
                    ], 422);
                }

                return back()->with('facturacion_feedback', $feedback);
            }
        }

        $draft = null;
        try {
            if ($requestedCartId !== null && $requestedCartId > 0) {
                $draft = $service->fetchVentaById($user, $requestedCartId);
            } else {
                $ctx = $service->getRemoteContextForUser($user);
                $draft = $ctx['draft'] ?? null;
            }
            Log::debug('Inicio de emision de facturacion.', [
                'user_id' => $user?->id,
                'requested_cart_id' => $requestedCartId,
                'cart_id' => data_get($draft, 'id'),
                'canal_emision' => data_get($draft, 'canal_emision'),
                'items_count' => is_countable(data_get($draft, 'items', [])) ? count(data_get($draft, 'items', [])) : 0,
            ]);
            $draftItems = collect($draft?->items ?? []);
            if ($draftItems->isEmpty()) {
                $feedback = [
                    'type' => 'warning',
                    'title' => 'Carrito vacío',
                    'message' => 'Agrega al menos un ítem antes de emitir la factura.',
                    'detail' => 'No se envió ninguna solicitud de emisión porque el borrador no tiene ítems.',
                    'action' => 'emitir',
                ];

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => false,
                        'feedback' => $feedback,
                    ], 422);
                }

                return back()->with('facturacion_feedback', $feedback);
            }
            $unpricedInternationalPackages = $draftItems->filter(function ($item) {
                $originType = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');
                if ($originType !== ltrim(\App\Models\ConceptoFacturacion::class, '\\')) {
                    return false;
                }

                $serviceCode = trim((string) data_get($item, 'resumen_origen.codigo_servicio', ''));
                if (!preg_match('/^SRVE-[0-9]+/i', $serviceCode)) {
                    $serviceCode = (string) data_get($item, 'codigo', '');
                }
                preg_match('/^SRVE-[0-9]+/i', trim($serviceCode), $serviceCodeMatch);
                if (!in_array(strtoupper($serviceCodeMatch[0] ?? ''), ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'], true)) {
                    return false;
                }

                $unitPrice = data_get($item, 'monto_base');
                if (!is_numeric($unitPrice)) {
                    $unitPrice = data_get($item, 'precio', 0);
                }

                return (float) $unitPrice <= 0;
            });
            if ($unpricedInternationalPackages->isNotEmpty()) {
                $pendingCodes = $unpricedInternationalPackages
                    ->map(fn ($item) => trim((string) data_get($item, 'resumen_origen.codigo_paquete', data_get($item, 'codigo', 'paquete internacional'))))
                    ->filter()
                    ->take(5)
                    ->implode(', ');
                $feedback = [
                    'type' => 'warning',
                    'title' => 'Precio pendiente',
                    'message' => 'Completa un precio unitario mayor que Bs 0,00 para cada paquete internacional antes de emitir.',
                    'detail' => $pendingCodes !== ''
                        ? 'Abre Editar en el carrito y guarda el precio de: ' . $pendingCodes . '.'
                        : 'Abre Editar en el carrito y completa el precio unitario pendiente.',
                    'action' => 'emitir',
                ];

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => false,
                        'feedback' => $feedback,
                    ], 422);
                }

                return back()->with('facturacion_feedback', $feedback);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo confirmar el carrito antes de emitir.', [
                'user_id' => $user?->id,
                'message' => $e->getMessage(),
            ]);
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo confirmar el carrito',
                'message' => 'No se envió ninguna solicitud de emisión porque no se pudo verificar el borrador exacto.',
                'detail' => 'Actualiza el carrito e intenta nuevamente.',
                'action' => 'emitir',
            ];

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 503);
            }

            return back()->with('facturacion_feedback', $feedback);
        }

        $targetCartId = (int) data_get($draft, 'id', 0);
        if ($targetCartId <= 0) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo identificar el carrito',
                'message' => 'No se envió ninguna solicitud de emisión porque el borrador no tiene un identificador válido.',
                'detail' => 'Actualiza el carrito e intenta nuevamente.',
                'action' => 'emitir',
            ];

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }

        try {
            $emissionSnapshot = $billingSnapshot;
            $emissionSnapshot['qr_payment_method'] = $qrPaymentMethod;
            $resultado = $service->emitirBorrador($user, $emissionSnapshot, $targetCartId);
            $frequentClients->rememberFacturadaCart(data_get($resultado, 'carrito'));
            $respuesta = (array) ($resultado['respuesta'] ?? []);
            $feedback = $this->buildBridgeFeedback($respuesta, 'emitir');
            $redirect = back()->with('facturacion_feedback', $feedback);

            $qrPayload = $this->extractQrSessionData(
                $respuesta,
                (string) data_get($resultado, 'carrito.codigo_orden', ''),
                strtolower(trim((string) data_get($resultado, 'carrito.canal_emision', ''))) === 'qr',
                (float) data_get($resultado, 'carrito.total', 0)
            );
            if ($qrPayload !== null) {
                Log::debug('Facturacion QR detectado en respuesta de emision.', [
                    'user_id' => $user->id,
                    'cart_id' => data_get($resultado, 'carrito.id'),
                    'transaction_id' => $qrPayload['transaction_id'] ?? '',
                    'payment_status' => $qrPayload['payment_status'] ?? '',
                    'has_image_data' => !empty($qrPayload['image_data']),
                ]);

                $redirect
                    ->with('facturacion_qr_data', $qrPayload)
                    ->with('facturacion_qr_auto_emit_invoice', $autoEmitInvoice ? '1' : '0');
            }

            $pdfUrl = $this->normalizeSefePublicUrl(trim((string) data_get($respuesta, 'factura.pdfUrl', '')));
            $downloadPdf = null;
            if ($pdfUrl !== '' && strtoupper((string) ($respuesta['estado'] ?? '')) === 'FACTURADA') {
                $downloadPdf = [
                    'url' => $this->signaturePdfUrl($pdfUrl, data_get($resultado, 'carrito')),
                    'filename' => basename((string) parse_url($pdfUrl, PHP_URL_PATH)),
                    'key' => (string) ($respuesta['codigoOrden'] ?? $resultado['carrito']->codigo_orden ?? now()->timestamp),
                ];
                $redirect->with('facturacion_download_pdf', $downloadPdf);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'qr_data' => $qrPayload,
                    'download_pdf' => $downloadPdf,
                    'auto_emit_invoice' => $autoEmitInvoice ? '1' : '0',
                    'cart' => [
                        'id' => data_get($resultado, 'carrito.id'),
                        'estado' => data_get($resultado, 'carrito.estado'),
                        'estado_pago' => data_get($resultado, 'carrito.estado_pago'),
                        'estado_emision' => data_get($resultado, 'carrito.estado_emision'),
                        'codigo_orden' => data_get($resultado, 'carrito.codigo_orden'),
                        'qr_transaction_id' => data_get($resultado, 'carrito.qr_transaction_id'),
                        'canal_emision' => data_get($resultado, 'carrito.canal_emision'),
                        'qhantuy_payment_method' => data_get($resultado, 'carrito.qhantuy_payment_method', 'QRSIMPLE'),
                        'auto_emit_invoice' => $autoEmitInvoice ? '1' : '0',
                    ],
                ]);
            }

            return $redirect;
        } catch (FacturacionCartRemoteException $e) {
            return $this->remoteFailureResponse($request, $e, 'emitir');
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $this->buildRuntimeFeedback($e->getMessage(), 'emitir'),
                ], 422);
            }

            return back()->with('facturacion_feedback', $this->buildRuntimeFeedback($e->getMessage(), 'emitir'));
        }
    }

    public function consultar(
        Request $request,
        FacturacionCartService $service,
        FacturacionClienteFrecuenteService $frequentClients,
        FacturacionModePolicy $modePolicy
    ): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        try {
            $codigoSeguimiento = trim((string) $request->input('codigo_seguimiento', ''));
            $cartId = $request->integer('cart_id') ?: null;
            // A status poll may trigger the automatic invoice after a QR payment.
            // QR uses its role permission; NFC requires the user's individual permission.
            $autoEmitInvoice = $request->boolean('auto_emit_invoice')
                && ($modePolicy->allows($user, 'qr_factura') || $modePolicy->allows($user, 'tarjeta_nfc'));
            $retryUncertainFiscalOrder = $request->boolean('reintentar_si_no_encontrada');
            if ($retryUncertainFiscalOrder && !$autoEmitInvoice) {
                throw new \RuntimeException('Tu usuario no tiene permiso para reintentar la factura de esta venta.');
            }
            if ($retryUncertainFiscalOrder && !$cartId) {
                throw new \RuntimeException('No se identificó el carrito original para verificar la factura.');
            }
            $allowPendingRetry = !$request->expectsJson();
            if ($cartId !== null) {
                $resultado = $service->consultarEstadoEmision(
                    $user,
                    $cartId,
                    $autoEmitInvoice,
                    $allowPendingRetry,
                    $retryUncertainFiscalOrder
                );
                $respuesta = (array) ($resultado['respuesta'] ?? []);
            } elseif ($codigoSeguimiento !== '') {
                $respuesta = (array) $service->consultarVentaSeguimiento($user, $codigoSeguimiento);
                $resultado = ['carrito' => null, 'respuesta' => $respuesta];
            } else {
                $resultado = $service->consultarEstadoEmision($user, null, $autoEmitInvoice, $allowPendingRetry);
                $respuesta = (array) ($resultado['respuesta'] ?? []);
            }

            $frequentClients->rememberFacturadaCart(data_get($resultado, 'carrito'));
            $feedback = $this->buildBridgeFeedback($respuesta, 'consultar');
            $redirect = back()->with('facturacion_feedback', $feedback);

            $qrPayload = $this->extractQrSessionData(
                $respuesta,
                (string) data_get($resultado, 'carrito.codigo_orden', $codigoSeguimiento),
                strtolower(trim((string) data_get($resultado, 'carrito.canal_emision', ''))) === 'qr',
                (float) data_get($resultado, 'carrito.total', 0)
            );
            if ($this->shouldShowQrSessionData($qrPayload)) {
                Log::debug('Facturacion QR detectado en consulta de estado.', [
                    'user_id' => $user->id,
                    'cart_id' => data_get($resultado, 'carrito.id'),
                    'codigo_seguimiento' => $codigoSeguimiento,
                    'transaction_id' => $qrPayload['transaction_id'] ?? '',
                    'payment_status' => $qrPayload['payment_status'] ?? '',
                    'has_image_data' => !empty($qrPayload['image_data']),
                ]);

                $redirect
                    ->with('facturacion_qr_data', $qrPayload)
                    ->with('facturacion_qr_auto_emit_invoice', $autoEmitInvoice ? '1' : '0');
            }

            $pdfUrl = $this->normalizeSefePublicUrl(trim((string) data_get($respuesta, 'factura.pdfUrl', '')));
            $downloadPdf = null;
            if ($pdfUrl !== '' && strtoupper((string) ($respuesta['estado'] ?? '')) === 'FACTURADA') {
                $downloadPdf = [
                    'url' => $this->signaturePdfUrl($pdfUrl, data_get($resultado, 'carrito')),
                    'filename' => basename((string) parse_url($pdfUrl, PHP_URL_PATH)),
                    'key' => (string) ($respuesta['codigoOrden'] ?? data_get($resultado, 'carrito.codigo_orden', now()->timestamp)),
                ];
                $redirect->with('facturacion_download_pdf', $downloadPdf);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'qr_data' => $qrPayload,
                    'download_pdf' => $downloadPdf,
                    'auto_emit_invoice' => $autoEmitInvoice ? '1' : '0',
                    'cart' => [
                        'id' => data_get($resultado, 'carrito.id'),
                        'estado' => data_get($resultado, 'carrito.estado'),
                        'estado_pago' => data_get($resultado, 'carrito.estado_pago'),
                        'estado_emision' => data_get($resultado, 'carrito.estado_emision'),
                        'codigo_orden' => data_get($resultado, 'carrito.codigo_orden'),
                        'qr_transaction_id' => data_get($resultado, 'carrito.qr_transaction_id'),
                        'canal_emision' => data_get($resultado, 'carrito.canal_emision'),
                        'auto_emit_invoice' => $autoEmitInvoice ? '1' : '0',
                    ],
                ]);
            }

            return $redirect;
        } catch (FacturacionCartRemoteException $e) {
            return $this->remoteFailureResponse($request, $e, 'consultar');
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $this->buildRuntimeFeedback($e->getMessage(), 'consultar'),
                ], 422);
            }

            return back()->with('facturacion_feedback', $this->buildRuntimeFeedback($e->getMessage(), 'consultar'));
        }
    }

    public function verQr(Request $request, FacturacionCartService $service, FacturacionModePolicy $modePolicy): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);

        $cartId = $request->integer('cart_id');
        if ($cartId <= 0) {
            $feedback = $this->buildRuntimeFeedback('No se indico la venta QR que deseas visualizar.', 'consultar');

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }

        try {
            $resultado = $service->consultarEstadoEmision($user, $cartId, false, false);
            $cart = $resultado['carrito'] ?? null;
            $respuesta = (array) ($resultado['respuesta'] ?? []);

            if (!$cart) {
                throw new \RuntimeException('No se encontro la venta QR solicitada.');
            }

            $qrPayload = $this->extractQrSessionData(
                $respuesta,
                (string) ($cart->codigo_orden ?? ''),
                strtolower(trim((string) ($cart->canal_emision ?? ''))) === 'qr',
                (float) ($cart->total ?? 0)
            );
            $shouldOpenQrViewer = $this->shouldShowQrSessionData($qrPayload);
            $cartPaymentMethod = strtoupper(trim((string) ($cart->qhantuy_payment_method ?? 'QRSIMPLE')));
            $canAutoEmitInvoice = $cartPaymentMethod === 'T2P'
                ? $modePolicy->allows($user, 'tarjeta_nfc')
                : $modePolicy->allows($user, 'qr_factura');
            $autoEmitInvoice = $shouldOpenQrViewer && $canAutoEmitInvoice;

            $feedback = $this->buildBridgeFeedback($respuesta, 'consultar');

            if ($shouldOpenQrViewer) {
                $feedback = [
                    'type' => 'info',
                    'title' => 'QR actualizado',
                    'message' => 'Se consulto el estado actual del QR y se mostro para continuar con el cobro.',
                    'detail' => $autoEmitInvoice
                        ? 'Si el cliente paga mientras este visor sigue abierto, continuaremos automaticamente con la factura electronica.'
                        : 'El estado del pago se consultara, pero este rol no tiene habilitada la emision automatica de factura despues del pago QR.',
                    'action' => 'ver_qr',
                ];
            }

            if ($request->expectsJson()) {
                $cartPayload = $this->buildCartPayload($cart) ?? [];
                $cartPayload['auto_emit_invoice'] = $autoEmitInvoice ? '1' : '0';

                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'qr_data' => $qrPayload,
                    'cart' => $cartPayload,
                ]);
            }

            $redirect = back()->with('facturacion_feedback', $feedback);

            if ($shouldOpenQrViewer) {
                $redirect
                    ->with('facturacion_qr_data', $qrPayload)
                    ->with('facturacion_qr_auto_emit_invoice', $autoEmitInvoice ? '1' : '0')
                    ->with('facturacion_qr_force_open', '1');
            }

            return $redirect;
        } catch (\RuntimeException $e) {
            $feedback = $this->buildRuntimeFeedback($e->getMessage(), 'consultar');

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'feedback' => $feedback], 422);
            }

            return back()->with('facturacion_feedback', $feedback);
        }
    }

    public function abrirCaja(Request $request, FacturacionCartService $service): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);
        Log::info('FacturacionCartController abrirCaja start', [
            'user_id' => $user->id,
            'sucursal_id' => $user->sucursal_id,
        ]);

        try {
            $resultado = $service->abrirCaja($user);

            return back()->with('facturacion_feedback', [
                'type' => 'success',
                'title' => 'Caja abierta',
                'message' => $resultado['mensaje'] ?: 'Ya puedes emitir facturas desde el acceso rapido.',
                'detail' => 'Estado actual: ' . ($resultado['estado'] ?: 'ABIERTA'),
                'action' => 'caja_abrir',
            ]);
        } catch (\RuntimeException $e) {
            Log::warning('FacturacionCartController abrirCaja failed', [
                'user_id' => $user->id,
                'sucursal_id' => $user->sucursal_id,
                'error' => $e->getMessage(),
            ]);
            return back()->with('facturacion_feedback', [
                'type' => 'error',
                'title' => 'No se pudo abrir caja',
                'message' => 'Revisa la configuracion de sucursal/punto de venta y vuelve a intentar.',
                'detail' => trim($e->getMessage()),
                'action' => 'caja_abrir',
            ]);
        }
    }

    public function cerrarCaja(Request $request, FacturacionCartService $service): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);
        $validated = $request->validate([
            'monto_cierre_declarado' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            try {
                $service->clearDraftCart($user);
            } catch (\Throwable $draftError) {
                Log::info('No se pudo limpiar el borrador antes del cierre de caja.', [
                    'user_id' => $user->id,
                    'error' => $draftError->getMessage(),
                ]);
            }

            $montoCierreDeclarado = array_key_exists('monto_cierre_declarado', $validated)
                && $validated['monto_cierre_declarado'] !== null
                ? (float) $validated['monto_cierre_declarado']
                : 0.0;

            $resultado = $service->cerrarCaja($user, $montoCierreDeclarado);

            return back()->with('facturacion_feedback', [
                'type' => 'success',
                'title' => 'Caja cerrada',
                'message' => $resultado['mensaje'] ?: 'La caja diaria se cerro correctamente.',
                'detail' => 'Estado actual: ' . ($resultado['estado'] ?: 'CERRADA'),
                'action' => 'caja_cerrar',
            ]);
        } catch (\RuntimeException $e) {
            return back()->with('facturacion_feedback', [
                'type' => 'error',
                'title' => 'No se pudo cerrar caja',
                'message' => 'No fue posible completar el cierre diario.',
                'detail' => trim($e->getMessage()),
                'action' => 'caja_cerrar',
            ]);
        }
    }

    private function buildBridgeFeedback(array $respuesta, string $action): array
    {
        $isT2P = strtoupper(trim((string) data_get($respuesta, 'payment_method', data_get($respuesta, 'qr_data.payment_method', 'QRSIMPLE')))) === 'T2P';
        $paymentLabel = $isT2P ? 'tarjeta sin contacto' : 'QR';

        if ((string) data_get($respuesta, 'code', '') === 'qr_checkout_failed') {
            return [
                'type' => 'error',
                'title' => $isT2P ? 'No se pudo iniciar el cobro NFC' : 'No se pudo generar el QR',
                'message' => 'La misma venta sigue guardada. Reintenta el cobro desde esta venta; no crees otra venta.',
                'detail' => trim((string) data_get($respuesta, 'provider_message', '')),
                'action' => $action,
            ];
        }

        if ((string) data_get($respuesta, 'code', '') === 'qr_amount_mismatch') {
            return [
                'type' => 'warning',
                'title' => 'Cobro bloqueado por diferencia de monto',
                'message' => 'No completes este cobro: Qhantuy informó un importe distinto al carrito.',
                'detail' => trim((string) data_get($respuesta, 'message', 'Verifica el estado de la referencia antes de volver a intentar.')),
                'action' => $action,
            ];
        }

        if ((string) data_get($respuesta, 'code', '') === 'qr_payment_method_conflict') {
            return [
                'type' => 'warning',
                'title' => 'Hay otro cobro pendiente',
                'message' => trim((string) data_get($respuesta, 'message', 'Esta venta ya tiene una orden de cobro activa.')),
                'detail' => 'Actualiza el estado de esa orden. Cuando termine sin pago, podrás iniciar otro cobro con QR o NFC.',
                'action' => $action,
            ];
        }

        $estado = strtoupper(trim((string) ($respuesta['estado'] ?? '')));
        if (in_array($estado, ['EMITIENDO', 'EMISION_INCIERTA'], true)) {
            return [
                'type' => 'info',
                'title' => 'Factura en verificación',
                'message' => 'SAFE está consultando la misma orden en SEFE.',
                'detail' => trim((string) ($respuesta['mensaje'] ?? '')),
                'action' => $action,
            ];
        }
        $estadoPago = strtolower(trim((string) (
            data_get($respuesta, 'estado_pago')
            ?? data_get($respuesta, 'payment_status')
            ?? ''
        )));
        $mensaje = trim((string) ($respuesta['mensaje'] ?? ''));
        $razon = trim((string) ($respuesta['razon'] ?? ''));
        $numeroFactura = trim((string) (
            data_get($respuesta, 'factura.nroFactura')
            ?? data_get($respuesta, 'factura.numeroFactura')
            ?? data_get($respuesta, 'nroFactura')
            ?? data_get($respuesta, 'numeroFactura')
            ?? data_get($respuesta, 'consultaSefe.nroFactura')
            ?? ''
        ));
        $codigoOrden = trim((string) (
            data_get($respuesta, 'codigoOrden')
            ?? data_get($respuesta, 'internal_code')
            ?? data_get($respuesta, 'codigo_orden')
            ?? ''
        ));
        $codigoSeguimiento = trim((string) (
            data_get($respuesta, 'codigoSeguimiento')
            ?? data_get($respuesta, 'transaction_id')
            ?? data_get($respuesta, 'id')
            ?? ''
        ));
        $pdfUrl = $this->normalizeSefePublicUrl(trim((string) (
            data_get($respuesta, 'factura.pdfUrl')
            ?? data_get($respuesta, 'urlPdf')
            ?? ''
        )));
        $autoFacturaError = trim((string) data_get($respuesta, 'auto_factura_error', ''));
        $isQrFlow = $estado === 'NO_APLICA'
            || trim((string) (
                data_get($respuesta, 'transaction_id')
                ?? data_get($respuesta, 'payment_status')
                ?? data_get($respuesta, 'qr_url')
                ?? data_get($respuesta, 'image_data')
                ?? ''
            )) !== '';
        $trackingLabel = $isQrFlow ? ($isT2P ? 'Transacción' : 'Referencia QR') : 'Seguimiento';
        $feedbackMeta = $this->buildFeedbackMeta($estado, $numeroFactura, $codigoOrden, $codigoSeguimiento, $pdfUrl, $trackingLabel);

        if ($isQrFlow) {
            if (in_array($estadoPago, ['pagado', 'success', 'paid', 'completed', 'approved', 'confirmed'], true)) {
                if ((bool) data_get($respuesta, 'auto_factura_pending', false)) {
                    return [
                        'type' => 'info',
                        'title' => 'Pago con ' . $paymentLabel . ' confirmado',
                        'message' => 'El pago fue confirmado y la factura se esta procesando.',
                        'detail' => $mensaje !== '' ? $mensaje : 'Evita reenviar la venta; consulta nuevamente en unos segundos.',
                        'action' => $action,
                        'meta' => $feedbackMeta,
                    ];
                }

                if ($autoFacturaError !== '') {
                    return [
                        'type' => 'warning',
                        'title' => 'Pago con ' . $paymentLabel . ' confirmado',
                        'message' => 'El cobro fue confirmado, pero la factura no se emitió automáticamente.',
                        'detail' => $autoFacturaError,
                        'action' => $action,
                        'meta' => $feedbackMeta,
                    ];
                }

                return [
                    'type' => 'success',
                    'title' => 'Pago con ' . $paymentLabel . ' confirmado',
                    'message' => 'El cobro fue confirmado correctamente.',
                    'detail' => $mensaje !== '' ? $mensaje : 'La operación ya puede considerarse cobrada.',
                    'action' => $action,
                    'meta' => $feedbackMeta,
                ];
            }

            if (in_array($estadoPago, ['cancelado', 'cancelled', 'rejected', 'failed', 'expired'], true)) {
                return [
                    'type' => 'warning',
                    'title' => 'Pago no concretado',
                    'message' => 'El cobro fue cancelado o rechazado.',
                    'detail' => $mensaje !== '' ? $mensaje : 'Puedes iniciar un nuevo cobro si el cliente desea reintentar.',
                    'action' => $action,
                    'meta' => $feedbackMeta,
                ];
            }

            return [
                'type' => 'info',
                'title' => $isT2P ? 'Esperando pago con tarjeta' : 'QR generado',
                'message' => 'El cobro está pendiente de confirmación.',
                'detail' => $mensaje !== '' ? $mensaje : 'Espera la confirmación del proveedor o actualiza el pago en unos segundos.',
                'action' => $action,
                'meta' => $feedbackMeta,
            ];
        }

        if ($estado === 'FACTURADA') {
            $message = $pdfUrl !== ''
                ? 'La factura fue emitida y el PDF se descargo automaticamente.'
                : 'La factura ya fue procesada. Puedes entregar el comprobante al cliente.';
            $detail = $mensaje !== ''
                ? $mensaje
                : ($pdfUrl !== ''
                    ? 'Verifica la descarga del comprobante y continua con la siguiente venta cuando estes listo.'
                    : 'El sistema genero la factura sin observaciones.');

            return [
                'type' => 'success',
                'title' => $pdfUrl !== '' ? 'Factura emitida y descargada' : 'Factura emitida correctamente',
                'message' => $message,
                'detail' => $detail,
                'action' => $action,
                'meta' => $feedbackMeta,
            ];
        }

        if (in_array($estado, ['PENDIENTE', 'PROCESADA'], true)) {
            return [
                'type' => 'info',
                'title' => 'Emision en proceso',
                'message' => 'La venta fue recibida por facturacion. Consulta el estado en unos segundos.',
                'detail' => $mensaje !== '' ? $mensaje : 'La API confirmo la recepcion y aun esta procesando.',
                'action' => $action,
                'meta' => $feedbackMeta,
            ];
        }

        if ($estado === 'RECHAZADA') {
            return [
                'type' => 'warning',
                'title' => 'La factura fue observada',
                'message' => 'Revisa los datos de la venta antes de reenviarla.',
                'detail' => $razon !== '' ? $razon : ($mensaje !== '' ? $mensaje : 'La API rechazo la venta por validacion.'),
                'action' => $action,
                'meta' => $feedbackMeta,
            ];
        }

        return [
            'type' => 'info',
            'title' => $action === 'consultar' ? 'Estado actualizado' : 'Respuesta de facturacion',
            'message' => $mensaje !== '' ? $mensaje : 'Se recibio respuesta del sistema de facturacion.',
            'detail' => $razon,
            'action' => $action,
            'meta' => $feedbackMeta,
        ];
    }

    private function buildRuntimeFeedback(string $message, string $action): array
    {
        return [
            'type' => 'error',
            'title' => match ($action) {
                'consultar' => 'No se pudo consultar la factura',
                'guardar' => 'No se pudieron guardar los datos de facturacion',
                default => 'No se pudo emitir la factura',
            },
            'message' => $action === 'guardar'
                ? 'Revisa los datos y vuelve a guardarlos.'
                : 'Caja puede corregir los datos y volver a intentar.',
            'detail' => trim($message),
            'action' => $action,
        ];
    }

    private function remoteFailureResponse(
        Request $request,
        FacturacionCartRemoteException $exception,
        string $action
    ): JsonResponse|RedirectResponse {
        $upstreamStatus = $exception->httpStatus();
        $upstreamCode = $exception->upstreamCode();
        $retryAfter = trim((string) $exception->retryAfter());

        if ($upstreamCode === 'cart_billing_locked') {
            $status = 409;
            $feedback = [
                'type' => 'warning',
                'title' => 'Venta ya finalizada',
                'message' => 'Este carrito ya fue cerrado o tiene una factura vinculada.',
                'detail' => 'Actualiza la página e inicia una nueva venta para continuar.',
                'action' => $action,
            ];
        } elseif ($upstreamCode === 'qr_payment_method_conflict') {
            $status = 409;
            $feedback = [
                'type' => 'warning',
                'title' => 'Hay otro cobro pendiente',
                'message' => $exception->getMessage(),
                'detail' => 'Actualiza el estado de esa orden. Cuando termine sin pago, podrás iniciar otro cobro con QR o NFC.',
                'action' => $action,
            ];
        } elseif ($upstreamStatus === 429) {
            $status = 429;
            $feedback = [
                'type' => 'warning',
                'title' => 'Consultas limitadas temporalmente',
                'message' => 'El servicio de Facturación pidió espaciar las consultas.',
                'detail' => 'Espera unos segundos antes de volver a consultar.',
                'action' => $action,
            ];
        } elseif ($exception->isConnectionFailure() || ($upstreamStatus !== null && $upstreamStatus >= 500)) {
            $status = 503;
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo confirmar el estado',
                'message' => 'Facturación no respondió a tiempo. Revisa el estado de la venta antes de reintentar.',
                'detail' => $action === 'emitir'
                    ? 'No vuelvas a emitir hasta consultar el estado del carrito.'
                    : 'Vuelve a consultar cuando el servicio esté disponible.',
                'action' => $action,
            ];
        } else {
            $status = $upstreamStatus !== null && $upstreamStatus >= 400 ? $upstreamStatus : 502;
            $feedback = $this->buildRuntimeFeedback($exception->getMessage(), $action);
        }

        if ($request->expectsJson()) {
            $headers = $retryAfter !== '' ? ['Retry-After' => $retryAfter] : [];

            return response()->json([
                'ok' => false,
                'code' => $upstreamCode,
                'retry_after' => $retryAfter !== '' ? $retryAfter : null,
                'feedback' => $feedback,
            ], $status, $headers);
        }

        return back()->with('facturacion_feedback', $feedback);
    }

    private function buildFeedbackMeta(string $estado, string $numeroFactura, string $codigoOrden, string $codigoSeguimiento, string $pdfUrl, string $trackingLabel = 'Seguimiento'): array
    {
        $meta = [];

        if ($estado !== '') {
            $meta[] = ['label' => 'Estado', 'value' => $estado];
        }
        if ($numeroFactura !== '') {
            $meta[] = ['label' => 'Factura', 'value' => $numeroFactura];
        }
        if ($codigoOrden !== '') {
            $meta[] = ['label' => 'Orden', 'value' => $codigoOrden];
        }
        if ($codigoSeguimiento !== '') {
            $meta[] = ['label' => $trackingLabel, 'value' => $codigoSeguimiento];
        }
        if ($pdfUrl !== '') {
            $meta[] = ['label' => 'PDF', 'value' => $this->signaturePdfUrl($pdfUrl), 'type' => 'link'];
        }

        return $meta;
    }

    private function signaturePdfUrl(string $url, mixed $cart = null): string
    {
        $parameters = ['url' => $url];
        $cartId = (int) data_get($cart, 'id', 0);
        if ($cartId > 0) {
            $parameters['cart_id'] = $cartId;
        }

        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'facturacion.factura-con-firma', now()->addDay(), $parameters
        );
    }

    private function normalizeSefePublicUrl(?string $url): string
    {
        $resolvedUrl = trim((string) $url);
        if ($resolvedUrl === '') {
            return '';
        }

        $path = (string) parse_url($resolvedUrl, PHP_URL_PATH);
        if ($path === '' || !str_starts_with($path, '/public/')) {
            return $resolvedUrl;
        }

        $baseUrl = rtrim((string) config('services.facturacion_bridge.sefe_public_base_url', 'https://sefe.agetic.gob.bo'), '/');

        return $baseUrl . $path;
    }

    private function extractQrSessionData(array $respuesta, string $defaultInternalCode = '', bool $forceQr = false, float $defaultAmount = 0): ?array
    {
        if ((string) data_get($respuesta, 'code', '') === 'qr_amount_mismatch') {
            return null;
        }

        $imageKeys = [
            'image_data',
            'qr_url',
            'qrUrl',
            'image_url',
            'imageUrl',
            'payment_image',
            'paymentImage',
            'qr_image',
            'qrImage',
            'embed_image',
            'embedImage',
        ];
        $transactionKeys = [
            'transaction_id',
            'transactionId',
            'payment_id',
            'paymentId',
            'items.0.id',
        ];
        $paymentStatusKeys = [
            'payment_status',
            'paymentStatus',
            'payment_state',
            'paymentState',
            'estado_pago',
            'estadoPago',
            'items.0.payment_status',
            'items.0.payment_status ',
        ];
        $amountKeys = [
            'amount',
            'checkout_amount',
            'checkoutAmount',
            'monto',
            'monto_total',
            'total',
            'total_amount',
            'items.0.amount',
            'items.0.checkout_amount',
            'items.0.checkoutAmount',
            'items.0.total',
        ];

        $imageData = $this->findFirstResponseValue($respuesta, $imageKeys);
        $hasQrMarkers = $forceQr
            || $this->hasAnyResponseValue($respuesta, $imageKeys)
            || $this->hasAnyResponseValue($respuesta, $transactionKeys)
            || $this->hasAnyResponseValue($respuesta, $paymentStatusKeys);

        if (!$hasQrMarkers) {
            return null;
        }

        $transactionId = $this->findFirstResponseValue($respuesta, $transactionKeys);

        $paymentStatus = strtoupper(trim($this->findFirstResponseValue($respuesta, $paymentStatusKeys)));

        $internalCode = trim($this->findFirstResponseValue($respuesta, [
            'internal_code',
            'internalCode',
            'codigoOrden',
            'codigo_orden',
        ]));

        $message = trim($this->findFirstResponseValue($respuesta, [
            'message',
            'mensaje',
            'detail',
            'descripcion',
        ]));
        $paymentMethod = strtoupper(trim($this->findFirstResponseValue($respuesta, [
            'payment_method',
            'qr_data.payment_method',
            'qhantuy_payment_method',
            'qr_data.qhantuy_payment_method',
        ])));
        if (!in_array($paymentMethod, ['QRSIMPLE', 'T2P'], true)) {
            $paymentMethod = 'QRSIMPLE';
        }
        $amount = (float) $this->findFirstResponseValue($respuesta, $amountKeys);

        $imageData = $this->normalizeQrImageData($imageData);

        if ($imageData === '' && $transactionId === '') {
            return null;
        }

        return [
            'image_data' => $imageData,
            'payment_status' => $paymentStatus !== '' ? $paymentStatus : 'HOLDING',
            'payment_method' => $paymentMethod,
            'transaction_id' => $transactionId,
            'internal_code' => $internalCode !== '' ? $internalCode : $defaultInternalCode,
            'message' => $message !== '' ? $message : ($paymentMethod === 'T2P'
                ? 'Solicitud enviada a QPOS. Espera la confirmación del pago con tarjeta.'
                : 'QR generado.'),
            'amount' => $amount > 0 ? $amount : max(0, $defaultAmount),
        ];
    }

    private function shouldShowQrSessionData(?array $qrPayload): bool
    {
        if (!is_array($qrPayload) || $qrPayload === []) {
            return false;
        }

        $status = strtolower(trim((string) ($qrPayload['payment_status'] ?? 'holding')));

        return !in_array($status, [
            'pagado',
            'success',
            'paid',
            'completed',
            'approved',
            'confirmed',
            'cancelado',
            'cancelled',
            'rejected',
            'failed',
            'expired',
        ], true);
    }

    private function findFirstResponseValue(array $payload, array $keys): string
    {
        foreach ($keys as $key) {
            $direct = trim((string) data_get($payload, $key, ''));
            if ($direct !== '') {
                return $direct;
            }
        }

        $flattened = Arr::dot($payload);
        foreach ($flattened as $path => $value) {
            if (!is_scalar($value) && $value !== null) {
                continue;
            }

            foreach ($keys as $key) {
                if ($path === $key || str_ends_with($path, '.' . $key)) {
                    $text = trim((string) $value);
                    if ($text !== '') {
                        return $text;
                    }
                }
            }
        }

        return '';
    }

    private function hasAnyResponseValue(array $payload, array $keys): bool
    {
        return $this->findFirstResponseValue($payload, $keys) !== '';
    }

    private function normalizeQrImageData(string $imageData): string
    {
        $imageData = trim($imageData);
        if ($imageData === '') {
            return '';
        }

        if (str_starts_with($imageData, 'data:image')) {
            return $imageData;
        }

        if (!preg_match('/^https?:\/\//i', $imageData)) {
            return $imageData;
        }

        try {
            $response = Http::timeout(20)->get($imageData);
            if (!$response->successful()) {
                Log::warning('No se pudo descargar la imagen QR remota.', [
                    'url' => $imageData,
                    'status' => $response->status(),
                ]);

                return $imageData;
            }

            $contentType = trim((string) ($response->header('Content-Type') ?? 'image/png'));
            $body = $response->body();
            if ($body === '') {
                return $imageData;
            }

            return 'data:' . $contentType . ';base64,' . base64_encode($body);
        } catch (\Throwable $e) {
            Log::warning('Fallo al normalizar imagen QR remota.', [
                'url' => $imageData,
                'message' => $e->getMessage(),
            ]);

            return $imageData;
        }
    }

    private function buildCartPayload(?object $cart): ?array
    {
        if (!$cart) {
            return null;
        }

        $rawItems = $cart->items ?? [];
        $itemsCollection = $rawItems instanceof \Illuminate\Support\Collection
            ? $rawItems
            : collect($rawItems);

        $items = $this->normalizeCartItemCodesForDisplay(
            $itemsCollection
            ->map(function ($item) {
                $montoBase = (float) data_get($item, 'monto_base', data_get($item, 'precio', data_get($item, 'total_linea', 0)));
                $montoExtras = (float) data_get($item, 'monto_extras', 0);
                $totalLinea = (float) data_get($item, 'total_linea', 0);
                $cantidad = $this->resolveEffectiveCartItemQuantity($item, $montoBase, $montoExtras, $totalLinea);

                return [
                    'id' => data_get($item, 'id'),
                    'codigo' => (string) data_get($item, 'codigo', ''),
                    'titulo' => (string) data_get($item, 'titulo', ''),
                    'nombre_servicio' => (string) data_get($item, 'nombre_servicio', ''),
                    'nombre_destinatario' => (string) data_get($item, 'nombre_destinatario', ''),
                    'resumen_origen' => (array) data_get($item, 'resumen_origen', []),
                    'cantidad' => $cantidad,
                    'monto_base' => $montoBase,
                    'monto_extras' => $montoExtras,
                    'total_linea' => $totalLinea,
                    'servicios_extra' => array_values((array) data_get($item, 'servicios_extra', [])),
                ];
            })
            ->values()
        )->all();

        return [
            'id' => data_get($cart, 'id'),
            'estado' => (string) data_get($cart, 'estado', ''),
            'estado_pago' => (string) data_get($cart, 'estado_pago', ''),
            'estado_emision' => (string) data_get($cart, 'estado_emision', ''),
            'codigo_orden' => (string) data_get($cart, 'codigo_orden', ''),
            'canal_emision' => (string) data_get($cart, 'canal_emision', ''),
            'cantidad_items' => (int) collect($items)->sum(fn ($item) => max(1, (int) ($item['cantidad'] ?? 1))),
            'total' => (float) data_get($cart, 'total', 0),
            'items' => $items,
        ];
    }

    private function resolveEffectiveCartItemQuantity(mixed $item, float $montoBase, float $montoExtras, float $totalLinea): int
    {
        $explicitQuantity = max(1, (int) data_get($item, 'cantidad', 1));
        $unitAmount = round($montoBase + $montoExtras, 2);

        if ($unitAmount <= 0 || $totalLinea <= 0) {
            return $explicitQuantity;
        }

        $derivedQuantity = (int) round($totalLinea / $unitAmount);

        return max($explicitQuantity, $derivedQuantity, 1);
    }

    private function normalizeCartItemCodesForDisplay(\Illuminate\Support\Collection $items): \Illuminate\Support\Collection
    {
        return $items
            ->values()
            ->groupBy(function ($item) {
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
                    mb_strtolower($this->extractCartItemCodeFamily($codigo)),
                ]);
            })
            ->flatMap(function ($group, $groupKey) {
                $ordered = collect($group)
                    ->sortBy(fn ($item) => (int) data_get($item, 'id', 0))
                    ->values();

                if ($groupKey === '__empty__' || $ordered->count() <= 1) {
                    return $ordered;
                }

                $baseCode = $this->extractCartItemCodeFamily((string) data_get($ordered->first(), 'codigo', ''));
                if ($baseCode === '') {
                    return $ordered;
                }

                return $ordered->map(function ($item, $index) use ($baseCode) {
                    $item['codigo'] = $index === 0
                        ? $baseCode
                        : $this->buildDisplayedAlternateCartItemCode($baseCode, $index + 1);

                    return $item;
                });
            })
            ->values();
    }

    private function extractCartItemCodeFamily(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '';
        }

        return preg_replace('/\.\d+$/', '', $code) ?: $code;
    }

    private function buildDisplayedAlternateCartItemCode(string $baseCode, int $position): string
    {
        $baseCode = $this->extractCartItemCodeFamily($baseCode);
        if ($baseCode === '') {
            return '';
        }

        return $baseCode . '.' . max(1, $position - 1);
    }

    public function addConcepto(Request $request, FacturacionCartService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeFacturacionAccess($user);
        $expectsJson = $request->expectsJson() || $request->wantsJson() || $request->ajax();

        try {
            $validated = $request->validate([
                'concepto_facturacion_id' => ['required', 'integer', 'exists:conceptos_facturacion,id'],
                'cantidad' => ['required', 'integer', 'min:1', 'max:999'],
                'precio' => ['nullable', 'numeric', 'min:0'],
                'descripcion_servicio' => ['nullable', 'string', 'max:255'],
                'detalle_servicio' => ['nullable', 'string', 'max:255'],
                'casilla_tamano' => ['nullable', 'string', Rule::in(['Pequeño', 'Mediano', 'Gabeta', 'Cajon'])],
                'casilla_numero' => ['nullable', 'string', 'max:30'],
                'paquetes' => ['nullable', 'array', 'max:999'],
                'paquetes.*.codigo' => ['nullable', 'string', 'max:120'],
                'paquetes.*.peso' => ['nullable', 'numeric', 'gt:0'],
                'paquetes.*.precio' => ['nullable', 'numeric', 'gt:0'],
                'confirmar_reagregar' => ['nullable', 'boolean'],
                'confirmar_reagregar_codigo' => ['nullable', 'string', 'max:120'],
            ]);

            $concepto = ConceptoFacturacion::query()
                ->where('activo', true)
                ->findOrFail((int) $validated['concepto_facturacion_id']);

            $cantidad = max(1, (int) ($validated['cantidad'] ?? 1));
            if (in_array(trim((string) $concepto->codigo), ['SRVE-7', 'SRVE-8'], true)) {
                $cantidad = 1;
            }
            $precioUnitario = array_key_exists('precio', $validated)
                ? round(max(0, (float) $validated['precio']), 2)
                : null;
            if (trim((string) $concepto->codigo) === 'SRVE-0') {
                $precioUnitario = round(max(0, (float) ($concepto->precio_base ?? 0)), 2);
            }
            $codigosPaqueteInternacional = ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'];
            if (!in_array(trim((string) $concepto->codigo), $codigosPaqueteInternacional, true) && ($precioUnitario === null || $precioUnitario <= 0)) {
                throw ValidationException::withMessages([
                    'precio' => 'Debes indicar un precio mayor que 0.',
                ]);
            }
            $descripcionServicio = trim((string) ($validated['detalle_servicio'] ?? ''));
            if (in_array(trim((string) $concepto->codigo), array_merge(['SRVE-0'], $codigosPaqueteInternacional), true)) {
                $descripcionServicio = null;
            }
            if (trim((string) $concepto->codigo) === 'SRVE-5') {
                $tamanoCasilla = trim((string) ($validated['casilla_tamano'] ?? ''));
                $numeroCasilla = trim((string) ($validated['casilla_numero'] ?? ''));

                if ($tamanoCasilla === '' || $numeroCasilla === '') {
                    throw ValidationException::withMessages([
                        'casilla_tamano' => 'Selecciona el tamaño de casilla.',
                        'casilla_numero' => 'Escribe el número de casilla.',
                    ]);
                }

                if ($descripcionServicio === '') {
                    throw ValidationException::withMessages([
                        'detalle_servicio' => 'Debes escribir la descripción de la casilla.',
                    ]);
                }

                $descripcionServicio = 'Servicio Casilla - Tamaño: ' . $tamanoCasilla
                    . ' N°: ' . $numeroCasilla
                    . ' Pago: ' . $descripcionServicio;
            } elseif ($descripcionServicio === '') {
                throw ValidationException::withMessages([
                    'detalle_servicio' => 'Debes escribir la descripción del cobro.',
                ]);
            }
            if (in_array(trim((string) $concepto->codigo), $codigosPaqueteInternacional, true)) {
                $paquetesEms = array_values((array) ($validated['paquetes'] ?? []));
                $codigosRegistrados = [];

                if (count($paquetesEms) !== $cantidad) {
                    throw ValidationException::withMessages([
                        'paquetes' => 'Registra un codigo, peso y precio para cada paquete internacional.',
                    ]);
                }

                foreach ($paquetesEms as $index => $paqueteEms) {
                    $codigoPaquete = trim((string) ($paqueteEms['codigo'] ?? ''));
                    if (
                        $codigoPaquete === ''
                        || (float) ($paqueteEms['peso'] ?? 0) <= 0
                        || (float) ($paqueteEms['precio'] ?? 0) <= 0
                    ) {
                        throw ValidationException::withMessages([
                            'paquetes.' . $index . '.codigo' => 'Escribe el codigo del paquete.',
                            'paquetes.' . $index . '.peso' => 'Ingresa un peso mayor que 0.',
                            'paquetes.' . $index . '.precio' => 'Ingresa un precio mayor que 0.',
                        ]);
                    }

                    $codigoNormalizado = mb_strtoupper($codigoPaquete);
                    if (isset($codigosRegistrados[$codigoNormalizado])) {
                        throw ValidationException::withMessages([
                            'paquetes.' . $index . '.codigo' => 'No puedes repetir el codigo de paquete en este registro.',
                        ]);
                    }
                    $codigosRegistrados[$codigoNormalizado] = true;
                }

                $cart = $service->addInternationalPackages(
                    $user,
                    $concepto,
                    $descripcionServicio !== '' ? $descripcionServicio : null,
                    $paquetesEms,
                    isset($validated['confirmar_reagregar_codigo'])
                        ? (string) $validated['confirmar_reagregar_codigo']
                        : null
                );
            } else {
                $cart = $service->addConceptoFacturacion(
                    $user,
                    $concepto,
                    $cantidad,
                    $precioUnitario,
                    $descripcionServicio !== '' ? $descripcionServicio : null
                );
            }
            $montoBase = $precioUnitario !== null
                ? $precioUnitario
                : round((float) ($concepto->precio_base ?? 0), 2);
            $detalleCantidad = $cantidad > 1 ? ' Cantidad agregada: x' . $cantidad . '.' : '';
            $detalleTotal = ' Total aplicado: Bs ' . number_format($montoBase * $cantidad, 2) . '.';
            $detalleDescripcion = $descripcionServicio !== ''
                ? ' Descripcion personalizada aplicada.'
                : '';

            $feedback = [
                'type' => 'success',
                'title' => 'Cobro agregado al carrito',
                'message' => trim((string) $concepto->nombre) . ' agregado correctamente.',
                'detail' => 'Precio unitario aplicado: Bs ' . number_format($montoBase, 2) . '.' . $detalleCantidad . $detalleTotal . $detalleDescripcion . ' Si hace falta, puedes editarlo dentro del carrito.',
                'action' => 'concepto_add',
            ];

            Log::debug('Concepto facturable agregado al carrito.', [
                'user_id' => $user?->id,
                'concepto_id' => $concepto->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $montoBase,
                'descripcion_servicio' => $descripcionServicio !== '' ? $descripcionServicio : null,
                'cart_id' => $cart->id ?? null,
                'expects_json' => $expectsJson,
            ]);

            if ($expectsJson) {
                return response()->json([
                    'ok' => true,
                    'feedback' => $feedback,
                    'cart' => $this->buildCartPayload($cart),
                ]);
            }

            return back()->with('facturacion_feedback', $feedback);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'Concepto invalido',
                'message' => 'Debes seleccionar un concepto facturable valido.',
                'detail' => $e->validator->errors()->first('concepto_facturacion_id') ?: 'La solicitud no contiene un concepto valido.',
                'action' => 'concepto_add',
            ];

            Log::warning('Validacion fallida al agregar concepto facturable.', [
                'user_id' => $user?->id,
                'payload' => $request->all(),
                'expects_json' => $expectsJson,
                'errors' => $e->errors(),
            ]);

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        } catch (ModelNotFoundException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'Concepto no disponible',
                'message' => 'El concepto facturable ya no esta disponible.',
                'detail' => 'Actualiza la pantalla y vuelve a intentarlo.',
                'action' => 'concepto_add',
            ];

            Log::warning('Concepto facturable no encontrado o inactivo al agregar.', [
                'user_id' => $user?->id,
                'payload' => $request->all(),
                'expects_json' => $expectsJson,
            ]);

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 404);
            }

            return back()->withInput()->with('facturacion_feedback', $feedback);
        } catch (FacturacionSolicitudConfirmationRequired $e) {
            $existing = $e->existing();
            $itemLabel = trim($e->itemLabel()) ?: 'Paquete';
            $itemCode = $e->solicitudCodigo();
            $details = array_values(array_filter([
                !empty($existing['codigo_orden']) ? 'Orden ' . trim((string) $existing['codigo_orden']) : null,
                !empty($existing['numero_factura']) ? 'Factura ' . trim((string) $existing['numero_factura']) : null,
            ]));
            $feedback = [
                'type' => 'warning',
                'title' => 'Paquete ya pagado o facturado',
                'message' => 'El ' . mb_strtolower($itemLabel) . ($itemCode !== '' ? ' ' . $itemCode : '') . ' ya registra un pago o una factura. ¿Estás seguro de que deseas agregarlo al carrito? Puedes continuar si confirmas.',
                'detail' => $details !== [] ? implode(' · ', $details) : trim($e->getMessage()),
                'action' => 'scan_add_confirm_duplicate',
            ];

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'requires_confirmation' => true,
                    'item_codigo' => $itemCode,
                    'item_tipo' => $itemLabel,
                    'existing' => $existing,
                    'feedback' => $feedback,
                ], 409);
            }

            return back()
                ->withInput()
                ->with('facturacion_feedback', $feedback);
        } catch (\RuntimeException $e) {
            $feedback = [
                'type' => 'warning',
                'title' => 'No se pudo agregar el cobro',
                'message' => 'El concepto no pudo agregarse al carrito de Facturacion.',
                'detail' => trim($e->getMessage()),
                'action' => 'concepto_add',
            ];

            Log::warning('Fallo de negocio al agregar concepto facturable.', [
                'user_id' => $user?->id,
                'payload' => $request->all(),
                'expects_json' => $expectsJson,
                'message' => $e->getMessage(),
            ]);

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 422);
            }

            return back()->withInput()->with('facturacion_feedback', $feedback);
        } catch (\Throwable $e) {
            $feedback = [
                'type' => 'error',
                'title' => 'No se pudo agregar el cobro',
                'message' => 'La solicitud fallo antes de completar el agregado al carrito.',
                'detail' => 'Revisa el log del servidor para mas detalle tecnico.',
                'action' => 'concepto_add',
            ];

            Log::error('Error inesperado al agregar concepto facturable.', [
                'user_id' => $user?->id,
                'payload' => $request->all(),
                'expects_json' => $expectsJson,
                'message' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            if ($expectsJson) {
                return response()->json([
                    'ok' => false,
                    'feedback' => $feedback,
                ], 500);
            }

            throw $e;
        }
    }

    private function authorizeFacturacionMode($user, FacturacionModePolicy $modePolicy, string $mode): void
    {
        if (! $user || ! $modePolicy->allows($user, $mode)) {
            throw ValidationException::withMessages([
                'canal_emision' => 'Tu rol no tiene habilitado el modo de cobro seleccionado.',
            ]);
        }
    }

    private function authorizeFacturacionAccess($user): void
    {
        abort_unless($user && $user->can('feature.dashboard.facturacion'), 403, 'No tienes permiso para gestionar facturacion.');
    }

}

