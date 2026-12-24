<?php

use App\Http\Controllers\AclController;
use App\Http\Controllers\AlertaEmpresaController;
use App\Http\Controllers\AppConfigController;
use App\Http\Controllers\AreaContratosController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\BastionController;
use App\Http\Controllers\BastionReportController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\BusquedaController;
use App\Http\Controllers\CarterosController;
use App\Http\Controllers\CatastroController;
use App\Http\Controllers\ClientManagementController;
use App\Http\Controllers\ClientRoleController;
use App\Http\Controllers\CnGenerationController;
use App\Http\Controllers\CodigoEmpresaController;
use App\Http\Controllers\ConceptoFacturacionController;
use App\Http\Controllers\ConciliacionEmpresaController;
use App\Http\Controllers\ContractExpirationEmailController;
use App\Http\Controllers\CarteroPendingEmailController;
use App\Http\Controllers\PendingBitacoraEmailController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryImageController;
use App\Http\Controllers\DeliveryExpressControlController;
use App\Http\Controllers\DespachoController;
use App\Http\Controllers\DestinoController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EmpresaSolicitudLlenadoController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\EventosAuditoriaController;
use App\Http\Controllers\EventosAdministradorController;
use App\Http\Controllers\EventosIpsController;
use App\Http\Controllers\ExternalApiTokenController;
use App\Http\Controllers\FacturacionCartController;
use App\Http\Controllers\FacturacionQrMonitorController;
use App\Http\Controllers\FacturaFirmaPdfController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\IngresosVentanillasController;
use App\Http\Controllers\IpsReceptacleIncidentController;
use App\Http\Controllers\KardexManualDeliveryTicketController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IndicadorController;
use App\Http\Controllers\MalencaminadoController;
use App\Http\Controllers\MarbeteController;
use App\Http\Controllers\MisVentasController;
use App\Http\Controllers\OrigenController;
use App\Http\Controllers\PaquetesCertiController;
use App\Http\Controllers\PaquetesEmsBoletaController;
use App\Http\Controllers\PaquetesEmsController;
use App\Http\Controllers\PaquetesIpsController;
use App\Http\Controllers\PostalShopperController;
use App\Http\Controllers\PaquetesOrdiController;
use App\Http\Controllers\PackageControlController;
use App\Http\Controllers\PaqueteriaFlowController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PersonalIpsController;
use App\Http\Controllers\PesoController;
use App\Http\Controllers\PlantillaController;
use App\Http\Controllers\PreregistroController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QzSecurityController;
use App\Http\Controllers\RecojoController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\PendingDeliveryReportController;
use App\Http\Controllers\RegionalOperationsReportController;
use App\Http\Controllers\RegistroApiController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleHasPermissionController;
use App\Http\Controllers\SacaController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\ServicioExtraController;
use App\Http\Controllers\SucursalController;
use App\Http\Controllers\TarifaContratoController;
use App\Http\Controllers\TarifarioController;
use App\Http\Controllers\TarifarioPadreController;
use App\Http\Controllers\TarifarioTiktokerController;
use App\Http\Controllers\TodosPaquetesController;
use App\Http\Controllers\TrackingLocalEventRuleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImpersonationController;
use App\Http\Controllers\UserIpsLinkController;
use App\Http\Controllers\UserLoginLogController;
use App\Http\Controllers\VentanillaController;
use App\Http\Controllers\WindowLoadMetricsController;
use App\Http\Controllers\Web\DriverMemorandumController;
use App\Http\Controllers\Web\FuelInvoiceFileController;
use App\Http\Controllers\Web\FuelLogController;
use App\Http\Controllers\Web\MaintenanceApprovedAppointmentReportController;
use App\Http\Controllers\Web\MaintenanceDocumentReportController;
use App\Http\Controllers\Web\MaintenanceFileController;
use App\Http\Controllers\Web\MaintenanceIncentiveReportController;
use App\Http\Controllers\Web\MaintenanceRequestFormController;
use App\Http\Controllers\Web\MapController;
use App\Http\Controllers\Web\QrDecoderController;
use App\Http\Controllers\Web\VehicleAssignmentReportController;
use App\Http\Controllers\Web\VehicleLogMapController;
use App\Http\Controllers\Web\VehicleLogMapPageController;
use App\Http\Controllers\Web\VehicleLogOdometerController;
use App\Http\Controllers\Web\VehicleLogStagePhotoController;
use App\Http\Controllers\Web\VehicleMaintenanceReportController;
use App\Http\Controllers\Web\WorkshopActaReportController;
use App\Http\Controllers\Web\WorkshopLocationReportController;
use App\Http\Controllers\ZonaPaqueteController;
use App\Http\Middleware\RequireCatastroAccess;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [BusquedaController::class, 'landing'])->name('welcome');

Route::redirect('/rastreo-demo', '/trackingbo', 301);
Route::get('/trackingbo', [BusquedaController::class, 'mostrarTracking'])->name('tracking.demo');
Route::get('/trackingbo/resultado', [BusquedaController::class, 'mostrarTrackingFirmado'])
    ->name('tracking.demo.signed');

Route::match(['GET', 'POST'], '/api/busqueda/ems-eventos', [BusquedaController::class, 'consultarEventosTracking'])
    ->name('api.busqueda.ems-eventos');
Route::get('/api/busqueda/captcha', [BusquedaController::class, 'captchaTracking'])
    ->name('api.busqueda.captcha');
Route::get('/maintenance-request-form/download', [MaintenanceRequestFormController::class, 'download'])
    ->name('maintenance-request-form.download');
Route::get('/area-contratos/imagen-entrega/{contrato}/descargar', [AreaContratosController::class, 'downloadImagenEntrega'])
    ->name('area-contratos.imagen-entrega.download');
Route::get('/imagenes-entrega/paquete/{type}/{id}/{kind?}', [DeliveryImageController::class, 'package'])
    ->middleware(['auth', 'internal.only'])
    ->where('kind', 'entrega|devolucion')
    ->name('delivery-images.package');
Route::get('/imagenes-entrega/paquete/{type}/{id}/{kind?}/descargar', [DeliveryImageController::class, 'downloadPackage'])
    ->middleware(['auth', 'internal.only'])
    ->where('kind', 'entrega|devolucion')
    ->name('delivery-images.package.download');
Route::get('/publico/imagenes-entrega/paquete/{type}/{id}/{kind?}/descargar', [DeliveryImageController::class, 'downloadPackage'])
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->where('kind', 'entrega|devolucion')
    ->name('delivery-images.package.public-download');
Route::get('/facturacion/monitor/display/{monitor}', [FacturacionQrMonitorController::class, 'display'])
    ->middleware('signed:relative')
    ->name('facturacion.monitor.display');
Route::get('/imagenes-entrega/evento/{source}/{codigo}/{kind?}', [DeliveryImageController::class, 'event'])
    ->middleware(['auth', 'internal.only'])
    ->where('kind', 'entrega|devolucion')
    ->name('delivery-images.event');
Route::get('/imagenes-entrega/evento/{source}/{codigo}/{kind?}/descargar', [DeliveryImageController::class, 'downloadEvent'])
    ->middleware(['auth', 'internal.only'])
    ->where('kind', 'entrega|devolucion')
    ->name('delivery-images.event.download');

Route::get('/api/public/zona-paquete', [ZonaPaqueteController::class, 'buscar'])
    ->name('api.public.zona-paquete');
Route::get('/hacer-envio-desde-casa', [PreregistroController::class, 'publicCreate'])->name('preregistros.public.create');
Route::post('/hacer-envio-desde-casa', [PreregistroController::class, 'publicStore'])->name('preregistros.public.store');
Route::get('/hacer-envio-desde-casa/{preregistro}/ticket', [PreregistroController::class, 'ticket'])->name('preregistros.public.ticket');
Route::get('/vgc', [RecojoController::class, 'verificarGuia'])
    ->name('paquetes-contrato.verificar-guia');
Route::get('/vgc/pdf', [RecojoController::class, 'verificarGuiaPdf'])
    ->name('paquetes-contrato.verificar-guia.pdf');
Route::get('/vge', [PaquetesEmsBoletaController::class, 'verify'])
    ->name('paquetes-ems.verificar-guia');
Route::get('/vge/pdf', [PaquetesEmsBoletaController::class, 'verifyPdf'])
    ->name('paquetes-ems.verificar-guia.pdf');
Route::middleware(['auth', 'internal.only'])->get('/acl/livewire-actions', [AclController::class, 'livewireActions'])
    ->name('acl.livewire-actions');
