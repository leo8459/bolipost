<?php

use App\Http\Controllers\Api\AlertReadApiController;
use App\Http\Controllers\Api\AuthTokenController;
use App\Http\Controllers\Api\ChasquiAuthApiController;
use App\Http\Controllers\Api\ChasquiLocationApiController;
use App\Http\Controllers\Api\ClienteAuthApiController;
use App\Http\Controllers\Api\ClienteSolicitudApiController;
use App\Http\Controllers\Api\ClienteSolicitudQrApiController;
use App\Http\Controllers\Api\ContratoPickupApiController;
use App\Http\Controllers\Api\CorreoApiController;
use App\Http\Controllers\Api\DireccionDestinoApiController;
use App\Http\Controllers\Api\EventosSiopApiController;
use App\Http\Controllers\Api\ExternalClienteSolicitudApiController;
use App\Http\Controllers\Api\FuelLogApiController;
use App\Http\Controllers\Api\FuelScrapeApiController;
use App\Http\Controllers\Api\MaintenanceRequestApiController;
use App\Http\Controllers\Api\TransportInvoiceApiController;
use App\Http\Controllers\Api\MobileCrudApiController;
use App\Http\Controllers\Api\MobileDbSnapshotController;
use App\Http\Controllers\Api\MobileSnapshotController;
use App\Http\Controllers\Api\MobileUtilityController;
use App\Http\Controllers\Api\PaqueteContactoApiController;
use App\Http\Controllers\Api\QrDecoderApiController;
use App\Http\Controllers\Api\SiopAuthApiController;
use App\Http\Controllers\Api\TarifarioApiController;
use App\Http\Controllers\Api\VehicleLogApiController;
use App\Http\Controllers\AppConfigController;
use App\Http\Controllers\BusquedaController;
use App\Http\Controllers\CarterosController;
use App\Http\Controllers\IndicadorController;
use App\Http\Controllers\PreregistroController;
use App\Http\Controllers\RecojoController;
use App\Support\ChasquiCartero;
use Illuminate\Support\Facades\Route;

