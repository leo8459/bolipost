<?php

namespace App\Services;

use App\Exceptions\FacturacionScanConflictException;
use App\Exceptions\FacturacionCartRemoteException;
use App\Exceptions\FacturacionSolicitudConfirmationRequired;
use App\Models\ConceptoFacturacion;
use App\Models\PaqueteCerti;
use App\Models\PaqueteInt;
use App\Models\PaqueteEms;
use App\Models\PaqueteOrdi;
use App\Models\PaqueteUpu;
use App\Models\Recojo;
use App\Models\Servicio;
use App\Models\SolicitudCliente;
use App\Models\TarifarioReferenciaManual;
use App\Models\User;
use App\Support\InternationalS10BillingClassifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FacturacionCartService
{
    private const REGIONAL_KARDEX_HTTP_CONCURRENCY = 6;
    private const REGIONAL_KARDEX_HTTP_TIMEOUT_SECONDS = 10;

    private const EMS_SOLICITUD_FISCAL_DATA = [
        'actividad_economica' => '841001',
        'codigo_sin' => '99100',
        'unidad_medida' => 58,
        'descripcion_servicio' => 'Envios de paqueteria',
    ];

    public function fetchCajaEstado(User $user): array
    {
        $body = $this->request('GET', '/caja/estado', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        ));

        return [
            'estado' => strtoupper(trim((string) (data_get($body, 'estado') ?? data_get($body, 'data.estado') ?? 'SIN_APERTURA'))),
            'mensaje' => trim((string) (data_get($body, 'mensaje') ?? data_get($body, 'message') ?? data_get($body, 'data.mensaje') ?? '')),
            'caja' => (array) (data_get($body, 'caja') ?? data_get($body, 'data.caja') ?? []),
        ];
    }

    public function fetchCajaArqueos(User $user, ?string $mes = null): array
    {
        $payload = array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        );

        if ($mes !== null && trim($mes) !== '') {
            $payload['mes'] = trim($mes);
        }

        $body = $this->request('GET', '/caja/arqueos', $payload);

        return [
            'mes' => (string) (data_get($body, 'mes') ?? ($mes ?: now()->format('Y-m'))),
            'rango' => (array) (data_get($body, 'rango') ?? []),
            'resumen' => (array) (data_get($body, 'resumen') ?? []),
            'dias' => collect((array) data_get($body, 'dias', []))
                ->map(fn ($row) => is_array($row) ? (object) $row : null)
                ->filter()
                ->values(),
        ];
    }

    public function abrirCaja(User $user): array
    {
        $payload = array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        );
        Log::info('FacturacionCartService abrirCaja request', [
            'user_id' => $user->id,
            'payload' => $payload,
        ]);
        $body = $this->request('POST', '/caja/abrir', $payload);
        Log::info('FacturacionCartService abrirCaja response', [
            'user_id' => $user->id,
            'body' => $body,
        ]);

        return [
            'estado' => strtoupper(trim((string) (data_get($body, 'estado') ?? data_get($body, 'data.estado') ?? 'ABIERTA'))),
            'mensaje' => trim((string) (data_get($body, 'mensaje') ?? data_get($body, 'message') ?? data_get($body, 'data.mensaje') ?? 'Caja abierta correctamente.')),
            'caja' => (array) (data_get($body, 'caja') ?? data_get($body, 'data.caja') ?? []),
        ];
    }

    public function cerrarCaja(User $user, float $montoCierreDeclarado): array
    {
        $body = $this->request('POST', '/caja/cerrar', array_merge(
            [
                'monto_cierre_declarado' => round($montoCierreDeclarado, 2),
            ],
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        ));

        return [
            'estado' => strtoupper(trim((string) (data_get($body, 'estado') ?? data_get($body, 'data.estado') ?? 'CERRADA'))),
            'mensaje' => trim((string) (data_get($body, 'mensaje') ?? data_get($body, 'message') ?? data_get($body, 'data.mensaje') ?? 'Caja cerrada correctamente.')),
            'caja' => (array) (data_get($body, 'caja') ?? data_get($body, 'data.caja') ?? []),
        ];
    }

    public function getRemoteContextForUser(User $user): array
    {
        $body = $this->request('GET', '/cart/context', [
            'origen_usuario_id' => (string) $user->id,
        ]);

        $draft = $this->toCart(data_get($body, 'draft'));
        $changed = $this->ensureDraftItemsFiscalDataSynced($user, $draft);
        if ($changed) {
            $body = $this->request('GET', '/cart/context', [
                'origen_usuario_id' => (string) $user->id,
            ]);
            $draft = $this->toCart(data_get($body, 'draft'));
        }

        return [
            'draft' => $draft,
            'last' => $this->toCart(data_get($body, 'last')),
        ];
    }

    public function updateDraftBillingData(User $user, array $payload, ?int $cartId = null): ?object
    {
        $payload = $this->withMotivoFromCanalEmision($payload);
        if ($cartId !== null && $cartId > 0) {
            $payload['cart_id'] = $cartId;
        }

        $body = $this->request('PUT', '/cart/billing', array_merge(
            $payload,
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        ));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart && !data_get($body, 'draft_missing', false)) {
            throw new \RuntimeException('No se pudo actualizar datos de facturacion remotos.');
        }
        return $cart;
    }

    public function addPaqueteEms(User $user, PaqueteEms $paquete, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $paquete->loadMissing(['tarifario.servicio']);
        $servicioEms = optional($paquete->tarifario)->servicio;
        $servicioPresentacion = $servicioEms instanceof Servicio ? $servicioEms : null;
        $servicioFiscal = $this->resolvePaqueteEmsServicioFiscal($paquete, $servicioPresentacion);
        if (!$servicioFiscal) {
            throw new \RuntimeException('No se pudo resolver el servicio fiscal real del paquete EMS para facturacion.');
        }
        $montoBase = round((float) ($paquete->precio ?? 0), 2);
        $tituloServicio = $this->resolveAdmisionesServicioTitulo($servicioFiscal);
        $descripcionServicio = $this->resolveAdmisionesServicioDescripcion($servicioFiscal);
        $resumenOrigen = $this->buildPaqueteEmsResumenOrigen(
            $paquete,
            $servicioFiscal,
            $descripcionServicio,
            $tituloServicio
        );
        $payload = array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
            'origen_tipo' => PaqueteEms::class,
            'origen_id' => (int) $paquete->id,
            'confirmar_reagregar' => $confirmarReagregar,
            'codigo' => (string) ($paquete->codigo ?? ''),
            'titulo' => $tituloServicio,
            'nombre_servicio' => $tituloServicio,
            'nombre_destinatario' => (string) ($paquete->nombre_destinatario ?? ''),
            'servicios_extra' => [],
            'resumen_origen' => $resumenOrigen,
            'cantidad' => 1,
            'monto_base' => $montoBase,
            'monto_extras' => 0,
            'total_linea' => $montoBase,
        ]);

        $ctx = $this->getRemoteContextForUser($user);
        $existingItem = $this->findDraftItemByOrigin($ctx['draft'] ?? null, PaqueteEms::class, (int) $paquete->id);
        if ($existingItem) {
            throw new \RuntimeException('Este paquete EMS ya está en el carrito. No se volvió a cobrar.');
        }

        $body = $this->request('POST', '/cart/items/upsert', $payload);

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar item remoto.');
        }
        return $cart;
    }

    public function registerPaqueteEmsOficial(User $user, PaqueteEms $paquete): array
    {
        $this->assertFacturacionPermission($user);

        $user->loadMissing('sucursal');
        $paquete->loadMissing(['tarifario.servicio']);
        $servicioEms = optional($paquete->tarifario)->servicio;
        $servicioPresentacion = $servicioEms instanceof Servicio ? $servicioEms : null;
        $servicioFiscal = $this->resolvePaqueteEmsServicioFiscal($paquete, $servicioPresentacion);
        if (!$servicioFiscal) {
            throw new \RuntimeException('No se encontro un servicio fiscal para registrar la venta OFICIAL.');
        }

        $descripcionServicio = $this->resolveAdmisionesServicioDescripcion($servicioFiscal);
        $resumenOrigen = $this->buildPaqueteEmsResumenOrigen(
            $paquete,
            $servicioFiscal,
            $descripcionServicio,
            $this->resolveAdmisionesServicioTitulo($servicioFiscal)
        );
        $fallbackEmail = trim((string) config('services.facturacion_bridge.fallback_email', 'sincorreo@agbc.bo'));
        if ($fallbackEmail === '' || !filter_var($fallbackEmail, FILTER_VALIDATE_EMAIL)) {
            $fallbackEmail = 'sincorreo@agbc.bo';
        }
        $telefonoSucursal = preg_replace('/\D+/', '', (string) ($user->sucursal?->telefono ?? '')) ?? '';
        if (strlen($telefonoSucursal) > 8) {
            $telefonoSucursal = substr($telefonoSucursal, 0, 8);
        }
        if (strlen($telefonoSucursal) < 7) {
            $telefonoSucursal = '2222222';
        }

        $payload = array_merge(
            [
                'origenVenta' => [
                    'id' => (string) $paquete->id,
                    'tipo' => PaqueteEms::class,
                ],
                'origenUsuario' => [
                    'id' => (string) $user->id,
                    'nombre' => (string) ($user->name ?? ''),
                    'email' => (string) ($user->email ?? ''),
                    'alias' => (string) ($user->alias ?? ''),
                    'carnet' => (string) ($user->ci ?? ''),
                ],
                'origenSucursal' => [
                    'id' => (string) $user->sucursal?->puntoVenta,
                    'codigo' => (string) $user->sucursal?->codigoSucursal,
                    'nombre' => (string) ($user->sucursal?->nombre ?? $user->sucursal?->descripcion ?? $user->sucursal?->municipio ?? ''),
                ],
                'municipio' => (string) ($user->sucursal?->municipio ?? 'LA PAZ'),
                'telefono' => $telefonoSucursal,
                'documentoSector' => (int) config('services.facturacion_bridge.documento_sector', 1),
                'codigoCliente' => null,
                'razonSocial' => 'ENVIO OFICIAL',
                'documentoIdentidad' => null,
                'tipoDocumentoIdentidad' => null,
                'correo' => null,
                'metodoPago' => null,
                'formatoFactura' => null,
                'montoTotal' => 0,
                'pesoTotal' => (float) ($resumenOrigen['peso'] ?? 0),
                'detalle' => [[
                    'actividadEconomica' => (string) ($resumenOrigen['actividad_economica'] ?? ''),
                    'codigoSin' => (string) ($resumenOrigen['codigo_sin'] ?? ''),
                    'codigo' => (string) ($resumenOrigen['codigo'] ?? ($paquete->codigo ?? '')),
                    'descripcion' => (string) ($resumenOrigen['descripcion_servicio'] ?? 'Envio oficial'),
                    'unidadMedida' => (int) ($resumenOrigen['unidad_medida'] ?? 58),
                    'precioUnitario' => 0,
                    'peso' => (float) ($resumenOrigen['peso'] ?? 0),
                    'cantidad' => 1,
                ]],
            ],
            $this->originSucursalPayload($user)
        );

        $this->assertOfficialRegistrationPayload($payload);

        $body = $this->request('POST', '/registrar-oficial', $payload);

        if (!(bool) data_get($body, 'ok')) {
            throw new \RuntimeException((string) (data_get($body, 'message') ?: 'No se pudo registrar la venta OFICIAL remota.'));
        }

        return $body;
    }

    private function buildPaqueteEmsResumenOrigen(
        PaqueteEms $paquete,
        ?Servicio $servicio,
        ?string $descripcionServicio = null,
        ?string $nombreServicioPresentacion = null
    ): array
    {
        return array_merge([
            'codigo' => (string) ($paquete->codigo ?? ''),
            'tipo_correspondencia' => (string) ($paquete->tipo_correspondencia ?? ''),
            'servicio_especial' => (string) ($paquete->servicio_especial ?? ''),
            'contenido' => (string) ($paquete->contenido ?? ''),
            'peso' => (float) ($paquete->peso ?? 0),
            'destinatario' => (string) ($paquete->nombre_destinatario ?? ''),
            'direccion' => (string) ($paquete->direccion ?? ''),
            'ciudad' => (string) ($paquete->ciudad ?? ''),
            'actividad_economica' => (string) ($servicio->actividadEconomica ?? ''),
            'codigo_sin' => (string) ($servicio->codigoSin ?? ''),
            'codigo_producto' => (string) ($servicio->codigo ?? ''),
            'descripcion_servicio' => (string) ($descripcionServicio ?? $servicio->descripcion ?? ''),
            'unidad_medida' => (int) ($servicio->unidadMedida ?? 0),
            'tarifario_id' => $paquete->tarifario_id ? (int) $paquete->tarifario_id : null,
            'tarifario_version_id' => $paquete->tarifario_version_id ? (int) $paquete->tarifario_version_id : null,
            'tarifario_snapshot' => is_array($paquete->tarifario_snapshot) ? $paquete->tarifario_snapshot : null,
            'trazabilidad_tarifaria' => $paquete->tarifario_version_id ? 'VERSIONADA' : 'LEGACY_SIN_VERSION',
            'importe_facturado_snapshot' => round((float) ($paquete->precio ?? 0), 2),
        ], $this->buildServicioAnalyticsResumen(
            $servicio,
            (string) ($nombreServicioPresentacion ?? $servicio->nombre_servicio ?? 'EMS'),
            (string) ($paquete->codigo ?? ''),
            (string) ($servicio->codigo ?? ''),
            'EMS'
        ));
    }

    private function resolveAdmisionesServicioTitulo(?Servicio $servicio): string
    {
        $nombre = strtoupper(trim((string) ($servicio->nombre_servicio ?? '')));

        return match ($nombre) {
            'CERTIFICADAS' => 'Certificadas',
            'ORDINARIAS' => 'Ordinarias',
            'CIUDADES_INTERMEDIAS' => 'Ciudades Intermedias',
            'CIUDADES_INTERMEDIAS_TRINIDAD_COBIJA' => 'Ciudades Intermedias Trinidad Cobija',
            'ECA' => 'ECA',
            'EMS_LOCAL_COBERTURA_1' => 'Ems Local Cobertura 1',
            'EMS_LOCAL_COBERTURA_2' => 'Ems Local Cobertura 2',
            'EMS_LOCAL_COBERTURA_3' => 'Ems Local Cobertura 3',
            'EMS_LOCAL_COBERTURA_4' => 'Ems Local Cobertura 4',
            'EMS_NACIONAL' => 'Ems Nacional',
            'ENCOMIENDA' => 'Encomienda',
            'INTERNACIONAL' => 'Internacional',
            'SUPER_EXPRESS_NACIONAL' => 'Super Express Nacional',
            'TRINIDAD_COBIJA' => 'Trinidad Cobija',
            default => $this->humanizeServicioNombre($nombre !== '' ? $nombre : (string) ($servicio->nombre_servicio ?? 'Admision EMS')),
        };
    }

    private function resolveAdmisionesServicioDescripcion(?Servicio $servicio): string
    {
        $descripcion = trim((string) ($servicio->descripcion ?? ''));
        if ($descripcion !== '') {
            return $descripcion;
        }

        $titulo = $this->resolveAdmisionesServicioTitulo($servicio);

        return $this->buildServicioEnvioDescripcion($titulo);
    }

    private function humanizeServicioNombre(string $nombre): string
    {
        $normalized = trim($nombre);
        if ($normalized === '') {
            return 'Admision EMS';
        }

        $value = str_replace('_', ' ', strtoupper($normalized));
        $words = preg_split('/\s+/', $value) ?: [];
        $formatted = array_map(function (string $word): string {
            return match ($word) {
                'EMS', 'ECA' => $word,
                default => ucfirst(strtolower($word)),
            };
        }, array_filter($words));

        return trim(implode(' ', $formatted));
    }

    private function buildServicioEnvioDescripcion(string $titulo): string
    {
        return 'Servicio ' . trim($titulo) . ' - Envio de paqueteria';
    }

    private function buildServicioAnalyticsResumen(
        ?Servicio $servicio,
        ?string $fallbackNombreServicio = null,
        ?string $codigoPaquete = null,
        ?string $codigoProductoFiscal = null,
        ?string $familiaServicio = null
    ): array {
        $nombreServicio = $this->normalizeServicioAnalyticsNombre(
            (string) ($servicio->nombre_servicio ?? $fallbackNombreServicio ?? 'SERVICIO')
        );
        $codigoServicio = $this->buildServicioAnalyticsCodigo(
            $nombreServicio,
            (string) ($servicio->codigo ?? $codigoProductoFiscal ?? '')
        );
        $codigoPaquete = trim((string) $codigoPaquete);
        $codigoFiscal = trim((string) ($servicio->codigo ?? $codigoProductoFiscal ?? ''));

        return [
            'codigo_paquete' => $codigoPaquete,
            'codigo_detalle_enviado' => $codigoPaquete,
            'codigo_servicio' => $codigoServicio,
            'servicio_nombre' => $nombreServicio,
            'servicio_familia' => $this->normalizeServicioAnalyticsNombre(
                (string) ($familiaServicio ?: $nombreServicio)
            ),
            'codigo_producto_fiscal' => $codigoFiscal,
        ];
    }

    private function normalizeServicioAnalyticsNombre(string $value): string
    {
        $normalized = strtoupper(trim($value));
        $normalized = preg_replace('/[^A-Z0-9]+/', '_', $normalized) ?? '';
        $normalized = trim($normalized, '_');

        return $normalized !== '' ? $normalized : 'SERVICIO';
    }

    private function buildServicioAnalyticsCodigo(string $nombreServicio, string $codigoFiscal = ''): string
    {
        $nombre = $this->normalizeServicioAnalyticsNombre($nombreServicio);
        if ($nombre !== '' && $nombre !== 'SERVICIO') {
            return $nombre;
        }

        $fiscal = strtoupper(trim($codigoFiscal));
        $fiscal = preg_replace('/[^A-Z0-9]+/', '_', $fiscal) ?? '';
        $fiscal = trim($fiscal, '_');

        return $fiscal !== '' ? $fiscal : 'SERVICIO';
    }

    private function assertOfficialRegistrationPayload(array $payload): void
    {
        $required = [
            'origenVenta.id',
            'origenVenta.tipo',
            'origenUsuario.id',
            'origenSucursal.id',
            'origenSucursal.codigo',
            'codigoSucursal',
            'puntoVenta',
            'documentoSector',
        ];

        foreach ($required as $key) {
            $value = data_get($payload, $key);
            if ($value === null || (is_string($value) && trim($value) === '')) {
                throw new \RuntimeException('Falta el dato obligatorio para venta OFICIAL: ' . $key . '.');
            }
        }

        $detalle = data_get($payload, 'detalle.0');
        if (!is_array($detalle)) {
            throw new \RuntimeException('La venta OFICIAL requiere al menos una linea de detalle.');
        }

        $cantidad = $detalle['cantidad'] ?? null;
        if ($cantidad === null || !is_numeric($cantidad) || (float) $cantidad <= 0) {
            throw new \RuntimeException('La venta OFICIAL requiere una cantidad valida en el detalle.');
        }
    }

    public function addPaqueteCerti(User $user, PaqueteCerti $paquete, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $paquete->loadMissing('servicio');
        $servicio = $this->resolveFiscalServicio($paquete->servicio, $this->resolveModuloServicio('CERTIFICADAS'))
            ?: $paquete->servicio
            ?: $this->resolveModuloServicio('CERTIFICADAS');
        $peso = (float) ($paquete->peso ?? 0);
        $montoBase = $this->resolveCertiMontoBase($paquete);
        $cantidadInicial = 1;
        $tituloServicio = 'Certificadas';
        $descripcionServicio = trim((string) ($servicio->descripcion ?? ''));
        if ($descripcionServicio === '') {
            $descripcionServicio = 'Servicio Certificadas - Entrega de paquete';
        }

        $ctx = $this->getRemoteContextForUser($user);
        $existingItem = $this->findDraftItemByOrigin($ctx['draft'] ?? null, PaqueteCerti::class, (int) $paquete->id);
        if ($existingItem) {
            throw new \RuntimeException('Este paquete certificado ya está en el carrito. No se volvió a cobrar.');
        }

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
            'origen_tipo' => PaqueteCerti::class,
            'origen_id' => (int) $paquete->id,
            'confirmar_reagregar' => $confirmarReagregar,
            'codigo' => (string) ($paquete->codigo ?? ''),
            'titulo' => $tituloServicio,
            'nombre_servicio' => $tituloServicio,
            'nombre_destinatario' => (string) ($paquete->destinatario ?? ''),
            'servicios_extra' => [],
            'resumen_origen' => array_merge([
                'codigo' => (string) ($paquete->codigo ?? ''),
                'contenido' => (string) ($paquete->tipo ?? 'CERTIFICADO'),
                'peso' => $peso,
                'destinatario' => (string) ($paquete->destinatario ?? ''),
                'direccion' => (string) ($paquete->zona ?? ''),
                'ciudad' => (string) ($paquete->cuidad ?? ''),
                'actividad_economica' => (string) ($servicio->actividadEconomica ?? ''),
                'codigo_sin' => (string) ($servicio->codigoSin ?? ''),
                'codigo_producto' => (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                'descripcion_servicio' => $descripcionServicio,
                'unidad_medida' => $servicio->unidadMedida ?? 58,
            ], $this->buildServicioAnalyticsResumen(
                $servicio,
                $tituloServicio,
                (string) ($paquete->codigo ?? ''),
                (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                'CERTIFICADAS'
            )),
            'cantidad' => 1,
            'monto_base' => $montoBase,
            'monto_extras' => 0,
            'total_linea' => $montoBase,
        ]));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar item remoto.');
        }
        return $cart;
    }

    public function addPaqueteInt(User $user, PaqueteInt $paquete, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $paquete->loadMissing('servicio');
        $servicioInternacional = $this->resolveServicioInternacional();
        $servicioFiscal = $this->resolveFiscalServicio($servicioInternacional, $paquete->servicio, $this->resolveAnyServicioWithFiscalData());
        $servicioPresentacion = $servicioInternacional ?: $paquete->servicio ?: $servicioFiscal;
        $peso = $this->toFloatNumber($paquete->peso ?? 0);
        $montoBase = round($this->toFloatNumber($paquete->precio ?? 0), 2);
        $codigo = (string) ($paquete->codigo ?? '');
        if (trim($codigo) === '') {
            $codigo = (string) ($paquete->cod_especial ?? '');
        }
        $tituloServicio = (string) (
            $servicioPresentacion->nombre_servicio
            ?? $servicioFiscal->nombre_servicio
            ?? 'INTERNACIONAL'
        );
        $descripcionServicio = (string) (
            $servicioPresentacion->descripcion
            ?? $servicioFiscal->descripcion
            ?? $this->buildServicioEnvioDescripcion(
                (string) (
                    $servicioPresentacion->nombre_servicio
                    ?? $servicioFiscal->nombre_servicio
                    ?? 'Internacional'
                )
            )
        );

        $payload = array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
                'origen_tipo' => PaqueteInt::class,
                'origen_id' => (int) $paquete->id,
                'confirmar_reagregar' => $confirmarReagregar,
                'codigo' => $codigo,
                'titulo' => $tituloServicio,
                'nombre_servicio' => $tituloServicio,
                'nombre_destinatario' => (string) ($paquete->destino ?? ''),
                'servicios_extra' => [],
                'resumen_origen' => array_merge([
                    'codigo' => $codigo,
                    'contenido' => 'INTERNO',
                    'peso' => $peso,
                    'destinatario' => (string) ($paquete->destino ?? ''),
                    'direccion' => (string) ($paquete->destino ?? ''),
                    'ciudad' => (string) ($paquete->destino ?? ''),
                    'actividad_economica' => (string) ($servicioFiscal->actividadEconomica ?? $servicioPresentacion->actividadEconomica ?? ''),
                    'codigo_sin' => (string) ($servicioFiscal->codigoSin ?? $servicioPresentacion->codigoSin ?? ''),
                    'codigo_producto' => (string) ($servicioFiscal->codigo ?? $servicioPresentacion->codigo ?? $codigo),
                    'descripcion_servicio' => $descripcionServicio,
                    'unidad_medida' => $servicioFiscal->unidadMedida ?? $servicioPresentacion->unidadMedida ?? 58,
                ], $this->buildServicioAnalyticsResumen(
                    $servicioPresentacion ?: $servicioFiscal,
                    $tituloServicio,
                    $codigo,
                    (string) ($servicioFiscal->codigo ?? $servicioPresentacion->codigo ?? $codigo),
                    'INTERNACIONAL'
                )),
                'cantidad' => 1,
                'monto_base' => $montoBase,
                'monto_extras' => 0,
                'total_linea' => $montoBase,
            ]
        );

        $this->rejectDuplicateDraftItemByOrigin($user, PaqueteInt::class, (int) $paquete->id);

        $body = $this->request('POST', '/cart/items/upsert', $payload);

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar item remoto.');
        }

        return $cart;
    }

    public function addPaqueteContrato(User $user, Recojo $paquete, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $servicio = $this->resolveFiscalServicio(
            $this->resolveModuloServicio('CONTRATOS'),
            $this->resolveModuloServicio('ORDINARIAS'),
            $this->resolveModuloServicio('CERTIFICADAS')
        );
        $montoBase = round($this->toFloatNumber($paquete->precio ?? 0), 2);
        $peso = $this->toFloatNumber($paquete->peso ?? 0);
        $cantidadInicial = max(1, (int) ($paquete->cantidad ?? 1));

        $this->rejectDuplicateDraftItemByOrigin($user, Recojo::class, (int) $paquete->id);

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
                'origen_tipo' => Recojo::class,
                'origen_id' => (int) $paquete->id,
                'confirmar_reagregar' => $confirmarReagregar,
                'codigo' => (string) ($paquete->codigo ?? ''),
                'titulo' => (string) ($servicio->nombre_servicio ?? 'Paquete contrato'),
                'nombre_servicio' => (string) ($servicio->nombre_servicio ?? 'PAQUETE CONTRATO'),
                'nombre_destinatario' => (string) ($paquete->nombre_d ?? ''),
                'servicios_extra' => [],
                'resumen_origen' => array_merge([
                    'codigo' => (string) ($paquete->codigo ?? ''),
                    'contenido' => (string) ($paquete->contenido ?? 'CONTRATO'),
                    'peso' => $peso,
                    'destinatario' => (string) ($paquete->nombre_d ?? ''),
                    'direccion' => (string) ($paquete->direccion_d ?? ''),
                    'ciudad' => (string) ($paquete->destino ?? ''),
                    'actividad_economica' => (string) ($servicio->actividadEconomica ?? ''),
                    'codigo_sin' => (string) ($servicio->codigoSin ?? ''),
                    'codigo_producto' => (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                    'descripcion_servicio' => (string) ($servicio->descripcion ?? $servicio->nombre_servicio ?? 'PAQUETE CONTRATO'),
                    'unidad_medida' => $servicio->unidadMedida ?? 58,
                ], $this->buildServicioAnalyticsResumen(
                    $servicio,
                    (string) ($servicio->nombre_servicio ?? 'CONTRATOS'),
                    (string) ($paquete->codigo ?? ''),
                    (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                    'CONTRATOS'
                )),
                'cantidad' => $cantidadInicial,
                'monto_base' => $montoBase,
                'monto_extras' => 0,
                'total_linea' => $montoBase,
            ]
        ));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar item remoto.');
        }

        return $cart;
    }

    public function addConceptoFacturacion(User $user, ConceptoFacturacion $concepto, int $cantidad = 1, ?float $precioUnitario = null, ?string $descripcionServicio = null): object
    {
        $this->assertFacturacionPermission($user);
        $esCasillaIndividual = $this->isIndividualCasillaConcepto($concepto);
        $cantidad = $esCasillaIndividual ? 1 : max(1, $cantidad);
        $precioUnitario = $precioUnitario !== null ? round(max(0, $precioUnitario), 2) : null;
        $descripcionServicio = $descripcionServicio !== null ? trim($descripcionServicio) : null;
        $descripcionServicio = $descripcionServicio !== '' ? $descripcionServicio : null;
        $descripcionServicio = $this->normalizeConceptoFacturacionDescription($descripcionServicio, $concepto);
        $descripcionServicio = $this->composeConceptoFacturacionDescription(
            $this->normalizeConceptoFacturacionFiscalData($concepto)['descripcion_servicio'] ?? '',
            $descripcionServicio
        );
        $descripcionServicio = $this->normalizeConceptoFacturacionDescription($descripcionServicio, $concepto);

        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $esCasillaIndividual
            ? null
            : $this->findEquivalentConceptoDraftItem($draft, $concepto, $precioUnitario);

        if ($existingItem) {
            $cantidadActual = $this->resolveEffectiveDraftItemQuantity($existingItem);
            $montoBase = $precioUnitario !== null
                ? $precioUnitario
                : round((float) data_get($existingItem, 'monto_base', $concepto->precio_base ?? 0), 2);
            $montoExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
            $nuevaCantidad = $cantidadActual + $cantidad;
            $overrides = [
                'cantidad' => $nuevaCantidad,
                'monto_base' => $montoBase,
                'monto_extras' => $montoExtras,
                'total_linea' => round(($montoBase + $montoExtras) * $nuevaCantidad, 2),
            ];

            if ($descripcionServicio !== null && trim((string) data_get($existingItem, 'resumen_origen.descripcion_servicio', '')) === '') {
                $overrides['descripcion_servicio'] = $descripcionServicio;
            }

            $cart = $this->updateDraftItem(
                $user,
                (int) data_get($existingItem, 'id'),
                $this->buildDraftItemUpdatePayload(
                    $existingItem,
                    $overrides
                )
            );

            return $this->normalizeDraftCodesAfterMutation($user, $cart);
        }

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            $this->buildConceptoDraftPayload(
                $concepto,
                $this->resolveConceptoDraftOriginId($draft, $concepto),
                $cantidad,
                $precioUnitario,
                null,
                $descripcionServicio
            )
        ));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar el concepto facturable en el carrito.');
        }

        return $this->normalizeDraftCodesAfterMutation($user, $cart);
    }

    public function addInternationalPackages(
        User $user,
        ConceptoFacturacion $concepto,
        ?string $descripcionServicio,
        array $paquetes,
        ?string $confirmarReagregarCodigo = null,
        bool $allowPendingPrice = false,
        bool $skipExistingPackages = false
    ): object
    {
        $this->assertFacturacionPermission($user);

        $codigoServicio = strtoupper(trim((string) ($concepto->codigo ?? '')));
        if (!in_array($codigoServicio, ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'], true)) {
            throw new \InvalidArgumentException('El concepto no corresponde a un servicio internacional con paquetes.');
        }
        if ($allowPendingPrice && !in_array($codigoServicio, ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'], true)) {
            throw new \InvalidArgumentException('Este concepto no admite agregar paquetes con precio pendiente.');
        }

        $descripcionServicio = $this->normalizeConceptoFacturacionDescription($descripcionServicio, $concepto);
        $descripcionServicio = $this->composeConceptoFacturacionDescription(
            $this->normalizeConceptoFacturacionFiscalData($concepto)['descripcion_servicio'] ?? '',
            $descripcionServicio
        );
        $descripcionServicio = $this->normalizeConceptoFacturacionDescription($descripcionServicio, $concepto);

        $ctx = $this->getRemoteContextForUser($user);
        $cart = $ctx['draft'] ?? null;
        $confirmarReagregarCodigo = strtoupper(trim((string) $confirmarReagregarCodigo));
        $codigosRegistrados = collect($cart?->items ?? [])
            ->filter(function ($item) use ($codigoServicio, $concepto) {
                return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
                    && $this->resolveDraftConceptoFacturacionId($item) === (int) $concepto->id
                    && strtoupper(trim((string) data_get($item, 'resumen_origen.codigo_servicio', ''))) === $codigoServicio;
            })
            ->mapWithKeys(fn ($item) => [mb_strtoupper(trim((string) data_get($item, 'resumen_origen.codigo_paquete', ''))) => true])
            ->all();
        $codigosSolicitados = [];
        $nextOriginId = collect($cart?->items ?? [])
            ->filter(fn ($item) => ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\'))
            ->map(fn ($item) => (int) data_get($item, 'origen_id', 0))
            ->push((int) $concepto->id)
            ->max() + 1;

        foreach ($paquetes as $paquete) {
            $codigoPaquete = trim((string) ($paquete['codigo'] ?? ''));
            $peso = round(max(0, (float) ($paquete['peso'] ?? 0)), 3);
            $precioUnitario = round(max(0, (float) ($paquete['precio'] ?? 0)), 2);
            if ($codigoPaquete === '' || $peso <= 0 || ($precioUnitario <= 0 && !$allowPendingPrice)) {
                throw new \InvalidArgumentException('Cada paquete internacional requiere codigo, peso y precio.');
            }

            $codigoNormalizado = mb_strtoupper($codigoPaquete);
            if (isset($codigosSolicitados[$codigoNormalizado])) {
                throw new \InvalidArgumentException('El codigo de paquete ' . $codigoPaquete . ' esta repetido en este registro.');
            }
            $codigosSolicitados[$codigoNormalizado] = true;

            if (isset($codigosRegistrados[$codigoNormalizado])) {
                if ($skipExistingPackages || $confirmarReagregarCodigo !== '') {
                    continue;
                }
                throw new \InvalidArgumentException('El codigo de paquete ' . $codigoPaquete . ' ya esta registrado para este servicio.');
            }
            $codigosRegistrados[$codigoNormalizado] = true;

            $codigoCompleto = $codigoServicio . '-' . $codigoPaquete;

            $payload = $this->buildConceptoDraftPayload(
                $concepto,
                $nextOriginId++,
                1,
                $precioUnitario,
                $codigoCompleto,
                $descripcionServicio
            );
            $payload['codigo_paquete'] = $codigoPaquete;
            $payload['peso'] = $peso;
            $payload['confirmar_reagregar'] = $confirmarReagregarCodigo !== ''
                && $codigoNormalizado === $confirmarReagregarCodigo;
            $payload['resumen_origen']['codigo_paquete'] = $codigoPaquete;
            $payload['resumen_origen']['codigo_servicio'] = $codigoServicio;
            $payload['resumen_origen']['peso'] = $peso;

            $body = $this->request('POST', '/cart/items/upsert', array_merge(
                $this->originUserPayload($user),
                $this->originSucursalPayload($user),
                $payload
            ));
            $cart = $this->toCart(data_get($body, 'cart'));

            if (!$cart) {
                throw new \RuntimeException('No se pudo guardar uno de los paquetes internacionales en el carrito.');
            }
        }

        return $cart ?: throw new \RuntimeException('No se pudo guardar los paquetes internacionales en el carrito.');
    }

    public function addScannedItemByCode(User $user, SitraIpsClient $ipsClient, string $codigo, ?string $selectedType = null, ?int $selectedRecordId = null, bool $confirmarReagregar = false): array
    {
        $this->assertFacturacionPermission($user);

        $codigoNormalizado = strtoupper(trim($codigo));
        if ($codigoNormalizado === '') {
            throw new \RuntimeException('Ingresa un codigo valido para escanear.');
        }

        $s10 = InternationalS10BillingClassifier::classify($codigoNormalizado);
        if (!empty($s10['format_valid'])) {
            if (($s10['status'] ?? null) !== 'suggested') {
                throw new \RuntimeException('El indicador S10 ' . $s10['service_indicator'] . ' requiere revisar manualmente el concepto de facturacion.');
            }

            return $this->addScannedInternationalS10($user, $s10, $confirmarReagregar, $ipsClient);
        }

        $matches = collect();

        $contrato = Recojo::query()
            ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigoNormalizado])
            ->first();
        if ($contrato) {
            $matches->push([
                'type' => 'contrato',
                'label' => 'Paquete Contrato',
                'record' => $contrato,
                'match_source' => 'codigo',
                'match_priority' => 100,
            ]);
        }

        $ordinario = PaqueteOrdi::query()
            ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigoNormalizado])
            ->first();
        if ($ordinario) {
            $matches->push([
                'type' => 'ordinario',
                'label' => 'Paquete Ordinario',
                'record' => $ordinario,
                'match_source' => 'codigo',
                'match_priority' => 100,
            ]);
        }

        $certificado = PaqueteCerti::query()
            ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigoNormalizado])
            ->first();
        if ($certificado) {
            $matches->push([
                'type' => 'certificado',
                'label' => 'Paquete Certificado',
                'record' => $certificado,
                'match_source' => 'codigo',
                'match_priority' => 100,
            ]);
        }

        $interno = PaqueteInt::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado]);
            })
            ->first();
        if ($interno) {
            $internoCodigo = strtoupper(trim((string) ($interno->codigo ?? '')));
            $internoCodEspecial = strtoupper(trim((string) ($interno->cod_especial ?? '')));
            $internoMatchSource = $internoCodigo === $codigoNormalizado ? 'codigo' : 'cod_especial';
            $matches->push([
                'type' => 'interno',
                'label' => 'Paquete Interno',
                'record' => $interno,
                'match_source' => $internoMatchSource,
                'match_priority' => $internoMatchSource === 'codigo' ? 100 : 50,
            ]);
        }

        $ems = PaqueteEms::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado]);
            })
            ->first();
        if ($ems) {
            $emsCodigo = strtoupper(trim((string) ($ems->codigo ?? '')));
            $emsCodEspecial = strtoupper(trim((string) ($ems->cod_especial ?? '')));
            $emsMatchSource = $emsCodigo === $codigoNormalizado ? 'codigo' : 'cod_especial';
            $matches->push([
                'type' => 'ems',
                'label' => 'Paquete EMS',
                'record' => $ems,
                'match_source' => $emsMatchSource,
                'match_priority' => $emsMatchSource === 'codigo' ? 100 : 50,
            ]);
        }

        $solicitudEms = SolicitudCliente::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(COALESCE(codigo_solicitud, \'\'))) = trim(upper(?))', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(barcode, \'\'))) = trim(upper(?))', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado]);
            })
            ->first();
        if ($solicitudEms) {
            $solicitudCodigo = strtoupper(trim((string) ($solicitudEms->codigo_solicitud ?? '')));
            $solicitudBarcode = strtoupper(trim((string) ($solicitudEms->barcode ?? '')));
            $solicitudCodEspecial = strtoupper(trim((string) ($solicitudEms->cod_especial ?? '')));
            $solicitudMatchSource = $solicitudCodigo === $codigoNormalizado
                ? 'codigo_solicitud'
                : ($solicitudBarcode === $codigoNormalizado ? 'barcode' : 'cod_especial');
            $matches->push([
                'type' => 'solicitud_ems',
                'label' => 'Solicitud EMS',
                'record' => $solicitudEms,
                'match_source' => $solicitudMatchSource,
                'match_priority' => in_array($solicitudMatchSource, ['codigo_solicitud', 'barcode'], true) ? 100 : 50,
            ]);
        }

        if ($matches->isEmpty()) {
            throw new \RuntimeException('No se encontro ningun paquete de Contratos, Ordinarios, Certificados, Internos, EMS o Solicitudes EMS con ese codigo.');
        }

        $bestPriority = (int) $matches->max('match_priority');
        $preferredMatches = $matches
            ->filter(fn ($match) => (int) ($match['match_priority'] ?? 0) === $bestPriority)
            ->values();

        if ($selectedType !== null && $selectedType !== '') {
            $preferredMatches = $preferredMatches
                ->filter(function ($match) use ($selectedType, $selectedRecordId) {
                    if ((string) ($match['type'] ?? '') !== $selectedType) {
                        return false;
                    }

                    if ($selectedRecordId !== null && $selectedRecordId > 0) {
                        return (int) data_get($match, 'record.id', 0) === $selectedRecordId;
                    }

                    return true;
                })
                ->values();
        }

        if ($preferredMatches->count() > 1) {
            throw new FacturacionScanConflictException(
                'El codigo existe en varios modulos. Selecciona el registro correcto antes de agregarlo al carrito.',
                $this->formatScanConflictMatches($preferredMatches)
            );
        }

        if ($preferredMatches->isEmpty()) {
            $labels = $matches->pluck('label')->implode(', ');
            throw new \RuntimeException('El codigo existe en varios modulos (' . $labels . '). Revisa el registro antes de agregarlo al carrito.');
        }

        $match = $preferredMatches->first();
        $record = $match['record'];

        $cart = match ($match['type']) {
            'contrato' => $this->addPaqueteContrato($user, $record, $confirmarReagregar),
            'ordinario' => $this->addPaqueteOrdi($user, $record, $confirmarReagregar),
            'certificado' => $this->addPaqueteCerti($user, $record, $confirmarReagregar),
            'interno' => $this->addPaqueteInt($user, $record, $confirmarReagregar),
            'ems' => $this->addPaqueteEms($user, $record, $confirmarReagregar),
            'solicitud_ems' => $this->addSolicitudEms($user, $record, $confirmarReagregar),
            default => throw new \RuntimeException('El codigo escaneado no tiene un modulo compatible con Facturacion.'),
        };
        $cartItem = $this->findDraftItemByOrigin($cart, $record::class, (int) ($record->id ?? 0));

        return [
            'cart' => $cart,
            'item' => [
                'type' => (string) $match['type'],
                'label' => (string) $match['label'],
                'code' => (string) ($record->codigo ?? $codigoNormalizado),
                'record_id' => (int) ($record->id ?? 0),
                'cantidad' => max(1, (int) data_get($cartItem, 'cantidad', 1)),
            ],
        ];
    }

    private function addScannedInternationalS10(User $user, array $suggestion, bool $confirmarReagregar, SitraIpsClient $ipsClient): array
    {
        $packageCode = (string) ($suggestion['normalized_code'] ?? '');
        $serviceCode = strtoupper(trim((string) ($suggestion['concept_code'] ?? '')));
        $concepto = ConceptoFacturacion::query()
            ->where('codigo', $serviceCode)
            ->where('activo', true)
            ->first();

        if (!$concepto) {
            throw new \RuntimeException('El concepto ' . $serviceCode . ' no esta activo en Facturacion.');
        }

        $context = $this->getRemoteContextForUser($user);
        $existingInternationalItem = collect(data_get($context, 'draft.items', []))->first(function ($item) use ($serviceCode, $packageCode) {
            return ltrim((string) data_get($item, 'origen_tipo', ''), chr(92)) === ltrim(ConceptoFacturacion::class, chr(92))
                && strtoupper(trim((string) data_get($item, 'resumen_origen.codigo_servicio', ''))) === $serviceCode
                && strtoupper(str_replace(['-', ' '], '', trim((string) data_get($item, 'resumen_origen.codigo_paquete', '')))) === $packageCode;
        });

        if ($existingInternationalItem) {
            throw new \RuntimeException('Este paquete internacional ya esta en el carrito. No se volvio a cobrar.');
        }

        $weight = $this->resolveScannedInternationalWeight($packageCode, $ipsClient);
        if ($weight === null || $weight <= 0) {
            throw new \RuntimeException('Se reconocio el codigo S10 y el concepto ' . $serviceCode . ', pero IPS no devolvio un peso valido y tampoco se encontro un peso local. No se agrego para evitar facturarlo sin peso.');
        }

        $cart = $this->addInternationalPackages(
            $user,
            $concepto,
            null,
            [[
                'codigo' => $packageCode,
                'peso' => round($weight, 3),
                'precio' => 0,
            ]],
            $confirmarReagregar ? $packageCode : null,
            true,
            false
        );

        return [
            'cart' => $cart,
            'item' => [
                'type' => 'internacional',
                'label' => trim((string) ($suggestion['concept_name'] ?? 'Paquete Internacional')) . ' · ' . $serviceCode,
                'code' => $packageCode,
                'record_id' => (int) $concepto->id,
                'cantidad' => 1,
            ],
        ];
    }

    private function resolveScannedInternationalWeight(string $packageCode, SitraIpsClient $ipsClient): ?float
    {
        $normalizedCode = strtoupper(str_replace(['-', ' '], '', trim($packageCode)));
        $cacheKey = 'facturacion.s10_weight.v1.' . sha1($normalizedCode);
        $cachedWeight = Cache::get($cacheKey);
        if (is_numeric($cachedWeight) && (float) $cachedWeight > 0) {
            return round((float) $cachedWeight, 3);
        }

        try {
            $ipsPackage = (array) data_get($ipsClient->package($normalizedCode), 'package', []);
            $ipsWeight = data_get($ipsPackage, 'weight_kg', data_get($ipsPackage, 'peso'));
            if (is_numeric($ipsWeight) && (float) $ipsWeight > 0) {
                $weight = round((float) $ipsWeight, 3);
                Cache::put($cacheKey, $weight, now()->addMinutes(10));

                return $weight;
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo consultar el peso S10 en IPS para Facturacion.', [
                'codigo' => $normalizedCode,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }

        $matchCode = fn ($column) => "REPLACE(REPLACE(trim(upper(COALESCE({$column}, ''))), '-', ''), ' ', '') = ?";

        $weightLookups = [
            fn () => PaqueteUpu::query()->whereRaw($matchCode('codigo'), [$normalizedCode])->value('peso'),
            fn () => PaqueteEms::query()->where(function ($query) use ($matchCode, $normalizedCode) {
                $query->whereRaw($matchCode('codigo'), [$normalizedCode])
                    ->orWhereRaw($matchCode('cod_especial'), [$normalizedCode]);
            })->value('peso'),
            fn () => PaqueteInt::query()->where(function ($query) use ($matchCode, $normalizedCode) {
                $query->whereRaw($matchCode('codigo'), [$normalizedCode])
                    ->orWhereRaw($matchCode('cod_especial'), [$normalizedCode]);
            })->value('peso'),
            fn () => PaqueteCerti::query()->where(function ($query) use ($matchCode, $normalizedCode) {
                $query->whereRaw($matchCode('codigo'), [$normalizedCode])
                    ->orWhereRaw($matchCode('cod_especial'), [$normalizedCode]);
            })->value('peso'),
            fn () => PaqueteOrdi::query()->whereRaw($matchCode('codigo'), [$normalizedCode])->value('peso'),
            fn () => Recojo::query()->where(function ($query) use ($matchCode, $normalizedCode) {
                $query->whereRaw($matchCode('codigo'), [$normalizedCode])
                    ->orWhereRaw($matchCode('cod_especial'), [$normalizedCode]);
            })->value('peso'),
        ];

        foreach ($weightLookups as $lookup) {
            $weight = $lookup();
            if (is_numeric($weight) && (float) $weight > 0) {
                return $this->toFloatNumber($weight);
            }
        }

        return null;
    }

    private function formatScanConflictMatches(\Illuminate\Support\Collection $matches): array
    {
        return $matches
            ->map(function ($match) {
                $record = $match['record'] ?? null;
                $source = (string) ($match['match_source'] ?? 'codigo');

                return [
                    'type' => (string) ($match['type'] ?? ''),
                    'label' => (string) ($match['label'] ?? 'Registro'),
                    'record_id' => (int) data_get($record, 'id', 0),
                    'match_source' => $source,
                    'match_source_label' => match ($source) {
                        'barcode' => 'Barcode',
                        'codigo_solicitud' => 'Codigo solicitud',
                        'cod_especial' => 'Codigo especial',
                        default => 'Codigo',
                    },
                    'code' => $this->resolveScanConflictCode($match),
                ];
            })
            ->values()
            ->all();
    }

    private function resolveScanConflictCode(array $match): string
    {
        $record = $match['record'] ?? null;
        $source = (string) ($match['match_source'] ?? 'codigo');

        return trim((string) match ($source) {
            'barcode' => data_get($record, 'barcode', ''),
            'codigo_solicitud' => data_get($record, 'codigo_solicitud', ''),
            'cod_especial' => data_get($record, 'cod_especial', ''),
            default => data_get($record, 'codigo', ''),
        });
    }

    public function addSolicitudEms(User $user, SolicitudCliente $solicitud, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $solicitud->loadMissing(['servicioExtra', 'tarifarioTiktoker.servicioExtra']);
        $montoBase = round((float) ($solicitud->precio ?? 0), 2);
        $servicioExtraNombre = trim((string) (
            $solicitud->servicioExtra->nombre
            ?? optional($solicitud->tarifarioTiktoker)->servicioExtra->nombre
            ?? 'EMS'
        ));
        $servicioExtraDescripcion = trim((string) (
            $solicitud->servicioExtra->descripcion
            ?? optional($solicitud->tarifarioTiktoker)->servicioExtra->descripcion
            ?? ''
        ));
        $nombreServicio = $servicioExtraNombre;
        $tituloSolicitud = $this->resolveSolicitudEmsTitulo($nombreServicio);
        $nombreServicioFacturacion = $this->resolveSolicitudEmsNombreServicio($nombreServicio, $tituloSolicitud);
        $fiscalData = $this->resolveSolicitudEmsFiscalData($nombreServicio, $tituloSolicitud, $servicioExtraDescripcion);
        $cantidadInicial = max(1, (int) ($solicitud->cantidad ?? 1));

        $ctx = $this->getRemoteContextForUser($user);
        $existingItem = $this->findDraftItemByOrigin($ctx['draft'] ?? null, SolicitudCliente::class, (int) $solicitud->id);
        if ($existingItem) {
            $cantidadActual = $this->resolveEffectiveDraftItemQuantity($existingItem);
            $montoBase = round((float) data_get($existingItem, 'monto_base', data_get($existingItem, 'precio', 0)), 2);
            $montoExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
            $nuevaCantidad = $cantidadActual + $cantidadInicial;

            return $this->updateDraftItem(
                $user,
                (int) data_get($existingItem, 'id'),
                $this->buildDraftItemUpdatePayload($existingItem, [
                    'titulo' => $tituloSolicitud,
                    'nombre_servicio' => $nombreServicioFacturacion,
                    'cantidad' => $nuevaCantidad,
                    'monto_base' => $montoBase,
                    'monto_extras' => $montoExtras,
                    'total_linea' => round(($montoBase + $montoExtras) * $nuevaCantidad, 2),
                    'actividad_economica' => $fiscalData['actividad_economica'],
                    'codigo_sin' => $fiscalData['codigo_sin'],
                    'codigo_producto' => $fiscalData['codigo_producto'],
                    'descripcion_servicio' => $fiscalData['descripcion_servicio'],
                    'unidad_medida' => $fiscalData['unidad_medida'],
                    'codigo_paquete' => (string) ($solicitud->codigo_solicitud ?? ''),
                    'codigo_detalle_enviado' => (string) ($solicitud->codigo_solicitud ?? ''),
                    'codigo_servicio' => $this->buildServicioAnalyticsCodigo($nombreServicio, (string) $fiscalData['codigo_producto']),
                    'servicio_nombre' => $this->normalizeServicioAnalyticsNombre($nombreServicio),
                    'servicio_familia' => $this->isSolicitudDeliveryExpress(strtoupper($nombreServicio))
                        ? 'DELIVERY_EXPRESS'
                        : 'EMS',
                    'codigo_producto_fiscal' => (string) $fiscalData['codigo_producto'],
                    'confirmar_reagregar' => $confirmarReagregar,
                ])
            );
        }

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
                'origen_tipo' => SolicitudCliente::class,
                'origen_id' => (int) $solicitud->id,
                'confirmar_reagregar' => $confirmarReagregar,
                'codigo' => (string) ($solicitud->codigo_solicitud ?? ''),
                'titulo' => $tituloSolicitud,
                'nombre_servicio' => $nombreServicioFacturacion,
                'nombre_destinatario' => (string) ($solicitud->nombre_destinatario ?? ''),
                'servicios_extra' => [],
                'resumen_origen' => array_merge([
                    'codigo' => (string) ($solicitud->codigo_solicitud ?? ''),
                    'contenido' => (string) ($solicitud->contenido ?? ''),
                    'peso' => (float) ($solicitud->peso ?? 0),
                    'destinatario' => (string) ($solicitud->nombre_destinatario ?? ''),
                    'direccion' => (string) ($solicitud->direccion ?? ''),
                    'ciudad' => (string) ($solicitud->ciudad ?? ''),
                    'actividad_economica' => $fiscalData['actividad_economica'],
                    'codigo_sin' => $fiscalData['codigo_sin'],
                    'codigo_producto' => $fiscalData['codigo_producto'],
                    'descripcion_servicio' => $fiscalData['descripcion_servicio'],
                    'unidad_medida' => $fiscalData['unidad_medida'],
                ], [
                    'codigo_paquete' => (string) ($solicitud->codigo_solicitud ?? ''),
                    'codigo_detalle_enviado' => (string) ($solicitud->codigo_solicitud ?? ''),
                    'codigo_servicio' => $this->buildServicioAnalyticsCodigo($nombreServicio, (string) $fiscalData['codigo_producto']),
                    'servicio_nombre' => $this->normalizeServicioAnalyticsNombre($nombreServicio),
                    'servicio_familia' => $this->isSolicitudDeliveryExpress(strtoupper($nombreServicio))
                        ? 'DELIVERY_EXPRESS'
                        : 'EMS',
                    'codigo_producto_fiscal' => (string) $fiscalData['codigo_producto'],
                    'importe_facturado_snapshot' => $montoBase,
                ]),
                'cantidad' => $cantidadInicial,
                'monto_base' => $montoBase,
                'monto_extras' => 0,
                'total_linea' => $montoBase,
            ]
        ));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar la solicitud EMS en facturacion.');
        }

        return $cart;
    }

    private function resolveSolicitudEmsTitulo(?string $nombreServicio): string
    {
        $normalized = strtoupper(trim((string) $nombreServicio));

        if ($this->isSolicitudDeliveryExpress($normalized)) {
            return 'Delivery Express';
        }

        return 'Solicitud';
    }

    private function resolveSolicitudEmsFiscalData(
        ?string $nombreServicioExtra,
        ?string $tituloSolicitud = null,
        ?string $descripcionServicioExtra = null
    ): array
    {
        $nombre = strtoupper(trim((string) $nombreServicioExtra));
        $codigoProducto = 'SRVE-01';

        if (str_contains($nombre, 'VENTANILLA A VENTANILLA')) {
            $codigoProducto = 'SRVE-02';
        }

        return array_merge(self::EMS_SOLICITUD_FISCAL_DATA, [
            'codigo_producto' => $codigoProducto,
            'descripcion_servicio' => $this->resolveSolicitudEmsDescripcion(
                $nombreServicioExtra,
                $tituloSolicitud,
                $descripcionServicioExtra
            ),
        ]);
    }

    private function resolveSolicitudEmsNombreServicio(?string $nombreServicio, ?string $tituloSolicitud = null): string
    {
        $normalized = strtoupper(trim((string) $nombreServicio));

        if ($this->isSolicitudDeliveryExpress($normalized)) {
            return trim((string) ($tituloSolicitud ?: 'Delivery Express'));
        }

        return trim((string) $nombreServicio);
    }

    private function resolveSolicitudEmsDescripcion(
        ?string $nombreServicio,
        ?string $tituloSolicitud = null,
        ?string $descripcionServicioExtra = null
    ): string
    {
        $normalized = strtoupper(trim((string) $nombreServicio));
        $descripcionReal = trim((string) $descripcionServicioExtra);

        if ($descripcionReal !== '') {
            return $descripcionReal;
        }

        if (str_contains($normalized, 'PUERTA A PUERTA')) {
            return 'Servicio de puerta a puerta - Envio paqueteria';
        }

        if (str_contains($normalized, 'PUERTA A VENTANILLA')) {
            return 'Servicio de puerta a ventanilla - Envio paqueteria';
        }

        if (str_contains($normalized, 'VENTANILLA A VENTANILLA')) {
            return 'Servicio de ventanilla a ventanilla - Envio paqueteria';
        }

        if ($this->isSolicitudDeliveryExpress($normalized)) {
            return 'Delivery Express - Envio paqueteria';
        }

        return trim((string) ($tituloSolicitud ?: 'Solicitud')) . ' - Envio paqueteria';
    }

    private function isSolicitudDeliveryExpress(string $normalizedServiceName): bool
    {
        return $normalizedServiceName !== ''
            && (
                str_contains($normalizedServiceName, 'DELIVERY')
                || str_contains($normalizedServiceName, 'PUERTA A PUERTA')
                || str_contains($normalizedServiceName, 'PUERTA A VENTANILLA')
                || str_contains($normalizedServiceName, 'VENTANILLA A VENTANILLA')
            );
    }

    public function addPaqueteOrdi(User $user, PaqueteOrdi $paquete, bool $confirmarReagregar = false): object
    {
        $this->assertFacturacionPermission($user);

        $paquete->loadMissing('servicio');
        $servicio = $this->resolveFiscalServicio($paquete->servicio, $this->resolveModuloServicio('ORDINARIAS'))
            ?: $paquete->servicio
            ?: $this->resolveModuloServicio('ORDINARIAS');
        $peso = $this->toFloatNumber($paquete->peso ?? 0);
        $montoBase = $this->resolveOrdiMontoBase($paquete);
        $cantidadInicial = 1;
        $tituloServicio = 'Ordinarias';
        $descripcionServicio = trim((string) ($servicio->descripcion ?? ''));
        if ($descripcionServicio === '') {
            $descripcionServicio = 'Servicio Ordinarias - Entrega de paquete';
        }

        $ctx = $this->getRemoteContextForUser($user);
        $existingItem = $this->findDraftItemByOrigin($ctx['draft'] ?? null, PaqueteOrdi::class, (int) $paquete->id);
        if ($existingItem) {
            throw new \RuntimeException('Este paquete ordinario ya está en el carrito. No se volvió a cobrar.');
        }

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            [
            'origen_tipo' => PaqueteOrdi::class,
            'origen_id' => (int) $paquete->id,
            'confirmar_reagregar' => $confirmarReagregar,
            'codigo' => (string) ($paquete->codigo ?? ''),
            'titulo' => $tituloServicio,
            'nombre_servicio' => $tituloServicio,
            'nombre_destinatario' => (string) ($paquete->destinatario ?? ''),
            'servicios_extra' => [],
            'resumen_origen' => array_merge([
                'codigo' => (string) ($paquete->codigo ?? ''),
                'contenido' => (string) ($paquete->observaciones ?? 'ORDINARIO'),
                'peso' => $peso,
                'destinatario' => (string) ($paquete->destinatario ?? ''),
                'direccion' => (string) ($paquete->zona ?? ''),
                'ciudad' => (string) ($paquete->ciudad ?? ''),
                'actividad_economica' => (string) ($servicio->actividadEconomica ?? ''),
                'codigo_sin' => (string) ($servicio->codigoSin ?? ''),
                'codigo_producto' => (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                'descripcion_servicio' => $descripcionServicio,
                'unidad_medida' => $servicio->unidadMedida ?? 58,
            ], $this->buildServicioAnalyticsResumen(
                $servicio,
                $tituloServicio,
                (string) ($paquete->codigo ?? ''),
                (string) ($servicio->codigo ?? ($paquete->codigo ?? '')),
                'ORDINARIAS'
            )),
            'cantidad' => 1,
            'monto_base' => $montoBase,
            'monto_extras' => 0,
            'total_linea' => $montoBase,
        ]));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo guardar item remoto.');
        }
        return $cart;
    }

    public function removeItem(User $user, int $itemId, ?int $cantidad = null, ?int $currentQuantity = null): ?object
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $this->findDraftItemById($draft, $itemId);

        if (!$existingItem) {
            throw new ModelNotFoundException('Item de facturacion no encontrado.');
        }

        $effectiveQuantity = max(
            $this->resolveEffectiveDraftItemQuantity($existingItem),
            max(1, (int) ($currentQuantity ?? 1))
        );
        $requestedQuantity = max(1, min($effectiveQuantity, (int) ($cantidad ?? $effectiveQuantity)));

        if ($requestedQuantity < $effectiveQuantity) {
            $montoBase = round((float) data_get($existingItem, 'monto_base', data_get($existingItem, 'precio', 0)), 2);
            $montoExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
            $remainingQuantity = max(1, $effectiveQuantity - $requestedQuantity);

            return $this->updateDraftItem(
                $user,
                $itemId,
                $this->buildDraftItemUpdatePayload($existingItem, [
                    'cantidad' => $remainingQuantity,
                    'monto_base' => $montoBase,
                    'monto_extras' => $montoExtras,
                    'total_linea' => round(($montoBase + $montoExtras) * $remainingQuantity, 2),
                ])
            );
        }

        try {
            $body = $this->request('DELETE', '/cart/items/' . $itemId, ['origen_usuario_id' => (string) $user->id]);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), '404')) {
                throw new ModelNotFoundException('Item de facturacion no encontrado.');
            }
            throw $e;
        }
        return $this->toCart(data_get($body, 'cart'));
    }

    public function updateDraftItem(User $user, int $itemId, array $payload, bool $normalizeCodes = true): object
    {
        try {
            $body = $this->request('PUT', '/cart/items/' . $itemId, array_merge($payload, [
                'origen_usuario_id' => (string) $user->id,
            ]));
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), '404')) {
                throw new ModelNotFoundException('Item de facturacion no encontrado.');
            }
            throw $e;
        }
        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo actualizar item remoto.');
        }
        if (!$normalizeCodes) {
            return $cart;
        }

        return $this->normalizeDraftCodesAfterMutation($user, $cart);
    }

    public function reviseDraftItem(User $user, int $itemId, array $payload): array
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $this->findDraftItemById($draft, $itemId);

        if (!$existingItem) {
            throw new ModelNotFoundException('Item de facturacion no encontrado.');
        }

        if ($this->isDraftItemPriceLocked($existingItem)) {
            $lockedPrice = $this->resolveDraftItemLockedPrice($existingItem);
            $requestedPrice = round((float) ($payload['precio'] ?? 0), 2);

            if (abs($requestedPrice - $lockedPrice) >= 0.01) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'precio' => $this->resolveDraftItemLockedPriceMessage($existingItem),
                ]);
            }

            $payload['precio'] = $lockedPrice;
            $payload['monto_base'] = $lockedPrice;
            $extras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
            $payload['total_linea'] = round(($lockedPrice + $extras) * max(1, (int) ($payload['cantidad'] ?? 1)), 2);
        }

        if (preg_match('/^(SRVE-(?:2|3|4|11|12))(?:\.\d+|\s*-)/i', trim((string) ($payload['codigo'] ?? '')), $matches)) {
            $codigoPaquete = mb_strtoupper(trim((string) ($payload['codigo_paquete'] ?? '')));
            $codigoServicio = strtoupper($matches[1]);
            $duplicado = collect($draft?->items ?? [])->contains(function ($item) use ($itemId, $codigoPaquete, $codigoServicio) {
                if ((int) data_get($item, 'id', 0) === $itemId) {
                    return false;
                }

                return strtoupper(trim((string) data_get($item, 'resumen_origen.codigo_servicio', ''))) === $codigoServicio
                    && mb_strtoupper(trim((string) data_get($item, 'resumen_origen.codigo_paquete', ''))) === $codigoPaquete;
            });

            if ($codigoPaquete !== '' && $duplicado) {
                throw new \InvalidArgumentException('Ese codigo de paquete ya esta registrado para este servicio.');
            }
        }

        if (
            array_key_exists('descripcion_servicio', $payload)
            && ltrim((string) data_get($existingItem, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
        ) {
            $concepto = ConceptoFacturacion::query()->find($this->resolveDraftConceptoFacturacionId($existingItem));
            if ($concepto) {
                $payload['descripcion_servicio'] = $this->normalizeConceptoFacturacionDescription(
                    $payload['descripcion_servicio'] ?? null,
                    $concepto
                );
            }
        }

        $effectiveQuantity = $this->resolveEffectiveDraftItemQuantity($existingItem);
        $requestedQuantity = max(1, (int) ($payload['cantidad'] ?? $effectiveQuantity));

        if ($this->shouldSplitDraftItemForIndividualEdit($existingItem, $payload, $effectiveQuantity, $requestedQuantity)) {
            $cart = $this->splitDraftItemForIndividualEdit($user, $draft, $existingItem, $payload, $effectiveQuantity, $requestedQuantity);

            return [
                'cart' => $cart,
                'split' => true,
                'split_quantity' => $requestedQuantity,
                'remaining_quantity' => max(0, $effectiveQuantity - $requestedQuantity),
            ];
        }

        $cart = $this->updateDraftItem($user, $itemId, $payload);

        return [
            'cart' => $cart,
            'split' => false,
            'split_quantity' => 0,
            'remaining_quantity' => 0,
        ];
    }

    public function explodeDraftItemIntoSingleUnits(User $user, int $itemId): object
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $this->findDraftItemById($draft, $itemId);

        if (!$existingItem) {
            throw new ModelNotFoundException('Item de facturacion no encontrado.');
        }

        if (ltrim((string) data_get($existingItem, 'origen_tipo', ''), '\\') !== ltrim(ConceptoFacturacion::class, '\\')) {
            throw new \RuntimeException('Solo los cobros agrupados pueden desglosarse automaticamente por ahora.');
        }

        $effectiveQuantity = $this->resolveEffectiveDraftItemQuantity($existingItem);
        if ($effectiveQuantity <= 1) {
            return $draft ?: throw new \RuntimeException('El item ya esta individualizado.');
        }

        $currentBase = round((float) data_get($existingItem, 'monto_base', data_get($existingItem, 'precio', 0)), 2);
        $currentExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
        $workingCart = $this->updateDraftItem(
            $user,
            (int) data_get($existingItem, 'id'),
            $this->buildDraftItemUpdatePayload($existingItem, [
                'cantidad' => 1,
                'monto_base' => $currentBase,
                'monto_extras' => $currentExtras,
                'total_linea' => round($currentBase + $currentExtras, 2),
            ]),
            false
        );

        $conceptoId = $this->resolveDraftConceptoFacturacionId($existingItem);
        $concepto = ConceptoFacturacion::query()->find($conceptoId);

        for ($position = 2; $position <= $effectiveQuantity; $position++) {
            $newOriginId = $concepto
                ? $this->resolveConceptoDraftOriginId($workingCart, $concepto)
                : ((int) data_get($existingItem, 'origen_id', 0) + $position);

            $uniqueCode = $this->buildSequentialSplitDraftItemCode(
                (string) data_get($existingItem, 'codigo', ''),
                $workingCart
            );

            $createPayload = $this->buildDraftItemCreatePayload($existingItem, [
                'codigo' => $uniqueCode,
                'cantidad' => 1,
                'monto_base' => $currentBase,
                'precio' => $currentBase,
                'monto_extras' => $currentExtras,
            ], $newOriginId);

            $body = $this->request('POST', '/cart/items/upsert', array_merge(
                $this->originUserPayload($user),
                $this->originSucursalPayload($user),
                $createPayload
            ));

            $workingCart = $this->toCart(data_get($body, 'cart'));
            if (!$workingCart) {
                throw new \RuntimeException('No se pudo crear una de las lineas individuales del desglose.');
            }
        }

        return $this->normalizeDraftCodesAfterMutation($user, $workingCart);
    }

    public function customizeGroupedDraftItemUnits(User $user, int $itemId, array $entries): object
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $this->findDraftItemById($draft, $itemId);

        if (!$existingItem) {
            throw new ModelNotFoundException('Item de facturacion no encontrado.');
        }

        if (ltrim((string) data_get($existingItem, 'origen_tipo', ''), '\\') !== ltrim(ConceptoFacturacion::class, '\\')) {
            throw new \RuntimeException('Solo los cobros agrupados pueden editarse masivamente por ahora.');
        }

        $effectiveQuantity = $this->resolveEffectiveDraftItemQuantity($existingItem);
        if ($effectiveQuantity <= 1) {
            throw new \RuntimeException('El item ya no esta agrupado.');
        }

        $entries = collect($entries)
            ->filter(fn ($entry) => is_array($entry))
            ->values();

        if ($entries->count() !== $effectiveQuantity) {
            throw new \RuntimeException('Debes completar exactamente ' . $effectiveQuantity . ' espacios para este item agrupado.');
        }

        $priceLocked = $this->isDraftItemPriceLocked($existingItem);
        $currentBase = $priceLocked
            ? $this->resolveDraftItemLockedPrice($existingItem)
            : $this->resolveEffectiveDraftItemUnitBaseAmount($existingItem);
        $currentExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
        $currentDescription = (string) data_get($existingItem, 'resumen_origen.descripcion_servicio', '');
        $currentCode = (string) data_get($existingItem, 'codigo', '');

        $normalizedEntries = $entries->map(function (array $entry) use ($currentBase, $currentDescription, $currentCode) {
            return [
                'codigo' => trim((string) ($entry['codigo'] ?? $currentCode)),
                'descripcion_servicio' => trim((string) ($entry['descripcion_servicio'] ?? $currentDescription)),
                'precio' => round((float) ($entry['precio'] ?? $currentBase), 2),
            ];
        });

        if ($priceLocked && $normalizedEntries->contains(fn (array $entry) => abs(round((float) ($entry['precio'] ?? $currentBase), 2) - $currentBase) >= 0.01)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'entries' => $this->resolveDraftItemLockedPriceMessage($existingItem),
            ]);
        }

        $changedEntries = $normalizedEntries->filter(function (array $entry) use ($currentBase, $currentDescription, $currentCode) {
            return trim((string) ($entry['codigo'] ?? $currentCode)) !== $currentCode
                || trim((string) ($entry['descripcion_servicio'] ?? $currentDescription)) !== $currentDescription
                || round((float) ($entry['precio'] ?? $currentBase), 2) !== $currentBase;
        })->values();
        $unchangedCount = max(0, $effectiveQuantity - $changedEntries->count());

        if ($changedEntries->isEmpty()) {
            $groupedCart = $this->updateDraftItem(
                $user,
                (int) data_get($existingItem, 'id'),
                $this->buildDraftItemUpdatePayload($existingItem, [
                    'codigo' => $currentCode,
                    'cantidad' => $effectiveQuantity,
                    'precio' => $currentBase,
                    'monto_base' => $currentBase,
                    'monto_extras' => $currentExtras,
                    'total_linea' => round(($currentBase + $currentExtras) * $effectiveQuantity, 2),
                    'descripcion_servicio' => $currentDescription,
                ])
            );

            return $groupedCart;
        }

        $conceptoId = $this->resolveDraftConceptoFacturacionId($existingItem);
        $concepto = ConceptoFacturacion::query()->find($conceptoId);

        $workingCart = null;
        $remainingEntriesToCreate = collect();

        if ($unchangedCount > 0) {
            $workingCart = $this->updateDraftItem(
                $user,
                (int) data_get($existingItem, 'id'),
                $this->buildDraftItemUpdatePayload($existingItem, [
                    'codigo' => $currentCode,
                    'cantidad' => $unchangedCount,
                    'precio' => $currentBase,
                    'monto_base' => $currentBase,
                    'monto_extras' => $currentExtras,
                    'total_linea' => round(($currentBase + $currentExtras) * $unchangedCount, 2),
                    'descripcion_servicio' => $currentDescription,
                ]),
                false
            );
        } else {
            $firstEntry = (array) $changedEntries->shift();
            $firstDesiredCode = trim((string) ($firstEntry['codigo'] ?? $currentCode));
            $firstCode = $this->resolveSeparatedDraftItemCode(
                $firstDesiredCode !== '' ? $firstDesiredCode : $currentCode,
                $currentCode,
                $draft,
                (int) data_get($existingItem, 'id', 0)
            );

            $workingCart = $this->updateDraftItem(
                $user,
                (int) data_get($existingItem, 'id'),
                $this->buildDraftItemUpdatePayload($existingItem, [
                    'codigo' => $firstCode,
                    'cantidad' => 1,
                    'precio' => round((float) ($firstEntry['precio'] ?? $currentBase), 2),
                    'monto_base' => round((float) ($firstEntry['precio'] ?? $currentBase), 2),
                    'monto_extras' => $currentExtras,
                    'total_linea' => round((float) ($firstEntry['precio'] ?? $currentBase) + $currentExtras, 2),
                    'descripcion_servicio' => (string) ($firstEntry['descripcion_servicio'] ?? $currentDescription),
                ]),
                false
            );

            $remainingEntriesToCreate = $changedEntries->values();
        }

        if ($unchangedCount > 0) {
            $remainingEntriesToCreate = $changedEntries->values();
        }

        foreach ($remainingEntriesToCreate as $index => $entry) {
            $entry = (array) $entry;
            $newOriginId = $concepto
                ? $this->resolveConceptoDraftOriginId($workingCart, $concepto)
                : ((int) data_get($existingItem, 'origen_id', 0) + $index + 1);

            $desiredCode = (string) ($entry['codigo'] ?? $currentCode);
            $uniqueCode = $this->resolveSeparatedDraftItemCode($desiredCode, $currentCode, $workingCart);
            $price = round((float) ($entry['precio'] ?? $currentBase), 2);

            $createPayload = $this->buildDraftItemCreatePayload($existingItem, [
                'codigo' => $uniqueCode,
                'cantidad' => 1,
                'precio' => $price,
                'monto_base' => $price,
                'monto_extras' => $currentExtras,
                'descripcion_servicio' => (string) ($entry['descripcion_servicio'] ?? $currentDescription),
            ], $newOriginId);

            $body = $this->request('POST', '/cart/items/upsert', array_merge(
                $this->originUserPayload($user),
                $this->originSucursalPayload($user),
                $createPayload
            ));

            $workingCart = $this->toCart(data_get($body, 'cart'));
            if (!$workingCart) {
                throw new \RuntimeException('No se pudo guardar una de las lineas individualizadas.');
            }
        }

        $workingCart = $this->enforceCustomizedConceptGroupQuantities(
            $user,
            $workingCart,
            $conceptoId,
            $normalizedEntries
        );

        return $this->normalizeDraftCodesAfterMutation($user, $workingCart);
    }

    private function resolveSeparatedDraftItemCode(
        string $desiredCode,
        string $currentCode,
        ?object $draft,
        ?int $excludeItemId = null
    ): string {
        $desiredCode = trim($desiredCode);
        $currentCode = trim($currentCode);

        if ($desiredCode === '') {
            $desiredCode = $currentCode;
        }

        if ($desiredCode === '') {
            return '';
        }

        if (mb_strtolower($desiredCode) === mb_strtolower($currentCode)) {
            $candidateDraft = $draft;

            if ($excludeItemId !== null && $draft) {
                $filteredItems = collect((array) ($draft->items ?? []))
                    ->reject(fn ($item) => (int) data_get($item, 'id', 0) === $excludeItemId)
                    ->values()
                    ->all();

                $candidateDraft = (object) array_merge((array) $draft, ['items' => $filteredItems]);
            }

            return $this->buildSequentialSplitDraftItemCode($currentCode, $candidateDraft);
        }

        return $this->resolveUniqueDraftItemCodeForCart($desiredCode, $draft, $excludeItemId);
    }

    public function clearDraftCart(User $user): ?object
    {
        $body = $this->request('POST', '/cart/clear', ['origen_usuario_id' => (string) $user->id]);
        return $this->toCart(data_get($body, 'cart'));
    }

    public function emitirBorrador(User $user, array $overrides = [], ?int $cartId = null): array
    {
        if ($cartId !== null && $cartId > 0) {
            $targetCart = $this->fetchVentaById($user, $cartId);
            $this->ensureDraftItemsFiscalDataSynced($user, $targetCart);
            $this->ensureDraftItemCodesUnique($user, $targetCart);
        } else {
            $ctx = $this->getRemoteContextForUser($user);
            $this->ensureDraftItemsFiscalDataSynced($user, $ctx['draft'] ?? null);
            $this->ensureDraftItemCodesUnique($user, $ctx['draft'] ?? null);
            $this->ensureDraftSucursalSynced($user);
        }

        if ($cartId !== null && $cartId > 0) {
            $overrides['cart_id'] = $cartId;
        }

        $body = $this->request('POST', '/cart/emitir', array_merge(
            $overrides,
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        ));
        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException((string) data_get($body, 'respuesta.mensaje', 'No se pudo emitir.'));
        }
        if ($cartId !== null && $cartId > 0 && (int) ($cart->id ?? 0) !== $cartId) {
            throw new \RuntimeException('La API de facturacion devolvio una venta distinta a la solicitada para emitir.');
        }
        return ['carrito' => $cart, 'payload' => [], 'respuesta' => (array) data_get($body, 'respuesta', [])];
    }

    public function consultarEstadoEmision(
        User $user,
        ?int $cartId = null,
        bool $autoEmitInvoice = false,
        bool $allowPendingRetry = true,
        bool $retryUncertainFiscalOrder = false
    ): array
    {
        $payload = [
            'origen_usuario_id' => (string) $user->id,
            'cart_id' => $cartId,
            'auto_emit_invoice' => $autoEmitInvoice,
        ];
        if ($retryUncertainFiscalOrder && $autoEmitInvoice) {
            $payload['reintentar_si_no_encontrada'] = true;
        }

        Log::info('FacturacionCartService consultarEstadoEmision: inicio.', [
            'user_id' => $user->id,
            'cart_id' => $cartId,
            'auto_emit_invoice' => $autoEmitInvoice,
            'allow_pending_retry' => $allowPendingRetry,
            'retry_uncertain_fiscal_order' => $retryUncertainFiscalOrder && $autoEmitInvoice,
        ]);

        $body = $this->request('POST', '/cart/consultar', $payload);
        [$body, $cart] = $this->retryPendingQrConsultIfNeeded($payload, $body, $allowPendingRetry);

        if (!$cart) {
            $cart = $this->toCart(data_get($body, 'cart'));
        }

        if (!$cart) {
            throw new \RuntimeException((string) data_get($body, 'respuesta.mensaje', 'No se pudo consultar.'));
        }

        $respuesta = (array) data_get($body, 'respuesta', []);

        Log::info('FacturacionCartService consultarEstadoEmision: respuesta bridge.', [
            'user_id' => $user->id,
            'cart_id' => $cart->id ?? $cartId,
            'codigo_orden' => $cart->codigo_orden ?? null,
            'estado_pago' => $cart->estado_pago ?? null,
            'estado_emision' => $cart->estado_emision ?? null,
            'qr_transaction_id' => $cart->qr_transaction_id ?? null,
            'respuesta_estado' => $respuesta['estado'] ?? null,
            'respuesta_payment_status' => $respuesta['payment_status'] ?? null,
            'respuesta_codigo_seguimiento' => $respuesta['codigoSeguimiento'] ?? null,
            'respuesta_numero_factura' => data_get($respuesta, 'factura.nroFactura') ?? data_get($respuesta, 'nroFactura'),
        ]);

        if (!$retryUncertainFiscalOrder && $this->shouldAutoEmitPaidQrInvoice($cart, $respuesta, $autoEmitInvoice)) {
            Log::info('FacturacionCartService consultarEstadoEmision: auto factura QR aplicable.', [
                'user_id' => $user->id,
                'cart_id' => $cart->id ?? null,
                'codigo_orden' => $cart->codigo_orden ?? null,
                'estado_pago' => $cart->estado_pago ?? data_get($respuesta, 'estado_pago'),
                'estado_emision' => $cart->estado_emision ?? null,
                'qr_transaction_id' => $cart->qr_transaction_id ?? null,
            ]);
            $attemptStatus = $this->resolveAutoEmitAttemptStatus($cart);
            if ($attemptStatus === 'cooldown' || $attemptStatus === 'locked') {
                Log::info('FacturacionCartService consultarEstadoEmision: auto factura diferida.', [
                    'user_id' => $user->id,
                    'cart_id' => $cart->id ?? null,
                    'codigo_orden' => $cart->codigo_orden ?? null,
                    'attempt_status' => $attemptStatus,
                ]);
                $respuesta['auto_factura_pending'] = true;

                return ['carrito' => $cart, 'respuesta' => $respuesta];
            }

            try {
                $invoiceResult = $this->emitFacturaForPaidQrCart($user, $cart);
                $this->markAutoEmitAttemptCooldown($invoiceResult['carrito'] ?? $cart, 300);

                Log::info('FacturacionCartService consultarEstadoEmision: auto factura ejecutada.', [
                    'user_id' => $user->id,
                    'cart_id' => data_get($invoiceResult, 'carrito.id', $cart->id ?? null),
                    'codigo_orden' => data_get($invoiceResult, 'carrito.codigo_orden', $cart->codigo_orden ?? null),
                    'estado_emision' => data_get($invoiceResult, 'carrito.estado_emision'),
                    'respuesta_estado' => data_get($invoiceResult, 'respuesta.estado'),
                    'respuesta_codigo_seguimiento' => data_get($invoiceResult, 'respuesta.codigoSeguimiento'),
                    'respuesta_numero_factura' => data_get($invoiceResult, 'respuesta.factura.nroFactura') ?? data_get($invoiceResult, 'respuesta.nroFactura'),
                ]);

                return [
                    'carrito' => $invoiceResult['carrito'],
                    'respuesta' => (array) ($invoiceResult['respuesta'] ?? []),
                ];
            } catch (\Throwable $e) {
                $this->clearAutoEmitAttemptCooldown($cart);
                Log::warning('No se pudo emitir automaticamente la factura despues del pago QR.', [
                    'user_id' => $user->id,
                    'cart_id' => $cart->id ?? null,
                    'codigo_orden' => $cart->codigo_orden ?? null,
                    'message' => $e->getMessage(),
                ]);

                $respuesta['auto_factura_error'] = trim($e->getMessage());
            } finally {
                $this->releaseAutoEmitLock($cart);
            }
        }

        return ['carrito' => $cart, 'respuesta' => $respuesta];
    }

    private function retryPendingQrConsultIfNeeded(array $payload, array $body, bool $allowPendingRetry = true): array
    {
        if (!$allowPendingRetry) {
            return [$body, $this->toCart(data_get($body, 'cart'))];
        }

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$this->shouldRetryPendingQrConsult($cart, (array) data_get($body, 'respuesta', []))) {
            return [$body, $cart];
        }

        $delaySeconds = $this->pendingQrConsultDelaySeconds($cart);
        if ($delaySeconds <= 0) {
            return [$body, $cart];
        }

        Log::info('Consulta QR diferida para evitar bloqueo del request.', [
            'cart_id' => $cart->id ?? null,
            'codigo_orden' => $cart->codigo_orden ?? null,
            'delay_seconds' => $delaySeconds,
        ]);

        return [$body, $cart];
    }

    private function shouldRetryPendingQrConsult(?object $cart, array $respuesta): bool
    {
        if (!$cart) {
            return false;
        }

        $canalEmision = strtolower(trim((string) ($cart->canal_emision ?? '')));
        $estadoCart = strtolower(trim((string) ($cart->estado ?? '')));
        $estadoPago = strtolower(trim((string) ($cart->estado_pago ?? data_get($respuesta, 'estado_pago', ''))));
        $paymentStatus = strtolower(trim((string) (
            data_get($respuesta, 'payment_status')
            ?? data_get($respuesta, 'items.0.payment_status')
            ?? ''
        )));
        $transactionId = trim((string) ($cart->qr_transaction_id ?? ''));

        if ($canalEmision !== 'qr' || $transactionId === '') {
            return false;
        }

        if (in_array($estadoPago, ['pagado', 'cancelado'], true)) {
            return false;
        }

        if ($estadoCart !== 'pendiente_pago') {
            return false;
        }

        return in_array($paymentStatus, ['', 'holding', 'pending', 'pendiente'], true);
    }

    private function shouldAutoEmitPaidQrInvoice(?object $cart, array $respuesta, bool $autoEmitInvoice): bool
    {
        if (!$autoEmitInvoice || !$cart) {
            return false;
        }

        $canalEmision = strtolower(trim((string) ($cart->canal_emision ?? '')));
        $metodoPago = strtolower(trim((string) ($cart->metodo_pago ?? '')));
        $estadoEmision = strtoupper(trim((string) ($cart->estado_emision ?? '')));
        $paymentStatuses = $this->qrPaymentStatuses($cart, $respuesta);

        $isQrOrigin = $canalEmision === 'qr' || $metodoPago === 'qr';
        if (!$isQrOrigin) {
            return false;
        }

        if (!$this->containsPaidQrStatus($paymentStatuses)) {
            return false;
        }

        $codigoSeguimientoFiscal = trim((string) (
            $cart->codigo_seguimiento_fiscal
            ?? $cart->codigo_seguimiento
            ?? data_get($respuesta, 'codigoSeguimiento')
            ?? ''
        ));
        $numeroFactura = trim((string) (
            data_get($cart, 'respuesta_emision.factura.nroFactura')
            ?? data_get($cart, 'respuesta_emision.factura.numeroFactura')
            ?? data_get($respuesta, 'factura.nroFactura')
            ?? data_get($respuesta, 'factura.numeroFactura')
            ?? data_get($respuesta, 'nroFactura')
            ?? data_get($respuesta, 'numeroFactura')
            ?? ''
        ));

        if ($codigoSeguimientoFiscal !== '' || $numeroFactura !== '') {
            return false;
        }

        return in_array($estadoEmision, ['', 'NO_APLICA'], true);
    }

    private function qrPaymentStatuses(?object $cart, array $respuesta): array
    {
        return collect([
            data_get($respuesta, 'estado_pago'),
            data_get($respuesta, 'estadoPago'),
            data_get($respuesta, 'payment_status'),
            data_get($respuesta, 'paymentStatus'),
            data_get($respuesta, 'payment_state'),
            data_get($respuesta, 'paymentState'),
            data_get($respuesta, 'items.0.estado_pago'),
            data_get($respuesta, 'items.0.estadoPago'),
            data_get($respuesta, 'items.0.payment_status'),
            data_get($respuesta, 'items.0.paymentStatus'),
            data_get($respuesta, 'items.0.payment_state'),
            data_get($respuesta, 'items.0.paymentState'),
            $cart ? ($cart->estado_pago ?? null) : null,
        ])
            ->map(fn ($status) => strtolower(trim((string) $status)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function containsPaidQrStatus(array $statuses): bool
    {
        return collect($statuses)->contains(fn (string $status) => in_array($status, [
            'pagado',
            'success',
            'paid',
            'completed',
            'approved',
            'confirmed',
        ], true));
    }

    private function resolveAutoEmitAttemptStatus(object $cart): string
    {
        $cartId = (int) ($cart->id ?? 0);
        if ($cartId <= 0) {
            return 'invalid';
        }

        if (Cache::has($this->autoEmitCooldownKey($cartId))) {
            return 'cooldown';
        }

        $lock = Cache::lock($this->autoEmitLockKey($cartId), 30);
        if (!$lock->get()) {
            return 'locked';
        }

        return 'acquired';
    }

    private function releaseAutoEmitLock(object $cart): void
    {
        $cartId = (int) ($cart->id ?? 0);
        if ($cartId <= 0) {
            return;
        }

        try {
            Cache::lock($this->autoEmitLockKey($cartId), 30)->forceRelease();
        } catch (\Throwable) {
            // Si el driver no soporta locks distribuidos, no bloqueamos el flujo.
        }
    }

    private function markAutoEmitAttemptCooldown(object $cart, int $seconds): void
    {
        $cartId = (int) ($cart->id ?? 0);
        if ($cartId <= 0 || $seconds <= 0) {
            return;
        }

        Cache::put($this->autoEmitCooldownKey($cartId), now()->timestamp, now()->addSeconds($seconds));
    }

    private function clearAutoEmitAttemptCooldown(object $cart): void
    {
        $cartId = (int) ($cart->id ?? 0);
        if ($cartId <= 0) {
            return;
        }

        Cache::forget($this->autoEmitCooldownKey($cartId));
    }

    private function autoEmitLockKey(int $cartId): string
    {
        return 'facturacion:qr:auto-emit:lock:' . $cartId;
    }

    private function autoEmitCooldownKey(int $cartId): string
    {
        return 'facturacion:qr:auto-emit:cooldown:' . $cartId;
    }

    private function emitFacturaForPaidQrCart(User $user, object $cart): array
    {
        $targetCartId = (int) ($cart->id ?? 0);
        if ($targetCartId <= 0) {
            throw new \RuntimeException('La venta QR pagada no tiene cart_id valido para facturar automaticamente.');
        }

        $targetCart = $this->fetchVentaById($user, $targetCartId);
        if (!$targetCart) {
            throw new \RuntimeException('La venta QR pagada ya no se encontro en el bridge de facturacion.');
        }

        if (strtolower(trim((string) ($targetCart->metodo_pago ?? ''))) !== 'qr') {
            throw new \RuntimeException('La venta pagada ya no figura como cobro QR en el bridge.');
        }

        $billingSnapshot = $this->buildFacturaElectronicaBillingSnapshot($targetCart);

        Log::debug('Pago QR confirmado; iniciando emision automatica de factura electronica.', [
            'user_id' => $user->id,
            'cart_id' => $targetCart->id ?? null,
            'codigo_orden' => $targetCart->codigo_orden ?? null,
        ]);

        Log::info('FacturacionCartService emitFacturaForPaidQrCart: reenviando misma venta QR a factura.', [
            'user_id' => $user->id,
            'cart_id' => $targetCart->id ?? null,
            'codigo_orden' => $targetCart->codigo_orden ?? null,
            'qr_transaction_id' => $targetCart->qr_transaction_id ?? null,
            'estado_pago' => $targetCart->estado_pago ?? null,
            'estado_emision' => $targetCart->estado_emision ?? null,
            'billing_snapshot' => $billingSnapshot,
        ]);

        return $this->emitirBorrador($user, $billingSnapshot, $targetCartId);
    }

    private function buildFacturaElectronicaBillingSnapshot(object $cart): array
    {
        return array_filter([
            'modalidad_facturacion' => (string) ($cart->modalidad_facturacion ?? 'con_datos'),
            'canal_emision' => 'factura_electronica',
            'tipo_documento' => $this->nullableString($cart->tipo_documento ?? null),
            'numero_documento' => $this->nullableString($cart->numero_documento ?? null),
            'complemento_documento' => $this->nullableString($cart->complemento_documento ?? null),
            'razon_social' => $this->nullableString($cart->razon_social ?? null),
            'correo_facturacion' => $this->nullableString($cart->correo_facturacion ?? ($cart->correo ?? null)),
        ], static fn ($value) => $value !== null && $value !== '');
    }

    private function nullableString(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }

    private function pendingQrConsultDelaySeconds(object $cart): int
    {
        $updatedAtRaw = trim((string) ($cart->updated_at ?? ''));
        if ($updatedAtRaw === '') {
            return 0;
        }

        try {
            $updatedAt = Carbon::parse($updatedAtRaw);
        } catch (\Throwable) {
            return 0;
        }

        $ageSeconds = $updatedAt->diffInSeconds(now());
        if ($ageSeconds >= 15) {
            return 0;
        }

        return max(1, 16 - $ageSeconds);
    }

    public function fetchVentas(User $user, array $filters): array
    {
        $remoteFilters = $filters;
        $requestedEmissionState = strtoupper(trim((string) ($remoteFilters['estado_emision'] ?? 'all')));
        if (in_array($requestedEmissionState, ['ANULADA', 'PENDIENTE_ANULACION', 'ANULACION_OBSERVADA'], true)) {
            // The UI supports these local states, but the bridge API does not accept them yet.
            // Fetch all emission states for the same page; the Kardex applies the requested
            // state locally after it has collected every page.
            $remoteFilters['estado_emision'] = 'all';
        }

        $body = $this->request('GET', '/cart/ventas', array_merge($remoteFilters, [
            'origen_usuario_id' => (string) $user->id,
        ]));
        $data = (array) data_get($body, 'data', []);
        $carts = collect((array) data_get($data, 'carts', []))
            ->map(fn ($c) => $this->toCart($c))
            ->filter()
            ->values();

        return [
            'carts' => $carts,
            'pagination' => (array) data_get($data, 'pagination', []),
            'summary' => (array) data_get($data, 'summary', []),
            'filters' => (array) data_get($data, 'filters', []),
        ];
    }

    public function fetchKardexVentas(User $user, array $filters): array
    {
        $estadoSufe = $this->mapEstadoEmisionToSufe((string) ($filters['estado_emision'] ?? 'all'));
        $requestedLimit = (int) ($filters['limite'] ?? (($filters['per_page'] ?? 20) * 10));
        $requestedLimit = max(1, $requestedLimit);
        $limite = min(500, max(50, $requestedLimit));
        $basePayload = array_filter([
            'fechaInicio' => $filters['from'] ?? null,
            'fechaFin' => $filters['to'] ?? null,
            'q' => trim((string) ($filters['q'] ?? '')) ?: null,
            'estado_sufe' => $estadoSufe,
            'limite' => $limite,
            'incluirDetalle' => true,
            'soloDetalle' => true,
        ], fn ($value) => $value !== null && $value !== '');

        $responses = [];

        foreach ($this->buildUserIdentityPayloads($user, $basePayload) as $payload) {
            try {
                $responses[] = $this->requestKardexVentasEndpoint($payload);
            } catch (\RuntimeException $e) {
                if (count($responses) === 0) {
                    throw $e;
                }
            }
        }

        $mergedDetalle = collect($responses)
            ->flatMap(fn ($body) => (array) data_get($body, 'detalle', []))
            ->filter(fn ($row) => is_array($row) || is_object($row))
            ->unique(fn ($row) => $this->kardexVentaRowKey($row))
            ->values();

        $primaryBody = $responses[0] ?? [];

        return [
            'detalle' => $mergedDetalle
                ->map(fn ($row) => is_array($row) ? (object) $row : $row)
                ->filter()
                ->values(),
            'resumen' => (array) data_get($primaryBody, 'resumen', []),
            'filters' => $basePayload,
        ];
    }

    /**
     * Load the same per-cashier Kardex and sale rows as fetchOwnRawRows(), but
     * issue the remote reads concurrently so a regional report does not spend
     * the PHP request timeout waiting on each cashier one after another.
     *
     * @return array{rows: array<string, \Illuminate\Support\Collection>, errors: array<string, string>}
     */
    public function fetchRegionalVentasBatch(array $users, array $filters): array
    {
        $users = collect($users)->filter(fn ($user) => $user instanceof User)->values();
        $cacheFilters = $filters;
        ksort($cacheFilters);
        $filterSignature = md5((string) json_encode($cacheFilters));
        $rowsByUser = [];
        $errors = [];
        $usersToFetch = [];
        $cacheKeys = [];

        foreach ($users as $user) {
            $userId = trim((string) $user->id);
            $cacheKey = 'facturacion:regional-kardex-user:' . $userId . ':' . $filterSignature;
            $cacheKeys[$userId] = $cacheKey;
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && array_key_exists('rows', $cached)) {
                $rowsByUser[$userId] = collect($cached['rows']);
            } else {
                $usersToFetch[] = $user;
            }
        }

        if ($usersToFetch !== []) {
            $fresh = $this->fetchRegionalVentasBatchUncached($usersToFetch, $filters);
            $errors = (array) ($fresh['errors'] ?? []);
            foreach ((array) ($fresh['rows'] ?? []) as $userId => $rows) {
                $userId = (string) $userId;
                $rowsByUser[$userId] = collect($rows);
                if (! isset($errors[$userId]) && isset($cacheKeys[$userId])) {
                    Cache::put($cacheKeys[$userId], ['rows' => $rowsByUser[$userId]], now()->addMinutes(2));
                }
            }
        }

        return ['rows' => $rowsByUser, 'errors' => $errors];
    }

    /** Load Kardex rows for one or more cashier identities in one API request. */
    public function fetchSucursalKardexBatch(array $users, array $filters): array
    {
        $users = collect($users)->filter(fn ($user) => $user instanceof User)->values();
        if ($users->isEmpty()) {
            return ['rows' => [], 'errors' => []];
        }

        $cacheFilters = $filters;
        ksort($cacheFilters);
        $cacheUsers = $users
            ->map(fn (User $user) => [
                'id' => trim((string) $user->id),
                'email' => strtolower(trim((string) $user->email)),
                'alias' => strtolower(trim((string) ($user->alias ?? ''))),
                'ci' => strtoupper(preg_replace('/\\s+/', '', trim((string) ($user->ci ?? '')))),
                'sucursal_id' => (int) ($user->sucursal_id ?? 0),
            ])
            ->sortBy('id')
            ->values()
            ->all();
        // Version the cache because older entries may contain the retired
        // 5,000-row truncation and must never be reused as complete Kardex data.
        $cacheKey = 'facturacion:kardex-sucursal-batch-v2-completo:' . hash('sha256', (string) json_encode([
            'users' => $cacheUsers,
            'filters' => $cacheFilters,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['rows'], $cached['errors'])) {
            return $cached;
        }

        $result = $this->fetchSucursalKardexBatchUncached($users->all(), $filters);
        $resultRowsCount = collect((array) ($result['rows'] ?? []))
            ->sum(fn ($rows) => is_countable($rows) ? count($rows) : 0);
        // Do not persist an unbounded full-detail payload in the application
        // cache. This affects caching only; every fetched row is still returned.
        if (empty($result['errors']) && $resultRowsCount <= 5000) {
            Cache::put($cacheKey, $result, now()->addMinutes(2));
        }

        return $result;
    }

    private function fetchSucursalKardexBatchUncached(array $users, array $filters): array
    {
        $users = collect($users)->filter(fn ($user) => $user instanceof User)->values();
        if ($users->isEmpty()) {
            return ['rows' => [], 'errors' => []];
        }

        $payload = array_filter([
            'fechaInicio' => $filters['from'] ?? null,
            'fechaFin' => $filters['to'] ?? null,
            'estado_sufe' => $this->mapEstadoEmisionToSufe((string) ($filters['estado_emision'] ?? 'all')),
            'q' => trim((string) ($filters['q'] ?? '')) ?: null,
            'origen_usuario_ids' => $users->pluck('id')->map(fn ($id) => trim((string) $id))->filter()->unique()->values()->all(),
            'origen_usuario_emails' => $users->pluck('email')->map(fn ($value) => strtolower(trim((string) $value)))->filter()->unique()->values()->all(),
            'origen_usuario_aliases' => $users->pluck('alias')->map(fn ($value) => trim((string) $value))->filter()->unique()->values()->all(),
            'origen_usuario_carnets' => $users->pluck('ci')->map(fn ($value) => strtoupper(preg_replace('/\\s+/', '', trim((string) $value))))->filter()->unique()->values()->all(),
        ], fn ($value) => $value !== null && $value !== '');

        $usersById = $users->keyBy(fn (User $user) => trim((string) $user->id));
        $identityIndex = [];
        foreach ($users as $user) {
            foreach ([
                'email:' . mb_strtolower(trim((string) $user->email)),
                'alias:' . mb_strtolower(trim((string) ($user->alias ?? ''))),
                'carnet:' . strtoupper(preg_replace('/\\s+/', '', trim((string) ($user->ci ?? '')))),
            ] as $identity) {
                if (! str_ends_with($identity, ':')) {
                    $identityIndex[$identity] ??= $user;
                }
            }
        }

        try {
            $body = $this->request(
                'POST',
                '/ventas/reportes/kardex-sucursal',
                $payload,
                (int) config('services.facturacion_bridge.kardex_timeout', 120)
            );
        } catch (\Throwable $exception) {
            $message = $exception->getMessage();
            $errors = [];
            foreach ($users as $user) {
                $errors[(string) $user->id] = $message;
            }

            return ['rows' => [], 'errors' => $errors];
        }

        $reportedRows = data_get($body, 'meta.totalFilas');
        $receivedRows = count((array) data_get($body, 'detalle', []));
        if ((bool) data_get($body, 'meta.detalleLimitado', false)
            || (is_numeric($reportedRows) && (int) $reportedRows > $receivedRows)) {
            $message = 'La API de facturación devolvió el Kardex truncado; se rechazó el resultado parcial para no perder movimientos.';
            $errors = [];
            foreach ($users as $user) {
                $errors[(string) $user->id] = $message;
            }

            Log::warning('Se rechazó una respuesta truncada del endpoint de Kardex por sucursal.', [
                'reported_rows' => is_numeric($reportedRows) ? (int) $reportedRows : null,
                'received_rows' => $receivedRows,
                'requested_user_ids' => $users->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ]);

            return ['rows' => [], 'errors' => $errors];
        }

        $rowsByUser = [];
        $unmatchedRows = 0;
        $outOfScopeRows = 0;
        foreach ((array) data_get($body, 'detalle', []) as $row) {
            $rowData = is_array($row) ? $row : (array) $row;
            $sourceUser = (array) data_get($rowData, 'usuario', []);
            $sourceId = trim((string) (
                data_get($rowData, 'origen_usuario_id')
                ?: data_get($rowData, 'origenUsuarioId')
                ?: data_get($sourceUser, 'id')
                ?: ''
            ));
            $sourceEmail = strtolower(trim((string) (
                data_get($rowData, 'origen_usuario_email')
                ?: data_get($rowData, 'origenUsuarioEmail')
                ?: data_get($sourceUser, 'email')
                ?: ''
            )));
            $sourceAlias = strtolower(trim((string) (
                data_get($rowData, 'origen_usuario_alias')
                ?: data_get($rowData, 'origenUsuarioAlias')
                ?: data_get($sourceUser, 'alias')
                ?: ''
            )));
            $sourceCarnet = strtoupper(preg_replace('/\\s+/', '', trim((string) (
                data_get($rowData, 'origen_usuario_carnet')
                ?: data_get($rowData, 'origenUsuarioCarnet')
                ?: data_get($sourceUser, 'carnet')
                ?: ''
            ))));
            $sourceName = trim((string) (
                data_get($rowData, 'origen_usuario_nombre')
                ?: data_get($rowData, 'origenUsuarioNombre')
                ?: data_get($sourceUser, 'nombre')
                ?: data_get($sourceUser, 'name')
                ?: ''
            ));
            $cashier = $sourceId !== '' ? $usersById->get($sourceId) : null;
            if (! $cashier && $sourceId === '') {
                foreach ([
                    'email:' . $sourceEmail,
                    'alias:' . $sourceAlias,
                    'carnet:' . $sourceCarnet,
                ] as $identity) {
                    if (! str_ends_with($identity, ':') && isset($identityIndex[$identity])) {
                        $cashier = $identityIndex[$identity];
                        break;
                    }
                }
            }
            if (! $cashier && $sourceId === '' && $users->count() === 1) {
                $onlyCashier = $users->first();
                $sourceIdentityMatches = true;
                $sourceHasIdentity = false;
                foreach ([
                    [$sourceEmail, strtolower(trim((string) $onlyCashier->email))],
                    [$sourceAlias, strtolower(trim((string) ($onlyCashier->alias ?? '')))],
                    [$sourceCarnet, strtoupper(preg_replace('/\\s+/', '', trim((string) ($onlyCashier->ci ?? ''))))],
                ] as [$sourceIdentity, $cashierIdentity]) {
                    if ($sourceIdentity === '') {
                        continue;
                    }

                    $sourceHasIdentity = true;
                    if ($cashierIdentity === '' || $sourceIdentity !== $cashierIdentity) {
                        $sourceIdentityMatches = false;
                        break;
                    }
                }

                if ($sourceName !== '') {
                    $sourceHasIdentity = true;
                    $normalizedSourceName = mb_strtolower(preg_replace('/\\s+/', ' ', trim($sourceName)));
                    $normalizedCashierName = mb_strtolower(preg_replace('/\\s+/', ' ', trim((string) $onlyCashier->name)));
                    $sourceIdentityMatches = $sourceIdentityMatches
                        && $normalizedSourceName === $normalizedCashierName;
                }

                // A one-user request may safely claim rows with no source identity,
                // or rows whose returned identity matches that user. Never claim a
                // row that identifies another cashier just because only one was requested.
                if (! $sourceHasIdentity || $sourceIdentityMatches) {
                    $cashier = $onlyCashier;
                }
            }
            if (! $cashier) {
                $hasSourceIdentity = $sourceId !== ''
                    || $sourceEmail !== ''
                    || $sourceAlias !== ''
                    || $sourceCarnet !== ''
                    || $sourceName !== '';
                if ($hasSourceIdentity) {
                    $outOfScopeRows++;
                } else {
                    $unmatchedRows++;
                }
                continue;
            }

            $sucursal = $cashier->sucursal;
            $rowData['items'] = $rowData['items'] ?? $rowData['detalle'] ?? [];
            if (isset($rowData['cartId']) && is_numeric($rowData['cartId'])) {
                $rowData['id'] = (int) $rowData['cartId'];
            }
            $rowData['codigo_orden'] = $rowData['codigo_orden'] ?? $rowData['codigoOrden'] ?? '';
            $rowData['codigo_seguimiento'] = $rowData['codigo_seguimiento'] ?? $rowData['codigoSeguimiento'] ?? '';
            $rowData['numero_factura'] = $rowData['numero_factura'] ?? $rowData['numeroFactura'] ?? '';
            $rowData['created_at'] = $rowData['created_at'] ?? $rowData['fecha'] ?? null;
            $rowData['origen_usuario_id'] = $sourceId !== '' ? $sourceId : trim((string) ($rowData['origen_usuario_id'] ?? ''));
            $rowData['origenUsuarioId'] = $rowData['origenUsuarioId'] ?? $rowData['origen_usuario_id'];
            $rowData['origen_usuario_nombre'] = $rowData['origen_usuario_nombre'] ?? $rowData['origenUsuarioNombre'] ?? $sourceUser['nombre'] ?? $cashier->name;
            $rowData['origenUsuarioNombre'] = $rowData['origenUsuarioNombre'] ?? $rowData['origen_usuario_nombre'];
            $rowData['origen_usuario_email'] = $rowData['origen_usuario_email'] ?? $rowData['origenUsuarioEmail'] ?? $sourceUser['email'] ?? $cashier->email;
            $rowData['origenUsuarioEmail'] = $rowData['origenUsuarioEmail'] ?? $rowData['origen_usuario_email'];
            $rowData['origen_usuario_alias'] = $rowData['origen_usuario_alias'] ?? $rowData['origenUsuarioAlias'] ?? $sourceUser['alias'] ?? $cashier->alias;
            $rowData['origenUsuarioAlias'] = $rowData['origenUsuarioAlias'] ?? $rowData['origen_usuario_alias'];
            $rowData['origen_usuario_carnet'] = $rowData['origen_usuario_carnet'] ?? $rowData['origenUsuarioCarnet'] ?? $sourceUser['carnet'] ?? $cashier->ci;
            $rowData['origenUsuarioCarnet'] = $rowData['origenUsuarioCarnet'] ?? $rowData['origen_usuario_carnet'];
            $rowData['origen_sucursal_nombre'] = $rowData['origen_sucursal_nombre'] ?? data_get($rowData, 'sucursal.nombre') ?? $sucursal?->nombre ?? $sucursal?->descripcion ?? '';
            $rowData['origenSucursalNombre'] = $rowData['origenSucursalNombre'] ?? $rowData['origen_sucursal_nombre'];
            $rowData['origen_sucursal_codigo'] = $rowData['origen_sucursal_codigo'] ?? data_get($rowData, 'sucursal.codigoSucursal') ?? $sucursal?->codigo ?? '';
            $rowData['origenSucursalCodigo'] = $rowData['origenSucursalCodigo'] ?? $rowData['origen_sucursal_codigo'];
            $rowData['origen_sucursal_municipio'] = $rowData['origen_sucursal_municipio'] ?? $sucursal?->municipio ?? '';
            $rowData['origenSucursalMunicipio'] = $rowData['origenSucursalMunicipio'] ?? $rowData['origen_sucursal_municipio'];
            $rowData['origen_sucursal_departamento'] = $rowData['origen_sucursal_departamento'] ?? data_get($rowData, 'sucursal.departamento') ?? $sucursal?->departamento ?? '';
            $rowData['origenSucursalDepartamento'] = $rowData['origenSucursalDepartamento'] ?? $rowData['origen_sucursal_departamento'];

            $rowsByUser[(string) $cashier->id][] = $this->toCart($rowData);
        }

        if ($outOfScopeRows > 0) {
            Log::warning('El endpoint de Kardex devolvió ventas de cajeros fuera del alcance solicitado; se descartaron.', [
                'count' => $outOfScopeRows,
                'requested_user_ids' => $users->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ]);
        }

        $errors = $unmatchedRows > 0
            ? ['__unmatched' => "La API devolvió {$unmatchedRows} registros sin identidad de cajero reconocible."]
            : [];

        return ['rows' => $rowsByUser, 'errors' => $errors];
    }

    private function fetchRegionalVentasBatchUncached(array $users, array $filters): array
    {
        $users = collect($users)->filter(fn ($user) => $user instanceof User)->values();
        if ($users->isEmpty()) {
            return ['rows' => [], 'errors' => []];
        }

        $fullRangeFilters = array_merge($filters, [
            'page' => 1,
            'per_page' => 100,
            'limite' => 500,
        ]);
        $estadoSufe = $this->mapEstadoEmisionToSufe((string) ($filters['estado_emision'] ?? 'all'));
        $kardexPayload = array_filter([
            'fechaInicio' => $filters['from'] ?? null,
            'fechaFin' => $filters['to'] ?? null,
            'q' => trim((string) ($filters['q'] ?? '')) ?: null,
            'estado_sufe' => $estadoSufe,
            'limite' => min(500, max(50, (int) ($fullRangeFilters['limite'] ?? 500))),
        ], fn ($value) => $value !== null && $value !== '');

        $jobs = [];
        $kardexKeysByUser = [];
        $cartKeyByUser = [];
        foreach ($users as $user) {
            $userId = trim((string) $user->id);
            foreach ($this->buildUserIdentityPayloads($user, $kardexPayload) as $identityIndex => $payload) {
                $key = 'k_' . $userId . '_' . $identityIndex;
                $jobs[$key] = ['path' => '/ventas/reportes/kardex-usuarios', 'payload' => $payload];
                $kardexKeysByUser[$userId][] = $key;
            }

            $cartKey = 'c_' . $userId . '_1';
            $cartKeyByUser[$userId] = $cartKey;
            $jobs[$cartKey] = [
                'path' => '/cart/ventas',
                'payload' => array_merge($fullRangeFilters, ['origen_usuario_id' => $userId]),
            ];
        }

        $responses = $this->requestRegionalJsonPool($jobs, self::REGIONAL_KARDEX_HTTP_CONCURRENCY);
        $fallbackJobs = [];
        foreach ($jobs as $key => $job) {
            $response = $responses[$key] ?? null;
            if (str_starts_with($key, 'k_')
                && $response instanceof \Illuminate\Http\Client\Response
                && $response->status() === 404) {
                $fallbackJobs[$key] = [
                    'path' => '/reportes/kardex-usuarios',
                    'payload' => $job['payload'],
                ];
            }
        }
        if ($fallbackJobs !== []) {
            $responses = array_replace($responses, $this->requestRegionalJsonPool($fallbackJobs, self::REGIONAL_KARDEX_HTTP_CONCURRENCY));
        }

        $errors = [];
        $cartRowsByUser = [];
        $lastPageByUser = [];
        $pageJobs = [];
        foreach ($users as $user) {
            $userId = trim((string) $user->id);
            try {
                $body = $this->regionalPooledResponseBody($responses[$cartKeyByUser[$userId]] ?? null, '/cart/ventas');
                $cartRowsByUser[$userId] = collect((array) data_get($body, 'data.carts', []))
                    ->map(fn ($cart) => $this->toCart($cart))
                    ->filter()
                    ->values();
                $pagination = (array) data_get($body, 'data.pagination', []);
                $lastPageByUser[$userId] = max(
                    (int) ($pagination['last_page'] ?? 0),
                    (int) ($pagination['lastPage'] ?? 0),
                    (int) ($pagination['total_pages'] ?? 0),
                    (int) ($pagination['pages'] ?? 0),
                    1
                );
                for ($page = 2; $page <= $lastPageByUser[$userId]; $page++) {
                    $key = 'c_' . $userId . '_' . $page;
                    $pageJobs[$key] = [
                        'path' => '/cart/ventas',
                        'payload' => array_merge($fullRangeFilters, [
                            'origen_usuario_id' => $userId,
                            'page' => $page,
                        ]),
                    ];
                }
            } catch (\Throwable $exception) {
                $errors[$userId] = $exception->getMessage();
            }
        }

        if ($pageJobs !== []) {
            $responses = array_replace($responses, $this->requestRegionalJsonPool($pageJobs, self::REGIONAL_KARDEX_HTTP_CONCURRENCY));
        }

        $rowsByUser = [];
        foreach ($users as $user) {
            $userId = trim((string) $user->id);
            if (isset($errors[$userId])) {
                continue;
            }

            try {
                $kardexResponses = [];
                $firstKardexError = null;
                foreach ($kardexKeysByUser[$userId] ?? [] as $key) {
                    try {
                        $kardexResponses[] = $this->regionalPooledResponseBody(
                            $responses[$key] ?? null,
                            (string) data_get($jobs, $key . '.path', '/ventas/reportes/kardex-usuarios')
                        );
                    } catch (\Throwable $exception) {
                        $firstKardexError ??= $exception;
                    }
                }
                if ($kardexResponses === []) {
                    throw $firstKardexError ?? new \RuntimeException('No se pudo consultar el Kardex de este cajero.');
                }

                $details = collect($kardexResponses)
                    ->flatMap(fn (array $body) => (array) data_get($body, 'detalle', []))
                    ->filter(fn ($row) => is_array($row) || is_object($row))
                    ->unique(fn ($row) => $this->kardexVentaRowKey($row))
                    ->values()
                    ->map(fn ($row) => is_array($row) ? (object) $row : $row);

                for ($page = 2; $page <= (int) ($lastPageByUser[$userId] ?? 1); $page++) {
                    $key = 'c_' . $userId . '_' . $page;
                    $body = $this->regionalPooledResponseBody($responses[$key] ?? null, '/cart/ventas');
                    $cartRowsByUser[$userId] = $cartRowsByUser[$userId]
                        ->concat(collect((array) data_get($body, 'data.carts', []))
                            ->map(fn ($cart) => $this->toCart($cart))
                            ->filter());
                }

                $rowsByUser[$userId] = collect($cartRowsByUser[$userId] ?? [])
                    ->concat($details)
                    ->filter(fn ($row) => is_object($row))
                    ->values();
            } catch (\Throwable $exception) {
                $errors[$userId] = $exception->getMessage();
            }
        }

        return ['rows' => $rowsByUser, 'errors' => $errors];
    }

    private function requestRegionalJsonPool(array $jobs, int $concurrency): array
    {
        $configuredTimeout = (int) config('services.facturacion_bridge.timeout', 30);
        $timeout = min(self::REGIONAL_KARDEX_HTTP_TIMEOUT_SECONDS, max(5, $configuredTimeout));
        $connectTimeout = min(3, max(2, (int) config('services.facturacion_bridge.connect_timeout', 5)));

        return Http::pool(function (Pool $pool) use ($jobs, $timeout, $connectTimeout): void {
            foreach ($jobs as $key => $job) {
                $pool->as((string) $key)
                    ->baseUrl($this->resolveBaseUrl())
                    ->withToken((string) config('services.facturacion_bridge.token'))
                    ->acceptJson()
                    ->timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->withOptions(['verify' => config('services.facturacion_bridge.ssl_verify', true)])
                    ->get((string) $job['path'], (array) $job['payload']);
            }
        }, $concurrency);
    }

    private function regionalPooledResponseBody($response, string $path): array
    {
        if ($response instanceof \Throwable) {
            $message = $response instanceof ConnectionException
                ? $this->connectionFailureMessage($response, $path, min(self::REGIONAL_KARDEX_HTTP_TIMEOUT_SECONDS, max(5, (int) config('services.facturacion_bridge.timeout', 30))))
                : 'No se pudo conectar con la API de facturación: ' . $response->getMessage();
            throw new \RuntimeException($message, 0, $response);
        }

        if (! ($response instanceof \Illuminate\Http\Client\Response)) {
            throw new \RuntimeException('No se recibió respuesta de la API de facturación para ' . $path . '.');
        }

        $body = $this->decodeJsonBody($response);
        if (! $response->successful() && $response->status() !== 204) {
            $message = is_array($body)
                ? (string) ($body['message'] ?? $body['mensaje'] ?? $this->firstValidationError($body) ?? 'Error remoto')
                : trim((string) $response->body());
            throw new \RuntimeException($response->status() . ' ' . ($message !== '' ? $message : 'Error remoto'));
        }

        return $body ?? [];
    }
    public function fetchKardexRegionales(array $filters): array
    {
        $estadoSufe = $this->mapEstadoEmisionToSufe((string) ($filters['estado_emision'] ?? 'all'));
        $requestedLimit = (int) ($filters['limite'] ?? (($filters['per_page'] ?? 20) * 25));
        $requestedLimit = max(1, $requestedLimit);
        $limite = min(500, max(50, $requestedLimit));
        $payload = array_filter([
            'fechaInicio' => $filters['from'] ?? null,
            'fechaFin' => $filters['to'] ?? null,
            'q' => trim((string) ($filters['q'] ?? '')) ?: null,
            'estado_sufe' => $estadoSufe,
            'limite' => $limite,
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $body = $this->request('GET', '/ventas/reportes/kardex-regionales', $payload);
        } catch (\RuntimeException $e) {
            if (! str_starts_with($e->getMessage(), '404')) {
                throw $e;
            }

            $body = $this->request('GET', '/reportes/kardex-regionales', $payload);
        }

        return [
            'detalle' => collect((array) data_get($body, 'detalle', []))
                ->map(fn ($row) => is_array($row) ? (object) $row : $row)
                ->filter()
                ->values(),
            'resumen' => (array) data_get($body, 'resumen', []),
            'filters' => (array) data_get($body, 'filters', $payload),
            'meta' => (array) data_get($body, 'meta', []),
        ];
    }

    public function registerManualDelivery(User $user, string $code, ?float $weightKg = null): array
    {
        $this->assertFacturacionPermission($user);

        return $this->request('POST', '/registrar-entrega-manual', $this->manualDeliveryPayload($user, $code, $weightKg));
    }

    private function manualDeliveryPayload(User $user, string $code, ?float $weightKg): array
    {
        $user->loadMissing('sucursal');
        $identity = $this->originUserPayload($user);
        $branch = $this->originSucursalPayload($user);

        return [
            'codigoPaquete' => strtoupper(trim($code)),
            'origenUsuario' => [
                'id' => $identity['origen_usuario_id'],
                'nombre' => $identity['origen_usuario_nombre'],
                'email' => $identity['origen_usuario_email'],
                'alias' => $identity['origen_usuario_alias'],
                'carnet' => $identity['origen_usuario_carnet'],
            ],
            'origenSucursal' => [
                'id' => $branch['origen_sucursal_id'],
                'codigo' => $branch['origen_sucursal_codigo'],
                'nombre' => $branch['origen_sucursal_nombre'],
            ],
            'codigoSucursal' => (int) $branch['codigoSucursal'],
            'puntoVenta' => (int) $branch['puntoVenta'],
            'municipio' => $branch['municipio'],
            'departamento' => trim((string) ($user->sucursal?->departamento ?? $branch['municipio'] ?? '')),
            'telefono' => trim((string) ($user->sucursal?->telefono ?? '')),
            'pesoKg' => $weightKg !== null && $weightKg >= 0 ? round($weightKg, 3) : null,
        ];
    }

    public function findDeliveryTicketCharge(User $user, string $code, bool $regional): ?array
    {
        $code = strtoupper(trim($code));
        // For UPU guides, Kardex treats a foreign origin as delivery and BO as admission.
        if (!preg_match('/^[A-Z]{2}\d{9}([A-Z]{2})$/D', $code, $matches) || $matches[1] === 'BO') {
            return null;
        }

        $scope = ['origen_usuario_id' => (string) $user->id];
        if ($regional) {
            $branch = $user->sucursal;
            if (!$branch || $branch->codigoSucursal === null || $branch->puntoVenta === null) {
                return null;
            }

            $scope = ['codigoSucursal' => (int) $branch->codigoSucursal, 'puntoVenta' => (int) $branch->puntoVenta];
        }

        try {
            $result = data_get($this->request('GET', '/paquetes/' . rawurlencode($code) . '/facturas'), 'resultados.0');
            if (data_get($result, 'codigo_paquete') !== $code) {
                return null;
            }

            $candidates = collect(data_get($result, 'coincidencias', []))->filter(fn ($invoice) =>
                data_get($invoice, 'es_factura_vigente') === true
                && data_get($invoice, 'es_retour') === false
                && data_get($invoice, 'anulada') === false
                && collect(data_get($invoice, 'detalle', []))->contains(fn ($line) =>
                    preg_match('/\bENTREGA\b/iu', (string) data_get($line, 'descripcion', '')) === 1)
            );
            $candidate = $candidates->count() === 1 ? $candidates->first() : null;
            $saleId = (int) data_get($candidate, 'venta_id');
            if ($saleId <= 0) {
                return null;
            }

            $sale = $this->request('GET', '/ventas/' . $saleId, $scope);
        } catch (\RuntimeException) {
            return null;
        }

        $ownerId = (int) data_get($sale, 'usuario.id');
        if (!$regional && $ownerId !== (int) $user->id) {
            return null;
        }
        if ($regional && (
            (string) data_get($sale, 'sucursal.codigoSucursal') !== (string) $scope['codigoSucursal']
            || (string) data_get($sale, 'sucursal.puntoVenta') !== (string) $scope['puntoVenta']
            || !User::query()->whereKey($ownerId)->where('sucursal_id', $user->sucursal_id)
                ->permission('feature.dashboard.facturacion')->exists()
        )) {
            return null;
        }

        if (!in_array(strtoupper(trim((string) data_get($sale, 'estado_sufe'))), ['PROCESADA', 'PROCESADO', 'FACTURADA'], true)
            || !empty($sale['anulada_at'])) {
            return null;
        }

        $lines = collect(data_get($sale, 'detalle', []))->filter(fn ($line) => collect([
            data_get($line, 'codigo'),
            data_get($line, 'codigo_paquete'),
            data_get($line, 'codigo_detalle_enviado'),
            data_get($line, 'resumen_origen.codigo_paquete'),
            data_get($line, 'resumen_origen.codigo_detalle_enviado'),
            data_get($line, 'resumen_origen.codigo'),
        ])->contains(fn ($value) => preg_replace('/^SRVE-\d+-/', '', strtoupper(trim((string) $value))) === $code));
        $line = $lines->count() === 1 ? $lines->first() : null;
        $amount = data_get($line, 'monto_base') ?? data_get($line, 'precio') ?? data_get($candidate, 'importe_paquete');
        $weight = data_get($line, 'resumen_origen.peso') ?? data_get($line, 'peso') ?? data_get($line, 'resumen_origen.peso_kg');
        $weight = str_replace(',', '.', trim((string) $weight));

        return is_numeric($amount) && (float) $amount > 0 ? [
            'amount' => (float) $amount,
            'weight' => is_numeric($weight) && (float) $weight > 0 ? (float) $weight : null,
            'cashier_name' => trim((string) data_get($sale, 'usuario.nombre')) ?: null,
        ] : null;
    }

    public function fetchVentaById(User $user, int $cartId): ?object
    {
        try {
            $body = $this->request('GET', '/cart/ventas/' . $cartId, [
                'origen_usuario_id' => (string) $user->id,
            ]);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), '404')) {
                return null;
            }
            throw $e;
        }
        return $this->toCart(data_get($body, 'cart'));
    }

    public function fetchVentaDetalleByVentaId(User $user, int $ventaId): ?object
    {
        foreach ($this->buildUserIdentityPayloads($user) as $payload) {
            try {
                $body = $this->request('GET', '/ventas/' . $ventaId, $payload);

                if (!is_array($body)) {
                    continue;
                }

                return (object) $body;
            } catch (\RuntimeException $e) {
                if (!str_contains($e->getMessage(), '404')) {
                    throw $e;
                }
            }
        }

        return null;
    }

    public function consultarVentaSeguimiento(User $user, string $codigoSeguimiento): array
    {
        $codigoSeguimiento = trim($codigoSeguimiento);
        if ($codigoSeguimiento === '') {
            throw new \RuntimeException('Codigo de seguimiento vacio.');
        }

        $response = null;

        foreach ($this->buildUserIdentityPayloads($user) as $payload) {
            try {
                $response = $this->request('GET', '/ventas/consultar/' . rawurlencode($codigoSeguimiento), $payload);
                break;
            } catch (\RuntimeException $e) {
                if (str_contains($e->getMessage(), '404')) {
                    continue;
                }

                throw $e;
            }
        }

        if (!is_array($response)) {
            throw new \RuntimeException('No se pudo consultar la venta solicitada.');
        }

        $estadoSufe = strtoupper(trim((string) (
            data_get($response, 'estadoSufe')
            ?? data_get($response, 'data.estadoSufe')
            ?? data_get($response, 'estado')
            ?? ''
        )));

        $estadoBridge = match ($estadoSufe) {
            'PROCESADA' => 'FACTURADA',
            'RECEPCIONADA', 'CONTINGENCIA_CREADA' => 'PENDIENTE',
            'OBSERVADA' => 'RECHAZADA',
            'ERROR' => 'ERROR',
            default => $estadoSufe !== '' ? $estadoSufe : 'PENDIENTE',
        };

        $mensaje = trim((string) (
            data_get($response, 'mensaje')
            ?? data_get($response, 'message')
            ?? data_get($response, 'data.mensaje')
            ?? data_get($response, 'data.message')
            ?? 'Consulta realizada correctamente.'
        ));

        $pdfUrl = trim((string) (
            data_get($response, 'factura.pdfUrl')
            ?? data_get($response, 'data.factura.pdfUrl')
            ?? data_get($response, 'urlPdf')
            ?? data_get($response, 'data.urlPdf')
        ));

        return [
            'estado' => $estadoBridge,
            'mensaje' => $mensaje,
            'codigoOrden' => (string) (
                data_get($response, 'codigoOrden')
                ?? data_get($response, 'data.codigoOrden')
                ?? ''
            ),
            'factura' => [
                'pdfUrl' => $pdfUrl,
            ],
            'raw' => $response,
        ];
    }

    private function buildUserIdentityPayloads(User $user, array $basePayload = []): array
    {
        $payloads = [];
        $userId = trim((string) $user->id);
        $legacyIdentity = array_filter([
            'origen_usuario_email' => trim((string) ($user->email ?? '')) ?: null,
            'origen_usuario_alias' => trim((string) ($user->alias ?? '')) ?: null,
            'origen_usuario_carnet' => strtoupper(trim((string) ($user->ci ?? ''))) ?: null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($userId !== '') {
            $payloads[] = array_merge($basePayload, [
                'origen_usuario_id' => $userId,
            ]);
        }

        if ($legacyIdentity !== []) {
            $payloads[] = array_merge($basePayload, $legacyIdentity);
        }

        if ($payloads === []) {
            $payloads[] = $basePayload;
        }

        $uniquePayloads = [];
        $seen = [];

        foreach ($payloads as $payload) {
            ksort($payload);
            $signature = json_encode($payload);
            if ($signature === false || isset($seen[$signature])) {
                continue;
            }

            $seen[$signature] = true;
            $uniquePayloads[] = $payload;
        }

        return $uniquePayloads;
    }

    private function requestKardexVentasEndpoint(array $payload): array
    {
        try {
            return $this->request('GET', '/ventas/reportes/kardex-usuarios', $payload);
        } catch (\RuntimeException $e) {
            if (!str_starts_with($e->getMessage(), '404')) {
                throw $e;
            }

            return $this->request('GET', '/reportes/kardex-usuarios', $payload);
        }
    }

    private function kardexVentaRowKey(array|object $row): string
    {
        $candidates = [
            data_get($row, 'ventaId'),
            data_get($row, 'venta_id'),
            data_get($row, 'origenVentaId'),
            data_get($row, 'origen_venta_id'),
            data_get($row, 'id'),
            data_get($row, 'codigoOrden'),
            data_get($row, 'codigo_orden'),
            data_get($row, 'codigoSeguimiento'),
            data_get($row, 'codigo_seguimiento'),
        ];

        foreach ($candidates as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '') {
                return $value;
            }
        }

        return md5(json_encode($row));
    }

    public function fetchVentasPdf(User $user, array $filters): array
    {
        $sucursal = $user->sucursal;
        $payload = array_merge($filters, [
            'origen_usuario_id' => (string) $user->id,
            'responsable_nombre' => (string) ($user->name ?? ''),
            'oficina_postal' => (string) ($sucursal->nombre ?? $sucursal->descripcion ?? $sucursal->municipio ?? ''),
            'ventanilla' => $sucursal ? ('Punto ' . (string) ($sucursal->puntoVenta ?? '')) : '',
        ]);

        $client = Http::baseUrl($this->resolveBaseUrl())
            ->withToken((string) config('services.facturacion_bridge.token'))
            ->accept('application/pdf')
            ->timeout((int) config('services.facturacion_bridge.timeout', 30))
            ->withOptions(['verify' => config('services.facturacion_bridge.ssl_verify', true)]);

        $response = $client->get('/cart/ventas/pdf', $payload);

        if (!$response->successful()) {
            $body = $response->json();
            $msg = is_array($body)
                ? (string) ($body['message'] ?? $body['mensaje'] ?? 'Error remoto')
                : (string) $response->body();
            throw new \RuntimeException($response->status() . ' ' . trim($msg));
        }

        $disposition = (string) ($response->header('Content-Disposition') ?? '');
        preg_match('/filename=\"?([^\";]+)\"?/i', $disposition, $matches);
        $filename = trim((string) ($matches[1] ?? ''));
        if ($filename === '') {
            $filename = 'kardex-facturacion-' . now()->format('Ymd-His') . '.pdf';
        }

        return [
            'content' => $response->body(),
            'content_type' => (string) ($response->header('Content-Type') ?? 'application/pdf'),
            'filename' => $filename,
        ];
    }

    private function resolveDuplicateConfirmationItemLabel(array $payload): ?string
    {
        $originType = ltrim(trim((string) ($payload['origen_tipo'] ?? '')), '\\');
        $packageLabels = [
            ltrim(PaqueteEms::class, '\\') => 'Paquete EMS',
            ltrim(PaqueteCerti::class, '\\') => 'Paquete certificado',
            ltrim(PaqueteOrdi::class, '\\') => 'Paquete ordinario',
            ltrim(PaqueteInt::class, '\\') => 'Paquete interno',
            ltrim(Recojo::class, '\\') => 'Paquete contrato',
        ];

        if (isset($packageLabels[$originType])) {
            return $packageLabels[$originType];
        }

        if ($originType === ltrim(ConceptoFacturacion::class, '\\')) {
            $serviceCode = strtoupper(trim((string) data_get($payload, 'resumen_origen.codigo_servicio', '')));
            $packageCode = strtoupper(trim((string) data_get($payload, 'resumen_origen.codigo_paquete', '')));
            $itemCode = strtoupper(trim((string) ($payload['codigo'] ?? '')));
            $internationalServiceCodes = ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12'];

            return in_array($serviceCode, $internationalServiceCodes, true)
                && $packageCode !== ''
                && $itemCode === $serviceCode . '-' . $packageCode
                ? 'Paquete internacional'
                : null;
        }

        if ($originType !== ltrim(SolicitudCliente::class, '\\')) {
            return null;
        }

        $serviceFamily = strtoupper(trim((string) data_get($payload, 'resumen_origen.servicio_familia', '')));
        $serviceName = strtoupper(trim(implode(' ', array_filter([
            (string) ($payload['titulo'] ?? ''),
            (string) ($payload['nombre_servicio'] ?? ''),
            (string) data_get($payload, 'resumen_origen.servicio', ''),
        ]))));

        return $serviceFamily === 'DELIVERY_EXPRESS' || $this->isSolicitudDeliveryExpress($serviceName)
            ? 'Solicitud de Delivery'
            : 'Solicitud';
    }

    private function request(string $method, string $path, array $payload = [], ?int $timeoutOverride = null): array
    {
        $timeout = max(5, $timeoutOverride ?? (int) config('services.facturacion_bridge.timeout', 30));
        $connectTimeout = (int) config('services.facturacion_bridge.connect_timeout', min(10, max(3, $timeout)));

        $client = Http::baseUrl($this->resolveBaseUrl())
            ->withToken((string) config('services.facturacion_bridge.token'))
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->withOptions(['verify' => config('services.facturacion_bridge.ssl_verify', true)]);

        $startedAt = microtime(true);
        try {
            $response = match (strtoupper($method)) {
                'GET' => $client->get($path, $payload),
                'PUT' => $client->put($path, $payload),
                'DELETE' => $client->send('DELETE', $path, ['json' => $payload]),
                default => $client->post($path, $payload),
            };
        } catch (ConnectionException $e) {
            $diagnosticFilters = array_intersect_key($payload, array_flip([
                'fechaInicio',
                'fechaFin',
                'origen_usuario_id',
                'origen_usuario_ids',
            ]));
            Log::warning('FacturacionCartService connection failed', [
                'method' => strtoupper($method),
                'path' => $path,
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'timeout_seconds' => $timeout,
                'connect_timeout_seconds' => $connectTimeout,
                'filters' => $diagnosticFilters,
                'error_type' => class_basename($e),
                'curl_error_code' => preg_match('/cURL error (\d+)/i', $e->getMessage(), $matches) === 1
                    ? (int) $matches[1]
                    : null,
            ]);
            throw new FacturacionCartRemoteException(
                $this->connectionFailureMessage($e, $path, $timeout),
                previous: $e
            );
        }

        try {
            $response->throw();
        } catch (RequestException $e) {
            $body = $this->decodeJsonBody($response);
            Log::warning('FacturacionCartService request failed', [
                'method' => strtoupper($method),
                'path' => $path,
                'status' => $response->status(),
                'upstream_code' => is_array($body) ? ($body['code'] ?? null) : null,
                'payload_fields' => array_values(array_keys($payload)),
                'validation_fields' => is_array($body) && is_array($body['errors'] ?? null)
                    ? array_values(array_keys($body['errors']))
                    : [],
                'response_bytes' => strlen((string) $response->body()),
            ]);
            $confirmationItemLabel = $this->resolveDuplicateConfirmationItemLabel($payload);
            $duplicateConfirmationCode = (string) ($body['code'] ?? '');
            if (
                $response->status() === 409
                && is_array($body)
                && in_array($duplicateConfirmationCode, [
                    'solicitud_ya_pagada_o_facturada',
                    'paquete_ya_pagado_o_facturado',
                ], true)
                && !empty($body['requires_confirmation'])
                && $confirmationItemLabel !== null
            ) {
                throw new FacturacionSolicitudConfirmationRequired(
                    (string) ($body['message'] ?? 'El registro ya tiene un pago o factura vinculada.'),
                    (string) ($body['item_codigo'] ?? $body['solicitud_codigo'] ?? $payload['codigo'] ?? data_get($payload, 'resumen_origen.codigo', '')),
                    (array) ($body['existing'] ?? []),
                    $confirmationItemLabel
                );
            }
            $msg = is_array($body)
                ? (string) ($body['message'] ?? $body['mensaje'] ?? $this->firstValidationError($body) ?? 'Error remoto')
                : trim((string) $response->body());
            if ($msg === '') {
                $msg = (string) $e->getMessage();
            }
            throw new FacturacionCartRemoteException(
                $response->status() . ' ' . $msg,
                $response->status(),
                $duplicateConfirmationCode !== '' ? $duplicateConfirmationCode : null,
                $response->header('Retry-After'),
                $e
            );
        }

        if ($response->status() === 204) {
            return [];
        }

        $body = $this->decodeJsonBody($response);
        if (is_array($body)) {
            return $body;
        }

        $rawBody = trim((string) $response->body());
        if ($rawBody === '') {
            return [];
        }

        $contentType = (string) ($response->header('Content-Type') ?? 'desconocido');
        throw new FacturacionCartRemoteException(
            'Respuesta no valida de API facturacion. status=' . $response->status() . ' content_type=' . $contentType . ' response_bytes=' . strlen($rawBody),
            $response->status()
        );
    }

    private function connectionFailureMessage(ConnectionException $e, string $path, int $timeout): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'cURL error 28') || str_contains(strtolower($message), 'timed out')) {
            if ($path === '/cart/emitir') {
                return 'La API de facturacion no respondio en ' . $timeout . ' segundos. La emision pudo haber quedado en proceso; espera un momento y usa Consultar estado antes de volver a emitir.';
            }

            return 'La API de facturacion no respondio en ' . $timeout . ' segundos. Intenta nuevamente en unos momentos.';
        }

        if (str_contains($message, 'cURL error 7')) {
            return 'No se pudo conectar con la API de facturacion. Verifica que el servicio local este levantado en FACTURACION_BRIDGE_BASE_URL.';
        }

        if (str_contains($message, 'cURL error 35') || str_contains(strtolower($message), 'connection was reset')) {
            return 'La conexion con la API de facturacion fue cerrada antes de responder. Intenta consultar el estado de la factura o reintenta cuando el servicio este estable.';
        }

        return 'No se pudo conectar con la API de facturacion: ' . $message;
    }

    private function decodeJsonBody($response): ?array
    {
        $raw = (string) $response->body();
        if (trim($raw) === '') {
            return null;
        }

        $rawWithoutBom = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($raw)) ?? $raw;
        $decoded = json_decode($rawWithoutBom, true);
        return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : null;
    }

    private function firstValidationError(array $body): ?string
    {
        $errors = $body['errors'] ?? null;
        if (!is_array($errors)) {
            return null;
        }

        foreach ($errors as $messages) {
            if (is_array($messages) && isset($messages[0]) && is_string($messages[0])) {
                return $messages[0];
            }
        }

        return null;
    }

    private function resolveBaseUrl(): string
    {
        $base = rtrim((string) config('services.facturacion_bridge.base_url'), '/');
        if ($base === '') {
            throw new \RuntimeException('No se configuro FACTURACION_BRIDGE_BASE_URL.');
        }
        if (str_ends_with($base, '/emitir')) {
            $base = substr($base, 0, -7);
        }
        return rtrim($base, '/');
    }

    private function toCart($data): ?object
    {
        if (!is_array($data)) {
            return null;
        }
        $data['respuesta_emision'] = (array) ($data['respuesta_emision'] ?? []);
        $data['items'] = collect((array) ($data['items'] ?? []))
            ->map(fn ($i) => is_array($i) ? (object) $i : null)
            ->filter()
            ->values();
        return (object) $data;
    }

    private function buildConceptoDraftPayload(ConceptoFacturacion $concepto, ?int $originId = null, int $cantidad = 1, ?float $precioUnitario = null, ?string $draftCode = null, ?string $descripcionServicio = null): array
    {
        $montoBase = $precioUnitario !== null
            ? round(max(0, $precioUnitario), 2)
            : round((float) ($concepto->precio_base ?? 0), 2);
        $resolvedOriginId = $originId !== null && $originId > 0
            ? $originId
            : (int) $concepto->id;
        $cantidad = max(1, $cantidad);
        $resolvedCode = trim((string) ($draftCode ?? $concepto->codigo ?? ''));
        $conceptoNormalizado = $this->normalizeConceptoFacturacionFiscalData($concepto, $resolvedCode);
        $resolvedDescripcionServicio = $this->composeConceptoFacturacionDescription(
            (string) ($conceptoNormalizado['descripcion_servicio'] ?? ''),
            $descripcionServicio
        );
        $resolvedDescripcionServicio = $this->normalizeConceptoFacturacionDescription($resolvedDescripcionServicio, $concepto);
        $versionManual = Schema::hasTable('tarifario_referencias_manuales')
            ? TarifarioReferenciaManual::actual()?->snapshot()
            : null;

        return [
            'origen_tipo' => ConceptoFacturacion::class,
            'origen_id' => $resolvedOriginId,
            'codigo' => $resolvedCode,
            'titulo' => $conceptoNormalizado['titulo'],
            'nombre_servicio' => $conceptoNormalizado['nombre_servicio'],
            'nombre_destinatario' => '',
            'servicios_extra' => [],
            'resumen_origen' => [
                'codigo' => $resolvedCode,
                'contenido' => 'COBRO ADICIONAL',
                'destinatario' => '',
                'direccion' => '',
                'ciudad' => '',
                'actividad_economica' => (string) ($concepto->actividad_economica ?? ''),
                'codigo_sin' => (string) ($concepto->codigo_sin ?? ''),
                'codigo_producto' => $resolvedCode,
                'descripcion_servicio' => $resolvedDescripcionServicio,
                'unidad_medida' => (int) ($concepto->unidad_medida ?? 58),
                'concepto_facturacion_id' => (int) $concepto->id,
                'codigo_paquete' => $resolvedCode,
                'codigo_detalle_enviado' => $resolvedCode,
                'codigo_servicio' => $this->buildServicioAnalyticsCodigo($conceptoNormalizado['nombre_servicio'], $resolvedCode),
                'servicio_nombre' => $this->normalizeServicioAnalyticsNombre($conceptoNormalizado['nombre_servicio']),
                'servicio_familia' => 'CONCEPTO_FACTURABLE',
                'codigo_producto_fiscal' => $resolvedCode,
                'importe_facturado_snapshot' => $montoBase,
                'tarifario_manual_referencia' => $versionManual,
            ],
            'cantidad' => $cantidad,
            'monto_base' => $montoBase,
            'monto_extras' => 0,
            'total_linea' => round($montoBase * $cantidad, 2),
        ];
    }

    private function findEquivalentConceptoDraftItem(?object $draft, ConceptoFacturacion $concepto, ?float $precioUnitario = null): ?object
    {
        if (!$draft) {
            return null;
        }

        $expectedPayload = $this->buildConceptoDraftPayload($concepto, null, 1, $precioUnitario);
        $expectedMontoBase = round((float) ($expectedPayload['monto_base'] ?? 0), 2);
        $expectedMontoExtras = round((float) ($expectedPayload['monto_extras'] ?? 0), 2);
        $expectedTitulo = trim((string) ($expectedPayload['titulo'] ?? ''));
        $expectedNombreServicio = trim((string) ($expectedPayload['nombre_servicio'] ?? ''));
        $expectedCode = mb_strtolower(trim((string) ($expectedPayload['codigo'] ?? '')));
        $expectedManualVersionId = (int) data_get($expectedPayload, 'resumen_origen.tarifario_manual_referencia.version_id', 0);

        return collect($draft->items ?? [])
            ->first(function ($item) use ($concepto, $expectedTitulo, $expectedNombreServicio, $expectedMontoBase, $expectedMontoExtras, $expectedCode, $expectedManualVersionId) {
                $itemConceptoId = (int) data_get(
                    $item,
                    'resumen_origen.concepto_facturacion_id',
                    data_get($item, 'origen_id', 0)
                );
                $itemCode = mb_strtolower(trim((string) data_get($item, 'codigo', '')));

                return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
                    && $itemConceptoId === (int) $concepto->id
                    && $itemCode === $expectedCode
                    && trim((string) data_get($item, 'titulo', '')) === $expectedTitulo
                    && trim((string) data_get($item, 'nombre_servicio', '')) === $expectedNombreServicio
                    && round((float) data_get($item, 'monto_base', 0), 2) === $expectedMontoBase
                    && round((float) data_get($item, 'monto_extras', 0), 2) === $expectedMontoExtras
                    && (int) data_get($item, 'resumen_origen.tarifario_manual_referencia.version_id', 0) === $expectedManualVersionId;
            });
    }

    private function findDraftItemByOrigin(?object $draft, string $originType, int $originId): ?object
    {
        if (!$draft || $originId <= 0) {
            return null;
        }

        return collect($draft->items ?? [])
            ->first(function ($item) use ($originType, $originId) {
                return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim($originType, '\\')
                    && (int) data_get($item, 'origen_id', 0) === $originId;
            });
    }

    private function rejectDuplicateDraftItemByOrigin(User $user, string $originType, int $originId): void
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        $existingItem = $this->findDraftItemByOrigin($draft, $originType, $originId);

        if (!$existingItem) {
            return;
        }

        throw new \RuntimeException('Este paquete ya está en el carrito. No se volvió a cobrar.');
    }

    private function resolveEffectiveDraftItemQuantity(object $item): int
    {
        $explicitQuantity = max(1, (int) data_get($item, 'cantidad', 1));
        $montoBase = $this->resolveEffectiveDraftItemUnitBaseAmount($item);
        $montoExtras = round((float) data_get($item, 'monto_extras', 0), 2);
        $totalLinea = round((float) data_get($item, 'total_linea', 0), 2);
        $unitAmount = round($montoBase + $montoExtras, 2);

        if ($unitAmount <= 0 || $totalLinea <= 0) {
            return $explicitQuantity;
        }

        $derivedQuantity = (int) round($totalLinea / $unitAmount);

        return max($explicitQuantity, $derivedQuantity, 1);
    }

    private function resolveEffectiveDraftItemUnitBaseAmount(object $item): float
    {
        $explicitBase = round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2);
        if ($explicitBase > 0) {
            return $explicitBase;
        }

        $explicitQuantity = max(1, (int) data_get($item, 'cantidad', 1));
        $montoExtras = round((float) data_get($item, 'monto_extras', 0), 2);
        $totalLinea = round((float) data_get($item, 'total_linea', 0), 2);

        if ($totalLinea <= 0) {
            return $explicitBase;
        }

        $derivedBase = round(($totalLinea / $explicitQuantity) - $montoExtras, 2);

        return $derivedBase > 0 ? $derivedBase : $explicitBase;
    }

    private function isDraftItemPriceLocked(object $item): bool
    {
        $originType = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');

        if ($originType === ltrim(ConceptoFacturacion::class, '\\')) {
            $serviceCode = trim((string) data_get($item, 'resumen_origen.codigo_servicio', ''));
            if (! preg_match('/^SRVE-[0-9]+/i', $serviceCode)) {
                $serviceCode = (string) data_get($item, 'codigo', '');
            }
            preg_match('/^SRVE-[0-9]+/i', trim($serviceCode), $serviceCodeMatch);

            return ! in_array(strtoupper($serviceCodeMatch[0] ?? ''), ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-12'], true);
        }

        if (in_array($originType, [
            ltrim(PaqueteEms::class, '\\'),
            'cliente_online',
        ], true)) {
            return true;
        }

        if ($originType !== ltrim(SolicitudCliente::class, '\\')) {
            return false;
        }

        if (strtoupper(trim((string) data_get($item, 'resumen_origen.servicio_familia', ''))) === 'DELIVERY_EXPRESS') {
            return true;
        }

        $serviceName = strtoupper(trim(implode(' ', array_filter([
            (string) data_get($item, 'titulo', ''),
            (string) data_get($item, 'nombre_servicio', ''),
            (string) data_get($item, 'resumen_origen.servicio', ''),
        ]))));

        return $this->isSolicitudDeliveryExpress($serviceName);
    }

    private function resolveDraftItemLockedPrice(object $item): float
    {
        $snapshotPrice = data_get($item, 'resumen_origen.importe_facturado_snapshot');

        return is_numeric($snapshotPrice)
            ? round((float) $snapshotPrice, 2)
            : $this->resolveEffectiveDraftItemUnitBaseAmount($item);
    }

    private function resolveDraftItemLockedPriceMessage(object $item): string
    {
        $originType = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');

        if ($originType === ltrim(PaqueteEms::class, '\\')) {
            return 'El precio del paquete EMS se calcula con el tarifario y no se puede cambiar.';
        }

        if ($originType === ltrim(ConceptoFacturacion::class, '\\')) {
            return 'El precio del concepto facturable queda registrado al agregarlo y no se puede cambiar en el carrito.';
        }

        return 'El precio de Delivery Express queda fijado por la tarifa cotizada y no se puede cambiar.';
    }

    private function resolveConceptoDraftOriginId(?object $draft, ConceptoFacturacion $concepto): int
    {
        if (!$draft) {
            return (int) $concepto->id;
        }

        $sameConceptItems = collect($draft->items ?? [])
            ->filter(function ($item) use ($concepto) {
                if (ltrim((string) data_get($item, 'origen_tipo', ''), '\\') !== ltrim(ConceptoFacturacion::class, '\\')) {
                    return false;
                }

                $itemConceptoId = (int) data_get(
                    $item,
                    'resumen_origen.concepto_facturacion_id',
                    data_get($item, 'origen_id', 0)
                );

                return $itemConceptoId === (int) $concepto->id;
            })
            ->values();

        if ($sameConceptItems->isEmpty()) {
            return (int) $concepto->id;
        }

        $maxOriginId = $sameConceptItems
            ->map(fn ($item) => (int) data_get($item, 'origen_id', 0))
            ->max();

        return max((int) $concepto->id, $maxOriginId) + 1;
    }

    private function buildDraftItemUpdatePayload(object $item, array $overrides = []): array
    {
        $origenTipo = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');
        $resumen = (array) data_get($item, 'resumen_origen', []);
        $base = round((float) ($overrides['monto_base'] ?? data_get($item, 'monto_base', data_get($item, 'precio', 0))), 2);
        $extras = round((float) ($overrides['monto_extras'] ?? data_get($item, 'monto_extras', 0)), 2);
        $cantidad = max(1, (int) ($overrides['cantidad'] ?? data_get($item, 'cantidad', 1)));
        $codigo = trim((string) ($overrides['codigo'] ?? data_get($item, 'codigo', '')));
        $codigoDetalleEnviado = trim((string) ($overrides['codigo_detalle_enviado'] ?? $codigo));
        $codigoPaquete = trim((string) ($overrides['codigo_paquete'] ?? ($resumen['codigo_paquete'] ?? $codigo)));

        if (preg_match('/^SRVE-(?:2|3|4|11|12)\s*-\s*(.+)$/i', $codigoPaquete, $matches)) {
            $codigoPaquete = trim((string) $matches[1]);
        }

        if ($origenTipo === ltrim(ConceptoFacturacion::class, '\\') && $codigo !== '') {
            $resumen['codigo'] = $codigo;
            $resumen['codigo_producto'] = trim((string) ($overrides['codigo_producto'] ?? $codigo));
            $resumen['codigo_paquete'] = $codigoPaquete;
            $resumen['codigo_detalle_enviado'] = trim((string) ($overrides['codigo_detalle_enviado'] ?? $codigo));
            $resumen['codigo_producto_fiscal'] = trim((string) ($overrides['codigo_producto_fiscal'] ?? $codigo));
        }

        return array_merge([
            'codigo' => $codigo,
            'titulo' => trim((string) data_get($item, 'titulo', '')),
            'nombre_servicio' => trim((string) data_get($item, 'nombre_servicio', '')),
            'nombre_destinatario' => trim((string) data_get($item, 'nombre_destinatario', '')),
            'contenido' => trim((string) ($resumen['contenido'] ?? '')),
            'direccion' => trim((string) ($resumen['direccion'] ?? '')),
            'ciudad' => trim((string) ($resumen['ciudad'] ?? '')),
            'peso' => (float) ($resumen['peso'] ?? 0),
            'precio' => $base,
            'monto_base' => $base,
            'monto_extras' => $extras,
            'cantidad' => $cantidad,
            'total_linea' => round(($base + $extras) * $cantidad, 2),
            'actividad_economica' => trim((string) ($resumen['actividad_economica'] ?? '')),
            'codigo_sin' => trim((string) ($resumen['codigo_sin'] ?? '')),
            'codigo_producto' => trim((string) ($resumen['codigo_producto'] ?? '')),
            'descripcion_servicio' => trim((string) ($resumen['descripcion_servicio'] ?? '')),
            'unidad_medida' => (int) ($resumen['unidad_medida'] ?? 58),
            'codigo_paquete' => trim((string) ($resumen['codigo_paquete'] ?? $codigoPaquete)),
            'codigo_detalle_enviado' => $codigoDetalleEnviado,
            'codigo_servicio' => trim((string) ($resumen['codigo_servicio'] ?? '')),
            'servicio_nombre' => trim((string) ($resumen['servicio_nombre'] ?? data_get($item, 'nombre_servicio', ''))),
            'servicio_familia' => trim((string) ($resumen['servicio_familia'] ?? '')),
            'codigo_producto_fiscal' => trim((string) ($resumen['codigo_producto_fiscal'] ?? $resumen['codigo_producto'] ?? '')),
        ], $overrides);
    }

    private function buildDraftItemCreatePayload(object $item, array $overrides = [], ?int $originIdOverride = null): array
    {
        $origenTipo = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');
        $resumen = (array) data_get($item, 'resumen_origen', []);
        $base = round((float) ($overrides['monto_base'] ?? data_get($item, 'monto_base', data_get($item, 'precio', 0))), 2);
        $extras = round((float) ($overrides['monto_extras'] ?? data_get($item, 'monto_extras', 0)), 2);
        $cantidad = max(1, (int) ($overrides['cantidad'] ?? data_get($item, 'cantidad', 1)));

        $codigo = trim((string) ($overrides['codigo'] ?? data_get($item, 'codigo', '')));
        $titulo = trim((string) ($overrides['titulo'] ?? data_get($item, 'titulo', '')));
        $nombreServicio = trim((string) ($overrides['nombre_servicio'] ?? data_get($item, 'nombre_servicio', '')));
        $nombreDestinatario = trim((string) ($overrides['nombre_destinatario'] ?? data_get($item, 'nombre_destinatario', '')));
        $resolvedOriginId = $originIdOverride ?? (int) data_get($item, 'origen_id', 0);
        $conceptoFacturacionBaseId = (int) ($overrides['concepto_facturacion_id'] ?? data_get(
            $item,
            'resumen_origen.concepto_facturacion_id',
            data_get($item, 'origen_id', 0)
        ));


        $resumen['contenido'] = trim((string) ($overrides['contenido'] ?? ($resumen['contenido'] ?? '')));
        $resumen['direccion'] = trim((string) ($overrides['direccion'] ?? ($resumen['direccion'] ?? '')));
        $resumen['ciudad'] = trim((string) ($overrides['ciudad'] ?? ($resumen['ciudad'] ?? '')));
        $resumen['peso'] = (float) ($overrides['peso'] ?? ($resumen['peso'] ?? 0));
        $resumen['actividad_economica'] = trim((string) ($overrides['actividad_economica'] ?? ($resumen['actividad_economica'] ?? '')));
        $resumen['codigo_sin'] = trim((string) ($overrides['codigo_sin'] ?? ($resumen['codigo_sin'] ?? '')));
        $resumen['codigo_producto'] = trim((string) ($overrides['codigo_producto'] ?? ($resumen['codigo_producto'] ?? $codigo)));
        $resumen['descripcion_servicio'] = trim((string) ($overrides['descripcion_servicio'] ?? ($resumen['descripcion_servicio'] ?? '')));
        $resumen['unidad_medida'] = (int) ($overrides['unidad_medida'] ?? ($resumen['unidad_medida'] ?? 58));
        $resumen['codigo_paquete'] = trim((string) ($overrides['codigo_paquete'] ?? ($resumen['codigo_paquete'] ?? $codigo)));
        $resumen['codigo_detalle_enviado'] = trim((string) ($overrides['codigo_detalle_enviado'] ?? ($resumen['codigo_detalle_enviado'] ?? $codigo)));
        $resumen['codigo_servicio'] = trim((string) ($overrides['codigo_servicio'] ?? ($resumen['codigo_servicio'] ?? '')));
        $resumen['servicio_nombre'] = trim((string) ($overrides['servicio_nombre'] ?? ($resumen['servicio_nombre'] ?? $nombreServicio)));
        $resumen['servicio_familia'] = trim((string) ($overrides['servicio_familia'] ?? ($resumen['servicio_familia'] ?? '')));
        $resumen['codigo_producto_fiscal'] = trim((string) ($overrides['codigo_producto_fiscal'] ?? ($resumen['codigo_producto_fiscal'] ?? $resumen['codigo_producto'] ?? '')));
        $resumen['codigo'] = $codigo;

        if ($origenTipo === ltrim(ConceptoFacturacion::class, '\\') && $resolvedOriginId > 0) {
            $resumen['concepto_facturacion_id'] = $conceptoFacturacionBaseId > 0 ? $conceptoFacturacionBaseId : $resolvedOriginId;
            if ($codigo !== '') {
                $resumen['codigo_producto'] = trim((string) ($overrides['codigo_producto'] ?? $codigo));
                $resumen['codigo_paquete'] = trim((string) ($overrides['codigo_paquete'] ?? $codigo));
                $resumen['codigo_detalle_enviado'] = trim((string) ($overrides['codigo_detalle_enviado'] ?? $codigo));
                $resumen['codigo_producto_fiscal'] = trim((string) ($overrides['codigo_producto_fiscal'] ?? $codigo));
            }
        }

        return [
            'origen_tipo' => $origenTipo,
            'origen_id' => $resolvedOriginId,
            'codigo' => $codigo,
            'titulo' => $titulo,
            'nombre_servicio' => $nombreServicio,
            'nombre_destinatario' => $nombreDestinatario,
            'servicios_extra' => array_values((array) data_get($item, 'servicios_extra', [])),
            'resumen_origen' => $resumen,
            'cantidad' => $cantidad,
            'monto_base' => $base,
            'monto_extras' => $extras,
            'total_linea' => round(($base + $extras) * $cantidad, 2),
        ];
    }

    private function findDraftItemById(?object $draft, int $itemId): ?object
    {
        if (!$draft || $itemId <= 0) {
            return null;
        }

        return collect($draft->items ?? [])
            ->first(fn ($item) => (int) data_get($item, 'id', 0) === $itemId);
    }

    private function shouldSplitDraftItemForIndividualEdit(object $item, array $payload, int $effectiveQuantity, int $requestedQuantity): bool
    {
        if ($effectiveQuantity <= 1) {
            return false;
        }

        if (ltrim((string) data_get($item, 'origen_tipo', ''), '\\') !== ltrim(ConceptoFacturacion::class, '\\')) {
            return false;
        }

        // Service quantities are edited directly from their compact service form.
        if (preg_match('/^SRVE-[0-9]+(?:\s*-|$)/i', trim((string) data_get($item, 'codigo', '')))) {
            return false;
        }

        if ($requestedQuantity >= $effectiveQuantity) {
            return false;
        }

        $currentCode = trim((string) data_get($item, 'codigo', ''));
        $currentDescription = trim((string) data_get($item, 'resumen_origen.descripcion_servicio', data_get($item, 'nombre_servicio', '')));
        $currentPrice = round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2);

        $newCode = trim((string) ($payload['codigo'] ?? $currentCode));
        $newDescription = trim((string) ($payload['descripcion_servicio'] ?? $currentDescription));
        $newPrice = round((float) ($payload['precio'] ?? $currentPrice), 2);

        return $newCode !== $currentCode
            || $newDescription !== $currentDescription
            || $newPrice !== $currentPrice
            || $requestedQuantity !== $effectiveQuantity;
    }

    private function splitDraftItemForIndividualEdit(
        User $user,
        ?object $draft,
        object $existingItem,
        array $payload,
        int $effectiveQuantity,
        int $requestedQuantity
    ): object {
        $splitQuantity = min(max(1, $requestedQuantity), max(1, $effectiveQuantity - 1));
        $remainingQuantity = max(1, $effectiveQuantity - $splitQuantity);

        $currentBase = round((float) data_get($existingItem, 'monto_base', data_get($existingItem, 'precio', 0)), 2);
        $currentExtras = round((float) data_get($existingItem, 'monto_extras', 0), 2);
        $updatedExistingCart = $this->updateDraftItem(
            $user,
            (int) data_get($existingItem, 'id'),
            $this->buildDraftItemUpdatePayload($existingItem, [
                'cantidad' => $remainingQuantity,
                'monto_base' => $currentBase,
                'monto_extras' => $currentExtras,
                'total_linea' => round(($currentBase + $currentExtras) * $remainingQuantity, 2),
            ]),
            false
        );

        $conceptoId = (int) data_get(
            $existingItem,
            'resumen_origen.concepto_facturacion_id',
            data_get($existingItem, 'origen_id', 0)
        );

        $concepto = ConceptoFacturacion::query()->find($conceptoId);
        $newOriginId = $concepto
            ? $this->resolveConceptoDraftOriginId($updatedExistingCart, $concepto)
            : ((int) data_get($existingItem, 'origen_id', 0) + 1);

        $requestedCode = trim((string) ($payload['codigo'] ?? data_get($existingItem, 'codigo', '')));
        $uniqueCode = $this->buildSequentialSplitDraftItemCode(
            $requestedCode !== '' ? $requestedCode : (string) data_get($existingItem, 'codigo', ''),
            $updatedExistingCart
        );

        $createPayload = $this->buildDraftItemCreatePayload($existingItem, [
            'codigo' => $uniqueCode,
            'titulo' => (string) ($payload['titulo'] ?? data_get($existingItem, 'titulo', '')),
            'nombre_servicio' => (string) ($payload['nombre_servicio'] ?? data_get($existingItem, 'nombre_servicio', '')),
            'nombre_destinatario' => (string) ($payload['nombre_destinatario'] ?? data_get($existingItem, 'nombre_destinatario', '')),
            'contenido' => (string) ($payload['contenido'] ?? data_get($existingItem, 'resumen_origen.contenido', '')),
            'direccion' => (string) ($payload['direccion'] ?? data_get($existingItem, 'resumen_origen.direccion', '')),
            'ciudad' => (string) ($payload['ciudad'] ?? data_get($existingItem, 'resumen_origen.ciudad', '')),
            'peso' => $payload['peso'] ?? data_get($existingItem, 'resumen_origen.peso', 0),
            'monto_base' => round((float) ($payload['precio'] ?? $currentBase), 2),
            'precio' => round((float) ($payload['precio'] ?? $currentBase), 2),
            'monto_extras' => $currentExtras,
            'cantidad' => $splitQuantity,
            'actividad_economica' => (string) ($payload['actividad_economica'] ?? data_get($existingItem, 'resumen_origen.actividad_economica', '')),
            'codigo_sin' => (string) ($payload['codigo_sin'] ?? data_get($existingItem, 'resumen_origen.codigo_sin', '')),
            'codigo_producto' => (string) ($payload['codigo_producto'] ?? data_get($existingItem, 'resumen_origen.codigo_producto', '')),
            'descripcion_servicio' => (string) ($payload['descripcion_servicio'] ?? data_get($existingItem, 'resumen_origen.descripcion_servicio', '')),
            'unidad_medida' => (int) ($payload['unidad_medida'] ?? data_get($existingItem, 'resumen_origen.unidad_medida', 58)),
        ], $newOriginId);

        $body = $this->request('POST', '/cart/items/upsert', array_merge(
            $this->originUserPayload($user),
            $this->originSucursalPayload($user),
            $createPayload
        ));

        $cart = $this->toCart(data_get($body, 'cart'));
        if (!$cart) {
            throw new \RuntimeException('No se pudo separar el item editado en el carrito.');
        }

        return $this->normalizeDraftCodesAfterMutation($user, $cart);
    }

    private function buildSequentialSplitDraftItemCode(string $baseCode, ?object $draft): string
    {
        $baseCode = trim($baseCode);
        if ($baseCode === '') {
            return '';
        }

        $normalizedCodes = collect((array) ($draft?->items ?? []))
            ->map(fn ($item) => mb_strtolower(trim((string) data_get($item, 'codigo', ''))))
            ->filter()
            ->values();

        if (!$normalizedCodes->contains(mb_strtolower($baseCode))) {
            return $baseCode;
        }

        $prefix = preg_replace('/\.\d+$/', '', $baseCode) ?: $baseCode;
        $maxSuffix = 0;

        $normalizedCodes->each(function ($code) use ($prefix, &$maxSuffix) {
            if ($code === mb_strtolower($prefix)) {
                $maxSuffix = max($maxSuffix, 0);
                return;
            }

            $pattern = '/^' . preg_quote(mb_strtolower($prefix), '/') . '\.(\d+)$/';
            if (preg_match($pattern, $code, $matches)) {
                $maxSuffix = max($maxSuffix, (int) ($matches[1] ?? 0));
            }
        });

        return $prefix . '.' . max(1, $maxSuffix + 1);
    }

    private function resolveUniqueDraftItemCodeForCart(string $desiredCode, ?object $draft, ?int $excludeItemId = null): string
    {
        $desiredCode = trim($desiredCode);
        if ($desiredCode === '') {
            return '';
        }

        $normalizedDesired = mb_strtolower($desiredCode);
        $exists = collect((array) ($draft?->items ?? []))
            ->contains(function ($item) use ($normalizedDesired, $excludeItemId) {
                if ($excludeItemId !== null && (int) data_get($item, 'id', 0) === $excludeItemId) {
                    return false;
                }

                return mb_strtolower(trim((string) data_get($item, 'codigo', ''))) === $normalizedDesired;
            });

        if (!$exists) {
            return $desiredCode;
        }

        return $this->buildSequentialSplitDraftItemCode($desiredCode, $draft);
    }

    private function normalizeFacturacionResumenOrigen(array $resumen): array
    {
        $normalized = $resumen;
        ksort($normalized);

        return array_map(function ($value) {
            if (is_numeric($value)) {
                return round((float) $value, 2);
            }

            return is_string($value) ? trim($value) : $value;
        }, $normalized);
    }

    private function normalizeFacturacionResumenOrigenForMatch(array $resumen): array
    {
        $normalized = $this->normalizeFacturacionResumenOrigen($resumen);

        return [
            'codigo' => (string) ($normalized['codigo'] ?? ''),
            'contenido' => (string) ($normalized['contenido'] ?? ''),
            'actividad_economica' => (string) ($normalized['actividad_economica'] ?? ''),
            'codigo_sin' => (string) ($normalized['codigo_sin'] ?? ''),
            'codigo_producto' => (string) ($normalized['codigo_producto'] ?? ''),
            'descripcion_servicio' => (string) ($normalized['descripcion_servicio'] ?? ''),
            'unidad_medida' => (int) ($normalized['unidad_medida'] ?? 0),
        ];
    }

    private function originUserPayload(User $user): array
    {
        $alias = trim((string) ($user->alias ?? ''));
        $carnet = strtoupper(trim((string) ($user->ci ?? '')));

        return [
            'origen_usuario_id' => (string) $user->id,
            'origen_usuario_nombre' => (string) ($user->name ?? ''),
            'origen_usuario_email' => (string) ($user->email ?? ''),
            'origen_usuario_alias' => $alias !== '' ? $alias : null,
            'origen_usuario_carnet' => $carnet !== '' ? $carnet : null,
        ];
    }

    private function originSucursalPayload(User $user): array
    {
        $user->loadMissing('sucursal');
        $sucursal = $user->sucursal;

        if (!$sucursal) {
            throw new \RuntimeException('El usuario no tiene sucursal asignada para facturacion.');
        }

        if ($sucursal->codigoSucursal === null || $sucursal->puntoVenta === null) {
            throw new \RuntimeException('La sucursal asignada no tiene codigoSucursal/puntoVenta configurados.');
        }

        $codigoSucursal = trim((string) $sucursal->codigoSucursal);
        $puntoVenta = trim((string) $sucursal->puntoVenta);
        $nombreSucursal = trim((string) ($sucursal->nombre ?? $sucursal->descripcion ?? $sucursal->municipio ?? ''));
        $municipio = trim((string) ($sucursal->municipio ?? ''));
        $departamento = trim((string) ($sucursal->departamento ?? $municipio));

        if ($codigoSucursal === '' || $puntoVenta === '') {
            throw new \RuntimeException('La sucursal asignada no tiene codigoSucursal/puntoVenta validos.');
        }

        return [
            // Claves usadas por el bridge actual
            'origen_sucursal_id' => $puntoVenta,
            'origen_sucursal_codigo' => $codigoSucursal,
            'origen_sucursal_nombre' => $nombreSucursal,
            'origen_sucursal_municipio' => $municipio !== '' ? $municipio : null,
            // Claves requeridas por endpoints de caja en API facturacion
            'codigo_sucursal' => $codigoSucursal,
            'punto_venta' => $puntoVenta,
            'municipio' => $municipio !== '' ? $municipio : null,
            // Compatibilidad adicional por si el backend valida en camelCase
            'codigoSucursal' => $codigoSucursal,
            'puntoVenta' => $puntoVenta,
            'municipioSucursal' => $municipio !== '' ? $municipio : null,
        ];
    }

    private function mapEstadoEmisionToSufe(string $estado): ?string
    {
        return match (strtoupper(trim($estado))) {
            'FACTURADA' => 'PROCESADA',
            'PENDIENTE' => 'RECEPCIONADA',
            'RECHAZADA' => 'OBSERVADA',
            'ERROR' => 'ERROR',
            default => null,
        };
    }

    private function ensureDraftSucursalSynced(User $user): void
    {
        $ctx = $this->getRemoteContextForUser($user);
        $draft = $ctx['draft'] ?? null;
        if (!$draft) {
            return;
        }

        $codigoSucursal = trim((string) ($draft->origen_sucursal_codigo ?? $draft->codigoSucursal ?? ''));
        $puntoVenta = trim((string) ($draft->origen_sucursal_id ?? $draft->puntoVenta ?? ''));
        if ($codigoSucursal !== '' && $puntoVenta !== '') {
            return;
        }

        $payload = array_filter([
            'modalidad_facturacion' => (string) ($draft->modalidad_facturacion ?? 'con_datos'),
            'canal_emision' => (string) ($draft->canal_emision ?? 'factura_electronica'),
            'tipo_documento' => (string) ($draft->tipo_documento ?? ''),
            'razon_social' => (string) ($draft->razon_social ?? ''),
            'numero_documento' => (string) ($draft->numero_documento ?? ''),
            'complemento_documento' => (string) ($draft->complemento_documento ?? ''),
        ], fn ($v) => $v !== null);
        $payload = $this->withMotivoFromCanalEmision($payload);

        $this->request('PUT', '/cart/billing', array_merge(
            $payload,
            $this->originUserPayload($user),
            $this->originSucursalPayload($user)
        ));
    }

    private function resolveCertiMontoBase(PaqueteCerti $paquete): float
    {
        $precio = round($this->toFloatNumber($paquete->precio ?? 0), 2);
        if ($precio > 0) {
            return $precio;
        }

        $peso = $this->toFloatNumber($paquete->peso ?? 0);
        if ($peso <= 0) {
            return 0.00;
        }

        // Compatibilidad: pesos historicos en gramos vs kg.
        $kg = $peso > 10 ? ($peso / 1000) : $peso;
        if ($kg >= 0.001 && $kg <= 0.500) {
            return 5.00;
        }
        if ($kg > 0.500 && $kg <= 2.000) {
            return 10.00;
        }

        return 0.00;
    }

    private function resolveOrdiMontoBase(PaqueteOrdi $paquete): float
    {
        $precio = round($this->toFloatNumber($paquete->precio ?? 0), 2);
        if ($precio > 0) {
            return $precio;
        }

        $peso = $this->toFloatNumber($paquete->peso ?? 0);
        if ($peso <= 0) {
            return 0.00;
        }

        // Compatibilidad: pesos historicos en gramos vs kg.
        $kg = $peso > 10 ? ($peso / 1000) : $peso;
        if ($kg >= 0.001 && $kg <= 0.500) {
            return 5.00;
        }
        if ($kg > 0.500 && $kg <= 2.000) {
            return 10.00;
        }

        return 0.00;
    }

    private function toFloatNumber(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return 0.0;
        }

        $normalized = str_replace(',', '.', $raw);
        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private function withMotivoFromCanalEmision(array $payload): array
    {
        $canalEmision = strtolower(trim((string) ($payload['canal_emision'] ?? '')));
        if ($canalEmision === '') {
            return $payload;
        }

        if (!in_array($canalEmision, ['factura_electronica', 'qr'], true)) {
            $canalEmision = 'factura_electronica';
        }
        $payload['canal_emision'] = $canalEmision;
        $payload['motivo'] = $canalEmision === 'qr' ? 'qr' : 'factura electronica';

        return $payload;
    }

    private function resolveModuloServicio(string $nombre): ?Servicio
    {
        $servicio = Servicio::query()
            ->whereRaw('trim(upper(nombre_servicio)) = trim(upper(?))', [$nombre])
            ->first();

        if ($this->hasServicioFiscalData($servicio)) {
            return $servicio;
        }

        $fallback = $this->resolveAnyServicioWithFiscalData();

        return $fallback ?: $servicio;
    }

    private function resolveServicioInternacional(): ?Servicio
    {
        return Servicio::query()
            ->where(function ($query) {
                $query->whereRaw('trim(upper(nombre_servicio)) = trim(upper(?))', ['INTERNACIONAL'])
                    ->orWhereRaw('trim(upper(codigo)) = trim(upper(?))', ['SRVI-001']);
            })
            ->first();
    }

    private function resolveAnyServicioWithFiscalData(): ?Servicio
    {
        return Servicio::query()
            ->whereNotNull('actividadEconomica')
            ->whereRaw("trim(\"actividadEconomica\") <> ''")
            ->whereNotNull('codigoSin')
            ->whereRaw("trim(\"codigoSin\") <> ''")
            ->whereNotNull('codigo')
            ->whereRaw("trim(\"codigo\") <> ''")
            ->whereNotNull('unidadMedida')
            ->where('unidadMedida', '>', 0)
            ->first();
    }

    private function resolvePaqueteEmsServicioFiscal(?PaqueteEms $paquete, ?Servicio $servicioPresentacion = null): ?Servicio
    {
        $servicio = $servicioPresentacion;

        if (!$servicio && $paquete) {
            $paquete->loadMissing(['tarifario.servicio']);
            $loadedServicio = optional($paquete->tarifario)->servicio;
            $servicio = $loadedServicio instanceof Servicio ? $loadedServicio : null;
        }

        if ($this->hasServicioFiscalData($servicio)) {
            return $servicio;
        }

        if (!$servicio) {
            return null;
        }

        $servicioId = (int) ($servicio->getKey() ?? 0);
        if ($servicioId > 0) {
            $strictById = Servicio::query()->find($servicioId);
            if ($this->hasServicioFiscalData($strictById)) {
                return $strictById;
            }
        }

        $servicioCodigo = trim((string) ($servicio->codigo ?? ''));
        if ($servicioCodigo !== '') {
            $strictByCode = Servicio::query()
                ->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$servicioCodigo])
                ->first();
            if ($this->hasServicioFiscalData($strictByCode)) {
                return $strictByCode;
            }
        }

        $servicioNombre = trim((string) ($servicio->nombre_servicio ?? ''));
        if ($servicioNombre !== '') {
            $strictByName = Servicio::query()
                ->whereRaw('trim(upper(nombre_servicio)) = trim(upper(?))', [$servicioNombre])
                ->first();
            if ($this->hasServicioFiscalData($strictByName)) {
                return $strictByName;
            }
        }

        return null;
    }

    private function resolveFiscalServicio(?Servicio ...$candidatos): ?Servicio
    {
        foreach ($candidatos as $servicio) {
            if ($this->hasServicioFiscalData($servicio)) {
                return $servicio;
            }
        }

        return $this->resolveAnyServicioWithFiscalData();
    }

    private function hasServicioFiscalData(?Servicio $servicio): bool
    {
        if (!$servicio) {
            return false;
        }

        return trim((string) ($servicio->actividadEconomica ?? '')) !== ''
            && trim((string) ($servicio->codigoSin ?? '')) !== ''
            && trim((string) ($servicio->codigo ?? '')) !== ''
            && (int) ($servicio->unidadMedida ?? 0) > 0;
    }

    private function ensureDraftItemsFiscalDataSynced(User $user, ?object $draft): bool
    {
        if (!$draft || !isset($draft->items)) {
            return false;
        }

        $changed = false;
        foreach ((array) $draft->items as $item) {
            if (!$item || !isset($item->id)) {
                continue;
            }

            $resumen = (array) ($item->resumen_origen ?? []);
            $origenTipo = ltrim((string) ($item->origen_tipo ?? ''), '\\');
            $paqueteEms = null;
            $servicioPresentacion = null;
            $expectedTituloServicio = null;
            $expectedDescripcionServicio = null;
            $expectedCodigoProducto = null;
            $expectedCodigoServicio = null;
            $expectedServicioNombre = null;
            $expectedServicioFamilia = null;

            $needSync = trim((string) ($resumen['actividad_economica'] ?? '')) === ''
                || trim((string) ($resumen['codigo_sin'] ?? '')) === ''
                || trim((string) ($resumen['codigo_producto'] ?? '')) === ''
                || trim((string) ($resumen['descripcion_servicio'] ?? '')) === ''
                || (int) ($resumen['unidad_medida'] ?? 0) <= 0;

            if ($origenTipo === ltrim(PaqueteEms::class, '\\')) {
                $paqueteEms = PaqueteEms::query()->with('tarifario.servicio')->find((int) ($item->origen_id ?? 0));
                $servicioPresentacion = optional(optional($paqueteEms)->tarifario)->servicio;

                if ($servicioPresentacion instanceof Servicio) {
                    $expectedTituloServicio = $this->resolveAdmisionesServicioTitulo($servicioPresentacion);
                    $expectedDescripcionServicio = $this->resolveAdmisionesServicioDescripcion($servicioPresentacion);
                    $expectedCodigoProducto = trim((string) ($servicioPresentacion->codigo ?? ''));
                    $expectedCodigoServicio = $this->buildServicioAnalyticsCodigo($expectedTituloServicio, $expectedCodigoProducto);
                    $expectedServicioNombre = $this->normalizeServicioAnalyticsNombre($expectedTituloServicio);
                    $expectedServicioFamilia = 'EMS';

                    $needSync = $needSync
                        || trim((string) ($item->titulo ?? '')) !== $expectedTituloServicio
                        || trim((string) ($item->nombre_servicio ?? '')) !== $expectedTituloServicio
                        || trim((string) ($resumen['descripcion_servicio'] ?? '')) !== $expectedDescripcionServicio
                        || trim((string) ($resumen['codigo_producto'] ?? '')) !== $expectedCodigoProducto
                        || trim((string) ($resumen['codigo_producto_fiscal'] ?? '')) !== $expectedCodigoProducto
                        || trim((string) ($resumen['codigo_servicio'] ?? '')) !== $expectedCodigoServicio
                        || trim((string) ($resumen['servicio_nombre'] ?? '')) !== $expectedServicioNombre
                        || trim((string) ($resumen['servicio_familia'] ?? '')) !== $expectedServicioFamilia;
                }
            }

            if (!$needSync) {
                continue;
            }

            $servicio = $this->resolveServicioForDraftItem($item);
            if (!$servicio) {
                continue;
            }

            $payload = [
                'codigo' => (string) ($item->codigo ?? ''),
                'titulo' => (string) ($item->titulo ?? ''),
                'nombre_servicio' => (string) ($servicio->nombre_servicio ?? $item->nombre_servicio ?? ''),
                'nombre_destinatario' => (string) ($item->nombre_destinatario ?? ''),
                'contenido' => (string) ($resumen['contenido'] ?? ''),
                'direccion' => (string) ($resumen['direccion'] ?? ''),
                'ciudad' => (string) ($resumen['ciudad'] ?? ''),
                'peso' => is_numeric($resumen['peso'] ?? null) ? (float) $resumen['peso'] : null,
                'actividad_economica' => (string) ($servicio->actividadEconomica ?? $resumen['actividad_economica'] ?? ''),
                'codigo_sin' => (string) ($servicio->codigoSin ?? $resumen['codigo_sin'] ?? ''),
                'codigo_producto' => (string) ($servicio->codigo ?? $resumen['codigo_producto'] ?? ($item->codigo ?? '')),
                'descripcion_servicio' => (string) ($servicio->descripcion ?? $servicio->nombre_servicio ?? $resumen['descripcion_servicio'] ?? ''),
                'unidad_medida' => (int) ($servicio->unidadMedida ?? 0) > 0 ? (int) $servicio->unidadMedida : 58,
                'codigo_paquete' => (string) ($resumen['codigo_paquete'] ?? $item->codigo ?? ''),
                'codigo_detalle_enviado' => (string) ($resumen['codigo_detalle_enviado'] ?? $item->codigo ?? ''),
                'codigo_servicio' => (string) ($resumen['codigo_servicio'] ?? $this->buildServicioAnalyticsCodigo((string) ($servicio->nombre_servicio ?? $item->nombre_servicio ?? ''), (string) ($servicio->codigo ?? ''))),
                'servicio_nombre' => (string) ($resumen['servicio_nombre'] ?? $this->normalizeServicioAnalyticsNombre((string) ($servicio->nombre_servicio ?? $item->nombre_servicio ?? ''))),
                'servicio_familia' => (string) ($resumen['servicio_familia'] ?? $this->normalizeServicioAnalyticsNombre((string) ($servicio->nombre_servicio ?? 'SERVICIO'))),
                'codigo_producto_fiscal' => (string) ($resumen['codigo_producto_fiscal'] ?? $servicio->codigo ?? $resumen['codigo_producto'] ?? ''),
            ];

            if ($origenTipo === ltrim(PaqueteEms::class, '\\') && $servicioPresentacion instanceof Servicio) {
                $payload['titulo'] = (string) $expectedTituloServicio;
                $payload['nombre_servicio'] = (string) $expectedTituloServicio;
                $payload['descripcion_servicio'] = (string) $expectedDescripcionServicio;
                $payload['codigo_producto'] = (string) $expectedCodigoProducto;
                $payload['codigo_producto_fiscal'] = (string) $expectedCodigoProducto;
                $payload['codigo_servicio'] = (string) $expectedCodigoServicio;
                $payload['servicio_nombre'] = (string) $expectedServicioNombre;
                $payload['servicio_familia'] = (string) $expectedServicioFamilia;
            }

            try {
                $this->updateDraftItem($user, (int) $item->id, $payload);
                $changed = true;
            } catch (\Throwable $e) {
                // keep flow resilient; failed items can still be edited manually in UI
            }
        }

        return $changed;
    }

    private function ensureDraftItemCodesUnique(User $user, ?object $draft): bool
    {
        if (!$draft || !isset($draft->items)) {
            return false;
        }

        $items = collect((array) $draft->items)
            ->filter(fn ($item) => $item && isset($item->id))
            ->values();

        if ($items->count() <= 1) {
            return false;
        }

        $changed = false;

        $items
            ->groupBy(function ($item) {
                $codigo = trim((string) data_get($item, 'codigo', ''));
                if ($codigo === '') {
                    return '__empty__';
                }

                $conceptoId = $this->resolveDraftConceptoFacturacionId($item);
                $baseCode = $this->extractDraftItemCodeFamily($codigo);

                return implode('|', [
                    ltrim((string) data_get($item, 'origen_tipo', ''), '\\'),
                    $conceptoId,
                    mb_strtolower($baseCode),
                ]);
            })
            ->each(function ($group, $normalizedCode) use ($user, &$changed) {
                if ($normalizedCode === '__empty__' || $group->count() <= 1) {
                    return;
                }

                $variantGroups = $group
                    ->groupBy(function ($item) {
                        return implode('|', [
                            number_format(round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2), 2, '.', ''),
                            number_format(round((float) data_get($item, 'monto_extras', 0), 2), 2, '.', ''),
                            trim((string) data_get($item, 'titulo', '')),
                            trim((string) data_get($item, 'nombre_servicio', '')),
                            trim((string) data_get($item, 'resumen_origen.descripcion_servicio', '')),
                        ]);
                    })
                    ->sortBy(function ($variantGroup) {
                        $first = collect($variantGroup)->sortBy(fn ($item) => (int) data_get($item, 'id', 0))->first();

                        return [
                            number_format(round((float) data_get($first, 'monto_base', data_get($first, 'precio', 0)), 2), 2, '.', ''),
                            trim((string) data_get($first, 'resumen_origen.descripcion_servicio', '')),
                            (int) data_get($first, 'id', 0),
                        ];
                    })
                    ->values();

                if ($variantGroups->count() <= 1) {
                    return;
                }

                $baseCode = $this->extractDraftItemCodeFamily(
                    trim((string) data_get(collect($variantGroups->first())->first(), 'codigo', ''))
                );
                if ($baseCode === '') {
                    return;
                }

                foreach ($variantGroups as $variantIndex => $variantGroup) {
                    $orderedGroup = collect($variantGroup)
                        ->sortBy(fn ($item) => (int) data_get($item, 'id', 0))
                        ->values();

                    $expectedCode = $variantIndex === 0
                        ? $baseCode
                        : $this->buildAlternateDraftItemCode($baseCode, $variantIndex + 1);

                    foreach ($orderedGroup as $item) {
                        $currentCode = trim((string) data_get($item, 'codigo', ''));

                        if ($currentCode === $expectedCode) {
                            continue;
                        }

                        try {
                            $this->updateDraftItem(
                                $user,
                                (int) data_get($item, 'id'),
                                $this->buildDraftItemUpdatePayload($item, [
                                    'codigo' => $expectedCode,
                                ]),
                                false
                            );
                            $changed = true;
                        } catch (\Throwable) {
                            // keep flow resilient; item can still be edited manually in UI
                        }
                    }
                }
            });

        return $changed;
    }

    private function extractDraftItemCodeFamily(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '';
        }

        return preg_replace('/\.\d+$/', '', $code) ?: $code;
    }

    private function normalizeDraftCodesAfterMutation(User $user, ?object $cart): object
    {
        if (!$cart) {
            throw new \RuntimeException('No se pudo normalizar el carrito remoto.');
        }

        $cart = $this->mergeEquivalentConceptoDraftItems($user, $cart);
        $cart = $this->normalizeConceptDraftVariantCodes($user, $cart);

        if (!$this->ensureDraftItemCodesUnique($user, $cart)) {
            return $cart;
        }

        $refreshed = $this->fetchVentaById($user, (int) ($cart->id ?? 0));

        return $refreshed ?: $cart;
    }

    private function normalizeConceptDraftVariantCodes(User $user, object $cart): object
    {
        $variantGroups = collect($cart->items ?? [])
            ->filter(function ($item) {
                return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
                    && !$this->isIndividualCasillaDraftItem($item);
            })
            ->groupBy(function ($item) {
                return implode('|', [
                    $this->resolveDraftConceptoFacturacionId($item),
                    mb_strtolower($this->extractDraftItemCodeFamily((string) data_get($item, 'codigo', ''))),
                ]);
            })
            ->filter(fn ($group) => $group->count() > 0);

        if ($variantGroups->isEmpty()) {
            return $cart;
        }

        $workingCart = $cart;
        $changed = false;

        foreach ($variantGroups as $group) {
            $sortedItems = $group
                ->sortBy(function ($item) {
                    return [
                        round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2),
                        trim((string) data_get($item, 'resumen_origen.descripcion_servicio', '')),
                        (int) data_get($item, 'id', 0),
                    ];
                })
                ->values();

            $primaryItem = $sortedItems->first();
            if (!$primaryItem) {
                continue;
            }

            $baseCode = $this->extractDraftItemCodeFamily((string) data_get($primaryItem, 'codigo', ''));
            if ($baseCode === '') {
                continue;
            }

            foreach ($sortedItems as $index => $item) {
                $expectedCode = $index === 0
                    ? $baseCode
                    : $this->buildAlternateDraftItemCode($baseCode, $index + 1);
                $currentCode = trim((string) data_get($item, 'codigo', ''));

                if ($currentCode === $expectedCode) {
                    continue;
                }

                $workingCart = $this->updateDraftItem(
                    $user,
                    (int) data_get($item, 'id'),
                    $this->buildDraftItemUpdatePayload($item, [
                        'codigo' => $expectedCode,
                        'codigo_producto' => $expectedCode,
                        'codigo_paquete' => $expectedCode,
                        'codigo_detalle_enviado' => $expectedCode,
                        'codigo_producto_fiscal' => $expectedCode,
                    ]),
                    false
                );
                $changed = true;
            }
        }

        if (!$changed) {
            return $workingCart;
        }

        $refreshed = $this->fetchVentaById($user, (int) ($workingCart->id ?? 0));

        return $refreshed ?: $workingCart;
    }

    private function mergeEquivalentConceptoDraftItems(User $user, object $cart): object
    {
        $conceptoGroups = collect($cart->items ?? [])
            ->filter(function ($item) {
                return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
                    && !$this->isIndividualCasillaDraftItem($item);
            })
            ->groupBy(function ($item) {
                $conceptoId = $this->resolveDraftConceptoFacturacionId($item);
                $codigo = mb_strtolower($this->extractDraftItemCodeFamily((string) data_get($item, 'codigo', '')));
                $montoBase = round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2);
                $montoExtras = round((float) data_get($item, 'monto_extras', 0), 2);
                $titulo = trim((string) data_get($item, 'titulo', ''));
                $nombreServicio = trim((string) data_get($item, 'nombre_servicio', ''));
                $descripcionServicio = trim((string) data_get($item, 'resumen_origen.descripcion_servicio', ''));

                return implode('|', [
                    $conceptoId,
                    $codigo,
                    number_format($montoBase, 2, '.', ''),
                    number_format($montoExtras, 2, '.', ''),
                    $titulo,
                    $nombreServicio,
                    $descripcionServicio,
                ]);
            })
            ->filter(fn ($group) => $group->count() > 1);

        if ($conceptoGroups->isEmpty()) {
            return $cart;
        }

        $changed = false;

        foreach ($conceptoGroups as $group) {
            $sortedItems = $group
                ->sortBy(fn ($item) => (int) data_get($item, 'id', 0))
                ->values();

            $primaryItem = $sortedItems->first();
            if (!$primaryItem) {
                continue;
            }

            $totalQuantity = $sortedItems
                ->sum(fn ($item) => $this->resolveEffectiveDraftItemQuantity($item));

            $primaryQuantity = $this->resolveEffectiveDraftItemQuantity($primaryItem);
            $montoBase = round((float) data_get($primaryItem, 'monto_base', data_get($primaryItem, 'precio', 0)), 2);
            $montoExtras = round((float) data_get($primaryItem, 'monto_extras', 0), 2);
            $baseCode = $this->extractDraftItemCodeFamily((string) data_get($primaryItem, 'codigo', ''));

            if (
                $totalQuantity !== $primaryQuantity
                || trim((string) data_get($primaryItem, 'codigo', '')) !== $baseCode
            ) {
                $this->updateDraftItem(
                    $user,
                    (int) data_get($primaryItem, 'id'),
                    $this->buildDraftItemUpdatePayload($primaryItem, [
                        'codigo' => $baseCode,
                        'cantidad' => $totalQuantity,
                        'monto_base' => $montoBase,
                        'monto_extras' => $montoExtras,
                        'total_linea' => round(($montoBase + $montoExtras) * $totalQuantity, 2),
                    ]),
                    false
                );
                $changed = true;
            }

            foreach ($sortedItems->slice(1) as $duplicateItem) {
                try {
                    $this->request('DELETE', '/cart/items/' . (int) data_get($duplicateItem, 'id'), [
                        'origen_usuario_id' => (string) $user->id,
                    ]);
                    $changed = true;
                } catch (\Throwable) {
                    // keep flow resilient; duplicates can still be corrected manually in UI
                }
            }
        }

        if (!$changed) {
            return $cart;
        }

        $refreshed = $this->fetchVentaById($user, (int) ($cart->id ?? 0));

        return $refreshed ?: $cart;
    }

    private function buildAlternateDraftItemCode(string $baseCode, int $position): string
    {
        $baseCode = trim($baseCode);
        if ($baseCode === '') {
            return '';
        }

        $prefix = preg_replace('/\.\d+$/', '', $baseCode) ?: $baseCode;
        $suffix = '.' . max(1, $position - 1);
        $maxBaseLength = max(1, 120 - strlen($suffix));
        $trimmedBase = substr($prefix, 0, $maxBaseLength);

        return $trimmedBase . $suffix;
    }

    private function isIndividualCasillaConcepto(ConceptoFacturacion $concepto): bool
    {
        return in_array(strtoupper(trim((string) ($concepto->codigo ?? ''))), ['SRVE-5', 'SRVE-8'], true);
    }

    private function isIndividualCasillaDraftItem(object $item): bool
    {
        if (ltrim((string) data_get($item, 'origen_tipo', ''), '\\') !== ltrim(ConceptoFacturacion::class, '\\')) {
            return false;
        }

        // Casillas and EMS packages must always remain independent cart lines.
        $codigo = strtoupper(trim((string) data_get($item, 'codigo', '')));

        return preg_match('/^SRVE-(?:2|3|4|11|12)\s*-/i', $codigo) === 1 || in_array(
            strtoupper($this->extractDraftItemCodeFamily($codigo)),
            ['SRVE-2', 'SRVE-3', 'SRVE-4', 'SRVE-11', 'SRVE-12', 'SRVE-5'],
            true
        );
    }

    private function enforceCustomizedConceptGroupQuantities(
        User $user,
        ?object $cart,
        int $conceptoId,
        \Illuminate\Support\Collection $normalizedEntries
    ): object {
        if (!$cart) {
            throw new \RuntimeException('No se pudo validar la personalizacion del grupo.');
        }

        $expectedGroups = $normalizedEntries
            ->groupBy(function (array $entry) {
                $codigo = trim((string) ($entry['codigo'] ?? ''));

                return implode('|', [
                    mb_strtolower($this->extractDraftItemCodeFamily($codigo)),
                    number_format(round((float) ($entry['precio'] ?? 0), 2), 2, '.', ''),
                ]);
            })
            ->map(function (\Illuminate\Support\Collection $group) {
                $first = (array) $group->first();
                $codigo = trim((string) ($first['codigo'] ?? ''));

                return [
                    'codigo' => $this->extractDraftItemCodeFamily($codigo),
                    'precio' => round((float) ($first['precio'] ?? 0), 2),
                    'descripcion_servicio' => trim((string) ($first['descripcion_servicio'] ?? '')),
                    'cantidad' => $group->count(),
                ];
            })
            ->values();

        $workingCart = $cart;
        $changed = false;

        foreach ($expectedGroups as $expectedGroup) {
            $matchingItems = collect((array) ($workingCart->items ?? []))
                ->filter(function ($item) use ($conceptoId, $expectedGroup) {
                    $itemCode = trim((string) data_get($item, 'codigo', ''));
                    $expectedCode = trim((string) ($expectedGroup['codigo'] ?? ''));

                    return ltrim((string) data_get($item, 'origen_tipo', ''), '\\') === ltrim(ConceptoFacturacion::class, '\\')
                        && $this->resolveDraftConceptoFacturacionId($item) === $conceptoId
                        && mb_strtolower($this->extractDraftItemCodeFamily($itemCode)) === mb_strtolower($this->extractDraftItemCodeFamily($expectedCode))
                        && round((float) data_get($item, 'monto_base', data_get($item, 'precio', 0)), 2) === round((float) ($expectedGroup['precio'] ?? 0), 2);
                })
                ->sortBy(fn ($item) => (int) data_get($item, 'id', 0))
                ->values();

            $primaryItem = $matchingItems->first();
            if (!$primaryItem) {
                continue;
            }

            $expectedQuantity = max(1, (int) ($expectedGroup['cantidad'] ?? 1));
            $currentQuantity = $matchingItems->sum(fn ($item) => $this->resolveEffectiveDraftItemQuantity($item));
            $montoBase = round((float) ($expectedGroup['precio'] ?? 0), 2);
            $montoExtras = round((float) data_get($primaryItem, 'monto_extras', 0), 2);

            if ($currentQuantity !== $expectedQuantity || $this->resolveEffectiveDraftItemQuantity($primaryItem) !== $expectedQuantity) {
                $workingCart = $this->updateDraftItem(
                    $user,
                    (int) data_get($primaryItem, 'id'),
                    $this->buildDraftItemUpdatePayload($primaryItem, [
                        'codigo' => (string) ($expectedGroup['codigo'] ?? data_get($primaryItem, 'codigo', '')),
                        'cantidad' => $expectedQuantity,
                        'precio' => $montoBase,
                        'monto_base' => $montoBase,
                        'monto_extras' => $montoExtras,
                        'total_linea' => round(($montoBase + $montoExtras) * $expectedQuantity, 2),
                        'descripcion_servicio' => (string) ($expectedGroup['descripcion_servicio'] ?? ''),
                    ]),
                    false
                );
                $changed = true;
            }

            foreach ($matchingItems->slice(1) as $duplicateItem) {
                try {
                    $this->request('DELETE', '/cart/items/' . (int) data_get($duplicateItem, 'id'), [
                        'origen_usuario_id' => (string) $user->id,
                    ]);
                    $changed = true;
                } catch (\Throwable) {
                    // keep flow resilient; duplicates can still be corrected manually in UI
                }
            }

            if ($changed) {
                $workingCart = $this->fetchVentaById($user, (int) ($workingCart->id ?? 0)) ?: $workingCart;
            }
        }

        return $workingCart;
    }

    private function resolveServicioForDraftItem(object $item): ?Servicio
    {
        $origenTipo = ltrim((string) ($item->origen_tipo ?? ''), '\\');
        $origenId = (int) ($item->origen_id ?? 0);

        if ($origenId <= 0) {
            return null;
        }

        if ($origenTipo === ltrim(PaqueteCerti::class, '\\')) {
            $paquete = PaqueteCerti::query()->with('servicio')->find($origenId);
            return $this->resolveFiscalServicio(
                $paquete?->servicio,
                $this->resolveModuloServicio('CERTIFICADAS')
            );
        }

        if ($origenTipo === ltrim(PaqueteInt::class, '\\')) {
            $paquete = PaqueteInt::query()->with('servicio')->find($origenId);
            return $this->resolveFiscalServicio(
                $paquete?->servicio,
                $this->resolveAnyServicioWithFiscalData()
            );
        }

        if ($origenTipo === ltrim(PaqueteOrdi::class, '\\')) {
            $paquete = PaqueteOrdi::query()->with('servicio')->find($origenId);
            return $this->resolveFiscalServicio(
                $paquete?->servicio,
                $this->resolveModuloServicio('ORDINARIAS')
            );
        }

        if ($origenTipo === ltrim(PaqueteEms::class, '\\')) {
            $paquete = PaqueteEms::query()->with('tarifario.servicio')->find($origenId);
            return $this->resolvePaqueteEmsServicioFiscal(
                $paquete,
                optional($paquete?->tarifario)->servicio instanceof Servicio
                    ? optional($paquete?->tarifario)->servicio
                    : null
            );
        }

        if ($origenTipo === ltrim(Recojo::class, '\\')) {
            return $this->resolveFiscalServicio(
                $this->resolveModuloServicio('CONTRATOS'),
                $this->resolveModuloServicio('ORDINARIAS'),
                $this->resolveModuloServicio('CERTIFICADAS')
            );
        }

        if ($origenTipo === ltrim(SolicitudCliente::class, '\\')) {
            return $this->resolveFiscalServicio($this->resolveModuloServicio('EMS'));
        }

        if ($origenTipo === ltrim(ConceptoFacturacion::class, '\\')) {
            $conceptoId = $this->resolveDraftConceptoFacturacionId($item);
            $concepto = ConceptoFacturacion::query()->find($conceptoId);
            if (!$concepto) {
                return null;
            }

            $conceptoNormalizado = $this->normalizeConceptoFacturacionFiscalData(
                $concepto,
                (string) data_get($item, 'codigo', $concepto->codigo ?? '')
            );

            return new Servicio([
                'nombre_servicio' => $conceptoNormalizado['nombre_servicio'],
                'actividadEconomica' => (string) ($concepto->actividad_economica ?? ''),
                'codigoSin' => (string) ($concepto->codigo_sin ?? ''),
                'codigo' => (string) data_get($item, 'codigo', $concepto->codigo ?? ''),
                'descripcion' => $conceptoNormalizado['descripcion_servicio'],
                'unidadMedida' => (int) ($concepto->unidad_medida ?? 58),
            ]);
        }

        return null;
    }

    private function resolveDraftConceptoFacturacionId(object $item): int
    {
        $origenTipo = ltrim((string) data_get($item, 'origen_tipo', ''), '\\');
        $origenId = (int) data_get($item, 'origen_id', 0);
        $baseConceptoId = (int) data_get($item, 'resumen_origen.concepto_facturacion_id', 0);

        if ($origenTipo === ltrim(ConceptoFacturacion::class, '\\') && $origenId > 0) {
            return $baseConceptoId > 0 ? $baseConceptoId : $origenId;
        }

        return $baseConceptoId > 0 ? $baseConceptoId : $origenId;
    }

    public function normalizeConceptoFacturacionFiscalData(ConceptoFacturacion $concepto, ?string $draftCode = null): array
    {
        $nombre = trim((string) ($concepto->nombre ?? ''));
        $descripcion = trim((string) ($concepto->descripcion ?? ''));

        return [
            'titulo' => $nombre !== '' ? $nombre : 'Cobro adicional',
            'nombre_servicio' => $nombre !== '' ? $nombre : 'Cobro adicional',
            'descripcion_servicio' => $descripcion !== '' ? $descripcion : ($nombre !== '' ? $nombre : 'Cobro adicional'),
        ];
    }

    private function composeConceptoFacturacionDescription(?string $baseDescription, ?string $customDescription): string
    {
        $base = trim((string) ($baseDescription ?? ''));
        $base = preg_replace('/\s*-\s*$/', '', $base) ?? $base;
        $custom = trim((string) ($customDescription ?? ''));

        if ($base === '') {
            return $custom;
        }

        if ($custom === '') {
            return $base;
        }

        if ($custom === $base || str_starts_with($custom, $base . ' - ')) {
            return $custom;
        }

        return $base . ' - ' . $custom;
    }

    private function removeRedundantConceptoNameSuffix(?string $description, ConceptoFacturacion $concepto): ?string
    {
        $value = trim((string) $description);
        $nombre = trim((string) ($concepto->nombre ?? ''));

        if ($value === '' || $nombre === '') {
            return $value !== '' ? $value : null;
        }

        $suffix = ' - ' . $nombre;
        if (mb_strtolower($value) === mb_strtolower($suffix)) {
            return $value;
        }

        if (!str_ends_with(mb_strtolower($value), mb_strtolower($suffix))) {
            return $value;
        }

        $clean = trim(mb_substr($value, 0, mb_strlen($value) - mb_strlen($suffix)));

        return $clean !== '' ? $clean : $value;
    }

    private function normalizeConceptoFacturacionDescription(?string $description, ConceptoFacturacion $concepto): ?string
    {
        $value = $this->removeRedundantConceptoNameSuffix($description, $concepto);
        $catalogDescription = trim((string) ($concepto->descripcion ?? ''));

        if ($value === null || $catalogDescription === '') {
            return $value;
        }

        $catalogParts = array_map('trim', explode(' - ', $catalogDescription, 2));
        $base = $catalogParts[0] ?? '';
        $defaultDetail = $catalogParts[1] ?? '';
        $valueParts = array_map('trim', explode(' - ', $value));

        if ($base === '' || strcasecmp($valueParts[0] ?? '', $base) !== 0) {
            return $value;
        }

        $detailParts = array_values(array_filter(
            array_slice($valueParts, 1),
            fn (string $part) => $part !== '' && strcasecmp($part, $base) !== 0
        ));

        // If the user adds a new detail after the catalog default, that new text replaces the default.
        if ($defaultDetail !== '' && count($detailParts) > 1 && strcasecmp($detailParts[0], $defaultDetail) === 0) {
            array_shift($detailParts);
        }

        $cleanDetail = implode(' - ', $detailParts);

        return $cleanDetail !== '' ? $base . ' - ' . $cleanDetail : $base;
    }

    private function assertFacturacionPermission(User $user): void
    {
        if (!method_exists($user, 'can') || !$user->can('feature.dashboard.facturacion')) {
            throw new \RuntimeException('El usuario no tiene permiso de facturacion para agregar items al carrito.');
        }
    }
}