Route::post('/window-load-metrics', [WindowLoadMetricsController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('window-load-metrics.store');
Route::middleware(['auth', 'internal.only'])->group(function () {
    Route::get('/facturacion/shortcut', [FacturacionCartController::class, 'shortcut'])->name('facturacion.shortcut');
    Route::get('/qz/certificate', [QzSecurityController::class, 'qzCertificate'])->name('qz.certificate');
    Route::post('/qz/sign', [QzSecurityController::class, 'qzSign'])->name('qz.sign');
    Route::put('/facturacion/cart/billing', [FacturacionCartController::class, 'updateBillingData'])->name('facturacion.cart.billing.update');
    Route::put('/facturacion/cart/items/{itemId}', [FacturacionCartController::class, 'updateItem'])->name('facturacion.cart.items.update');
    Route::post('/facturacion/cart/items/{itemId}/explode', [FacturacionCartController::class, 'explodeItem'])->name('facturacion.cart.items.explode');
    Route::post('/facturacion/cart/items/{itemId}/customize-grouped', [FacturacionCartController::class, 'customizeGroupedItem'])->name('facturacion.cart.items.customize-grouped');
    Route::post('/facturacion/cart/caja/abrir', [FacturacionCartController::class, 'abrirCaja'])->name('facturacion.cart.caja.abrir');
    Route::post('/facturacion/cart/caja/cerrar', [FacturacionCartController::class, 'cerrarCaja'])->name('facturacion.cart.caja.cerrar');
    Route::get('/facturacion/monitor/signed-url', [FacturacionQrMonitorController::class, 'signedUrl'])->name('facturacion.monitor.signed-url');
    Route::post('/facturacion/cart/ver-qr', [FacturacionCartController::class, 'verQr'])->name('facturacion.cart.ver-qr');
    Route::post('/facturacion/cart/consultar', [FacturacionCartController::class, 'consultar'])->name('facturacion.cart.consultar');
    Route::post('/facturacion/cart/emitir', [FacturacionCartController::class, 'emitir'])->name('facturacion.cart.emitir');
    Route::get('/facturacion/factura-con-firma', FacturaFirmaPdfController::class)->middleware('signed')->name('facturacion.factura-con-firma');
    Route::get('/facturacion/clientes-frecuentes/search', [FacturacionCartController::class, 'searchFrequentClients'])->name('facturacion.frequent-clients.search');
    Route::post('/facturacion/cart/scan-add', [FacturacionCartController::class, 'scanAdd'])->name('facturacion.cart.scan-add');
    Route::post('/facturacion/cart/conceptos', [FacturacionCartController::class, 'addConcepto'])->name('facturacion.cart.conceptos.store');
    Route::post('/facturacion/cart/clear', [FacturacionCartController::class, 'clear'])->name('facturacion.cart.clear');
    Route::delete('/facturacion/cart/items/{itemId}', [FacturacionCartController::class, 'removeItem'])->name('facturacion.cart.items.destroy');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard');
Route::prefix('administrador/catastro')->name('catastro.')->middleware(['auth', 'internal.only'])->group(function () {
    Route::middleware(RequireCatastroAccess::class)->group(function () {
        Route::get('/', [CatastroController::class, 'index'])->name('index');
        Route::post('/desbloquear', [CatastroController::class, 'unlock'])->middleware('throttle:5,1')->name('unlock');
        Route::post('/bloquear', [CatastroController::class, 'lock'])->name('lock');
    });

    Route::middleware(RequireCatastroAccess::class.':unlocked')->group(function () {
        Route::get('/registros', [CatastroController::class, 'registros'])->name('registros');
        Route::post('/zonas', [CatastroController::class, 'guardarZona'])->name('zonas.store');
        Route::put('/zonas/{id}', [CatastroController::class, 'guardarZona'])->whereNumber('id')->name('zonas.update');
        Route::post('/terrenos', [CatastroController::class, 'guardarTerreno'])->name('terrenos.store');
        Route::put('/terrenos/{id}', [CatastroController::class, 'guardarTerreno'])->whereNumber('id')->name('terrenos.update');
    });
});
Route::get('/dashboard/volumen-datos', [DashboardController::class, 'chartVolumeData'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.chart-volume-data');
Route::get('/dashboard/alert-department-details', [DashboardController::class, 'departmentAlertDetails'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.alerts.department-details');
Route::get('/dashboard/ranking-department-details', [DashboardController::class, 'rankingDepartmentDetails'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.ranking-department-details');
Route::get('/inicio', [DashboardController::class, 'welcome'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('home.welcome');
Route::get('/dashboard/export/excel', [DashboardController::class, 'exportExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.export.excel');
Route::get('/dashboard/export/pdf', [DashboardController::class, 'exportPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.export.pdf');
Route::get('/dir-operaciones/flujo-paqueteria', [PaqueteriaFlowController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.flujo-paqueteria');
Route::get('/dir-operaciones/flujo-paqueteria/export/excel', [PaqueteriaFlowController::class, 'exportExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.flujo-paqueteria.excel');
Route::get('/dir-operaciones/flujo-paqueteria/export/pdf', [PaqueteriaFlowController::class, 'exportPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.flujo-paqueteria.pdf');
Route::get('/dir-operaciones/envios-oficiales', [ReportesController::class, 'enviosOficiales'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.envios-oficiales');
Route::get('/dir-operaciones/generacion-cn', [CnGenerationController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.generacion-cn');
Route::post('/dir-operaciones/generacion-cn/pdf', [CnGenerationController::class, 'pdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.generacion-cn.pdf');
Route::get('/dir-operaciones/marbetes', [MarbeteController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.marbetes');
Route::post('/dir-operaciones/marbetes/pdf', [MarbeteController::class, 'pdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.marbetes.pdf');
Route::get('/dir-comercial/rendimiento-servicios', [ReportesController::class, 'commercialPerformance'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.comercial.rendimiento-servicios');
Route::get('/dir-comercial/rendimiento-servicios/export/excel', [ReportesController::class, 'exportCommercialPerformanceExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.comercial.rendimiento-servicios.excel');
Route::get('/dir-comercial/rendimiento-servicios/export/pdf', [ReportesController::class, 'exportCommercialPerformancePdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.comercial.rendimiento-servicios.pdf');
Route::get('/dir-financiera/flujo-cajero', [FinancialReportController::class, 'cashierFlow'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.flujo-cajero');
Route::get('/dashboard/flujo-cajero-importes', [FinancialReportController::class, 'cashierFlowDashboardAmounts'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.flujo-cajero.dashboard-amounts');
Route::post('/dir-financiera/flujo-cajero/movimiento/cobro-realizado', [FinancialReportController::class, 'markCashierFlowMovementCollected'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.flujo-cajero.movimiento.cobro-realizado');
Route::post('/dir-financiera/flujo-cajero/movimiento/devolver-por-cobrar', [FinancialReportController::class, 'returnCashierFlowMovementToPending'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.flujo-cajero.movimiento.devolver-por-cobrar');
Route::get('/dir-financiera/flujo-cajero/reporte-ejecutivo.pdf', [FinancialReportController::class, 'cashierFlowReport'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.flujo-cajero.pdf');
Route::get('/dir-financiera/ingresos-ventanillas', [IngresosVentanillasController::class, 'cashierFlow'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas');
Route::get('/dashboard/ingresos-ventanillas-importes', [IngresosVentanillasController::class, 'cashierFlowDashboardAmounts'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.dashboard-amounts');
Route::post('/dir-financiera/ingresos-ventanillas/movimiento/cobro-realizado', [IngresosVentanillasController::class, 'markCashierFlowMovementCollected'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.movimiento.cobro-realizado');
Route::post('/dir-financiera/ingresos-ventanillas/movimientos/cobro-realizado', [IngresosVentanillasController::class, 'markCashierFlowMovementsCollected'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.movimientos.cobro-realizado');
Route::post('/dir-financiera/ingresos-ventanillas/movimiento/devolver-por-cobrar', [IngresosVentanillasController::class, 'returnCashierFlowMovementToPending'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.movimiento.devolver-por-cobrar');
Route::get('/dir-financiera/ingresos-ventanillas/reporte-ejecutivo.pdf', [IngresosVentanillasController::class, 'cashierFlowReport'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.pdf');
Route::get('/dir-financiera/ingresos-ventanillas/detalle', [IngresosVentanillasController::class, 'serviceDetail'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ingresos-ventanillas.detalle');
Route::get('/conciliacion/facturado', [FinancialReportController::class, 'invoicedContracts'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.conciliacion.facturado');
Route::get('/conciliacion/empresas-paquetes', [AreaContratosController::class, 'empresasPaquetes'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.conciliacion.empresas-paquetes');
Route::prefix('conciliacion/conciliaciones')
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.conciliacion.conciliaciones')
    ->controller(ConciliacionEmpresaController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('');
        Route::post('/empresa/{empresa}/documento', 'subirDocumento')->name('.documento');
        Route::post('/{conciliacion}/conciliado', 'marcarConciliado')->name('.conciliado');
        Route::post('/por-cobrar', 'asociarPorCobrar')->name('.por-cobrar');
        Route::get('/facturas-disponibles', 'facturasDisponibles')->name('.facturas-disponibles');
        Route::get('/factura/{conciliacion}/pdf', 'descargarFacturaPdf')->name('.factura-pdf');
        Route::get('/{conciliacion}/nota-cobranza', 'descargarNotaCobranza')->name('.nota-cobranza');
        Route::post('/{conciliacion}/pago-recibido', 'marcarPagoRecibido')->name('.pago-recibido');
        Route::get('/{conciliacion}/comprobante-pago', 'descargarComprobantePago')->name('.comprobante-pago');
        Route::post('/{conciliacion}/confirmacion-pago', 'confirmarPago')->name('.confirmacion-pago');
        Route::get('/documento/{conciliacion}', 'descargarDocumento')->name('.descargar');
    });
Route::get('/dir-financiera/ventas-servicios/detalle', [FinancialReportController::class, 'serviceDetail'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('dashboard.financiera.ventas-servicios.detalle');
Route::get('/entregas', [DashboardController::class, 'entregas'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('entregas.index');
Route::get('/entregas/export/excel', [DashboardController::class, 'exportEntregasExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('entregas.export.excel');
Route::get('/entregas/export/pdf', [DashboardController::class, 'exportEntregasPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('entregas.export.pdf');
Route::get('/reportes/movimiento-toda-la-vida', [ReportesController::class, 'lifetimeMovements'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('reportes.lifetime-movements');
Route::prefix('reportes/operacion-regional')->name('reportes.operacion-regional')
    ->middleware(['auth', 'internal.only', 'verified'])
    ->controller(RegionalOperationsReportController::class)
    ->group(function (): void {
        Route::get('/', 'index')->middleware('route.permission');
        Route::get('/excel', 'excel')->name('.excel')
            ->middleware(['can:reportes.operacion-regional', 'can:feature.reportes.operacion-regional.export-excel']);
        Route::get('/pdf', 'pdf')->name('.pdf')
            ->middleware(['can:reportes.operacion-regional', 'can:feature.reportes.operacion-regional.export-pdf']);
    });
Route::prefix('reportes/pendientes-entrega')->name('reportes.pendientes-entrega')
    ->middleware(['auth', 'internal.only', 'verified', 'can:reportes.pendientes-entrega'])
    ->controller(PendingDeliveryReportController::class)
    ->group(function (): void {
        Route::get('/', 'index');
        Route::get('/excel', 'excel')->name('.excel')->middleware('can:feature.reportes.pendientes-entrega.export-excel');
        Route::get('/pdf', 'pdf')->name('.pdf')->middleware('can:feature.reportes.pendientes-entrega.export-pdf');
    });
Route::get('/performance', [PerformanceController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('performance.index');
Route::get('/performance/export/excel', [PerformanceController::class, 'exportExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('performance.export.excel');
Route::get('/performance/export/pdf', [PerformanceController::class, 'exportPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('performance.export.pdf');
Route::get('/mis-ventas', [MisVentasController::class, 'index'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('mis-ventas.index');
Route::get('/mis-ventas/export/pdf', [MisVentasController::class, 'exportPdf'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('mis-ventas.export.pdf');
Route::get('/mis-ventas/kardex', [MisVentasController::class, 'kardex'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex');
Route::get('/mis-ventas/kardex/export/pdf', [MisVentasController::class, 'exportKardexPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex.export.pdf');
Route::get('/mis-ventas/kardex/export/excel', [MisVentasController::class, 'exportKardexExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex.export.excel');
Route::get('/mis-ventas/kardex-regional', [MisVentasController::class, 'kardexRegional'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex-regional');
Route::get('/mis-ventas/kardex-regional/export/pdf', [MisVentasController::class, 'exportKardexRegionalPdf'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex-regional.export.pdf');
Route::get('/mis-ventas/kardex-regional/export/excel', [MisVentasController::class, 'exportKardexRegionalExcel'])
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex-regional.export.excel');
Route::post('/mis-ventas/kardex/ticket-entrega-manual', KardexManualDeliveryTicketController::class)
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex.ticket-manual');
Route::post('/mis-ventas/kardex-regional/ticket-entrega-manual', KardexManualDeliveryTicketController::class)
    ->middleware(['auth', 'internal.only', 'verified', 'route.permission'])
    ->name('mis-ventas.kardex-regional.ticket-manual');
Route::get('/ventas-sucursal', [MisVentasController::class, 'branchIndex'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('ventas-sucursal.index');
Route::get('/ventas-sucursal/export/pdf', [MisVentasController::class, 'branchExportPdf'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('ventas-sucursal.export.pdf');
Route::get('/mis-ventas/{cart}/detail', [MisVentasController::class, 'detail'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('mis-ventas.detail');
Route::get('/mis-ventas/{cart}/ticket', [MisVentasController::class, 'ticket'])
    ->middleware(['auth', 'internal.only', 'verified'])
    ->name('mis-ventas.ticket');
Route::middleware(['auth', 'internal.only', 'verified'])->group(function () {
    Route::get('/paquetes-contrato/envios-frecuentes', [RecojoController::class, 'buscarEnviosFrecuentes'])
        ->name('paquetes-contrato.envios-frecuentes.search');
    Route::post('/paquetes-contrato/envios-frecuentes', [RecojoController::class, 'guardarEnvioFrecuente'])
        ->name('paquetes-contrato.envios-frecuentes.store');
    Route::post('/empresa/solicitud-llenado/responder', [EmpresaSolicitudLlenadoController::class, 'respond'])
        ->name('empresa.solicitud-llenado.responder');
    Route::get('/alertas-empresa/{alertaEmpresa}/portada', [AlertaEmpresaController::class, 'portada'])
        ->name('alertas-empresa.portada');
    Route::get('/alertas-empresa/{alertaEmpresa}/pdf', [AlertaEmpresaController::class, 'pdf'])
        ->name('alertas-empresa.pdf');
    Route::get('/alertas-empresa/{alertaEmpresa}/reporte-vistas', [AlertaEmpresaController::class, 'reporteVistas'])
        ->name('alertas-empresa.reporte-vistas');
    Route::post('/alertas-empresa/{alertaEmpresa}/vista', [AlertaEmpresaController::class, 'markAsRead'])
        ->name('alertas-empresa.read');
});

Route::middleware(['auth', 'internal.only', 'route.permission'])->group(function () {
    Route::get('/sistemas/solicitar-cambios', [\App\Http\Controllers\SolicitudCambioController::class, 'index'])->name('solicitudes-cambio.index');
    Route::post('/sistemas/solicitar-cambios', [\App\Http\Controllers\SolicitudCambioController::class, 'store'])->name('solicitudes-cambio.store');
    Route::get('/sistemas/solicitar-cambios/{solicitud}', [\App\Http\Controllers\SolicitudCambioController::class, 'show'])->name('solicitudes-cambio.show');
    Route::prefix('sistemas/metricas-uso')
        ->name('sistemas.metricas-uso.')
        ->middleware('can:feature.solicitudes-cambio.manage')
        ->group(function () {
            Route::get('', [\App\Http\Controllers\SystemUsageMetricsController::class, 'index'])->name('index');
            Route::get('/exportar/pdf', [\App\Http\Controllers\SystemUsageMetricsController::class, 'exportPdf'])->name('pdf');
            Route::get('/exportar/excel', [\App\Http\Controllers\SystemUsageMetricsController::class, 'exportExcel'])->name('excel');
            Route::get('/exportar/powerpoint', [\App\Http\Controllers\SystemUsageMetricsController::class, 'exportPowerPoint'])->name('powerpoint');
        });
    Route::get('/administrador/servicios-adicionales', [\App\Http\Controllers\ServicioAdicionalController::class, 'index'])
        ->name('servicios-adicionales.index');
    Route::patch('/administrador/servicios-adicionales/{empresa}', [\App\Http\Controllers\ServicioAdicionalController::class, 'update'])
        ->name('servicios-adicionales.update');
    Route::middleware('can:admin-only-menu')->group(function () {
        Route::get('/administrador/disenos', [DesignController::class, 'index'])
            ->name('admin.designs.index');
        Route::put('/administrador/disenos', [DesignController::class, 'update'])
            ->name('admin.designs.update');
        Route::get('/administrador/habilitaciones', [\App\Http\Controllers\ServiceAvailabilityController::class, 'index'])
            ->name('admin.service-availability.index');
        Route::patch('/administrador/habilitaciones', [\App\Http\Controllers\ServiceAvailabilityController::class, 'update'])
            ->name('admin.service-availability.update');
        Route::get('/administrador/cargado-ventanas', [WindowLoadMetricsController::class, 'index'])
            ->name('admin.window-load-metrics.index');
        Route::get('/administrador/eventos', [EventosAdministradorController::class, 'index'])
            ->name('eventos-administrador.index');
        Route::get('/administrador/registros-apis', [RegistroApiController::class, 'index'])
            ->name('registros-apis.index');
        Route::get('/administrador/registros-apis/crear', [RegistroApiController::class, 'create'])
            ->name('registros-apis.create');
        Route::post('/administrador/registros-apis', [RegistroApiController::class, 'store'])
            ->name('registros-apis.store');
        Route::get('/administrador/registros-apis/{registroApi}/editar', [RegistroApiController::class, 'edit'])
            ->name('registros-apis.edit');
        Route::put('/administrador/registros-apis/{registroApi}', [RegistroApiController::class, 'update'])
            ->name('registros-apis.update');
        Route::delete('/administrador/registros-apis/{registroApi}', [RegistroApiController::class, 'destroy'])
            ->name('registros-apis.destroy');
        Route::get('/administrador/correo-electronico', [ContractExpirationEmailController::class, 'index'])
            ->name('contract-expiration-email.index');
        Route::put('/administrador/correo-electronico', [ContractExpirationEmailController::class, 'update'])
            ->name('contract-expiration-email.update');
        Route::post('/administrador/correo-electronico/destinatarios', [ContractExpirationEmailController::class, 'addRecipient'])
            ->name('contract-expiration-email.recipients.store');
        Route::delete('/administrador/correo-electronico/destinatarios', [ContractExpirationEmailController::class, 'removeRecipient'])
            ->name('contract-expiration-email.recipients.destroy');
        Route::post('/administrador/correo-electronico/enviar', [ContractExpirationEmailController::class, 'send'])
            ->name('contract-expiration-email.send');
        Route::patch('/administrador/correo-electronico/envio-automatico', [ContractExpirationEmailController::class, 'updateAutomaticSending'])
            ->name('contract-expiration-email.automatic-sending.update');
        Route::post('/administrador/correo-electronico/cierre-diario/enviar', [ContractExpirationEmailController::class, 'sendDailyClosing'])
            ->name('contract-expiration-email.daily-closing.send');
        Route::post('/administrador/correo-electronico/cierre-diario/destinatarios', [ContractExpirationEmailController::class, 'addDailyClosingRecipient'])
            ->name('contract-expiration-email.daily-closing.recipients.store');
        Route::delete('/administrador/correo-electronico/cierre-diario/destinatarios', [ContractExpirationEmailController::class, 'removeDailyClosingRecipient'])
            ->name('contract-expiration-email.daily-closing.recipients.destroy');
        Route::get('/administrador/correo-electronico/cierre-diario', [ContractExpirationEmailController::class, 'dailyClosing'])
            ->name('contract-expiration-email.daily-closing.index');
        Route::patch('/administrador/correo-electronico/cierre-diario', [ContractExpirationEmailController::class, 'updateDailyClosing'])
            ->name('contract-expiration-email.daily-closing.update');
        Route::prefix('/administrador/correo-electronico/entregas-diarias')
            ->name('daily-deliveries-email.')
            ->controller(ContractExpirationEmailController::class)
            ->group(function () {
                Route::get('/', 'dailyDeliveries')->name('index');
                Route::patch('/', 'updateDailyDeliveries')->name('update');
                Route::post('/enviar', 'sendDailyDeliveries')->name('send');
                Route::post('/destinatarios', 'addDailyDeliveriesRecipient')->name('recipients.store');
                Route::delete('/destinatarios', 'removeDailyDeliveriesRecipient')->name('recipients.destroy');
            });
        Route::prefix('/administrador/correo-electronico/bitacoras-pendientes')
            ->name('pending-bitacora-email.')
            ->controller(PendingBitacoraEmailController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/informe-nacional/imagen', 'nationalPreview')->name('national.preview');
                Route::post('/enviar', 'sendNational')->name('send');
                Route::post('/destinatarios', 'storeRecipient')->name('recipients.store');
                Route::delete('/destinatarios', 'destroyRecipient')->name('recipients.destroy');
            });
        Route::prefix('/administrador/correo-electronico/cartero-pendientes')
            ->name('pending-cartero-email.')
            ->controller(CarteroPendingEmailController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/informe-nacional/imagen', 'preview')->name('national.preview');
                Route::post('/enviar', 'send')->name('send');
                Route::post('/destinatarios', 'storeRecipient')->name('recipients.store');
                Route::delete('/destinatarios', 'destroyRecipient')->name('recipients.destroy');
            });
    });

    Route::get('/configuracion/aplicacion', [AppConfigController::class, 'edit'])->name('configuracion.aplicacion.edit');
    Route::put('/configuracion/aplicacion', [AppConfigController::class, 'update'])->name('configuracion.aplicacion.update');
    Route::get('/configuracion/apis', [ExternalApiTokenController::class, 'index'])->name('configuracion.apis.index');
    Route::post('/configuracion/apis', [ExternalApiTokenController::class, 'store'])->name('configuracion.apis.store');
    Route::get('/configuracion/apis/manual', [ExternalApiTokenController::class, 'downloadManual'])->name('configuracion.apis.manual');
    Route::get('/configuracion/apis/{token}/manual', [ExternalApiTokenController::class, 'downloadTokenManual'])->name('configuracion.apis.token-manual');
    Route::patch('/configuracion/apis/{token}/regenerar', [ExternalApiTokenController::class, 'regenerate'])->name('configuracion.apis.regenerate');
    Route::patch('/configuracion/apis/{token}/dar-baja', [ExternalApiTokenController::class, 'deactivate'])->name('configuracion.apis.deactivate');
    Route::patch('/configuracion/apis/{token}/activar', [ExternalApiTokenController::class, 'activate'])->name('configuracion.apis.activate');
    Route::delete('/configuracion/apis/{token}', [ExternalApiTokenController::class, 'destroy'])->name('configuracion.apis.destroy');
    Route::get('/tracking-local-event-rules', [TrackingLocalEventRuleController::class, 'index'])->name('tracking-local-event-rules.index');
    Route::get('/tracking-local-event-rules/create', [TrackingLocalEventRuleController::class, 'create'])->name('tracking-local-event-rules.create');
    Route::post('/tracking-local-event-rules', [TrackingLocalEventRuleController::class, 'store'])->name('tracking-local-event-rules.store');
    Route::post('/tracking-local-event-rules/sync', [TrackingLocalEventRuleController::class, 'sync'])->name('tracking-local-event-rules.sync');
    Route::get('/tracking-local-event-rules/{trackingLocalEventRule}/edit', [TrackingLocalEventRuleController::class, 'edit'])->name('tracking-local-event-rules.edit');
    Route::patch('/tracking-local-event-rules/{trackingLocalEventRule}/toggle-visibility', [TrackingLocalEventRuleController::class, 'toggleVisibility'])->name('tracking-local-event-rules.toggle-visibility');
    Route::put('/tracking-local-event-rules/{trackingLocalEventRule}', [TrackingLocalEventRuleController::class, 'update'])->name('tracking-local-event-rules.update');
    Route::delete('/tracking-local-event-rules/{trackingLocalEventRule}', [TrackingLocalEventRuleController::class, 'destroy'])->name('tracking-local-event-rules.destroy');
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/administrador/personal-ips', [PersonalIpsController::class, 'index'])
        ->middleware('can:admin-only-menu')
        ->name('personal-ips.index');
    Route::get('/users/ips-links', [UserIpsLinkController::class, 'index'])->name('users.ips-links.index');
    Route::post('/users/{user}/ips-link', [UserIpsLinkController::class, 'store'])->name('users.ips-links.store');
    Route::put('/users/{user}/ips-link/office', [UserIpsLinkController::class, 'updateOffice'])->name('users.ips-links.office.update');
    Route::put('/users/{user}/ips-link/delivery-agent', [UserIpsLinkController::class, 'updateDeliveryAgent'])->name('users.ips-links.delivery-agent.update');
    Route::post('/users/{user}/ips-user', [UserIpsLinkController::class, 'createIpsUser'])->name('users.ips-links.create-user');
    Route::post('/users/{user}/ips-link/verify', [UserIpsLinkController::class, 'verify'])->name('users.ips-links.verify');
    Route::delete('/users/{user}/ips-link', [UserIpsLinkController::class, 'destroy'])->name('users.ips-links.destroy');
    Route::get('/ingresos', [UserLoginLogController::class, 'index'])->name('ingresos.index');
    Route::get('/users/empresas', [UserController::class, 'empresas'])->name('users.empresas');
    Route::get('/empresa/solicitud-llenado', [EmpresaSolicitudLlenadoController::class, 'index'])
        ->name('empresa.solicitud-llenado.index');
    Route::post('/empresa/solicitud-llenado', [EmpresaSolicitudLlenadoController::class, 'send'])
        ->name('empresa.solicitud-llenado.send');
    Route::patch('/empresa/solicitud-llenado/respuestas', [EmpresaSolicitudLlenadoController::class, 'updateResponses'])
        ->name('empresa.solicitud-llenado.update-responses');
    Route::patch('/empresa/solicitud-llenado/{user}/respuesta', [EmpresaSolicitudLlenadoController::class, 'updateResponse'])
        ->name('empresa.solicitud-llenado.update-response');
    Route::get('users/excel', [UserController::class, 'excel'])->name('users.excel');
    Route::get('users/pdf', [UserController::class, 'pdf'])->name('users.pdf');
    Route::get('users/empresas/excel', [UserController::class, 'empresasExcel'])->name('users.empresas.excel');
    Route::get('users/empresas/pdf', [UserController::class, 'empresasPdf'])->name('users.empresas.pdf');
    Route::get('users/plantilla-excel', [UserController::class, 'templateExcel'])->name('users.template-excel');
    Route::post('users/import', [UserController::class, 'import'])->name('users.import');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::post('/users/{user}/ingresar', [UserImpersonationController::class, 'store'])->name('users.impersonate');
    Route::post('/usuarios/finalizar-ingreso', [UserImpersonationController::class, 'destroy'])->name('users.impersonate.destroy');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}/caja-qr', [UserController::class, 'updateQrCashierAssignment'])
        ->middleware('can:admin-only-menu')->name('users.qr-cashier.update');
    Route::delete('/users/{user}/caja-qr', [UserController::class, 'destroyQrCashierAssignment'])
        ->middleware('can:admin-only-menu')->name('users.qr-cashier.destroy');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::get('users/{id}/delete', [UserController::class, 'delete'])->name('users.delete');
    Route::post('users/{id}/restore', [UserController::class, 'restore'])->name('users.restore');
    Route::put('utest/{id}/restoring', [UserController::class, 'restoring'])->name('users.restoring');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');

    // Roles
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/role/create', [RoleController::class, 'create'])->name('roles.create');
    // Route::get('/role/{role}', [RoleController::class, 'show'])->name('roles.show');
    Route::post('/role', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/role/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
    Route::post('/role/{role}/duplicate', [RoleController::class, 'duplicate'])->name('roles.duplicate');
    Route::put('/role/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/role/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    // Roles de clientes
    Route::get('/clientes-admin', [ClientManagementController::class, 'index'])->name('clientes-admin.index');
    Route::post('/clientes-admin/{cliente}/ingresar', [ClientManagementController::class, 'impersonate'])
        ->whereNumber('cliente')
        ->name('clientes-admin.impersonate');
    Route::get('/cliente-roles', [ClientRoleController::class, 'index'])->name('client-roles.index');
    Route::get('/cliente-roles/create', [ClientRoleController::class, 'create'])->name('client-roles.create');
    Route::post('/cliente-roles', [ClientRoleController::class, 'store'])->name('client-roles.store');
    Route::get('/cliente-roles/{clientRole}/edit', [ClientRoleController::class, 'edit'])->name('client-roles.edit');
    Route::put('/cliente-roles/{clientRole}', [ClientRoleController::class, 'update'])->name('client-roles.update');
    Route::delete('/cliente-roles/{clientRole}', [ClientRoleController::class, 'destroy'])->name('client-roles.destroy');

    // Permisos
    Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
    Route::post('/permissions/sync', [PermissionController::class, 'sync'])->name('permissions.sync');
    Route::get('/permission/create', [PermissionController::class, 'create'])->name('permissions.create');
    // Route::get('/permission/{permission}', [PermissionController::class, 'show'])->name('permissions.show');
    Route::post('/permission', [PermissionController::class, 'store'])->name('permissions.store');
    Route::get('/permission/{permission}/edit', [PermissionController::class, 'edit'])->name('permissions.edit');
    Route::put('/permission/{permission}', [PermissionController::class, 'update'])->name('permissions.update');
    Route::delete('/permission/{permission}', [PermissionController::class, 'destroy'])->name('permissions.destroy');

    // Accesos
    Route::get('/role-has-permissions', [RoleHasPermissionController::class, 'index'])->name('role-has-permissions.index');
    Route::get('/role-has-permission/create', [RoleHasPermissionController::class, 'create'])->name('role-has-permissions.create');
    // Route::get('/role-has-permission/{roleHasPermission}', [RoleHasPermissionController::class, 'show'])->name('role-has-permissions.show');
    Route::post('/role-has-permission', [RoleHasPermissionController::class, 'store'])->name('role-has-permissions.store');
    Route::get('/role-has-permission/{roleHasPermission}/edit', [RoleHasPermissionController::class, 'edit'])->name('role-has-permissions.edit');
    Route::put('/role-has-permission/{roleHasPermission}', [RoleHasPermissionController::class, 'update'])->name('role-has-permissions.update');
    Route::delete('/role-has-permission/{roleHasPermission}', [RoleHasPermissionController::class, 'destroy'])->name('role-has-permissions.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // gets
    Route::get('/plantilla', [PlantillaController::class, 'getplantilla']);
    Route::get('/bastiones/paquetes', [BastionController::class, 'index'])->name('bastiones.index');
    Route::get('/bastiones/reporte', [BastionReportController::class, 'index'])->name('bastiones.reporte');
    Route::get('/bastiones/reporte/excel', [BastionReportController::class, 'excel'])->name('bastiones.reporte.excel');
    Route::get('/bastiones/reporte/imagen/{codigo}', [DeliveryImageController::class, 'bastionReport'])->name('bastiones.reporte.imagen');
    Route::post('/bastiones/paquetes/{tipo}/{id}/recuperar', [BastionController::class, 'recuperar'])
        ->whereIn('tipo', ['ems', 'contratos', 'certificados', 'ordinarios'])
        ->whereNumber('id')
        ->name('bastiones.recuperar');
    Route::get('/paquetes-ems', [PaquetesEmsController::class, 'index'])->name('paquetes-ems.index');
    Route::get('/paquetes-ems/todos', [TodosPaquetesController::class, 'indexEms'])->name('paquetes-ems.todos');
    Route::get('/paquetes-ems/create', [PaquetesEmsController::class, 'create'])->name('paquetes-ems.create');
    Route::get('/paquetes-ems/solicitudes', [PaquetesEmsController::class, 'indexSolicitudes'])->name('paquetes-ems.solicitudes.index');
    Route::get('/delivery-express/paquetes-faro', [DeliveryExpressControlController::class, 'index'])
        ->name('delivery-express.paquetes-faro.index');
    Route::get('/control-paquetes/contratos', [PackageControlController::class, 'contratos'])
        ->name('control-paquetes.contratos.index');
    Route::get('/control-paquetes/ems', [PackageControlController::class, 'ems'])
        ->name('control-paquetes.ems.index');
    Route::get('/control-paquetes/postal-shopper', [PackageControlController::class, 'postalShopper'])
        ->middleware('route.permission')
        ->name('control-paquetes.postal-shopper.index');
    Route::get('/delivery-express/paquetes-faro/factura/{cliente}/{cart}', [DeliveryExpressControlController::class, 'downloadInvoice'])
        ->whereNumber('cliente')
        ->whereNumber('cart')
        ->name('delivery-express.paquetes-faro.invoice');
    Route::get('/paquetes-ems/solicitudes/nueva', [PaquetesEmsController::class, 'createSolicitud'])->name('paquetes-ems.solicitudes.create');
    Route::get('/paquetes-ems/solicitudes/buscar', [PaquetesEmsController::class, 'findSolicitud'])->name('paquetes-ems.solicitudes.find');
    Route::get('/paquetes-ems/solicitudes/cotizar', [PaquetesEmsController::class, 'quoteSolicitud'])->name('paquetes-ems.solicitudes.quote');
    Route::get('/paquetes-ems/solicitudes/tickets', [PaquetesEmsController::class, 'ticketsSolicitudes'])->name('paquetes-ems.solicitudes.tickets');
    Route::get('/paquetes-ems/solicitudes/{solicitud}/ticket', [PaquetesEmsController::class, 'ticketSolicitud'])->name('paquetes-ems.solicitudes.ticket');
    Route::post('/paquetes-ems/solicitudes', [PaquetesEmsController::class, 'storeSolicitud'])->name('paquetes-ems.solicitudes.store');
    Route::post('/paquetes-ems/solicitudes/mandar-almacen', [PaquetesEmsController::class, 'sendSolicitudesToAlmacen'])->name('paquetes-ems.solicitudes.send-almacen');
    Route::get('/paquetes-ems/almacen', [PaquetesEmsController::class, 'almacen'])->name('paquetes-ems.almacen');
    Route::get('/paquetes-ems/almacen-admisiones', [PaquetesEmsController::class, 'almacenAdmisiones'])->name('paquetes-ems.almacen-admisiones');
    Route::get('/paquetes-ems/encargado', [PaquetesEmsController::class, 'encargado'])->name('paquetes-ems.encargado');
    Route::post('/paquetes-ems/encargado/cancelar-envio', [PaquetesEmsController::class, 'cancelarEnvioEncargado'])->name('paquetes-ems.encargado.cancelar-envio');
    Route::post('/paquetes-ems/encargado/devolver-envio', [PaquetesEmsController::class, 'devolverEnvioEncargado'])->name('paquetes-ems.encargado.devolver-envio');
    Route::post('/paquetes-ems/encargado/cambiar-imagen', [PaquetesEmsController::class, 'cambiarImagenEncargado'])->name('paquetes-ems.encargado.cambiar-imagen');
    Route::post('/paquetes-ems/encargado/actualizar-peso', [PaquetesEmsController::class, 'actualizarPesoEncargado'])->name('paquetes-ems.encargado.actualizar-peso');
    Route::post('/paquetes-ems/encargado/cambiar-cartero', [PaquetesEmsController::class, 'cambiarCarteroEncargado'])->name('paquetes-ems.encargado.cambiar-cartero');
    Route::post('/paquetes-ems/encargado/quitar-cartero', [PaquetesEmsController::class, 'quitarCarteroEncargado'])->name('paquetes-ems.encargado.quitar-cartero');
    Route::get('/paquetes-ems/ventanilla', [PaquetesEmsController::class, 'ventanilla'])->name('paquetes-ems.ventanilla');
    Route::get('/paquetes-ems/devolucion', [PaquetesEmsController::class, 'devolucion'])->name('paquetes-ems.devolucion');
    Route::get('/paquetes-ems/en-transito', [PaquetesEmsController::class, 'enTransito'])->name('paquetes-ems.en-transito');
    Route::get('/paquetes-ems/recibir-regional', [PaquetesEmsController::class, 'recibirRegional'])->name('paquetes-ems.recibir-regional');
    Route::get('/paquetes-ems/entregados', [PaquetesEmsController::class, 'entregados'])->name('paquetes-ems.entregados');
    Route::get('/paquetes-ems/devueltos', [PaquetesEmsController::class, 'devueltos'])->name('paquetes-ems.devueltos');
    Route::get('/paquetes-ems/entregados/envio-no-registrado', [PaquetesEmsController::class, 'createEntregaNoRegistrada'])->name('paquetes-ems.entregados.no-registrado.create');
    Route::post('/paquetes-ems/entregados/envio-no-registrado', [PaquetesEmsController::class, 'storeEntregaNoRegistrada'])->name('paquetes-ems.entregados.no-registrado.store');
    Route::get('/paquetes-ems/entregados/solicitud', [PaquetesEmsController::class, 'createSolicitudDesdeEntregados'])->name('paquetes-ems.entregados.solicitud.create');
    Route::post('/paquetes-ems/entregados/solicitud', [PaquetesEmsController::class, 'storeSolicitudDesdeEntregados'])->name('paquetes-ems.entregados.solicitud.store');
    Route::get('/paquetes-ems/entregados/planilla', [PaquetesEmsController::class, 'planillaEntregados'])->name('paquetes-ems.entregados.planilla');
    Route::get('/paquetes-ems/registro-rapido-contrato', [PaquetesEmsController::class, 'createRegistroRapidoContrato'])->name('paquetes-ems.contrato-rapido.create');
    Route::post('/paquetes-ems/registro-rapido-contrato', [PaquetesEmsController::class, 'storeRegistroRapidoContrato'])->name('paquetes-ems.contrato-rapido.store');
    Route::get('/paquetes-ems/{paquete}/boleta', [PaquetesEmsBoletaController::class, 'show'])->name('paquetes-ems.boleta');
    Route::get('/servicios', [ServicioController::class, 'index'])->name('servicios.index');
    Route::resource('tarifario-padre', TarifarioPadreController::class)
        ->parameters(['tarifario-padre' => 'tarifarioPadre'])->except('show');
    Route::get('/servicios/create', [ServicioController::class, 'create'])->name('servicios.create');
    Route::post('/servicios', [ServicioController::class, 'store'])->name('servicios.store');
    Route::get('/servicios/{servicio}/edit', [ServicioController::class, 'edit'])->name('servicios.edit');
    Route::put('/servicios/{servicio}', [ServicioController::class, 'update'])->name('servicios.update');
    Route::delete('/servicios/{servicio}', [ServicioController::class, 'destroy'])->name('servicios.destroy');
    Route::get('/servicio-extras', [ServicioExtraController::class, 'index'])->name('servicio-extras.index');
    Route::get('/servicio-extras/create', [ServicioExtraController::class, 'create'])->name('servicio-extras.create');
    Route::post('/servicio-extras', [ServicioExtraController::class, 'store'])->name('servicio-extras.store');
    Route::get('/servicio-extras/{servicioExtra}/edit', [ServicioExtraController::class, 'edit'])->name('servicio-extras.edit');
    Route::put('/servicio-extras/{servicioExtra}', [ServicioExtraController::class, 'update'])->name('servicio-extras.update');
    Route::delete('/servicio-extras/{servicioExtra}', [ServicioExtraController::class, 'destroy'])->name('servicio-extras.destroy');
    Route::get('/conceptos-facturacion', [ConceptoFacturacionController::class, 'index'])->name('conceptos-facturacion.index');
    Route::post('/conceptos-facturacion/versiones', [ConceptoFacturacionController::class, 'storeVersionManual'])->name('conceptos-facturacion.versiones.store');
    Route::get('/conceptos-facturacion/create', [ConceptoFacturacionController::class, 'create'])->name('conceptos-facturacion.create');
    Route::post('/conceptos-facturacion', [ConceptoFacturacionController::class, 'store'])->name('conceptos-facturacion.store');
    Route::get('/conceptos-facturacion/{conceptoFacturacion}/edit', [ConceptoFacturacionController::class, 'edit'])->name('conceptos-facturacion.edit');
    Route::put('/conceptos-facturacion/{conceptoFacturacion}', [ConceptoFacturacionController::class, 'update'])->name('conceptos-facturacion.update');
    Route::delete('/conceptos-facturacion/{conceptoFacturacion}', [ConceptoFacturacionController::class, 'destroy'])->name('conceptos-facturacion.destroy');
    Route::get('/sucursales', [SucursalController::class, 'index'])->name('sucursales.index');
    Route::get('/sucursales/create', [SucursalController::class, 'create'])->name('sucursales.create');
    Route::post('/sucursales', [SucursalController::class, 'store'])->name('sucursales.store');
    Route::get('/sucursales/{sucursal}/edit', [SucursalController::class, 'edit'])->name('sucursales.edit');
    Route::put('/sucursales/{sucursal}', [SucursalController::class, 'update'])->name('sucursales.update');
    Route::delete('/sucursales/{sucursal}', [SucursalController::class, 'destroy'])->name('sucursales.destroy');
    Route::get('/destinos', [DestinoController::class, 'index'])->name('destinos.index');
    Route::get('/pesos', [PesoController::class, 'index'])->name('pesos.index');
    Route::get('/origenes', [OrigenController::class, 'index'])->name('origenes.index');
    Route::get('/malencaminados', [MalencaminadoController::class, 'index'])->name('malencaminados.index');
    Route::get('/malencaminados/reporte', [MalencaminadoController::class, 'reporte'])->name('malencaminados.reporte');
    Route::get('/malencaminados/reporte/excel', [MalencaminadoController::class, 'reporteExcel'])->name('malencaminados.reporte.excel');
    Route::get('/malencaminados/reporte/pdf', [MalencaminadoController::class, 'reportePdf'])->name('malencaminados.reporte.pdf');
    Route::get('/tarifario', [TarifarioController::class, 'index'])->name('tarifario.index');
    Route::get('/tarifario/pdf', [TarifarioController::class, 'exportPdf'])->name('tarifario.pdf');
    Route::get('/tarifario/reporte-global-excel', [TarifarioController::class, 'downloadGlobalReportExcel'])->name('tarifario.global-excel');
    Route::get('/tarifario/import', [TarifarioController::class, 'importForm'])->name('tarifario.import-form');
    Route::post('/tarifario/import', [TarifarioController::class, 'import'])->name('tarifario.import');
    Route::get('/tarifario/plantilla-excel', [TarifarioController::class, 'downloadTemplateExcel'])->name('tarifario.template-excel');
    Route::get('/tarifario/plantilla-masiva-excel', [TarifarioController::class, 'downloadMassTemplateExcel'])->name('tarifario.template-mass-excel');
    Route::get('/tarifa-contrato', [TarifaContratoController::class, 'index'])->name('tarifa-contrato.index');
    Route::get('/tarifa-contrato/tarifarios', [TarifaContratoController::class, 'tarifarios'])->name('tarifa-contrato.tarifarios');
    Route::get('/tarifa-contrato/servicios', [TarifaContratoController::class, 'servicios'])->name('tarifa-contrato.servicios');
    Route::post('/tarifa-contrato/servicios', [TarifaContratoController::class, 'guardarServicio'])->name('tarifa-contrato.servicios-store');
    Route::post('/tarifa-contrato/servicios/copiar', [TarifaContratoController::class, 'copiarServicios'])->name('tarifa-contrato.servicios-copy');
    Route::put('/tarifa-contrato/servicios/{servicio}', [TarifaContratoController::class, 'actualizarServicio'])->name('tarifa-contrato.servicios-update');
    Route::delete('/tarifa-contrato/servicios/{servicio}', [TarifaContratoController::class, 'eliminarServicio'])->name('tarifa-contrato.servicios-destroy');
    Route::post('/tarifa-contrato/tarifarios', [TarifaContratoController::class, 'guardarTarifario'])->name('tarifa-contrato.tarifarios-store');
    Route::put('/tarifa-contrato/tarifarios/{tarifario}', [TarifaContratoController::class, 'actualizarTarifario'])->name('tarifa-contrato.tarifarios-update');
    Route::post('/tarifa-contrato/tarifarios/{tarifario}/aprobar', [TarifaContratoController::class, 'aprobarTarifario'])->name('tarifa-contrato.tarifarios-aprobar');
    Route::post('/tarifa-contrato/tarifarios/{tarifario}/asignar', [TarifaContratoController::class, 'asignarTarifario'])->name('tarifa-contrato.tarifarios-asignar');
    Route::get('/tarifa-contrato/create', [TarifaContratoController::class, 'create'])->name('tarifa-contrato.create');
    Route::get('/tarifa-contrato/import', [TarifaContratoController::class, 'importForm'])->name('tarifa-contrato.import-form');
    Route::post('/tarifa-contrato/import', [TarifaContratoController::class, 'import'])->name('tarifa-contrato.import');
    Route::get('/tarifa-contrato/plantilla-excel', [TarifaContratoController::class, 'downloadTemplateExcel'])->name('tarifa-contrato.template-excel');
    Route::get('/tarifa-contrato/exportar-excel', [TarifaContratoController::class, 'exportExcel'])->name('tarifa-contrato.export');
    Route::get('/tarifa-contrato/reporte', [TarifaContratoController::class, 'reporte'])->name('tarifa-contrato.reporte');
    Route::get('/tarifa-contrato/reporte-detalle', [TarifaContratoController::class, 'reporteDetalle'])->name('tarifa-contrato.reporte-detalle');
    Route::get('/tarifario-tiktoker', [TarifarioTiktokerController::class, 'index'])->name('tarifario-tiktoker.index');
    Route::get('/tarifario-tiktoker/pdf', [TarifarioTiktokerController::class, 'exportPdf'])->name('tarifario-tiktoker.pdf');
    Route::get('/tarifario-tiktoker/excel', [TarifarioTiktokerController::class, 'downloadReportExcel'])->name('tarifario-tiktoker.excel');
    Route::get('/tarifario-tiktoker/create', [TarifarioTiktokerController::class, 'create'])->name('tarifario-tiktoker.create');
    Route::get('/tarifario-tiktoker/import', [TarifarioTiktokerController::class, 'importForm'])->name('tarifario-tiktoker.import-form');
    Route::post('/tarifario-tiktoker/import', [TarifarioTiktokerController::class, 'import'])->name('tarifario-tiktoker.import');
    Route::get('/tarifario-tiktoker/plantilla-excel', [TarifarioTiktokerController::class, 'downloadTemplateExcel'])->name('tarifario-tiktoker.template-excel');
    Route::get('/importar/paquets', [ImportController::class, 'paquets'])->name('importar.paquets');
    Route::post('/importar/paquets', [ImportController::class, 'importPaquets'])->name('importar.paquets.store');
    Route::get('/importar/paquets/plantilla-excel', [ImportController::class, 'downloadPaquetsTemplateExcel'])->name('importar.paquets.template-excel');
    Route::get('/todos-paquetes', [TodosPaquetesController::class, 'index'])->name('todos-paquetes.index');
    Route::redirect('/paquetes-ips', '/ips', 301)->name('paquetes-ips.index');
    Route::get('/ips', [PaquetesIpsController::class, 'index'])->name('ips.index')->block(120, 10);
    Route::redirect('/internacional/postal-shopper', '/postal-shopper');
    Route::get('/postal-shopper', [PostalShopperController::class, 'create'])
        ->middleware('can:postal-shopper.index')->name('postal-shopper.index');
    Route::post('/postal-shopper/importar', [PostalShopperController::class, 'import'])
        ->middleware('can:postal-shopper.index')->name('postal-shopper.import');
    Route::post('/postal-shopper', [PostalShopperController::class, 'store'])
        ->middleware('can:postal-shopper.index')->name('postal-shopper.store')->block(120, 10);
    Route::get('/internacional/sacas/{paso}', [PaquetesIpsController::class, 'receptacleWorkbench'])
        ->where('paso', 'recibir|abrir')->middleware('international.menu-access')->name('internacional.sacas');
    Route::post('/internacional/sacas/{paso}/operar', [PaquetesIpsController::class, 'operateReceptacle'])
        ->where('paso', 'recibir|abrir')->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.sacas.operate')->block(120, 10);
    Route::post('/internacional/sacas/{codigo}/incidencias', [IpsReceptacleIncidentController::class, 'store'])
        ->where('codigo', '[A-Za-z0-9-]{1,35}')
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.sacas.incidents.store')->block(120, 10);
    Route::post('/internacional/sacas/{codigo}/incidencias/{note}/transmitir', [IpsReceptacleIncidentController::class, 'markSent'])
        ->where(['codigo' => '[A-Za-z0-9-]{1,35}', 'note' => '[0-9]+'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.sacas.incidents.sent')->block(120, 10);
    Route::post('/internacional/sacas/{codigo}/incidencias/{note}/resolver', [IpsReceptacleIncidentController::class, 'resolve'])
        ->where(['codigo' => '[A-Za-z0-9-]{1,35}', 'note' => '[0-9]+'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.sacas.incidents.resolve')->block(120, 10);
    Route::get('/internacional/sacas/{codigo}/incidencias/{note}/imprimir', [IpsReceptacleIncidentController::class, 'print'])
        ->where(['codigo' => '[A-Za-z0-9-]{1,35}', 'note' => '[0-9]+'])
        ->middleware('international.menu-access')->name('internacional.sacas.incidents.print');
    Route::get('/internacional/sacas/{codigo}/incidencias/{note}/evidencia/{index}', [IpsReceptacleIncidentController::class, 'evidence'])
        ->where(['codigo' => '[A-Za-z0-9-]{1,35}', 'note' => '[0-9]+', 'index' => '[0-9]+'])
        ->middleware('international.menu-access')->name('internacional.sacas.incidents.evidence');
    Route::get('/internacional/{section}', [PaquetesIpsController::class, 'index'])
        ->where('section', 'almacen|inventario|rezago|todos|recepcion-cambio|despacho-nacional|saca-nacional|recepcion-oficina|devolucion-aduana|cartero|salida-reparto|disponible-retiro|intento-entrega')
        ->middleware('international.menu-access')->name('internacional.section');
    Route::get('/internacional/almacen/{warehouseView}', [PaquetesIpsController::class, 'warehouse'])
        ->where('warehouseView', 'por-entregar|asignados-a-mi|entregados|entregados-por-mi')
        ->middleware('international.menu-access')->name('internacional.warehouse');
    Route::post('/internacional/almacen/mi-reparto/seleccionados', [PaquetesIpsController::class, 'addMyDeliverySelection'])
        ->middleware(['international.menu-access', 'can:internacional.selection.add'])->name('internacional.my-delivery.selection.add')->block(120, 10);
    Route::delete('/internacional/almacen/mi-reparto/seleccionados/{codigo}', [PaquetesIpsController::class, 'removeMyDeliverySelection'])
        ->where('codigo', '[A-Za-z0-9-]{1,35}')
        ->middleware(['international.menu-access', 'can:internacional.selection.remove'])->name('internacional.my-delivery.selection.remove')->block(120, 10);
    Route::post('/internacional/almacen/mi-reparto/operar', [PaquetesIpsController::class, 'operateMyDelivery'])
        ->middleware(['international.menu-access', 'can:internacional.operate'])->name('internacional.my-delivery.operate')->block(120, 10);
    Route::post('/internacional/almacen/seleccionados', [PaquetesIpsController::class, 'addDeliverySelection'])
        ->middleware(['international.menu-access', 'can:internacional.selection.add'])->name('internacional.selection.add')->block(120, 10);
    Route::delete('/internacional/almacen/seleccionados/{codigo}', [PaquetesIpsController::class, 'removeDeliverySelection'])
        ->where('codigo', '[A-Za-z0-9-]{1,35}')
        ->middleware(['international.menu-access', 'can:internacional.selection.remove'])->name('internacional.selection.remove')->block(120, 10);
    Route::post('/internacional/almacen/operar', [PaquetesIpsController::class, 'operateDelivery'])
        ->middleware(['international.menu-access', 'can:internacional.operate'])->name('internacional.operate')->block(120, 10);
    Route::post('/internacional/{section}/seleccionados', [PaquetesIpsController::class, 'addInternationalSelection'])
        ->where('section', 'recepcion-cambio|devolucion-aduana|despacho-nacional|saca-nacional|recepcion-oficina|cartero|salida-reparto|disponible-retiro|intento-entrega')
        ->middleware(['international.menu-access', 'can:internacional.workflow.selection.add'])->name('internacional.workflow.selection.add')->block(120, 10);
    Route::delete('/internacional/{section}/seleccionados/{codigo}', [PaquetesIpsController::class, 'removeInternationalSelection'])
        ->where(['section' => 'recepcion-cambio|devolucion-aduana|despacho-nacional|saca-nacional|recepcion-oficina|cartero|salida-reparto|disponible-retiro|intento-entrega', 'codigo' => '[A-Za-z0-9-]{1,35}'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.selection.remove'])->name('internacional.workflow.selection.remove')->block(120, 10);
    Route::post('/internacional/{section}/operar', [PaquetesIpsController::class, 'operateInternational'])
        ->where('section', 'recepcion-cambio|devolucion-aduana|despacho-nacional|saca-nacional|recepcion-oficina|cartero|salida-reparto|disponible-retiro|intento-entrega')
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.workflow.operate')->block(120, 10);
    Route::post('/internacional/recepcion-cambio/registrar-envio', [PaquetesIpsController::class, 'createInboundPackage'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.inbound.create')->block(120, 10);
    Route::post('/internacional/recepcion-oficina/registrar-envio', [PaquetesIpsController::class, 'createDestinationPackage'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.destination.create')->block(120, 10);
    Route::post('/internacional/recepcion-oficina/registrar-local', [PaquetesIpsController::class, 'createLocalDestinationPackage'])
        ->middleware(['international.menu-access', 'can:internacional.workflow.operate'])->name('internacional.destination.local.create')->block(120, 10);
    Route::post('/internacional/almacen/registrar-entrega-local', [PaquetesIpsController::class, 'deliverLocalDestinationPackage'])
        ->middleware(['international.menu-access', 'can:internacional.operate'])->name('internacional.destination.local.deliver')->block(120, 10);
    Route::post('/ips/seleccionados', [PaquetesIpsController::class, 'addSelection'])->name('ips.selection.add')->block(120, 10);
    Route::post('/ips/operar', [PaquetesIpsController::class, 'operate'])->name('ips.operate')->block(120, 10);
    Route::delete('/ips/seleccionados/{codigo}', [PaquetesIpsController::class, 'removeSelection'])->where('codigo', '[A-Za-z0-9-]{1,35}')->name('ips.selection.remove')->block(120, 10);
    Route::redirect('/recepcion-ips', '/ips?stage=reception')->name('recepcion-ips.index');
    Route::post('/recepcion-ips/{codigo}', [PaquetesIpsController::class, 'receive'])->where('codigo', '[A-Za-z0-9-]{1,35}')->name('recepcion-ips.receive');
    Route::post('/paquetes-ips/{codigo}/entrega', [PaquetesIpsController::class, 'deliver'])
        ->where('codigo', '[A-Za-z0-9-]{1,35}')
        ->name('paquetes-ips.deliver');
    Route::get('/eventos-ips', [EventosIpsController::class, 'index'])->name('eventos-ips.index');
    Route::get('/todos-paquetes/export/excel', [TodosPaquetesController::class, 'exportExcel'])->name('todos-paquetes.export.excel');
    Route::get('/todos-paquetes/reporte-historial', [TodosPaquetesController::class, 'reporteHistorial'])->name('todos-paquetes.reporte-historial');
    Route::post('/todos-paquetes', [TodosPaquetesController::class, 'store'])->name('todos-paquetes.store');
    Route::get('/todos-paquetes/{type}/{id}/guia', [TodosPaquetesController::class, 'reimprimirGuia'])->name('todos-paquetes.guia');
    Route::get('/todos-paquetes/reporte-salida/{codigo}', [TodosPaquetesController::class, 'reporteSalida'])->name('todos-paquetes.reporte-salida');
    Route::post('/todos-paquetes/reporte-salida/{codigo}/cambiar-cartero', [TodosPaquetesController::class, 'cambiarCarteroReporte'])->name('todos-paquetes.reporte-salida.cambiar-cartero');
    Route::patch('/todos-paquetes/{type}/{id}/estado', [TodosPaquetesController::class, 'updateEstado'])->name('todos-paquetes.estado');
    Route::put('/todos-paquetes/{type}/{id}/datos', [TodosPaquetesController::class, 'updateDatos'])->name('todos-paquetes.datos');
    Route::delete('/todos-paquetes/{type}/{id}/cn33', [TodosPaquetesController::class, 'removeFromCn33'])->name('todos-paquetes.cn33.remove');
    Route::post('/tarifa-contrato', [TarifaContratoController::class, 'store'])->name('tarifa-contrato.store');
    Route::get('/tarifa-contrato/{tarifaContrato}/edit', [TarifaContratoController::class, 'edit'])->name('tarifa-contrato.edit');
    Route::put('/tarifa-contrato/{tarifaContrato}', [TarifaContratoController::class, 'update'])->name('tarifa-contrato.update');
    Route::delete('/tarifa-contrato/{tarifaContrato}', [TarifaContratoController::class, 'destroy'])->name('tarifa-contrato.destroy');
    Route::post('/tarifario-tiktoker', [TarifarioTiktokerController::class, 'store'])->name('tarifario-tiktoker.store');
    Route::get('/tarifario-tiktoker/{tarifarioTiktoker}/edit', [TarifarioTiktokerController::class, 'edit'])->name('tarifario-tiktoker.edit');
    Route::put('/tarifario-tiktoker/{tarifarioTiktoker}', [TarifarioTiktokerController::class, 'update'])->name('tarifario-tiktoker.update');
    Route::patch('/tarifario-tiktoker/{tarifarioTiktoker}/precio', [TarifarioTiktokerController::class, 'updatePrice'])->name('tarifario-tiktoker.price.update');
    Route::delete('/tarifario-tiktoker/{tarifarioTiktoker}', [TarifarioTiktokerController::class, 'destroy'])->name('tarifario-tiktoker.destroy');
    Route::get('/bitacoras', [BitacoraController::class, 'index'])->name('bitacoras.index');
    Route::get('/bitacoras/export/excel', [BitacoraController::class, 'exportExcel'])->name('bitacoras.export-excel');
    Route::get('/bitacoras/export/pdf', [BitacoraController::class, 'exportPdf'])->name('bitacoras.export-pdf');
    Route::get('/bitacoras/create', [BitacoraController::class, 'create'])->name('bitacoras.create');
    Route::get('/bitacoras/cn33-summary', [BitacoraController::class, 'cn33Summary'])->name('bitacoras.cn33-summary');
    Route::post('/bitacoras/extract-factura-qr', [BitacoraController::class, 'extractFacturaQr'])->name('bitacoras.extract-factura-qr');
    Route::post('/bitacoras/extract-factura-qr-text', [BitacoraController::class, 'extractFacturaQrText'])->name('bitacoras.extract-factura-qr-text');
    Route::post('/bitacoras', [BitacoraController::class, 'store'])->name('bitacoras.store');
    Route::get('/bitacoras/{bitacora}/edit', [BitacoraController::class, 'edit'])->name('bitacoras.edit');
    Route::put('/bitacoras/{bitacora}', [BitacoraController::class, 'update'])->name('bitacoras.update');
    Route::delete('/bitacoras/{bitacora}', [BitacoraController::class, 'destroy'])->name('bitacoras.destroy');
    Route::get('/preregistros', [PreregistroController::class, 'index'])->name('preregistros.index');
    Route::post('/preregistros/{preregistro}/approve', [PreregistroController::class, 'approve'])->name('preregistros.approve');
    Route::get('/paquetes-certificados/almacen', [PaquetesCertiController::class, 'almacen'])->name('paquetes-certificados.almacen');
    Route::get('/paquetes-certificados/inventario', [PaquetesCertiController::class, 'inventario'])->name('paquetes-certificados.inventario');
    Route::get('/paquetes-certificados/rezago', [PaquetesCertiController::class, 'rezago'])->name('paquetes-certificados.rezago');
    Route::get('/paquetes-certificados/todos', [PaquetesCertiController::class, 'todos'])->name('paquetes-certificados.todos');
    Route::get('/paquetes-certificados/baja-pdf', [PaquetesCertiController::class, 'bajaPdf'])->name('paquetes-certificados.baja-pdf');
    Route::get('/paquetes-certificados/rezago-pdf', [PaquetesCertiController::class, 'rezagoPdf'])->name('paquetes-certificados.rezago-pdf');
    Route::get('/paquetes-ordinarios', [PaquetesOrdiController::class, 'index'])->name('paquetes-ordinarios.index');
    Route::get('/paquetes-ordinarios/despacho', [PaquetesOrdiController::class, 'despacho'])->name('paquetes-ordinarios.despacho');
    Route::get('/paquetes-ordinarios/almacen', [PaquetesOrdiController::class, 'almacen'])->name('paquetes-ordinarios.almacen');
    Route::get('/paquetes-ordinarios/entregado', [PaquetesOrdiController::class, 'entregado'])->name('paquetes-ordinarios.entregado');
    Route::get('/paquetes-ordinarios/rezago', [PaquetesOrdiController::class, 'rezago'])->name('paquetes-ordinarios.rezago');
    Route::get('/paquetes-ordinarios/todos', [PaquetesOrdiController::class, 'todos'])->name('paquetes-ordinarios.todos');
    Route::get('/estados', [EstadoController::class, 'index'])->name('estados.index');
    Route::get('/eventos', [EventoController::class, 'index'])->name('eventos.index');
    Route::get('/eventos-ems', [EventoController::class, 'emsIndex'])->name('eventos-ems.index');
    Route::get('/eventos-certi', [EventoController::class, 'certiIndex'])->name('eventos-certi.index');
    Route::get('/eventos-ordi', [EventoController::class, 'ordiIndex'])->name('eventos-ordi.index');
    Route::get('/eventos-despacho', [EventoController::class, 'despachoIndex'])->name('eventos-despacho.index');
    Route::get('/eventos-contrato', [EventoController::class, 'contratoIndex'])->name('eventos-contrato.index');
    Route::get('/eventos-postal-shopper', [EventoController::class, 'postalShopperIndex'])
        ->middleware('route.permission')
        ->name('eventos-postal-shopper.index');
    Route::get('/eventos-siop', [EventoController::class, 'siopIndex'])->name('eventos-siop.index');
    Route::get('/eventos-tiktoker', [EventoController::class, 'tiktokerIndex'])->name('eventos-tiktoker.index');
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
    Route::get('/eventos-auditoria', [EventosAuditoriaController::class, 'index'])->name('eventos-auditoria.index');
    Route::get('/empresas', [EmpresaController::class, 'index'])->name('empresas.index');
    Route::get('/empresas/historial', [EmpresaController::class, 'history'])->name('empresas.historial.index');
    Route::get('/empresas/historial/{empresaHistorial}/pdf', [EmpresaController::class, 'viewHistoryPdf'])->name('empresas.historial.pdf');
    Route::get('/empresas/import', [EmpresaController::class, 'importForm'])->name('empresas.import-form');
    Route::post('/empresas/import', [EmpresaController::class, 'import'])->name('empresas.import');
    Route::get('/empresas/plantilla-excel', [EmpresaController::class, 'downloadTemplateExcel'])->name('empresas.template-excel');
    Route::get('/empresas/pdf', [EmpresaController::class, 'downloadPdf'])->name('empresas.pdf');
    Route::get('/alertas-empresa', [AlertaEmpresaController::class, 'index'])->name('alertas-empresa.index');
    Route::post('/alertas-empresa', [AlertaEmpresaController::class, 'store'])->name('alertas-empresa.store');
    Route::get('/alertas-empresa/{alertaEmpresa}/editar', [AlertaEmpresaController::class, 'edit'])->name('alertas-empresa.edit');
    Route::patch('/alertas-empresa/{alertaEmpresa}', [AlertaEmpresaController::class, 'update'])->name('alertas-empresa.update');
    Route::patch('/alertas-empresa/{alertaEmpresa}/aprobar', [AlertaEmpresaController::class, 'approve'])->name('alertas-empresa.approve');
    Route::delete('/alertas-empresa/{alertaEmpresa}', [AlertaEmpresaController::class, 'destroy'])->name('alertas-empresa.destroy');
    Route::get('/codigo-empresa', [CodigoEmpresaController::class, 'index'])->name('codigo-empresa.index');
    Route::get('/paquetes-contrato', [RecojoController::class, 'index'])->name('paquetes-contrato.index');
    Route::get('/paquetes-contrato/mis-paquetes', [RecojoController::class, 'misPaquetes'])->name('paquetes-contrato.mis-paquetes');
    Route::get('/paquetes-contrato/recoger-envios', [RecojoController::class, 'recogerEnvios'])->name('paquetes-contrato.recoger-envios');
    Route::get('/paquetes-contrato/almacen', [RecojoController::class, 'almacen'])->name('paquetes-contrato.almacen');
    Route::get('/paquetes-contrato/entregados', [RecojoController::class, 'entregados'])->name('paquetes-contrato.entregados');
    Route::get('/paquetes-contrato/entregados/pdf', [RecojoController::class, 'entregadosPdf'])->name('paquetes-contrato.entregados.pdf');
    Route::get('/paquetes-contrato/cartero', [RecojoController::class, 'cartero'])->name('paquetes-contrato.cartero');
    Route::get('/paquetes-contrato/gestor', [RecojoController::class, 'gestor'])->name('paquetes-contrato.gestor');
    Route::get('/paquetes-contrato/gestor/pdf', [RecojoController::class, 'gestorPdf'])->name('paquetes-contrato.gestor.pdf');
    Route::get('/dir-operaciones/reimprimir-cn33', [RecojoController::class, 'reimprimirCn33'])->name('dashboard.reimprimir-cn33');
    Route::get('/dir-operaciones/reimprimir-cn33/pdf', [RecojoController::class, 'reimprimirCn33DespachoPdf'])->name('dashboard.reimprimir-cn33.pdf');
    Route::get('/dir-operaciones/reimprimir-cn33/excel', [RecojoController::class, 'reimprimirCn33DespachoExcel'])->name('dashboard.reimprimir-cn33.despacho-excel');
    Route::get('/dir-operaciones/reimprimir-cn33/{contrato}/excel', [RecojoController::class, 'reimprimirCn33Excel'])->name('dashboard.reimprimir-cn33.excel');
    Route::get('/paquetes-contrato/create', [RecojoController::class, 'create'])->name('paquetes-contrato.create');
    Route::get('/paquetes-contrato/create-con-tarifa', [RecojoController::class, 'createConTarifa'])->name('paquetes-contrato.create-con-tarifa');
    Route::post('/paquetes-contrato', [RecojoController::class, 'store'])->name('paquetes-contrato.store');
    Route::post('/paquetes-contrato/con-tarifa', [RecojoController::class, 'storeConTarifa'])->name('paquetes-contrato.store-con-tarifa');
    Route::get('/paquetes-contrato/reporte-hoy', [RecojoController::class, 'reporteHoy'])->name('paquetes-contrato.reporte-hoy');
    Route::get('/paquetes-contrato/{contrato}/reporte', [RecojoController::class, 'reporte'])->name('paquetes-contrato.reporte');
    Route::get('/area-contratos/todos', [AreaContratosController::class, 'todos'])->name('area-contratos.todos');
    Route::get('/empresa/guias', [AreaContratosController::class, 'guiasEmpresa'])->name('empresa.guias.index');
    Route::get('/empresa/guias/reporte-excel', [AreaContratosController::class, 'exportGuiasEmpresaExcel'])->name('empresa.guias.excel');
    Route::get('/empresa/guias/rastreo', [EventoController::class, 'contratoIndex'])->name('empresa.guias.rastreo');
    Route::get('/area-contratos/entregados', [AreaContratosController::class, 'entregados'])->name('area-contratos.entregados');
    Route::get('/area-contratos/reportes', [AreaContratosController::class, 'reportes'])->name('area-contratos.reportes');
    Route::get('/area-contratos/reportes/excel', [AreaContratosController::class, 'exportReportesExcel'])->name('area-contratos.reportes.excel');
    Route::get('/area-contratos/contratos-escaneados', [EmpresaController::class, 'scannedContracts'])->name('area-contratos.contratos-escaneados');
    Route::get('/area-contratos/contratos-escaneados/{empresa}/ver', [EmpresaController::class, 'viewScannedContract'])->name('area-contratos.contratos-escaneados.view');
    Route::get('/area-contratos/contratos-escaneados/{empresa}/descargar', [EmpresaController::class, 'downloadScannedContract'])->name('area-contratos.contratos-escaneados.download');
    Route::get('/indicadores/contratos/entregados', [IndicadorController::class, 'contratosEntregados'])->name('indicadores.contratos.entregados');
    Route::get('/indicadores/contratos/inventario', [IndicadorController::class, 'contratosInventario'])->name('indicadores.contratos.inventario');
    Route::get('/indicadores/ems/entregados', [IndicadorController::class, 'emsEntregados'])->name('indicadores.ems.entregados');
    Route::get('/indicadores/ems/inventario', [IndicadorController::class, 'emsInventario'])->name('indicadores.ems.inventario');
    Route::get('/indicadores/certificados/entregados', [IndicadorController::class, 'certificadosEntregados'])->name('indicadores.certificados.entregados');
    Route::get('/indicadores/certificados/inventario', [IndicadorController::class, 'certificadosInventario'])->name('indicadores.certificados.inventario');
    Route::get('/indicadores/ordinarios/entregados', [IndicadorController::class, 'ordinariosEntregados'])->name('indicadores.ordinarios.entregados');
    Route::get('/indicadores/ordinarios/inventario', [IndicadorController::class, 'ordinariosInventario'])->name('indicadores.ordinarios.inventario');
    Route::get('/ventanillas', [VentanillaController::class, 'index'])->name('ventanillas.index');
    Route::get('/despachos/abiertos', [DespachoController::class, 'index'])->name('despachos.abiertos');
    Route::get('/despachos/expedicion', [DespachoController::class, 'expedicion'])->name('despachos.expedicion');
    Route::get('/despachos/{id}/expedicion-pdf', [DespachoController::class, 'expedicionPdf'])->name('despachos.expedicion.pdf');
    Route::get('/despachos/admitidos', [DespachoController::class, 'admitidos'])->name('despachos.admitidos');
    Route::get('/despachos/todos', [DespachoController::class, 'todos'])->name('despachos.todos');
    Route::get('/sacas', [SacaController::class, 'index'])->name('sacas.index');
    Route::get('/carteros/distribucion', [CarterosController::class, 'distribucion'])->name('carteros.distribucion');
    Route::get('/carteros/distribucion/reporte/{token}', [CarterosController::class, 'distributionAssignmentReport'])->name('carteros.distribucion.report');
    Route::get('/carteros/asignados', [CarterosController::class, 'asignados'])->name('carteros.asignados');
    Route::get('/carteros/asignados/reporte', [CarterosController::class, 'assignedHistoryReport'])->name('carteros.asignados.report');
    Route::get('/carteros/cartero', [CarterosController::class, 'cartero'])->name('carteros.cartero');
    Route::get('/carteros/devolucion', [CarterosController::class, 'devolucion'])->name('carteros.devolucion');
    Route::get('/carteros/domicilio', [CarterosController::class, 'domicilio'])->name('carteros.domicilio');
    Route::get('/carteros/entrega', [CarterosController::class, 'entregaForm'])->name('carteros.entrega');
    Route::get('/api/carteros/distribucion', [CarterosController::class, 'distribucionData'])->name('api.carteros.distribucion');
    Route::get('/api/carteros/asignados', [CarterosController::class, 'asignadosData'])->name('api.carteros.asignados');
    Route::get('/api/carteros/cartero', [CarterosController::class, 'carteroData'])->name('api.carteros.cartero');
    Route::get('/api/carteros/provincia', [CarterosController::class, 'provinciaData'])->name('api.carteros.provincia');
    Route::get('/api/carteros/devolucion', [CarterosController::class, 'devolucionData'])->name('api.carteros.devolucion');
    Route::get('/api/carteros/domicilio', [CarterosController::class, 'domicilioData'])->name('api.carteros.domicilio');
    Route::get('/api/carteros/users', [CarterosController::class, 'users'])->name('api.carteros.users');
    Route::post('/api/carteros/asignar', [CarterosController::class, 'assign'])->name('api.carteros.asignar');
    Route::post('/api/carteros/cambiar-cartero', [CarterosController::class, 'changeAssignedCartero'])->name('api.carteros.cambiar-cartero');
    Route::post('/api/carteros/desasignar', [CarterosController::class, 'unassignFromCartero'])->name('api.carteros.desasignar');
    Route::post('/api/carteros/registrar-guia', [CarterosController::class, 'registerGuide'])->name('api.carteros.registrar-guia');
    Route::post('/api/carteros/devolver-almacen', [CarterosController::class, 'returnToAlmacen'])->name('api.carteros.devolver-almacen');
    Route::post('/api/carteros/aceptar-paquetes', [CarterosController::class, 'acceptPackages'])->name('api.carteros.aceptar-paquetes');
    Route::post('/api/carteros/dar-baja', [CarterosController::class, 'dropOffSelected'])->name('api.carteros.dar-baja');
    Route::post('/api/carteros/devolver-ventanilla', [CarterosController::class, 'returnSelectedToVentanilla'])->name('api.carteros.devolver-ventanilla');
    Route::post('/carteros/entrega', [CarterosController::class, 'deliverPackage'])->name('carteros.entrega.store');
    Route::post('/carteros/entrega/ida-vuelta', [CarterosController::class, 'deliverRoundTripPackage'])->name('carteros.entrega.ida-vuelta');
    Route::post('/carteros/entrega/intento', [CarterosController::class, 'addAttempt'])->name('carteros.entrega.intento');

    // Modulos de Gestiones (Bitacora / Gasolina / Mantenimiento)
    Route::view('/livewire/vehicles', 'livewire.pages.vehicles')->name('livewire.vehicles');
    Route::view('/livewire/vehicle-brands', 'livewire.pages.vehicle-brands')->name('livewire.vehicle-brands');
    Route::view('/livewire/drivers', 'livewire.pages.drivers')->name('livewire.drivers');
    Route::view('/livewire/vehicle-assignments', 'livewire.pages.vehicle-assignments')->name('livewire.vehicle-assignments');
    Route::get('/vehicle-assignments/report/pdf', [VehicleAssignmentReportController::class, 'exportPdf'])
        ->name('vehicle-assignments.report.pdf');
    Route::view('/livewire/vehicle-logs', 'livewire.pages.vehicle-logs')->name('livewire.vehicle-logs');
    Route::redirect('/livewire/livewire/vehicle-logs', '/livewire/vehicle-logs', 301);
    Route::view('/map', 'livewire.pages.map')->name('map.index');
    Route::view('/livewire/map', 'livewire.pages.map')->name('livewire.map');
    Route::get('/map/data', [MapController::class, 'data'])->name('map.data');
    Route::view('/livewire/fuel-logs', 'livewire.pages.fuel-logs')->name('livewire.fuel-logs');
    Route::view('/livewire/maintenance-logs', 'livewire.pages.maintenance-logs')->name('livewire.maintenance-logs');
    Route::view('/livewire/maintenance-incentives', 'livewire.pages.maintenance-incentives')->name('livewire.maintenance-incentives');
    Route::get('/maintenance-incentives/export/pdf', [MaintenanceIncentiveReportController::class, 'exportPdf'])
        ->name('maintenance-incentives.export.pdf');
    Route::get('/maintenance-documents/report/pdf', [MaintenanceDocumentReportController::class, 'exportPdf'])
        ->name('maintenance-documents.report.pdf');
    Route::get('/maintenance-appointments/approved-report/pdf', [MaintenanceApprovedAppointmentReportController::class, 'exportPdf'])
        ->name('maintenance-appointments.approved-report.pdf');
    Route::view('/livewire/maintenance-alerts', 'livewire.pages.maintenance-alerts')->name('livewire.maintenance-alerts');
    Route::view('/livewire/maintenance-calendar', 'livewire.pages.maintenance-calendar')->name('livewire.maintenance-calendar');
    Route::view('/livewire/maintenance-types', 'livewire.pages.maintenance-types')->name('livewire.maintenance-types');
    Route::view('/livewire/maintenance-appointments', 'livewire.pages.maintenance-appointments')->name('livewire.maintenance-appointments');
    Route::view('/livewire/workshops', 'livewire.pages.workshops')->name('livewire.workshops');
    Route::get('/workshops/location-report/pdf', [WorkshopLocationReportController::class, 'exportPdf'])
        ->name('workshops.location-report.pdf');
    Route::get('/workshops/{workshop}/acta', [WorkshopActaReportController::class, 'show'])
        ->name('workshops.acta');
    Route::post('/workshops/{workshop}/acta', [WorkshopActaReportController::class, 'storeVehicleIdentifiers'])
        ->name('workshops.acta.store');
    Route::get('/maintenance-logs/{maintenanceLog}/comprobante', [MaintenanceFileController::class, 'comprobante'])
        ->name('maintenance-logs.comprobante');
    Route::get('/maintenance-appointments/{maintenanceAppointment}/evidence', [MaintenanceFileController::class, 'appointmentEvidence'])
        ->name('maintenance-appointments.evidence');
    Route::get('/maintenance-appointments/{maintenanceAppointment}/form', [MaintenanceFileController::class, 'appointmentForm'])
        ->name('maintenance-appointments.form');
    Route::get('/workshops/{workshop}/reception', [MaintenanceFileController::class, 'workshopReception'])
        ->name('workshops.reception');
    Route::get('/workshops/{workshop}/damage', [MaintenanceFileController::class, 'workshopDamage'])
        ->name('workshops.damage');
    Route::get('/workshops/{workshop}/invoice', [MaintenanceFileController::class, 'workshopInvoice'])
        ->name('workshops.invoice');
    Route::get('/workshops/{workshop}/receipt', [MaintenanceFileController::class, 'workshopReceipt'])
        ->name('workshops.receipt');
    Route::get('/fuel-invoices/{fuelInvoice}/document', [FuelInvoiceFileController::class, 'document'])
        ->name('fuel-invoices.document');
    Route::get('/fuel-invoices/{fuelInvoice}/rollo', [FuelInvoiceFileController::class, 'rollo'])
        ->name('fuel-invoices.rollo');
    Route::get('/fuel-invoices/{fuelInvoice}/photo', [FuelInvoiceFileController::class, 'photo'])
        ->name('fuel-invoices.photo');
    Route::get('/fuel-invoices/{fuelInvoice}/meter-photo', [FuelInvoiceFileController::class, 'meterPhoto'])
        ->name('fuel-invoices.meter-photo');
    Route::get('/drivers/{driver}/memorandum', [DriverMemorandumController::class, 'show'])
        ->name('drivers.memorandum.download');
    Route::get('/vehicle-logs/{vehicleLog}/map', [VehicleLogMapPageController::class, 'show'])
        ->name('vehicle-logs.map');
    Route::get('/vehicle-logs/{vehicleLog}/map-data', [VehicleLogMapController::class, 'show'])
        ->name('vehicle-logs.map-data');
    Route::get('/vehicles/{vehicle}/maintenance-report', [VehicleMaintenanceReportController::class, 'show'])
        ->name('vehicles.maintenance-report');
    Route::get('/vehicle-logs/{vehicleLog}/odometro-photo', [VehicleLogOdometerController::class, 'show'])
        ->name('vehicle-logs.odometro.photo');
    Route::get('/vehicle-log-stage-events/{stageEvent}/photo', [VehicleLogStagePhotoController::class, 'show'])
        ->name('vehicle-log-stage-events.photo');

    Route::redirect('/vehicles', '/livewire/vehicles')->name('vehicles.index');
    Route::redirect('/drivers', '/livewire/drivers')->name('drivers.index');
    Route::redirect('/vehicle-logs', '/livewire/vehicle-logs')->name('vehicle-logs.index');
    Route::redirect('/fuel-logs', '/livewire/fuel-logs')->name('fuel-logs.index');
    Route::redirect('/maintenance-logs', '/livewire/maintenance-logs')->name('maintenance-logs.index');

    Route::get('/fuel-logs/bitacora/pdf', [FuelLogController::class, 'bitacoraPdf'])->name('fuel-logs.bitacora.pdf');
    Route::get('/fuel-logs/bitacora/excel', [FuelLogController::class, 'bitacoraExcel'])->name('fuel-logs.bitacora.excel');
    Route::get('/vehicle-logs/pdf', [FuelLogController::class, 'vehicleLogsPdf'])->name('vehicle-logs.pdf');
    Route::get('/vehicle-logs/excel', [FuelLogController::class, 'vehicleLogsExcel'])->name('vehicle-logs.excel');
    Route::post('/fuel-logs/scrape-from-qr', [FuelLogController::class, 'scrapeFromQr'])->name('fuel-logs.scrape-from-qr');
    Route::get('/fuel-logs/by-vehicle/{vehicle}', [FuelLogController::class, 'byVehicle'])->name('fuel-logs.by-vehicle');
    Route::post('/qr/decode-from-image', [QrDecoderController::class, 'decodeFromImage'])->name('api.qr.decode');
});

require __DIR__.'/auth.php';