Route::prefix('clientes')->group(function () {
    Route::post('/register', [ClienteAuthApiController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('api.clientes.register');
    Route::post('/login', [ClienteAuthApiController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.clientes.login');
    Route::post('/google-login', [ClienteAuthApiController::class, 'googleLogin'])
        ->middleware('throttle:10,1')
        ->name('api.clientes.google-login');

    Route::middleware(['auth:sanctum', 'abilities:cliente'])->group(function () {
        Route::get('/me', [ClienteAuthApiController::class, 'me'])->name('api.clientes.me');
        Route::post('/logout', [ClienteAuthApiController::class, 'logout'])->name('api.clientes.logout');
        Route::post('/solicitudes/pago-qr', [ClienteSolicitudQrApiController::class, 'generate'])
            ->middleware('throttle:10,1')
            ->name('api.clientes.solicitudes.qr.generate');
        Route::post('/solicitudes/pago-qr/estado', [ClienteSolicitudQrApiController::class, 'status'])
            ->middleware('throttle:30,1')
            ->name('api.clientes.solicitudes.qr.status');
        Route::get('/solicitudes', [ClienteSolicitudApiController::class, 'index'])
            ->name('api.clientes.solicitudes.index');
        Route::post('/solicitudes', [ClienteSolicitudApiController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('api.clientes.solicitudes.store');
    });
});

Route::post('/public/paquetes-contrato', [RecojoController::class, 'storePublic'])
    ->name('api.public.paquetes-contrato.store');

Route::get('/public/tracking/eventos', [BusquedaController::class, 'consultarEventosTrackingPublico'])
    ->name('api.public.tracking.eventos');
Route::get('/public/app-version', [AppConfigController::class, 'publicVersion'])
    ->name('api.public.app-version');
Route::get('/public/tracking/captcha', [BusquedaController::class, 'captchaTrackingPublico'])
    ->middleware('throttle:30,1')
    ->name('api.public.tracking.captcha');
Route::post('/public/tracking/access', [BusquedaController::class, 'autorizarTrackingPublico'])
    ->middleware('throttle:30,1')
    ->name('api.public.tracking.access');
Route::post('/public/preregistros', [PreregistroController::class, 'publicStoreApi'])
    ->name('api.public.preregistros.store');

Route::post('/subscribe', [BusquedaController::class, 'subscribe']);
Route::post('/unsubscribe', [BusquedaController::class, 'unsubscribe']);
Route::post('/fuel-logs/scrape-from-qr', [FuelScrapeApiController::class, 'scrapeFromQr'])
    ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr', 'throttle:30,1']);
Route::get('/siop/eventos', [EventosSiopApiController::class, 'index'])
    ->middleware(['siop.api.token', 'throttle:20,1'])
    ->name('api.siop.eventos.index');

Route::prefix('siop')->middleware(['auth:sanctum', 'abilities:siop'])->group(function () {
    Route::get('/me', [SiopAuthApiController::class, 'me'])->name('api.siop.me');
    Route::post('/logout', [SiopAuthApiController::class, 'logout'])->name('api.siop.logout');
});

Route::middleware(['force.json', 'external.api.jwt', 'throttle:120,1'])->group(function () {
    Route::get('/chasqui/location/heartbeat', [ChasquiLocationApiController::class, 'index'])
        ->middleware('external.api.ability:chasqui:location:update')
        ->name('api.chasqui.location.index');

    Route::post('/integraciones/correos/enviar', [CorreoApiController::class, 'store'])
        ->middleware(['external.api.ability:correos:send', 'throttle:30,1'])
        ->name('api.integraciones.correos.store');

    Route::post('/integraciones/siop/login', [SiopAuthApiController::class, 'login'])
        ->middleware(['external.api.ability:siop:login', 'throttle:10,1'])
        ->name('api.integraciones.siop.login');
    Route::post('/integraciones/chasqui/login', [ChasquiAuthApiController::class, 'login'])
        ->middleware(['external.api.ability:chasqui:login', 'throttle:10,1'])
        ->name('api.integraciones.chasqui.login');
    Route::get('/integraciones/solicitudes-clientes', [ExternalClienteSolicitudApiController::class, 'globalIndex'])
        ->middleware('external.api.ability:solicitudes-clientes:read')
        ->name('api.integraciones.solicitudes-clientes.index');
    Route::post('/integraciones/solicitudes-clientes', [ExternalClienteSolicitudApiController::class, 'globalStore'])
        ->middleware('external.api.ability:solicitudes-clientes:create')
        ->name('api.integraciones.solicitudes-clientes.store');
    Route::post('/integraciones/clientes', [ClienteAuthApiController::class, 'register'])
        ->middleware('external.api.ability:clientes:create')
        ->name('api.integraciones.clientes.store');
    Route::patch('/integraciones/clientes/{cliente}', [ClienteAuthApiController::class, 'update'])
        ->middleware('external.api.ability:clientes:update')
        ->whereNumber('cliente')
        ->name('api.integraciones.clientes.update');
    Route::patch('/integraciones/clientes/{cliente}/password', [ClienteAuthApiController::class, 'updatePassword'])
        ->middleware('external.api.ability:clientes:password:update')
        ->whereNumber('cliente')
        ->name('api.integraciones.clientes.password.update');
    Route::post('/integraciones/clientes/google-login', [ClienteAuthApiController::class, 'googleLogin'])
        ->middleware('external.api.ability:clientes:google-login')
        ->name('api.integraciones.clientes.google-login');
    Route::post('/integraciones/clientes/login', [ClienteAuthApiController::class, 'login'])
        ->middleware('external.api.ability:clientes:login')
        ->name('api.integraciones.clientes.login');
    Route::get('/integraciones/clientes/{cliente}/solicitudes', [ExternalClienteSolicitudApiController::class, 'index'])
        ->middleware('external.api.ability:clientes:solicitudes:read')
        ->whereNumber('cliente')
        ->name('api.integraciones.clientes.solicitudes.index');
    Route::post('/integraciones/clientes/{cliente}/solicitudes', [ExternalClienteSolicitudApiController::class, 'store'])
        ->middleware('external.api.ability:clientes:solicitudes:create')
        ->whereNumber('cliente')
        ->name('api.integraciones.clientes.solicitudes.store');

    Route::post('/paquetes-contrato/recoger', [ContratoPickupApiController::class, 'store'])
        ->middleware('external.api.ability:paquetes-contrato:pickup')
        ->name('api.paquetes-contrato.recoger');

    Route::get('/indicadores/contratos/inventario', [IndicadorController::class, 'contratosInventarioApi'])
        ->middleware('external.api.ability:indicadores:contratos:inventario:read')
        ->name('api.indicadores.contratos.inventario');

    Route::get('/bitacoras', [VehicleLogApiController::class, 'externalIndex'])
        ->middleware('external.api.ability:bitacoras:read')
        ->name('api.bitacoras.index');
    Route::get('/bitacoras/conductores', [VehicleLogApiController::class, 'externalDrivers'])
        ->middleware('external.api.ability:bitacoras:create')
        ->name('api.bitacoras.drivers');
    Route::get('/bitacoras/vehiculos', [VehicleLogApiController::class, 'externalVehicles'])
        ->middleware('external.api.ability:bitacoras:create')
        ->name('api.bitacoras.vehicles');
    Route::post('/bitacoras', [VehicleLogApiController::class, 'externalStore'])
        ->middleware('external.api.ability:bitacoras:create')
        ->name('api.bitacoras.store');

    Route::post('/integraciones/facturas-transporte', [TransportInvoiceApiController::class, 'store'])
        ->middleware(['external.api.ability:facturas-transporte:create', 'throttle:30,1'])
        ->name('api.integraciones.facturas-transporte.store');

    Route::get('/gasolinas', [FuelLogApiController::class, 'externalIndex'])
        ->middleware('external.api.ability:gasolinas:read')
        ->name('api.gasolinas.index');
    Route::post('/gasolinas', [FuelLogApiController::class, 'externalStore'])
        ->middleware('external.api.ability:gasolinas:create')
        ->name('api.gasolinas.store');

    Route::get('/mantenimientos', [MaintenanceRequestApiController::class, 'externalIndex'])
        ->middleware('external.api.ability:mantenimientos:read')
        ->name('api.mantenimientos.index');
    Route::get('/mantenimientos/vehiculos', [MaintenanceRequestApiController::class, 'externalVehicles'])
        ->middleware('external.api.ability:mantenimientos:create')
        ->name('api.mantenimientos.vehicles');
    Route::get('/mantenimientos/conductores', [MaintenanceRequestApiController::class, 'externalDrivers'])
        ->middleware('external.api.ability:mantenimientos:create')
        ->name('api.mantenimientos.drivers');
    Route::get('/mantenimientos/tipos', [MaintenanceRequestApiController::class, 'externalTypes'])
        ->middleware('external.api.ability:mantenimientos:create')
        ->name('api.mantenimientos.types');
    Route::get('/mantenimientos/{maintenanceAppointment}/evidencia', [MaintenanceRequestApiController::class, 'externalEvidence'])
        ->middleware('external.api.ability:mantenimientos:read')
        ->whereNumber('maintenanceAppointment')
        ->name('api.mantenimientos.evidence');
    Route::get('/mantenimientos/{maintenanceAppointment}/formulario', [MaintenanceRequestApiController::class, 'externalForm'])
        ->middleware('external.api.ability:mantenimientos:read')
        ->whereNumber('maintenanceAppointment')
        ->name('api.mantenimientos.form');
    Route::post('/mantenimientos', [MaintenanceRequestApiController::class, 'externalStore'])
        ->middleware('external.api.ability:mantenimientos:create')
        ->name('api.mantenimientos.store');

    Route::get('/paquetes-contactos', [PaqueteContactoApiController::class, 'index'])
        ->name('api.paquetes-contactos.index');
    Route::get('/paquetes-contactos/{tipo}', [PaqueteContactoApiController::class, 'index'])
        ->where('tipo', 'certi|contrato|ems|ordinario|solicitud')
        ->name('api.paquetes-contactos.tipo');
    Route::get('/paquetes-eventos', [PaqueteContactoApiController::class, 'index'])
        ->middleware('external.api.ability:paquetes-eventos:read')
        ->name('api.paquetes-eventos.index');

    Route::get('/direcciones-destino', [DireccionDestinoApiController::class, 'index'])
        ->middleware('external.api.ability:direcciones-destino:read')
        ->name('api.direcciones-destino.index');
    Route::get('/direcciones-destino/todos', [DireccionDestinoApiController::class, 'todos'])
        ->middleware('external.api.ability:direcciones-destino:read')
        ->name('api.direcciones-destino.todos');
    Route::get('/direcciones-destino/todo', [DireccionDestinoApiController::class, 'todo'])
        ->middleware('external.api.ability:direcciones-destino:read')
        ->name('api.direcciones-destino.todo');
    Route::get('/direcciones-destino/cantidad', [DireccionDestinoApiController::class, 'cantidad'])
        ->middleware('external.api.ability:direcciones-destino:read')
        ->name('api.direcciones-destino.cantidad');

    Route::get('/tarifarios/ems-nacional', [TarifarioApiController::class, 'emsNacional'])
        ->middleware('external.api.ability:tarifario:ems-nacional:read')
        ->name('api.tarifarios.ems-nacional');
    Route::get('/tarifarios/delivery-express', [TarifarioApiController::class, 'deliveryExpress'])
        ->middleware('external.api.ability:tarifario:delivery-express:read')
        ->name('api.tarifarios.delivery-express');

    Route::get('/direcciones-destino/{tipo}/{id}', [DireccionDestinoApiController::class, 'show'])
        ->middleware('external.api.ability:direcciones-destino:read')
        ->whereNumber('id')
        ->name('api.direcciones-destino.show');
    Route::match(['put', 'patch', 'post'], '/direcciones-destino/{tipo}/{id}', [DireccionDestinoApiController::class, 'update'])
        ->middleware('external.api.ability:direcciones-destino:update')
        ->whereNumber('id')
        ->name('api.direcciones-destino.update');
});

Route::prefix('chasqui')->middleware([
    'force.json',
    'external.api.jwt',
    'auth:sanctum',
    ChasquiCartero::abilityMiddleware(),
    'chasqui.cartero',
    'throttle:120,1',
])->group(function () {
    Route::get('/paquetes-asignados', [CarterosController::class, 'chasquiAssignedData'])
        ->middleware('external.api.ability:chasqui:paquetes:read')
        ->name('api.chasqui.paquetes-asignados');
    Route::post('/paquetes/asignar', [CarterosController::class, 'assignChasqui'])
        ->middleware('external.api.ability:chasqui:paquetes:assign')
        ->name('api.chasqui.paquetes.asignar');
    Route::post('/paquetes/entregar', [CarterosController::class, 'deliverChasquiPackage'])
        ->middleware('external.api.ability:chasqui:paquetes:deliver')
        ->name('api.chasqui.paquetes.entregar');
    Route::get('/notificaciones/pendientes', [CarterosController::class, 'chasquiPendingNotification'])
        ->middleware('external.api.ability:chasqui:notificaciones:read')
        ->name('api.chasqui.notificaciones.pendientes');
    Route::post('/location/heartbeat', [ChasquiLocationApiController::class, 'heartbeat'])
        ->middleware('external.api.ability:chasqui:location:update')
        ->name('api.chasqui.location.heartbeat');
});

Route::middleware('web')->group(function () {
    Route::post('/mobile/login', [AuthTokenController::class, 'login'])
        ->middleware(['external.api.jwt', 'external.api.any_ability:packgo:mobile-auth,packgo:alerts-support-sync,packgo:fuel-qr,packgo:bitacora-route']);
    Route::post('/maintenance-requests', [MaintenanceRequestApiController::class, 'store']);
    Route::get('/maintenance-requests', [MaintenanceRequestApiController::class, 'index']);
    Route::post('/fuel-logs', [FuelLogApiController::class, 'store'])
        ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);
    Route::post('/qr/decode-from-image', [QrDecoderApiController::class, 'decodeFromImage'])
        ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);
    Route::put('/siat/consulta-factura', [MobileUtilityController::class, 'siatConsultaFactura'])
        ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);

    Route::middleware(['auth:web', 'single.mobile.session'])->group(function () {
        Route::get('/mobile/me', [AuthTokenController::class, 'me'])
            ->middleware(['external.api.jwt', 'external.api.any_ability:packgo:mobile-auth,packgo:alerts-support-sync,packgo:fuel-qr,packgo:bitacora-route']);
        Route::get('/mobile/bootstrap', [AuthTokenController::class, 'bootstrap'])
            ->middleware(['external.api.jwt', 'external.api.any_ability:packgo:mobile-auth,packgo:alerts-support-sync,packgo:fuel-qr,packgo:bitacora-route']);
        Route::post('/mobile/logout', [AuthTokenController::class, 'logout'])
            ->middleware(['external.api.jwt', 'external.api.any_ability:packgo:mobile-auth,packgo:alerts-support-sync,packgo:fuel-qr,packgo:bitacora-route']);
        Route::get('/mobile/chasqui/paquetes/buscar', [CarterosController::class, 'chasquiSearchPackage']);
        Route::get('/mobile/chasqui/paquetes-asignados', [CarterosController::class, 'chasquiAssignedData']);
        Route::post('/mobile/chasqui/paquetes/asignar', [CarterosController::class, 'assignChasqui']);
        Route::post('/mobile/chasqui/paquetes/entregar', [CarterosController::class, 'deliverChasquiPackage']);
        Route::get('/mobile/chasqui/notificaciones/pendientes', [CarterosController::class, 'chasquiPendingNotification']);
        Route::post('/mobile/paquetes-contrato/recoger', [ContratoPickupApiController::class, 'storeMobile']);
        Route::post('/mobile/maintenance-requests', [MaintenanceRequestApiController::class, 'storeMobile'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:alerts-support-sync']);
        Route::get('/mobile/maintenance-requests', [MaintenanceRequestApiController::class, 'indexMobile'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:alerts-support-sync']);
        Route::post('/mobile/snapshot', [MobileSnapshotController::class, 'store']);
        Route::patch('/alerts/{alert}/read', [AlertReadApiController::class, 'markRead']);

        Route::get('/fuel-logs', [FuelLogApiController::class, 'index'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);
        Route::get('/fuel-logs/{fuelLog}', [FuelLogApiController::class, 'show'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);
        Route::get('/fuel-logs/by-vehicle/{vehicle}', [FuelLogApiController::class, 'byVehicle'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:fuel-qr']);
        Route::get('/vehicle-logs', [VehicleLogApiController::class, 'index'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/vehicle-logs', [VehicleLogApiController::class, 'store'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/vehicle-logs/point-to-point', [VehicleLogApiController::class, 'pointToPoint'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/vehicle-logs/stage-event', [VehicleLogApiController::class, 'storeStageEvent'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/vehicle-logs/reassignment/qr', [VehicleLogApiController::class, 'createReassignmentQr'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/vehicle-logs/reassignment/accept', [VehicleLogApiController::class, 'acceptReassignment'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::get('/vehicle-logs/{vehicleLog}', [VehicleLogApiController::class, 'show'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);

        Route::post('/emergency-alerts', [MobileUtilityController::class, 'emergencyAlert']);
        Route::get('/activity-logs', [MobileUtilityController::class, 'activityIndex'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/activity-logs', [MobileUtilityController::class, 'activityStore'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/mobile/location/heartbeat', [MobileUtilityController::class, 'locationHeartbeat'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/mobile/operational-incident', [MobileUtilityController::class, 'reportOperationalIncident']);
        Route::post('/mobile/bitacora/load', [MobileUtilityController::class, 'bitacoraLoad'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::get('/mobile/bitacora/session-health', [MobileUtilityController::class, 'sessionHealth'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/mobile/bitacora/investigation-ticket/confirm', [MobileUtilityController::class, 'confirmInvestigationTicket'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:bitacora-route']);
        Route::post('/mobile/db-snapshot/chunk', [MobileDbSnapshotController::class, 'chunk']);
        Route::post('/mobile/db-snapshot/finish', [MobileDbSnapshotController::class, 'finish']);

        Route::get('/mobile/resources', [MobileCrudApiController::class, 'resources']);
        Route::get('/drivers', [MobileCrudApiController::class, 'index'])->defaults('resource', 'drivers');
        Route::get('/mobile/maintenance_alerts', [MobileCrudApiController::class, 'index'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:alerts-support-sync'])
            ->defaults('resource', 'maintenance_alerts');
        Route::get('/mobile/maintenance_types', [MobileCrudApiController::class, 'index'])
            ->middleware(['external.api.jwt', 'external.api.ability:packgo:alerts-support-sync'])
            ->defaults('resource', 'maintenance_types');
        Route::get('/mobile/{resource}', [MobileCrudApiController::class, 'index']);
        Route::post('/mobile/{resource}', [MobileCrudApiController::class, 'store']);
        Route::get('/mobile/{resource}/{id}', [MobileCrudApiController::class, 'show'])
            ->whereNumber('id');
        Route::put('/mobile/{resource}/{id}', [MobileCrudApiController::class, 'update'])
            ->whereNumber('id');
        Route::patch('/mobile/{resource}/{id}', [MobileCrudApiController::class, 'update'])
            ->whereNumber('id');
        Route::delete('/mobile/{resource}/{id}', [MobileCrudApiController::class, 'destroy'])
            ->whereNumber('id');
    });
});
