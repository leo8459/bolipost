<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Component as LivewireComponent;
use ReflectionClass;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class AclPermissionRegistry
{
    /**
     * Route action labels.
     *
     * @var array<string, string>
     */
    private const ACTION_LABELS = [
        'index' => 'Acceso:Clasificacion',
        'show' => 'Ver detalle',
        'create' => 'Abrir formulario',
        'store' => 'Guardar nuevo',
        'edit' => 'Abrir edicion',
        'update' => 'Actualizar',
        'destroy' => 'Eliminar',
        'delete' => 'Eliminar',
        'restore' => 'Restaurar',
        'restoring' => 'Restaurar',
        'import' => 'Importar',
        'export' => 'Exportar',
        'excel' => 'Exportar Excel',
        'pdf' => 'Exportar PDF',
        'download' => 'Descargar',
        'search' => 'Buscar',
        'powerpoint' => 'Exportar PowerPoint',
        'sync' => 'Sincronizar permisos',
        'entrega' => 'Registrar entrega',
        'boleta' => 'Ver boleta',
        'access' => 'Acceder',
    ];

    /**
     * Functional permission labels (button/action level).
     *
     * @var array<string, string>
     */
    private const FEATURE_ACTION_LABELS = [
        'view' => 'Botones de visualizacion',
        'search' => 'Botones de busqueda',
        'create' => 'Botones de registro',
        'save' => 'Botones de guardado',
        'edit' => 'Botones de edicion',
        'duplicate' => 'Botones de duplicado',
        'reencaminar' => 'Botones de reencaminado',
        'delete' => 'Botones de eliminacion',
        'dropoff' => 'Botones de baja',
        'rezago' => 'Botones de rezago',
        'restore' => 'Botones de restauracion',
        'export' => 'Botones de exportacion/descarga',
        'import' => 'Botones de importacion',
        'assign' => 'Botones de movimiento/recepcion',
        'confirm' => 'Botones de confirmacion',
        'deliver' => 'Botones de entrega',
        'attempt' => 'Botones de intento',
        'returnwindow' => 'Botones de devolucion a ventanilla',
        'guide' => 'Botones de guia/provincia',
        'province' => 'Botones de vista provincia',
        'opensacas' => 'Botones de apertura de sacas',
        'report' => 'Botones de reporte',
        'print' => 'Botones de impresion/boleta',
        'reprintcn33' => 'Botones de reimpresion CN-33',
        'manage' => 'Botones de administracion general',
    ];

    /**
     * Route suffix to feature action map.
     *
     * @var array<string, string>
     */
    private const FEATURE_ACTION_FROM_ROUTE = [
        'index' => 'view',
        'show' => 'view',
        'search' => 'view',
        'create' => 'create',
        'store' => 'create',
        'edit' => 'edit',
        'update' => 'edit',
        'destroy' => 'delete',
        'delete' => 'delete',
        'restore' => 'restore',
        'restoring' => 'restore',
        'export' => 'export',
        'excel' => 'export',
        'pdf' => 'export',
        'download' => 'export',
        'import' => 'import',
        'asignar' => 'assign',
        'assign' => 'assign',
        'confirmar' => 'confirm',
        'confirm' => 'confirm',
        'entrega' => 'deliver',
        'entregar' => 'deliver',
        'reporte' => 'report',
        'report' => 'report',
        'boleta' => 'print',
        'imprimir' => 'print',
        'print' => 'print',
    ];

    /**
     * Livewire component -> ACL module map.
     *
     * @var array<string, string>
     */
    private const LIVEWIRE_COMPONENT_MODULES = [
        'Auditoria' => 'auditoria',
        'CodigoEmpresa' => 'codigo-empresa',
        'Despacho' => 'despachos',
        'DespachoAdmitido' => 'despachos',
        'DespachoExpedicion' => 'despachos',
        'DespachoTodos' => 'despachos',
        'Destino' => 'destinos',
        'Empresa' => 'empresas',
        'Estado' => 'estados',
        'EventosSiopTabla' => 'eventos-siop',
        'Evento' => 'eventos',
        'EventosAuditoria' => 'eventos-auditoria',
        'EventosTabla' => 'eventos',
        'Malencaminados' => 'malencaminados',
        'Origen' => 'origenes',
        'PaqueteCerti' => 'paquetes-certificados',
        'PaquetesEms' => 'paquetes-ems',
        'PaquetesOrdi' => 'paquetes-ordinarios',
        'Peso' => 'pesos',
        'Plantilla' => 'paquetes-ems',
        'Recojo' => 'paquetes-contrato',
        'RecojoCartero' => 'paquetes-contrato',
        'RecojoRecogerEnvios' => 'paquetes-contrato',
        'Saca' => 'sacas',
        'Servicio' => 'servicios',
        'Tarifario' => 'tarifario',
        'Users' => 'users',
        'Ventanilla' => 'ventanillas',
    ];

    /**
     * Dynamic module map for EventosTabla by tipo.
     *
     * @var array<string, string>
     */
    private const EVENTOS_TABLA_TIPO_MODULES = [
        'ems' => 'eventos-ems',
        'certi' => 'eventos-certi',
        'ordi' => 'eventos-ordi',
        'despacho' => 'eventos-despacho',
        'contrato' => 'eventos-contrato',
        'postal-shopper' => 'eventos-postal-shopper',
        'tiktoker' => 'eventos-tiktoker',
    ];

    /**
     * Dynamic route map for EventosTabla by tipo.
     *
     * @var array<string, string>
     */
    private const EVENTOS_TABLA_ROUTE_MODULES = [
        'ems' => 'eventos-ems.index',
        'certi' => 'eventos-certi.index',
        'ordi' => 'eventos-ordi.index',
        'despacho' => 'eventos-despacho.index',
        'contrato' => 'eventos-contrato.index',
        'postal-shopper' => 'eventos-postal-shopper.index',
        'tiktoker' => 'eventos-tiktoker.index',
    ];

    /**
     * Method overrides for Livewire action inference.
     *
     * @var array<string, string>
     */
    private const LIVEWIRE_METHOD_ACTION_OVERRIDES = [
        'admitirdespachos' => 'confirm',
        'altaaalmacen' => 'restore',
        'bajamasiva' => 'dropoff',
        'bajapaquetes' => 'dropoff',
        'cerrardespacho' => 'confirm',
        'confirmarmandargeneradoshoy' => 'confirm',
        'confirmarrecibir' => 'assign',
        'deletesucursal' => 'edit',
        'devolveraadmisiones' => 'restore',
        'devolveraclasificacion' => 'restore',
        'devolverrezagoaalmacen' => 'restore',
        'despacharseleccionados' => 'assign',
        'ejecutaroperacion' => 'manage',
        'enqueuereceptaculo' => 'assign',
        'guardarpesocontratoporcodigo' => 'edit',
        'intervenirdespacho' => 'confirm',
        'mandarseleccionadosalmacen' => 'assign',
        'mandarseleccionadoscontratosregional' => 'assign',
        'mandarseleccionadosgeneradoshoy' => 'assign',
        'mandarseleccionadosregional' => 'assign',
        'mandarseleccionadossinfiltrofecha' => 'assign',
        'mandarseleccionadosventanillaems' => 'assign',
        'marcarinventario' => 'edit',
        'marcarventanilla' => 'assign',
        'openadmitirmodal' => 'confirm',
        'opencontratopesomodal' => 'edit',
        'opencontratoregistrarmodal' => 'create',
        'openentregaventanillamodal' => 'deliver',
        'openintervencionmodal' => 'confirm',
        'openreencaminarmodal' => 'reencaminar',
        'openrecibirmodal' => 'assign',
        'openrecibirregionalmodal' => 'assign',
        'openregionalcontratomodal' => 'assign',
        'openregionalmodal' => 'assign',
        'openpasswordmodal' => 'edit',
        'opensucursalesmodal' => 'edit',
        'previewadmitir' => 'confirm',
        'reaperturasaca' => 'restore',
        'recibirseleccionadosregional' => 'assign',
        'registrarcontratorapido' => 'create',
        'registrarintervencion' => 'confirm',
        'reimprimircn33' => 'print',
        'reimprimirformularioentrega' => 'print',
        'reimprimirmanifiesto' => 'print',
        'removebatchrow' => 'assign',
        'removescanned' => 'assign',
        'rezagomasivo' => 'rezago',
        'rezagopaquetes' => 'rezago',
        'savereencaminar' => 'reencaminar',
        'savesucursal' => 'edit',
        'scanandsearch' => 'assign',
        'togglecn33reprint' => 'print',
        'updatepassword' => 'edit',
        'volverapertura' => 'restore',
    ];

    /**
     * Window route names by component mode.
     *
     * @var array<string, array<string, string>>
     */
    private const WINDOW_ROUTE_MODULES = [
        'Despacho' => [
            'default' => 'despachos.abiertos',
        ],
        'DespachoExpedicion' => [
            'default' => 'despachos.expedicion',
        ],
        'DespachoAdmitido' => [
            'default' => 'despachos.admitidos',
        ],
        'DespachoTodos' => [
            'default' => 'despachos.todos',
        ],
        'Recojo' => [
            'general' => 'paquetes-contrato.index',
            'almacen' => 'paquetes-contrato.almacen',
        ],
        'RecojoRecogerEnvios' => [
            'default' => 'paquetes-contrato.recoger-envios',
        ],
        'RecojoCartero' => [
            'default' => 'paquetes-contrato.cartero',
        ],
        'EventosSiopTabla' => [
            'default' => 'eventos-siop.index',
        ],
        'PaquetesEms' => [
            'admision' => 'paquetes-ems.index',
            'create_ems' => 'paquetes-ems.create',
            'almacen_ems' => 'paquetes-ems.almacen',
            'ventanilla_ems' => 'paquetes-ems.ventanilla',
            'transito_ems' => 'paquetes-ems.recibir-regional',
            'en_transito_ems' => 'paquetes-ems.en-transito',
        ],
        'PaquetesOrdi' => [
            'clasificacion' => 'paquetes-ordinarios.index',
            'despacho' => 'paquetes-ordinarios.despacho',
            'almacen' => 'paquetes-ordinarios.almacen',
            'entregado' => 'paquetes-ordinarios.entregado',
            'rezago' => 'paquetes-ordinarios.rezago',
        ],
        'PaqueteCerti' => [
            'almacen' => 'paquetes-certificados.almacen',
            'inventario' => 'paquetes-certificados.inventario',
            'rezago' => 'paquetes-certificados.rezago',
            'todos' => 'paquetes-certificados.todos',
        ],
        'Saca' => [
            'default' => 'sacas.index',
        ],
    ];

    /**
     * Supported feature actions by window route.
     *
     * @var array<string, array<int, string>>
     */
    private const WINDOW_FEATURE_ALLOWLIST = [
        'dashboard.conciliacion.conciliaciones' => [
            'conciliar',
            'conciliado',
            'por-cobrar',
            'pago-recibido',
            'confirmacion-pago',
            'editar',
        ],
        'despachos.abiertos' => ['create', 'edit', 'delete', 'opensacas', 'confirm', 'restore'],
        'despachos.expedicion' => ['print', 'confirm', 'restore', 'edit'],
        'despachos.admitidos' => ['assign', 'confirm'],
        'despachos.todos' => [],
        'eventos-ems.index' => ['create', 'edit', 'delete'],
        'eventos-certi.index' => ['create', 'edit', 'delete'],
        'eventos-ordi.index' => ['create', 'edit', 'delete'],
        'eventos-despacho.index' => ['create', 'edit', 'delete'],
        'eventos-contrato.index' => ['create', 'edit', 'delete'],
        'eventos-postal-shopper.index' => ['create', 'edit', 'delete'],
        'eventos-tiktoker.index' => ['create', 'edit', 'delete'],
        'eventos-siop.index' => ['create', 'edit', 'delete'],
        'paquetes-contrato.index' => ['create', 'manage', 'edit', 'delete', 'print', 'report'],
        'paquetes-contrato.mis-paquetes' => ['print'],
        'paquetes-contrato.gestor' => ['search', 'view', 'export', 'print', 'report'],
        'paquetes-contrato.almacen' => ['edit', 'delete', 'print', 'report'],
        'paquetes-contrato.recoger-envios' => ['assign', 'print'],
        'paquetes-contrato.cartero' => ['print'],
        'paquetes-contrato.create' => ['create', 'manage'],
        'paquetes-contrato.create-con-tarifa' => ['create'],
        'paquetes-contrato.entregados' => ['print', 'export'],
        'paquetes-ems.index' => ['create', 'edit', 'delete', 'print', 'assign'],
        'paquetes-ems.create' => ['create'],
        'paquetes-ems.almacen-admisiones' => [],
        'paquetes-ems.solicitudes.index' => ['create', 'assign', 'print'],
        'delivery-express.paquetes-faro.index' => [],
        'control-paquetes.contratos.index' => [],
        'control-paquetes.ems.index' => [],
        'control-paquetes.postal-shopper.index' => [],
        'reportes.operacion-regional' => ['search', 'export-pdf', 'export-excel'],
        'reportes.pendientes-entrega' => ['search', 'export-pdf', 'export-excel'],
        'paquetes-ems.almacen' => ['create', 'edit', 'print', 'restore', 'registercontract', 'weighcontract', 'weightiktoker', 'sendventanilla', 'sendregional', 'reprintcn33'],
        'paquetes-ems.contrato-rapido.create' => ['create', 'save', 'delete'],
        'paquetes-ems.encargado' => ['cancel', 'returnorigin', 'returndestination', 'returnwindow', 'updateweight', 'changecartero', 'removecartero', 'print'],
        'paquetes-ems.ventanilla' => ['deliver', 'edit', 'print'],
        'paquetes-ems.devolucion' => ['deliver', 'print'],
        'paquetes-ems.recibir-regional' => ['assign', 'edit', 'print'],
        'paquetes-ems.en-transito' => ['edit', 'print', 'reprintcn33'],
        'paquetes-ems.entregados' => ['print', 'deliver'],
        'carteros.asignados' => ['change', 'unassign', 'report'],
        'paquetes-ordinarios.index' => ['create', 'edit', 'delete', 'assign'],
        'paquetes-ordinarios.almacen' => ['create', 'edit', 'reencaminar', 'assign', 'dropoff', 'rezago'],
        'paquetes-ordinarios.despacho' => ['edit', 'restore', 'print'],
        'paquetes-ordinarios.entregado' => ['edit', 'restore', 'print'],
        'paquetes-ordinarios.rezago' => ['edit', 'restore'],
        'paquetes-certificados.almacen' => ['create', 'edit', 'reencaminar', 'delete', 'dropoff', 'rezago'],
        'paquetes-certificados.inventario' => ['edit', 'delete', 'assign', 'export'],
        'paquetes-certificados.rezago' => ['edit', 'delete', 'assign'],
        'paquetes-certificados.todos' => ['edit', 'delete'],
        'todos-paquetes.index' => ['create', 'edit', 'assign', 'print'],
        'empresa.guias.index' => ['search', 'export', 'view', 'print'],
        'bitacoras.index' => ['create', 'save', 'edit', 'delete', 'export'],
        'bitacoras.create' => ['create', 'save'],
        'tarifa-contrato.index' => ['create', 'duplicate', 'edit', 'delete', 'save', 'import', 'export', 'report'],
        'empresas.index' => ['create', 'edit', 'history', 'delete', 'import', 'export'],
        'servicios-adicionales.index' => ['edit'],
        'solicitudes-cambio.index' => ['create', 'manage'],
        'empresas.historial.index' => ['search', 'view-pdf'],
        'alertas-empresa.index' => ['view', 'create', 'edit', 'approve', 'readers', 'print-readers', 'delete', 'delete-pending', 'export', 'manage'],
        'servicios.index' => ['create', 'edit', 'delete'],
        'tarifario-padre.index' => ['create', 'edit', 'delete'],
        'conceptos-facturacion.index' => ['create', 'edit', 'delete'],
        'sucursales.index' => ['create', 'edit', 'delete'],
        'sacas.index' => ['create', 'edit', 'delete', 'assign', 'confirm'],
    ];

    /**
     * Feature modules whose names intentionally differ from their window route.
     *
     * @var array<string, string>
     */
    private const WINDOW_FEATURE_MODULE_OVERRIDES = [
        'dashboard.conciliacion.conciliaciones' => 'conciliacion.conciliaciones',
    ];

    /**
     * Explicit Livewire method targets for window-specific actions.
     *
     * @var array<string, array<string, array<int, array{module:string,action:string}>>>
     */
    private const LIVEWIRE_METHOD_TARGET_OVERRIDES = [
        'Despacho' => [
            'opencreatemodal' => [['module' => 'despachos.abiertos', 'action' => 'create']],
            'openeditmodal' => [['module' => 'despachos.abiertos', 'action' => 'edit']],
            'save' => [
                ['module' => 'despachos.abiertos', 'action' => 'create'],
                ['module' => 'despachos.abiertos', 'action' => 'edit'],
            ],
            'delete' => [['module' => 'despachos.abiertos', 'action' => 'delete']],
            'expedicion' => [['module' => 'despachos.abiertos', 'action' => 'confirm']],
            'reaperturasaca' => [['module' => 'despachos.abiertos', 'action' => 'restore']],
        ],
        'DespachoExpedicion' => [
            'intervenirdespacho' => [['module' => 'despachos.expedicion', 'action' => 'confirm']],
            'volverapertura' => [['module' => 'despachos.expedicion', 'action' => 'restore']],
            'openintervencionmodal' => [['module' => 'despachos.expedicion', 'action' => 'edit']],
            'registrarintervencion' => [['module' => 'despachos.expedicion', 'action' => 'edit']],
        ],
        'DespachoAdmitido' => [
            'openadmitirmodal' => [['module' => 'despachos.admitidos', 'action' => 'confirm']],
            'admitirdespachos' => [['module' => 'despachos.admitidos', 'action' => 'confirm']],
            'previewadmitir' => [['module' => 'despachos.admitidos', 'action' => 'assign']],
            'scanandsearch' => [['module' => 'despachos.admitidos', 'action' => 'assign']],
            'removescanned' => [['module' => 'despachos.admitidos', 'action' => 'assign']],
        ],
        'EventosTabla' => [
            'opencreatemodal' => [['module' => 'eventos-ems.index', 'action' => 'create']],
            'openeditmodal' => [['module' => 'eventos-ems.index', 'action' => 'edit']],
            'save' => [
                ['module' => 'eventos-ems.index', 'action' => 'create'],
                ['module' => 'eventos-ems.index', 'action' => 'edit'],
            ],
            'delete' => [['module' => 'eventos-ems.index', 'action' => 'delete']],
        ],
        'EventosSiopTabla' => [
            'opencreatemodal' => [['module' => 'eventos-siop.index', 'action' => 'create']],
            'openeditmodal' => [['module' => 'eventos-siop.index', 'action' => 'edit']],
            'save' => [
                ['module' => 'eventos-siop.index', 'action' => 'create'],
                ['module' => 'eventos-siop.index', 'action' => 'edit'],
            ],
            'delete' => [['module' => 'eventos-siop.index', 'action' => 'delete']],
        ],
        'Recojo' => [
            'openeditmodal' => [
                ['module' => 'paquetes-contrato.index', 'action' => 'edit'],
                ['module' => 'paquetes-contrato.almacen', 'action' => 'edit'],
            ],
            'save' => [
                ['module' => 'paquetes-contrato.index', 'action' => 'edit'],
                ['module' => 'paquetes-contrato.almacen', 'action' => 'edit'],
            ],
            'delete' => [
                ['module' => 'paquetes-contrato.index', 'action' => 'delete'],
                ['module' => 'paquetes-contrato.almacen', 'action' => 'delete'],
            ],
        ],
        'RecojoRecogerEnvios' => [
            'mandarseleccionadosalmacen' => [['module' => 'paquetes-contrato.recoger-envios', 'action' => 'assign']],
        ],
        'PaquetesEms' => [
            'opencreatemodal' => [
                ['module' => 'paquetes-ems.index', 'action' => 'create'],
                ['module' => 'paquetes-ems.almacen', 'action' => 'create'],
            ],
            'openregionalmodal' => [['module' => 'paquetes-ems.almacen', 'action' => 'sendregional']],
            'openregionalcontratomodal' => [['module' => 'paquetes-ems.almacen', 'action' => 'sendregional']],
            'opencontratoregistrarmodal' => [['module' => 'paquetes-ems.almacen', 'action' => 'registercontract']],
            'registrarcontratorapido' => [['module' => 'paquetes-ems.almacen', 'action' => 'registercontract']],
            'opencontratopesomodal' => [['module' => 'paquetes-ems.almacen', 'action' => 'weighcontract']],
            'buscarcontratoparapeso' => [['module' => 'paquetes-ems.almacen', 'action' => 'weighcontract']],
            'guardarpesocontratoporcodigo' => [['module' => 'paquetes-ems.almacen', 'action' => 'weighcontract']],
            'opentiktokerpesomodal' => [['module' => 'paquetes-ems.almacen', 'action' => 'weightiktoker']],
            'buscarsolicitudtiktokerparapeso' => [['module' => 'paquetes-ems.almacen', 'action' => 'weightiktoker']],
            'guardarpesosolicitudtiktoker' => [['module' => 'paquetes-ems.almacen', 'action' => 'weightiktoker']],
            'togglecn33reprint' => [['module' => 'paquetes-ems.almacen', 'action' => 'reprintcn33']],
            'reimprimircn33' => [['module' => 'paquetes-ems.almacen', 'action' => 'reprintcn33']],
            'reimprimircn33detalle' => [['module' => 'paquetes-ems.en-transito', 'action' => 'reprintcn33']],
            'mandarseleccionadosgeneradoshoy' => [['module' => 'paquetes-ems.index', 'action' => 'assign']],
            'confirmarmandargeneradoshoy' => [['module' => 'paquetes-ems.index', 'action' => 'assign']],
            'mandarseleccionadossinfiltrofecha' => [['module' => 'paquetes-ems.index', 'action' => 'assign']],
            'mandarseleccionadosregional' => [['module' => 'paquetes-ems.almacen', 'action' => 'sendregional']],
            'mandarseleccionadoscontratosregional' => [['module' => 'paquetes-ems.almacen', 'action' => 'sendregional']],
            'mandarseleccionadosventanillaems' => [['module' => 'paquetes-ems.almacen', 'action' => 'sendventanilla']],
            'openentregaventanillamodal' => [['module' => 'paquetes-ems.ventanilla', 'action' => 'deliver']],
            'confirmarentregaventanilla' => [['module' => 'paquetes-ems.ventanilla', 'action' => 'deliver']],
            'opendevolucionemsmodal' => [['module' => 'paquetes-ems.devolucion', 'action' => 'deliver']],
            'confirmardevolucionems' => [['module' => 'paquetes-ems.devolucion', 'action' => 'deliver']],
            'openrecibirregionalmodal' => [['module' => 'paquetes-ems.recibir-regional', 'action' => 'assign']],
            'recibirseleccionadosregional' => [['module' => 'paquetes-ems.recibir-regional', 'action' => 'assign']],
            'devolveraadmisiones' => [['module' => 'paquetes-ems.almacen', 'action' => 'restore']],
            'delete' => [['module' => 'paquetes-ems.index', 'action' => 'delete']],
        ],
        'PaquetesOrdi' => [
            'openrecibirmodal' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'assign']],
            'addcodigorecibir' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'assign']],
            'confirmarrecibir' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'assign']],
            'openreencaminarmodal' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'reencaminar']],
            'savereencaminar' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'reencaminar']],
            'bajapaquetes' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'dropoff']],
            'rezagopaquetes' => [['module' => 'paquetes-ordinarios.almacen', 'action' => 'rezago']],
            'opencreatemodal' => [
                ['module' => 'paquetes-ordinarios.index', 'action' => 'create'],
                ['module' => 'paquetes-ordinarios.almacen', 'action' => 'create'],
            ],
            'despacharseleccionados' => [['module' => 'paquetes-ordinarios.index', 'action' => 'assign']],
            'reimprimirmanifiesto' => [['module' => 'paquetes-ordinarios.despacho', 'action' => 'print']],
            'delete' => [['module' => 'paquetes-ordinarios.index', 'action' => 'delete']],
            'devolveraclasificacion' => [['module' => 'paquetes-ordinarios.despacho', 'action' => 'restore']],
            'altaaalmacen' => [['module' => 'paquetes-ordinarios.entregado', 'action' => 'restore']],
            'reimprimirformularioentrega' => [['module' => 'paquetes-ordinarios.entregado', 'action' => 'print']],
            'devolverrezagoaalmacen' => [['module' => 'paquetes-ordinarios.rezago', 'action' => 'restore']],
        ],
        'PaqueteCerti' => [
            'opencreatemodal' => [['module' => 'paquetes-certificados.almacen', 'action' => 'create']],
            'openreencaminarmodal' => [['module' => 'paquetes-certificados.almacen', 'action' => 'reencaminar']],
            'savereencaminar' => [['module' => 'paquetes-certificados.almacen', 'action' => 'reencaminar']],
            'bajamasiva' => [['module' => 'paquetes-certificados.almacen', 'action' => 'dropoff']],
            'rezagomasivo' => [['module' => 'paquetes-certificados.almacen', 'action' => 'rezago']],
            'marcarinventario' => [['module' => 'paquetes-certificados.almacen', 'action' => 'edit']],
            'marcarventanilla' => [
                ['module' => 'paquetes-certificados.inventario', 'action' => 'assign'],
                ['module' => 'paquetes-certificados.rezago', 'action' => 'assign'],
            ],
            'reimprimirpdf' => [['module' => 'paquetes-certificados.inventario', 'action' => 'export']],
        ],
        'Malencaminados' => [
            'guardarmalencaminado' => [['module' => 'malencaminados', 'action' => 'create']],
            'openeditmodal' => [['module' => 'malencaminados', 'action' => 'edit']],
            'updaterecord' => [['module' => 'malencaminados', 'action' => 'edit']],
            'delete' => [['module' => 'malencaminados', 'action' => 'delete']],
        ],
        'Saca' => [
            'opencreatemodal' => [['module' => 'sacas.index', 'action' => 'create']],
            'openeditmodal' => [['module' => 'sacas.index', 'action' => 'edit']],
            'save' => [
                ['module' => 'sacas.index', 'action' => 'create'],
                ['module' => 'sacas.index', 'action' => 'edit'],
            ],
            'delete' => [['module' => 'sacas.index', 'action' => 'delete']],
            'cerrardespacho' => [['module' => 'sacas.index', 'action' => 'confirm']],
            'seleccionarcodespecial' => [['module' => 'sacas.index', 'action' => 'assign']],
            'addcurrenttobatch' => [['module' => 'sacas.index', 'action' => 'assign']],
            'removebatchrow' => [['module' => 'sacas.index', 'action' => 'assign']],
        ],
    ];

    /**
     * Route access overrides for windows that can be opened from multiple feature contexts.
     *
     * @var array<string, array<int, string>>
     */
    private const ROUTE_ACCESS_PERMISSION_OVERRIDES = [
        'sistemas.metricas-uso.index' => ['feature.solicitudes-cambio.manage'],
        'sistemas.metricas-uso.pdf' => ['feature.solicitudes-cambio.manage'],
        'sistemas.metricas-uso.excel' => ['feature.solicitudes-cambio.manage'],
        'sistemas.metricas-uso.powerpoint' => ['feature.solicitudes-cambio.manage'],
        'alertas-empresa.destroy' => ['feature.alertas-empresa.delete', 'feature.alertas-empresa.delete-pending'],
        'alertas-empresa.edit' => ['feature.alertas-empresa.edit'],
        'alertas-empresa.update' => ['feature.alertas-empresa.edit'],
        'tarifa-contrato.import' => ['tarifa-contrato.import', 'feature.tarifa-contrato.import'],
        'tarifa-contrato.template-excel' => ['tarifa-contrato.template-excel', 'feature.tarifa-contrato.export'],
        'tarifa-contrato.export' => ['tarifa-contrato.export', 'feature.tarifa-contrato.export'],
        'tarifa-contrato.servicios' => ['tarifa-contrato.index', 'feature.tarifa-contrato.save', 'feature.tarifa-contrato.create', 'feature.tarifa-contrato.edit', 'feature.tarifa-contrato.import', 'feature.tarifa-contrato.export'],
        'tarifa-contrato.servicios-store' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.servicios-copy' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.servicios-update' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.servicios-destroy' => ['feature.tarifa-contrato.delete'],
        'tarifa-contrato.tarifarios' => ['tarifa-contrato.index', 'feature.tarifa-contrato.save', 'feature.tarifa-contrato.create', 'feature.tarifa-contrato.edit', 'feature.tarifa-contrato.import', 'feature.tarifa-contrato.report', 'feature.tarifa-contrato.export'],
        'tarifa-contrato.tarifarios-store' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.tarifarios-update' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.tarifarios-aprobar' => ['feature.tarifa-contrato.save'],
        'tarifa-contrato.tarifarios-asignar' => ['feature.tarifa-contrato.save'],
        'internacional.section' => ['internacional.menu'],
        'internacional.postal-shopper' => ['internacional.menu', 'internacional.postal-shopper'],
        'internacional.postal-shopper.import' => ['internacional.menu', 'internacional.postal-shopper'],
        'internacional.postal-shopper.store' => ['internacional.menu', 'internacional.postal-shopper'],
        'internacional.warehouse' => ['internacional.menu'],
        'internacional.sacas' => ['internacional.menu'],
        'internacional.sacas.operate' => ['internacional.menu'],
        'internacional.sacas.incidents.store' => ['internacional.menu'],
        'internacional.sacas.incidents.sent' => ['internacional.menu'],
        'internacional.sacas.incidents.resolve' => ['internacional.menu'],
        'internacional.sacas.incidents.print' => ['internacional.menu'],
        'internacional.sacas.incidents.evidence' => ['internacional.menu'],
        'internacional.my-delivery.selection.add' => ['internacional.menu'],
        'internacional.my-delivery.selection.remove' => ['internacional.menu'],
        'internacional.my-delivery.operate' => ['internacional.menu'],
        'internacional.selection.add' => ['internacional.menu'],
        'internacional.selection.remove' => ['internacional.menu'],
        'internacional.operate' => ['internacional.menu'],
        'internacional.workflow.selection.add' => ['internacional.menu'],
        'internacional.workflow.selection.remove' => ['internacional.menu'],
        'internacional.workflow.operate' => ['internacional.menu'],
        'internacional.inbound.create' => ['internacional.menu'],
        'internacional.destination.create' => ['internacional.menu'],
        'paquetes-ems.todos' => ['paquetes-ems.todos'],
        'delivery-express.paquetes-faro.invoice' => ['delivery-express.paquetes-faro.index'],
        'mis-ventas.kardex.ticket-manual' => ['mis-ventas.kardex'],
        'mis-ventas.kardex-regional.ticket-manual' => ['mis-ventas.kardex-regional'],
        'solicitudes-cambio.store' => ['feature.solicitudes-cambio.create'],
        'solicitudes-cambio.show' => ['solicitudes-cambio.index'],
        'servicios-adicionales.update' => ['feature.servicios-adicionales.edit'],
        'conceptos-facturacion.versiones.store' => ['feature.conceptos-facturacion.index.create'],
        'dashboard.alerts.department-details' => ['dashboard'],
        'dashboard.chart-volume-data' => ['dashboard'],
        'dashboard.ranking-department-details' => ['dashboard'],
        'reportes.lifetime-movements' => ['reportes.scope'],
        'bastiones.reporte.imagen' => ['bastiones.reporte'],
        'bastiones.reporte.excel' => ['bastiones.reporte'],
        'dashboard.conciliacion.conciliaciones.documento' => [
            'feature.conciliacion.conciliaciones.conciliar',
            'feature.conciliacion.conciliaciones.editar',
        ],
        'dashboard.conciliacion.conciliaciones.conciliado' => [
            'feature.conciliacion.conciliaciones.conciliado',
        ],
        'dashboard.conciliacion.conciliaciones.por-cobrar' => [
            'feature.conciliacion.conciliaciones.por-cobrar',
            'feature.conciliacion.conciliaciones.editar',
        ],
        'dashboard.conciliacion.conciliaciones.facturas-disponibles' => [
            'feature.conciliacion.conciliaciones.por-cobrar',
            'feature.conciliacion.conciliaciones.editar',
        ],
        'dashboard.conciliacion.conciliaciones.factura-pdf' => [
            'dashboard.conciliacion.conciliaciones',
            'dashboard.conciliacion.facturado',
        ],
        'dashboard.conciliacion.conciliaciones.nota-cobranza' => [
            'dashboard.conciliacion.conciliaciones',
            'dashboard.conciliacion.facturado',
        ],
        'dashboard.conciliacion.conciliaciones.pago-recibido' => [
            'feature.conciliacion.conciliaciones.pago-recibido',
            'feature.conciliacion.conciliaciones.editar',
        ],
        'dashboard.conciliacion.conciliaciones.confirmacion-pago' => [
            'feature.conciliacion.conciliaciones.confirmacion-pago',
        ],
        'dashboard.conciliacion.conciliaciones.comprobante-pago' => [
            'dashboard.conciliacion.conciliaciones',
        ],
        'dashboard.conciliacion.conciliaciones.descargar' => [
            'dashboard.conciliacion.conciliaciones',
        ],
        'dashboard.financiera.flujo-cajero.movimiento.cobro-realizado' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.flujo-cajero.dashboard-amounts' => [
            'dashboard',
        ],
        'dashboard.financiera.flujo-cajero.movimiento.devolver-por-cobrar' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas.movimiento.cobro-realizado' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas.movimientos.cobro-realizado' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas.dashboard-amounts' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas.movimiento.devolver-por-cobrar' => [
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas' => [
            'dashboard.financiera.ingresos-ventanillas',
            'dashboard.financiera.flujo-cajero',
        ],
        'dashboard.financiera.ingresos-ventanillas.detalle' => [
            'dashboard.financiera.ingresos-ventanillas',
            'dashboard.financiera.flujo-cajero',
        ],
        'users.empresas' => [
            'users.empresas',
            'feature.users.empresas.manage',
            'users.index',
        ],
        'empresa.solicitud-llenado.index' => [
            'users.empresas',
            'feature.users.empresas.manage',
        ],
        'empresa.solicitud-llenado.send' => [
            'users.empresas',
            'feature.users.empresas.manage',
        ],
        'empresa.solicitud-llenado.update-responses' => [
            'users.empresas',
            'feature.users.empresas.manage',
        ],
        'empresa.solicitud-llenado.update-response' => [
            'users.empresas',
            'feature.users.empresas.manage',
        ],
        'users.empresas.excel' => [
            'users.empresas.excel',
            'users.empresas',
            'feature.users.empresas.export',
            'feature.users.empresas.manage',
            'users.index',
            'feature.users.export',
        ],
        'users.empresas.pdf' => [
            'users.empresas.pdf',
            'users.empresas',
            'feature.users.empresas.export',
            'feature.users.empresas.manage',
            'users.index',
            'feature.users.export',
        ],
        'users.excel' => [
            'users.excel',
            'users.index',
            'feature.users.export',
        ],
        'users.pdf' => [
            'users.pdf',
            'users.index',
            'feature.users.export',
        ],
        'users.template-excel' => [
            'users.template-excel',
            'users.index',
            'feature.users.import',
            'feature.users.export',
        ],
        'users.import' => [
            'users.import',
            'users.index',
            'feature.users.import',
            'users.store',
        ],
        'entregas.export.excel' => [
            'entregas.export.excel',
            'entregas.index',
            'dashboard',
            'dashboard.export.excel',
        ],
        'malencaminados.reporte' => [
            'malencaminados.reporte',
            'malencaminados.index',
            'feature.malencaminados.report',
        ],
        'malencaminados.reporte.pdf' => [
            'malencaminados.reporte.pdf',
            'malencaminados.reporte',
            'feature.malencaminados.export',
        ],
        'malencaminados.reporte.excel' => [
            'malencaminados.reporte.excel',
            'malencaminados.reporte',
            'feature.malencaminados.export',
        ],
        'paquetes-ems.create' => [
            'paquetes-ems.create',
            'feature.paquetes-ems.index.create',
            'feature.paquetes-ems.almacen.create',
        ],
        'paquetes-ems.solicitudes.create' => [
            'paquetes-ems.solicitudes.create',
            'feature.paquetes-ems.solicitudes.index.create',
        ],
        'paquetes-ems.solicitudes.store' => [
            'paquetes-ems.solicitudes.store',
            'feature.paquetes-ems.solicitudes.index.create',
        ],
        'paquetes-ems.solicitudes.find' => [
            'paquetes-ems.solicitudes.find',
            'feature.paquetes-ems.solicitudes.index.create',
        ],
        'paquetes-ems.solicitudes.quote' => [
            'paquetes-ems.solicitudes.quote',
            'feature.paquetes-ems.solicitudes.index.create',
        ],
        'paquetes-ems.solicitudes.send-almacen' => [
            'paquetes-ems.solicitudes.send-almacen',
            'feature.paquetes-ems.solicitudes.index.assign',
        ],
        'paquetes-ems.solicitudes.tickets' => [
            'paquetes-ems.solicitudes.ticket',
            'feature.paquetes-ems.solicitudes.index.print',
            'feature.paquetes-ems.solicitudes.index.create',
            'paquetes-ems.solicitudes.send-almacen',
            'feature.paquetes-ems.solicitudes.index.assign',
        ],
        'paquetes-ems.solicitudes.ticket' => [
            'paquetes-ems.solicitudes.ticket',
            'feature.paquetes-ems.solicitudes.index.print',
            'feature.paquetes-ems.solicitudes.index.create',
        ],
        'paquetes-ems.encargado.cancelar-envio' => [
            'paquetes-ems.encargado.cancelar-envio',
            'feature.paquetes-ems.encargado.cancel',
        ],
        'paquetes-ems.encargado.devolver-envio' => [
            'paquetes-ems.encargado.devolver-envio',
            'feature.paquetes-ems.encargado.returnorigin',
            'feature.paquetes-ems.encargado.returndestination',
            'feature.paquetes-ems.encargado.returnwindow',
        ],
        'paquetes-ems.encargado.actualizar-peso' => [
            'paquetes-ems.encargado.actualizar-peso',
            'feature.paquetes-ems.encargado.updateweight',
        ],
        'sacas.index' => [
            'sacas.index',
            'feature.despachos.abiertos.opensacas',
        ],
        'todos-paquetes.guia' => [
            'todos-paquetes.guia',
            'feature.todos-paquetes.index.print',
            'feature.todos-paquetes.index.edit',
            'feature.paquetes-ems.index.print',
            'feature.paquetes-contrato.index.print',
            'feature.paquetes-ems.solicitudes.index.print',
            'paquetes-ems.encargado',
            'feature.paquetes-ems.encargado.print',
        ],
        'todos-paquetes.store' => [
            'todos-paquetes.store',
            'feature.todos-paquetes.index.create',
        ],
        'todos-paquetes.export.excel' => [
            'todos-paquetes.export.excel',
            'feature.todos-paquetes.index.print',
        ],
        'todos-paquetes.reporte-historial' => [
            'todos-paquetes.reporte-historial',
            'feature.todos-paquetes.index.print',
        ],
        'todos-paquetes.reporte-salida' => [
            'todos-paquetes.reporte-salida',
            'feature.todos-paquetes.index.print',
        ],
        'todos-paquetes.reporte-salida.cambiar-cartero' => [
            'todos-paquetes.reporte-salida.cambiar-cartero',
            'feature.todos-paquetes.index.edit',
        ],
        'todos-paquetes.cn33.remove' => [
            'todos-paquetes.cn33.remove',
            'feature.todos-paquetes.index.edit',
        ],
        'bitacoras.create' => [
            'bitacoras.create',
            'feature.bitacoras.index.create',
            'feature.bitacoras.create.create',
        ],
        'bitacoras.store' => [
            'bitacoras.store',
            'feature.bitacoras.index.save',
            'feature.bitacoras.create.save',
            'feature.bitacoras.index.create',
            'feature.bitacoras.create.create',
        ],
        'bitacoras.edit' => [
            'bitacoras.edit',
            'feature.bitacoras.index.edit',
            'feature.bitacoras.edit',
        ],
        'bitacoras.update' => [
            'bitacoras.update',
            'feature.bitacoras.index.edit',
            'feature.bitacoras.edit',
        ],
        'bitacoras.destroy' => [
            'bitacoras.destroy',
            'feature.bitacoras.index.delete',
            'feature.bitacoras.delete',
        ],
        'bitacoras.export-excel' => [
            'bitacoras.export-excel',
            'bitacoras.index',
            'feature.bitacoras.index.export',
        ],
        'bitacoras.export-pdf' => [
            'bitacoras.export-pdf',
            'bitacoras.index',
            'feature.bitacoras.index.export',
        ],
        'bitacoras.cn33-summary' => [
            'bitacoras.cn33-summary',
            'feature.bitacoras.index.create',
            'feature.bitacoras.index.save',
            'feature.bitacoras.create.create',
            'feature.bitacoras.create.save',
        ],
        'bitacoras.extract-factura-qr' => [
            'bitacoras.extract-factura-qr',
            'feature.bitacoras.index.create',
            'feature.bitacoras.index.save',
            'feature.bitacoras.create.create',
            'feature.bitacoras.create.save',
        ],
        'bitacoras.extract-factura-qr-text' => [
            'bitacoras.extract-factura-qr-text',
            'feature.bitacoras.index.create',
            'feature.bitacoras.index.save',
            'feature.bitacoras.create.create',
            'feature.bitacoras.create.save',
        ],
        'paquetes-ems.boleta' => [
            'paquetes-ems.boleta',
            'feature.paquetes-ems.index.print',
            'feature.paquetes-ems.almacen.print',
            'feature.paquetes-ems.ventanilla.print',
            'feature.paquetes-ems.devolucion.print',
            'feature.paquetes-ems.recibir-regional.print',
            'feature.paquetes-ems.en-transito.print',
            'feature.paquetes-ems.entregados.print',
            'feature.paquetes-ems.index.create',
            'feature.paquetes-ems.almacen.create',
        ],
        'paquetes-ems.contrato-rapido.store' => [
            'paquetes-ems.contrato-rapido.store',
            'feature.paquetes-ems.almacen.registercontract',
            'feature.paquetes-ems.contrato-rapido.create.save',
            'feature.paquetes-ems.contrato-rapido.create.create',
        ],
        'paquetes-ems.entregados.no-registrado.create' => [
            'paquetes-ems.entregados.no-registrado.create',
            'feature.paquetes-ems.entregados.deliver',
            'feature.paquetes-ems.almacen.registercontract',
            'feature.paquetes-ems.contrato-rapido.create.create',
            'feature.paquetes-ems.contrato-rapido.create.save',
        ],
        'paquetes-ems.entregados.no-registrado.store' => [
            'paquetes-ems.entregados.no-registrado.store',
            'feature.paquetes-ems.entregados.deliver',
            'feature.paquetes-ems.almacen.registercontract',
            'feature.paquetes-ems.contrato-rapido.create.save',
            'feature.paquetes-ems.contrato-rapido.create.create',
        ],
        'paquetes-ems.contrato-rapido.create' => [
            'paquetes-ems.contrato-rapido.create',
            'feature.paquetes-ems.almacen.registercontract',
            'feature.paquetes-ems.contrato-rapido.create.create',
            'feature.paquetes-ems.contrato-rapido.create.save',
        ],
        'tarifa-contrato.reporte' => [
            'tarifa-contrato.reporte',
            'feature.tarifa-contrato.report',
            'feature.tarifa-contrato.export',
        ],
        'paquetes-contrato.index' => [
            'paquetes-contrato.index',
            'feature.paquetes-contrato.index.create',
            'feature.paquetes-contrato.create.create',
            'feature.paquetes-contrato.index.manage',
            'feature.paquetes-contrato.create-con-tarifa.create',
        ],
        'paquetes-contrato.mis-paquetes' => [
            'paquetes-contrato.mis-paquetes',
            'paquetes-contrato.index',
            'feature.paquetes-contrato.index.create',
            'feature.paquetes-contrato.create.create',
            'feature.paquetes-contrato.index.manage',
            'feature.paquetes-contrato.create-con-tarifa.create',
        ],
        'paquetes-contrato.create' => [
            'paquetes-contrato.create',
            'feature.paquetes-contrato.index.create',
            'feature.paquetes-contrato.create.create',
        ],
        'paquetes-contrato.create-con-tarifa' => [
            'paquetes-contrato.create-con-tarifa',
            'feature.paquetes-contrato.index.manage',
            'feature.paquetes-contrato.create-con-tarifa.create',
        ],
        'paquetes-contrato.store' => [
            'paquetes-contrato.store',
            'feature.paquetes-contrato.create.create',
            'feature.paquetes-contrato.index.create',
        ],
        'paquetes-contrato.store-con-tarifa' => [
            'paquetes-contrato.store-con-tarifa',
            'feature.paquetes-contrato.create-con-tarifa.create',
            'feature.paquetes-contrato.index.manage',
        ],
        'paquetes-contrato.gestor' => [
            'paquetes-contrato.gestor',
        ],
        'paquetes-contrato.gestor.pdf' => [
            'paquetes-contrato.gestor.pdf',
            'feature.paquetes-contrato.gestor.report',
        ],
        'paquetes-contrato.reporte' => [
            'paquetes-contrato.reporte',
            'feature.paquetes-contrato.mis-paquetes.print',
            'feature.empresa.guias.index.print',
            'feature.paquetes-contrato.index.print',
            'feature.paquetes-contrato.almacen.print',
            'feature.paquetes-contrato.recoger-envios.print',
            'feature.paquetes-contrato.cartero.print',
            'feature.paquetes-contrato.entregados.print',
            'feature.paquetes-contrato.gestor.print',
        ],
        'paquetes-contrato.entregados.pdf' => [
            'paquetes-contrato.entregados.pdf',
            'paquetes-contrato.entregados',
            'feature.paquetes-contrato.entregados.export',
        ],
        'area-contratos.contratos-escaneados' => [
            'area-contratos.contratos-escaneados',
            'area-contratos.reportes',
        ],
        'area-contratos.contratos-escaneados.view' => [
            'area-contratos.contratos-escaneados.view',
            'area-contratos.contratos-escaneados',
            'area-contratos.reportes',
        ],
        'area-contratos.contratos-escaneados.download' => [
            'area-contratos.contratos-escaneados.download',
            'area-contratos.contratos-escaneados',
            'area-contratos.reportes',
        ],
        'empresas.import-form' => [
            'empresas.import-form',
            'feature.empresas.import',
        ],
        'empresas.import' => [
            'empresas.import',
            'feature.empresas.import',
        ],
        'empresas.template-excel' => [
            'empresas.template-excel',
            'feature.empresas.export',
        ],
        'empresas.pdf' => [
            'empresas.pdf',
            'empresas.template-excel',
            'feature.empresas.export',
        ],
        'empresas.historial.pdf' => [
            'empresas.historial.pdf',
            'feature.empresas.historial.view-pdf',
            'empresas.historial.index',
        ],
        'carteros.entrega.store' => [
            'carteros.entrega.store',
            'feature.carteros.entrega.deliver',
        ],
        'carteros.entrega' => [
            'carteros.entrega',
            'feature.carteros.cartero.deliver',
            'feature.carteros.entrega.deliver',
            'feature.carteros.entrega.attempt',
        ],
        'carteros.entrega.ida-vuelta' => [
            'carteros.entrega.ida-vuelta',
            'feature.carteros.entrega.deliver',
        ],
        'carteros.entrega.intento' => [
            'carteros.entrega.intento',
            'feature.carteros.entrega.attempt',
        ],
        'api.carteros.devolver-ventanilla' => [
            'api.carteros.devolver-ventanilla',
            'feature.carteros.cartero.returnwindow',
        ],
        'api.carteros.cambiar-cartero' => [
            'api.carteros.cambiar-cartero',
            'feature.carteros.asignados.change',
        ],
        'paquetes-ems.encargado.cambiar-cartero' => [
            'paquetes-ems.encargado.cambiar-cartero',
            'paquetes-ems.encargado',
            'feature.paquetes-ems.encargado.changecartero',
            'feature.carteros.asignados.change',
        ],
        'paquetes-ems.encargado.quitar-cartero' => [
            'paquetes-ems.encargado.quitar-cartero',
            'paquetes-ems.encargado',
            'feature.paquetes-ems.encargado.removecartero',
            'feature.carteros.asignados.unassign',
        ],
        'api.carteros.desasignar' => [
            'api.carteros.desasignar',
            'feature.carteros.asignados.unassign',
        ],
        'empresa.guias.index' => [
            'empresa.guias.index',
            'area-contratos.todos',
        ],
        'empresa.guias.excel' => [
            'empresa.guias.excel',
            'feature.empresa.guias.index.export',
            'empresa.guias.index',
            'area-contratos.todos',
        ],
        'empresa.guias.rastreo' => [
            'empresa.guias.rastreo',
            'feature.empresa.guias.index.view',
            'empresa.guias.index',
        ],
    ];

    /**
     * Export/download routes that should appear as button permissions inside a
     * concrete menu window instead of as generic module-level permissions.
     *
     * @var array<string, string>
     */
    private const EXPORT_ROUTE_WINDOW_MODULES = [
        'dashboard.export.excel' => 'dashboard',
        'dashboard.export.pdf' => 'dashboard',
        'dashboard.flujo-paqueteria.excel' => 'dashboard.flujo-paqueteria',
        'dashboard.flujo-paqueteria.pdf' => 'dashboard.flujo-paqueteria',
        'dashboard.reimprimir-cn33.pdf' => 'dashboard.reimprimir-cn33',
        'dashboard.reimprimir-cn33.despacho-excel' => 'dashboard.reimprimir-cn33',
        'dashboard.reimprimir-cn33.excel' => 'dashboard.reimprimir-cn33',
        'dashboard.generacion-cn.pdf' => 'dashboard.generacion-cn',
        'dashboard.marbetes.pdf' => 'dashboard.marbetes',
        'dashboard.comercial.rendimiento-servicios.excel' => 'dashboard.comercial.rendimiento-servicios',
        'dashboard.comercial.rendimiento-servicios.pdf' => 'dashboard.comercial.rendimiento-servicios',
        'dashboard.financiera.flujo-cajero.pdf' => 'dashboard.financiera.flujo-cajero',
        'dashboard.financiera.ingresos-ventanillas.pdf' => 'dashboard.financiera.flujo-cajero',
        'entregas.export.excel' => 'entregas.index',
        'performance.export.excel' => 'performance.index',
        'performance.export.pdf' => 'performance.index',
        'sistemas.metricas-uso.pdf' => 'sistemas.metricas-uso.index',
        'sistemas.metricas-uso.excel' => 'sistemas.metricas-uso.index',
        'sistemas.metricas-uso.powerpoint' => 'sistemas.metricas-uso.index',
        'mis-ventas.export.pdf' => 'mis-ventas.index',
        'mis-ventas.kardex.export.pdf' => 'mis-ventas.kardex',
        'mis-ventas.kardex.export.excel' => 'mis-ventas.kardex',
        'mis-ventas.kardex.ticket-manual' => 'mis-ventas.kardex',
        'mis-ventas.kardex-regional.export.pdf' => 'mis-ventas.kardex-regional',
        'mis-ventas.kardex-regional.export.excel' => 'mis-ventas.kardex-regional',
        'mis-ventas.kardex-regional.ticket-manual' => 'mis-ventas.kardex-regional',
        'ventas-sucursal.export.pdf' => 'mis-ventas.index',
        'tarifario.pdf' => 'tarifario.index',
        'tarifario-tiktoker.pdf' => 'tarifario-tiktoker.index',
        'bitacoras.export-excel' => 'bitacoras.index',
        'bitacoras.export-pdf' => 'bitacoras.index',
        'area-contratos.reportes.excel' => 'area-contratos.reportes',
        'empresa.guias.excel' => 'empresa.guias.index',
        'vehicle-assignments.report.pdf' => 'livewire.vehicle-assignments',
        'maintenance-incentives.export.pdf' => 'livewire.maintenance-incentives',
        'maintenance-documents.report.pdf' => 'livewire.maintenance-documents',
        'maintenance-appointments.approved-report.pdf' => 'livewire.maintenance-appointments',
        'workshops.location-report.pdf' => 'livewire.workshops',
    ];

    /**
     * Non-export routes whose feature permission belongs to a concrete window.
     *
     * @var array<string, string>
     */
    private const ROUTE_FEATURE_WINDOW_MODULES = [
        'empresa.guias.rastreo' => 'empresa.guias.index',
    ];

    /**
     * @var array<int, string>|null
     */
    private static ?array $cachedLivewireFeaturePermissions = null;

    /**
     * @var array<int, string>|null
     */
    private static ?array $cachedRoutePermissions = null;

    /**
     * @var array<string, bool>|null
     */
    private static ?array $cachedRouteLookup = null;

    /**
     * @var array<string, bool>|null
     */
    private static ?array $cachedExistingPermissionLookup = null;

    /**
     * Sync discovered permissions into database.
     *
     * @return array<int, string>
     */
    public static function syncPermissions(?string $guardName = null): array
    {
        $guardName = $guardName ?: (string) config('auth.defaults.guard', 'web');
        $permissionNames = self::allPermissionNames();
        $timestamp = now();
        $existingNames = Permission::query()
            ->where('guard_name', $guardName)
            ->whereIn('name', $permissionNames)
            ->pluck('name')
            ->all();
        $existingLookup = array_fill_keys($existingNames, true);
        $rows = collect($permissionNames)
            ->reject(fn (string $permissionName): bool => isset($existingLookup[$permissionName]))
            ->map(fn (string $permissionName): array => [
                'name' => $permissionName,
                'guard_name' => $guardName,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->values()
            ->all();

        if ($rows !== []) {
            Permission::query()->insertOrIgnore($rows);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        self::$cachedExistingPermissionLookup = null;

        return $permissionNames;
    }

    /**
     * List all permission names discovered from routes + feature actions + custom entries.
     *
     * @return array<int, string>
     */
    public static function allPermissionNames(): array
    {
        $routePermissions = self::routePermissionNames();
        $featurePermissions = self::featurePermissionNamesFromRoutes($routePermissions);
        $livewireFeaturePermissions = self::featurePermissionNamesFromLivewireComponents();

        $customPermissions = collect(config('acl.custom_permissions', []))
            ->filter(fn (mixed $permission): bool => is_string($permission) && $permission !== '');

        return collect($routePermissions)
            ->merge($featurePermissions)
            ->merge($livewireFeaturePermissions)
            ->merge($customPermissions)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function routePermissionNames(): array
    {
        if (self::$cachedRoutePermissions !== null) {
            return self::$cachedRoutePermissions;
        }

        self::$cachedRoutePermissions = collect(Route::getRoutes())
            ->filter(fn (IlluminateRoute $route): bool => self::isProtectedRoute($route))
            ->map(fn (IlluminateRoute $route): string => (string) $route->getName())
            ->unique()
            ->sort()
            ->values()
            ->all();

        self::$cachedRouteLookup = collect(self::$cachedRoutePermissions)
            ->mapWithKeys(fn (string $permission): array => [$permission => true])
            ->all();

        return self::$cachedRoutePermissions;
    }

    /**
     * Functional permissions that can also authorize route actions.
     *
     * @return array<int, string>
     */
    public static function featurePermissionsForRoute(string $routePermission): array
    {
        if ($routePermission === '') {
            return [];
        }

        [$moduleKey, $actionKey] = self::splitPermissionName($routePermission);
        $featureAction = self::canonicalFeatureAction($routePermission, $actionKey);
        $windowModuleKey = self::windowModuleForExportRoute($routePermission, $featureAction);

        if ($windowModuleKey !== null) {
            return array_values(array_unique([
                self::featurePermissionName($windowModuleKey, $featureAction),
                self::featurePermissionName($windowModuleKey, 'manage'),
            ]));
        }

        return array_values(array_unique([
            self::featurePermissionName($moduleKey, $featureAction),
            self::featurePermissionName($moduleKey, 'manage'),
        ]));
    }

    /**
     * Permission candidates that can authorize opening a route/window.
     *
     * @return array<int, string>
     */
    public static function authorizationPermissionsForRouteAccess(string $routePermission): array
    {
        if ($routePermission === '') {
            return [];
        }

        if (isset(self::ROUTE_ACCESS_PERMISSION_OVERRIDES[$routePermission])) {
            return array_values(array_unique(self::ROUTE_ACCESS_PERMISSION_OVERRIDES[$routePermission]));
        }

        [$moduleKey, $actionKey] = self::splitPermissionName($routePermission);
        $featureAction = self::canonicalFeatureAction($routePermission, $actionKey);
        $windowModuleKey = self::windowModuleForExportRoute($routePermission, $featureAction);

        if ($windowModuleKey !== null) {
            return array_values(array_unique([
                $routePermission,
                $windowModuleKey,
                ...self::featurePermissionsForRoute($routePermission),
            ]));
        }

        return [$routePermission];
    }

    /**
     * Livewire action permissions used in middleware/hooks.
     *
     * @return array<int, string>
     */
    public static function authorizationPermissionsForLivewireAction(
        string $componentClass,
        string $methodName,
        ?object $component = null,
        bool $includeAmbiguous = false
    ): array {
        // Users checks the selected status action and active window in each method.
        if ($componentClass === \App\Livewire\Users::class
            && in_array($methodName, ['confirmStatusAction', 'applyStatusAction'], true)) {
            return [];
        }

        $targets = self::livewireFeatureTargets($componentClass, $methodName, $component, $includeAmbiguous);

        if ($targets === []) {
            return [];
        }

        $permissions = [];

        foreach ($targets as $target) {
            foreach (self::authorizationPermissionsForModuleAction(
                $target['module'],
                $target['action'],
                false
            ) as $permission) {
                $permissions[] = $permission;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @return array<int, string>
     */
    public static function featurePermissionsForLivewireAction(
        string $componentClass,
        string $methodName,
        ?object $component = null,
        bool $includeAmbiguous = false
    ): array {
        $targets = self::livewireFeatureTargets($componentClass, $methodName, $component, $includeAmbiguous);

        if ($targets === []) {
            return [];
        }

        $permissions = [];

        foreach ($targets as $target) {
            $permissions[] = self::featurePermissionName($target['module'], $target['action']);
            $permissions[] = self::featurePermissionName($target['module'], 'manage');
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Resolve ACL module keys from a Livewire component class/instance.
     *
     * @return array<int, string>
     */
    public static function moduleKeysForLivewireComponent(string $componentClass, ?object $component = null): array
    {
        return self::livewireModulesForComponent($componentClass, $component);
    }

    /**
     * Permission candidates that can authorize a module feature action.
     *
     * @return array<int, string>
     */
    public static function authorizationPermissionsForModuleAction(
        string $moduleKey,
        string $featureAction,
        bool $includeManage = true
    ): array {
        if ($moduleKey === '' || $featureAction === '') {
            return [];
        }

        $permissions = [self::featurePermissionName($moduleKey, $featureAction)];

        if ($includeManage) {
            $permissions[] = self::featurePermissionName($moduleKey, 'manage');
        }

        foreach (self::routePermissionsForModuleAction($moduleKey, $featureAction) as $routePermission) {
            $permissions[] = $routePermission;
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Group permissions by module for role checkbox matrix.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function groupedPermissionsForMatrix(?string $guardName = null): array
    {
        $guardName = $guardName ?: (string) config('auth.defaults.guard', 'web');
        $excludedPermissions = collect(config('acl.excluded_route_permissions', []));

        $permissionNames = Permission::query()
            ->where('guard_name', $guardName)
            ->orderBy('name')
            ->pluck('name')
            ->reject(fn (string $permissionName): bool => $excludedPermissions->contains($permissionName))
            ->reject(fn (string $permissionName): bool => self::shouldHidePermissionFromMatrix($permissionName))
            ->values();

        if ($permissionNames->isEmpty()) {
            $permissionNames = collect(self::syncPermissions($guardName))
                ->reject(fn (string $permissionName): bool => $excludedPermissions->contains($permissionName))
                ->reject(fn (string $permissionName): bool => self::shouldHidePermissionFromMatrix($permissionName))
                ->values();
        }

        $moduleLabels = (array) config('acl.module_labels', []);
        $groups = [];

        foreach ($permissionNames as $permissionName) {
            [$moduleKey, $actionKey] = self::splitPermissionName($permissionName);

            if (! isset($groups[$moduleKey])) {
                $groups[$moduleKey] = [
                    'module_key' => $moduleKey,
                    'module_label' => $moduleLabels[$moduleKey] ?? self::humanize($moduleKey),
                    'permissions' => [],
                ];
            }

            $groups[$moduleKey]['permissions'][] = [
                'name' => $permissionName,
                'action_key' => $actionKey,
                'action_label' => self::actionLabel($permissionName, $actionKey),
                'hint' => self::permissionHint($permissionName, $moduleKey, $actionKey),
                'type' => self::permissionType($permissionName),
                'type_label' => self::permissionTypeLabel($permissionName),
            ];
        }

        ksort($groups);

        return array_values($groups);
    }

    /**
     * Build a readable menu -> submenu -> window -> actions summary.
     *
     * @param  array<int, array<string, mixed>>|null  $permissionGroups
     * @return array<int, array<string, mixed>>
     */
    public static function menuPermissionSummary(?array $permissionGroups = null): array
    {
        $permissionGroups ??= self::groupedPermissionsForMatrix();

        $groupsByModule = collect($permissionGroups)
            ->mapWithKeys(fn (array $group): array => [$group['module_key'] => $group]);

        $summary = [];

        foreach ((array) config('adminlte.menu', []) as $item) {
            $node = self::buildMenuSummaryNode($item, $groupsByModule, true);

            if ($node !== null) {
                $summary[] = $node;
            }
        }

        return $summary;
    }

    /**
     * Check whether a permission exists in cached Spatie registry.
     */
    public static function permissionExists(string $permissionName): bool
    {
        if ($permissionName === '') {
            return false;
        }

        $lookup = self::existingPermissionLookup();

        return isset($lookup[$permissionName]);
    }

    /**
     * @return array<string, bool>
     */
    public static function existingPermissionLookup(): array
    {
        if (self::$cachedExistingPermissionLookup !== null) {
            return self::$cachedExistingPermissionLookup;
        }

        self::$cachedExistingPermissionLookup = app(PermissionRegistrar::class)
            ->getPermissions()
            ->pluck('name')
            ->mapWithKeys(fn (string $permissionName): array => [$permissionName => true])
            ->all();

        return self::$cachedExistingPermissionLookup;
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public static function existingPermissionsFrom(array $permissions): array
    {
        if ($permissions === []) {
            return [];
        }

        $lookup = self::existingPermissionLookup();

        return array_values(array_filter(
            array_unique($permissions),
            fn (string $permissionName): bool => isset($lookup[$permissionName])
        ));
    }

    /**
     * @return array{0:string,1:string}
     */
    public static function splitPermissionName(string $permissionName): array
    {
        $segments = explode('.', $permissionName);

        if (($segments[0] ?? '') === 'feature' && count($segments) >= 3) {
            $actionKey = (string) array_pop($segments);
            array_shift($segments);
            $moduleKey = implode('.', $segments);

            return [$moduleKey, $actionKey];
        }

        $moduleKey = $segments[0] ?? $permissionName;

        if ($moduleKey === 'api' && isset($segments[1])) {
            $moduleKey = 'api.'.$segments[1];
        }

        $actionKey = count($segments) > 1 ? (string) end($segments) : 'access';

        return [$moduleKey, $actionKey];
    }

    public static function permissionType(string $permissionName): string
    {
        if (str_starts_with($permissionName, 'feature.')) {
            return 'feature';
        }

        if (self::isRoutePermission($permissionName)) {
            return 'route';
        }

        return 'custom';
    }

    public static function permissionTypeLabel(string $permissionName): string
    {
        return match (self::permissionType($permissionName)) {
            'feature' => 'Boton/Funcionalidad',
            'route' => 'Ruta/Ventana',
            default => 'Personalizado',
        };
    }

    /**
     * @param  array<int, string>  $routePermissions
     * @return array<int, string>
     */
    private static function featurePermissionNamesFromRoutes(array $routePermissions): array
    {
        $featurePermissions = [];

        foreach ($routePermissions as $routePermission) {
            foreach (self::featurePermissionsForRoute($routePermission) as $featurePermission) {
                $featurePermissions[] = $featurePermission;
            }
        }

        return collect($featurePermissions)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function featurePermissionNamesFromLivewireComponents(): array
    {
        if (self::$cachedLivewireFeaturePermissions !== null) {
            return self::$cachedLivewireFeaturePermissions;
        }

        $permissions = [];

        foreach (self::livewireComponentClasses() as $componentClass) {
            $reflection = new ReflectionClass($componentClass);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->class !== $reflection->getName()) {
                    continue;
                }

                foreach (self::featurePermissionsForLivewireAction(
                    $componentClass,
                    $method->getName(),
                    null,
                    true
                ) as $permissionName) {
                    $permissions[] = $permissionName;
                }
            }
        }

        self::$cachedLivewireFeaturePermissions = collect($permissions)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return self::$cachedLivewireFeaturePermissions;
    }

    /**
     * @return array<int, class-string>
     */
    private static function livewireComponentClasses(): array
    {
        $files = glob(app_path('Livewire/*.php')) ?: [];

        return collect($files)
            ->map(fn (string $file): string => 'App\\Livewire\\'.pathinfo($file, PATHINFO_FILENAME))
            ->filter(fn (string $class): bool => class_exists($class))
            ->filter(fn (string $class): bool => is_subclass_of($class, LivewireComponent::class))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{module:string,action:string}>
     */
    private static function livewireFeatureTargets(
        string $componentClass,
        string $methodName,
        ?object $component = null,
        bool $includeAmbiguous = false
    ): array {
        $componentBaseName = class_basename($componentClass);
        $normalizedMethod = strtolower(trim((string) Str::of($methodName)->replaceMatches('/[^a-z0-9]/', '')));

        if (
            isset(self::LIVEWIRE_METHOD_TARGET_OVERRIDES[$componentBaseName][$normalizedMethod])
            && self::LIVEWIRE_METHOD_TARGET_OVERRIDES[$componentBaseName][$normalizedMethod] !== []
        ) {
            return self::resolveExplicitLivewireTargets(
                $componentBaseName,
                self::LIVEWIRE_METHOD_TARGET_OVERRIDES[$componentBaseName][$normalizedMethod],
                $component
            );
        }

        $actions = self::livewireFeatureActionsForMethod($methodName, $component, $includeAmbiguous);

        if ($actions === []) {
            return [];
        }

        $modules = self::livewireModulesForComponent($componentClass, $component);

        if ($modules === []) {
            return [];
        }

        $targets = [];

        foreach ($modules as $moduleKey) {
            foreach ($actions as $action) {
                $targets[] = [
                    'module' => $moduleKey,
                    'action' => $action,
                ];
            }
        }

        return $targets;
    }

    /**
     * @return array<int, string>
     */
    private static function livewireModulesForComponent(string $componentClass, ?object $component = null): array
    {
        $baseName = class_basename($componentClass);

        if ($baseName === 'EventosTabla') {
            return self::eventosTablaModules($component);
        }

        $windowModules = self::windowRouteModulesForComponent($baseName, $component);

        if ($windowModules !== []) {
            return $windowModules;
        }

        if (isset(self::LIVEWIRE_COMPONENT_MODULES[$baseName])) {
            return [self::LIVEWIRE_COMPONENT_MODULES[$baseName]];
        }

        $fallbackModule = Str::kebab(Str::pluralStudly($baseName));

        return [$fallbackModule];
    }

    /**
     * @return array<int, string>
     */
    private static function windowRouteModulesForComponent(string $baseName, ?object $component = null): array
    {
        if ($baseName === 'EventosTabla') {
            if ($component && property_exists($component, 'tipo')) {
                $tipo = strtolower(trim((string) $component->tipo));

                if (isset(self::EVENTOS_TABLA_ROUTE_MODULES[$tipo])) {
                    return [self::EVENTOS_TABLA_ROUTE_MODULES[$tipo]];
                }
            }

            return array_values(array_unique(array_values(self::EVENTOS_TABLA_ROUTE_MODULES)));
        }

        $map = self::WINDOW_ROUTE_MODULES[$baseName] ?? [];

        if ($map === []) {
            return [];
        }

        if ($component && property_exists($component, 'mode')) {
            $mode = strtolower(trim((string) $component->mode));

            if (isset($map[$mode])) {
                return [$map[$mode]];
            }
        }

        return array_values(array_unique(array_values($map)));
    }

    /**
     * @param  array<int, array{module:string,action:string}>  $targets
     * @return array<int, array{module:string,action:string}>
     */
    private static function resolveExplicitLivewireTargets(string $componentBaseName, array $targets, ?object $component = null): array
    {
        $currentWindowModules = self::windowRouteModulesForComponent($componentBaseName, $component);
        $currentWindowModule = $currentWindowModules[0] ?? null;
        $resolvedTargets = [];

        foreach ($targets as $target) {
            $module = (string) ($target['module'] ?? '');
            $action = (string) ($target['action'] ?? '');

            if ($module === '' || $action === '') {
                continue;
            }

            if (
                $componentBaseName === 'EventosTabla'
                && $currentWindowModule !== null
                && str_starts_with($module, 'eventos-')
            ) {
                $module = $currentWindowModule;
            }

            if (
                $currentWindowModule !== null
                && str_contains($module, '.')
                && isset(self::WINDOW_ROUTE_MODULES[$componentBaseName])
                && in_array($module, self::WINDOW_ROUTE_MODULES[$componentBaseName], true)
                && ! in_array($module, $currentWindowModules, true)
            ) {
                continue;
            }

            $resolvedTargets[] = [
                'module' => $module,
                'action' => $action,
            ];
        }

        return array_values(array_unique($resolvedTargets, SORT_REGULAR));
    }

    /**
     * @return array<int, string>
     */
    private static function eventosTablaModules(?object $component = null): array
    {
        if ($component && property_exists($component, 'tipo')) {
            $tipo = strtolower(trim((string) $component->tipo));

            if (isset(self::EVENTOS_TABLA_TIPO_MODULES[$tipo])) {
                return [self::EVENTOS_TABLA_TIPO_MODULES[$tipo]];
            }
        }

        return collect(self::EVENTOS_TABLA_TIPO_MODULES)
            ->values()
            ->push('eventos')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function livewireFeatureActionsForMethod(
        string $methodName,
        ?object $component = null,
        bool $includeAmbiguous = false
    ): array {
        $method = strtolower(trim($methodName));
        $normalized = (string) Str::of($method)->replaceMatches('/[^a-z0-9]/', '');

        if ($normalized === '' || str_starts_with($normalized, '__')) {
            return [];
        }

        if (in_array($normalized, ['render', 'rendered', 'mount', 'hydrate', 'boot', 'destroy'], true)) {
            return [];
        }

        if (
            str_starts_with($normalized, 'updated')
            || str_starts_with($normalized, 'updating')
            || str_starts_with($normalized, 'reset')
            || str_starts_with($normalized, 'search')
            || str_starts_with($normalized, 'get')
            || str_starts_with($normalized, 'set')
            || str_starts_with($normalized, 'toggle')
            || str_starts_with($normalized, 'change')
        ) {
            return [];
        }

        if ($normalized === 'applystatusaction') {
            if ($includeAmbiguous || ! $component || ! property_exists($component, 'statusAction')) {
                return ['delete', 'restore'];
            }

            $statusAction = strtolower(trim((string) $component->statusAction));

            return match ($statusAction) {
                'delete' => ['delete'],
                'restore' => ['restore'],
                default => ['manage'],
            };
        }

        if ($normalized === 'saveconfirmed') {
            if ($includeAmbiguous) {
                return ['create', 'edit'];
            }

            if ($component && property_exists($component, 'editingId') && ! empty($component->editingId)) {
                return ['edit'];
            }

            return ['create'];
        }

        if (isset(self::LIVEWIRE_METHOD_ACTION_OVERRIDES[$normalized])) {
            return [self::LIVEWIRE_METHOD_ACTION_OVERRIDES[$normalized]];
        }

        if (str_starts_with($normalized, 'opencreate') || str_starts_with($normalized, 'create')) {
            return ['create'];
        }

        if (
            str_starts_with($normalized, 'openedit')
            || str_starts_with($normalized, 'edit')
            || str_contains($normalized, 'password')
        ) {
            return ['edit'];
        }

        if (str_contains($normalized, 'reencaminar')) {
            return ['reencaminar'];
        }

        if (self::containsAny($normalized, ['delete', 'destroy', 'baja'])) {
            return ['delete'];
        }

        if (self::containsAny($normalized, ['restore', 'restaur', 'alta', 'reapertura', 'volverapertura'])) {
            return ['restore'];
        }

        if (self::containsAny($normalized, ['excel', 'pdf', 'export', 'download'])) {
            return ['export'];
        }

        if (str_contains($normalized, 'import')) {
            return ['import'];
        }

        if (self::containsAny($normalized, ['boleta', 'imprimir', 'reimprimir', 'manifiesto', 'print'])) {
            return ['print'];
        }

        if (self::containsAny($normalized, ['reporte', 'report'])) {
            return ['report'];
        }

        if (self::containsAny($normalized, ['entrega', 'deliver'])) {
            return ['deliver'];
        }

        if (self::containsAny($normalized, ['confirm', 'admit', 'intervencion', 'intervenir'])) {
            return ['confirm'];
        }

        if (self::containsAny($normalized, ['asign', 'assign', 'mandar', 'despach', 'recibir', 'batch', 'enqueue', 'devolver'])) {
            return ['assign'];
        }

        if (
            str_starts_with($normalized, 'save')
            || str_starts_with($normalized, 'guardar')
            || str_starts_with($normalized, 'registrar')
            || str_starts_with($normalized, 'ejecutar')
        ) {
            if (self::containsAny($normalized, ['confirm'])) {
                return ['confirm'];
            }

            if (str_contains($normalized, 'reencaminar')) {
                return ['reencaminar'];
            }

            if (self::containsAny($normalized, ['peso'])) {
                return ['edit'];
            }

            if ($includeAmbiguous) {
                return ['create', 'edit'];
            }

            if ($component && property_exists($component, 'editingId') && ! empty($component->editingId)) {
                return ['edit'];
            }

            return ['create'];
        }

        if (str_starts_with($normalized, 'open')) {
            if (str_contains($normalized, 'entrega')) {
                return ['deliver'];
            }

            if (self::containsAny($normalized, ['admit', 'intervencion'])) {
                return ['confirm'];
            }

            if (self::containsAny($normalized, ['regional', 'recibir', 'contrato', 'peso'])) {
                return ['assign'];
            }
        }

        return [];
    }

    /**
     * @return array<int, string>
     */
    private static function routePermissionsForModuleAction(string $moduleKey, string $featureAction): array
    {
        $moduleRoutes = collect(self::routePermissionNames())
            ->filter(fn (string $routePermission): bool => $routePermission === $moduleKey || str_starts_with($routePermission, $moduleKey.'.'))
            ->values();

        if ($moduleRoutes->isEmpty()) {
            return [];
        }

        if ($featureAction === 'manage') {
            return $moduleRoutes->all();
        }

        return $moduleRoutes
            ->filter(function (string $routePermission) use ($featureAction): bool {
                [, $actionKey] = self::splitPermissionName($routePermission);

                return self::canonicalFeatureAction($routePermission, $actionKey) === $featureAction;
            })
            ->values()
            ->all();
    }

    private static function windowModuleForExportRoute(string $routePermission, string $featureAction): ?string
    {
        if (isset(self::ROUTE_FEATURE_WINDOW_MODULES[$routePermission])) {
            return self::ROUTE_FEATURE_WINDOW_MODULES[$routePermission];
        }

        if ($featureAction !== 'export') {
            return null;
        }

        return self::EXPORT_ROUTE_WINDOW_MODULES[$routePermission] ?? null;
    }

    private static function featurePermissionName(string $moduleKey, string $featureAction): string
    {
        return 'feature.'.$moduleKey.'.'.$featureAction;
    }

    private static function isRoutePermission(string $permissionName): bool
    {
        if (self::$cachedRouteLookup === null) {
            self::routePermissionNames();
        }

        return isset(self::$cachedRouteLookup[$permissionName]);
    }

    private static function canonicalFeatureAction(string $routePermission, string $actionKey): string
    {
        if (isset(self::FEATURE_ACTION_FROM_ROUTE[$actionKey])) {
            return self::FEATURE_ACTION_FROM_ROUTE[$actionKey];
        }

        if (str_contains($routePermission, '.')) {
            return 'manage';
        }

        return 'view';
    }

    private static function isProtectedRoute(IlluminateRoute $route): bool
    {
        $name = $route->getName();

        if (! is_string($name) || $name === '') {
            return false;
        }

        if (in_array($name, (array) config('acl.excluded_route_permissions', []), true)) {
            return false;
        }

        $middlewares = $route->gatherMiddleware();

        return collect($middlewares)->contains(function (string $middleware): bool {
            return $middleware === 'auth' || str_starts_with($middleware, 'auth:');
        });
    }

    private static function actionLabel(string $permissionName, string $actionKey): string
    {
        $specialLabels = [
            'internacional.menu' => 'Acceso: Menú Internacional',
            'internacional.menu.mi-almacen.recibir-destino' => 'Submenú: Mi Almacén · Recibir paquetes en destino',
            'internacional.menu.mi-almacen.por-entregar' => 'Submenú: Mi Almacén · Por entregar',
            'internacional.menu.mis-paquetes.asignados-a-mi' => 'Submenú: Mis paquetes · Asignados a mí',
            'internacional.menu.mis-paquetes.entregados-por-mi' => 'Submenú: Mis paquetes · Entregados por mí',
            'internacional.menu.recibir-abrir-saca' => 'Submenú: Recibir y abrir saca',
            'internacional.menu.clasificar-despachar' => 'Submenú: Clasificar y despachar',
            'internacional.menu.rezago-devoluciones' => 'Submenú: Rezago y devoluciones',
            'internacional.menu.todos-paquetes' => 'Submenú: Todos los paquetes',
            'internacional.menu.entregados-oficina' => 'Submenú: Entregados en la oficina',
            'internacional.postal-shopper' => 'Acceso: Postal Shopper',
            'eventos-postal-shopper.index' => 'Acceso: Eventos Postal Shopper',
            'mis-ventas.kardex' => 'Ventana: Kardex personal',
            'mis-ventas.kardex-regional' => 'Ventana: Kardex por Sucursal',
            'paquetes-ems.todos' => 'Acceso: Todos los paquetes EMS, contratos y Delivery Express',
            'delivery-express.paquetes-faro.index' => 'Acceso: Control de paquetes - Faro',
            'control-paquetes.contratos.index' => 'Acceso: Control de paquetes - Contratos',
            'control-paquetes.ems.index' => 'Acceso: Control de paquetes - EMS',
            'control-paquetes.postal-shopper.index' => 'Acceso: Control de paquetes - Postal Shopper',
            'internacional.section' => 'Acceso: Secciones de Internacional',
            'internacional.warehouse' => 'Acceso: Almacén internacional',
            'internacional.selection.add' => 'Botón: Agregar entrega a la bandeja',
            'internacional.selection.remove' => 'Botón: Quitar entrega de la bandeja',
            'internacional.operate' => 'Botón: Registrar entrega internacional',
            'internacional.workflow.selection.add' => 'Botón: Agregar paquete al recorrido',
            'internacional.workflow.selection.remove' => 'Botón: Quitar paquete del recorrido',
            'internacional.workflow.operate' => 'Botón: Confirmar paso del recorrido',
            'paquetes-contrato.gestor' => 'Ventana: Gestor',
            'feature.paquetes-ordinarios.restore' => 'Botones: Alta y Devolver',
            'feature.paquetes-ordinarios.print' => 'Botones: Reimprimir',
            'feature.paquetes-certificados.assign' => 'Botones: Alta/Devuelto a ventanilla',
            'feature.paquetes-certificados.export' => 'Boton: Reimprimir PDF',
            'feature.paquetes-ordinarios.index.create' => 'Boton: Nuevo',
            'feature.paquetes-ordinarios.index.assign' => 'Boton: Despachar',
            'feature.paquetes-ordinarios.index.delete' => 'Boton: Borrar',
            'feature.paquetes-ordinarios.almacen.create' => 'Boton: Nuevo',
            'feature.paquetes-ordinarios.almacen.assign' => 'Boton: Recibir paquetes',
            'feature.paquetes-ordinarios.almacen.dropoff' => 'Boton: Baja de paquetes',
            'feature.paquetes-ordinarios.almacen.rezago' => 'Boton: Enviar a rezago',
            'feature.paquetes-ordinarios.despacho.restore' => 'Boton: Devolver a clasificacion',
            'feature.paquetes-ordinarios.despacho.print' => 'Boton: Reimprimir manifiesto',
            'feature.paquetes-ordinarios.entregado.restore' => 'Boton: Alta',
            'feature.paquetes-ordinarios.entregado.print' => 'Boton: Reimprimir formulario',
            'feature.paquetes-ordinarios.rezago.restore' => 'Boton: Devolver a almacen',
            'feature.paquetes-certificados.almacen.create' => 'Boton: Nuevo',
            'feature.paquetes-certificados.almacen.dropoff' => 'Boton: Baja',
            'feature.paquetes-certificados.almacen.rezago' => 'Boton: Rezago',
            'feature.paquetes-certificados.inventario.assign' => 'Boton: Alta a ventanilla',
            'feature.paquetes-certificados.inventario.export' => 'Boton: Reimprimir PDF',
            'feature.paquetes-certificados.rezago.assign' => 'Boton: Devuelto a ventanilla',
            'feature.paquetes-ems.index.create' => 'Boton: Nuevo',
            'feature.paquetes-ems.index.assign' => 'Boton: Generados hoy / Mandar seleccionados',
            'feature.paquetes-ems.index.delete' => 'Boton: Eliminar',
            'feature.paquetes-ems.index.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.solicitudes.index.create' => 'Boton: Nuevo',
            'feature.paquetes-ems.solicitudes.index.assign' => 'Boton: Mandar a ALMACEN',
            'feature.paquetes-ems.solicitudes.index.print' => 'Boton: Ticket',
            'feature.malencaminados.create' => 'Boton: Guardar malencaminado',
            'feature.malencaminados.edit' => 'Boton: Editar observacion',
            'feature.malencaminados.delete' => 'Boton: Eliminar registro',
            'feature.malencaminados.report' => 'Boton: Ver reporte / Generar reporte',
            'feature.malencaminados.export' => 'Boton: Exportar PDF',
            'feature.dashboard.facturacion' => 'Boton: Acceso rapido Facturacion',
            'facturacion.mode.efectivo' => 'Boton: Factura electronica / efectivo',
            'facturacion.mode.qr_factura' => 'Boton: QR + factura',
            'facturacion.mode.tarjeta_nfc' => 'Habilitacion por rol y permiso individual: Tarjeta NFC + factura',
            'facturacion.mode.qr_solo' => 'Boton: QR solo pago',
            'feature.conciliacion.conciliaciones.conciliar' => 'Botón 1: Subir o editar Excel/PDF',
            'feature.conciliacion.conciliaciones.conciliado' => 'Botón 2: Marcar Conciliado',
            'feature.conciliacion.conciliaciones.por-cobrar' => 'Botón 3: Por cobrar / Asociar factura',
            'feature.conciliacion.conciliaciones.pago-recibido' => 'Botón 4: Pago recibido / Subir PDF',
            'feature.conciliacion.conciliaciones.confirmacion-pago' => 'Botón 5: Confirmación de pago',
            'feature.conciliacion.conciliaciones.editar' => 'Botón: Editar información cargada',
            'alertas-empresa.index' => 'Ventana: Alertas para empresas',
            'solicitudes-cambio.index' => 'Ventana: Solicitar cambios',
            'sistemas.metricas-uso.index' => 'Ventana: Métricas de uso del sistema',
            'sistemas.metricas-uso.pdf' => 'Exportar métricas de uso a PDF',
            'sistemas.metricas-uso.excel' => 'Exportar métricas de uso a Excel',
            'sistemas.metricas-uso.powerpoint' => 'Exportar métricas de uso a PowerPoint',
            'feature.solicitudes-cambio.create' => 'Registrar solicitudes de cambios',
            'feature.solicitudes-cambio.manage' => 'Consultar solicitudes de todos los usuarios',
            'alertas-empresa.store' => 'Accion: Enviar alerta',
            'alertas-empresa.approve' => 'Accion: Corregir, aprobar y publicar alerta',
            'alertas-empresa.portada' => 'Accion: Ver portada de alerta',
            'alertas-empresa.pdf' => 'Accion: Ver PDF de alerta',
            'alertas-empresa.read' => 'Accion: Confirmar lectura de alerta',
            'feature.alertas-empresa.view' => 'Boton: Ver alertas',
            'feature.alertas-empresa.create' => 'Boton: Mandar alerta',
            'feature.alertas-empresa.edit' => 'Editar alertas en cualquier estado',
            'feature.alertas-empresa.approve' => 'Boton: Corregir y aprobar publicación',
            'feature.alertas-empresa.readers' => 'Boton: Ver usuarios que marcaron visto',
            'feature.alertas-empresa.print-readers' => 'Boton: Imprimir reporte de vistas (PDF)',
            'feature.alertas-empresa.delete' => 'Eliminar alertas en cualquier estado',
            'feature.alertas-empresa.delete-pending' => 'Eliminar solo alertas pendientes de aprobación',
            'feature.alertas-empresa.export' => 'Boton: Ver PDF adjunto',
            'feature.alertas-empresa.manage' => 'Acciones generales de alertas',
            'dashboard.dir-operaciones' => 'Reportes Ejecutivos: Operaciones',
            'dashboard.dir-comercial' => 'Reportes Ejecutivos: Comercial',
            'dashboard.conciliacion' => 'Menu: Conciliación',
            'dashboard.conciliacion.facturado' => 'Ventana: Facturado de contratos',
            'dashboard.conciliacion.empresas-paquetes' => 'Ventana: Empresas paquetes',
            'dashboard.conciliacion.conciliaciones' => 'Ventana: Conciliaciones por empresa y mes',
            'dashboard.dir-financiera' => 'Reportes Ejecutivos: Financiera',
            'dashboard.financiera.flujo-cajero' => 'Ventana: Ingresos',
            'dashboard.financiera.flujo-cajero.movimiento.cobro-realizado' => 'Acción: Marcar movimiento cobrado en Ingresos',
            'dashboard.financiera.flujo-cajero.movimiento.devolver-por-cobrar' => 'Acción: Devolver movimiento a Por cobrar en Ingresos',
            'dashboard.financiera.flujo-cajero.pdf' => 'Exportar PDF: Reporte ejecutivo de Ingresos',
            'dashboard.financiera.ingresos-ventanillas' => 'Ventana: Ingresos Ventanillas',
            'dashboard.financiera.ingresos-ventanillas.movimiento.cobro-realizado' => 'Acción: Marcar movimiento cobrado en Ingresos Ventanillas',
            'dashboard.financiera.ingresos-ventanillas.movimiento.devolver-por-cobrar' => 'Acción: Devolver movimiento a Por cobrar en Ingresos Ventanillas',
            'dashboard.financiera.ingresos-ventanillas.movimientos.cobro-realizado' => 'Accion: Marcar varios movimientos cobrados en Ingresos Ventanillas',
            'dashboard.financiera.ingresos-ventanillas.pdf' => 'Exportar PDF: Reporte ejecutivo de Ingresos Ventanillas',
            'dashboard.financiera.ingresos-ventanillas.detalle' => 'Detalle modal: Ingresos Ventanillas',
            'dashboard.financiera.ventas-servicios.detalle' => 'Detalle modal: Ingresos',
            'dashboard.flujo-paqueteria' => 'Ventana: Flujo de paqueteria',
            'dashboard.flujo-paqueteria.excel' => 'Exportar Excel: Flujo de paqueteria',
            'dashboard.flujo-paqueteria.pdf' => 'Exportar PDF: Flujo de paqueteria',
            'reportes.operacion-regional' => 'Ventana: Operación regional',
            'feature.reportes.operacion-regional.search' => 'Botón: Aplicar filtros',
            'feature.reportes.operacion-regional.export-pdf' => 'Botón: Descargar PDF',
            'feature.reportes.operacion-regional.export-excel' => 'Botón: Descargar Excel',
            'reportes.pendientes-entrega' => 'Ventana: Pendientes de entrega',
            'feature.reportes.pendientes-entrega.search' => 'Botón: Aplicar filtros',
            'feature.reportes.pendientes-entrega.export-pdf' => 'Botón: Descargar PDF',
            'feature.reportes.pendientes-entrega.export-excel' => 'Botón: Descargar Excel',
            'dashboard.envios-oficiales' => 'Ventana: Envios Oficiales',
            'dashboard.reimprimir-cn33' => 'Ventana: Reimprimir CN-33',
            'dashboard.reimprimir-cn33.pdf' => 'Exportar PDF: Reimprimir CN-33',
            'dashboard.reimprimir-cn33.despacho-excel' => 'Exportar Excel despacho: Reimprimir CN-33',
            'dashboard.reimprimir-cn33.excel' => 'Exportar Excel contrato: Reimprimir CN-33',
            'dashboard.generacion-cn' => 'Ventana: Generacion de CN',
            'dashboard.generacion-cn.pdf' => 'Generar PDF: Hoja de ruta CN',
            'dashboard.marbetes' => 'Ventana: Marbetes CN 35',
            'dashboard.marbetes.pdf' => 'Generar PDF: Marbete CN 35',
            'dashboard.comercial.rendimiento-servicios' => 'Ventana: Rendimiento Servicios',
            'dashboard.comercial.rendimiento-servicios.excel' => 'Exportar Excel: Rendimiento Servicios',
            'dashboard.comercial.rendimiento-servicios.pdf' => 'Exportar PDF: Rendimiento Servicios',
            'dashboard.financiera.panel' => 'Menu: Panel Financiero',
            'dashboard.financiera.presupuesto' => 'Menu: Presupuesto Institucional',
            'dashboard.financiera.ingresos-egresos' => 'Menu: Ingresos y Egresos',
            'dashboard.financiera.cuentas-cobrar' => 'Menu: Cuentas por Cobrar',
            'dashboard.financiera.indicadores' => 'Menu: Indicadores Financieros',
            'feature.paquetes-ems.almacen.create' => 'Boton: Nuevo',
            'feature.paquetes-ems.almacen.edit' => 'Boton: Editar',
            'feature.paquetes-ems.almacen.assign' => 'Boton: Acciones generales de movimiento',
            'feature.paquetes-ems.almacen.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.almacen.restore' => 'Boton: Devolver a admisiones',
            'feature.paquetes-ems.almacen.registercontract' => 'Boton: Registrar contrato',
            'feature.paquetes-ems.almacen.weighcontract' => 'Boton: Anadir peso contrato',
            'feature.paquetes-ems.almacen.weightiktoker' => 'Boton: Asignar peso a Delivery Express',
            'feature.paquetes-ems.almacen.sendventanilla' => 'Boton: Enviar a ventanilla EMS',
            'feature.paquetes-ems.almacen.sendregional' => 'Boton: Manda a regional',
            'feature.paquetes-ems.almacen.reprintcn33' => 'Boton: Reimprimir CN-33',
            'feature.paquetes-ems.encargado.cancel' => 'Boton: Envio cancelado',
            'feature.paquetes-ems.encargado.returnorigin' => 'Boton: Devuelto a almacen origen',
            'feature.paquetes-ems.encargado.returndestination' => 'Boton: Devuelto a almacen destino',
            'feature.paquetes-ems.encargado.returnwindow' => 'Boton: Devuelto a ventanilla',
            'feature.paquetes-ems.encargado.updateweight' => 'Boton: Guardar peso',
            'feature.paquetes-ems.encargado.changecartero' => 'Boton: Cambiar cartero',
            'feature.paquetes-ems.encargado.removecartero' => 'Boton: Quitar cartero',
            'feature.paquetes-ems.encargado.print' => 'Boton: Reimprimir',
            'feature.paquetes-ems.contrato-rapido.create.create' => 'Boton: Anadir a prelista / Duplicar',
            'feature.paquetes-ems.contrato-rapido.create.save' => 'Boton: Guardar todos',
            'feature.paquetes-ems.contrato-rapido.create.delete' => 'Boton: Quitar de prelista',
            'feature.paquetes-ems.ventanilla.deliver' => 'Boton: Entregar seleccionados',
            'feature.paquetes-ems.ventanilla.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.devolucion.deliver' => 'Boton: Devolver seleccionados',
            'feature.paquetes-ems.devolucion.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.recibir-regional.assign' => 'Boton: Recibir regional',
            'feature.paquetes-ems.recibir-regional.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.en-transito.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-ems.en-transito.reprintcn33' => 'Boton: Reimprimir CN-33',
            'feature.paquetes-ems.entregados.deliver' => 'Boton: Entregar envio no registrado',
            'feature.paquetes-ems.entregados.print' => 'Boton: Reimprimir boleta',
            'feature.paquetes-contrato.index.create' => 'Boton: Crear sin tarifa',
            'feature.paquetes-contrato.index.manage' => 'Boton: Crear con tarifa',
            'feature.paquetes-contrato.index.report' => 'Boton: Imprimir generados hoy',
            'feature.paquetes-contrato.index.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.mis-paquetes.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.gestor.search' => 'Botones: Buscar y limpiar',
            'feature.paquetes-contrato.gestor.view' => 'Botones: Rastreo y ver imagen',
            'feature.paquetes-contrato.gestor.export' => 'Boton: Descargar imagen',
            'feature.paquetes-contrato.gestor.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.gestor.report' => 'Boton: Descargar reporte PDF',
            'empresa.guias.index' => 'Ventana: Guías Empresa',
            'feature.empresa.guias.index.search' => 'Botones: Filtrar y limpiar',
            'feature.empresa.guias.index.export' => 'Boton: Descargar reporte Excel',
            'feature.empresa.guias.index.view' => 'Boton: Rastreo',
            'feature.empresa.guias.index.print' => 'Boton: Imprimir guia',
            'feature.paquetes-contrato.almacen.report' => 'Boton: Imprimir generados hoy',
            'feature.paquetes-contrato.almacen.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.recoger-envios.assign' => 'Boton: Mandar seleccionados a almacen',
            'feature.paquetes-contrato.recoger-envios.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.cartero.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.create.create' => 'Boton: Guardar contrato',
            'feature.paquetes-contrato.create.manage' => 'Boton: Guardar envio frecuente',
            'feature.paquetes-contrato.create-con-tarifa.create' => 'Boton: Guardar contrato con tarifa',
            'feature.paquetes-contrato.entregados.print' => 'Boton: Reimprimir rotulo',
            'feature.paquetes-contrato.entregados.export' => 'Boton: Descargar imagen',
            'feature.users.empresas.create' => 'Boton: Nuevo usuario empresa',
            'feature.users.empresas.edit' => 'Botones: Editar y cambiar contrasena',
            'feature.users.empresas.delete' => 'Boton: Dar de baja usuario empresa',
            'feature.users.empresas.restore' => 'Boton: Reactivar usuario empresa',
            'feature.users.empresas.export' => 'Botones: Excel y PDF',
            'feature.users.empresas.manage' => 'Botones: Administrar usuarios empresa',
            'feature.empresas.create' => 'Boton: Nuevo',
            'feature.empresas.edit' => 'Boton: Editar',
            'feature.empresas.history' => 'Boton: Añadir a historial',
            'feature.empresas.delete' => 'Boton: Eliminar',
            'feature.empresas.import' => 'Boton: Importar Excel',
            'feature.empresas.export' => 'Boton: Plantilla Excel / Reporte PDF',
            'feature.empresas.historial.search' => 'Botones: Buscar y limpiar historial',
            'feature.empresas.historial.view-pdf' => 'Boton: Ver PDF historico',
            'feature.codigo-empresa.create' => 'Boton: Nuevo',
            'feature.codigo-empresa.edit' => 'Boton: Editar',
            'feature.codigo-empresa.delete' => 'Boton: Eliminar',
            'feature.codigo-empresa.manage' => 'Boton: Ejecutar',
            'feature.carteros.distribucion.assign' => 'Boton: Asignar',
            'feature.carteros.distribucion.selfassign' => 'Boton: Autoasignarme',
            'feature.carteros.cartero.guide' => 'Boton: Mandar provincia',
            'feature.carteros.cartero.province' => 'Boton: Mostrar provincias',
            'feature.carteros.cartero.deliver' => 'Boton: Abrir entrega',
            'feature.carteros.cartero.returnwindow' => 'Boton: Devolver a ventanilla',
            'feature.carteros.devolucion.restore' => 'Boton: Recuperar',
            'feature.carteros.entrega.deliver' => 'Boton: Confirmar entrega',
            'feature.carteros.entrega.attempt' => 'Boton: Agregar intento',
            'feature.carteros.asignados.change' => 'Boton: Cambiar cartero',
            'feature.carteros.asignados.unassign' => 'Boton: Desasignar',
            'feature.carteros.asignados.report' => 'Boton: Generar reporte',
            'feature.tarifa-contrato.report' => 'Boton: Generar reporte',
            'feature.bitacoras.index.create' => 'Boton: Nuevo',
            'feature.bitacoras.index.save' => 'Boton: Guardar bitacora',
            'feature.bitacoras.index.edit' => 'Boton: Editar',
            'feature.bitacoras.index.delete' => 'Boton: Eliminar',
            'feature.bitacoras.index.export' => 'Boton: Exportar reporte',
            'feature.bitacoras.create.create' => 'Boton: Abrir formulario nuevo',
            'feature.bitacoras.create.save' => 'Boton: Guardar bitacora',
            'feature.eventos-ems.index.create' => 'Boton: Nuevo registro EMS',
            'feature.eventos-ems.index.edit' => 'Boton: Editar registro EMS',
            'feature.eventos-ems.index.delete' => 'Boton: Eliminar registro EMS',
            'feature.eventos-postal-shopper.index.create' => 'Boton: Nuevo registro Postal Shopper',
            'feature.eventos-postal-shopper.index.edit' => 'Boton: Editar registro Postal Shopper',
            'feature.eventos-postal-shopper.index.delete' => 'Boton: Eliminar registro Postal Shopper',
            'feature.eventos-contrato.index.create' => 'Boton: Nuevo registro Contrato',
            'feature.eventos-contrato.index.edit' => 'Boton: Editar registro Contrato',
            'feature.eventos-contrato.index.delete' => 'Boton: Eliminar registro Contrato',
            'feature.eventos-tiktoker.index.create' => 'Boton: Nuevo registro Delivery Express',
            'feature.eventos-tiktoker.index.edit' => 'Boton: Editar registro Delivery Express',
            'feature.eventos-tiktoker.index.delete' => 'Boton: Eliminar registro Delivery Express',
            'feature.servicios.create' => 'Boton: Nuevo servicio / Guardar servicio',
            'feature.servicios.edit' => 'Boton: Editar servicio / Guardar cambios',
            'feature.servicios.delete' => 'Boton: Dar de baja servicio',
            'feature.sucursales.create' => 'Boton: Nueva sucursal / Guardar sucursal',
            'feature.sucursales.edit' => 'Boton: Editar sucursal / Guardar cambios',
            'feature.sucursales.delete' => 'Boton: Dar de baja sucursal',
            'feature.despachos.abiertos.create' => 'Boton: Nuevo despacho',
            'feature.despachos.abiertos.edit' => 'Boton: Editar despacho',
            'feature.despachos.abiertos.delete' => 'Boton: Eliminar despacho',
            'feature.despachos.abiertos.opensacas' => 'Boton: Abrir sacas',
            'feature.despachos.abiertos.confirm' => 'Boton: Enviar a expedicion',
            'feature.despachos.abiertos.restore' => 'Boton: Reapertura de saca',
            'feature.despachos.expedicion.print' => 'Boton: Reimprimir CN',
            'feature.despachos.expedicion.confirm' => 'Boton: Intervenir despacho',
            'feature.despachos.expedicion.restore' => 'Boton: Volver a apertura',
            'feature.despachos.expedicion.edit' => 'Boton: Registrar intervencion',
            'feature.despachos.admitidos.assign' => 'Boton: Buscar/quitar receptaculos',
            'feature.despachos.admitidos.confirm' => 'Boton: Admitir despachos',
            'feature.sacas.index.create' => 'Boton: Nueva saca',
            'feature.sacas.index.edit' => 'Boton: Editar saca',
            'feature.sacas.index.delete' => 'Boton: Eliminar saca',
            'feature.sacas.index.assign' => 'Boton: Armar lista de sacas',
            'feature.sacas.index.confirm' => 'Boton: Cerrar despacho',
        ];

        if (isset($specialLabels[$permissionName])) {
            return $specialLabels[$permissionName];
        }

        $permissionType = self::permissionType($permissionName);

        if ($permissionType === 'feature') {
            return self::FEATURE_ACTION_LABELS[$actionKey] ?? ('Boton: '.self::humanize($actionKey));
        }

        if ($permissionType === 'custom') {
            return 'Funcionalidad: '.self::humanize($actionKey);
        }

        if (isset(self::ACTION_LABELS[$actionKey])) {
            return self::ACTION_LABELS[$actionKey];
        }

        if (str_ends_with($permissionName, '.pdf')) {
            return 'Exportar PDF';
        }

        if (str_ends_with($permissionName, '.excel')) {
            return 'Exportar Excel';
        }

        return 'Acceso: '.self::humanize($actionKey);
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $groupsByModule
     * @return array<string, mixed>|null
     */
    private static function buildMenuSummaryNode(array $item, $groupsByModule, bool $isTopLevel = false): ?array
    {
        if (isset($item['header']) || isset($item['type'])) {
            return null;
        }

        $label = trim((string) ($item['text'] ?? ''));
        $submenu = $item['submenu'] ?? null;
        $accessPermissions = self::menuItemAccessPermissions($item, $groupsByModule);

        if (is_array($submenu) && $submenu !== []) {
            $children = collect($submenu)
                ->map(fn (array $child): ?array => self::buildMenuSummaryNode($child, $groupsByModule, false))
                ->filter()
                ->values()
                ->all();

            if ($children === [] && $accessPermissions === []) {
                return null;
            }

            return [
                'label' => $label !== '' ? $label : 'Menu',
                'level' => $isTopLevel ? 'tab' : 'submenu',
                'access_permissions' => $accessPermissions,
                'children' => $children,
            ];
        }

        $url = trim((string) ($item['url'] ?? ''));
        $routeName = self::resolveRouteNameFromMenuUrl($url);

        if ($routeName === null) {
            return null;
        }

        [$moduleKey] = self::splitPermissionName($routeName);
        $group = $groupsByModule->get($moduleKey);
        $windowFeatureGroup = $groupsByModule->get($routeName);
        $overrideFeatureModule = self::WINDOW_FEATURE_MODULE_OVERRIDES[$routeName] ?? null;
        $overrideFeatureGroup = $overrideFeatureModule !== null
            ? $groupsByModule->get($overrideFeatureModule)
            : null;

        $routePermission = null;
        $featurePermissions = [];

        if (is_array($group)) {
            $routePermission = collect($group['permissions'] ?? [])->firstWhere('name', $routeName);
        }

        $featurePermissions = collect(array_merge(
            (array) ($group['permissions'] ?? []),
            (array) ($windowFeatureGroup['permissions'] ?? []),
            (array) ($overrideFeatureGroup['permissions'] ?? [])
        ))
            ->unique(fn (array $permission): string => (string) ($permission['name'] ?? ''))
            ->filter(function (array $permission) use ($routeName): bool {
                if (($permission['type'] ?? null) !== 'feature') {
                    return false;
                }

                return self::isSupportedWindowFeaturePermission(
                    (string) ($permission['name'] ?? ''),
                    $routeName
                );
            })
            ->sortBy(function (array $permission) use ($routeName): int {
                [, $actionKey] = self::splitPermissionName((string) ($permission['name'] ?? ''));
                $position = array_search($actionKey, self::WINDOW_FEATURE_ALLOWLIST[$routeName] ?? [], true);

                return $position === false ? PHP_INT_MAX : $position;
            })
            ->values()
            ->all();

        $moduleLabels = (array) config('acl.module_labels', []);

        return [
            'label' => $label !== '' ? $label : $routeName,
            'level' => 'window',
            'route' => $routePermission,
            'route_name' => $routeName,
            'module_key' => $moduleKey,
            'module_label' => is_array($windowFeatureGroup)
                ? ($windowFeatureGroup['module_label'] ?? self::humanize($routeName))
                : ($moduleLabels[$routeName] ?? (is_array($group) ? ($group['module_label'] ?? self::humanize($moduleKey)) : self::humanize($moduleKey))),
            'actions' => $featurePermissions,
        ];
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $groupsByModule
     * @return array<int, array<string, mixed>>
     */
    private static function menuItemAccessPermissions(array $item, $groupsByModule): array
    {
        $can = $item['can'] ?? null;
        $permissionNames = collect(is_array($can) ? $can : [$can])
            ->filter(fn (mixed $permissionName): bool => is_string($permissionName) && trim($permissionName) !== '')
            ->map(fn (string $permissionName): string => trim($permissionName))
            ->unique()
            ->values();

        if ($permissionNames->isEmpty()) {
            return [];
        }

        return $permissionNames
            ->map(function (string $permissionName) use ($groupsByModule): ?array {
                [$moduleKey] = self::splitPermissionName($permissionName);
                $group = $groupsByModule->get($moduleKey);

                if (! is_array($group)) {
                    return null;
                }

                return collect($group['permissions'] ?? [])
                    ->firstWhere('name', $permissionName);
            })
            ->filter()
            ->values()
            ->all();
    }

    private static function resolveRouteNameFromMenuUrl(string $url): ?string
    {
        if (
            $url === ''
            || str_starts_with($url, 'http://')
            || str_starts_with($url, 'https://')
            || str_starts_with($url, '#')
            || str_starts_with($url, 'mailto:')
            || str_starts_with($url, 'tel:')
        ) {
            return null;
        }

        $path = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');

        if ($path === '') {
            return null;
        }

        try {
            $route = Route::getRoutes()->match(Request::create('/'.$path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        $name = $route->getName();

        return is_string($name) && $name !== '' ? $name : null;
    }

    private static function permissionHint(string $permissionName, string $moduleKey, string $actionKey): ?string
    {
        $specialHints = [
            'internacional.menu' => 'Permite ver el menú Internacional. También debe asignarse el permiso de cada submenú al que tendrá acceso el rol.',
            'internacional.menu.mi-almacen.recibir-destino' => 'Permite abrir Recibir paquetes en destino y sus operaciones autorizadas.',
            'internacional.menu.mi-almacen.por-entregar' => 'Permite abrir Por entregar y sus operaciones autorizadas.',
            'internacional.menu.mis-paquetes.asignados-a-mi' => 'Permite abrir los paquetes asignados al usuario y sus operaciones autorizadas.',
            'internacional.menu.mis-paquetes.entregados-por-mi' => 'Permite consultar los paquetes entregados por el usuario.',
            'internacional.menu.recibir-abrir-saca' => 'Permite recibir y abrir sacas, registrar paquetes de la saca y sus devoluciones de Aduana.',
            'internacional.menu.clasificar-despachar' => 'Permite clasificar paquetes, definir su destino y asociarlos a sacas nacionales.',
            'internacional.menu.rezago-devoluciones' => 'Permite consultar rezago y devoluciones internacionales.',
            'internacional.menu.todos-paquetes' => 'Permite consultar todos los paquetes internacionales asociados a la oficina.',
            'internacional.menu.entregados-oficina' => 'Permite consultar paquetes entregados en la oficina.',
            'internacional.postal-shopper' => 'Permite abrir Postal Shopper y registrar envíos en su prelista.',
            'paquetes-ems.todos' => 'Controla el acceso al listado de consulta de EMS, contratos y Delivery Express.',
            'delivery-express.paquetes-faro.index' => 'Permite consultar el resumen, filtrar envios y ver los detalles y facturas de Faro en Control de paquetes.',
            'control-paquetes.contratos.index' => 'Permite consultar el resumen, filtrar envios y ver los detalles de Contratos en Control de paquetes.',
            'control-paquetes.ems.index' => 'Permite consultar el resumen, filtrar envios y ver los detalles de EMS en Control de paquetes.',
            'control-paquetes.postal-shopper.index' => 'Permite consultar y filtrar envíos Postal Shopper en Control de paquetes.',
            'eventos-postal-shopper.index' => 'Permite consultar y administrar los eventos de paquetes Postal Shopper.',
            'internacional.section' => 'Controla el acceso a las ventanas de recorrido nacional, rezago y consulta de paquetes internacionales.',
            'internacional.warehouse' => 'Controla el acceso a las vistas de entregas del Almacén internacional.',
            'internacional.selection.add' => 'Controla agregar paquetes a la bandeja de entregas internacionales.',
            'internacional.selection.remove' => 'Controla quitar paquetes de la bandeja de entregas internacionales.',
            'internacional.operate' => 'Controla el registro de entregas internacionales en SITRA.',
            'internacional.workflow.selection.add' => 'Controla agregar paquetes a la bandeja del paso de recorrido nacional.',
            'internacional.workflow.selection.remove' => 'Controla quitar paquetes de la bandeja del paso de recorrido nacional.',
            'internacional.workflow.operate' => 'Controla la confirmación de movimientos del recorrido nacional en SITRA.',
            'paquetes-contrato.gestor' => 'Controla el acceso a la ventana Gestor desde el menu Paquetes Contratos.',
            'feature.paquetes-ordinarios.restore' => 'Controla los botones Alta en Entregado, Devolver en Rezago y Devolver en Despacho.',
            'feature.paquetes-ordinarios.print' => 'Controla Reimprimir manifiesto en Despacho y Reimprimir formulario en Entregado.',
            'feature.paquetes-ordinarios.assign' => 'Controla Recibir paquetes y Despachar en Ordinarios.',
            'feature.paquetes-certificados.assign' => 'Controla los botones Alta y Devuelto a ventanilla en Inventario y Rezago.',
            'feature.paquetes-certificados.export' => 'Controla el boton Reimprimir PDF en Inventario.',
            'feature.paquetes-certificados.dropoff' => 'Controla el boton Baja en Almacen.',
            'feature.paquetes-certificados.rezago' => 'Controla el boton Rezago en Almacen.',
            'feature.paquetes-ordinarios.index.create' => 'Controla el boton Nuevo de la ventana Clasificacion.',
            'feature.paquetes-ordinarios.index.assign' => 'Controla el boton Despachar de la ventana Clasificacion.',
            'feature.paquetes-ordinarios.index.delete' => 'Controla el boton Borrar dentro de la ventana Clasificacion.',
            'feature.paquetes-ordinarios.almacen.create' => 'Controla el boton Nuevo en la ventana Almacen.',
            'feature.paquetes-ordinarios.almacen.assign' => 'Controla Recibir paquetes en la ventana Almacen.',
            'feature.paquetes-ordinarios.almacen.dropoff' => 'Controla Baja de paquetes en la ventana Almacen.',
            'feature.paquetes-ordinarios.almacen.rezago' => 'Controla el boton Rezago en la ventana Almacen.',
            'feature.paquetes-ordinarios.despacho.restore' => 'Controla el boton Devolver en la ventana Despacho.',
            'feature.paquetes-ordinarios.despacho.print' => 'Controla Reimprimir manifiesto en la ventana Despacho.',
            'feature.paquetes-ordinarios.entregado.restore' => 'Controla el boton Alta en la ventana Entregado.',
            'feature.paquetes-ordinarios.entregado.print' => 'Controla Reimprimir formulario en la ventana Entregado.',
            'feature.paquetes-ordinarios.rezago.restore' => 'Controla el boton Devolver en la ventana Rezago.',
            'feature.paquetes-certificados.almacen.create' => 'Controla el boton Nuevo en la ventana Almacen.',
            'feature.paquetes-certificados.almacen.dropoff' => 'Controla el boton Baja en la ventana Almacen.',
            'feature.paquetes-certificados.almacen.rezago' => 'Controla el boton Rezago en la ventana Almacen.',
            'feature.paquetes-certificados.inventario.assign' => 'Controla el boton Alta en la ventana Inventario.',
            'feature.paquetes-certificados.inventario.export' => 'Controla Reimprimir PDF en la ventana Inventario.',
            'feature.paquetes-certificados.rezago.assign' => 'Controla el boton Devuelto en la ventana Rezago.',
            'feature.paquetes-ems.index.create' => 'Controla el boton Nuevo dentro de la ventana Admisiones.',
            'feature.paquetes-ems.index.assign' => 'Controla Generados hoy y Mandar seleccionados dentro de la ventana Admisiones.',
            'feature.paquetes-ems.index.delete' => 'Controla el boton Eliminar dentro de la ventana Admisiones.',
            'feature.paquetes-ems.index.print' => 'Controla Reimprimir boleta dentro de la ventana Admisiones.',
            'feature.paquetes-ems.solicitudes.index.create' => 'Controla el boton Nuevo dentro de la ventana Solicitudes EMS.',
            'feature.paquetes-ems.solicitudes.index.assign' => 'Controla el boton Mandar a ALMACEN dentro de la ventana Solicitudes EMS.',
            'feature.paquetes-ems.solicitudes.index.print' => 'Controla el boton Ticket dentro de la ventana Solicitudes EMS.',
            'feature.malencaminados.create' => 'Controla el boton Guardar Malencaminado dentro de la ventana Malencaminados.',
            'feature.malencaminados.edit' => 'Controla el boton Editar y Guardar cambios de observacion dentro de la ventana Malencaminados.',
            'feature.malencaminados.delete' => 'Controla el boton Eliminar dentro del historial de la ventana Malencaminados.',
            'feature.malencaminados.report' => 'Controla el boton Ver reporte y Generar reporte dentro del modulo Malencaminados.',
            'feature.malencaminados.export' => 'Controla el boton Exportar PDF dentro del reporte de Malencaminados.',
            'feature.dashboard.facturacion' => 'Controla el boton flotante Facturacion del dashboard y sus accesos rapidos a pantallas de tarifas.',
            'facturacion.mode.efectivo' => 'Permite emitir directamente la factura electronica, registrada como pago en efectivo y sin QR.',
            'facturacion.mode.qr_factura' => 'Permite cobrar por QR Qhantuy y emitir la factura electronica cuando se confirme el pago.',
            'facturacion.mode.tarjeta_nfc' => 'El rol puede habilitar Tarjeta NFC; cada cajero tambien debe tener el permiso individual para cobrar con tarjeta y emitir factura al confirmar el pago.',
            'facturacion.mode.qr_solo' => 'Permite cobrar por QR sin emitir automaticamente una factura electronica.',
            'feature.conciliacion.conciliaciones.conciliar' => 'Permite subir y reemplazar el documento Excel o PDF del paso 1 solamente antes de marcar Conciliado.',
            'feature.conciliacion.conciliaciones.conciliado' => 'Permite aprobar el documento y marcar la empresa como Conciliada en el paso 2.',
            'feature.conciliacion.conciliaciones.por-cobrar' => 'Permite consultar la API y asociar una factura en el paso 3.',
            'feature.conciliacion.conciliaciones.pago-recibido' => 'Permite registrar Pago recibido y subir o reemplazar su PDF en el paso 4.',
            'feature.conciliacion.conciliaciones.confirmacion-pago' => 'Permite confirmar definitivamente el pago en el paso 5.',
            'feature.conciliacion.conciliaciones.editar' => 'Permite abrir Editar. El documento del paso 1 queda bloqueado después de marcar Conciliado.',
            'alertas-empresa.index' => 'Permite abrir la ventana Mandar alertas desde Paquetes Contratos.',
            'solicitudes-cambio.index' => 'Permite abrir Solicitar cambios y consultar las fichas propias.',
            'sistemas.metricas-uso.index' => 'Permite consultar las métricas de actividad del sistema y sus rankings.',
            'sistemas.metricas-uso.pdf' => 'Permite descargar el reporte filtrado de métricas de uso en PDF.',
            'sistemas.metricas-uso.excel' => 'Permite descargar el reporte filtrado de métricas de uso en Excel.',
            'sistemas.metricas-uso.powerpoint' => 'Permite descargar el reporte filtrado de métricas de uso en PowerPoint.',
            'feature.solicitudes-cambio.create' => 'Permite registrar una nueva ficha de requerimiento de sistemas.',
            'feature.solicitudes-cambio.manage' => 'Permite consultar solicitudes de todos los usuarios y acceder al panel de métricas de uso. Requiere acceso al área de Sistemas.',
            'alertas-empresa.store' => 'Permite guardar y enviar una alerta a los perfiles de empresa seleccionados.',
            'alertas-empresa.approve' => 'Permite corregir y aprobar una alerta pendiente antes de publicarla.',
            'alertas-empresa.portada' => 'Permite visualizar la imagen de portada de una alerta recibida.',
            'alertas-empresa.pdf' => 'Permite abrir el documento PDF adjunto a una alerta.',
            'alertas-empresa.read' => 'Permite al usuario destinatario marcar una alerta como vista.',
            'feature.alertas-empresa.view' => 'Controla la visualizacion de alertas dentro del modulo.',
            'feature.alertas-empresa.create' => 'Controla el boton Mandar alerta, el modal y el boton Enviar alerta.',
            'feature.alertas-empresa.edit' => 'Permite editar el contenido, los destinatarios, los archivos y el vencimiento de alertas pendientes y publicadas.',
            'feature.alertas-empresa.approve' => 'Controla el boton y el modal para corregir, aprobar y publicar una alerta pendiente.',
            'feature.alertas-empresa.readers' => 'Controla el boton y el modal con los usuarios que marcaron una alerta como vista.',
            'feature.alertas-empresa.print-readers' => 'Permite descargar e imprimir el reporte PDF de vistas, agrupado por empresa y usuario. Se configura independientemente del permiso para ver las vistas.',
            'feature.alertas-empresa.delete' => 'Permite eliminar alertas pendientes y publicadas.',
            'feature.alertas-empresa.delete-pending' => 'Permite eliminar una alerta mientras esté pendiente de aprobación.',
            'feature.alertas-empresa.export' => 'Controla el boton Ver PDF dentro del historial de alertas.',
            'feature.alertas-empresa.manage' => 'Agrupa las acciones generales del modulo Alertas para empresas.',
            'dashboard.dir-operaciones' => 'Controla la visibilidad de los reportes ejecutivos de Operaciones.',
            'dashboard.dir-comercial' => 'Controla la visibilidad de los reportes ejecutivos de Comercial.',
            'dashboard.conciliacion' => 'Controla la visibilidad del menú Conciliación en la barra lateral.',
            'dashboard.conciliacion.facturado' => 'Controla el acceso a la tabla Facturado de contratos.',
            'dashboard.conciliacion.empresas-paquetes' => 'Controla el acceso al resumen de paquetes por empresa.',
            'dashboard.dir-financiera' => 'Controla la visibilidad de los reportes ejecutivos de Financiera.',
            'dashboard.financiera.flujo-cajero' => 'Controla el acceso al reporte de ventas por cajero de Dir. Financiera.',
            'dashboard.financiera.flujo-cajero.movimiento.cobro-realizado' => 'Controla el registro individual de cobros realizados desde Ingresos.',
            'dashboard.financiera.flujo-cajero.movimiento.devolver-por-cobrar' => 'Controla la devolucion individual de cobros a Por cobrar desde Ingresos.',
            'dashboard.financiera.flujo-cajero.pdf' => 'Controla la descarga del reporte ejecutivo PDF de Ingresos.',
            'dashboard.financiera.ingresos-ventanillas' => 'Controla el acceso al reporte independiente de ingresos de ventanillas.',
            'dashboard.financiera.ingresos-ventanillas.movimiento.cobro-realizado' => 'Controla el registro individual de cobros en Ingresos Ventanillas.',
            'dashboard.financiera.ingresos-ventanillas.movimiento.devolver-por-cobrar' => 'Controla la devolución individual de cobros a Por cobrar en Ingresos Ventanillas.',
            'dashboard.financiera.ingresos-ventanillas.pdf' => 'Controla la descarga del reporte PDF de Ingresos Ventanillas.',
            'dashboard.financiera.ingresos-ventanillas.detalle' => 'Controla el acceso al detalle de movimientos de Ingresos Ventanillas.',
            'dashboard.financiera.ventas-servicios.detalle' => 'Controla el acceso al detalle modal de movimientos desde Ingresos.',
            'dashboard.flujo-paqueteria' => 'Controla el acceso a la ventana Flujo de paqueteria.',
            'dashboard.flujo-paqueteria.excel' => 'Controla la exportacion Excel de Flujo de paqueteria.',
            'dashboard.flujo-paqueteria.pdf' => 'Controla la exportacion PDF de Flujo de paqueteria.',
            'dashboard.envios-oficiales' => 'Controla el acceso a la ventana Envios Oficiales dentro del menu Dir. Operaciones.',
            'dashboard.reimprimir-cn33' => 'Controla el acceso a la ventana Reimprimir CN-33.',
            'dashboard.reimprimir-cn33.pdf' => 'Controla la exportacion PDF desde Reimprimir CN-33.',
            'dashboard.reimprimir-cn33.despacho-excel' => 'Controla la exportacion Excel de despachos desde Reimprimir CN-33.',
            'dashboard.reimprimir-cn33.excel' => 'Controla la exportacion Excel por contrato desde Reimprimir CN-33.',
            'dashboard.generacion-cn' => 'Controla el acceso a la ventana Generacion de CN.',
            'dashboard.generacion-cn.pdf' => 'Controla la generacion de la hoja de ruta CN en PDF.',
            'dashboard.marbetes' => 'Controla el acceso a la ventana de marbetes CN 35.',
            'dashboard.marbetes.pdf' => 'Controla la generacion de marbetes CN 35 en PDF.',
            'dashboard.comercial.rendimiento-servicios' => 'Controla el acceso a la ventana Rendimiento Servicios de Dir. Comercial.',
            'dashboard.comercial.rendimiento-servicios.excel' => 'Controla la exportacion Excel de Rendimiento Servicios.',
            'dashboard.comercial.rendimiento-servicios.pdf' => 'Controla la exportacion PDF de Rendimiento Servicios.',
            'dashboard.financiera.panel' => 'Controla la visibilidad del acceso Panel Financiero.',
            'dashboard.financiera.presupuesto' => 'Controla la visibilidad del acceso Presupuesto Institucional.',
            'dashboard.financiera.ingresos-egresos' => 'Controla la visibilidad del acceso Ingresos y Egresos.',
            'dashboard.financiera.cuentas-cobrar' => 'Controla la visibilidad del acceso Cuentas por Cobrar.',
            'dashboard.financiera.indicadores' => 'Controla la visibilidad del acceso Indicadores Financieros.',
            'feature.paquetes-ems.almacen.create' => 'Controla solo el boton Nuevo dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.edit' => 'Controla solo el boton Editar dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.assign' => 'Controla acciones generales de movimiento heredadas dentro de Almacen EMS.',
            'feature.paquetes-ems.almacen.print' => 'Controla solo Reimprimir boleta dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.restore' => 'Controla Devolver a admisiones dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.registercontract' => 'Controla el boton Registrar contrato dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.weighcontract' => 'Controla el boton Anadir peso contrato y su modal dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.weightiktoker' => 'Controla el boton Asignar peso a Delivery Express y su modal dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.sendventanilla' => 'Controla el boton Enviar a ventanilla EMS dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.sendregional' => 'Controla el boton Manda a regional y su modal dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.almacen.reprintcn33' => 'Controla el boton Reimprimir CN-33 dentro de la ventana Almacen EMS.',
            'feature.paquetes-ems.encargado.cancel' => 'Controla el boton Envio cancelado dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.returnorigin' => 'Controla el boton Devuelto a almacen origen dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.returndestination' => 'Controla el boton Devuelto a almacen destino dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.returnwindow' => 'Controla el boton Devuelto a ventanilla dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.updateweight' => 'Controla el cambio de peso y el boton Guardar dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.changecartero' => 'Controla el boton Cambiar cartero dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.removecartero' => 'Controla el boton Quitar cartero dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.encargado.print' => 'Controla el boton Reimprimir dentro de la ventana Encargado EMS.',
            'feature.paquetes-ems.contrato-rapido.create.create' => 'Controla Anadir a prelista y el boton Duplicar dentro del submenu Registro rapido contrato.',
            'feature.paquetes-ems.contrato-rapido.create.save' => 'Controla el boton Guardar todos dentro del submenu Registro rapido contrato.',
            'feature.paquetes-ems.contrato-rapido.create.delete' => 'Controla Quitar dentro del submenu Registro rapido contrato.',
            'feature.paquetes-ems.ventanilla.deliver' => 'Controla Entregar seleccionados dentro de la ventana Ventanilla EMS.',
            'feature.paquetes-ems.ventanilla.print' => 'Controla Reimprimir boleta dentro de la ventana Ventanilla EMS.',
            'feature.paquetes-ems.devolucion.deliver' => 'Controla Devolver seleccionados dentro de la ventana Devolver paquetes.',
            'feature.paquetes-ems.devolucion.print' => 'Controla Reimprimir boleta dentro de la ventana Devolver paquetes.',
            'feature.paquetes-ems.recibir-regional.assign' => 'Controla Recibir dentro de la ventana Recibir regional.',
            'feature.paquetes-ems.recibir-regional.print' => 'Controla Reimprimir boleta dentro de la ventana Recibir regional.',
            'feature.paquetes-ems.en-transito.print' => 'Controla Reimprimir boleta dentro de la ventana En transito.',
            'feature.paquetes-ems.en-transito.reprintcn33' => 'Controla el boton Reimprimir CN-33 del detalle de codigo especial dentro de la ventana En transito.',
            'feature.paquetes-ems.entregados.deliver' => 'Controla Entregar envio no registrado dentro de la ventana EMS entregados.',
            'feature.paquetes-ems.entregados.print' => 'Controla Reimprimir boleta dentro de la ventana EMS entregados.',
            'feature.paquetes-contrato.index.create' => 'Controla el boton Crear sin tarifa dentro de Gestion contratos.',
            'feature.paquetes-contrato.index.manage' => 'Controla el boton Crear con tarifa dentro de Gestion contratos.',
            'feature.paquetes-contrato.index.report' => 'Controla el boton Imprimir generados hoy dentro de Gestion contratos.',
            'feature.paquetes-contrato.index.print' => 'Controla Reimprimir rotulo dentro de Gestion contratos.',
            'feature.paquetes-contrato.mis-paquetes.print' => 'Controla Reimprimir rotulo dentro de Todos mis paquetes.',
            'feature.paquetes-contrato.gestor.search' => 'Controla los botones Buscar y Limpiar dentro de Gestor.',
            'feature.paquetes-contrato.gestor.view' => 'Controla Rastreo y Ver imagen dentro de Gestor.',
            'feature.paquetes-contrato.gestor.export' => 'Controla Descargar imagen dentro de Gestor.',
            'feature.paquetes-contrato.gestor.print' => 'Controla Reimprimir rotulo dentro de Gestor.',
            'feature.paquetes-contrato.gestor.report' => 'Controla Descargar PDF dentro de Gestor.',
            'empresa.guias.index' => 'Controla el acceso a la ventana Guías Empresa desde el menú Empresa.',
            'feature.empresa.guias.index.search' => 'Controla los botones Filtrar y Limpiar dentro de Guías Empresa.',
            'feature.empresa.guias.index.export' => 'Controla el botón Descargar reporte Excel dentro de Guías Empresa.',
            'feature.empresa.guias.index.view' => 'Controla el botón Rastreo dentro de Guías Empresa.',
            'feature.empresa.guias.index.print' => 'Controla el botón Imprimir guía dentro de Guías Empresa.',
            'feature.paquetes-contrato.almacen.report' => 'Controla el boton Imprimir generados hoy dentro de Almacen contratos.',
            'feature.paquetes-contrato.almacen.print' => 'Controla Reimprimir rotulo dentro de Almacen contratos.',
            'feature.paquetes-contrato.recoger-envios.assign' => 'Controla Mandar seleccionados a ALMACEN dentro de Recoger envios contratos.',
            'feature.paquetes-contrato.recoger-envios.print' => 'Controla Reimprimir rotulo dentro de Recoger envios contratos.',
            'feature.paquetes-contrato.cartero.print' => 'Controla Reimprimir rotulo dentro de Cartero contratos.',
            'feature.paquetes-contrato.create.create' => 'Controla el boton Guardar contrato dentro de Crear contrato.',
            'feature.paquetes-contrato.create.manage' => 'Controla el boton Guardar envio frecuente dentro de Crear contrato.',
            'feature.paquetes-contrato.create-con-tarifa.create' => 'Controla el boton Guardar contrato con tarifa dentro de Crear con tarifa.',
            'feature.paquetes-contrato.entregados.print' => 'Controla Reimprimir rotulo dentro de Contratos entregados.',
            'feature.paquetes-contrato.entregados.export' => 'Controla Descargar imagen dentro de Contratos entregados.',
            'feature.empresas.create' => 'Controla el boton Nuevo dentro de la ventana Empresas.',
            'feature.empresas.edit' => 'Controla el boton Editar dentro de la ventana Empresas.',
            'feature.empresas.history' => 'Controla el boton Añadir a historial dentro de la ventana Empresas.',
            'feature.empresas.delete' => 'Controla el boton Eliminar dentro de la ventana Empresas.',
            'feature.empresas.import' => 'Controla el boton Importar Excel y la carga del archivo dentro de la ventana Empresas.',
            'feature.empresas.export' => 'Controla los botones Plantilla Excel y Reporte PDF dentro de la ventana Empresas.',
            'empresas.historial.index' => 'Controla el acceso a la ventana Historial de empresas.',
            'feature.empresas.historial.search' => 'Controla los botones Buscar y Limpiar dentro de Historial de empresas.',
            'feature.empresas.historial.view-pdf' => 'Controla el boton Ver PDF dentro de Historial de empresas.',
            'feature.codigo-empresa.create' => 'Controla el boton Nuevo dentro de la ventana Generar codigos.',
            'feature.codigo-empresa.edit' => 'Controla el boton Editar dentro de la ventana Generar codigos.',
            'feature.codigo-empresa.delete' => 'Controla el boton Eliminar dentro de la ventana Generar codigos.',
            'feature.codigo-empresa.manage' => 'Controla el boton Ejecutar dentro de la ventana Generar codigos.',
            'feature.carteros.distribucion.assign' => 'Controla el boton Asignar en la ventana Distribucion.',
            'feature.carteros.distribucion.selfassign' => 'Controla la autoasignacion de paquetes al usuario actual en la ventana Distribucion.',
            'feature.carteros.cartero.guide' => 'Controla Mandar provincia y Guardar guia dentro de la ventana Cartero.',
            'feature.carteros.cartero.province' => 'Controla el boton Mostrar provincias dentro de la ventana Cartero.',
            'feature.carteros.cartero.deliver' => 'Controla el boton Entregar correspondencia dentro de la ventana Cartero.',
            'feature.carteros.cartero.returnwindow' => 'Controla el boton Devolver a ventanilla dentro de la ventana Cartero.',
            'feature.carteros.devolucion.restore' => 'Controla el boton Recuperar dentro de la ventana Devolucion.',
            'feature.carteros.entrega.deliver' => 'Controla el boton Confirmar entrega dentro de la ventana Entrega.',
            'feature.carteros.entrega.attempt' => 'Controla el boton Agregar intento dentro de la ventana Entrega.',
            'feature.carteros.asignados.change' => 'Controla el boton Cambiar cartero dentro de la ventana Asignados.',
            'feature.carteros.asignados.unassign' => 'Controla el boton Desasignar dentro de la ventana Asignados.',
            'feature.carteros.asignados.report' => 'Controla el boton Generar reporte historico dentro de la ventana Asignados.',
            'feature.tarifa-contrato.report' => 'Controla el boton Generar reporte dentro de Tarifa contrato.',
            'feature.eventos-ems.index.create' => 'Controla el boton Nuevo y Crear dentro de la ventana Eventos EMS.',
            'feature.eventos-ems.index.edit' => 'Controla el boton Editar y Guardar cambios dentro de la ventana Eventos EMS.',
            'feature.eventos-ems.index.delete' => 'Controla el boton Eliminar dentro de la ventana Eventos EMS.',
            'feature.eventos-postal-shopper.index.create' => 'Controla el boton Nuevo y Crear dentro de la ventana Eventos Postal Shopper.',
            'feature.eventos-postal-shopper.index.edit' => 'Controla el boton Editar y Guardar cambios dentro de la ventana Eventos Postal Shopper.',
            'feature.eventos-postal-shopper.index.delete' => 'Controla el boton Eliminar dentro de la ventana Eventos Postal Shopper.',
            'feature.eventos-contrato.index.create' => 'Controla el boton Nuevo y Crear dentro de la ventana Eventos Contrato.',
            'feature.eventos-contrato.index.edit' => 'Controla el boton Editar y Guardar cambios dentro de la ventana Eventos Contrato.',
            'feature.eventos-contrato.index.delete' => 'Controla el boton Eliminar dentro de la ventana Eventos Contrato.',
            'feature.eventos-tiktoker.index.create' => 'Controla el boton Nuevo y Crear dentro de la ventana Eventos Delivery Express.',
            'feature.eventos-tiktoker.index.edit' => 'Controla el boton Editar y Guardar cambios dentro de la ventana Eventos Delivery Express.',
            'feature.eventos-tiktoker.index.delete' => 'Controla el boton Eliminar dentro de la ventana Eventos Delivery Express.',
            'feature.servicios.create' => 'Controla el boton Crear Nuevo y Guardar dentro del modulo Servicios.',
            'feature.servicios.edit' => 'Controla el boton Editar y Guardar cambios dentro del modulo Servicios.',
            'feature.servicios.delete' => 'Controla el boton Dar de baja dentro del modulo Servicios.',
            'feature.sucursales.create' => 'Controla el boton Crear Nuevo y Guardar dentro del modulo Sucursales.',
            'feature.sucursales.edit' => 'Controla el boton Editar y Guardar cambios dentro del modulo Sucursales.',
            'feature.sucursales.delete' => 'Controla el boton Dar de baja dentro del modulo Sucursales.',
            'feature.despachos.abiertos.create' => 'Controla el boton Nuevo en la ventana Despachos abiertos.',
            'feature.despachos.abiertos.edit' => 'Controla el boton Editar en la ventana Despachos abiertos.',
            'feature.despachos.abiertos.delete' => 'Controla el boton Eliminar en la ventana Despachos abiertos.',
            'feature.despachos.abiertos.opensacas' => 'Controla solo el boton Abrir sacas desde la ventana Despachos abiertos.',
            'feature.despachos.abiertos.confirm' => 'Controla el boton Enviar a expedicion y su impresion automatica.',
            'feature.despachos.abiertos.restore' => 'Controla el boton Reapertura de saca en la ventana Despachos abiertos.',
            'feature.despachos.expedicion.print' => 'Controla el boton Reimprimir CN dentro de la ventana Despachos expedicion.',
            'feature.despachos.expedicion.confirm' => 'Controla el boton Intervenir despacho dentro de la ventana Despachos expedicion.',
            'feature.despachos.expedicion.restore' => 'Controla el boton Volver a apertura dentro de la ventana Despachos expedicion.',
            'feature.despachos.expedicion.edit' => 'Controla Abrir modal y Guardar intervencion dentro de la ventana Despachos expedicion.',
            'feature.despachos.admitidos.assign' => 'Controla Buscar sacas, escaneo y Quitar receptaculos dentro de la ventana Despachos admitidos.',
            'feature.despachos.admitidos.confirm' => 'Controla Abrir el modal Admitir despachos y el boton Recibir despachos.',
            'feature.sacas.index.create' => 'Controla el boton Nuevo y Crear dentro de la ventana Sacas.',
            'feature.sacas.index.edit' => 'Controla el boton Editar y Guardar cambios dentro de la ventana Sacas.',
            'feature.sacas.index.delete' => 'Controla el boton Eliminar dentro de la ventana Sacas.',
            'feature.sacas.index.assign' => 'Controla seleccionar cod especial, Anadir a la lista y Quitar filas dentro de la ventana Sacas.',
            'feature.sacas.index.confirm' => 'Controla el boton Cerrar despacho dentro de la ventana Sacas.',
        ];

        if (isset($specialHints[$permissionName])) {
            return $specialHints[$permissionName];
        }

        if (self::permissionType($permissionName) === 'route') {
            return 'Solo controla la apertura de esta ventana. Los botones se administran aparte.';
        }

        if ($moduleKey !== '' && $actionKey !== '') {
            return 'Controla una accion especifica dentro del modulo '.self::humanize($moduleKey).'.';
        }

        return null;
    }

    private static function humanize(string $value): string
    {
        return Str::headline(str_replace(['.', '-', '_'], ' ', $value));
    }

    private static function shouldHidePermissionFromMatrix(string $permissionName): bool
    {
        if (in_array($permissionName, [
            'alertas-empresa.destroy',
            'alertas-empresa.edit',
            'alertas-empresa.update',
            'facturacion.modes.configured',
            'facturacion.mode.tarjeta_nfc',
        ], true)) {
            return true;
        }

        // These technical route permissions are superseded by the explicit
        // Internacional menu + submenu ACL. Keeping them assignable in the
        // role matrix would suggest they grant access on their own.
        if (
            in_array($permissionName, [
                'internacional.section',
                'internacional.warehouse',
                'internacional.postal-shopper.import',
                'internacional.sacas',
                'internacional.inbound.create',
                'internacional.destination.create',
            ], true)
            || str_starts_with($permissionName, 'internacional.sacas.')
            || str_starts_with($permissionName, 'internacional.my-delivery.')
        ) {
            return true;
        }

        $legacyFeaturePrefixes = [
            'feature.despachos.',
            'feature.paquetes-contrato.',
            'feature.paquetes-ems.',
            'feature.paquetes-ordinarios.',
            'feature.paquetes-certificados.',
            'feature.carteros.',
            'feature.sacas.',
        ];

        foreach ($legacyFeaturePrefixes as $prefix) {
            if (! str_starts_with($permissionName, $prefix)) {
                continue;
            }

            [$moduleKey, $actionKey] = self::splitPermissionName($permissionName);

            if (! str_contains($moduleKey, '.')) {
                return true;
            }

            return ! self::isAllowedFeatureActionForWindow($moduleKey, $actionKey);
        }

        return false;
    }

    private static function isSupportedWindowFeaturePermission(string $permissionName, string $routeName): bool
    {
        [, $actionKey] = self::splitPermissionName($permissionName);

        return self::isAllowedFeatureActionForWindow($routeName, $actionKey);
    }

    private static function isAllowedFeatureActionForWindow(string $routeName, string $actionKey): bool
    {
        $allowedActions = self::WINDOW_FEATURE_ALLOWLIST[$routeName] ?? null;

        if ($allowedActions === null) {
            return true;
        }

        return in_array($actionKey, $allowedActions, true);
    }

    /**
     * @param  array<int, string>  $needles
     */
    private static function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
