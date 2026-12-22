<?php

namespace App\Livewire;

use App\Mail\PaqueteEmsRecibidoMail;
use App\Mail\PaqueteEmsRecibidoDestinoMail;
use App\Mail\PaqueteEmsSalidaRegionalMail;
use App\Models\AppSetting;
use App\Models\Cartero;
use App\Models\CodigoEmpresa;
use App\Models\Destino;
use App\Models\Empresa;
use App\Models\Estado;
use App\Models\Origen;
use App\Models\PaqueteCerti;
use App\Models\PaqueteEms;
use App\Models\PaqueteEmsFormulario;
use App\Models\PaqueteInt;
use App\Models\PaqueteIntPostalShepper;
use App\Models\PaqueteOrdi;
use App\Models\Preregistro;
use App\Models\Recojo as RecojoContrato;
use App\Models\RemitenteEms;
use App\Models\Servicio;
use App\Models\SolicitudCliente;
use App\Models\TarifaContrato;
use App\Models\Tarifario;
use App\Models\TarifarioPadre;
use App\Models\TarifarioVersion;
use App\Models\TarifarioVersionItem;
use App\Models\TarifarioTiktoker;
use App\Support\TiktokerTariffPriceCalculator;
use App\Support\TiktokerEvent;
use App\Support\StoredImage;
use App\Services\FacturacionCartService;
use App\Services\PaqueteEmsFacturacionService;
use App\Services\PackageCancellationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class PaquetesEms extends Component
{
    use WithFileUploads;
    use WithPagination;

    private const EVENTO_ID_PAQUETE_RECIBIDO_CLIENTE = 295;
    private const EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO = 297;
    private const EVENTO_ID_SACA_INTERNA_CREADA_SALIDA = 240;
    private const EVENTO_ID_PAQUETE_ENVIADO_VENTANILLA_EMS = 312;
    private const EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE = 316;
    private const EVENTO_NOMBRE_PAQUETE_ENVIADO_DEVOLUCION = 'PAQUETE DEVUELVO';
    private const SPECIAL_CODE_PREFIX_BY_CITY = [
        'LA PAZ' => 'LPZ',
        'COCHABAMBA' => 'CBB',
        'SANTA CRUZ' => 'SRZ',
        'ORURO' => 'ORU',
        'POTOSI' => 'POI',
        'TARIJA' => 'TJA',
        'CHUQUISACA' => 'SRE',
        'SUCRE' => 'SRE',
        'TRINIDAD' => 'TDD',
        'TRINIDAD' => 'TDD',
        'COBIJA' => 'CIJ',
        'COBIJA' => 'CIJ',
    ];
    public const CREATE_EMS_SPECIAL_SERVICES = ['IDA', 'IDA Y VUELTA'];
    private const EMS_CODE_SERVICE_NAMES = [
        'EMS',
        'EMS_NACIONAL',
        'SUPER_EXPRESS_NACIONAL',
        'EMS_LOCAL_COBERTURA_1',
        'EMS_LOCAL_COBERTURA_2',
        'EMS_LOCAL_COBERTURA_3',
        'EMS_LOCAL_COBERTURA_4',
        'CIUDADES_INTERMEDIAS',
        'TRINIDAD_COBIJA',
        'CIUDADES_INTERMEDIAS_TRINIDAD_COBIJA',
    ];
    private const EMS_CODE_RESET_START = 5000;
    private const EMS_CODE_RESET_MAX_VALID = 999999;
    private const TELEFONO_DESTINATARIO_RECARGO = 1.00;
    private const MODE_ROUTE_PERMISSIONS = [
        'admision' => 'paquetes-ems.index',
        'create_ems' => 'paquetes-ems.create',
        'almacen_ems' => 'paquetes-ems.almacen',
        'ventanilla_ems' => 'paquetes-ems.ventanilla',
        'devolucion_ems' => 'paquetes-ems.devolucion',
        'transito_ems' => 'paquetes-ems.recibir-regional',
        'en_transito_ems' => 'paquetes-ems.en-transito',
    ];
    private const PREVIEW_SELECTIONS = [
        'EMS' => 'selectedPaquetes',
        'INT' => 'selectedPaquetesInt',
        'CONTRATO' => 'selectedContratos',
        'SOLICITUD' => 'selectedSolicitudes',
        'POSTAL_SHOPPER' => 'selectedPostalShopper',
    ];
    private const ALMACEN_EMS_REGISTER_CONTRACT_PERMISSION = 'feature.paquetes-ems.almacen.registercontract';
    private const ALMACEN_EMS_WEIGH_CONTRACT_PERMISSION = 'feature.paquetes-ems.almacen.weighcontract';
    private const ALMACEN_EMS_WEIGH_TIKTOKER_PERMISSION = 'feature.paquetes-ems.almacen.weightiktoker';
    private const ALMACEN_EMS_SEND_VENTANILLA_PERMISSION = 'feature.paquetes-ems.almacen.sendventanilla';
    private const ALMACEN_EMS_SEND_REGIONAL_PERMISSION = 'feature.paquetes-ems.almacen.sendregional';
    private const ALMACEN_EMS_REPRINT_CN33_PERMISSION = 'feature.paquetes-ems.almacen.reprintcn33';
    private const EN_TRANSITO_EMS_REPRINT_CN33_PERMISSION = 'feature.paquetes-ems.en-transito.reprintcn33';
    private const ALMACEN_ADMISIONES_ROUTE_PERMISSION = 'paquetes-ems.almacen-admisiones';
    private const TARIFARIO_PADRE_SETTING = 'ems.tarifario_padre_id';
    private const TARIFARIO_VERSION_SETTING = 'ems.tarifario_version_id';

    #[\Livewire\Attributes\Locked]
    public $mode = 'admision';

    public $tarifarioPadreSeleccionado = '';
    #[\Livewire\Attributes\Locked]
    public $tarifario_version_id = null;
    #[\Livewire\Attributes\Locked]
    public $tarifario_snapshot = null;
    public bool $mostrarConfiguracionTarifario = false;

    public $search = '';
    public $searchQuery = '';
    public $editingId = null;
    public $selectedPaquetes = [];
    public $selectedPaquetesInt = [];
    public $selectedContratos = [];
    public $selectedSolicitudes = [];
    public $selectedPostalShopper = [];
    public $selectedPreviewSearch = '';
    public $selectedPreviewType = 'TODOS';
    public $showSelectedPreview = true;
    public $perPagePaquetes = 25;
    public $perPageContratos = 25;
    public $filtroServicioId = '';
    public $filtroOrigenTransito = '';
    public $filtroDestinoTransito = '';
    public $codEspecialDetalle = '';
    public $codEspecialDetalleRows = [];
    public $almacenEstadoFiltro = 'TODOS';
    public $regionalDestino = '';
    public $regionalProvincia = '';
    public $regionalTransportMode = 'TERRESTRE';
    public $regionalTransportNumber = '';
    public $regionalDestinoContrato = '';
    public $regionalProvinciaContrato = '';
    public $regionalTransportModeContrato = 'TERRESTRE';
    public $regionalTransportNumberContrato = '';
    public $contratoCodigoPeso = '';
    public $contratoPeso = '';
    public $contratoDestino = '';
    public $contratoPesoContratoId = null;
    public $contratoPesoResumen = null;
    public $tiktokerCodigoPeso = '';
    public $tiktokerPeso = '';
    public $tiktokerSolicitudId = null;
    public $tiktokerPesoResumen = null;
    public $registroContratoCodigo = '';
    public $registroContratoOrigen = '';
    public $registroContratoDestino = '';
    public $registroContratoPeso = '';
    public $oficialOrigen = '';
    public $oficialDestino = '';
    public $oficialPeso = '';
    public $oficialNombreRemitente = '';
    public $oficialNombreDestinatario = '';
    public $oficialDireccionDestinatario = '';
    public $oficialObservacion = '';
    public $paqueteIntCodigo = '';
    public $paqueteIntOrigen = '';
    public $paqueteIntPeso = '';
    public $paqueteIntPrecio = '';
    public $paqueteIntDestino = '';
    public $paqueteIntTramo = '';
    public $showCn33Reprint = false;
    public $showCn33Assign = false;
    public $showCn38Generate = false;
    public $cn33Despacho = '';
    public $cn33ManualCodigo = '';
    public $cn33DestinoConfirmacion = '';
    public $cn38Despacho = '';
    public $cn38TransportMode = 'TERRESTRE';
    public $cn38BagCount = 1;
    public $cn38BagWeights = [''];
    public $generadosHoyCount = 0;
    public array $facturacionAlmacenBloqueados = [];
    public $entregaRecibidoPor = '';
    public $entregaDescripcion = '';
    public $entregaImagen = null;
    public $devolucionRecibidoPor = '';
    public $devolucionDescripcion = '';
    public $devolucionImagen = null;
    public $recibirRegionalPreview = [];
    public $recibirRegionalPesos = [];
    public $recibirRegionalSeleccionados = [];
    public $recibirRegionalCodigoBusqueda = '';
    public $recibirRegionalMensajeBusqueda = '';
    public $recibirRegionalOmitidosConfirmacion = [];
    public $recibirRegionalOmitidosNoVolverAvisar = false;
    public $recibirRegionalOmitidosConfirmados = false;
    public $showRecibirRegionalCn33Input = false;
    public $recibirRegionalCn33 = '';
    public $regionalMismatchItems = [];
    public $regionalMismatchDestino = '';
    public $regionalMismatchScope = 'general';
    public $regionalMismatchObservaciones = [];
    public $regionalPesoZeroItems = [];
    public $regionalPesoInputs = [];
    public $showRegionalIntSection = false;
    public $regionalIntRows = [];

    protected array $estadoIdCache = [];
    protected array $eventoIdCache = [];

    public $ciudades = [
        'LA PAZ',
        'SANTA CRUZ',
        'TRINIDAD',
        'COBIJA',
        'TARIJA',
        'SUCRE',
        'ORURO',
        'COCHABAMBA',
        'POTOSI',
    ];

    public $departamentos = [
        'LA PAZ',
        'SANTA CRUZ',
        'BENI',
        'PANDO',
        'TARIJA',
        'CHUQUISACA',
        'ORURO',
        'COCHABAMBA',
        'POTOSI',
    ];

    public $origen = '';
    public $tipo_correspondencia = '';
    public $servicio_especial = '';
    public $contenido = '';
    public $cantidad = '';
    public $peso = '';
    public $codigo = '';
    public $auto_codigo = true;
    public $precio = '';
    #[\Livewire\Attributes\Locked]
    public $precio_confirm = null;
    public $anadir_recargo_30 = false;
    public $showPaqueteConfirmModal = false;
    public $showPrintOptionsModal = false;
    public $printTermicaUrl = '';
    public $printCartaUrl = '';
    public $printOptionsMessage = 'Elige el formato para descargar o imprimir.';
    public $printOptionsShouldRedirect = false;
    public $numeroCopias = 1;
    public $printPaqueteId = null;
    public $showCn38PrintOptionsModal = false;
    public $mostrar_empresa = false;
    public $nombre_remitente = '';
    public $nombre_envia = '';
    public $carnet = '';
    public $telefono_remitente = '';
    public $nombre_destinatario = '';
    public $telefono_destinatario = '';
    public $correo_electronico = '';
    public $direccion = '';
    public $referencia = '';
    public $observacion = '';
    public $ciudad = '';
    public $servicio_id = '';
    public $tarifario_id = '';
    public $destino_id = '';
    public $is_ems = false;
    public $user_origen_id = null;
    public $estado_id = null;
    public $remitenteSugerencias = [];
    public $autofillMessage = '';
    public $preregistro_codigo = '';
    public $preregistroAutofillMessage = '';

    protected $paginationTheme = 'bootstrap';

    public $servicios = [];
    public $destinos = [];

    public function mount($mode = 'admision')
    {
        $allowedModes = ['admision', 'almacen_ems', 'en_transito_ems', 'transito_ems', 'ventanilla_ems', 'devolucion_ems', 'create_ems'];
        $this->mode = in_array($mode, $allowedModes, true) ? $mode : 'admision';
        $this->recibirRegionalOmitidosNoVolverAvisar = (bool) session()->get('recibir_regional_no_revisar_omitidos', false);
        if ($this->isAlmacenEms) {
            $this->almacenEstadoFiltro = 'TODOS';
            $this->perPagePaquetes = 100;
            $this->perPageContratos = 50;
        }
        if ($this->isEnTransitoEms) {
            $this->perPagePaquetes = 100;
        }
        if ($this->isTransitoEms) {
            $this->perPagePaquetes = 100;
        }
        $this->setOrigenFromUser();
        if ($this->isAdmision || $this->isAlmacenEms || $this->isCreateEms) {
            $this->servicios = $this->serviciosDisponiblesQuery()->orderBy('nombre_servicio')->get();
            $this->loadDestinos();
            $this->setUserOrigenId();
}
        if ($this->isCreateEms) {
            $this->resetForm();
            $this->setOrigenFromUser();
            $this->setUserOrigenId();
            $this->auto_codigo = true;
            $this->servicio_especial = 'IDA';
        }

        $this->resetRegionalIntRows();
    }

    public function getPuedeConfigurarTarifarioProperty(): bool
    {
        $user = Auth::user();

        return $user && ($user->isSuperAdmin() || $user->role === 'admin');
    }

    public function abrirConfiguracionTarifario(): void
    {
        abort_unless($this->isCreateEms && $this->puedeConfigurarTarifario, 403);
        $this->tarifarioPadreSeleccionado = AppSetting::getValue(self::TARIFARIO_PADRE_SETTING, '');
        $this->mostrarConfiguracionTarifario = true;
    }

    public function guardarConfiguracionTarifario(): void
    {
        abort_unless($this->isCreateEms && $this->puedeConfigurarTarifario, 403);
        $this->validate([
            'tarifarioPadreSeleccionado' => ['required', 'integer', 'exists:tarifario_padre,id'],
        ], [], ['tarifarioPadreSeleccionado' => 'tarifario padre']);

        $padre = TarifarioPadre::query()->findOrFail((int) $this->tarifarioPadreSeleccionado);
        $version = DB::transaction(function () use ($padre) {
            TarifarioPadre::query()->whereKey($padre->id)->lockForUpdate()->firstOrFail();
            $servicioIds = Servicio::query()
                ->where('tarifario_padre_id', $padre->id)
                ->lockForUpdate()
                ->pluck('id');
            $tarifas = Tarifario::query()
                ->with(['servicio', 'peso', 'origen', 'destino'])
                ->whereIn('servicio_id', $servicioIds)
                ->whereHas('peso')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($tarifas->isEmpty()) {
                return null;
            }

            $numeroVersion = ((int) TarifarioVersion::query()
                ->where('tarifario_padre_id', $padre->id)
                ->max('numero_version')) + 1;
            $codigo = sprintf('EMS-P%d-V%d', $padre->id, $numeroVersion);
            $itemsSnapshot = $tarifas->map(function (Tarifario $tarifa) {
                return [
                    'source_tarifario_id' => (int) $tarifa->id,
                    'servicio_id' => (int) $tarifa->servicio_id,
                    'servicio' => (string) ($tarifa->servicio->nombre_servicio ?? ''),
                    'peso_id' => $tarifa->peso_id ? (int) $tarifa->peso_id : null,
                    'peso_inicial' => (float) $tarifa->peso->peso_inicial,
                    'peso_final' => (float) $tarifa->peso->peso_final,
                    'precio' => round((float) $tarifa->precio, 2),
                    'observacion' => $tarifa->observacion,
                    'origen_id' => $tarifa->origen_id ? (int) $tarifa->origen_id : null,
                    'origen' => $tarifa->origen->nombre_origen ?? null,
                    'destino_id' => $tarifa->destino_id ? (int) $tarifa->destino_id : null,
                    'destino' => $tarifa->destino->nombre_destino ?? null,
                ];
            })->values()->all();
            $itemsSnapshotByTarifaId = collect($itemsSnapshot)->keyBy('source_tarifario_id');

            $version = TarifarioVersion::query()->create([
                'tarifario_padre_id' => $padre->id,
                'numero_version' => $numeroVersion,
                'codigo' => $codigo,
                'estado' => 'PUBLICADA',
                'publicada_por' => Auth::id(),
                'publicada_en' => now(),
                'cantidad_items' => count($itemsSnapshot),
                'checksum' => hash('sha256', json_encode($itemsSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            ]);

            foreach ($tarifas as $tarifa) {
                $itemSnapshot = $itemsSnapshotByTarifaId->get((int) $tarifa->id);
                $version->items()->create([
                    'source_tarifario_id' => (int) $tarifa->id,
                    'servicio_id' => (int) $tarifa->servicio_id,
                    'peso_id' => $tarifa->peso_id ? (int) $tarifa->peso_id : null,
                    'peso_inicial' => (float) $tarifa->peso->peso_inicial,
                    'peso_final' => (float) $tarifa->peso->peso_final,
                    'precio' => round((float) $tarifa->precio, 2),
                    'snapshot' => $itemSnapshot,
                ]);
            }

            AppSetting::setValue(self::TARIFARIO_PADRE_SETTING, (string) $padre->id);
            AppSetting::setValue(self::TARIFARIO_VERSION_SETTING, (string) $version->id);

            return $version;
        });

        if (! $version) {
            session()->flash('error', 'El tarifario seleccionado no tiene tramos de peso y precios para publicar. No se cambió la versión activa.');
            return;
        }

        $this->tarifario_version_id = (int) $version->id;
        $this->servicios = $this->serviciosDisponiblesQuery()->orderBy('nombre_servicio')->get();
        $this->servicio_id = '';
        $this->tarifario_id = '';
        $this->tarifario_snapshot = null;
        $this->precio = '';
        $this->precio_confirm = null;
        $this->codigo = '';
        $this->is_ems = false;
        $this->closePaqueteConfirmModal();
        $this->mostrarConfiguracionTarifario = false;
        session()->flash('success', "Se publicó la versión {$version->codigo} con {$version->cantidad_items} tramos. Los nuevos envíos usarán esta copia congelada del tarifario. No vence automáticamente y seguirá vigente hasta que se publique otra versión.");
    }

    protected function serviciosDisponiblesQuery(): Builder
    {
        $query = Servicio::query();
        if ($this->isCreateEms) {
            if ($this->editingId) {
                $versionId = (string) $this->tarifario_version_id;
            } else {
                $versionId = AppSetting::getValue(self::TARIFARIO_VERSION_SETTING);
            }
            if ($versionId !== null && $versionId !== '') {
                $version = TarifarioVersion::query()->whereKey((int) $versionId)->where('estado', 'PUBLICADA')->first();
                if ($version) {
                    return $query->whereIn('id', TarifarioVersionItem::query()
                        ->select('servicio_id')
                        ->where('tarifario_version_id', $version->id)
                        ->distinct());
                }
            }

            $padreId = AppSetting::getValue(self::TARIFARIO_PADRE_SETTING);
            if ($padreId !== null && $padreId !== '') {
                $query->where('tarifario_padre_id', (int) $padreId);
            }
        }

        return $query;
    }

    protected function serviciosDelTarifarioPadreVigenteQuery(): Builder
    {
        $query = Servicio::query();
        $padreId = AppSetting::getValue(self::TARIFARIO_PADRE_SETTING);

        if ($padreId === null || trim((string) $padreId) === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('tarifario_padre_id', (int) $padreId);
    }

    protected function validarServicioDisponible(): void
    {
        if ($this->isCreateEms && ! $this->editingId && ! $this->isOficialShipment() && ! $this->isCertificadoShipment()) {
            $versionId = AppSetting::getValue(self::TARIFARIO_VERSION_SETTING);
            $versionActiva = $versionId !== null && TarifarioVersion::query()
                ->whereKey((int) $versionId)
                ->where('estado', 'PUBLICADA')
                ->exists();

            if (! $versionActiva) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'servicio_id' => 'El administrador debe publicar una versión del tarifario antes de registrar envíos facturables.',
                ]);
            }
        }

        if ($this->isCreateEms && ! $this->serviciosDisponiblesQuery()->whereKey($this->servicio_id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'servicio_id' => 'Selecciona un servicio del tarifario padre vigente. Si cambió la configuración, actualiza la página.',
            ]);
        }
    }

    public function getIsAdmisionProperty()
    {
        return $this->mode === 'admision';
    }

    public function getIsAlmacenEmsProperty()
    {
        return $this->mode === 'almacen_ems';
    }

    public function getIsTransitoEmsProperty()
    {
        return $this->mode === 'transito_ems';
    }

    public function getIsEnTransitoEmsProperty()
    {
        return $this->mode === 'en_transito_ems';
    }

    public function getIsVentanillaEmsProperty()
    {
        return $this->mode === 'ventanilla_ems';
    }

    public function getIsDevolucionEmsProperty()
    {
        return $this->mode === 'devolucion_ems';
    }

    public function getIsCreateEmsProperty()
    {
        return $this->mode === 'create_ems';
    }

    public function getRegionalEstadoLabelProperty(): string
    {
        if ($this->isTransitoEms) {
            return $this->resolveRegionalRecepcionEstado()['nombre'] ?? 'TRANSITO';
        }

        return $this->resolveRegionalEstado()['nombre'] ?? 'TRANSITO';
    }

    public function getCanSelectProperty()
    {
        return $this->isAdmision || $this->isAlmacenEms || $this->isTransitoEms || $this->isVentanillaEms || $this->isDevolucionEms;
    }

    public function getCanUseSelectedPreviewProperty(): bool
    {
        return $this->isAlmacenEms || $this->isTransitoEms;
    }

    public function setAlmacenFiltro($filtro)
    {
        if (!in_array($filtro, ['TODOS', 'ALMACEN', 'RECIBIDO'], true)) {
            return;
        }

        $this->almacenEstadoFiltro = $filtro;
        $this->selectedPaquetes = [];
        $this->selectedSolicitudes = [];
        $this->resetPage();
        $this->resetPage('contratosPage');
    }

    public function searchPaquetes($seleccionarPorCodigo = false)
    {
        $this->searchQuery = $this->search;
        $this->resetPage();
        if ($this->isAlmacenEms) {
            $this->resetPage('contratosPage');
        }
        if (!$this->canSelect) {
            $seleccionarPorCodigo = false;
        }

        if (!$seleccionarPorCodigo) {
            return;
        }

        $codigo = trim((string) $this->search);
        if ($codigo === '') {
            return;
        }

        // En ALMACEN EMS, permitir autoseleccion por codigo en EMS, CONTRATOS y SOLICITUDES.
        if ($this->isAlmacenEms) {
            $paqueteEms = $this->basePaquetesQuery(false)
                ->whereRaw('trim(upper(paquetes_ems.codigo)) = trim(upper(?))', [$codigo])
                ->first(['paquetes_ems.id', 'paquetes_ems.codigo']);

            if ($paqueteEms) {
                $actualesEms = collect($this->selectedPaquetes)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedPaquetes = collect($actualesEms)
                    ->push((string) $paqueteEms->id)
                    ->unique()
                    ->values()
                    ->all();

                session()->flash('success', 'Paquete EMS seleccionado automaticamente por codigo.');
                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                return;
            }

            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoAlmacenId = $this->findEstadoId('ALMACEN');
            $estadoRecibidoId = $this->findEstadoId('RECIBIDO');

            $contrato = RecojoContrato::query()
                ->when($userCity === '', function ($query) {
                    $query->whereRaw('1 = 0');
                })
                ->when($userCity !== '', function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                    $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                        if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                            $sub->where('estados_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
                            return;
                        }

                        if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                            $sub->where('estados_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            return;
                        }

                        $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                            if ($estadoAlmacenId) {
                                $q2->where('estados_id', (int) $estadoAlmacenId)
                                    ->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                            if ($estadoRecibidoId) {
                                $q2->where('estados_id', (int) $estadoRecibidoId)
                                    ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        });
                    });
                })
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['id', 'codigo', 'cod_especial']);

            if ($contrato) {
                $actualesContrato = collect($this->selectedContratos)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedContratos = collect($actualesContrato)
                    ->push((string) $contrato->id)
                    ->unique()
                    ->values()
                    ->all();

                session()->flash('success', 'Contrato seleccionado automaticamente por codigo.');
                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                return;
            }

            $solicitud = $this->baseSolicitudesQuery()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(solicitud_clientes.codigo_solicitud)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.barcode, \'\'))) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['solicitud_clientes.id', 'solicitud_clientes.codigo_solicitud']);

            if ($solicitud) {
                $actualesSolicitud = collect($this->selectedSolicitudes)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedSolicitudes = collect($actualesSolicitud)
                    ->push((string) $solicitud->id)
                    ->unique()
                    ->values()
                    ->all();

                session()->flash('success', 'Solicitud seleccionada automaticamente por codigo.');
                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                return;
            }

            $paqueteInt = $this->almacenIntQueryBase()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(paquetes_int.codigo)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(paquetes_int.cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['paquetes_int.id']);

            if ($paqueteInt) {
                $this->handleSearchCodigoNoEncontrado();
                return;
            }

            $postalShopper = $this->almacenUnificadoQuery()
                ->where('record_type', 'POSTAL_SHOPPER')
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(coalesce(codigo, \'\'))) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(coalesce(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['record_id', 'codigo']);

            if ($postalShopper) {
                $this->selectedPostalShopper = collect($this->selectedPostalShopper)
                    ->map(fn ($id) => (string) $id)
                    ->push((string) $postalShopper->record_id)
                    ->unique()
                    ->values()
                    ->all();

                session()->flash('success', 'Paquete Postal Shopper seleccionado automaticamente por codigo.');
                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                return;
            }

            session()->flash('error', $this->resolveCodigoFueraDeAlmacenMessage($codigo));
            $this->search = '';
            $this->searchQuery = '';
            return;
        }

        // En RECIBIR REGIONAL, permitir autoseleccion por codigo en EMS, CONTRATOS, SOLICITUDES y POSTAL SHOPPER.
        if ($this->isTransitoEms) {
            // La busqueda exacta no necesita aplicar tambien el filtro general del listado.
            // Al encontrar el registro se restaura un filtro acotado para evitar que el
            // siguiente render de Livewire vuelva a consultar toda la tabla regional.
            $this->searchQuery = '';

            $paqueteEms = $this->basePaquetesQuery(false)
                ->withoutEagerLoads()
                ->whereRaw('trim(upper(paquetes_ems.codigo)) = trim(upper(?))', [$codigo])
                ->first(['paquetes_ems.id', 'paquetes_ems.codigo']);

            if ($paqueteEms) {
                $actualesEms = collect($this->selectedPaquetes)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedPaquetes = collect($actualesEms)
                    ->push((string) $paqueteEms->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->completeRecibirRegionalExactSearch(
                    $codigo,
                    'Paquete EMS seleccionado automaticamente por codigo.'
                );
                return;
            }

            $estadoRecibirRegionalIds = $this->resolveRecibirRegionalEstadoIds();
            $contrato = RecojoContrato::query()
                ->when(!empty($estadoRecibirRegionalIds), function ($query) use ($estadoRecibirRegionalIds) {
                    $query->whereIn('estados_id', $estadoRecibirRegionalIds);
                }, function ($query) {
                    $query->whereRaw('1 = 0');
                })
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['id', 'codigo', 'cod_especial']);

            if ($contrato) {
                $actualesContrato = collect($this->selectedContratos)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedContratos = collect($actualesContrato)
                    ->push((string) $contrato->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->completeRecibirRegionalExactSearch(
                    $codigo,
                    'Contrato seleccionado automaticamente por codigo.'
                );
                return;
            }

            $solicitud = $this->baseSolicitudesQuery()
                ->withoutEagerLoads()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(solicitud_clientes.codigo_solicitud)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.barcode, \'\'))) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['solicitud_clientes.id', 'solicitud_clientes.codigo_solicitud']);

            if ($solicitud) {
                $actualesSolicitud = collect($this->selectedSolicitudes)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedSolicitudes = collect($actualesSolicitud)
                    ->push((string) $solicitud->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->completeRecibirRegionalExactSearch(
                    $codigo,
                    'Solicitud seleccionada automaticamente por codigo.'
                );
                return;
            }

            $postalShopper = $this->almacenUnificadoQuery()
                ->where('record_type', 'POSTAL_SHOPPER')
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(coalesce(codigo, \'\'))) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(coalesce(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['record_id', 'codigo']);

            if ($postalShopper) {
                $this->selectedPostalShopper = collect($this->selectedPostalShopper)
                    ->map(fn ($id) => (string) $id)
                    ->push((string) $postalShopper->record_id)
                    ->unique()
                    ->values()
                    ->all();

                $this->completeRecibirRegionalExactSearch(
                    $codigo,
                    'Paquete Postal Shopper seleccionado automaticamente por codigo.'
                );
                return;
            }

            $this->handleSearchCodigoNoEncontrado();
            return;
        }

        if ($this->isDevolucionEms) {
            $paqueteEms = $this->basePaquetesQuery(false)
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(paquetes_ems.codigo)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(paquetes_ems.cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['paquetes_ems.id', 'paquetes_ems.codigo']);

            if ($paqueteEms) {
                $this->selectedPaquetes = collect($this->selectedPaquetes)
                    ->map(fn ($id) => (string) $id)
                    ->push((string) $paqueteEms->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                $this->openDevolucionEmsModal();
                if (count($this->selectedPaquetes) + count($this->selectedPaquetesInt) + count($this->selectedContratos) + count($this->selectedSolicitudes) === 1) {
                    session()->flash('success', 'Paquete EMS seleccionado automaticamente por codigo.');
                }
                return;
            }

            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoAlmacenId = $this->findEstadoId('ALMACEN');
            $estadoRecibidoId = $this->findEstadoId('RECIBIDO');

            $contrato = RecojoContrato::query()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->whereIn('estados_id', $this->devolucionEstadoIdsContrato())
                ->where(function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                    if ($userCity === '') {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($userCity, $estadoAlmacenId) {
                        if ($estadoAlmacenId) {
                            $sub->where('estados_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
                        } else {
                            $sub->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($sub) use ($userCity, $estadoRecibidoId) {
                        if ($estadoRecibidoId) {
                            $sub->where('estados_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                        } else {
                            $sub->whereRaw('1 = 0');
                        }
                    });
                })
                ->first(['id', 'codigo']);

            if ($contrato) {
                $this->selectedContratos = collect($this->selectedContratos)
                    ->map(fn ($id) => (string) $id)
                    ->push((string) $contrato->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                $this->openDevolucionEmsModal();
                if (count($this->selectedPaquetes) + count($this->selectedPaquetesInt) + count($this->selectedContratos) + count($this->selectedSolicitudes) === 1) {
                    session()->flash('success', 'Contrato seleccionado automaticamente por codigo.');
                }
                return;
            }

            $solicitud = $this->baseSolicitudesQuery()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(solicitud_clientes.codigo_solicitud)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.barcode, \'\'))) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['solicitud_clientes.id', 'solicitud_clientes.codigo_solicitud']);

            if ($solicitud) {
                $this->selectedSolicitudes = collect($this->selectedSolicitudes)
                    ->map(fn ($id) => (string) $id)
                    ->push((string) $solicitud->id)
                    ->unique()
                    ->values()
                    ->all();

                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                $this->openDevolucionEmsModal();
                if (count($this->selectedPaquetes) + count($this->selectedPaquetesInt) + count($this->selectedContratos) + count($this->selectedSolicitudes) === 1) {
                    session()->flash('success', 'Solicitud seleccionada automaticamente por codigo.');
                }
                return;
            }

            $this->handleSearchCodigoNoEncontrado();
            return;
        }

        if ($this->isVentanillaEms) {
            $paquete = $this->basePaquetesQuery(false)
                ->whereRaw('trim(upper(paquetes_ems.codigo)) = trim(upper(?))', [$codigo])
                ->first(['paquetes_ems.id']);

            if ($paquete) {
                $actuales = collect($this->selectedPaquetes)
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $this->selectedPaquetes = collect($actuales)
                    ->push((string) $paquete->id)
                    ->unique()
                    ->values()
                    ->all();

                session()->flash('success', 'Paquete seleccionado automaticamente por codigo.');
                $this->search = '';
                $this->searchQuery = '';
                $this->resetPage();
                return;
            }

            $solicitud = $this->baseSolicitudesQuery()
                ->where(function ($query) use ($codigo) {
                    $query->whereRaw('trim(upper(solicitud_clientes.codigo_solicitud)) = trim(upper(?))', [$codigo])
                        ->orWhereRaw('trim(upper(COALESCE(solicitud_clientes.barcode, \'\'))) = trim(upper(?))', [$codigo]);
                })
                ->first(['solicitud_clientes.id']);

            if (!$solicitud) {
                $this->handleSearchCodigoNoEncontrado();
                return;
            }

            $actuales = collect($this->selectedSolicitudes)
                ->map(fn ($id) => (string) $id)
                ->all();

            $this->selectedSolicitudes = collect($actuales)
                ->push((string) $solicitud->id)
                ->unique()
                ->values()
                ->all();

            session()->flash('success', 'Solicitud seleccionada automaticamente por codigo.');
            $this->search = '';
            $this->searchQuery = '';
            $this->resetPage();
            return;
        }

        $paquete = $this->basePaquetesQuery(false)
            ->whereRaw('trim(upper(paquetes_ems.codigo)) = trim(upper(?))', [$codigo])
            ->first(['paquetes_ems.id']);

        if (!$paquete) {
            $this->handleSearchCodigoNoEncontrado();
            return;
        }

        $actuales = collect($this->selectedPaquetes)
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->selectedPaquetes = collect($actuales)
            ->push((string) $paquete->id)
            ->unique()
            ->values()
            ->all();

        session()->flash('success', 'Paquete seleccionado automaticamente por codigo.');
        $this->search = '';
        $this->searchQuery = '';
        $this->resetPage();
    }

    public function openCreateModal()
    {
        $this->authorizePermission($this->modeFeaturePermission('create'));
        $this->authorizeCreateRouteAccess();

        return $this->redirect(route('paquetes-ems.create', absolute: false), navigate: false);
    }

    protected function handleSearchCodigoNoEncontrado(): void
    {
        $this->searchQuery = trim((string) $this->search);
        $this->resetPage();

        if ($this->isAlmacenEms) {
            $this->resetPage('contratosPage');
        }

        // Mantener la busqueda como filtro normal evita el mensaje rojo
        // cuando el usuario solo queria buscar en tabla y no seleccionar exacto.
    }

    protected function completeRecibirRegionalExactSearch(string $codigo, string $message): void
    {
        session()->flash('success', $message);
        $this->search = '';
        $this->searchQuery = trim($codigo);
        $this->resetPage();
    }

    protected function almacenIntQueryBase()
    {
        $searchMeta = $this->searchMeta(trim((string) $this->searchQuery));
        $isEnTransitoCn33Search = $this->isEnTransitoEms && $this->isExactCn33Search($searchMeta);
        $userCity = $this->resolveLoggedUserOrigin();
        $hasEstadoId = Schema::hasColumn('paquetes_int', 'estado_id');
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        $estadoRecibidoId = $this->findEstadoId('RECIBIDO');
        $estadoTransitoId = $this->isEnTransitoEms || $this->isTransitoEms
            ? $this->findEstadoId('TRANSITO') : null;
        $estadoRecibirRegionalId = $this->isTransitoEms
            ? ($this->resolveRegionalRecepcionEstado()['id'] ?? null) : null;
        $estadoVentanillaId = $this->isVentanillaEms || $this->isDevolucionEms
            ? ($this->resolveVentanillaEstado()['id'] ?? null) : null;

        $query = DB::table('paquetes_int');

        if (!$hasEstadoId) {
            // Compatibilidad temporal para bases donde aun no se corrio la migracion
            // de estado_id. Solo consideramos en ALMACEN los INT ya enviados desde admision.
            if (
                !$this->isAlmacenEms ||
                $this->almacenEstadoFiltro === 'RECIBIDO' ||
                $userCity === ''
            ) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereNotNull('paquetes_int.enviado_admision_at')
                    ->whereRaw('trim(upper(paquetes_int.origen)) = trim(upper(?))', [$userCity]);
            }

            if ($this->filtroServicioId !== '') {
                $query->where('paquetes_int.servicio_id', (int) $this->filtroServicioId);
            }

            return $query;
        }

        if ($this->isEnTransitoEms) {
            if ($isEnTransitoCn33Search) {
                return $query;
            }

            if ($estadoTransitoId) {
                $query->where('paquetes_int.estado_id', (int) $estadoTransitoId);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($this->isTransitoEms) {
            if (empty($estadoRecibirRegionalId) && empty($estadoTransitoId)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($sub) use ($estadoRecibirRegionalId, $estadoTransitoId, $userCity) {
                    if (!empty($estadoRecibirRegionalId)) {
                        $sub->where('paquetes_int.estado_id', (int) $estadoRecibirRegionalId);
                    }

                    if (!empty($estadoTransitoId) && $userCity !== '') {
                        $sub->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoTransitoId)
                                ->whereRaw('trim(upper(paquetes_int.destino)) = trim(upper(?))', [$userCity]);
                        });
                    }
                });
            }
        } elseif ($this->isVentanillaEms) {
            if ($estadoVentanillaId) {
                $query->where('paquetes_int.estado_id', (int) $estadoVentanillaId);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($this->isDevolucionEms) {
            if ($userCity === '') {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId) {
                    $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                        if ($estadoAlmacenId) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(paquetes_int.origen)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                        if ($estadoRecibidoId) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(paquetes_int.destino)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoVentanillaId) {
                        if ($estadoVentanillaId) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoVentanillaId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            }
        } else {
            if ($userCity === '') {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                    if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                        $sub->where('paquetes_int.estado_id', (int) $estadoAlmacenId)
                            ->whereRaw('trim(upper(paquetes_int.origen)) = trim(upper(?))', [$userCity]);
                        return;
                    }

                    if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                        $sub->where('paquetes_int.estado_id', (int) $estadoRecibidoId)
                            ->whereRaw('trim(upper(paquetes_int.destino)) = trim(upper(?))', [$userCity]);
                        return;
                    }

                    $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                        if ($estadoAlmacenId) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(paquetes_int.origen)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                        if ($estadoRecibidoId) {
                            $q2->where('paquetes_int.estado_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(paquetes_int.destino)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            }
        }

        if ($this->filtroServicioId !== '') {
            $query->where('paquetes_int.servicio_id', (int) $this->filtroServicioId);
        }

        return $query;
    }

    private function resolveCodigoFueraDeAlmacenMessage(string $codigo): string
    {
        $codigoNormalizado = strtoupper(trim($codigo));
        if ($codigoNormalizado === '') {
            return 'No se encontro paquete.';
        }

        $estadoNombres = Estado::query()
            ->pluck('nombre_estado', 'id')
            ->mapWithKeys(fn ($nombre, $id) => [(int) $id => strtoupper(trim((string) $nombre))])
            ->all();

        $ems = PaqueteEms::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigoNormalizado]);
            })
            ->orderByDesc('id')
            ->first(['id', 'codigo', 'cod_especial', 'estado_id', 'origen', 'ciudad']);

        if ($ems) {
            $estado = $estadoNombres[(int) ($ems->estado_id ?? 0)] ?? ('ID ' . (int) ($ems->estado_id ?? 0));
            return 'No se encontro en ALMACEN. Se encuentra en: '
                . $estado
                . $this->buildUbicacionDetalle((string) ($ems->origen ?? ''), (string) ($ems->ciudad ?? ''))
                . '.';
        }

        $contrato = RecojoContrato::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigoNormalizado]);
            })
            ->orderByDesc('id')
            ->first(['id', 'codigo', 'cod_especial', 'estados_id', 'origen', 'destino']);

        if ($contrato) {
            $estado = $estadoNombres[(int) ($contrato->estados_id ?? 0)] ?? ('ID ' . (int) ($contrato->estados_id ?? 0));
            return 'No se encontro en ALMACEN. Se encuentra en: '
                . $estado
                . $this->buildUbicacionDetalle((string) ($contrato->origen ?? ''), (string) ($contrato->destino ?? ''))
                . '.';
        }

        $solicitud = SolicitudCliente::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(COALESCE(codigo_solicitud, \'\'))) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(barcode, \'\'))) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigoNormalizado]);
            })
            ->orderByDesc('id')
            ->first(['id', 'codigo_solicitud', 'barcode', 'cod_especial', 'estado_id', 'origen', 'ciudad']);

        if ($solicitud) {
            $estado = $estadoNombres[(int) ($solicitud->estado_id ?? 0)] ?? ('ID ' . (int) ($solicitud->estado_id ?? 0));
            return 'No se encontro en ALMACEN. Se encuentra en: '
                . $estado
                . $this->buildUbicacionDetalle((string) ($solicitud->origen ?? ''), (string) ($solicitud->ciudad ?? ''))
                . '.';
        }

        $paquetesIntQuery = PaqueteInt::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(COALESCE(codigo, \'\'))) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigoNormalizado]);
            })
            ->orderByDesc('id');

        $hasEstadoId = Schema::hasColumn('paquetes_int', 'estado_id');
        $paqueteIntColumns = ['id', 'codigo', 'cod_especial', 'origen', 'destino', 'enviado_admision_at'];
        if ($hasEstadoId) {
            $paqueteIntColumns[] = 'estado_id';
        }

        $paqueteInt = $paquetesIntQuery->first($paqueteIntColumns);

        if ($paqueteInt) {
            $estado = 'ADMISIONES';

            if ($hasEstadoId) {
                $estado = $estadoNombres[(int) ($paqueteInt->estado_id ?? 0)] ?? ('ID ' . (int) ($paqueteInt->estado_id ?? 0));
            } elseif (!empty($paqueteInt->enviado_admision_at)) {
                $estado = 'ALMACEN';
            }

            return 'No se encontro en ALMACEN. Se encuentra en: '
                . $estado
                . $this->buildUbicacionDetalle((string) ($paqueteInt->origen ?? ''), (string) ($paqueteInt->destino ?? ''))
                . '.';
        }

        $postalShopper = PaqueteIntPostalShepper::query()
            ->where(function ($query) use ($codigoNormalizado) {
                $query->whereRaw('trim(upper(coalesce(codigo, \'\'))) = ?', [$codigoNormalizado])
                    ->orWhereRaw('trim(upper(coalesce(cod_especial, \'\'))) = ?', [$codigoNormalizado]);
            })
            ->orderByDesc('id')
            ->first(['id', 'codigo', 'cod_especial', 'estados_id', 'origen', 'destino']);

        if ($postalShopper) {
            $estado = $estadoNombres[(int) ($postalShopper->estados_id ?? 0)]
                ?? ('ID ' . (int) ($postalShopper->estados_id ?? 0));

            return 'No se encontro en ALMACEN. Se encuentra en: '
                . $estado
                . $this->buildUbicacionDetalle((string) ($postalShopper->origen ?? ''), (string) ($postalShopper->destino ?? ''))
                . '.';
        }

        return 'No se encontro en ALMACEN ni en otros modulos con ese codigo.';
    }

    private function buildUbicacionDetalle(string $origen, string $destino): string
    {
        $origen = strtoupper(trim($origen));
        $destino = strtoupper(trim($destino));

        if ($origen !== '' && $destino !== '') {
            return ' (origen: ' . $origen . ', destino: ' . $destino . ')';
        }

        if ($origen !== '') {
            return ' (origen: ' . $origen . ')';
        }

        if ($destino !== '') {
            return ' (destino: ' . $destino . ')';
        }

        return '';
    }

    public function openEnvioOficialModal()
    {
        $this->authorizePermission($this->modeFeaturePermission('create', 'almacen_ems'));

        if (!$this->isAlmacenEms) {
            return;
        }

        $user = Auth::user();
        $origen = strtoupper(trim((string) optional($user)->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) optional($user)->name));
        }

        $this->oficialOrigen = $origen;
        $this->oficialDestino = '';
        $this->oficialPeso = '0.001';
        $this->oficialNombreRemitente = '';
        $this->oficialNombreDestinatario = '';
        $this->oficialDireccionDestinatario = '';
        $this->oficialObservacion = '';
        $this->resetValidation([
            'oficialDestino',
            'oficialPeso',
            'oficialNombreRemitente',
            'oficialNombreDestinatario',
            'oficialDireccionDestinatario',
            'oficialObservacion',
        ]);

        $this->dispatch('openEnvioOficialModal');
    }

    public function openPaqueteIntModal()
    {
        $this->authorizePermission($this->modeFeaturePermission('create', 'admision'));

        if (!$this->isAdmision) {
            return;
        }

        $this->paqueteIntCodigo = '';
        $this->paqueteIntOrigen = $this->resolveLoggedUserOrigin();
        $this->paqueteIntPeso = '0.001';
        $this->paqueteIntPrecio = '';
        $this->paqueteIntDestino = '';
        $this->paqueteIntTramo = '';
        $this->resetValidation([
            'paqueteIntCodigo',
            'paqueteIntPeso',
            'paqueteIntPrecio',
            'paqueteIntDestino',
            'paqueteIntTramo',
        ]);

        $this->dispatch('openPaqueteIntModal');
    }

    public function registrarPaqueteInt()
    {
        $this->authorizePermission($this->modeFeaturePermission('create', 'admision'));

        if (!$this->isAdmision) {
            return;
        }

        $validated = $this->validate([
            'paqueteIntCodigo' => [
                'required',
                'string',
                'max:100',
                Rule::unique('paquetes_int', 'codigo'),
            ],
            'paqueteIntPeso' => 'required|numeric|min:0.001',
            'paqueteIntPrecio' => 'required|numeric|min:0',
            'paqueteIntDestino' => 'required|string|max:120',
            'paqueteIntTramo' => ['required', 'string', Rule::in($this->departamentos)],
        ], [], [
            'paqueteIntCodigo' => 'codigo',
            'paqueteIntPeso' => 'peso',
            'paqueteIntPrecio' => 'precio',
            'paqueteIntDestino' => 'destino',
            'paqueteIntTramo' => 'tramo',
        ]);

        $user = Auth::user();
        if (!$user) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $codigo = strtoupper(trim((string) $validated['paqueteIntCodigo']));
        $codigo = preg_replace('/\s+/', '', $codigo) ?: '';
        if ($codigo === '') {
            $this->addError('paqueteIntCodigo', 'Ingresa un codigo valido.');
            return;
        }

        $codigoDuplicadoEn = $this->findExistingPackageModuleByCodigo($codigo);
        if ($codigoDuplicadoEn !== null) {
            $this->addError(
                'paqueteIntCodigo',
                'No pudimos guardar el paquete INT porque el codigo ' . $codigo . ' ya existe en ' . $codigoDuplicadoEn . '.'
            );
            return;
        }

        $origen = $this->resolveLoggedUserOrigin();
        if ($origen === '') {
            session()->flash('error', 'El usuario no tiene ciudad u origen configurado.');
            return;
        }

        $estadoAdmisionId = $this->findEstadoId('ADMISIONES');

        PaqueteInt::query()->create([
            'codigo' => $codigo,
            'origen' => $origen,
            'estado_id' => $estadoAdmisionId,
            'peso' => round((float) $validated['paqueteIntPeso'], 3),
            'precio' => round((float) $validated['paqueteIntPrecio'], 2),
            'destino' => strtoupper(trim((string) $validated['paqueteIntDestino'])),
            'tramo' => strtoupper(trim((string) $validated['paqueteIntTramo'])),
            'cod_especial' => null,
            'enviado_admision_at' => null,
        ]);

        $this->paqueteIntCodigo = '';
        $this->paqueteIntOrigen = $origen;
        $this->paqueteIntPeso = '0.001';
        $this->paqueteIntPrecio = '';
        $this->paqueteIntDestino = '';
        $this->paqueteIntTramo = '';
        $this->dispatch('closePaqueteIntModal');

        session()->flash('success', 'Paquete INT registrado correctamente.');
    }

    protected function findExistingPackageModuleByCodigo(string $codigo): ?string
    {
        $codigoNormalizado = strtoupper(trim($codigo));
        if ($codigoNormalizado === '') {
            return null;
        }

        $checks = [
            'paquetes INT' => fn () => PaqueteInt::query()
                ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                ->exists(),
            'paquetes EMS' => fn () => PaqueteEms::query()
                ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                ->exists(),
            'paquetes Ordinarios' => fn () => PaqueteOrdi::query()
                ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                ->exists(),
            'paquetes Certificados' => fn () => PaqueteCerti::query()
                ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                ->exists(),
            'Contratos' => fn () => RecojoContrato::query()
                ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
                ->exists(),
            'Solicitudes EMS' => fn () => SolicitudCliente::query()
                ->where(function ($query) use ($codigoNormalizado) {
                    $query->whereRaw('trim(upper(COALESCE(codigo_solicitud, \'\'))) = ?', [$codigoNormalizado])
                        ->orWhereRaw('trim(upper(COALESCE(barcode, \'\'))) = ?', [$codigoNormalizado]);
                })
                ->exists(),
        ];

        foreach ($checks as $label => $resolver) {
            if ($resolver()) {
                return $label;
            }
        }

        return null;
    }

    public function guardarEnvioOficial()
    {
        $this->authorizePermission($this->modeFeaturePermission('create', 'almacen_ems'));

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'oficialDestino' => ['required', 'string', Rule::in($this->ciudades)],
            'oficialPeso' => 'required|numeric|min:0.001',
            'oficialNombreRemitente' => 'required|string|max:255',
            'oficialNombreDestinatario' => 'required|string|max:255',
            'oficialDireccionDestinatario' => 'required|string|max:255',
            'oficialObservacion' => 'required|string|max:1000',
        ], [], [
            'oficialDestino' => 'destino',
            'oficialPeso' => 'peso',
            'oficialNombreRemitente' => 'nombre del remitente',
            'oficialNombreDestinatario' => 'nombre destinatario',
            'oficialDireccionDestinatario' => 'direccion destinatario',
            'oficialObservacion' => 'observacion de que se esta mandando',
        ]);

        $user = Auth::user();
        if (!$user) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $this->editingId = null;
        $this->setOrigenFromUser();
        $this->estado_id = $this->findEstadoId('ALMACEN');
        if (!$this->estado_id) {
            session()->flash('error', 'No se encontro el estado ALMACEN para crear el envio oficial.');
            return;
        }

        $this->tipo_correspondencia = 'OFICIAL';
        $this->servicio_especial = 'IDA';
        $this->contenido = 'ENVIO OFICIAL';
        $this->cantidad = 1;
        $this->peso = round((float) $validated['oficialPeso'], 3);
        $this->auto_codigo = true;
        $this->codigo = $this->generateCodigo();
        $this->precio = 0;
        $this->precio_confirm = 0;
        $this->tarifario_id = null;
        $this->tarifario_version_id = null;
        $this->tarifario_snapshot = null;
        $this->servicio_id = '';
        $this->destino_id = '';

        $this->nombre_remitente = trim((string) $validated['oficialNombreRemitente']);
        $this->nombre_envia = '';
        $this->carnet = 'S/N';
        $this->telefono_remitente = 'S/N';
        $this->nombre_destinatario = trim((string) $validated['oficialNombreDestinatario']);
        $this->telefono_destinatario = '';
        $this->direccion = trim((string) $validated['oficialDireccionDestinatario']);
        $this->referencia = '';
        $this->observacion = trim((string) $validated['oficialObservacion']);
        $this->ciudad = $this->normalizeDestinoNombre((string) $validated['oficialDestino']);

        $paquete = null;
        DB::transaction(function () use ($user, &$paquete) {
            $paquete = PaqueteEms::create($this->payload((int) $user->id));
            $this->syncFormularioData($paquete);
            $this->registerEventosEms(
                [$paquete],
                (int) $user->id,
                self::EVENTO_ID_PAQUETE_RECIBIDO_CLIENTE
            );
        });

        $this->oficialOrigen = '';
        $this->oficialDestino = '';
        $this->oficialPeso = '';
        $this->oficialNombreRemitente = '';
        $this->oficialNombreDestinatario = '';
        $this->oficialDireccionDestinatario = '';
        $this->oficialObservacion = '';
        $this->dispatch('closeEnvioOficialModal');

        session()->flash('success', 'Envio oficial generado correctamente. Codigo: ' . ($paquete->codigo ?? 'SIN CODIGO') . '.');

        return $this->redirect(route('paquetes-ems.boleta', $paquete->id, false), navigate: false);
    }

    public function openRegionalModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = collect($this->selectedPostalShopper)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $this->regionalDestino = '';
        $this->regionalTransportMode = 'TERRESTRE';
        $this->regionalTransportNumber = '';
        $this->showRegionalIntSection = false;
        $this->resetRegionalIntRows();
        $this->prepareRegionalPesoZeroData($idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper);
        $this->dispatch('openRegionalModal');
    }

    public function openVentanillaPesoModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_VENTANILLA_PERMISSION);

        if (!$this->isAlmacenEms) {
            session()->flash('error', 'Esta accion solo esta disponible en ALMACEN EMS.');
            return;
        }

        $idsEms = $this->selectedPaquetesAsInt();
        $idsContratos = $this->selectedContratosAsInt();
        $idsSolicitudes = $this->selectedSolicitudesAsInt();

        if (empty($idsEms) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, contrato o solicitud.');
            return;
        }

        $this->prepareRegionalPesoZeroData($idsEms, $idsContratos, $idsSolicitudes);

        if (empty($this->regionalPesoZeroItems)) {
            $this->mandarSeleccionadosVentanillaEms();
            return;
        }

        $this->dispatch('openVentanillaPesoModal');
    }

    public function guardarPesosPendientesSeleccionados()
    {
        if (
            !$this->isAlmacenEms &&
            !$this->isTransitoEms &&
            !$this->isVentanillaEms &&
            !$this->isDevolucionEms
        ) {
            session()->flash('error', 'Esta accion no esta disponible en la vista actual.');
            return;
        }

        $idsEms = $this->selectedPaquetesAsInt();
        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $idsContratos = $this->selectedContratosAsInt();
        $idsSolicitudes = $this->selectedSolicitudesAsInt();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $hadPendingItems = !empty($this->regionalPesoZeroItems);
        $saved = $this->ensureRegionalZeroWeightResolved($idsEms, $idsInt, $idsContratos, $idsSolicitudes);

        if (!$saved) {
            session()->flash('error', 'Corrige los pesos pendientes antes de guardarlos.');
            return;
        }

        session()->flash('success', $hadPendingItems
            ? 'Pesos guardados correctamente. Ya puedes continuar con el envio.'
            : 'No habia pesos pendientes por guardar.');
    }

    public function toggleRegionalIntSection(): void
    {
        $this->showRegionalIntSection = !$this->showRegionalIntSection;
    }

    public function addRegionalIntRow(): void
    {
        $this->regionalIntRows[] = [
            'codigo' => '',
            'peso' => '',
        ];
    }

    public function removeRegionalIntRow(int $index): void
    {
        if (!isset($this->regionalIntRows[$index])) {
            return;
        }

        unset($this->regionalIntRows[$index]);
        $this->regionalIntRows = array_values($this->regionalIntRows);

        if (empty($this->regionalIntRows)) {
            $this->resetRegionalIntRows();
        }
    }

    public function openRegionalContratoModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        $ids = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            session()->flash('error', 'Selecciona al menos un contrato.');
            return;
        }

        $this->regionalDestinoContrato = '';
        $this->regionalTransportModeContrato = 'TERRESTRE';
        $this->regionalTransportNumberContrato = '';
        $this->prepareRegionalPesoZeroData([], $ids, []);
        $this->dispatch('openRegionalContratoModal');
    }

    public function openContratoRegistrarModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_REGISTER_CONTRACT_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $user = Auth::user();
        $origen = strtoupper(trim((string) optional($user)->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) optional($user)->name));
        }

        $this->registroContratoCodigo = '';
        $this->registroContratoOrigen = $origen;
        $this->registroContratoDestino = '';
        $this->registroContratoPeso = '';
        $this->resetValidation([
            'registroContratoCodigo',
            'registroContratoDestino',
            'registroContratoPeso',
        ]);

        $this->dispatch('openContratoRegistrarModal');
    }

    public function registrarContratoRapido()
    {
        $this->authorizePermission(self::ALMACEN_EMS_REGISTER_CONTRACT_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'registroContratoCodigo' => 'required|string|max:50',
            'registroContratoDestino' => ['required', 'string', Rule::in($this->ciudades)],
            'registroContratoPeso' => 'required|numeric|min:0.001',
        ], [], [
            'registroContratoCodigo' => 'codigo',
            'registroContratoDestino' => 'destino',
            'registroContratoPeso' => 'peso',
        ]);

        $user = Auth::user();
        if (!$user) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $codigo = strtoupper(trim((string) $validated['registroContratoCodigo']));
        $codigo = preg_replace('/\s+/', '', $codigo) ?: '';
        if ($codigo === '') {
            $this->addError('registroContratoCodigo', 'Ingresa un codigo valido.');
            return;
        }

        $codigoExistente = RecojoContrato::query()
            ->whereRaw('trim(upper(codigo)) = ?', [$codigo])
            ->exists();
        if ($codigoExistente) {
            $this->addError('registroContratoCodigo', 'Ese codigo ya esta registrado en contratos.');
            return;
        }

        $eligibleEstadoIds = $this->regionalEligibleEstadoIds();
        if (empty($eligibleEstadoIds)) {
            session()->flash('error', 'No existen los estados ALMACEN/RECIBIDO en la tabla estados.');
            return;
        }

        $origen = strtoupper(trim((string) ($user->ciudad ?? '')));
        if ($origen === '') {
            $origen = strtoupper(trim((string) ($user->name ?? 'ORIGEN')));
        }

        $destino = strtoupper(trim((string) $validated['registroContratoDestino']));
        $peso = (float) $validated['registroContratoPeso'];
        $empresaId = $this->resolveEmpresaIdByCodigoContrato($codigo);

        $contrato = RecojoContrato::query()->create([
            'user_id' => (int) $user->id,
            'empresa_id' => $empresaId,
            'codigo' => $codigo,
            'cod_especial' => null,
            'estados_id' => (int) $estadoAlmacenId,
            'origen' => $origen,
            'destino' => $destino,
            'nombre_r' => 'SIN REMITENTE',
            'telefono_r' => '-',
            'contenido' => 'CONTRATO',
            'direccion_r' => 'SIN DIRECCION',
            'nombre_d' => 'SIN DESTINATARIO',
            'telefono_d' => null,
            'direccion_d' => 'SIN DIRECCION',
            'mapa' => null,
            'provincia' => null,
            'peso' => $peso,
            'precio' => null,
            'tarifa_contrato_id' => null,
            'fecha_recojo' => now(),
            'observacion' => 'REGISTRO RAPIDO DESDE ALMACEN EMS',
            'justificacion' => null,
            'imagen' => null,
        ]);

        $tarifaAplicada = $this->applyTarifaContratoPricing($contrato);

        $this->selectedContratos = collect($this->selectedContratos)
            ->map(fn ($id) => (string) $id)
            ->push((string) $contrato->id)
            ->unique()
            ->values()
            ->all();

        $this->dispatch('closeContratoRegistrarModal');
        session()->flash(
            'success',
            'Contrato registrado correctamente en ALMACEN.'
            . ($empresaId ? ' Empresa detectada y asignada.' : ' No se detecto empresa por codigo.')
            . ($tarifaAplicada ? ' Precio calculado automaticamente.' : ' Precio pendiente hasta asignar una tarifa coincidente.')
        );
    }

    public function openContratoPesoModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_CONTRACT_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->contratoCodigoPeso = '';
        $this->contratoPeso = '';
        $this->contratoDestino = '';
        $this->contratoPesoContratoId = null;
        $this->contratoPesoResumen = null;
        $this->resetValidation([
            'contratoCodigoPeso',
            'contratoPeso',
            'contratoDestino',
            'contratoPesoContratoId',
        ]);

        $this->dispatch('openContratoPesoModal');
    }

    public function buscarContratoParaPeso()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_CONTRACT_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'contratoCodigoPeso' => 'required|string|max:50',
        ], [], [
            'contratoCodigoPeso' => 'codigo',
        ]);

        $codigo = strtoupper(trim((string) $validated['contratoCodigoPeso']));
        $contrato = $this->findContratoForPesoByCodigo($codigo);

        if (!$contrato) {
            $this->contratoPesoContratoId = null;
            $this->contratoPesoResumen = null;
            session()->flash('error', 'No se encontro un contrato en ALMACEN con ese codigo.');
            return;
        }

        $this->hydrateContratoPesoDetectedData($contrato);
        session()->flash('success', 'Contrato detectado. Ya puedes guardar peso y destino.');
    }

    public function guardarPesoContratoPorCodigo()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_CONTRACT_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'contratoCodigoPeso' => 'required|string|max:50',
            'contratoPeso' => 'required|numeric|min:0.001',
            'contratoDestino' => 'nullable|string|max:120',
        ], [], [
            'contratoCodigoPeso' => 'codigo',
            'contratoPeso' => 'peso',
            'contratoDestino' => 'destino',
        ]);

        $codigo = strtoupper(trim((string) $validated['contratoCodigoPeso']));
        $contrato = $this->findContratoForPesoByCodigo($codigo);
        if (!$contrato) {
            $this->contratoPesoContratoId = null;
            $this->contratoPesoResumen = null;
            $this->addError('contratoCodigoPeso', 'No se encontro un contrato en ALMACEN con ese codigo.');
            return;
        }

        $this->hydrateContratoPesoDetectedData($contrato);
        $teniaTarifaAsignada = (int) ($contrato->tarifa_contrato_id ?? 0) > 0;
        $contrato->peso = round((float) $validated['contratoPeso'], 3);
        $destino = trim((string) ($validated['contratoDestino'] ?? ''));
        if ($destino !== '') {
            $destinoNormalizado = strtoupper($destino);
            $destinoActual = strtoupper(trim((string) $contrato->destino));
            if ($destinoNormalizado !== $destinoActual) {
                $contrato->destino = $destinoNormalizado;
                // Si cambia departamento, la provincia previa puede quedar inconsistente.
                $contrato->provincia = null;
                $contrato->tarifa_contrato_id = null;
            }
        }
        $tarifaAplicada = $this->applyTarifaContratoPricing($contrato, $teniaTarifaAsignada);

        $this->contratoCodigoPeso = '';
        $this->contratoPeso = '';
        $this->contratoDestino = '';
        $this->contratoPesoContratoId = null;
        $this->contratoPesoResumen = null;
        $this->resetValidation([
            'contratoCodigoPeso',
            'contratoPesoContratoId',
            'contratoPeso',
            'contratoDestino',
        ]);

        session()->flash(
            'success',
            $tarifaAplicada
                ? 'Peso actualizado y precio calculado automaticamente para contrato.'
                : 'Peso actualizado, pero no se encontro tarifa para calcular el precio automaticamente.'
        );
    }

    protected function findContratoForPesoByCodigo(string $codigo): ?RecojoContrato
    {
        $userCity = trim((string) optional(Auth::user())->ciudad);
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');

        if (!$estadoAlmacenId) {
            return null;
        }

        return RecojoContrato::query()
            ->when($userCity !== '', function ($query) use ($userCity) {
                $query->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->where('estados_id', (int) $estadoAlmacenId)
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('trim(upper(codigo)) = trim(upper(?))', [$codigo])
                    ->orWhereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigo]);
            })
            ->first([
                'id',
                'codigo',
                'cod_especial',
                'empresa_id',
                'origen',
                'destino',
                'provincia',
                'peso',
                'tarifa_contrato_id',
                'nombre_r',
                'nombre_d',
            ]);
    }

    protected function hydrateContratoPesoDetectedData(RecojoContrato $contrato): void
    {
        $this->contratoPesoContratoId = (int) $contrato->id;
        $this->contratoPeso = $contrato->peso !== null ? (string) $contrato->peso : '';
        $this->contratoDestino = (string) ($contrato->destino ?? '');
        $this->contratoPesoResumen = [
            'codigo' => (string) $contrato->codigo,
            'cod_especial' => (string) ($contrato->cod_especial ?? ''),
            'remitente' => (string) ($contrato->nombre_r ?? ''),
            'destinatario' => (string) ($contrato->nombre_d ?? ''),
            'origen' => (string) ($contrato->origen ?? ''),
        ];

        $this->selectedContratos = collect($this->selectedContratos)
            ->map(fn ($id) => (string) $id)
            ->push((string) $contrato->id)
            ->unique()
            ->values()
            ->all();

        $this->resetValidation(['contratoPesoContratoId']);
    }

    protected function applyTarifaContratoPricing(RecojoContrato $contrato, bool $allowAutoResolve = false): bool
    {
        $peso = round((float) $contrato->peso, 3);
        $contrato->peso = $peso;

        $empresaId = (int) ($contrato->empresa_id ?? 0);
        if ($peso <= 0 || $empresaId <= 0) {
            $contrato->precio = null;
            if ($empresaId <= 0) {
                $contrato->tarifa_contrato_id = null;
            }
            $contrato->save();

            return false;
        }

        $tarifa = null;
        $tarifaIdActual = (int) ($contrato->tarifa_contrato_id ?? 0);
        if ($tarifaIdActual > 0) {
            $tarifa = TarifaContrato::query()
                ->where('id', $tarifaIdActual)
                ->paraEmpresa($empresaId, false)
                ->first();
        }

        if (!$tarifa && $allowAutoResolve) {
            $tarifa = $this->resolveTarifaContratoForContrato($contrato);
        }

        if (!$tarifa) {
            $contrato->precio = null;
            $contrato->tarifa_contrato_id = null;
            $contrato->save();

            return false;
        }

        $contrato->tarifa_contrato_id = (int) $tarifa->id;
        $contrato->precio = $this->calculatePrecioContrato(
            $peso,
            (float) $tarifa->kilo,
            (float) $tarifa->kilo_extra
        );
        $contrato->save();

        return true;
    }

    public function openTiktokerPesoModal()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_TIKTOKER_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->tiktokerCodigoPeso = '';
        $this->tiktokerPeso = '';
        $this->tiktokerSolicitudId = null;
        $this->tiktokerPesoResumen = null;
        $this->resetValidation([
            'tiktokerCodigoPeso',
            'tiktokerPeso',
            'tiktokerSolicitudId',
        ]);

        $this->dispatch('openTiktokerPesoModal');
    }

    public function buscarSolicitudTiktokerParaPeso()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_TIKTOKER_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'tiktokerCodigoPeso' => 'required|string|max:50',
        ], [], [
            'tiktokerCodigoPeso' => 'codigo',
        ]);

        $codigo = strtoupper(trim((string) $validated['tiktokerCodigoPeso']));
        $solicitud = $this->findSolicitudTiktokerForPesoByCodigo($codigo);

        if (!$solicitud) {
            $this->tiktokerSolicitudId = null;
            $this->tiktokerPesoResumen = null;
            session()->flash('error', 'No se encontro una solicitud Delivery Express valida con ese codigo.');
            return;
        }

        $this->hydrateSolicitudTiktokerPesoDetectedData($solicitud);
        session()->flash('success', 'Solicitud Delivery Express detectada. Ya puedes asignar el peso.');
    }

    public function guardarPesoSolicitudTiktoker()
    {
        $this->authorizePermission(self::ALMACEN_EMS_WEIGH_TIKTOKER_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $validated = $this->validate([
            'tiktokerCodigoPeso' => 'required|string|max:50',
            'tiktokerPeso' => 'required|numeric|min:0.001',
        ], [], [
            'tiktokerCodigoPeso' => 'codigo',
            'tiktokerPeso' => 'peso',
        ]);

        $codigo = strtoupper(trim((string) $validated['tiktokerCodigoPeso']));
        $solicitud = $this->findSolicitudTiktokerForPesoByCodigo($codigo);

        if (!$solicitud) {
            $this->tiktokerSolicitudId = null;
            $this->tiktokerPesoResumen = null;
            $this->addError('tiktokerCodigoPeso', 'No se encontro una solicitud Delivery Express valida con ese codigo.');
            return;
        }

        $this->hydrateSolicitudTiktokerPesoDetectedData($solicitud);

        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        if (!$estadoAlmacenId) {
            session()->flash('error', 'No existe el estado ALMACEN en la tabla estados.');
            return;
        }

        try {
            [$tarifario, $precio] = $this->resolveTarifarioTiktokerYPrecio(
                (int) $solicitud->servicio_extra_id,
                (string) $solicitud->origen,
                (int) $solicitud->destino_id,
                (float) $validated['tiktokerPeso'],
                (bool) $solicitud->pago_destinatario,
                (bool) $solicitud->paquete_muy_grande,
                (bool) $solicitud->recargo_volumen
            );
        } catch (\RuntimeException $exception) {
            $this->addError('tiktokerPeso', $exception->getMessage());
            return;
        }

        $solicitud->peso = round((float) $validated['tiktokerPeso'], 3);
        $solicitud->precio = $precio;
        $solicitud->tarifario_tiktoker_id = (int) $tarifario->id;
        $solicitud->estado_id = (int) $estadoAlmacenId;
        $solicitud->save();

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId > 0) {
            $this->registerEventosTiktoker(
                [$solicitud],
                $actorUserId,
                TiktokerEvent::resolveId(TiktokerEvent::RECIBIDA_ALMACEN)
            );
        }

        $this->selectedSolicitudes = collect($this->selectedSolicitudes)
            ->map(fn ($id) => (string) $id)
            ->push((string) $solicitud->id)
            ->unique()
            ->values()
            ->all();

        $this->tiktokerCodigoPeso = '';
        $this->tiktokerPeso = '';
        $this->tiktokerSolicitudId = null;
        $this->tiktokerPesoResumen = null;
        $this->resetValidation([
            'tiktokerCodigoPeso',
            'tiktokerPeso',
            'tiktokerSolicitudId',
        ]);

        $this->dispatch('closeTiktokerPesoModal');
        session()->flash('success', 'Peso asignado a solicitud Delivery Express, precio de peso1 conservado y estado cambiado a ALMACEN.');
    }

    protected function findSolicitudTiktokerForPesoByCodigo(string $codigo): ?SolicitudCliente
    {
        $estadoSolicitudId = $this->findEstadoId('SOLICITUD');
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');

        if (!$estadoSolicitudId && !$estadoAlmacenId) {
            return null;
        }

        return SolicitudCliente::query()
            ->where(function ($query) use ($estadoSolicitudId, $estadoAlmacenId) {
                $aplicado = false;

                if ($estadoSolicitudId) {
                    $query->where('estado_id', (int) $estadoSolicitudId);
                    $aplicado = true;
                }

                if ($estadoAlmacenId) {
                    if ($aplicado) {
                        $query->orWhere('estado_id', (int) $estadoAlmacenId);
                    } else {
                        $query->where('estado_id', (int) $estadoAlmacenId);
                    }
                    $aplicado = true;
                }

                if (!$aplicado) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->whereNotNull('servicio_extra_id')
            ->whereNotNull('destino_id')
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('trim(upper(codigo_solicitud)) = trim(upper(?))', [$codigo])
                    ->orWhereRaw('trim(upper(COALESCE(barcode, \'\'))) = trim(upper(?))', [$codigo]);
            })
            ->first([
                'id',
                'codigo_solicitud',
                'barcode',
                'estado_id',
                'origen',
                'ciudad',
                'peso',
                'precio',
                'servicio_extra_id',
                'destino_id',
                'pago_destinatario',
                'paquete_muy_grande',
                'recargo_volumen',
                'nombre_remitente',
                'nombre_destinatario',
                'telefono_destinatario',
            ]);
    }

    protected function hydrateSolicitudTiktokerPesoDetectedData(SolicitudCliente $solicitud): void
    {
        $this->tiktokerSolicitudId = (int) $solicitud->id;
        $this->tiktokerPeso = $solicitud->peso !== null ? (string) $solicitud->peso : '';
        $this->tiktokerPesoResumen = [
            'codigo' => (string) ($solicitud->codigo_solicitud ?: $solicitud->barcode ?: 'SIN CODIGO'),
            'origen' => (string) ($solicitud->origen ?? ''),
            'destino' => (string) ($solicitud->ciudad ?? ''),
            'remitente' => (string) ($solicitud->nombre_remitente ?? ''),
            'destinatario' => (string) ($solicitud->nombre_destinatario ?? ''),
            'precio' => $solicitud->precio !== null ? number_format((float) $solicitud->precio, 2, '.', '') : null,
        ];

        $this->resetValidation(['tiktokerSolicitudId']);
    }

    protected function resolveTarifaContratoForContrato(RecojoContrato $contrato): ?TarifaContrato
    {
        $empresaId = (int) ($contrato->empresa_id ?? 0);
        $origen = $this->normalizeTarifaText((string) ($contrato->origen ?? ''));
        $destino = $this->normalizeTarifaText((string) ($contrato->destino ?? ''));
        $provincia = $this->normalizeTarifaText((string) ($contrato->provincia ?? ''));

        if ($empresaId <= 0 || $origen === '' || $destino === '') {
            return null;
        }

        $tarifas = TarifaContrato::query()
            ->paraEmpresa($empresaId)
            ->whereRaw('trim(upper(origen)) = ?', [$origen])
            ->whereRaw('trim(upper(destino)) = ?', [$destino])
            ->orderByDesc('id')
            ->get()
            ->reject(fn (TarifaContrato $tarifa) => $tarifa->zonaLocal() !== null);

        if ($provincia !== '') {
            $exacta = $tarifas->first(fn (TarifaContrato $tarifa) => $this->normalizeTarifaText((string) $tarifa->provincia) === $provincia);

            if ($exacta) {
                return $exacta;
            }
        }

        return $tarifas->first(fn (TarifaContrato $tarifa) => $tarifa->provincia === null)
            ?? ($tarifas->count() === 1 ? $tarifas->first() : null);
    }

    protected function calculatePrecioContrato(float $peso, float $precioBaseKilo, float $precioKiloExtra): float
    {
        if ($peso <= 0) {
            return 0.00;
        }

        if ($peso <= 1.0) {
            return round($precioBaseKilo, 2);
        }

        $bloquesExtra = max(0, (int) ceil($peso - 1.0));

        return round($precioBaseKilo + ($bloquesExtra * $precioKiloExtra), 2);
    }

    protected function formatPesoEditable($peso): string
    {
        if ($peso === null || $peso === '') {
            return '';
        }

        return number_format((float) $peso, 3, '.', '');
    }

    protected function normalizeTarifaText(string $value): string
    {
        return mb_strtoupper(trim($value));
    }

    protected function composeCn33Remitente(?string $nombreRemitente, ?string $empresaNombre): string
    {
        $nombre = trim((string) $nombreRemitente);
        $empresa = trim((string) $empresaNombre);

        if ($empresa === '') {
            return $nombre !== '' ? $nombre : 'SIN REMITENTE';
        }

        if ($nombre === '' || in_array(strtoupper($nombre), ['SIN REMITENTE', '-'], true)) {
            return $empresa;
        }

        if (stripos($nombre, $empresa) !== false) {
            return $nombre;
        }

        return $nombre . ' / ' . $empresa;
    }

    protected function resolveEmpresaIdByCodigoContrato(string $codigo): ?int
    {
        $codigoNormalizado = strtoupper(trim((string) $codigo));
        if ($codigoNormalizado === '') {
            return null;
        }

        $empresaIdPorCodigo = CodigoEmpresa::query()
            ->whereRaw('trim(upper(codigo)) = ?', [$codigoNormalizado])
            ->value('empresa_id');

        if (!empty($empresaIdPorCodigo)) {
            return (int) $empresaIdPorCodigo;
        }

        if (preg_match('/^C([A-Z0-9]+)[A-Z]\d{5}BO$/', $codigoNormalizado, $matches)) {
            $codigoCliente = strtoupper(trim((string) ($matches[1] ?? '')));
            if ($codigoCliente !== '') {
                $empresaIdPorCliente = Empresa::query()
                    ->whereRaw('trim(upper(codigo_cliente)) = ?', [$codigoCliente])
                    ->value('id');

                if (!empty($empresaIdPorCliente)) {
                    return (int) $empresaIdPorCliente;
                }
            }
        }

        return null;
    }

    public function toggleCn33Reprint()
    {
        $this->authorizePermission(self::ALMACEN_EMS_REPRINT_CN33_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->showCn33Reprint = !$this->showCn33Reprint;
        if (!$this->showCn33Reprint) {
            $this->cn33Despacho = '';
        }
    }

    public function toggleCn38Generate(): void
    {
        $this->authorizePermission(self::ALMACEN_EMS_REPRINT_CN33_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->showCn38Generate = !$this->showCn38Generate;
        if (!$this->showCn38Generate) {
            $this->cn38Despacho = '';
            $this->resetCn38BagConfig();
        }
    }

    public function cargarCn38DesdeCn33(): void
    {
        $this->authorizePermission(self::ALMACEN_EMS_REPRINT_CN33_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $despacho = strtoupper(trim((string) $this->cn38Despacho));
        if ($despacho === '') {
            session()->flash('error', 'Ingresa el despacho (cod_especial) del CN-33 para cargar el CN-38.');
            return;
        }

        [$idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper] = $this->resolveCn38SelectionIds($despacho);

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'No se encontraron registros para el despacho ' . $despacho . '.');
            return;
        }

        $this->selectedPaquetes = collect($idsEms)
            ->map(fn ($id) => (string) ((int) $id))
            ->values()
            ->all();

        $this->selectedPaquetesInt = collect($idsInt)
            ->map(fn ($id) => (string) ((int) $id))
            ->values()
            ->all();

        $this->selectedContratos = collect($idsContratos)
            ->map(fn ($id) => (string) ((int) $id))
            ->values()
            ->all();

        $this->selectedSolicitudes = collect($idsSolicitudes)
            ->map(fn ($id) => (string) ((int) $id))
            ->values()
            ->all();

        $this->selectedPostalShopper = collect($idsPostalShopper)
            ->map(fn ($id) => (string) ((int) $id))
            ->values()
            ->all();

        $totalPeso = $this->buildCn38DispatchSummaryRows()->sum(fn ($row) => (float) ($row->peso_total ?? 0));
        $this->cn38BagCount = 1;
        $this->cn38BagWeights = [number_format((float) $totalPeso, 3, '.', '')];

        session()->flash(
            'success',
            'CN-33 ' . $despacho . ' anadido a la prelista CN-38/CN-41. Registros cargados: '
            . (count($idsEms) + count($idsInt) + count($idsContratos) + count($idsSolicitudes) + count($idsPostalShopper))
            . '. Postal Shopper: ' . count($idsPostalShopper) . '.'
        );

    }

    public function updatedCn38BagCount($value): void
    {
        $count = max(1, (int) $value);
        $this->cn38BagCount = $count;
        $this->syncCn38BagWeights($count);
    }

    public function updatedCn38BagWeights($value, $key): void
    {
        $this->cn38BagWeights[$key] = $this->normalizeCn38BagWeight($value);
    }

    public function updatedFiltroOrigenTransito($value): void
    {
        $this->filtroOrigenTransito = strtoupper(trim((string) $value));
        $this->resetPage();
    }

    public function updatedFiltroDestinoTransito($value): void
    {
        $this->filtroDestinoTransito = strtoupper(trim((string) $value));
        $this->resetPage();
    }

    public function limpiarFiltrosTransito(): void
    {
        $this->filtroOrigenTransito = '';
        $this->filtroDestinoTransito = '';
        $this->search = '';
        $this->searchQuery = '';
        $this->resetPage();
    }

    public function openCodEspecialDetalle(string $codEspecial): void
    {
        $codEspecial = strtoupper(trim($codEspecial));

        if ($codEspecial === '' || $codEspecial === '-') {
            return;
        }

        $this->codEspecialDetalle = $codEspecial;
        $this->codEspecialDetalleRows = $this->codEspecialDetalleRows($codEspecial)
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->dispatch('openCodEspecialDetalleModal');
    }

    public function toggleCn33Assign()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->showCn33Assign = !$this->showCn33Assign;
        if (!$this->showCn33Assign) {
            $this->cn33ManualCodigo = '';
        }
    }

    public function prepararAnadirSeleccionadosCn33(): void
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->cn33ManualCodigo = strtoupper(trim((string) $this->cn33ManualCodigo));
        $this->cn33DestinoConfirmacion = '';

        if (!$this->isExistingCn33Code($this->cn33ManualCodigo)) {
            $this->dispatch('openCn33CodeErrorModal');
            return;
        }

        $this->cn33DestinoConfirmacion = (string) $this->resolveCn33Destino($this->cn33ManualCodigo);

        $this->dispatch('openConfirmarCn33Modal');
    }

    public function reimprimirCn33()
    {
        $this->authorizePermission($this->cn33ReprintPermission());

        if (!$this->isAlmacenEms && !$this->isEnTransitoEms) {
            return;
        }

        $despacho = strtoupper(trim((string) $this->cn33Despacho));
        if ($despacho === '') {
            session()->flash('error', 'Ingresa el despacho (cod_especial) para reimprimir CN-33.');
            return;
        }

        $paquetes = PaqueteEms::query()
            ->whereRaw('trim(upper(cod_especial)) = trim(upper(?))', [$despacho])
            ->with(['user:id,empresa_id', 'user.empresa:id,nombre'])
            ->orderBy('id')
            ->get($this->paqueteEmsColumns([
                'id',
                'codigo',
                'cod_especial',
                'origen',
                'ciudad',
                'cantidad',
                'peso',
                'nombre_remitente',
                'user_id',
                'envio_cn33',
                'created_at',
                'updated_at',
            ]));

        $contratos = RecojoContrato::query()
            ->whereRaw('trim(upper(cod_especial)) = trim(upper(?))', [$despacho])
            ->with(['empresa:id,nombre'])
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'cod_especial',
                'empresa_id',
                'origen',
                'destino',
                'peso',
                'nombre_r',
                'user_id',
                'observacion',
                'envio_cn33',
                'created_at',
                'updated_at',
            ]);

        $solicitudes = SolicitudCliente::query()
            ->whereRaw('trim(upper(cod_especial)) = trim(upper(?))', [$despacho])
            ->orderBy('id')
            ->get([
                'id',
                'codigo_solicitud',
                'barcode',
                'cod_especial',
                'origen',
                'ciudad',
                'cantidad',
                'peso',
                'nombre_remitente',
                'observacion',
                'envio_cn33',
                'created_at',
                'updated_at',
            ]);

        $paquetesInt = PaqueteInt::query()
            ->whereRaw('trim(upper(cod_especial)) = trim(upper(?))', [$despacho])
            ->orderBy('id')
            ->get([
                'id',
                'cod_especial',
                'codigo',
                'origen',
                'peso',
                'destino',
                'envio_cn33',
                'created_at',
                'updated_at',
            ]);

        $postalShopper = PaqueteIntPostalShepper::query()
            ->whereRaw('trim(upper(cod_especial)) = trim(upper(?))', [$despacho])
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'cod_especial',
                'origen',
                'destino',
                'destino_original',
                'cantidad',
                'peso',
                'observacion',
                'envio_cn33',
                'created_at',
                'updated_at',
            ]);

        if ($paquetes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty() && $paquetesInt->isEmpty() && $postalShopper->isEmpty()) {
            session()->flash('error', 'No se encontraron paquetes, contratos, solicitudes ni Postal Shopper para el despacho ' . $despacho . '.');
            return;
        }

        $rowsPdf = collect($paquetes->map(function ($paquete) {
            return (object) [
                'codigo' => $paquete->codigo,
                'origen' => $paquete->origen,
                'cantidad' => (int) ($paquete->cantidad ?? 1),
                'peso' => (float) ($paquete->peso ?? 0),
                'nombre_remitente' => $this->composeCn33Remitente(
                    $paquete->nombre_remitente,
                    optional(optional($paquete->user)->empresa)->nombre
                ),
                'observacion' => (string) ($paquete->observacion ?? ''),
            ];
        })->all())
            ->concat($contratos->map(function ($contrato) {
                return (object) [
                    'codigo' => $contrato->codigo,
                    'origen' => $contrato->origen,
                    'cantidad' => 1,
                    'peso' => (float) ($contrato->peso ?? 0),
                    'nombre_remitente' => $this->composeCn33Remitente(
                        $contrato->nombre_r,
                        optional($contrato->empresa)->nombre
                    ),
                    'observacion' => (string) ($contrato->observacion ?? ''),
                ];
            })->all())
            ->concat($solicitudes->map(function ($solicitud) {
                return (object) [
                    'codigo' => $solicitud->codigo_solicitud ?: ($solicitud->barcode ?: 'SIN CODIGO'),
                    'origen' => $solicitud->origen,
                    'cantidad' => (int) ($solicitud->cantidad ?? 1),
                    'peso' => (float) ($solicitud->peso ?? 0),
                    'nombre_remitente' => (string) ($solicitud->nombre_remitente ?? 'SIN REMITENTE'),
                    'observacion' => (string) ($solicitud->observacion ?? ''),
                ];
            })->all())
            ->concat($paquetesInt->map(function ($paqueteInt) {
                return (object) [
                    'codigo' => $paqueteInt->codigo,
                    'origen' => (string) ($paqueteInt->origen ?? trim((string) optional(Auth::user())->ciudad)),
                    'cantidad' => 1,
                    'peso' => (float) ($paqueteInt->peso ?? 0),
                    'nombre_remitente' => 'PAQUETE INT',
                    'observacion' => 'INT',
                ];
            })->all())
            ->concat($postalShopper->map(function ($paquete) {
                return (object) [
                    'codigo' => $paquete->codigo,
                    'origen' => (string) ($paquete->origen ?? ''),
                    'cantidad' => (int) ($paquete->cantidad ?? 1),
                    'peso' => (float) ($paquete->peso ?? 0),
                    'nombre_remitente' => 'POSTAL SHOPPER',
                    'observacion' => $this->postalShopperObservationForReport($paquete),
                ];
            })->all())
            ->values();

        $generatedAt = collect([$paquetes->max('envio_cn33'), $contratos->max('envio_cn33'), $solicitudes->max('envio_cn33'), $paquetesInt->max('envio_cn33'), $postalShopper->max('envio_cn33')])
            ->filter()
            ->sortDesc()
            ->first()
            ?: collect([$paquetes->max('updated_at'), $contratos->max('updated_at'), $solicitudes->max('updated_at'), $paquetesInt->max('updated_at'), $postalShopper->max('updated_at')])
            ->filter()
            ->sortDesc()
            ->first() ?: now();
        $loggedUserName = trim((string) optional(Auth::user())->name);
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);
        $destinationCity = trim((string) (optional($paquetes->first())->ciudad ?? optional($contratos->first())->destino ?? optional($solicitudes->first())->ciudad ?? optional($paquetesInt->first())->destino ?? optional($postalShopper->first())->destino));

        $pdf = Pdf::loadView('paquetes_ems.reporte-regional', [
            'paquetes' => $rowsPdf,
            'generatedAt' => $generatedAt,
            'currentManifiesto' => $despacho,
            'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
            'destinationCity' => $destinationCity !== '' ? $destinationCity : 'N/A',
            'destinationProvince' => '',
            'selectedTransport' => 'N/A',
            'numeroVuelo' => '-',
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
        ])->setPaper('a4', 'portrait');

        session()->flash('success', 'Reimpresion CN-33 generada para despacho ' . $despacho . '.');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'cn33-' . $despacho . '-reimpresion.pdf');
    }

    public function reimprimirCn33Detalle()
    {
        if (!$this->isEnTransitoEms) {
            return;
        }

        $this->cn33Despacho = strtoupper(trim((string) $this->codEspecialDetalle));

        return $this->reimprimirCn33();
    }

    public function openCn38PrintOptionsModal(): void
    {
        $this->authorizePermission(self::ALMACEN_EMS_REPRINT_CN33_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $this->showCn38PrintOptionsModal = true;
        $this->dispatch('openCn38PrintOptionsModal');
    }

    public function cerrarCn38OpcionesImpresion(): void
    {
        $this->showCn38PrintOptionsModal = false;
        $this->dispatch('closeCn38PrintOptionsModal');
    }

    public function generarCn38()
    {
        return $this->generarCn38EnFormato('lq590', 'CN-38');
    }

    public function generarCn38Carta()
    {
        return $this->generarCn38EnFormato('carta', 'CN-38');
    }

    public function generarCn38Lq590()
    {
        return $this->generarCn38EnFormato('bond', 'CN-38');
    }

    public function generarCn41Lq590()
    {
        return $this->generarCn38EnFormato('bond', 'CN-41');
    }

    public function generarCn38Termica()
    {
        return $this->generarCn38EnFormato('termica', 'CN-38');
    }

    public function generarCn41Termica()
    {
        return $this->generarCn38EnFormato('termica', 'CN-41');
    }

    protected function generarCn38EnFormato(string $formato, string $documentType = 'CN-38')
    {
        $this->authorizePermission(self::ALMACEN_EMS_REPRINT_CN33_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $documentType = strtoupper(trim($documentType));
        if (!in_array($documentType, ['CN-38', 'CN-41'], true)) {
            $documentType = 'CN-38';
        }

        $idsEms = collect($this->selectedPaquetes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsInt = collect($this->selectedPaquetesInt)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsContratos = collect($this->selectedContratos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsSolicitudes = collect($this->selectedSolicitudes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsPostalShopper = collect($this->selectedPostalShopper)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $despacho = strtoupper(trim((string) $this->cn38Despacho));

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            if ($despacho === '') {
                session()->flash('error', 'Selecciona varios registros o ingresa el despacho CN-33 para generar el ' . $documentType . '.');
                return;
            }

            [$idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper] = $this->resolveCn38SelectionIds($despacho);

            if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
                session()->flash('error', 'No se encontraron registros para el despacho ' . $despacho . '.');
                return;
            }

            $this->selectedPaquetes = $idsEms;
            $this->selectedPaquetesInt = $idsInt;
            $this->selectedContratos = $idsContratos;
            $this->selectedSolicitudes = $idsSolicitudes;
            $this->selectedPostalShopper = $idsPostalShopper;
        }

        $rows = $this->buildCn38PdfDispatchRows($idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper);
        if ($rows->isEmpty()) {
            session()->flash('error', 'No se pudo construir el reporte ' . $documentType . ' con los registros seleccionados.');
            return;
        }

        $resolvedDespacho = $this->resolveCn38DisplayDespacho($rows->map(function ($row) {
            return (object) ['despacho' => $row->despacho ?? ''];
        }));

        if ($despacho === '') {
            $despacho = $resolvedDespacho;
        }

        if ($resolvedDespacho !== 'MULTIPLE' && $resolvedDespacho !== 'SELECCION') {
            $despacho = $resolvedDespacho;
            $bagRows = $this->buildCn38BagRows($rows, $despacho);

            if ($bagRows === null) {
                session()->flash('error', 'Completa el peso de todas las sacas para generar el ' . $documentType . '.');
                return;
            }

            $rows = $bagRows;
        }

        $totalPeso = (float) $rows->sum(fn ($row) => (float) ($row->peso_total ?? 0));
        $totalCantidad = (int) $rows->count();
        $generatedAt = collect($rows->pluck('updated_at'))
            ->filter()
            ->sortDesc()
            ->first() ?: now();

        $loggedUserName = trim((string) optional(Auth::user())->name);
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);
        $destinationCity = trim((string) ($rows->first()->destino ?? ''));

        $esTermica = $formato === 'termica';
        $esCarta = $formato === 'carta';
        $view = $esTermica
            ? 'paquetes_ems.cn38-termica'
            : ($esCarta ? 'paquetes_ems.cn38-carta' : 'paquetes_ems.cn38');

        $paper = $esTermica
            ? [0, 0, 226.77, max(651.97, (145 + ($rows->count() * 20)) * 72 / 25.4)]
            : ($esCarta ? 'letter' : 'a4');

        try {
            $pdf = Pdf::loadView($view, [
                'rows' => $rows->values(),
                'despacho' => $despacho,
                'generatedAt' => $generatedAt,
                'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
                'destinationCity' => $destinationCity !== '' ? $destinationCity : 'N/A',
                'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
                'totalPeso' => $totalPeso,
                'totalCantidad' => $totalCantidad,
                'selectedTransport' => trim((string) $this->cn38TransportMode) !== '' ? trim((string) $this->cn38TransportMode) : 'TERRESTRE',
                'transportNumber' => 'S/N',
                'documentType' => $documentType,
            ])->setPaper($paper, 'portrait');
        } catch (\Throwable $exception) {
            report($exception);

            $this->cerrarCn38OpcionesImpresion();
            session()->flash('error', 'No se pudo generar el ' . $documentType . '. Revisa la plantilla o los datos del despacho e intenta nuevamente.');

            return;
        }

        $this->cerrarCn38OpcionesImpresion();

        $formatoLabel = $esTermica ? 'TERMICA TMII 20' : ($esCarta ? 'CARTA' : 'HOJA BOND');
        session()->flash('success', $documentType . ' generado en formato ' . $formatoLabel . ' con ' . $rows->count() . ' despacho(s).');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, strtolower(str_replace('-', '', $documentType)) . '-' . $despacho . '-' . ($esTermica ? 'termica' : ($esCarta ? 'carta' : 'bond')) . '.pdf');
    }

    public function openEditModal($id)
    {
        $this->authorizePermission($this->modeFeaturePermission('edit'));

        $paquete = PaqueteEms::query()->with('formulario')->findOrFail($id);
        $formulario = $paquete->formulario;

        if (empty($this->destinos)) {
            $this->loadDestinos();
        }

        $this->editingId = $paquete->id;
        $this->origen = $formulario->origen ?? $paquete->origen;
        $this->tipo_correspondencia = $formulario->tipo_correspondencia ?? $paquete->tipo_correspondencia;
        $this->servicio_especial = $formulario->servicio_especial ?? $paquete->servicio_especial;
        $this->contenido = $formulario->contenido ?? $paquete->contenido;
        $this->cantidad = $formulario->cantidad ?? $paquete->cantidad;
        $this->peso = $formulario->peso ?? $paquete->peso;
        $this->codigo = $formulario->codigo ?? $paquete->codigo;
        $this->precio = $formulario->precio ?? $paquete->precio;
        $this->nombre_remitente = $formulario->nombre_remitente ?? $paquete->nombre_remitente;
        $this->nombre_envia = $formulario->nombre_envia ?? $paquete->nombre_envia;
        $this->carnet = $formulario->carnet ?? $paquete->carnet;
        $this->telefono_remitente = $formulario->telefono_remitente ?? $paquete->telefono_remitente;
        $this->nombre_destinatario = $formulario->nombre_destinatario ?? $paquete->nombre_destinatario;
        $this->telefono_destinatario = $formulario->telefono_destinatario ?? $paquete->telefono_destinatario;
        $this->correo_electronico = $formulario->correo_electronico ?? $paquete->correo_electronico ?? '';
        $this->direccion = $formulario->direccion ?? $paquete->direccion;
        $this->referencia = $formulario->referencia ?? $paquete->referencia ?? '';
        $this->observacion = (string) ($paquete->observacion ?? '');
        $this->ciudad = $this->normalizeDestinoNombre((string) ($formulario->ciudad ?? $paquete->ciudad));
        $this->tarifario_id = $formulario->tarifario_id ?? $paquete->tarifario_id;
        $this->tarifario_version_id = $paquete->tarifario_version_id;
        $this->tarifario_snapshot = $paquete->tarifario_snapshot;
        $this->estado_id = $paquete->estado_id;
        $this->servicio_id = optional($paquete->tarifario)->servicio_id;
        if ($this->isCreateEms) {
            $this->servicios = $this->serviciosDisponiblesQuery()->orderBy('nombre_servicio')->get();
        } else {
            $this->servicios = $this->serviciosDelTarifarioPadreVigenteQuery()->orderBy('nombre_servicio')->get();
        }
        $this->destino_id = optional($paquete->tarifario)->destino_id;
        $this->auto_codigo = false;

        $this->refreshEmsState();
        $this->setUserOrigenId();
        $this->applyTarifarioMatch();

        $this->dispatch('openPaqueteModal');
    }

    public function save()
    {
        $permission = $this->editingId
            ? $this->modeFeaturePermission('edit')
            : $this->modeFeaturePermission('create');

        $this->authorizePermission($permission);
        $this->validarServicioDisponible();

        $user = Auth::user();
        if (!$user) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $this->setOrigenFromUser();
        if ($this->isAlmacenEms) {
            $this->tipo_correspondencia = 'OFICIAL';
        }

        if (!$this->isCertificadoShipment()) {
            $this->applyTarifarioMatch();
            if (!$this->tarifario_id) {
                $this->addError('peso', 'No existe tarifario para este servicio y peso.');
                return;
            }
        } else {
            $this->tarifario_id = null;
            $this->precio = $this->isOficialShipment() ? 0 : null;
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
        }

        $this->precio_confirm = $this->precio;

        if ($this->auto_codigo) {
            $this->codigo = $this->generateCodigo();
        }

        $this->normalizeCreateFormFields();
        $this->ciudad = $this->normalizeDestinoNombre((string) $this->ciudad);
        $this->validate($this->rules());

        $this->numeroCopias = 1;

        $this->showPaqueteConfirmModal = true;
        $this->dispatch('openPaqueteConfirm');
    }

    public function closePaqueteConfirmModal()
    {
        $this->showPaqueteConfirmModal = false;
        $this->dispatch('closePaqueteConfirm');
    }

    public function saveConfirmed()
    {
        $permission = $this->editingId
            ? $this->modeFeaturePermission('edit')
            : $this->modeFeaturePermission('create');

        $this->authorizePermission($permission);
        $this->validarServicioDisponible();
        if ($this->isCreateEms) {
            $this->validateOnly('servicio_especial');
        }

        $user = Auth::user();
        if (!$user) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        if (!$this->isCertificadoShipment()) {
            $this->applyTarifarioMatch();
        } else {
            $this->tarifario_id = null;
            $this->precio = $this->isOficialShipment() ? 0 : null;
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
        }
        if (! $this->isCertificadoShipment() && (
            ! $this->tarifario_id
            || ($this->isCreateEms && ! $this->editingId && ! $this->tarifario_version_id)
        )) {
            $this->addError('peso', 'No existe un tramo de precio publicado para este servicio y peso.');
            return;
        }
        $this->ciudad = $this->normalizeDestinoNombre((string) $this->ciudad);
        $this->precio_confirm = $this->precio;

        if ($this->isCreateEms && is_array($this->tarifario_snapshot)) {
            $this->tarifario_snapshot['precio_final'] = round((float) ($this->precio ?? 0), 2);
            $this->tarifario_snapshot['calculo']['precio_calculado'] = round((float) ($this->precio ?? 0), 2);
            $this->tarifario_snapshot['calculo']['servicio_especial'] = (string) $this->servicio_especial;
            $this->tarifario_snapshot['calculo']['recargo_telefono'] = $this->hasTelefonoDestinatarioRecargo();
            $this->tarifario_snapshot['calculo']['recargo_30_por_ciento'] = (bool) $this->anadir_recargo_30;
        }

        if ($this->editingId) {
            $paquete = PaqueteEms::findOrFail($this->editingId);
            // En edicion, se mantiene el estado actual del paquete.
            $this->estado_id = $paquete->estado_id;
            $paquete->update($this->payload());
            $this->syncFormularioData($paquete);
            $this->saveRemitenteData();
            session()->flash('success', 'Paquete actualizado correctamente.');
        } else {
            $this->setOrigenFromUser();
            $this->setEstadoByMode();
            if (!$this->estado_id) {
                session()->flash('error', 'No se encontro el estado requerido para crear el paquete.');
                return;
            }
            $paquete = null;
            DB::transaction(function () use ($user, &$paquete) {
                if ($this->isCreateEms) {
                    // Recalcular al confirmar evita reutilizar la vista previa de otro registro.
                    if (DB::getDriverName() === 'pgsql') {
                        DB::select("SELECT pg_advisory_xact_lock(hashtext('ems_create_codigo'))");
                    }
                    $this->codigo = $this->generateCodigo();
                }
                $paquete = PaqueteEms::create($this->payload($user->id));
                $this->syncFormularioData($paquete);
                $this->saveRemitenteData();
                $this->linkPreregistroToPaquete($paquete, (int) $user->id);
                $this->registerAdmisionEvento($paquete, (int) $user->id);
            });

            $facturacionSyncOk = false;
            $facturacionSyncError = null;
            $correoEnviado = $this->sendPaqueteRecibidoEmail($paquete);

            if ($this->isCreateEms && $this->canUseFacturacionShortcut($user)) {
                try {
                    if ($this->isOficialShipment()) {
                        app(FacturacionCartService::class)->registerPaqueteEmsOficial($user, $paquete);
                    } else {
                        app(FacturacionCartService::class)->addPaqueteEms($user, $paquete);
                    }

                    $facturacionSyncOk = true;
                } catch (\Throwable $e) {
                    $facturacionSyncError = $e->getMessage();

                    logger()->warning('No se pudo sincronizar la admision EMS con facturacion, pero la admision ya fue guardada.', [
                        'user_id' => $user->id,
                        'paquete_id' => $paquete?->id,
                        'codigo' => $paquete?->codigo,
                        'oficial' => $this->isOficialShipment(),
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $successMessage = 'Paquete creado correctamente.';
            if ($correoEnviado === true) {
                $successMessage .= ' Se envio la confirmacion con la boleta al correo registrado.';
            }
            session()->flash('success', $successMessage);
            $warnings = [];
            if ($facturacionSyncError !== null) {
                $warnings[] = 'No se pudo sincronizar con Facturacion: ' . $facturacionSyncError;
            }
            if ($correoEnviado === false) {
                $warnings[] = 'No se pudo enviar el correo con la boleta. Revisa la configuracion SMTP.';
            }
            if ($warnings !== []) {
                session()->flash('warning', 'La admision se guardo correctamente. ' . implode(' ', $warnings));
            }
            $this->showPaqueteConfirmModal = false;
            $this->dispatch('closePaqueteConfirm');
            $this->dispatch('closePaqueteModal');
            if ($facturacionSyncOk) {
                $this->dispatch('facturacionCartSyncNeeded');
            }
            if ($this->isCreateEms) {
                $numeroCopias = $this->numeroCopiasNormalizado();
                $termicaUrl = route('paquetes-ems.boleta', ['paquete' => $paquete->id, 'copias' => $numeroCopias], false);
                $cartaUrl = route('paquetes-ems.boleta', ['paquete' => $paquete->id, 'formato' => 'carta', 'copias' => $numeroCopias], false);

                $this->resetForm();
                $this->setOrigenFromUser();
                $this->setUserOrigenId();
                $this->auto_codigo = true;
                $this->servicio_especial = 'IDA';
                $this->printTermicaUrl = $termicaUrl;
                $this->printCartaUrl = $cartaUrl;
                $this->printPaqueteId = $paquete->id;
                $this->printOptionsMessage = 'El paquete EMS fue registrado correctamente. Descarga o imprime el formato que necesites.';
                $this->printOptionsShouldRedirect = true;
                $this->showPrintOptionsModal = true;
                $this->dispatch('openPrintOptionsModal');
                return;
            }
            $this->resetForm();
            return $this->redirect(route('paquetes-ems.boleta', $paquete->id, false), navigate: false);
        }

        $this->showPaqueteConfirmModal = false;
        $this->dispatch('closePaqueteConfirm');
        $this->dispatch('closePaqueteModal');
        $this->resetForm();
    }

    public function abrirOpcionesReimpresion(int $paqueteId)
    {
        $this->authorizePermission($this->modeFeaturePermission('print'));

        $paquete = PaqueteEms::findOrFail($paqueteId);

        $this->numeroCopias = 1;
        $this->printPaqueteId = $paquete->id;
        $this->actualizarUrlsImpresion();
        $this->printOptionsMessage = 'Elige el formato para reimprimir la boleta EMS.';
        $this->printOptionsShouldRedirect = false;
        $this->showPrintOptionsModal = true;
        $this->dispatch('openPrintOptionsModal');
    }

    public function cerrarOpcionesImpresion()
    {
        $this->showPrintOptionsModal = false;
        $this->printTermicaUrl = '';
        $this->printCartaUrl = '';
        $this->printPaqueteId = null;
        $this->numeroCopias = 1;
        $this->printOptionsMessage = 'Elige el formato para descargar o imprimir.';
        $this->printOptionsShouldRedirect = false;
        $this->dispatch('closePrintOptionsModal');
    }

    public function updatedNumeroCopias($value): void
    {
        $this->numeroCopias = max(1, min(5, (int) $value));

        if ($this->printPaqueteId) {
            $this->actualizarUrlsImpresion();
        }
    }

    protected function actualizarUrlsImpresion(): void
    {
        if (!$this->printPaqueteId) {
            return;
        }

        $numeroCopias = $this->numeroCopiasNormalizado();
        $this->printTermicaUrl = route('paquetes-ems.boleta', [
            'paquete' => $this->printPaqueteId,
            'copias' => $numeroCopias,
        ], false);
        $this->printCartaUrl = route('paquetes-ems.boleta', [
            'paquete' => $this->printPaqueteId,
            'formato' => 'carta',
            'copias' => $numeroCopias,
        ], false);
    }

    protected function numeroCopiasNormalizado(): int
    {
        return max(1, min(5, (int) $this->numeroCopias));
    }

    public function volverDespuesDeImprimir()
    {
        $this->cerrarOpcionesImpresion();

        return redirect()->route('paquetes-ems.index');
    }

    public function mandarSeleccionadosGeneradosHoy()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'admision'));

        if (!$this->isAdmision) {
            return;
        }

        $this->generadosHoyCount = count($this->idsGeneradosHoyEnAdmision())
            + $this->paquetesIntPendientesHoyEnAdmisionQuery()->count();
        $this->dispatch('openGeneradosHoyModal');
    }

    public function confirmarMandarGeneradosHoy()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'admision'));

        if (!$this->isAdmision) {
            return;
        }

        $ids = $this->idsGeneradosHoyEnAdmision();
        $paquetesIntHoyCount = $this->paquetesIntPendientesHoyEnAdmisionQuery()->count();
        $this->generadosHoyCount = count($ids) + $paquetesIntHoyCount;

        if (empty($ids) && $paquetesIntHoyCount === 0) {
            $this->dispatch('closeGeneradosHoyModal');
            session()->flash('error', 'No hay paquetes EMS ni paquetes INT generados hoy en ADMISIONES para enviar.');
            return;
        }

        $this->selectedPaquetes = collect($ids)
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        $this->dispatch('closeGeneradosHoyModal');
        return $this->mandarSeleccionadosAlmacenEms(true);
    }

    public function mandarSeleccionadosSinFiltroFecha()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'admision'));

        return $this->mandarSeleccionadosAlmacenEms(false);
    }

    public function anadirSeleccionadosCn33()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (!$this->isAlmacenEms) {
            return;
        }

        $codEspecial = strtoupper(trim((string) $this->cn33ManualCodigo));
        if (!$this->isExistingCn33Code($codEspecial)) {
            $this->dispatch('closeConfirmarCn33Modal');
            $this->dispatch('openCn33CodeErrorModal');
            return;
        }

        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = collect($this->selectedPostalShopper)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $eventoSacaInternaSalidaId = TiktokerEvent::resolveId(TiktokerEvent::ENVIADA_SACA_INTERNA);
        if (!$eventoSacaInternaSalidaId) {
            session()->flash('error', 'No se pudo resolver el evento de saca interna para Delivery Express.');
            return;
        }

        $estadoTransitoId = $this->findEstadoId('TRANSITO');
        if (!$estadoTransitoId) {
            session()->flash('error', 'No existe el estado TRANSITO en la tabla estados.');
            return;
        }

        $eligibleEstadoIds = $this->regionalEligibleEstadoIds();
        if (empty($eligibleEstadoIds)) {
            session()->flash('error', 'No existen los estados ALMACEN/RECIBIDO/SOLICITUD en la tabla estados.');
            return;
        }

        $cn33Destino = $this->resolveCn33Destino($codEspecial);
        if ($cn33Destino === null) {
            session()->flash('error', 'No se encontro el destino del CN-33 ' . $codEspecial . '. Verifica que el codigo ya tenga paquetes asignados.');
            return;
        }

        $updated = 0;
        $actorUserId = (int) (auth()->id() ?? 0);
        $envioCn33At = now();

        DB::transaction(function () use ($idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper, $eligibleEstadoIds, $estadoTransitoId, $codEspecial, $cn33Destino, $eventoSacaInternaSalidaId, $actorUserId, $envioCn33At, &$updated) {
            if (!empty($idsEms)) {
                $paquetes = PaqueteEms::query()
                    ->whereIn('id', $idsEms)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->get(['id', 'codigo']);

                $updated += $paquetes->count();

                if ($paquetes->isNotEmpty()) {
                    PaqueteEms::query()
                        ->whereIn('id', $paquetes->pluck('id')->all())
                        ->update([
                            'cod_especial' => $codEspecial,
                            'envio_cn33' => $envioCn33At,
                            'estado_id' => (int) $estadoTransitoId,
                            'ciudad' => $cn33Destino,
                            'updated_at' => now(),
                        ]);

                    DB::table('paquetes_ems_formulario')
                        ->whereIn('paquete_ems_id', $paquetes->pluck('id')->all())
                        ->update([
                            'ciudad' => $cn33Destino,
                            'updated_at' => now(),
                        ]);

                    $this->registerEventosEms($paquetes, $actorUserId, (int) $eventoSacaInternaSalidaId);
                }
            }

            if (!empty($idsInt)) {
                $paquetesInt = PaqueteInt::query()
                    ->whereIn('id', $idsInt)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->get(['id', 'codigo']);

                $updated += $paquetesInt->count();

                if ($paquetesInt->isNotEmpty()) {
                    PaqueteInt::query()
                        ->whereIn('id', $paquetesInt->pluck('id')->all())
                        ->update([
                            'cod_especial' => $codEspecial,
                            'envio_cn33' => $envioCn33At,
                            'estado_id' => (int) $estadoTransitoId,
                            'destino' => $cn33Destino,
                            'updated_at' => now(),
                        ]);
                }
            }

            if (!empty($idsContratos)) {
                $contratos = RecojoContrato::query()
                    ->whereIn('id', $idsContratos)
                    ->whereIn('estados_id', $eligibleEstadoIds)
                    ->get(['id', 'codigo']);

                $updated += $contratos->count();

                if ($contratos->isNotEmpty()) {
                    RecojoContrato::query()
                        ->whereIn('id', $contratos->pluck('id')->all())
                        ->update([
                            'cod_especial' => $codEspecial,
                            'envio_cn33' => $envioCn33At,
                            'estados_id' => (int) $estadoTransitoId,
                            'destino' => $cn33Destino,
                            'updated_at' => now(),
                        ]);

                    $this->registerEventosContrato($contratos, $actorUserId, (int) $eventoSacaInternaSalidaId);
                }
            }

            if (!empty($idsSolicitudes)) {
                $solicitudes = SolicitudCliente::query()
                    ->whereIn('id', $idsSolicitudes)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->get(['id', 'codigo_solicitud', 'barcode']);

                $updated += $solicitudes->count();

                if ($solicitudes->isNotEmpty()) {
                    SolicitudCliente::query()
                        ->whereIn('id', $solicitudes->pluck('id')->all())
                        ->update([
                            'cod_especial' => $codEspecial,
                            'envio_cn33' => $envioCn33At,
                            'estado_id' => (int) $estadoTransitoId,
                            'ciudad' => $cn33Destino,
                            'updated_at' => now(),
                        ]);

                    $this->registerEventosTiktoker($solicitudes, $actorUserId, (int) $eventoSacaInternaSalidaId);
                }
            }

            if (!empty($idsPostalShopper)) {
                $postalShopper = PaqueteIntPostalShepper::query()
                    ->whereIn('id', $idsPostalShopper)
                    ->whereIn('estados_id', $eligibleEstadoIds)
                    ->get(['id', 'codigo']);

                $updated += $postalShopper->count();

                if ($postalShopper->isNotEmpty()) {
                    PaqueteIntPostalShepper::query()
                        ->whereIn('id', $postalShopper->pluck('id')->all())
                        ->update([
                            'cod_especial' => $codEspecial,
                            'envio_cn33' => $envioCn33At,
                            'estados_id' => (int) $estadoTransitoId,
                            'destino' => $cn33Destino,
                            'updated_at' => now(),
                        ]);

                    $this->registerEventosPostalShopper($postalShopper, $actorUserId, (int) $eventoSacaInternaSalidaId);
                }
            }
        });

        if ($updated <= 0 || trim($codEspecial) === '') {
            session()->flash('error', 'No se pudo asignar CN-33 a los seleccionados.');
            return;
        }

        session()->flash('success', 'cod_especial ' . $codEspecial . ' asignado con destino ' . $cn33Destino . ' y enviado a TRANSITO: ' . $updated . ' registro(s).');
        $this->cn33ManualCodigo = '';
        $this->cn33DestinoConfirmacion = '';
        $this->selectedPaquetes = [];
        $this->selectedPaquetesInt = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->selectedPostalShopper = [];
    }

    public function mandarSeleccionadosRegional(bool $confirmadoDestino = false)
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (trim((string) $this->regionalDestino) === '') {
            session()->flash('error', 'Selecciona la ciudad de destino para regional.');
            return;
        }

        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = collect($this->selectedPostalShopper)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $regionalIntRows = $this->validatedRegionalIntRows();
        if ($regionalIntRows === null) {
            return;
        }

        if (!$this->ensureRegionalZeroWeightResolved($idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper)) {
            session()->flash('error', 'Los paquetes con este codigo estan en peso 0. Por favor asigne el peso antes de mandar a regional.');
            return;
        }

        $estadoRegional = $this->resolveRegionalEstado();
        $estadoRegionalId = $estadoRegional['id'] ?? null;
        $estadoRegionalNombre = $estadoRegional['nombre'] ?? null;

        if (!$estadoRegionalId || !$estadoRegionalNombre) {
            session()->flash('error', 'No existe el estado TRANSITO en la tabla estados.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $eligibleEstadoIds = $this->regionalEligibleEstadoIds();
        if (empty($eligibleEstadoIds)) {
            session()->flash('error', 'No existen los estados ALMACEN/RECIBIDO en la tabla estados.');
            return;
        }

        $mismatchItems = $this->regionalMismatchItemsForSelection(
            $idsEms,
            $idsInt,
            $idsContratos,
            $idsSolicitudes,
            $idsPostalShopper,
            (string) $this->regionalDestino,
            $eligibleEstadoIds
        );
        if (!$confirmadoDestino && !empty($mismatchItems)) {
            $this->regionalMismatchItems = $mismatchItems;
            $this->regionalMismatchObservaciones = $this->buildRegionalMismatchObservationInputs($mismatchItems);
            $this->regionalMismatchDestino = strtoupper(trim((string) $this->regionalDestino));
            $this->regionalMismatchScope = 'general';
            $this->dispatch('closeRegionalModal');
            $this->dispatch('openRegionalMismatchModal');
            return;
        }
        if (empty($mismatchItems)) {
            $this->regionalMismatchItems = [];
            $this->regionalMismatchObservaciones = [];
            $this->regionalMismatchDestino = '';
            $this->regionalMismatchScope = 'general';
        }

        $generatedAt = now();
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);
        $regionalProvincia = $this->normalizeUpperOrNull($this->regionalProvincia);
        $updated = 0;
        $paquetes = collect();
        $paquetesIntExistentes = collect();
        $contratos = collect();
        $solicitudes = collect();
        $paquetesInt = collect();
        $postalShopper = collect();

        $manifiesto = '';

        DB::transaction(function () use (
            $idsEms,
            $idsInt,
            $idsContratos,
            $idsSolicitudes,
            $idsPostalShopper,
            $estadoRegionalId,
            $eligibleEstadoIds,
            $actorUserId,
            $loggedInUserCity,
            &$manifiesto,
            &$updated,
            &$paquetes,
            &$paquetesIntExistentes,
            &$contratos,
            &$solicitudes,
            &$paquetesInt,
            &$postalShopper,
            $regionalIntRows,
            $generatedAt
        ) {
            if (!empty($idsEms)) {
                $paquetes = PaqueteEms::query()
                    ->whereIn('id', $idsEms)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->with([
                        'user:id,name,empresa_id',
                        'user.empresa:id,nombre',
                        'formulario:paquete_ems_id,correo_electronico',
                    ])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get($this->paqueteEmsColumns([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'ciudad',
                        'cantidad',
                        'peso',
                        'precio',
                        'nombre_remitente',
                        'correo_electronico',
                        'user_id',
                        'created_at',
                    ]));
            } else {
                $paquetes = collect();
            }

            if (!empty($idsContratos)) {
                $contratos = RecojoContrato::query()
                    ->whereIn('id', $idsContratos)
                    ->whereIn('estados_id', $eligibleEstadoIds)
                    ->with(['user:id,name', 'empresa:id,nombre'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'codigo',
                        'cod_especial',
                        'empresa_id',
                        'origen',
                        'destino',
                        'peso',
                        'precio',
                        'nombre_r',
                        'user_id',
                        'observacion',
                        'created_at',
                    ]);
            } else {
                $contratos = collect();
            }

            if (!empty($idsSolicitudes)) {
                $solicitudes = SolicitudCliente::query()
                    ->whereIn('id', $idsSolicitudes)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'codigo_solicitud',
                        'barcode',
                        'cod_especial',
                        'origen',
                        'ciudad',
                        'cantidad',
                        'peso',
                        'precio',
                        'nombre_remitente',
                        'observacion',
                        'created_at',
                    ]);
            } else {
                $solicitudes = collect();
            }

            if (!empty($idsInt)) {
                $paquetesIntExistentes = PaqueteInt::query()
                    ->whereIn('id', $idsInt)
                    ->whereIn('estado_id', $eligibleEstadoIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'destino',
                        'peso',
                        'precio',
                        'estado_id',
                        'created_at',
                    ]);
            } else {
                $paquetesIntExistentes = collect();
            }

            if (!empty($idsPostalShopper)) {
                $postalShopperOrigin = strtoupper($loggedInUserCity !== ''
                    ? $loggedInUserCity
                    : trim((string) optional(Auth::user())->name));
                $postalShopper = PaqueteIntPostalShepper::query()
                    ->whereIn('id', $idsPostalShopper)
                    ->whereIn('estados_id', $eligibleEstadoIds)
                    ->when($postalShopperOrigin !== '', function ($query) use ($postalShopperOrigin) {
                        $query->whereRaw('trim(upper(origen)) = trim(upper(?))', [$postalShopperOrigin]);
                    }, function ($query) {
                        $query->whereRaw('1 = 0');
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'codigo', 'origen', 'destino', 'destino_original', 'peso', 'cantidad', 'observacion']);
            } else {
                $postalShopper = collect();
            }

            if ($paquetes->isEmpty() && $paquetesIntExistentes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty() && $postalShopper->isEmpty()) {
                return;
            }

            $manifiesto = $this->nextSpecialCodeForLoggedUser();

            foreach ($paquetes as $paquete) {
                $observacion = $this->regionalObservationForItem('ems', (int) $paquete->id);
                $paquete->cod_especial = $manifiesto;
                $paquete->envio_cn33 = $generatedAt;
                $paquete->estado_id = $estadoRegionalId;
                $paquete->ciudad = $this->regionalDestino;
                if ($observacion !== null && $this->paquetesEmsHasObservacionColumn()) {
                    $paquete->observacion = $observacion;
                }
                $paquete->save();
                $updated++;
            }

            if ($paquetes->isNotEmpty()) {
                DB::table('paquetes_ems_formulario')
                    ->whereIn('paquete_ems_id', $paquetes->pluck('id')->all())
                    ->update([
                        'ciudad' => $this->regionalDestino,
                        'updated_at' => now(),
                    ]);
            }

            foreach ($contratos as $contrato) {
                $observacion = $this->regionalObservationForItem('contrato', (int) $contrato->id);
                $contrato->cod_especial = $manifiesto;
                $contrato->envio_cn33 = $generatedAt;
                $contrato->estados_id = (int) $estadoRegionalId;
                $contrato->destino = $this->regionalDestino;
                if ($observacion !== null) {
                    $contrato->observacion = $observacion;
                }
                $contrato->save();
                $updated++;
            }

            foreach ($solicitudes as $solicitud) {
                $observacion = $this->regionalObservationForItem('solicitud', (int) $solicitud->id);
                $solicitud->cod_especial = $manifiesto;
                $solicitud->envio_cn33 = $generatedAt;
                $solicitud->estado_id = (int) $estadoRegionalId;
                $solicitud->ciudad = $this->regionalDestino;
                if ($observacion !== null) {
                    $solicitud->observacion = $observacion;
                }
                $solicitud->save();
                $updated++;
            }

            foreach ($paquetesIntExistentes as $paqueteIntExistente) {
                $paqueteIntExistente->cod_especial = $manifiesto;
                $paqueteIntExistente->envio_cn33 = $generatedAt;
                $paqueteIntExistente->estado_id = (int) $estadoRegionalId;
                $paqueteIntExistente->destino = $this->regionalDestino;
                $paqueteIntExistente->save();
                $updated++;
            }

            foreach ($postalShopper as $paquetePostalShopper) {
                $observacion = $this->regionalObservationForItem('postal-shopper', (int) $paquetePostalShopper->id);
                $paquetePostalShopper->cod_especial = $manifiesto;
                $paquetePostalShopper->envio_cn33 = $generatedAt;
                $paquetePostalShopper->estados_id = (int) $estadoRegionalId;
                $paquetePostalShopper->destino = $this->regionalDestino;
                if ($observacion !== null) {
                    $paquetePostalShopper->observacion = $observacion;
                }
                $paquetePostalShopper->save();
                $updated++;
            }

            $paquetesInt = collect($regionalIntRows)->map(function (array $row) use ($manifiesto, $loggedInUserCity, $estadoRegionalId, $generatedAt) {
                return PaqueteInt::create([
                    'cod_especial' => $manifiesto,
                    'envio_cn33' => $generatedAt,
                    'codigo' => $row['codigo'],
                    'estado_id' => $estadoRegionalId,
                    'origen' => $loggedInUserCity !== '' ? $loggedInUserCity : null,
                    'peso' => $row['peso'],
                    'destino' => $this->regionalDestino,
                ]);
            });

            $this->registerEventosEms(
                $paquetes,
                $actorUserId,
                self::EVENTO_ID_SACA_INTERNA_CREADA_SALIDA
            );

            $this->registerEventosContrato(
                $contratos,
                $actorUserId,
                self::EVENTO_ID_SACA_INTERNA_CREADA_SALIDA
            );

            $this->registerEventosTiktoker(
                $solicitudes,
                $actorUserId,
                TiktokerEvent::resolveId(TiktokerEvent::ENVIADA_SACA_INTERNA)
            );

            $this->registerEventosPostalShopper(
                $postalShopper,
                $actorUserId,
                self::EVENTO_ID_SACA_INTERNA_CREADA_SALIDA
            );
        });

        if ($paquetes->isEmpty() && $paquetesIntExistentes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty() && $postalShopper->isEmpty()) {
            session()->flash('error', 'No hay paquetes, paquetes INT, contratos o solicitudes seleccionados para enviar.');
            return;
        }

        $correoRegionalResultado = $this->sendPaquetesSalidaRegionalEmails(
            $paquetes,
            (string) $this->regionalDestino,
            (string) $this->regionalTransportMode,
            (string) $manifiesto,
            $generatedAt
        );

        $paquetesPdf = $paquetes->map(function ($paquete) {
            return (object) [
                'codigo' => $paquete->codigo,
                'origen' => $paquete->origen,
                'cantidad' => (int) ($paquete->cantidad ?? 1),
                'peso' => (float) ($paquete->peso ?? 0),
                'nombre_remitente' => $this->composeCn33Remitente(
                    $paquete->nombre_remitente,
                    optional(optional($paquete->user)->empresa)->nombre
                ),
                'observacion' => (string) ($paquete->observacion ?? ''),
            ];
        })->merge(
            $contratos->map(function ($contrato) {
                return (object) [
                    'codigo' => $contrato->codigo,
                    'origen' => $contrato->origen,
                    'cantidad' => 1,
                    'peso' => (float) ($contrato->peso ?? 0),
                    'nombre_remitente' => $this->composeCn33Remitente(
                        $contrato->nombre_r,
                        optional($contrato->empresa)->nombre
                    ),
                    'observacion' => (string) ($contrato->observacion ?? ''),
                ];
            })
        )->merge(
            $solicitudes->map(function ($solicitud) {
                return (object) [
                    'codigo' => $solicitud->codigo_solicitud ?: ($solicitud->barcode ?: 'SIN CODIGO'),
                    'origen' => $solicitud->origen,
                    'cantidad' => (int) ($solicitud->cantidad ?? 1),
                    'peso' => (float) ($solicitud->peso ?? 0),
                    'nombre_remitente' => (string) ($solicitud->nombre_remitente ?? 'SIN REMITENTE'),
                    'observacion' => (string) ($solicitud->observacion ?? ''),
                ];
            })
        )->merge(
            $paquetesIntExistentes->map(function ($paqueteInt) {
                return (object) [
                    'codigo' => $paqueteInt->codigo,
                    'origen' => (string) ($paqueteInt->origen ?? ''),
                    'cantidad' => 1,
                    'peso' => (float) ($paqueteInt->peso ?? 0),
                    'nombre_remitente' => 'PAQUETE INT',
                    'observacion' => 'INT',
                ];
            })
        )->merge(
            $paquetesInt->map(function ($paqueteInt) {
                return (object) [
                    'codigo' => $paqueteInt->codigo,
                    'origen' => (string) ($paqueteInt->origen ?? ''),
                    'cantidad' => 1,
                    'peso' => (float) ($paqueteInt->peso ?? 0),
                    'nombre_remitente' => 'PAQUETE INT',
                    'observacion' => 'INT',
                ];
            })
        )->merge(
            $postalShopper->map(function ($paquete) {
                return (object) [
                    'codigo' => $paquete->codigo,
                    'origen' => (string) ($paquete->origen ?? ''),
                    'cantidad' => (int) ($paquete->cantidad ?? 1),
                    'peso' => (float) ($paquete->peso ?? 0),
                    'nombre_remitente' => 'POSTAL SHOPPER',
                    'observacion' => $this->postalShopperObservationForReport($paquete),
                ];
            })
        );

        $loggedUserName = trim((string) optional(Auth::user())->name);
        $pdf = Pdf::loadView('paquetes_ems.reporte-regional', [
            'paquetes' => $paquetesPdf,
            'generatedAt' => $generatedAt,
            'currentManifiesto' => $manifiesto,
            'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
            'destinationCity' => $this->regionalDestino,
            'destinationProvince' => $regionalProvincia,
            'selectedTransport' => $this->regionalTransportMode,
            'numeroVuelo' => $this->regionalTransportNumber,
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
        ])->setPaper('a4', 'portrait');

        $this->selectedPaquetes = [];
        $this->selectedPaquetesInt = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->selectedPostalShopper = [];
        $this->regionalMismatchItems = [];
        $this->regionalMismatchObservaciones = [];
        $this->regionalDestino = '';
        $this->regionalProvincia = '';
        $this->regionalPesoZeroItems = [];
        $this->regionalPesoInputs = [];
        $this->showRegionalIntSection = false;
        $this->resetRegionalIntRows();
        $this->dispatch('closeRegionalModal');

        $successMessage = $updated . ' registro(s) enviado(s) a regional (' . $estadoRegionalNombre . ').';
        if ($correoRegionalResultado['sent'] > 0) {
            $successMessage .= ' Se enviaron ' . $correoRegionalResultado['sent'] . ' notificacion(es) por correo.';
        }
        session()->flash('success', $successMessage);

        if ($correoRegionalResultado['failed'] > 0) {
            session()->flash(
                'warning',
                $correoRegionalResultado['failed'] . ' paquete(s) salieron correctamente, pero su correo de notificacion no pudo enviarse.'
            );
        }

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'manifiesto-regional-' . $generatedAt->format('Ymd-His') . '.pdf');
    }

    public function mandarSeleccionadosContratosRegional(bool $confirmadoDestino = false)
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (trim((string) $this->regionalDestinoContrato) === '') {
            session()->flash('error', 'Selecciona la ciudad de destino para regional (contratos).');
            return;
        }

        $ids = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            session()->flash('error', 'Selecciona al menos un contrato.');
            return;
        }

        if (!$this->ensureRegionalZeroWeightResolved([], $ids, [])) {
            session()->flash('error', 'Los paquetes con este codigo estan en peso 0. Por favor asigne el peso antes de mandar a regional.');
            return;
        }

        $estadoRegional = $this->resolveRegionalEstado();
        $estadoRegionalId = $estadoRegional['id'] ?? null;
        $estadoRegionalNombre = $estadoRegional['nombre'] ?? null;

        if (!$estadoRegionalId || !$estadoRegionalNombre) {
            session()->flash('error', 'No existe el estado TRANSITO en la tabla estados.');
            return;
        }

        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        if (!$estadoAlmacenId) {
            session()->flash('error', 'No existe el estado ALMACEN en la tabla estados.');
            return;
        }

        $mismatchItems = $this->regionalMismatchItemsForContracts(
            $ids,
            (string) $this->regionalDestinoContrato,
            (int) $estadoAlmacenId
        );
        if (!$confirmadoDestino && !empty($mismatchItems)) {
            $this->regionalMismatchItems = $mismatchItems;
            $this->regionalMismatchObservaciones = $this->buildRegionalMismatchObservationInputs($mismatchItems);
            $this->regionalMismatchDestino = strtoupper(trim((string) $this->regionalDestinoContrato));
            $this->regionalMismatchScope = 'contratos';
            $this->dispatch('closeRegionalContratoModal');
            $this->dispatch('openRegionalMismatchModal');
            return;
        }
        if (empty($mismatchItems)) {
            $this->regionalMismatchItems = [];
            $this->regionalMismatchObservaciones = [];
            $this->regionalMismatchDestino = '';
            $this->regionalMismatchScope = 'contratos';
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $generatedAt = now();
        $updated = 0;
        $contratos = collect();
        $manifiesto = '';

        DB::transaction(function () use ($ids, $estadoRegionalId, $estadoAlmacenId, $actorUserId, $generatedAt, &$manifiesto, &$updated, &$contratos) {
            $contratos = RecojoContrato::query()
                ->whereIn('id', $ids)
                ->where('estados_id', (int) $estadoAlmacenId)
                ->with(['user:id,name', 'empresa:id,nombre'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get([
                    'id',
                    'codigo',
                    'cod_especial',
                    'empresa_id',
                    'origen',
                    'destino',
                    'peso',
                    'precio',
                    'nombre_r',
                    'user_id',
                    'observacion',
                    'created_at',
                ]);

            if ($contratos->isEmpty()) {
                return;
            }

            $manifiesto = $this->nextSpecialCodeForLoggedUser();

            foreach ($contratos as $contrato) {
                $observacion = $this->regionalObservationForItem('contrato', (int) $contrato->id);
                $contrato->cod_especial = $manifiesto;
                $contrato->envio_cn33 = $generatedAt;
                $contrato->estados_id = (int) $estadoRegionalId;
                $contrato->destino = $this->regionalDestinoContrato;
                if ($observacion !== null) {
                    $contrato->observacion = $observacion;
                }
                $contrato->save();
                $updated++;
            }

            $this->registerEventosContrato(
                $contratos,
                $actorUserId,
                self::EVENTO_ID_SACA_INTERNA_CREADA_SALIDA
            );
        });

        if ($contratos->isEmpty()) {
            session()->flash('error', 'No hay contratos seleccionados para enviar.');
            return;
        }

        $paquetesPdf = $contratos->map(function ($contrato) {
            return (object) [
                'codigo' => $contrato->codigo,
                'origen' => $contrato->origen,
                'cantidad' => 1,
                'peso' => $contrato->peso ?? 0,
                'nombre_remitente' => $this->composeCn33Remitente(
                    $contrato->nombre_r,
                    optional($contrato->empresa)->nombre
                ),
                'observacion' => (string) ($contrato->observacion ?? ''),
            ];
        });

        $loggedUserName = trim((string) optional(Auth::user())->name);
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);
        $regionalProvinciaContrato = $this->normalizeUpperOrNull($this->regionalProvinciaContrato);
        $pdf = Pdf::loadView('paquetes_ems.reporte-regional', [
            'paquetes' => $paquetesPdf,
            'generatedAt' => $generatedAt,
            'currentManifiesto' => $manifiesto,
            'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
            'destinationCity' => $this->regionalDestinoContrato,
            'destinationProvince' => $regionalProvinciaContrato,
            'selectedTransport' => $this->regionalTransportModeContrato,
            'numeroVuelo' => $this->regionalTransportNumberContrato,
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
        ])->setPaper('a4', 'portrait');

        $this->selectedContratos = [];
        $this->regionalMismatchItems = [];
        $this->regionalMismatchObservaciones = [];
        $this->regionalDestinoContrato = '';
        $this->regionalProvinciaContrato = '';
        $this->regionalPesoZeroItems = [];
        $this->regionalPesoInputs = [];
        $this->dispatch('closeRegionalContratoModal');

        session()->flash('success', $updated . ' contrato(s) enviado(s) a regional (' . $estadoRegionalNombre . ').');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'manifiesto-regional-contratos-' . $generatedAt->format('Ymd-His') . '.pdf');
    }

    public function confirmarEnvioRegionalConDestinoDiferente()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION);

        if (!$this->validateRegionalMismatchObservaciones()) {
            return;
        }

        $this->dispatch('closeRegionalMismatchModal');

        if ($this->regionalMismatchScope === 'contratos') {
            return $this->mandarSeleccionadosContratosRegional(true);
        }

        return $this->mandarSeleccionadosRegional(true);
    }

    public function mandarSeleccionadosVentanillaEms()
    {
        $this->authorizePermission(self::ALMACEN_EMS_SEND_VENTANILLA_PERMISSION);

        if (!$this->isAlmacenEms) {
            session()->flash('error', 'Esta accion solo esta disponible en ALMACEN EMS.');
            return;
        }

        $ids = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, contrato o solicitud.');
            return;
        }

        if (!$this->ensureRegionalZeroWeightResolved($ids, $idsContratos, $idsSolicitudes)) {
            $this->dispatch('openVentanillaPesoModal');
            session()->flash('error', 'Los paquetes seleccionados con peso 0 deben completar su peso antes de enviarse a ventanilla.');
            return;
        }

        $estadoVentanilla = $this->resolveVentanillaEstado();
        $estadoVentanillaId = $estadoVentanilla['id'] ?? null;
        if (!$estadoVentanillaId) {
            session()->flash('error', 'No existe el estado VENTANILLA EMS (o VENTANILLA) en la tabla estados.');
            return;
        }

        $paquetes = PaqueteEms::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'codigo']);

        $contratos = RecojoContrato::query()
            ->whereIn('id', $idsContratos)
            ->orderBy('id')
            ->get(['id', 'codigo']);

        $solicitudes = SolicitudCliente::query()
            ->whereIn('id', $idsSolicitudes)
            ->orderBy('id')
            ->get(['id', 'codigo_solicitud', 'barcode']);

        if ($paquetes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty()) {
            session()->flash('error', 'No hay paquetes, contratos o solicitudes seleccionados para enviar.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        DB::transaction(function () use ($paquetes, $contratos, $solicitudes, $estadoVentanillaId, $actorUserId) {
            if ($paquetes->isNotEmpty()) {
                PaqueteEms::query()
                    ->whereIn('id', $paquetes->pluck('id')->all())
                    ->update(['estado_id' => $estadoVentanillaId]);

                $this->registerEventosEms(
                    $paquetes,
                    $actorUserId,
                    self::EVENTO_ID_PAQUETE_ENVIADO_VENTANILLA_EMS
                );
            }

            if ($contratos->isNotEmpty()) {
                RecojoContrato::query()
                    ->whereIn('id', $contratos->pluck('id')->all())
                    ->update(['estados_id' => $estadoVentanillaId]);

                $this->registerEventosContrato(
                    $contratos,
                    $actorUserId,
                    self::EVENTO_ID_PAQUETE_ENVIADO_VENTANILLA_EMS
                );
            }

            if ($solicitudes->isNotEmpty()) {
                SolicitudCliente::query()
                    ->whereIn('id', $solicitudes->pluck('id')->all())
                    ->update(['estado_id' => $estadoVentanillaId]);

                $this->registerEventosTiktoker(
                    $solicitudes,
                    $actorUserId,
                    TiktokerEvent::resolveId(TiktokerEvent::RECIBIDA_VENTANILLA)
                );
            }
        });

        $updated = $paquetes->count() + $contratos->count() + $solicitudes->count();
        $this->selectedPaquetes = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->regionalPesoZeroItems = [];
        $this->regionalPesoInputs = [];
        $this->dispatch('closeVentanillaPesoModal');
        session()->flash('success', $updated . ' registro(s) enviado(s) a VENTANILLA EMS.');

        return $this->redirect(route('paquetes-ems.ventanilla'), navigate: false);
    }

    public function darDeBajaOficialSeleccionados()
    {
        $this->authorizePermission($this->modeFeaturePermission('restore', 'almacen_ems'));

        if (!$this->isAlmacenEms) {
            session()->flash('error', 'Esta accion solo esta disponible en ALMACEN EMS.');
            return;
        }

        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms)) {
            session()->flash('error', 'Selecciona al menos un envio OFICIAL (EMS).');
            return;
        }

        $estadoEntregadoId = $this->findEstadoId('ENTREGADO');
        if (!$estadoEntregadoId) {
            session()->flash('error', 'No existe el estado ENTREGADO en la tabla estados.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);

        $oficiales = PaqueteEms::query()
            ->leftJoin('paquetes_ems_formulario as formulario', 'formulario.paquete_ems_id', '=', 'paquetes_ems.id')
            ->whereIn('paquetes_ems.id', $idsEms)
            ->whereRaw("trim(upper(coalesce(formulario.tipo_correspondencia, paquetes_ems.tipo_correspondencia, ''))) = 'OFICIAL'")
            ->select('paquetes_ems.id')
            ->get();

        if ($oficiales->isEmpty()) {
            session()->flash('error', 'No hay envios OFICIAL seleccionados para dar de baja.');
            return;
        }

        $idsOficiales = $oficiales->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $selectedContratosCount = count($this->selectedContratos);
        $selectedSolicitudesCount = count($this->selectedSolicitudes);

        $paquetesOficiales = PaqueteEms::query()
            ->whereIn('id', $idsOficiales)
            ->orderBy('id')
            ->get(['id', 'codigo']);

        DB::transaction(function () use ($idsOficiales, $estadoEntregadoId, $paquetesOficiales, $actorUserId) {
            PaqueteEms::query()
                ->whereIn('id', $idsOficiales)
                ->update(['estado_id' => (int) $estadoEntregadoId]);

            if ($paquetesOficiales->isNotEmpty()) {
                $this->registerEventosEms(
                    $paquetesOficiales,
                    $actorUserId,
                    self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE
                );
            }
        });

        $updated = $paquetesOficiales->count();

        $omitidos = max(0, count($idsEms) - count($idsOficiales))
            + $selectedContratosCount
            + $selectedSolicitudesCount;

        $this->selectedPaquetes = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];

        $mensaje = $updated . ' envio(s) OFICIAL marcado(s) como ENTREGADO.';
        if ($omitidos > 0) {
            $mensaje .= ' ' . $omitidos . ' seleccionado(s) no aplicaban y no fueron modificados.';
        }

        session()->flash('success', $mensaje);
    }

    public function openEntregaVentanillaModal()
    {
        $this->authorizePermission($this->modeFeaturePermission('deliver', 'ventanilla_ems'));

        if (!$this->isVentanillaEms) {
            return;
        }

        $ids = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, contrato o solicitud.');
            return;
        }

        $this->entregaRecibidoPor = '';
        $this->entregaDescripcion = '';
        $this->entregaImagen = null;
        $this->resetValidation(['entregaVentanilla', 'entregaRecibidoPor', 'entregaDescripcion', 'entregaImagen']);
        $this->dispatch('openEntregaVentanillaModal');
    }

    public function confirmarEntregaVentanilla()
    {
        $this->authorizePermission($this->modeFeaturePermission('deliver', 'ventanilla_ems'));

        if (!$this->isVentanillaEms) {
            return;
        }

        $this->validate([
            'entregaRecibidoPor' => ['required', 'string', 'max:255'],
            'entregaDescripcion' => ['nullable', 'string'],
            'entregaImagen' => ['required', 'image', 'max:5120'],
        ]);

        $ids = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, contrato o solicitud.');
            return;
        }

        // La entrega por ventanilla debe marcarse como ENTREGADO, no DOMICILIO
        $estadoEntregadoId = $this->findEstadoId('ENTREGADO');
        if (!$estadoEntregadoId) {
            session()->flash('error', 'No existe el estado ENTREGADO en la tabla estados.');
            return;
        }
        $estadoEntregadoNombre = (string) (Estado::query()
            ->where('id', $estadoEntregadoId)
            ->value('nombre_estado') ?? 'ENTREGADO');

        $eventoEntregaId = self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE;
        $eventoExiste = DB::table('eventos')
            ->where('id', $eventoEntregaId)
            ->exists();

        if (!$eventoExiste) {
            session()->flash('error', 'No existe el evento con ID ' . $eventoEntregaId . ' (Paquete entregado exitosamente).');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $paquetes = PaqueteEms::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'nombre_destinatario',
                'telefono_destinatario',
                'ciudad',
                'direccion',
                'peso',
            ]);

        $contratos = RecojoContrato::query()
            ->whereIn('id', $idsContratos)
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'nombre_d as nombre_destinatario',
                'telefono_d as telefono_destinatario',
                'destino as ciudad',
                'direccion_d as direccion',
                'peso',
            ]);

        $solicitudes = SolicitudCliente::query()
            ->whereIn('id', $idsSolicitudes)
            ->orderBy('id')
            ->get([
                'id',
                'codigo_solicitud',
                'barcode',
                'nombre_destinatario',
                'telefono_destinatario',
                'ciudad',
                'direccion',
                'peso',
            ]);

        if ($paquetes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty()) {
            session()->flash('error', 'No hay paquetes, contratos o solicitudes seleccionados para entregar.');
            return;
        }
        $sinCodigo = $paquetes->concat($contratos)->contains(fn ($paquete) => trim((string) $paquete->codigo) === '');
        $sinCodigoSolicitud = $solicitudes->filter(function ($solicitud) {
            return trim((string) ($solicitud->codigo_solicitud ?: $solicitud->barcode)) === '';
        });
        if ($sinCodigo || $sinCodigoSolicitud->isNotEmpty()) {
            session()->flash('error', 'Hay paquetes sin codigo. No se puede registrar el evento 316 para todos.');
            return;
        }

        $recibidoPor = trim((string) $this->entregaRecibidoPor);
        $descripcion = trim((string) $this->entregaDescripcion);
        $imagenPath = $this->storeEntregaImage($this->entregaImagen);
        if ($imagenPath === null) {
            $this->addError('entregaImagen', 'No se pudo procesar la foto. Selecciona la imagen nuevamente.');

            return;
        }

        $generatedAt = now();
        $loggedUserName = trim((string) optional(Auth::user())->name);
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);

        DB::transaction(function () use ($paquetes, $contratos, $solicitudes, $estadoEntregadoId, $actorUserId, $eventoEntregaId, $recibidoPor, $descripcion, $imagenPath) {
            if ($paquetes->isNotEmpty()) {
                PaqueteEms::query()
                    ->whereIn('id', $paquetes->pluck('id')->all())
                    ->update([
                        'estado_id' => $estadoEntregadoId,
                        'imagen' => $imagenPath,
                    ]);

                $this->registerEventosEms(
                    $paquetes,
                    $actorUserId,
                    $eventoEntregaId
                );

                foreach ($paquetes as $paquete) {
                    $asignacion = Cartero::query()->firstOrNew([
                        'id_paquetes_ems' => (int) $paquete->id,
                    ]);
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_estados = $estadoEntregadoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->recibido_por = $recibidoPor;
                    $asignacion->descripcion = $descripcion !== '' ? $descripcion : null;
                    $asignacion->imagen = $imagenPath;
                    $asignacion->save();
                }
            }

            if ($contratos->isNotEmpty()) {
                $estadoVentanillaId = $this->resolveVentanillaEstado()['id'];
                $contratosActualizados = $estadoVentanillaId === null ? 0 : RecojoContrato::query()
                    ->whereIn('id', $contratos->pluck('id')->all())
                    ->where('estados_id', $estadoVentanillaId)
                    ->update([
                        'estados_id' => $estadoEntregadoId,
                    ]);

                if ($contratosActualizados !== $contratos->count()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'entregaVentanilla' => 'Uno o más contratos seleccionados ya no están en Ventanilla. Vuelve a seleccionar los contratos disponibles.',
                    ]);
                }

                foreach ($contratos as $contrato) {
                    Cartero::query()->updateOrCreate(
                        ['id_paquetes_contrato' => $contrato->id],
                        [
                            'id_estados' => $estadoEntregadoId,
                            'id_user' => $actorUserId,
                            'recibido_por' => $recibidoPor,
                            'descripcion' => $descripcion !== '' ? $descripcion : null,
                            'imagen' => $imagenPath,
                        ]
                    );
                }

                $this->registerEventosContrato(
                    $contratos,
                    $actorUserId,
                    $eventoEntregaId
                );
            }

            if ($solicitudes->isNotEmpty()) {
                SolicitudCliente::query()
                    ->whereIn('id', $solicitudes->pluck('id')->all())
                    ->update([
                        'estado_id' => $estadoEntregadoId,
                        'recepcionado_por' => $recibidoPor !== '' ? $recibidoPor : null,
                        'observacion' => $descripcion !== '' ? $descripcion : null,
                        'imagen' => $imagenPath,
                    ]);

                $this->registerEventosTiktoker(
                    $solicitudes,
                    $actorUserId,
                    $eventoEntregaId
                );
            }
        });

        $paquetesPdf = collect($paquetes->map(function ($paquete) {
            return (object) [
                'codigo' => $paquete->codigo,
                'nombre_destinatario' => $paquete->nombre_destinatario,
                'telefono_destinatario' => $paquete->telefono_destinatario,
                'ciudad' => $paquete->ciudad,
                'direccion' => $paquete->direccion,
                'peso' => $paquete->peso,
            ];
        })->all())->merge($contratos->map(function ($contrato) {
            return (object) [
                'codigo' => $contrato->codigo,
                'nombre_destinatario' => $contrato->nombre_destinatario,
                'telefono_destinatario' => $contrato->telefono_destinatario,
                'ciudad' => $contrato->ciudad,
                'direccion' => $contrato->direccion,
                'peso' => $contrato->peso,
            ];
        })->all())->merge($solicitudes->map(function ($solicitud) {
            return (object) [
                'codigo' => $solicitud->codigo_solicitud ?: $solicitud->barcode,
                'nombre_destinatario' => $solicitud->nombre_destinatario,
                'telefono_destinatario' => $solicitud->telefono_destinatario,
                'ciudad' => $solicitud->ciudad,
                'direccion' => $solicitud->direccion,
                'peso' => $solicitud->peso,
            ];
        })->all());

        $pdf = Pdf::loadView('paquetes_ems.guia-entrega', [
            'paquetes' => $paquetesPdf,
            'generatedAt' => $generatedAt,
            'estadoEntrega' => strtoupper(trim($estadoEntregadoNombre)),
            'recibidoPor' => $recibidoPor,
            'descripcion' => $descripcion,
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
            'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
        ])->setPaper('a4', 'portrait');

        $updated = $paquetes->count() + $contratos->count() + $solicitudes->count();
        $this->selectedPaquetes = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->entregaRecibidoPor = '';
        $this->entregaDescripcion = '';
        $this->entregaImagen = null;
        $this->dispatch('closeEntregaVentanillaModal');

        session()->flash('success', $updated . ' registro(s) entregado(s) correctamente.');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'guia-entrega-ventanilla-ems-' . $generatedAt->format('Ymd-His') . '.pdf');
    }

    public function devolverSeleccionadosVentanillaAEstadoAnterior()
    {
        $this->authorizePermission($this->modeFeaturePermission('deliver', 'ventanilla_ems'));

        if (!$this->isVentanillaEms) {
            return;
        }

        $idsEms = collect($this->selectedPaquetes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsContratos = collect($this->selectedContratos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsSolicitudes = collect($this->selectedSolicitudes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        if (empty($idsEms) && empty($idsContratos) && empty($idsSolicitudes)) {
            session()->flash('error', 'Selecciona al menos un paquete, contrato o solicitud.');
            return;
        }

        $estadoVentanillaId = $this->resolveVentanillaEstado()['id'] ?? null;
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        $estadoRecibidoId = $this->findEstadoId('RECIBIDO');
        if (!$estadoVentanillaId || (!$estadoAlmacenId && !$estadoRecibidoId)) {
            session()->flash('error', 'No existen los estados requeridos (VENTANILLA/ALMACEN/RECIBIDO) en la tabla estados.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $userCity = strtoupper(trim((string) optional(Auth::user())->ciudad));

        $paquetes = PaqueteEms::query()
            ->whereIn('id', $idsEms)
            ->where('estado_id', (int) $estadoVentanillaId)
            ->get(['id', 'codigo', 'origen', 'ciudad']);

        $contratos = RecojoContrato::query()
            ->whereIn('id', $idsContratos)
            ->where('estados_id', (int) $estadoVentanillaId)
            ->get(['id', 'codigo', 'origen', 'destino']);

        $solicitudes = SolicitudCliente::query()
            ->whereIn('id', $idsSolicitudes)
            ->where('estado_id', (int) $estadoVentanillaId)
            ->get(['id', 'codigo_solicitud', 'barcode', 'origen', 'ciudad']);

        if ($paquetes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty()) {
            session()->flash('error', 'No hay registros en VENTANILLA para devolver.');
            return;
        }

        $updatedEms = 0;
        $updatedContratos = 0;
        $updatedSolicitudes = 0;

        DB::transaction(function () use (
            $paquetes,
            $contratos,
            $solicitudes,
            $estadoAlmacenId,
            $estadoRecibidoId,
            $userCity,
            $actorUserId,
            &$updatedEms,
            &$updatedContratos,
            &$updatedSolicitudes
        ) {
            $paquetesAlmacen = collect();
            $paquetesRecibido = collect();
            $contratosAlmacen = collect();
            $contratosRecibido = collect();
            $solicitudesAlmacen = collect();
            $solicitudesRecibido = collect();

            foreach ($paquetes as $paquete) {
                $targetEstado = $this->resolveEstadoAnteriorDesdeVentanilla(
                    (string) ($paquete->origen ?? ''),
                    (string) ($paquete->ciudad ?? ''),
                    $userCity,
                    $estadoAlmacenId,
                    $estadoRecibidoId
                );
                if (!$targetEstado) {
                    continue;
                }

                PaqueteEms::query()->where('id', (int) $paquete->id)->update(['estado_id' => $targetEstado]);
                $paquete->estado_id = $targetEstado;
                if ((int) $targetEstado === (int) $estadoAlmacenId) {
                    $paquetesAlmacen->push($paquete);
                } else {
                    $paquetesRecibido->push($paquete);
                }
                $updatedEms++;
            }

            foreach ($contratos as $contrato) {
                $targetEstado = $this->resolveEstadoAnteriorDesdeVentanilla(
                    (string) ($contrato->origen ?? ''),
                    (string) ($contrato->destino ?? ''),
                    $userCity,
                    $estadoAlmacenId,
                    $estadoRecibidoId
                );
                if (!$targetEstado) {
                    continue;
                }

                RecojoContrato::query()->where('id', (int) $contrato->id)->update(['estados_id' => $targetEstado]);
                $contrato->estados_id = $targetEstado;
                if ((int) $targetEstado === (int) $estadoAlmacenId) {
                    $contratosAlmacen->push($contrato);
                } else {
                    $contratosRecibido->push($contrato);
                }
                $updatedContratos++;
            }

            foreach ($solicitudes as $solicitud) {
                $targetEstado = $this->resolveEstadoAnteriorDesdeVentanilla(
                    (string) ($solicitud->origen ?? ''),
                    (string) ($solicitud->ciudad ?? ''),
                    $userCity,
                    $estadoAlmacenId,
                    $estadoRecibidoId
                );
                if (!$targetEstado) {
                    continue;
                }

                SolicitudCliente::query()->where('id', (int) $solicitud->id)->update(['estado_id' => $targetEstado]);
                $solicitud->estado_id = $targetEstado;
                if ((int) $targetEstado === (int) $estadoAlmacenId) {
                    $solicitudesAlmacen->push($solicitud);
                } else {
                    $solicitudesRecibido->push($solicitud);
                }
                $updatedSolicitudes++;
            }

            if ($paquetesAlmacen->isNotEmpty()) {
                $this->registerEventosEms($paquetesAlmacen, $actorUserId, self::EVENTO_ID_PAQUETE_RECIBIDO_CLIENTE);
            }
            if ($paquetesRecibido->isNotEmpty()) {
                $this->registerEventosEms($paquetesRecibido, $actorUserId, self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO);
            }
            if ($contratosAlmacen->isNotEmpty()) {
                $this->registerEventosContrato($contratosAlmacen, $actorUserId, self::EVENTO_ID_PAQUETE_RECIBIDO_CLIENTE);
            }
            if ($contratosRecibido->isNotEmpty()) {
                $this->registerEventosContrato($contratosRecibido, $actorUserId, self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO);
            }
            if ($solicitudesAlmacen->isNotEmpty()) {
                $this->registerEventosTiktoker(
                    $solicitudesAlmacen,
                    $actorUserId,
                    TiktokerEvent::resolveId(TiktokerEvent::RECIBIDA_ALMACEN)
                );
            }
            if ($solicitudesRecibido->isNotEmpty()) {
                $this->registerEventosTiktoker(
                    $solicitudesRecibido,
                    $actorUserId,
                    TiktokerEvent::resolveId(TiktokerEvent::RECIBIDA_TRANSITO)
                );
            }
        });

        $updatedTotal = $updatedEms + $updatedContratos + $updatedSolicitudes;
        $this->selectedPaquetes = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];

        if ($updatedTotal <= 0) {
            session()->flash('error', 'No se pudo determinar el estado anterior (ALMACEN/RECIBIDO) para los seleccionados.');
            return;
        }

        session()->flash(
            'success',
            $updatedTotal . ' registro(s) devuelto(s) desde VENTANILLA al estado anterior. EMS: '
            . $updatedEms . ', Contratos: ' . $updatedContratos . ', Solicitudes: ' . $updatedSolicitudes . '.'
        );
    }

    public function openDevolucionEmsModal()
    {
        $this->authorizePermission($this->modeFeaturePermission('deliver', 'devolucion_ems'));

        if (!$this->isDevolucionEms) {
            return;
        }

        $idsEms = collect($this->selectedPaquetes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsInt = collect($this->selectedPaquetesInt)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsContratos = collect($this->selectedContratos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsSolicitudes = collect($this->selectedSolicitudes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $totalSeleccionados = count($idsEms) + count($idsInt) + count($idsContratos) + count($idsSolicitudes);
        $totalDevolvibles = count($idsEms) + count($idsContratos) + count($idsSolicitudes);

        if ($totalSeleccionados !== 1 || $totalDevolvibles !== 1) {
            session()->flash('error', 'Solo puedes hacer una devolucion a la vez. Deja seleccionado un solo registro.');
            return;
        }

        $this->devolucionRecibidoPor = '';
        $this->devolucionDescripcion = '';
        $this->devolucionImagen = null;
        $this->resetValidation([
            'devolucionRecibidoPor',
            'devolucionDescripcion',
            'devolucionImagen',
        ]);

        $this->dispatch('openDevolucionEmsModal');
    }

    public function confirmarDevolucionEms()
    {
        $this->authorizePermission($this->modeFeaturePermission('deliver', 'devolucion_ems'));

        if (!$this->isDevolucionEms) {
            return;
        }

        $idsEms = collect($this->selectedPaquetes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsInt = collect($this->selectedPaquetesInt)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsContratos = collect($this->selectedContratos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsSolicitudes = collect($this->selectedSolicitudes)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $totalSeleccionados = count($idsEms) + count($idsInt) + count($idsContratos) + count($idsSolicitudes);
        $totalDevolvibles = count($idsEms) + count($idsContratos) + count($idsSolicitudes);

        if ($totalSeleccionados !== 1 || $totalDevolvibles !== 1) {
            session()->flash('error', 'Solo puedes hacer una devolucion a la vez. Deja seleccionado un solo registro.');
            return;
        }

        $this->validate([
            'devolucionRecibidoPor' => ['required', 'string', 'max:255'],
            'devolucionDescripcion' => ['nullable', 'string'],
            'devolucionImagen' => ['required', 'image', 'max:5120'],
        ]);

        $estadoDevolucionId = $this->findEstadoId('DEVOLUCION');
        if (!$estadoDevolucionId) {
            session()->flash('error', 'No existe el estado DEVOLUCION en la tabla estados.');
            return;
        }

        $eventoDevolucionId = $this->findEventoIdByName(self::EVENTO_NOMBRE_PAQUETE_ENVIADO_DEVOLUCION);
        if (!$eventoDevolucionId) {
            session()->flash('error', 'No existe el evento de devolucion en la tabla eventos.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $paquetes = PaqueteEms::query()
            ->whereIn('id', $idsEms)
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'nombre_destinatario',
                'telefono_destinatario',
                'ciudad',
                'direccion',
                'peso',
            ]);

        $contratos = RecojoContrato::query()
            ->whereIn('id', $idsContratos)
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'nombre_d',
                'telefono_d',
                'destino',
                'direccion_d',
                'peso',
            ]);

        $solicitudes = SolicitudCliente::query()
            ->whereIn('id', $idsSolicitudes)
            ->orderBy('id')
            ->get([
                'id',
                'codigo_solicitud',
                'barcode',
                'nombre_destinatario',
                'telefono_destinatario',
                'ciudad',
                'direccion',
                'peso',
            ]);

        if ($paquetes->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty()) {
            session()->flash('error', 'No hay registros seleccionados para devolucion.');
            return;
        }

        $imagenPath = $this->storeDevolucionImage($this->devolucionImagen);
        $recibidoPor = trim((string) $this->devolucionRecibidoPor);
        $descripcion = trim((string) $this->devolucionDescripcion);
        $generatedAt = now();
        $loggedUserName = trim((string) optional(Auth::user())->name);
        $loggedInUserCity = trim((string) optional(Auth::user())->ciudad);

        DB::transaction(function () use (
            $paquetes,
            $contratos,
            $solicitudes,
            $estadoDevolucionId,
            $actorUserId,
            $eventoDevolucionId,
            $imagenPath,
            $recibidoPor,
            $descripcion
        ) {
            if ($paquetes->isNotEmpty()) {
                PaqueteEms::query()
                    ->whereIn('id', $paquetes->pluck('id')->all())
                    ->update([
                        'estado_id' => $estadoDevolucionId,
                        'imagen' => $imagenPath,
                    ]);

                $this->registerEventosEms($paquetes, $actorUserId, $eventoDevolucionId);

                foreach ($paquetes as $paquete) {
                    $asignacion = Cartero::query()->firstOrNew([
                        'id_paquetes_ems' => (int) $paquete->id,
                    ]);
                    $asignacion->id_estados = $estadoDevolucionId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->recibido_por = $recibidoPor;
                    $asignacion->descripcion = $descripcion !== '' ? $descripcion : null;
                    $asignacion->imagen_devolucion = $imagenPath;
                    $asignacion->save();
                }
            }

            if ($contratos->isNotEmpty()) {
                RecojoContrato::query()
                    ->whereIn('id', $contratos->pluck('id')->all())
                    ->update([
                        'estados_id' => $estadoDevolucionId,
                    ]);

                $this->registerEventosContrato($contratos, $actorUserId, $eventoDevolucionId);

                foreach ($contratos as $contrato) {
                    $asignacion = Cartero::query()->firstOrNew([
                        'id_paquetes_contrato' => (int) $contrato->id,
                    ]);
                    $asignacion->id_estados = $estadoDevolucionId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->recibido_por = $recibidoPor;
                    $asignacion->descripcion = $descripcion !== '' ? $descripcion : null;
                    $asignacion->imagen_devolucion = $imagenPath;
                    $asignacion->save();
                }
            }

            if ($solicitudes->isNotEmpty()) {
                SolicitudCliente::query()
                    ->whereIn('id', $solicitudes->pluck('id')->all())
                    ->update([
                        'estado_id' => $estadoDevolucionId,
                        'recepcionado_por' => $recibidoPor !== '' ? $recibidoPor : null,
                        'observacion' => $descripcion !== '' ? $descripcion : null,
                        'imagen' => $imagenPath,
                    ]);

                $this->registerEventosTiktoker($solicitudes, $actorUserId, $eventoDevolucionId);

                foreach ($solicitudes as $solicitud) {
                    $asignacion = Cartero::query()->firstOrNew([
                        'id_solicitud_cliente' => (int) $solicitud->id,
                    ]);
                    $asignacion->id_estados = $estadoDevolucionId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->recibido_por = $recibidoPor;
                    $asignacion->descripcion = $descripcion !== '' ? $descripcion : null;
                    $asignacion->imagen_devolucion = $imagenPath;
                    $asignacion->save();
                }
            }
        });

        $paquetesPdf = collect($paquetes->map(function ($paquete) {
            return (object) [
                'codigo' => $paquete->codigo,
                'nombre_destinatario' => $paquete->nombre_destinatario,
                'telefono_destinatario' => $paquete->telefono_destinatario,
                'ciudad' => $paquete->ciudad,
                'direccion' => $paquete->direccion,
                'peso' => $paquete->peso,
            ];
        })->all())->merge($contratos->map(function ($contrato) {
            return (object) [
                'codigo' => $contrato->codigo,
                'nombre_destinatario' => $contrato->nombre_d,
                'telefono_destinatario' => $contrato->telefono_d,
                'ciudad' => $contrato->destino,
                'direccion' => $contrato->direccion_d,
                'peso' => $contrato->peso,
            ];
        })->all())->merge($solicitudes->map(function ($solicitud) {
            return (object) [
                'codigo' => $solicitud->codigo_solicitud ?: $solicitud->barcode,
                'nombre_destinatario' => $solicitud->nombre_destinatario,
                'telefono_destinatario' => $solicitud->telefono_destinatario,
                'ciudad' => $solicitud->ciudad,
                'direccion' => $solicitud->direccion,
                'peso' => $solicitud->peso,
            ];
        })->all());

        $pdf = Pdf::loadView('paquetes_ems.guia-entrega', [
            'paquetes' => $paquetesPdf,
            'generatedAt' => $generatedAt,
            'estadoEntrega' => 'DEVOLUCION',
            'recibidoPor' => $recibidoPor,
            'descripcion' => $descripcion,
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
            'loggedInUserCity' => $loggedInUserCity !== '' ? $loggedInUserCity : 'N/A',
        ])->setPaper('a4', 'portrait');

        $updated = $paquetes->count() + $contratos->count() + $solicitudes->count();
        $this->selectedPaquetes = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->devolucionRecibidoPor = '';
        $this->devolucionDescripcion = '';
        $this->devolucionImagen = null;
        $this->dispatch('closeDevolucionEmsModal');

        session()->flash('success', $updated . ' registro(s) enviado(s) a DEVOLUCION correctamente.');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'guia-devolucion-ems-' . $generatedAt->format('Ymd-His') . '.pdf');
    }

    public function openRecibirRegionalModal(bool $preseleccionarTodos = true)
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        if (!$this->isTransitoEms) {
            return;
        }

        $this->recibirRegionalPreview = [];
        $this->recibirRegionalPesos = [];
        $this->recibirRegionalSeleccionados = [];
        $this->recibirRegionalCodigoBusqueda = '';
        $this->recibirRegionalMensajeBusqueda = '';
        $this->recibirRegionalOmitidosConfirmacion = [];

        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = collect($this->selectedPostalShopper)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $estadoRecibirRegionalIds = $this->resolveRecibirRegionalEstadoIds();
        if (empty($estadoRecibirRegionalIds)) {
            session()->flash('error', 'No existe el estado ENVIADO ni TRANSITO en la tabla estados.');
            return;
        }

        $paquetes = collect();
        if (!empty($idsEms)) {
            $paquetes = $this->basePaquetesQuery()
                ->whereIn('paquetes_ems.id', $idsEms)
                ->orderBy('paquetes_ems.id')
                ->get(['paquetes_ems.id', 'paquetes_ems.codigo', 'paquetes_ems.nombre_remitente', 'paquetes_ems.nombre_destinatario', 'paquetes_ems.ciudad', 'paquetes_ems.peso']);
        }

        $paquetesInt = collect();
        if (!empty($idsInt)) {
            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoTransitoId = $this->findEstadoId('TRANSITO');

            $paquetesInt = PaqueteInt::query()
                ->whereIn('id', $idsInt)
                ->whereIn('estado_id', $estadoRecibirRegionalIds)
                ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                    if (empty($estadoTransitoId)) {
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('estado_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->get([
                    'id',
                    'codigo',
                    'destino',
                    'peso',
                ]);
        }

        $contratos = collect();
        if (!empty($idsContratos)) {
            $contratos = RecojoContrato::query()
                ->whereIn('id', $idsContratos)
                ->whereIn('estados_id', $estadoRecibirRegionalIds)
                ->orderBy('id')
                ->get([
                    'id',
                    'codigo',
                    'nombre_r',
                    'nombre_d',
                    'destino',
                    'peso',
                ]);
        }

        $solicitudes = collect();
        if (!empty($idsSolicitudes)) {
            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoTransitoId = $this->findEstadoId('TRANSITO');
            $solicitudes = SolicitudCliente::query()
                ->whereIn('id', $idsSolicitudes)
                ->whereIn('estado_id', $estadoRecibirRegionalIds)
                ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                    if (empty($estadoTransitoId)) {
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('estado_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(ciudad)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->get([
                    'id',
                    'codigo_solicitud',
                    'nombre_remitente',
                    'nombre_destinatario',
                    'ciudad',
                    'peso',
                ]);
        }

        $postalShopper = collect();
        if (!empty($idsPostalShopper)) {
            $userCity = strtoupper(trim((string) optional(Auth::user())->ciudad));
            $estadoTransitoId = $this->findEstadoId('TRANSITO');
            $postalShopper = PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsPostalShopper)
                ->whereIn('estados_id', $estadoRecibirRegionalIds)
                ->when($estadoTransitoId, function ($query) use ($estadoTransitoId, $userCity) {
                    if ($userCity === '') {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estados_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($regional) use ($estadoTransitoId, $userCity) {
                                $regional->where('estados_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->get(['id', 'codigo', 'destino', 'peso']);
        }

        if ($paquetes->isEmpty() && $paquetesInt->isEmpty() && $contratos->isEmpty() && $solicitudes->isEmpty() && $postalShopper->isEmpty()) {
            session()->flash('error', 'No hay paquetes, paquetes INT, contratos o solicitudes validos para recibir en este listado.');
            return;
        }

        $previewEms = $paquetes
            ->map(function ($paquete) {
                $formulario = $paquete->formulario;
                $peso = $this->formatPesoEditable($formulario->peso ?? $paquete->peso);

                return [
                    'id' => (int) $paquete->id,
                    'peso_key' => 'ems_' . (int) $paquete->id,
                    'tipo' => 'EMS',
                    'codigo' => (string) $paquete->codigo,
                    'nombre_remitente' => (string) ($formulario->nombre_remitente ?? $paquete->nombre_remitente),
                    'nombre_destinatario' => (string) ($formulario->nombre_destinatario ?? $paquete->nombre_destinatario),
                    'ciudad' => (string) ($formulario->ciudad ?? $paquete->ciudad),
                    'peso' => $peso,
                ];
            })
            ->values();

        $previewInt = $paquetesInt
            ->map(function ($paqueteInt) {
                $peso = $this->formatPesoEditable($paqueteInt->peso);

                return [
                    'id' => (int) $paqueteInt->id,
                    'peso_key' => 'int_' . (int) $paqueteInt->id,
                    'tipo' => 'INT',
                    'codigo' => (string) ($paqueteInt->codigo ?? 'SIN CODIGO'),
                    'nombre_remitente' => 'PAQUETE INT',
                    'nombre_destinatario' => '-',
                    'ciudad' => (string) ($paqueteInt->destino ?? ''),
                    'peso' => $peso,
                ];
            })
            ->values();

        $previewContratos = $contratos
            ->map(function ($contrato) {
                $peso = $this->formatPesoEditable($contrato->peso);

                return [
                    'id' => (int) $contrato->id,
                    'peso_key' => 'contrato_' . (int) $contrato->id,
                    'tipo' => 'CONTRATO',
                    'codigo' => (string) $contrato->codigo,
                    'nombre_remitente' => (string) ($contrato->nombre_r ?? ''),
                    'nombre_destinatario' => (string) ($contrato->nombre_d ?? ''),
                    'ciudad' => (string) ($contrato->destino ?? ''),
                    'peso' => $peso,
                ];
            })
            ->values();

        $previewSolicitudes = $solicitudes
            ->map(function ($solicitud) {
                $peso = $this->formatPesoEditable($solicitud->peso);

                return [
                    'id' => (int) $solicitud->id,
                    'peso_key' => 'solicitud_' . (int) $solicitud->id,
                    'tipo' => 'SOLICITUD',
                    'codigo' => (string) ($solicitud->codigo_solicitud ?: 'SIN CODIGO'),
                    'nombre_remitente' => (string) ($solicitud->nombre_remitente ?? ''),
                    'nombre_destinatario' => (string) ($solicitud->nombre_destinatario ?? ''),
                    'ciudad' => (string) ($solicitud->ciudad ?? ''),
                    'peso' => $peso,
                ];
            })
            ->values();

        $previewPostalShopper = $postalShopper
            ->map(function ($paquete) {
                return [
                    'id' => (int) $paquete->id,
                    'peso_key' => 'postal_shopper_' . (int) $paquete->id,
                    'tipo' => 'POSTAL_SHOPPER',
                    'codigo' => (string) ($paquete->codigo ?? 'SIN CODIGO'),
                    'nombre_remitente' => 'POSTAL SHOPPER',
                    'nombre_destinatario' => '-',
                    'ciudad' => (string) ($paquete->destino ?? ''),
                    'peso' => $this->formatPesoEditable($paquete->peso),
                ];
            })
            ->values();

        $this->recibirRegionalPreview = $previewEms
            ->merge($previewInt)
            ->merge($previewContratos)
            ->merge($previewSolicitudes)
            ->merge($previewPostalShopper)
            ->values()
            ->all();

        $this->recibirRegionalPesos = collect($this->recibirRegionalPreview)
            ->mapWithKeys(function ($item) {
                return [($item['peso_key'] ?? '') => $item['peso'] ?? ''];
            })
            ->filter(function ($value, $key) {
                return $key !== '';
            })
            ->all();

        if ($preseleccionarTodos) {
            $this->recibirRegionalSeleccionados = collect($this->recibirRegionalPreview)
                ->pluck('peso_key')
                ->filter()
                ->values()
                ->all();
        }

        $this->dispatch('openRecibirRegionalModal');
    }

    public function seleccionarRecibirRegionalPorCodigo(): void
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        if (!$this->isTransitoEms) {
            return;
        }

        $codigo = strtoupper(trim((string) $this->recibirRegionalCodigoBusqueda));
        if ($codigo === '') {
            $this->recibirRegionalMensajeBusqueda = 'Pega o escribe el codigo del paquete para buscarlo.';
            return;
        }

        $coincidencias = collect($this->recibirRegionalPreview)
            ->filter(fn ($item) => strtoupper(trim((string) ($item['codigo'] ?? ''))) === $codigo)
            ->pluck('peso_key')
            ->filter()
            ->values();

        if ($coincidencias->isEmpty()) {
            $this->recibirRegionalMensajeBusqueda = 'No se encontro el paquete ' . $codigo . ' en este CN-33.';
            return;
        }

        $seleccionados = collect($this->recibirRegionalSeleccionados)
            ->map(fn ($key) => (string) $key)
            ->all();
        $seleccionados = collect($seleccionados)
            ->merge($coincidencias)
            ->unique()
            ->values()
            ->all();

        $this->recibirRegionalSeleccionados = $seleccionados;
        $this->recibirRegionalMensajeBusqueda = $coincidencias->count() === 1
            ? 'Paquete ' . $codigo . ' seleccionado.'
            : $coincidencias->count() . ' paquetes con el codigo ' . $codigo . ' seleccionados.';
        $this->recibirRegionalCodigoBusqueda = '';
        $this->dispatch('focusRecibirRegionalCodigoBusqueda');
    }

    public function seleccionarTodosRecibirRegional(): void
    {
        $this->recibirRegionalSeleccionados = collect($this->recibirRegionalPreview)
            ->pluck('peso_key')
            ->filter()
            ->values()
            ->all();
        $this->recibirRegionalMensajeBusqueda = '';
    }

    public function limpiarSeleccionRecibirRegional(): void
    {
        $this->recibirRegionalSeleccionados = [];
        $this->recibirRegionalMensajeBusqueda = '';
    }

    public function updatedRecibirRegionalOmitidosNoVolverAvisar($value): void
    {
        session()->put('recibir_regional_no_revisar_omitidos', (bool) $value);
    }

    public function toggleRecibirRegionalCn33Input()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        if (!$this->isTransitoEms) {
            return;
        }

        $this->showRecibirRegionalCn33Input = !$this->showRecibirRegionalCn33Input;
        if (!$this->showRecibirRegionalCn33Input) {
            $this->recibirRegionalCn33 = '';
        }
    }

    public function prepararRecibirRegionalPorCn33()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        if (!$this->isTransitoEms) {
            return;
        }

        $codigoCn33 = strtoupper(trim((string) $this->recibirRegionalCn33));
        if ($codigoCn33 === '') {
            session()->flash('error', 'Pega el codigo CN-33 para cargar sus registros.');
            return;
        }

        $estadoRecibirRegionalIds = $this->resolveRecibirRegionalEstadoIds();
        if (empty($estadoRecibirRegionalIds)) {
            session()->flash('error', 'No existe el estado ENVIADO ni TRANSITO en la tabla estados.');
            return;
        }

        $idsEms = $this->basePaquetesQuery()
            ->whereRaw('trim(upper(COALESCE(paquetes_ems.cod_especial, \'\'))) = trim(upper(?))', [$codigoCn33])
            ->pluck('paquetes_ems.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $userCity = trim((string) optional(Auth::user())->ciudad);
        $estadoTransitoId = $this->findEstadoId('TRANSITO');

        $idsInt = PaqueteInt::query()
            ->whereIn('estado_id', $estadoRecibirRegionalIds)
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoCn33])
            ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                if (empty($estadoTransitoId)) {
                    return;
                }

                $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                    $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                        ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                            $q2->where('estado_id', (int) $estadoTransitoId)
                                ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                        });
                });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = RecojoContrato::query()
            ->whereIn('estados_id', $estadoRecibirRegionalIds)
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoCn33])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = SolicitudCliente::query()
            ->whereIn('estado_id', $estadoRecibirRegionalIds)
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoCn33])
            ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                if (empty($estadoTransitoId)) {
                    return;
                }

                $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                    $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                        ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                            $q2->where('estado_id', (int) $estadoTransitoId)
                                ->whereRaw('trim(upper(ciudad)) = trim(upper(?))', [$userCity]);
                        });
                });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = PaqueteIntPostalShepper::query()
            ->whereIn('estados_id', $estadoRecibirRegionalIds)
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoCn33])
            ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                if (empty($estadoTransitoId)) {
                    return;
                }

                $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                    $sub->where('estados_id', '<>', (int) $estadoTransitoId)
                        ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                            $q2->where('estados_id', (int) $estadoTransitoId)
                                ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                        });
                });
            }, function ($query) use ($estadoTransitoId) {
                if (!empty($estadoTransitoId)) {
                    $query->where('estados_id', '<>', (int) $estadoTransitoId);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'No se encontraron registros en recibir regional para el CN-33 ' . $codigoCn33 . '.');
            return;
        }

        $this->selectedPaquetes = $idsEms;
        $this->selectedPaquetesInt = $idsInt;
        $this->selectedContratos = $idsContratos;
        $this->selectedSolicitudes = $idsSolicitudes;
        $this->selectedPostalShopper = $idsPostalShopper;

        $this->openRecibirRegionalModal(false);
    }

    public function recibirSeleccionadosRegional()
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        if (!$this->isTransitoEms) {
            return;
        }

        if (empty($this->recibirRegionalPreview)) {
            session()->flash('error', 'No hay registros preparados para recibir.');
            return;
        }

        $clavesPreview = collect($this->recibirRegionalPreview)
            ->pluck('peso_key')
            ->filter()
            ->map(fn ($key) => (string) $key)
            ->values();
        $seleccionadosKeys = collect($this->recibirRegionalSeleccionados)
            ->map(fn ($key) => (string) $key)
            ->filter(fn ($key) => $clavesPreview->contains($key))
            ->unique()
            ->values();
        $this->recibirRegionalSeleccionados = $seleccionadosKeys->all();
        $seleccionados = collect($this->recibirRegionalPreview)
            ->filter(fn ($item) => $seleccionadosKeys->contains((string) ($item['peso_key'] ?? '')))
            ->values();

        if ($seleccionados->isEmpty()) {
            $this->recibirRegionalMensajeBusqueda = 'Selecciona al menos un paquete para recibir.';
            return;
        }

        $rules = [];
        $messages = [];
        foreach ($seleccionados as $item) {
            $pesoKey = $item['peso_key'] ?? null;
            $codigo = (string) ($item['codigo'] ?? 'SIN CODIGO');
            if (!$pesoKey) {
                continue;
            }

            $rules['recibirRegionalPesos.' . $pesoKey] = 'required|numeric|min:0';
            $messages['recibirRegionalPesos.' . $pesoKey . '.required'] = 'El peso para ' . $codigo . ' es obligatorio.';
            $messages['recibirRegionalPesos.' . $pesoKey . '.numeric'] = 'El peso para ' . $codigo . ' debe ser numerico.';
            $messages['recibirRegionalPesos.' . $pesoKey . '.min'] = 'El peso para ' . $codigo . ' no puede ser negativo.';
        }

        $this->validate($rules, $messages);

        $omitidos = collect($this->recibirRegionalPreview)
            ->reject(fn ($item) => $seleccionadosKeys->contains((string) ($item['peso_key'] ?? '')))
            ->values();

        if (
            $omitidos->isNotEmpty()
            && !$this->recibirRegionalOmitidosConfirmados
            && !(bool) session()->get('recibir_regional_no_revisar_omitidos', false)
        ) {
            $this->recibirRegionalOmitidosConfirmacion = $omitidos->all();
            $this->dispatch('closeRecibirRegionalModal');
            $this->dispatch('openRecibirRegionalOmitidosModal');
            return;
        }

        $this->recibirRegionalOmitidosConfirmados = false;

        $idsEms = $seleccionados->where('tipo', 'EMS')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsInt = $seleccionados->where('tipo', 'INT')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsContratos = $seleccionados->where('tipo', 'CONTRATO')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsSolicitudes = $seleccionados->where('tipo', 'SOLICITUD')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $idsPostalShopper = $seleccionados->where('tipo', 'POSTAL_SHOPPER')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            session()->flash('error', 'Selecciona al menos un paquete, paquete INT, contrato o solicitud.');
            return;
        }

        $estadoRecibido = Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['RECIBIDO'])
            ->value('id');

        if (!$estadoRecibido) {
            session()->flash('error', 'No existe el estado RECIBIDO en la tabla estados.');
            return;
        }

        $estadoRecibirRegionalIds = $this->resolveRecibirRegionalEstadoIds();
        if (empty($estadoRecibirRegionalIds)) {
            session()->flash('error', 'No existe el estado ENVIADO ni TRANSITO en la tabla estados.');
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $paquetesRecibir = collect();
        if (!empty($idsEms)) {
            $paquetesRecibir = PaqueteEms::query()
                ->with('formulario:id,paquete_ems_id,peso,correo_electronico')
                ->whereIn('id', $idsEms)
                ->whereIn('estado_id', $estadoRecibirRegionalIds)
                ->orderBy('id')
                ->get([
                    'id',
                    'codigo',
                    'cod_especial',
                    'origen',
                    'ciudad',
                    'peso',
                    'nombre_remitente',
                    'correo_electronico',
                    'estado_id',
                ]);
        }

        $contratosRecibir = collect();
        if (!empty($idsContratos)) {
            $contratosRecibir = RecojoContrato::query()
                ->whereIn('id', $idsContratos)
                ->whereIn('estados_id', $estadoRecibirRegionalIds)
                ->orderBy('id')
                ->get(['id', 'codigo', 'peso', 'estados_id']);
        }

        $paquetesIntRecibir = collect();
        if (!empty($idsInt)) {
            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoTransitoId = $this->findEstadoId('TRANSITO');
            $paquetesIntRecibir = PaqueteInt::query()
                ->whereIn('id', $idsInt)
                ->whereIn('estado_id', $estadoRecibirRegionalIds)
                ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                    if (empty($estadoTransitoId)) {
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('estado_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->get(['id', 'codigo', 'peso', 'estado_id']);
        }

        $solicitudesRecibir = collect();
        if (!empty($idsSolicitudes)) {
            $userCity = trim((string) optional(Auth::user())->ciudad);
            $estadoTransitoId = $this->findEstadoId('TRANSITO');
            $solicitudesRecibir = SolicitudCliente::query()
                ->whereIn('id', $idsSolicitudes)
                ->whereIn('estado_id', $estadoRecibirRegionalIds)
                ->when($userCity !== '', function ($query) use ($userCity, $estadoTransitoId) {
                    if (empty($estadoTransitoId)) {
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estado_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('estado_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(ciudad)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->get(['id', 'codigo_solicitud', 'peso', 'estado_id']);
        }

        $postalShopperRecibir = collect();
        if (!empty($idsPostalShopper)) {
            $userCity = strtoupper(trim((string) optional(Auth::user())->ciudad));
            $estadoTransitoId = $this->findEstadoId('TRANSITO');
            $postalShopperRecibir = PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsPostalShopper)
                ->whereIn('estados_id', $estadoRecibirRegionalIds)
                ->when($estadoTransitoId, function ($query) use ($estadoTransitoId, $userCity) {
                    if ($userCity === '') {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('estados_id', '<>', (int) $estadoTransitoId)
                            ->orWhere(function ($regional) use ($estadoTransitoId, $userCity) {
                                $regional->where('estados_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(destino)) = trim(upper(?))', [$userCity]);
                            });
                    });
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'codigo', 'peso', 'estados_id']);
        }

        $updatedEms = 0;
        $updatedInt = 0;
        $updatedContratos = 0;
        $updatedSolicitudes = 0;
        $updatedPostalShopper = 0;
        $pesosRecibir = collect($this->recibirRegionalPesos)
            ->mapWithKeys(function ($peso, $key) {
                return [$key => round((float) $peso, 3)];
            });

        try {
            DB::transaction(function () use (
                $estadoRecibido,
                $paquetesRecibir,
                $paquetesIntRecibir,
                $contratosRecibir,
                $solicitudesRecibir,
                $postalShopperRecibir,
                $actorUserId,
                $pesosRecibir,
                &$updatedEms,
                &$updatedInt,
                &$updatedContratos,
                &$updatedSolicitudes,
                &$updatedPostalShopper
            ) {
                if ($paquetesRecibir->isNotEmpty()) {
                    foreach ($paquetesRecibir as $paquete) {
                        $peso = $pesosRecibir->get('ems_' . (int) $paquete->id);
                        $payload = [
                            'estado_id' => (int) $estadoRecibido,
                        ];

                        if ($peso !== null) {
                            $payload['peso'] = $peso;
                            $paquete->peso = $peso;
                        }

                        PaqueteEms::query()
                            ->whereKey((int) $paquete->id)
                            ->update($payload);

                        $paquete->estado_id = $estadoRecibido;

                        if ($paquete->formulario) {
                            $formularioPayload = [];
                            if ($peso !== null) {
                                $formularioPayload['peso'] = $peso;
                            }

                            if (!empty($formularioPayload)) {
                                PaqueteEmsFormulario::query()
                                    ->where('paquete_ems_id', (int) $paquete->id)
                                    ->update($formularioPayload);
                            }
                        }

                        $updatedEms++;
                    }

                    $this->registerEventosEms(
                        $paquetesRecibir,
                        $actorUserId,
                        self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO
                    );
                }

                if ($paquetesIntRecibir->isNotEmpty()) {
                    foreach ($paquetesIntRecibir as $paqueteInt) {
                        $peso = $pesosRecibir->get('int_' . (int) $paqueteInt->id);
                        $payload = [
                            'estado_id' => (int) $estadoRecibido,
                        ];

                        if ($peso !== null) {
                            $payload['peso'] = $peso;
                            $paqueteInt->peso = $peso;
                        }

                        PaqueteInt::query()
                            ->whereKey((int) $paqueteInt->id)
                            ->update($payload);

                        $paqueteInt->estado_id = $estadoRecibido;
                        $updatedInt++;
                    }
                }

                if ($contratosRecibir->isNotEmpty()) {
                    foreach ($contratosRecibir as $contrato) {
                        $peso = $pesosRecibir->get('contrato_' . (int) $contrato->id);
                        $payload = [
                            'estados_id' => (int) $estadoRecibido,
                        ];

                        if ($peso !== null) {
                            $payload['peso'] = $peso;
                            $contrato->peso = $peso;
                        }

                        RecojoContrato::query()
                            ->whereKey((int) $contrato->id)
                            ->update($payload);

                        $contrato->estados_id = $estadoRecibido;
                        $updatedContratos++;
                    }

                    $this->registerEventosContrato(
                        $contratosRecibir,
                        $actorUserId,
                        self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO
                    );
                }

                if ($solicitudesRecibir->isNotEmpty()) {
                    foreach ($solicitudesRecibir as $solicitud) {
                        $peso = $pesosRecibir->get('solicitud_' . (int) $solicitud->id);
                        $payload = [
                            'estado_id' => (int) $estadoRecibido,
                        ];

                        if ($peso !== null) {
                            $payload['peso'] = $peso;
                            $solicitud->peso = $peso;
                        }

                        SolicitudCliente::query()
                            ->whereKey((int) $solicitud->id)
                            ->update($payload);

                        $solicitud->estado_id = $estadoRecibido;
                        $updatedSolicitudes++;
                    }

                    $this->registerEventosTiktoker(
                        $solicitudesRecibir,
                        $actorUserId,
                        TiktokerEvent::resolveId(TiktokerEvent::RECIBIDA_TRANSITO)
                    );
                }

                if ($postalShopperRecibir->isNotEmpty()) {
                    foreach ($postalShopperRecibir as $paquete) {
                        $peso = $pesosRecibir->get('postal_shopper_' . (int) $paquete->id);
                        $payload = ['estados_id' => (int) $estadoRecibido];
                        if ($peso !== null) {
                            $payload['peso'] = $peso;
                        }

                        PaqueteIntPostalShepper::query()
                            ->whereKey((int) $paquete->id)
                            ->update($payload);
                        $updatedPostalShopper++;
                    }

                    $this->registerEventosPostalShopper(
                        $postalShopperRecibir,
                        $actorUserId,
                        self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO
                    );
                }
            });
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', 'Ocurrio un error al recibir los registros regionales. Revisa que todos tengan peso valido e intentalo nuevamente.');
            return;
        }

        $updatedTotal = (int) $updatedEms + (int) $updatedInt + (int) $updatedContratos + (int) $updatedSolicitudes + (int) $updatedPostalShopper;

        if ($updatedTotal <= 0) {
            session()->flash('error', 'No se pudo recibir ningun registro. Verifica que sigan en estado ENVIADO o TRANSITO.');
            return;
        }

        $correoDestinoResultado = $this->sendPaquetesRecibidosDestinoEmails(
            $paquetesRecibir,
            now()
        );

        $this->selectedPaquetes = [];
        $this->selectedPaquetesInt = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->selectedPostalShopper = [];
        $this->recibirRegionalPreview = [];
        $this->recibirRegionalPesos = [];
        $this->recibirRegionalSeleccionados = [];
        $this->recibirRegionalOmitidosConfirmacion = [];
        $this->dispatch('closeRecibirRegionalModal');
        $this->dispatch('closeRecibirRegionalOmitidosModal');
        $successMessage = $updatedTotal . ' registro(s) recibido(s) en RECIBIDO. EMS: ' . $updatedEms . ', INT: ' . $updatedInt . ', Contratos: ' . $updatedContratos . ', Solicitudes: ' . $updatedSolicitudes . ', Postal Shopper: ' . $updatedPostalShopper . '.';
        if ($correoDestinoResultado['sent'] > 0) {
            $successMessage .= ' Se enviaron ' . $correoDestinoResultado['sent'] . ' notificacion(es) por correo.';
        }
        session()->flash('success', $successMessage);

        if ($correoDestinoResultado['failed'] > 0) {
            session()->flash(
                'warning',
                $correoDestinoResultado['failed'] . ' paquete(s) fueron recibidos correctamente, pero su correo de notificacion no pudo enviarse.'
            );
        }
    }

    public function confirmarRecepcionRegionalConOmitidos(): void
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'transito_ems'));

        $this->recibirRegionalOmitidosConfirmados = true;
        $this->dispatch('closeRecibirRegionalOmitidosModal');
        $this->recibirSeleccionadosRegional();
    }

    public function volverARevisarRecibirRegional(): void
    {
        $this->recibirRegionalOmitidosConfirmados = false;
        $this->recibirRegionalOmitidosConfirmacion = [];
        $this->dispatch('closeRecibirRegionalOmitidosModal');
        $this->dispatch('openRecibirRegionalModal');
    }

    public function devolverAAdmisiones($id)
    {
        $this->authorizePermission($this->modeFeaturePermission('restore', 'almacen_ems'));

        if (!$this->isAlmacenEms) {
            session()->flash('error', 'Esta accion solo esta disponible en ALMACEN.');
            return;
        }

        $estadoAdmision = $this->findEstadoId('ADMISIONES');
        if (!$estadoAdmision) {
            session()->flash('error', 'No existe el estado ADMISIONES en la tabla estados.');
            return;
        }

        $paquete = $this->basePaquetesQuery()
            ->where('paquetes_ems.id', (int) $id)
            ->first(['paquetes_ems.id', 'paquetes_ems.codigo']);

        if (!$paquete) {
            session()->flash('error', 'No se encontro el paquete en el listado actual.');
            return;
        }

        $updated = PaqueteEms::query()
            ->whereKey((int) $id)
            ->update(['estado_id' => $estadoAdmision]);

        if (!$updated) {
            session()->flash('error', 'No se pudo devolver el paquete a ADMISIONES.');
            return;
        }

        $this->selectedPaquetes = collect($this->selectedPaquetes)
            ->reject(fn ($selectedId) => (int) $selectedId === (int) $id)
            ->values()
            ->all();

        session()->flash('success', 'Paquete ' . $paquete->codigo . ' devuelto a ADMISIONES.');
    }

    protected function mandarSeleccionadosAlmacenEms(bool $soloHoy)
    {
        $this->authorizePermission($this->modeFeaturePermission('assign', 'admision'));

        $ids = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $paquetesInt = $soloHoy
            ? $this->paquetesIntPendientesHoyEnAdmisionQuery()
                ->orderBy('id')
                ->get(['id', 'codigo', 'origen', 'destino', 'peso', 'precio', 'created_at'])
            : collect();

        if (empty($ids) && $paquetesInt->isEmpty()) {
            session()->flash('error', $soloHoy
                ? 'No hay paquetes EMS ni paquetes INT pendientes para enviar hoy.'
                : 'Selecciona al menos un paquete.');
            return;
        }

        $estadoAlmacenEms = Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['ALMACEN'])
            ->value('id');

        if (!$estadoAlmacenEms) {
            session()->flash('error', 'No existe el estado ALMACEN en la tabla estados.');
            return;
        }

        $paquetes = PaqueteEms::query()
            ->whereIn('id', $ids)
            ->when($soloHoy, function ($query) {
                $query->whereDate('created_at', now()->toDateString());
            })
            ->with(['user:id,name', 'formulario'])
            ->orderBy('id')
            ->get(['id', 'codigo', 'user_id', 'created_at', 'tipo_correspondencia', 'servicio_especial']);

        if ($paquetes->isEmpty() && $paquetesInt->isEmpty()) {
            session()->flash(
                'error',
                $soloHoy
                    ? 'No hay paquetes EMS ni paquetes INT pendientes que se hayan generado hoy.'
                    : 'No hay paquetes seleccionados para enviar.'
            );
            return;
        }

        $actorUserId = (int) optional(Auth::user())->id;
        if ($actorUserId <= 0) {
            session()->flash('error', 'Usuario no autenticado.');
            return;
        }

        $paquetesParaFacturacion = $paquetes->map(fn ($paquete) => [
            'codigo' => $paquete->codigo,
            'tipo_correspondencia' => $paquete->formulario?->tipo_correspondencia ?: $paquete->tipo_correspondencia,
            'servicio_especial' => $paquete->formulario?->servicio_especial ?: $paquete->servicio_especial,
        ])->concat($paquetesInt->map(fn ($paquete) => ['codigo' => $paquete->codigo]))->all();

        if (! $this->validarFacturacionAlmacen($paquetesParaFacturacion)) {
            return;
        }

        DB::transaction(function () use ($paquetes, $paquetesInt, $estadoAlmacenEms, $actorUserId, $soloHoy) {
            if ($paquetes->isNotEmpty()) {
                PaqueteEms::query()
                    ->whereIn('id', $paquetes->pluck('id')->all())
                    ->update(['estado_id' => $estadoAlmacenEms]);

                $this->registerEventosEms(
                    $paquetes,
                    $actorUserId,
                    self::EVENTO_ID_PAQUETE_RECIBIDO_ORIGEN_TRANSITO
                );
            }

            if ($soloHoy && $paquetesInt->isNotEmpty()) {
                PaqueteInt::query()
                    ->whereIn('id', $paquetesInt->pluck('id')->all())
                    ->update([
                        'estado_id' => (int) $estadoAlmacenEms,
                        'enviado_admision_at' => now(),
                    ]);
            }
        });

        $generatedAt = now();
        $loggedUserName = trim((string) optional(Auth::user())->name);
        $reportRows = $paquetes
            ->map(function ($paquete) {
                return (object) [
                    'tipo' => 'EMS',
                    'codigo' => (string) $paquete->codigo,
                    'usuario' => (string) (optional($paquete->user)->name ?? 'N/A'),
                    'precio' => null,
                    'created_at' => $paquete->created_at,
                ];
            })
            ->concat($paquetesInt->map(function ($paqueteInt) use ($loggedUserName) {
                return (object) [
                    'tipo' => 'INT',
                    'codigo' => (string) $paqueteInt->codigo,
                    'usuario' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
                    'precio' => $paqueteInt->precio,
                    'created_at' => $paqueteInt->created_at,
                ];
            }))
            ->values();

        $pdf = Pdf::loadView('paquetes_ems.reporte-envio', [
            'paquetes' => $reportRows,
            'generatedAt' => $generatedAt,
            'filtro' => $soloHoy ? 'GENERADOS HOY' : 'SELECCIONADOS',
            'loggedUserName' => $loggedUserName !== '' ? $loggedUserName : 'Usuario del sistema',
        ])->setPaper('a4', 'portrait');

        $this->selectedPaquetes = [];

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'reporte-envio-ems-' . $generatedAt->format('Ymd-His') . '.pdf');
    }

    protected function validarFacturacionAlmacen(array $paquetes): bool
    {
        $this->facturacionAlmacenBloqueados = [];
        $requierenFactura = array_values(array_filter($paquetes, function (array $paquete): bool {
            $tipo = mb_strtoupper(trim((string) ($paquete['tipo_correspondencia'] ?? '')), 'UTF-8');
            $servicio = mb_strtoupper(trim((string) ($paquete['servicio_especial'] ?? '')), 'UTF-8');

            return $tipo !== 'OFICIAL' && $servicio !== 'POR COBRAR';
        }));
        // Reconsultar al enviar: una factura puede haberse registrado despues
        // de cargar la tabla. La decision nunca depende de datos del navegador.
        $statuses = app(PaqueteEmsFacturacionService::class)->statuses($requierenFactura, refresh: true);
        foreach ($requierenFactura as $paquete) {
            $codigo = mb_strtoupper(trim((string) ($paquete['codigo'] ?? '')), 'UTF-8');
            $estado = $statuses[$codigo] ?? 'sin_verificar';
            if ($estado !== 'facturada') {
                $this->facturacionAlmacenBloqueados[] = ['codigo' => $codigo, 'estado' => $estado];
            }
        }

        if ($this->facturacionAlmacenBloqueados !== []) {
            $this->dispatch('openFacturacionAlmacenModal');
            return false;
        }

        return true;
    }

    public function delete($id)
    {
        $this->authorizePermission($this->modeFeaturePermission('delete', 'admision'));

        $paquete = PaqueteEms::findOrFail($id);
        if (! app(PackageCancellationService::class)->cancel($paquete, 'estado_id')) {
            session()->flash('error', 'No existe el estado CANCELADO en la tabla estados.');
            return;
        }

        session()->flash('success', 'Paquete cancelado correctamente.');
    }

    public function resetForm()
    {
        $this->reset([
            'preregistro_codigo',
            'origen',
            'tipo_correspondencia',
            'servicio_especial',
            'contenido',
            'cantidad',
            'peso',
            'codigo',
            'auto_codigo',
            'precio',
            'precio_confirm',
            'anadir_recargo_30',
            'mostrar_empresa',
            'nombre_remitente',
            'nombre_envia',
            'carnet',
            'telefono_remitente',
            'nombre_destinatario',
            'telefono_destinatario',
            'correo_electronico',
            'direccion',
            'referencia',
            'observacion',
            'ciudad',
            'servicio_id',
            'tarifario_id',
            'tarifario_version_id',
            'tarifario_snapshot',
            'destino_id',
            'estado_id',
            'remitenteSugerencias',
            'autofillMessage',
            'preregistroAutofillMessage',
        ]);

        $this->resetValidation();
    }

    protected function rules()
    {
        $requiresTarifario = !$this->isCertificadoShipment();
        $telefonoRemitenteRules = ['required', 'string', 'max:50'];
        $telefonoDestinatarioRules = ['nullable', 'string', 'max:50'];

        if ($this->isCreateEms) {
            $telefonoRemitenteRules[] = 'regex:/^[0-9]+$/';
            $telefonoDestinatarioRules[] = 'regex:/^[0-9]*$/';
        }
        $observacionRules = $this->isOficialShipment()
            ? 'required|string|max:1000'
            : 'nullable|string|max:1000';

        return [
            'origen' => 'nullable|string|max:255',
            'tipo_correspondencia' => 'nullable|string|max:255',
            'servicio_especial' => $this->isCreateEms
                ? ['nullable', 'string', Rule::in(self::CREATE_EMS_SPECIAL_SERVICES)]
                : 'nullable|string|max:255',
            'contenido' => 'required|string',
            'cantidad' => 'required|integer|min:1',
            'peso' => 'required|numeric|min:0',
            'codigo' => [
                'required',
                'string',
                'max:255',
                Rule::unique('paquetes_ems', 'codigo')->ignore($this->editingId),
            ],
            'precio' => 'nullable|numeric|min:0',
            'nombre_remitente' => 'required|string|max:255',
            'nombre_envia' => 'nullable|string|max:255',
            'carnet' => 'required|string|max:255',
            'telefono_remitente' => $telefonoRemitenteRules,
            'nombre_destinatario' => 'required|string|max:255',
            'telefono_destinatario' => $telefonoDestinatarioRules,
            'correo_electronico' => 'nullable|email:rfc|max:255',
            'direccion' => 'required|string|max:255',
            'referencia' => 'nullable|string|max:255',
            'observacion' => $observacionRules,
            'ciudad' => ['nullable', 'string', 'max:255'],
            'servicio_id' => ['required', 'integer', Rule::exists('servicio', 'id')],
            'destino_id' => ['required', 'integer', Rule::exists('destino', 'id')],
        ];
    }

    protected function normalizeCreateFormFields(): void
    {
        if (!$this->isCreateEms) {
            return;
        }

        $this->telefono_remitente = preg_replace('/\D+/', '', (string) $this->telefono_remitente) ?? '';
        $this->telefono_destinatario = preg_replace('/\D+/', '', (string) $this->telefono_destinatario) ?? '';
        $this->correo_electronico = trim((string) $this->correo_electronico);

        if (!$this->mostrar_empresa) {
            $this->nombre_envia = '';
        }
    }

    protected function payload($userId = null)
    {
        $payload = [
            'origen' => $this->origen,
            'tipo_correspondencia' => $this->tipo_correspondencia,
            'servicio_especial' => $this->servicio_especial,
            'contenido' => $this->contenido,
            'cantidad' => $this->cantidad,
            'peso' => $this->peso,
            'codigo' => $this->codigo,
            'precio' => $this->precio === '' ? null : $this->precio,
            'nombre_remitente' => $this->nombre_remitente,
            'nombre_envia' => $this->nombre_envia,
            'carnet' => $this->carnet,
            'telefono_remitente' => $this->telefono_remitente,
            'nombre_destinatario' => $this->nombre_destinatario,
            'telefono_destinatario' => $this->telefono_destinatario,
            'correo_electronico' => trim((string) $this->correo_electronico) !== '' ? trim((string) $this->correo_electronico) : null,
            'direccion' => $this->direccion,
            'referencia' => $this->referencia,
            'observacion' => trim((string) $this->observacion) !== '' ? trim((string) $this->observacion) : null,
            'ciudad' => $this->normalizeDestinoNombre((string) $this->ciudad),
            'tarifario_id' => $this->tarifario_id ?: null,
            'tarifario_version_id' => $this->tarifario_version_id ?: null,
            'tarifario_snapshot' => $this->tarifario_snapshot,
            'estado_id' => $this->estado_id ?? null,
        ];

        if ($userId !== null) {
            $payload['user_id'] = $userId;
        }

        return $payload;
    }

    protected function sendPaqueteRecibidoEmail(PaqueteEms $paquete): ?bool
    {
        $correo = trim((string) $paquete->correo_electronico);
        if ($correo === '') {
            return null;
        }

        try {
            $paquete->loadMissing([
                'tarifario.destino',
                'tarifario.servicio',
                'tarifario.origen',
                'tarifario.peso',
                'formulario',
            ]);
            Mail::to($correo)->send(new PaqueteEmsRecibidoMail($paquete));

            return true;
        } catch (\Throwable $exception) {
            Log::error('No se pudo enviar el correo de recepcion del paquete EMS.', [
                'paquete_id' => $paquete->id,
                'codigo' => $paquete->codigo,
                'correo_electronico' => $correo,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    protected function sendPaquetesSalidaRegionalEmails(
        Collection $paquetes,
        string $destino,
        string $transporte,
        string $manifiesto,
        $fechaSalida
    ): array {
        $resultado = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        foreach ($paquetes as $paquete) {
            $correo = trim((string) (
                $paquete->correo_electronico
                ?: $paquete->formulario?->correo_electronico
            ));

            if ($correo === '') {
                $resultado['skipped']++;
                continue;
            }

            try {
                Mail::to($correo)->send(new PaqueteEmsSalidaRegionalMail(
                    $paquete,
                    strtoupper(trim($destino)),
                    strtoupper(trim($transporte)),
                    $manifiesto,
                    $fechaSalida
                ));
                $resultado['sent']++;
            } catch (\Throwable $exception) {
                $resultado['failed']++;
                Log::error('No se pudo enviar el correo de salida regional del paquete EMS.', [
                    'paquete_id' => $paquete->id,
                    'codigo' => $paquete->codigo,
                    'correo_electronico' => $correo,
                    'destino' => $destino,
                    'manifiesto' => $manifiesto,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $resultado;
    }

    protected function sendPaquetesRecibidosDestinoEmails(Collection $paquetes, $fechaRecepcion): array
    {
        $resultado = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        foreach ($paquetes as $paquete) {
            $correo = trim((string) (
                $paquete->correo_electronico
                ?: $paquete->formulario?->correo_electronico
            ));

            if ($correo === '') {
                $resultado['skipped']++;
                continue;
            }

            $destino = strtoupper(trim((string) $paquete->ciudad));

            try {
                Mail::to($correo)->send(new PaqueteEmsRecibidoDestinoMail(
                    $paquete,
                    $destino,
                    $fechaRecepcion
                ));
                $resultado['sent']++;
            } catch (\Throwable $exception) {
                $resultado['failed']++;
                Log::error('No se pudo enviar el correo de recepcion del paquete EMS en destino.', [
                    'paquete_id' => $paquete->id,
                    'codigo' => $paquete->codigo,
                    'correo_electronico' => $correo,
                    'destino' => $destino,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $resultado;
    }

    public function render()
    {
        $contratosAlmacen = null;
        $almacenRows = null;
        $emsInvoiceStatuses = [];
        $selectedPreviewRows = collect();
        $cn38DispatchSummaryRows = collect();
        $paquetesIntAdmision = collect();
        $origenesTransito = [];
        $destinosTransito = [];

        if ($this->isCreateEms) {
            $this->servicios = $this->serviciosDisponiblesQuery()->orderBy('nombre_servicio')->get();
            return view('livewire.paquetes-ems', [
                'tarifariosPadre' => $this->puedeConfigurarTarifario ? TarifarioPadre::orderBy('nombre')->get() : collect(),
                'activeTarifarioVersion' => TarifarioVersion::query()
                    ->with('tarifarioPadre')
                    ->find((int) AppSetting::getValue(self::TARIFARIO_VERSION_SETTING, '0')),
                'tarifarioVersiones' => $this->puedeConfigurarTarifario
                    ? TarifarioVersion::query()->with('tarifarioPadre')->latest('id')->limit(10)->get()
                    : collect(),
                'paquetes' => collect(),
                'almacenRows' => $almacenRows,
                'contratosAlmacen' => $contratosAlmacen,
                'canEmsAssign' => false,
                'canEmsCreate' => $this->userCan($this->modeFeaturePermission('create')),
                'canEmsAdmisionCreate' => $this->userCan($this->modeFeaturePermission('create', 'admision')),
                'canEmsCreateRoute' => $this->canAccessCreateRoute(),
                'canEmsEdit' => false,
                'canEmsDelete' => false,
                'canEmsPrint' => false,
                'canEmsRestore' => false,
                'canEmsDeliver' => false,
                'canEmsRegisterContract' => false,
                'canEmsWeighContract' => false,
                'canEmsWeighTiktoker' => false,
                'canEmsSendVentanilla' => false,
                'canEmsSendRegional' => false,
                'canEmsReprintCn33' => false,
                'canEmsAlmacenAdmisiones' => false,
                'canContratoAlmacenPrint' => false,
                'paquetesIntAdmision' => $paquetesIntAdmision,
                'emsInvoiceStatuses' => $emsInvoiceStatuses,
            ]);
        }

        if ($this->isAlmacenEms || $this->isEnTransitoEms || $this->isTransitoEms || $this->isVentanillaEms || $this->isDevolucionEms) {
            $almacenRows = $this->almacenUnificadoQuery()
                ->simplePaginate($this->normalizePerPage($this->perPagePaquetes));
            $paquetes = $almacenRows;

            if ($this->isAlmacenEms) {
                $selectedPreviewRows = $this->almacenPreviewRows($paquetes->getCollection());
                if ($this->showCn38Generate) {
                    $cn38DispatchSummaryRows = $this->buildCn38DispatchSummaryRows();
                }
            } elseif ($this->canUseSelectedPreview) {
                $selectedPreviewRows = $this->buildSelectedPreviewRows();
            }

            if ($this->isEnTransitoEms) {
                $origenesTransito = $this->transitoFilterOptions('origen');
                $destinosTransito = $this->transitoFilterOptions('destino');
            }
        } else {
            $paquetes = $this->basePaquetesQuery()
                ->simplePaginate($this->normalizePerPage($this->perPagePaquetes));

            if ($this->isAdmision) {
                $emsInvoiceStatuses = app(PaqueteEmsFacturacionService::class)->statuses(
                    $paquetes->getCollection()->map(fn (PaqueteEms $paquete): array => [
                        'id' => $paquete->id,
                        'codigo' => $paquete->codigo,
                        'user_id' => $paquete->user_id,
                        'origen' => $paquete->origen,
                        'tipo_correspondencia' => $paquete->formulario?->tipo_correspondencia ?: $paquete->tipo_correspondencia,
                        'servicio_especial' => $paquete->formulario?->servicio_especial ?: $paquete->servicio_especial,
                        'servicio_nombre' => $paquete->servicio_nombre,
                        'precio' => $paquete->precio,
                        'created_at' => $paquete->created_at,
                    ])->all()
                );

                $paquetesIntAdmision = PaqueteInt::query()
                    ->whereRaw('trim(upper(origen)) = trim(upper(?))', [$this->resolveLoggedUserOrigin()])
                    ->when(trim((string) $this->searchQuery) !== '', function ($query) {
                        $search = trim((string) $this->searchQuery);
                        $query->where(function ($sub) use ($search) {
                            $sub->where('codigo', 'like', '%' . $search . '%')
                                ->orWhere('destino', 'like', '%' . $search . '%')
                                ->orWhere('origen', 'like', '%' . $search . '%');
                        });
                    })
                    ->orderByDesc('created_at')
                    ->limit(15)
                    ->get();
            }
        }

        return view('livewire.paquetes-ems', [
            'paquetes' => $paquetes,
            'almacenRows' => $almacenRows,
            'selectedPreviewRows' => $selectedPreviewRows,
            'cn38DispatchSummaryRows' => $cn38DispatchSummaryRows,
            'contratosAlmacen' => $contratosAlmacen,
            'origenesTransito' => $origenesTransito,
            'destinosTransito' => $destinosTransito,
            'canEmsAssign' => $this->userCan($this->modeFeaturePermission('assign')),
            'canEmsCreate' => $this->userCan($this->modeFeaturePermission('create')),
            'canEmsAdmisionCreate' => $this->userCan($this->modeFeaturePermission('create', 'admision')),
            'canEmsCreateRoute' => $this->canAccessCreateRoute(),
            'canEmsEdit' => $this->userCan($this->modeFeaturePermission('edit')),
            'canEmsDelete' => $this->userCan($this->modeFeaturePermission('delete')),
            'canEmsPrint' => $this->userCan($this->modeFeaturePermission('print')),
            'canEmsRestore' => $this->userCan($this->modeFeaturePermission('restore')),
            'canEmsDeliver' => $this->userCan($this->modeFeaturePermission('deliver')),
            'canEmsRegisterContract' => $this->userCan(self::ALMACEN_EMS_REGISTER_CONTRACT_PERMISSION),
            'canEmsWeighContract' => $this->userCan(self::ALMACEN_EMS_WEIGH_CONTRACT_PERMISSION),
            'canEmsWeighTiktoker' => $this->userCan(self::ALMACEN_EMS_WEIGH_TIKTOKER_PERMISSION),
            'canEmsSendVentanilla' => $this->userCan(self::ALMACEN_EMS_SEND_VENTANILLA_PERMISSION),
            'canEmsSendRegional' => $this->userCan(self::ALMACEN_EMS_SEND_REGIONAL_PERMISSION),
            'canEmsReprintCn33' => $this->userCan($this->cn33ReprintPermission()),
            'canEmsAlmacenAdmisiones' => $this->userCan(self::ALMACEN_ADMISIONES_ROUTE_PERMISSION),
            'canContratoAlmacenPrint' => $this->userCan('feature.paquetes-contrato.almacen.print'),
            'paquetesIntAdmision' => $paquetesIntAdmision,
            'emsInvoiceStatuses' => $emsInvoiceStatuses,
        ]);
    }

    public function restoreAlmacenSelection(): void
    {
        if (!$this->isAlmacenEms) {
            return;
        }

        // Reuse the warehouse's status and regional scope, including records on other pages.
        $query = $this->almacenUnificadoQuery()->reorder();
        $query->where(function ($selection) {
            $selection->whereRaw('1 = 0');
            foreach (self::PREVIEW_SELECTIONS as $type => $property) {
                if ($this->{$property}) {
                    $selection->orWhere(fn ($group) => $group->where('record_type', $type)
                        ->whereIntegerInRaw('record_id', $this->{$property}));
                }
            }
        });
        $available = $query->get(['record_type', 'record_id'])->groupBy('record_type');
        foreach (self::PREVIEW_SELECTIONS as $type => $property) {
            $validIds = $available->get($type, collect())->pluck('record_id')->all();
            $this->{$property} = array_values(array_intersect($this->{$property}, $validIds));
        }
    }

    private function almacenPreviewRows(Collection $page): Collection
    {
        $visible = $page->map(fn ($row) => (object) [
            'tipo' => $row->record_type,
            'record_id' => $row->record_id,
            'codigo' => $row->codigo,
            'destinatario' => $row->destinatario,
            'origen' => $row->origen,
            'destino' => $row->destino,
            'direccion_r' => $row->direccion_r,
            'direccion_d' => $row->direccion_d,
            'peso' => $row->peso,
        ]);

        return $visible->concat($this->buildSelectedPreviewRows($visible));
    }

    protected function buildSelectedPreviewRows(?Collection $visible = null): Collection
    {
        $visibleByType = $visible?->groupBy('tipo') ?? collect();
        $ids = [];
        foreach (self::PREVIEW_SELECTIONS as $type => $property) {
            $ids[$type] = array_diff($this->{$property}, $visibleByType->get($type, collect())->pluck('record_id')->all());
        }

        ['EMS' => $idsEms, 'INT' => $idsInt, 'CONTRATO' => $idsContratos, 'SOLICITUD' => $idsSolicitudes] = $ids;

        $idsPostalShopper = $ids['POSTAL_SHOPPER'] ?? [];

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            return collect();
        }

        $preview = collect();

        if (!empty($idsEms)) {
            $emsRows = DB::table('paquetes_ems as p')
                ->leftJoin('paquetes_ems_formulario as f', 'f.paquete_ems_id', '=', 'p.id')
                ->whereIn('p.id', $idsEms)
                ->selectRaw("'EMS' as tipo")
                ->selectRaw('p.id as record_id')
                ->selectRaw("coalesce(nullif(trim(f.codigo), ''), p.codigo) as codigo")
                ->selectRaw("coalesce(f.nombre_destinatario, p.nombre_destinatario, '-') as destinatario")
                ->selectRaw("coalesce(p.origen, '-') as origen")
                ->selectRaw("coalesce(f.ciudad, p.ciudad, '-') as destino")
                ->selectRaw("'-' as direccion_r")
                ->selectRaw("coalesce(f.direccion, p.direccion, '-') as direccion_d")
                ->selectRaw('coalesce(f.peso, p.peso, 0) as peso')
                ->get();

            $preview = $preview->concat($emsRows);
        }

        if (!empty($idsInt)) {
            $intRows = DB::table('paquetes_int')
                ->whereIn('id', $idsInt)
                ->selectRaw("'INT' as tipo")
                ->selectRaw('id as record_id')
                ->selectRaw("coalesce(codigo, 'SIN CODIGO') as codigo")
                ->selectRaw("'-' as destinatario")
                ->selectRaw("coalesce(origen, '-') as origen")
                ->selectRaw("coalesce(destino, '-') as destino")
                ->selectRaw("'-' as direccion_r")
                ->selectRaw("'-' as direccion_d")
                ->selectRaw('coalesce(peso, 0) as peso')
                ->get();

            $preview = $preview->concat($intRows);
        }

        if (!empty($idsContratos)) {
            $contratoRows = DB::table('paquetes_contrato')
                ->whereIn('id', $idsContratos)
                ->selectRaw("'CONTRATO' as tipo")
                ->selectRaw('id as record_id')
                ->selectRaw('codigo')
                ->selectRaw("coalesce(nombre_d, '-') as destinatario")
                ->selectRaw("coalesce(origen, '-') as origen")
                ->selectRaw("coalesce(destino, '-') as destino")
                ->selectRaw("coalesce(direccion_r, '-') as direccion_r")
                ->selectRaw("coalesce(direccion_d, '-') as direccion_d")
                ->selectRaw('coalesce(peso, 0) as peso')
                ->get();

            $preview = $preview->concat($contratoRows);
        }

        if (!empty($idsSolicitudes)) {
            $solicitudRows = DB::table('solicitud_clientes')
                ->whereIn('id', $idsSolicitudes)
                ->selectRaw("'SOLICITUD' as tipo")
                ->selectRaw('id as record_id')
                ->selectRaw("coalesce(nullif(trim(codigo_solicitud), ''), nullif(trim(barcode), ''), 'SIN CODIGO') as codigo")
                ->selectRaw("coalesce(nombre_destinatario, '-') as destinatario")
                ->selectRaw("coalesce(origen, '-') as origen")
                ->selectRaw("coalesce(ciudad, '-') as destino")
                ->selectRaw("coalesce(direccion_recojo, '-') as direccion_r")
                ->selectRaw("coalesce(direccion, '-') as direccion_d")
                ->selectRaw('coalesce(peso, 0) as peso')
                ->get();

            $preview = $preview->concat($solicitudRows);
        }

        if (!empty($idsPostalShopper)) {
            $postalShopperRows = DB::table('paquetes_int_postalshepper')
                ->whereIn('id', $idsPostalShopper)
                ->selectRaw("'POSTAL_SHOPPER' as tipo")
                ->selectRaw('id as record_id')
                ->selectRaw('codigo')
                ->selectRaw("'-' as destinatario")
                ->selectRaw("coalesce(origen, '-') as origen")
                ->selectRaw("coalesce(destino_original, destino, '-') as destino")
                ->selectRaw("coalesce(direccion_de_origen, '-') as direccion_r")
                ->selectRaw("coalesce(direccion_destinatario, '-') as direccion_d")
                ->selectRaw('coalesce(peso, 0) as peso')
                ->get();

            $preview = $preview->concat($postalShopperRows);
        }

        return $preview
            ->sortBy(fn ($row) => sprintf('%s-%s', (string) ($row->tipo ?? ''), (string) ($row->codigo ?? '')))
            ->values();
    }

    protected function buildCn38DispatchSummaryRows(): Collection
    {
        $idsEms = collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = collect($this->selectedPaquetesInt)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = collect($this->selectedPostalShopper)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($idsEms) && empty($idsInt) && empty($idsContratos) && empty($idsSolicitudes) && empty($idsPostalShopper)) {
            return collect();
        }

        $rows = collect();

        if (!empty($idsEms)) {
            $rows = $rows->concat(
                DB::table('paquetes_ems')
                    ->whereIn('id', $idsEms)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->get()
            );
        }

        if (!empty($idsInt)) {
            $rows = $rows->concat(
                DB::table('paquetes_int')
                    ->whereIn('id', $idsInt)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->get()
            );
        }

        if (!empty($idsContratos)) {
            $rows = $rows->concat(
                DB::table('paquetes_contrato')
                    ->whereIn('id', $idsContratos)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->get()
            );
        }

        if (!empty($idsSolicitudes)) {
            $rows = $rows->concat(
                DB::table('solicitud_clientes')
                    ->whereIn('id', $idsSolicitudes)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->get()
            );
        }

        if (!empty($idsPostalShopper)) {
            $rows = $rows->concat(
                DB::table('paquetes_int_postalshepper')
                    ->whereIn('id', $idsPostalShopper)
                    ->selectRaw("'POSTAL_SHOPPER' as tipo")
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->get()
            );
        }

        return $rows
            ->groupBy(fn ($row) => strtoupper(trim((string) ($row->despacho ?? 'SIN CN-33'))))
            ->map(function ($group, $despacho) {
                $postalShopperCount = $group
                    ->filter(fn ($item) => strtoupper(trim((string) ($item->tipo ?? ''))) === 'POSTAL_SHOPPER')
                    ->count();

                return (object) [
                    'despacho' => $despacho,
                    'registros' => $group->count(),
                    'peso_total' => (float) $group->sum(fn ($item) => (float) ($item->peso ?? 0)),
                    'postal_shopper' => $postalShopperCount,
                ];
            })
            ->sortBy('despacho')
            ->values();
    }

    protected function resolveCn38SelectionIds(string $despacho): array
    {
        $codigoNormalizado = strtoupper(trim($despacho));

        $idsEms = PaqueteEms::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsInt = PaqueteInt::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsContratos = RecojoContrato::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsSolicitudes = SolicitudCliente::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $idsPostalShopper = PaqueteIntPostalShepper::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return [$idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper];
    }

    protected function buildCn38Rows(string $despacho): Collection
    {
        $codigoNormalizado = strtoupper(trim($despacho));

        $emsRows = PaqueteEms::query()
            ->with(['user:id,empresa_id', 'user.empresa:id,nombre'])
            ->whereRaw('trim(upper(COALESCE(paquetes_ems.cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->orderBy('paquetes_ems.id')
            ->get($this->paqueteEmsColumns([
                'id',
                'codigo',
                'cod_especial',
                'origen',
                'ciudad',
                'cantidad',
                'peso',
                'nombre_remitente',
                'observacion',
                'updated_at',
                'user_id',
            ]))
            ->map(function ($row) {
                return (object) [
                    'tipo' => 'EMS',
                    'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                    'origen' => (string) ($row->origen ?? '-'),
                    'destino' => (string) ($row->ciudad ?? '-'),
                    'cantidad' => (int) ($row->cantidad ?? 1),
                    'peso' => (float) ($row->peso ?? 0),
                    'remitente' => $this->composeCn33Remitente(
                        $row->nombre_remitente,
                        optional(optional($row->user)->empresa)->nombre
                    ),
                    'observacion' => (string) ($row->observacion ?? ''),
                    'updated_at' => $row->updated_at ?? null,
                ];
            });

        $intRows = PaqueteInt::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'origen',
                'destino',
                'peso',
                'updated_at',
            ])
            ->map(function ($row) {
                return (object) [
                    'tipo' => 'INT',
                    'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                    'origen' => (string) ($row->origen ?? '-'),
                    'destino' => (string) ($row->destino ?? '-'),
                    'cantidad' => 1,
                    'peso' => (float) ($row->peso ?? 0),
                    'remitente' => 'PAQUETE INT',
                    'observacion' => 'INT',
                    'updated_at' => $row->updated_at ?? null,
                ];
            });

        $contratoRows = RecojoContrato::query()
            ->with(['empresa:id,nombre'])
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'origen',
                'destino',
                'peso',
                'nombre_r',
                'observacion',
                'updated_at',
                'empresa_id',
            ])
            ->map(function ($row) {
                return (object) [
                    'tipo' => 'CONTRATO',
                    'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                    'origen' => (string) ($row->origen ?? '-'),
                    'destino' => (string) ($row->destino ?? '-'),
                    'cantidad' => 1,
                    'peso' => (float) ($row->peso ?? 0),
                    'remitente' => $this->composeCn33Remitente(
                        $row->nombre_r,
                        optional($row->empresa)->nombre
                    ),
                    'observacion' => (string) ($row->observacion ?? ''),
                    'updated_at' => $row->updated_at ?? null,
                ];
            });

        $solicitudRows = SolicitudCliente::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->orderBy('id')
            ->get([
                'id',
                'codigo_solicitud',
                'barcode',
                'origen',
                'ciudad',
                'cantidad',
                'peso',
                'nombre_remitente',
                'observacion',
                'updated_at',
            ])
            ->map(function ($row) {
                return (object) [
                    'tipo' => 'SOLICITUD',
                    'codigo' => (string) ($row->codigo_solicitud ?: ($row->barcode ?: 'SIN CODIGO')),
                    'origen' => (string) ($row->origen ?? '-'),
                    'destino' => (string) ($row->ciudad ?? '-'),
                    'cantidad' => (int) ($row->cantidad ?? 1),
                    'peso' => (float) ($row->peso ?? 0),
                    'remitente' => (string) ($row->nombre_remitente ?? 'SIN REMITENTE'),
                    'observacion' => (string) ($row->observacion ?? ''),
                    'updated_at' => $row->updated_at ?? null,
                ];
            });

        $postalShopperRows = PaqueteIntPostalShepper::query()
            ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = trim(upper(?))', [$codigoNormalizado])
            ->orderBy('id')
            ->get([
                'id',
                'codigo',
                'origen',
                'destino',
                'destino_original',
                'cantidad',
                'peso',
                'observacion',
                'updated_at',
            ])
            ->map(function ($row) {
                return (object) [
                    'tipo' => 'POSTAL SHOPPER',
                    'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                    'origen' => (string) ($row->origen ?? '-'),
                    'destino' => (string) ($row->destino_original ?: ($row->destino ?? '-')),
                    'cantidad' => (int) ($row->cantidad ?? 1),
                    'peso' => (float) ($row->peso ?? 0),
                    'remitente' => 'POSTAL SHOPPER',
                    'observacion' => $this->postalShopperObservationForReport($row),
                    'updated_at' => $row->updated_at ?? null,
                ];
            });

        return $emsRows
            ->concat($intRows)
            ->concat($contratoRows)
            ->concat($solicitudRows)
            ->concat($postalShopperRows)
            ->values()
            ->map(function ($row, $index) {
                $row->correlativo = $index + 1;
                return $row;
            });
    }

    protected function buildCn38RowsFromSelectedIds(array $idsEms, array $idsInt, array $idsContratos, array $idsSolicitudes, array $idsPostalShopper = []): Collection
    {
        $rows = collect();

        if (!empty($idsEms)) {
            $rows = $rows->concat(
                PaqueteEms::query()
                    ->with(['user:id,empresa_id', 'user.empresa:id,nombre'])
                    ->whereIn('id', $idsEms)
                    ->orderBy('id')
                    ->get($this->paqueteEmsColumns([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'ciudad',
                        'cantidad',
                        'peso',
                        'nombre_remitente',
                        'observacion',
                        'updated_at',
                        'user_id',
                    ]))
                    ->map(function ($row) {
                        return (object) [
                            'tipo' => 'EMS',
                            'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                            'origen' => (string) ($row->origen ?? '-'),
                            'destino' => (string) ($row->ciudad ?? '-'),
                            'cantidad' => (int) ($row->cantidad ?? 1),
                            'peso' => (float) ($row->peso ?? 0),
                            'remitente' => $this->composeCn33Remitente(
                                $row->nombre_remitente,
                                optional(optional($row->user)->empresa)->nombre
                            ),
                            'observacion' => (string) ($row->observacion ?? ''),
                            'updated_at' => $row->updated_at ?? null,
                            'despacho' => (string) ($row->cod_especial ?? ''),
                        ];
                    })
            );
        }

        if (!empty($idsInt)) {
            $rows = $rows->concat(
                PaqueteInt::query()
                    ->whereIn('id', $idsInt)
                    ->orderBy('id')
                    ->get([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'destino',
                        'peso',
                        'updated_at',
                    ])
                    ->map(function ($row) {
                        return (object) [
                            'tipo' => 'INT',
                            'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                            'origen' => (string) ($row->origen ?? '-'),
                            'destino' => (string) ($row->destino ?? '-'),
                            'cantidad' => 1,
                            'peso' => (float) ($row->peso ?? 0),
                            'remitente' => 'PAQUETE INT',
                            'observacion' => 'INT',
                            'updated_at' => $row->updated_at ?? null,
                            'despacho' => (string) ($row->cod_especial ?? ''),
                        ];
                    })
            );
        }

        if (!empty($idsContratos)) {
            $rows = $rows->concat(
                RecojoContrato::query()
                    ->with(['empresa:id,nombre'])
                    ->whereIn('id', $idsContratos)
                    ->orderBy('id')
                    ->get([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'destino',
                        'peso',
                        'nombre_r',
                        'observacion',
                        'updated_at',
                        'empresa_id',
                    ])
                    ->map(function ($row) {
                        return (object) [
                            'tipo' => 'CONTRATO',
                            'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                            'origen' => (string) ($row->origen ?? '-'),
                            'destino' => (string) ($row->destino ?? '-'),
                            'cantidad' => 1,
                            'peso' => (float) ($row->peso ?? 0),
                            'remitente' => $this->composeCn33Remitente(
                                $row->nombre_r,
                                optional($row->empresa)->nombre
                            ),
                            'observacion' => (string) ($row->observacion ?? ''),
                            'updated_at' => $row->updated_at ?? null,
                            'despacho' => (string) ($row->cod_especial ?? ''),
                        ];
                    })
            );
        }

        if (!empty($idsSolicitudes)) {
            $rows = $rows->concat(
                SolicitudCliente::query()
                    ->whereIn('id', $idsSolicitudes)
                    ->orderBy('id')
                    ->get([
                        'id',
                        'codigo_solicitud',
                        'barcode',
                        'cod_especial',
                        'origen',
                        'ciudad',
                        'cantidad',
                        'peso',
                        'nombre_remitente',
                        'observacion',
                        'updated_at',
                    ])
                    ->map(function ($row) {
                        return (object) [
                            'tipo' => 'SOLICITUD',
                            'codigo' => (string) ($row->codigo_solicitud ?: ($row->barcode ?: 'SIN CODIGO')),
                            'origen' => (string) ($row->origen ?? '-'),
                            'destino' => (string) ($row->ciudad ?? '-'),
                            'cantidad' => (int) ($row->cantidad ?? 1),
                            'peso' => (float) ($row->peso ?? 0),
                            'remitente' => (string) ($row->nombre_remitente ?? 'SIN REMITENTE'),
                            'observacion' => (string) ($row->observacion ?? ''),
                            'updated_at' => $row->updated_at ?? null,
                            'despacho' => (string) ($row->cod_especial ?? ''),
                        ];
                    })
            );
        }

        if (!empty($idsPostalShopper)) {
            $rows = $rows->concat(
                PaqueteIntPostalShepper::query()
                    ->whereIn('id', $idsPostalShopper)
                    ->orderBy('id')
                    ->get([
                        'id',
                        'codigo',
                        'cod_especial',
                        'origen',
                        'destino',
                        'destino_original',
                        'cantidad',
                        'peso',
                        'observacion',
                        'updated_at',
                    ])
                    ->map(function ($row) {
                        return (object) [
                            'tipo' => 'POSTAL SHOPPER',
                            'codigo' => (string) ($row->codigo ?? 'SIN CODIGO'),
                            'origen' => (string) ($row->origen ?? '-'),
                            'destino' => (string) ($row->destino_original ?: ($row->destino ?? '-')),
                            'cantidad' => (int) ($row->cantidad ?? 1),
                            'peso' => (float) ($row->peso ?? 0),
                            'remitente' => 'POSTAL SHOPPER',
                            'observacion' => $this->postalShopperObservationForReport($row),
                            'updated_at' => $row->updated_at ?? null,
                            'despacho' => (string) ($row->cod_especial ?? ''),
                        ];
                    })
            );
        }

        return $rows
            ->values()
            ->map(function ($row, $index) {
                $row->correlativo = $index + 1;
                return $row;
            });
    }

    protected function buildCn38PdfDispatchRows(array $idsEms, array $idsInt, array $idsContratos, array $idsSolicitudes, array $idsPostalShopper = []): Collection
    {
        $rows = collect();

        if (!empty($idsEms)) {
            $rows = $rows->concat(
                DB::table('paquetes_ems')
                    ->whereIn('id', $idsEms)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw("coalesce(origen, '-') as origen")
                    ->selectRaw("coalesce(ciudad, '-') as destino")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->selectRaw('updated_at')
                    ->get()
            );
        }

        if (!empty($idsInt)) {
            $rows = $rows->concat(
                DB::table('paquetes_int')
                    ->whereIn('id', $idsInt)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw("coalesce(origen, '-') as origen")
                    ->selectRaw("coalesce(destino, '-') as destino")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->selectRaw('updated_at')
                    ->get()
            );
        }

        if (!empty($idsContratos)) {
            $rows = $rows->concat(
                DB::table('paquetes_contrato')
                    ->whereIn('id', $idsContratos)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw("coalesce(origen, '-') as origen")
                    ->selectRaw("coalesce(destino, '-') as destino")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->selectRaw('updated_at')
                    ->get()
            );
        }

        if (!empty($idsSolicitudes)) {
            $rows = $rows->concat(
                DB::table('solicitud_clientes')
                    ->whereIn('id', $idsSolicitudes)
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw("coalesce(origen, '-') as origen")
                    ->selectRaw("coalesce(ciudad, '-') as destino")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->selectRaw('updated_at')
                    ->get()
            );
        }

        if (!empty($idsPostalShopper)) {
            $rows = $rows->concat(
                DB::table('paquetes_int_postalshepper')
                    ->whereIn('id', $idsPostalShopper)
                    ->selectRaw("'POSTAL_SHOPPER' as tipo")
                    ->selectRaw("coalesce(nullif(trim(cod_especial), ''), 'SIN CN-33') as despacho")
                    ->selectRaw("coalesce(origen, '-') as origen")
                    ->selectRaw("coalesce(destino, '-') as destino")
                    ->selectRaw('coalesce(peso, 0) as peso')
                    ->selectRaw('updated_at')
                    ->get()
            );
        }

        return $rows
            ->groupBy(fn ($row) => strtoupper(trim((string) ($row->despacho ?? 'SIN CN-33'))))
            ->map(function ($group, $despacho) {
                $first = $group->first();
                $postalShopperCount = $group
                    ->filter(fn ($item) => strtoupper(trim((string) ($item->tipo ?? ''))) === 'POSTAL_SHOPPER')
                    ->count();

                return (object) [
                    'despacho' => $despacho,
                    'origen' => (string) ($first->origen ?? '-'),
                    'destino' => (string) ($first->destino ?? '-'),
                    'peso_total' => (float) $group->sum(fn ($item) => (float) ($item->peso ?? 0)),
                    'registros' => (int) $group->count(),
                    'postal_shopper_count' => $postalShopperCount,
                    'observaciones' => $postalShopperCount > 0
                        ? 'POSTAL SHOPPER: ' . $postalShopperCount . ' paquete(s)'
                        : '',
                    'updated_at' => $group->pluck('updated_at')->filter()->sortDesc()->first(),
                ];
            })
            ->sortBy('despacho')
            ->values();
    }

    protected function buildCn38BagRows(Collection $rows, string $despacho): ?Collection
    {
        $count = max(1, (int) $this->cn38BagCount);
        $weights = collect($this->cn38BagWeights)
            ->take($count)
            ->map(fn ($weight) => $this->normalizeCn38BagWeight($weight))
            ->values();

        if ($weights->count() !== $count || $weights->contains(fn ($weight) => $weight === '')) {
            return null;
        }

        $baseRow = $rows->first();
        $updatedAt = $rows->pluck('updated_at')->filter()->sortDesc()->first();

        return $weights->map(function ($weight, $index) use ($baseRow, $despacho, $count, $updatedAt) {
            $bagNumber = str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);

            return (object) [
                'despacho' => $despacho,
                'despacho_etiqueta' => strtoupper(trim($despacho)) . '/' . $bagNumber . ($index === ($count - 1) ? '/F' : ''),
                'origen' => (string) ($baseRow->origen ?? '-'),
                'destino' => (string) ($baseRow->destino ?? '-'),
                'peso_total' => (float) $weight,
                'registros' => 1,
                'postal_shopper_count' => (int) ($baseRow->postal_shopper_count ?? 0),
                'observaciones' => (string) ($baseRow->observaciones ?? ''),
                'updated_at' => $updatedAt,
            ];
        })->values();
    }

    protected function resolveCn38DisplayDespacho(Collection $rows): string
    {
        $despachos = $rows
            ->pluck('despacho')
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter()
            ->unique()
            ->values();

        if ($despachos->count() === 1) {
            return (string) $despachos->first();
        }

        if ($despachos->count() > 1) {
            return 'MULTIPLE';
        }

        return 'SELECCION';
    }

    protected function syncCn38BagWeights(int $count): void
    {
        $current = collect($this->cn38BagWeights)
            ->map(fn ($weight) => $this->normalizeCn38BagWeight($weight))
            ->values();

        $this->cn38BagWeights = collect(range(0, $count - 1))
            ->map(fn ($index) => (string) ($current->get($index, '')))
            ->all();
    }

    protected function normalizeCn38BagWeight($value): string
    {
        $normalized = str_replace(',', '.', trim((string) $value));

        if ($normalized === '') {
            return '';
        }

        return is_numeric($normalized) ? $normalized : '';
    }

    protected function resetCn38BagConfig(): void
    {
        $this->cn38TransportMode = 'TERRESTRE';
        $this->cn38BagCount = 1;
        $this->cn38BagWeights = [''];
    }

    private function modeFeaturePermission(string $action, ?string $mode = null): string
    {
        $modeKey = $mode ?? $this->mode;
        $routePermission = self::MODE_ROUTE_PERMISSIONS[$modeKey] ?? self::MODE_ROUTE_PERMISSIONS['admision'];

        return 'feature.'.$routePermission.'.'.$action;
    }

    private function cn33ReprintPermission(): string
    {
        return $this->isEnTransitoEms
            ? self::EN_TRANSITO_EMS_REPRINT_CN33_PERMISSION
            : self::ALMACEN_EMS_REPRINT_CN33_PERMISSION;
    }

    private function userCan(string $permission): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->can($permission);
    }

    private function authorizePermission(string $permission): void
    {
        if (! $this->userCan($permission)) {
            abort(403, 'No tienes permiso para realizar esta accion.');
        }
    }

    private function canAccessCreateRoute(): bool
    {
        return $this->userCan('feature.paquetes-ems.index.create')
            || $this->userCan('feature.paquetes-ems.almacen.create')
            || $this->userCan('paquetes-ems.create');
    }

    private function canUseFacturacionShortcut(?object $user = null): bool
    {
        $user ??= auth()->user();

        return (bool) ($user && method_exists($user, 'can') && $user->can('feature.dashboard.facturacion'));
    }

    private function authorizeCreateRouteAccess(): void
    {
        if (! $this->canAccessCreateRoute()) {
            abort(403, 'No tienes permiso para abrir Crear Admision.');
        }
    }

    protected function loadDestinos(): void
    {
        $this->destinos = Destino::query()
            ->get()
            ->sortBy('nombre_ems')
            ->values();
    }

    protected function normalizeDestinoNombre(string $nombre): string
    {
        $nombreTrim = trim($nombre);
        $nombreUpper = strtoupper($nombreTrim);
        $nombreComparable = str_replace(
            ['Á', 'É', 'Í', 'Ó', 'Ú'],
            ['A', 'E', 'I', 'O', 'U'],
            $nombreUpper
        );

        if ($nombreComparable === 'PANDO' || str_contains($nombreComparable, 'PANDO')) {
            return 'COBIJA';
        }

        if ($nombreComparable === 'BENI' || str_contains($nombreComparable, 'BENI')) {
            return 'TRINIDAD';
        }

        if ($nombreComparable === 'CHUQUISACA' || str_contains($nombreComparable, 'CHUQUISACA')) {
            return 'SUCRE';
        }

        return $nombreTrim;
    }

    protected function searchMeta(string $value): array
    {
        $trimmed = trim($value);
        $upper = strtoupper($trimmed);
        $compact = preg_replace('/\s+/', '', $upper) ?? '';
        $isIdentifier = $compact !== ''
            && strlen($compact) >= 4
            && preg_match('/^[A-Z0-9-]+$/', $compact) === 1
            && !str_contains($trimmed, ' ');

        return [
            'trimmed' => $trimmed,
            'upper' => $upper,
            'compact' => $compact,
            'is_identifier' => $isIdentifier,
            'prefix_like' => $trimmed . '%',
        ];
    }

    protected function isExactCn33Search(array $searchMeta): bool
    {
        return (bool) ($searchMeta['is_identifier'] ?? false)
            && preg_match('/^[A-Z]{3}\d+$/', (string) ($searchMeta['upper'] ?? '')) === 1;
    }

    protected function almacenUnificadoQuery()
    {
        $q = trim((string) $this->searchQuery);
        $searchMeta = $this->searchMeta($q);
        $isEnTransitoCn33Search = $this->isEnTransitoEms && $this->isExactCn33Search($searchMeta);
        $userCity = trim((string) optional(Auth::user())->ciudad);
        $postalShopperOrigin = strtoupper($userCity !== ''
            ? $userCity
            : trim((string) optional(Auth::user())->name));
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        $estadoRecibidoId = $this->findEstadoId('RECIBIDO');
        $estadoTransitoId = $this->isEnTransitoEms || $this->isTransitoEms
            ? $this->findEstadoId('TRANSITO') : null;
        $estadoRecibirRegionalId = $this->isTransitoEms
            ? ($this->resolveRegionalRecepcionEstado()['id'] ?? null) : null;
        $estadoRecibirRegionalIds = $this->isTransitoEms
            ? $this->resolveRecibirRegionalEstadoIds() : [];
        $estadoVentanillaId = $this->isVentanillaEms || $this->isDevolucionEms
            ? ($this->resolveVentanillaEstado()['id'] ?? null) : null;
        $isModoDevolucion = $this->isDevolucionEms;
        $isModoEnTransito = $this->isEnTransitoEms;
        $isModoRecibirRegional = $this->isTransitoEms;
        $isModoVentanilla = $this->isVentanillaEms;

        $emsQuery = DB::table('paquetes_ems')
            ->leftJoin('paquetes_ems_formulario as formulario', 'formulario.paquete_ems_id', '=', 'paquetes_ems.id')
            ->leftJoin('tarifario', 'tarifario.id', '=', 'paquetes_ems.tarifario_id')
            ->leftJoin('servicio', 'servicio.id', '=', 'tarifario.servicio_id')
            ->leftJoin('destino', 'destino.id', '=', 'tarifario.destino_id')
            ->selectRaw("'EMS' as record_type")
            ->selectRaw('paquetes_ems.id as record_id')
            ->selectRaw("coalesce(nullif(trim(formulario.codigo), ''), paquetes_ems.codigo) as codigo")
            ->selectRaw("coalesce(formulario.tipo_correspondencia, paquetes_ems.tipo_correspondencia, 'EMS') as tipo")
            ->selectRaw("coalesce(formulario.servicio_especial, paquetes_ems.servicio_especial, '-') as servicio_especial")
            ->selectRaw("coalesce(servicio.nombre_servicio, '-') as servicio")
            ->selectRaw("coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad, '-') as destino")
            ->selectRaw("coalesce(formulario.contenido, paquetes_ems.contenido, '-') as contenido")
            ->selectRaw("cast(coalesce(formulario.cantidad, paquetes_ems.cantidad, 1) as varchar) as cantidad")
            ->selectRaw('coalesce(formulario.peso, paquetes_ems.peso, 0) as peso')
            ->selectRaw("coalesce(formulario.nombre_remitente, paquetes_ems.nombre_remitente, '-') as remitente")
            ->selectRaw("coalesce(formulario.nombre_envia, paquetes_ems.nombre_envia, '-') as nombre_envia")
            ->selectRaw("coalesce(formulario.carnet, paquetes_ems.carnet, '-') as carnet")
            ->selectRaw("coalesce(formulario.telefono_remitente, paquetes_ems.telefono_remitente, '-') as telefono_r")
            ->selectRaw("coalesce(formulario.nombre_destinatario, paquetes_ems.nombre_destinatario, '-') as destinatario")
            ->selectRaw("coalesce(formulario.telefono_destinatario, paquetes_ems.telefono_destinatario, '-') as telefono_d")
            ->selectRaw("coalesce(formulario.ciudad, paquetes_ems.ciudad, '-') as ciudad")
            ->selectRaw("coalesce(paquetes_ems.origen, '-') as origen")
            ->selectRaw("'-' as direccion_r")
            ->selectRaw("coalesce(formulario.direccion, paquetes_ems.direccion, '-') as direccion_d")
            ->selectRaw("'-' as empresa")
            ->selectRaw('paquetes_ems.cod_especial as cod_especial')
            ->selectRaw('paquetes_ems.created_at as created_at')
            ->selectRaw('null as fecha_recojo')
            ->selectRaw("coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad, '-') as destino_original");

        $emsQuery->when($isModoEnTransito, function ($query) use ($estadoTransitoId, $isEnTransitoCn33Search) {
            if ($isEnTransitoCn33Search) {
                return;
            }

            if (empty($estadoTransitoId)) {
                $query->whereRaw('1 = 0');
                return;
            }

            $query->where('paquetes_ems.estado_id', (int) $estadoTransitoId);
        }, function ($query) use ($isModoRecibirRegional, $isModoVentanilla, $isModoDevolucion, $estadoRecibirRegionalId, $estadoTransitoId, $estadoVentanillaId, $userCity, $estadoAlmacenId, $estadoRecibidoId) {
            if ($isModoRecibirRegional) {
                if (empty($estadoRecibirRegionalId) && empty($estadoTransitoId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($estadoRecibirRegionalId, $estadoTransitoId, $userCity) {
                    if (!empty($estadoRecibirRegionalId)) {
                        $sub->where('paquetes_ems.estado_id', (int) $estadoRecibirRegionalId);
                    }

                    if (!empty($estadoTransitoId) && $userCity !== '') {
                        $sub->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoTransitoId)
                                ->whereRaw('trim(upper(coalesce(formulario.ciudad, paquetes_ems.ciudad))) = trim(upper(?))', [$userCity]);
                        });
                    }
                });
                return;
            }

            if ($isModoVentanilla) {
                if (empty($estadoVentanillaId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where('paquetes_ems.estado_id', (int) $estadoVentanillaId);
                return;
            }

            if ($isModoDevolucion) {
                if ($userCity === '') {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId) {
                    $sub->where(function ($q2) use ($estadoAlmacenId, $userCity) {
                        if ($estadoAlmacenId) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoRecibidoId, $userCity) {
                        if ($estadoRecibidoId) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoRecibidoId)
                                ->whereRaw(
                                    'trim(upper(coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad))) = trim(upper(?))',
                                    [$userCity]
                                );
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoVentanillaId) {
                        if ($estadoVentanillaId) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoVentanillaId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
                return;
            }

            if (empty($estadoAlmacenId) && empty($estadoRecibidoId)) {
                $query->whereRaw('1 = 0');
                return;
            }

            if ($userCity === '') {
                $query->whereRaw('1 = 0');
                return;
            }

            $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                    $sub->where('paquetes_ems.estado_id', (int) $estadoAlmacenId)
                        ->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                    return;
                }

                if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                    $sub->where('paquetes_ems.estado_id', (int) $estadoRecibidoId)
                        ->whereRaw(
                            'trim(upper(coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad))) = trim(upper(?))',
                            [$userCity]
                        );
                    return;
                }

                $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                    if ($estadoAlmacenId) {
                        $q2->where('paquetes_ems.estado_id', (int) $estadoAlmacenId)
                            ->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                    } else {
                        $q2->whereRaw('1 = 0');
                    }
                })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                    if ($estadoRecibidoId) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoRecibidoId)
                                ->whereRaw(
                                    'trim(upper(coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad))) = trim(upper(?))',
                                    [$userCity]
                                );
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                });
            });
        });

        $emsQuery->when($this->filtroServicioId !== '', function ($query) {
            $query->where('tarifario.servicio_id', (int) $this->filtroServicioId);
        });

        $contratosQuery = DB::table('paquetes_contrato')
            ->leftJoin('empresa as empresa_directa', 'empresa_directa.id', '=', 'paquetes_contrato.empresa_id')
            ->leftJoin('users', 'users.id', '=', 'paquetes_contrato.user_id')
            ->leftJoin('empresa as empresa_usuario', 'empresa_usuario.id', '=', 'users.empresa_id')
            ->selectRaw("'CONTRATO' as record_type")
            ->selectRaw('paquetes_contrato.id as record_id')
            ->selectRaw('paquetes_contrato.codigo as codigo')
            ->selectRaw("'CONTRATO' as tipo")
            ->selectRaw("'-' as servicio_especial")
            ->selectRaw("'CONTRATO' as servicio")
            ->selectRaw("coalesce(paquetes_contrato.destino, '-') as destino")
            ->selectRaw("coalesce(paquetes_contrato.contenido, '-') as contenido")
            ->selectRaw("cast(coalesce(paquetes_contrato.cantidad, '-') as varchar) as cantidad")
            ->selectRaw('coalesce(paquetes_contrato.peso, 0) as peso')
            ->selectRaw("coalesce(paquetes_contrato.nombre_r, '-') as remitente")
            ->selectRaw("'-' as nombre_envia")
            ->selectRaw("'-' as carnet")
            ->selectRaw("coalesce(paquetes_contrato.telefono_r, '-') as telefono_r")
            ->selectRaw("coalesce(paquetes_contrato.nombre_d, '-') as destinatario")
            ->selectRaw("coalesce(paquetes_contrato.telefono_d, '-') as telefono_d")
            ->selectRaw("coalesce(paquetes_contrato.destino, '-') as ciudad")
            ->selectRaw("coalesce(paquetes_contrato.origen, '-') as origen")
            ->selectRaw("coalesce(paquetes_contrato.direccion_r, '-') as direccion_r")
            ->selectRaw("coalesce(paquetes_contrato.direccion_d, '-') as direccion_d")
            ->selectRaw(
                "coalesce(empresa_directa.nombre, empresa_usuario.nombre, '-') ||
                case
                    when coalesce(empresa_directa.sigla, empresa_usuario.sigla, '') <> ''
                    then ' (' || coalesce(empresa_directa.sigla, empresa_usuario.sigla) || ')'
                    else ''
                end as empresa"
            )
            ->selectRaw('paquetes_contrato.cod_especial as cod_especial')
            ->selectRaw('paquetes_contrato.created_at as created_at')
            ->selectRaw('paquetes_contrato.fecha_recojo as fecha_recojo')
            ->selectRaw("coalesce(paquetes_contrato.destino, '-') as destino_original")
            ->when($isModoEnTransito, function ($query) use ($estadoTransitoId, $isEnTransitoCn33Search) {
                if ($isEnTransitoCn33Search) {
                    return;
                }

                if (!empty($estadoTransitoId)) {
                    $query->where('paquetes_contrato.estados_id', (int) $estadoTransitoId);
                    return;
                }

                $query->whereRaw('1 = 0');
            }, function ($query) use ($isModoRecibirRegional, $isModoVentanilla, $isModoDevolucion, $estadoRecibirRegionalId, $estadoTransitoId, $estadoVentanillaId, $estadoAlmacenId, $estadoRecibidoId, $userCity) {
                if ($isModoRecibirRegional) {
                    if (empty($estadoRecibirRegionalId) && empty($estadoTransitoId)) {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($estadoRecibirRegionalId, $estadoTransitoId, $userCity) {
                        if (!empty($estadoRecibirRegionalId)) {
                            $sub->where('paquetes_contrato.estados_id', (int) $estadoRecibirRegionalId);
                        }

                        if (!empty($estadoTransitoId) && $userCity !== '') {
                            $sub->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('paquetes_contrato.estados_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(paquetes_contrato.destino)) = trim(upper(?))', [$userCity]);
                            });
                        }
                    });
                    return;
                }

                if ($isModoVentanilla) {
                    if (empty($estadoVentanillaId)) {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where('paquetes_contrato.estados_id', (int) $estadoVentanillaId);
                    return;
                }

                if ($isModoDevolucion) {
                    $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId) {
                        $sub->where(function ($q2) use ($estadoAlmacenId) {
                            if ($estadoAlmacenId) {
                                $q2->where('paquetes_contrato.estados_id', (int) $estadoAlmacenId);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        })->orWhere(function ($q2) use ($estadoRecibidoId) {
                            if ($estadoRecibidoId) {
                                $q2->where('paquetes_contrato.estados_id', (int) $estadoRecibidoId);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        });
                    });
                    return;
                }

                if ($this->almacenEstadoFiltro === 'ALMACEN' && !empty($estadoAlmacenId)) {
                    $query->where('paquetes_contrato.estados_id', (int) $estadoAlmacenId);
                    return;
                }

                if ($this->almacenEstadoFiltro === 'RECIBIDO' && !empty($estadoRecibidoId)) {
                    $query->where('paquetes_contrato.estados_id', (int) $estadoRecibidoId);
                    return;
                }

                $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId) {
                    $sub->where(function ($q2) use ($estadoAlmacenId) {
                        if ($estadoAlmacenId) {
                            $q2->where('paquetes_contrato.estados_id', (int) $estadoAlmacenId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoRecibidoId) {
                        if ($estadoRecibidoId) {
                            $q2->where('paquetes_contrato.estados_id', (int) $estadoRecibidoId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when(!$isModoRecibirRegional && !$isModoVentanilla && !$isModoEnTransito, function ($query) use ($userCity, $isModoEnTransito, $isModoDevolucion, $estadoAlmacenId, $estadoRecibidoId) {
                if ($userCity !== '') {
                    if ($isModoDevolucion) {
                        $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                            $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                                if ($estadoAlmacenId) {
                                    $q2->where('paquetes_contrato.estados_id', (int) $estadoAlmacenId)
                                        ->whereRaw('trim(upper(paquetes_contrato.origen)) = trim(upper(?))', [$userCity]);
                                } else {
                                    $q2->whereRaw('1 = 0');
                                }
                            })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                                if ($estadoRecibidoId) {
                                    $q2->where('paquetes_contrato.estados_id', (int) $estadoRecibidoId)
                                        ->whereRaw('trim(upper(paquetes_contrato.destino)) = trim(upper(?))', [$userCity]);
                                } else {
                                    $q2->whereRaw('1 = 0');
                                }
                            });
                        });
                        return;
                    }

                    $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId) {
                        if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                            $sub->whereRaw('trim(upper(paquetes_contrato.origen)) = trim(upper(?))', [$userCity]);
                            return;
                        }

                        if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                            $sub->whereRaw('trim(upper(paquetes_contrato.destino)) = trim(upper(?))', [$userCity]);
                            return;
                        }

                        $sub->where(function ($q2) use ($userCity, $estadoAlmacenId) {
                            if ($estadoAlmacenId) {
                                $q2->where('paquetes_contrato.estados_id', (int) $estadoAlmacenId)
                                    ->whereRaw('trim(upper(paquetes_contrato.origen)) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        })->orWhere(function ($q2) use ($userCity, $estadoRecibidoId) {
                            if ($estadoRecibidoId) {
                                $q2->where('paquetes_contrato.estados_id', (int) $estadoRecibidoId)
                                    ->whereRaw('trim(upper(paquetes_contrato.destino)) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        });
                    });
                    return;
                }

                $query->whereRaw('1 = 0');
            })
            ->when($this->filtroServicioId !== '', function ($query) {
                $query->whereRaw('1 = 0');
            });

        $solicitudesQuery = DB::table('solicitud_clientes')
            ->leftJoin('servicio_extras', 'servicio_extras.id', '=', 'solicitud_clientes.servicio_extra_id')
            ->leftJoin('destino', 'destino.id', '=', 'solicitud_clientes.destino_id')
            ->selectRaw("'SOLICITUD' as record_type")
            ->selectRaw('solicitud_clientes.id as record_id')
            ->selectRaw("coalesce(nullif(trim(solicitud_clientes.codigo_solicitud), ''), nullif(trim(solicitud_clientes.barcode), ''), 'SIN CODIGO') as codigo")
            ->selectRaw("'SOLICITUD' as tipo")
            ->selectRaw("coalesce(servicio_extras.descripcion, servicio_extras.nombre, '-') as servicio_especial")
            ->selectRaw("'SOLICITUD CLIENTE' as servicio")
            ->selectRaw("coalesce(solicitud_clientes.ciudad, destino.nombre_destino, '-') as destino")
            ->selectRaw("coalesce(solicitud_clientes.contenido, '-') as contenido")
            ->selectRaw("cast(coalesce(solicitud_clientes.cantidad, 1) as varchar) as cantidad")
            ->selectRaw('coalesce(solicitud_clientes.peso, 0) as peso')
            ->selectRaw("coalesce(solicitud_clientes.nombre_remitente, '-') as remitente")
            ->selectRaw("coalesce(solicitud_clientes.nombre_envia, '-') as nombre_envia")
            ->selectRaw("coalesce(solicitud_clientes.carnet, '-') as carnet")
            ->selectRaw("coalesce(solicitud_clientes.telefono_remitente, '-') as telefono_r")
            ->selectRaw("coalesce(solicitud_clientes.nombre_destinatario, '-') as destinatario")
            ->selectRaw("coalesce(solicitud_clientes.telefono_destinatario, '-') as telefono_d")
            ->selectRaw("coalesce(solicitud_clientes.ciudad, destino.nombre_destino, '-') as ciudad")
            ->selectRaw("coalesce(solicitud_clientes.origen, '-') as origen")
            ->selectRaw("coalesce(solicitud_clientes.direccion_recojo, '-') as direccion_r")
            ->selectRaw("coalesce(solicitud_clientes.direccion, '-') as direccion_d")
            ->selectRaw("'CLIENTE' as empresa")
            ->selectRaw('solicitud_clientes.cod_especial as cod_especial')
            ->selectRaw('solicitud_clientes.created_at as created_at')
            ->selectRaw('null as fecha_recojo')
            ->selectRaw("coalesce(solicitud_clientes.ciudad, destino.nombre_destino, '-') as destino_original")
            ->when($isModoEnTransito, function ($query) use ($estadoTransitoId, $isEnTransitoCn33Search) {
                if ($isEnTransitoCn33Search) {
                    return;
                }

                if (empty($estadoTransitoId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where('solicitud_clientes.estado_id', (int) $estadoTransitoId);
            }, function ($query) use ($isModoRecibirRegional, $isModoVentanilla, $isModoDevolucion, $estadoRecibirRegionalId, $estadoTransitoId, $estadoVentanillaId, $estadoAlmacenId, $estadoRecibidoId, $userCity) {
                if ($isModoRecibirRegional) {
                    if (empty($estadoRecibirRegionalId) && empty($estadoTransitoId)) {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($estadoRecibirRegionalId, $estadoTransitoId, $userCity) {
                        if (!empty($estadoRecibirRegionalId)) {
                            $sub->where('solicitud_clientes.estado_id', (int) $estadoRecibirRegionalId);
                        }

                        if (!empty($estadoTransitoId) && $userCity !== '') {
                            $sub->orWhere(function ($q2) use ($estadoTransitoId, $userCity) {
                                $q2->where('solicitud_clientes.estado_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                            });
                        }
                    });
                    return;
                }

                if ($isModoVentanilla) {
                    if (empty($estadoVentanillaId)) {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where('solicitud_clientes.estado_id', (int) $estadoVentanillaId);
                    return;
                }

                if ($isModoDevolucion) {
                    if ($userCity === '') {
                        $query->whereRaw('1 = 0');
                        return;
                    }

                    $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId, $userCity) {
                        $sub->where(function ($q2) use ($estadoAlmacenId, $userCity) {
                            if ($estadoAlmacenId) {
                                $q2->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId)
                                    ->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        })->orWhere(function ($q2) use ($estadoRecibidoId, $userCity) {
                            if ($estadoRecibidoId) {
                                $q2->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId)
                                    ->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        })->orWhere(function ($q2) use ($estadoVentanillaId) {
                            if ($estadoVentanillaId) {
                                $q2->where('solicitud_clientes.estado_id', (int) $estadoVentanillaId);
                            } else {
                                $q2->whereRaw('1 = 0');
                            }
                        });
                    });
                    return;
                }

                if ($userCity === '') {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId, $userCity) {
                    if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                        $sub->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId)
                            ->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                        return;
                    }

                    if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                        $sub->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId)
                            ->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                        return;
                    }

                    $sub->where(function ($q2) use ($estadoAlmacenId, $userCity) {
                        if ($estadoAlmacenId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoRecibidoId, $userCity) {
                        if ($estadoRecibidoId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when($this->filtroServicioId !== '', function ($query) {
                $query->whereRaw('1 = 0');
            });

        $paquetesIntQuery = $this->almacenIntQueryBase()
            ->leftJoin('servicio', 'servicio.id', '=', 'paquetes_int.servicio_id')
            ->selectRaw("'INT' as record_type")
            ->selectRaw('paquetes_int.id as record_id')
            ->selectRaw("coalesce(paquetes_int.codigo, 'SIN CODIGO') as codigo")
            ->selectRaw("'INT' as tipo")
            ->selectRaw("'-' as servicio_especial")
            ->selectRaw("coalesce(servicio.nombre_servicio, 'PAQUETE INTERNACIONAL') as servicio")
            ->selectRaw("coalesce(paquetes_int.destino, '-') as destino")
            ->selectRaw("'PAQUETE INTERNACIONAL' as contenido")
            ->selectRaw("'1' as cantidad")
            ->selectRaw('coalesce(paquetes_int.peso, 0) as peso')
            ->selectRaw("'-' as remitente")
            ->selectRaw("'-' as nombre_envia")
            ->selectRaw("'-' as carnet")
            ->selectRaw("'-' as telefono_r")
            ->selectRaw("'-' as destinatario")
            ->selectRaw("'-' as telefono_d")
            ->selectRaw("coalesce(paquetes_int.destino, '-') as ciudad")
            ->selectRaw("coalesce(paquetes_int.origen, '-') as origen")
            ->selectRaw("'-' as direccion_r")
            ->selectRaw("'-' as direccion_d")
            ->selectRaw("'-' as empresa")
            ->selectRaw('paquetes_int.cod_especial as cod_especial')
            ->selectRaw('paquetes_int.created_at as created_at')
            ->selectRaw('null as fecha_recojo')
            ->selectRaw("coalesce(paquetes_int.destino, '-') as destino_original");

        $postalShopperQuery = DB::table('paquetes_int_postalshepper')
            ->selectRaw("'POSTAL_SHOPPER' as record_type")
            ->selectRaw('paquetes_int_postalshepper.id as record_id')
            ->selectRaw("coalesce(paquetes_int_postalshepper.codigo, 'SIN CODIGO') as codigo")
            ->selectRaw("'POSTAL SHOPPER' as tipo")
            ->selectRaw("'-' as servicio_especial")
            ->selectRaw("'POSTAL SHOPPER' as servicio")
            ->selectRaw("coalesce(paquetes_int_postalshepper.destino, '-') as destino")
            ->selectRaw("'POSTAL SHOPPER' as contenido")
            ->selectRaw("coalesce(cast(paquetes_int_postalshepper.cantidad as varchar), '-') as cantidad")
            ->selectRaw('coalesce(paquetes_int_postalshepper.peso, 0) as peso')
            ->selectRaw("'-' as remitente")
            ->selectRaw("'-' as nombre_envia")
            ->selectRaw("'-' as carnet")
            ->selectRaw("'-' as telefono_r")
            ->selectRaw("'-' as destinatario")
            ->selectRaw("'-' as telefono_d")
            ->selectRaw("coalesce(paquetes_int_postalshepper.provincia, paquetes_int_postalshepper.destino, '-') as ciudad")
            ->selectRaw("coalesce(paquetes_int_postalshepper.origen, '-') as origen")
            ->selectRaw("coalesce(paquetes_int_postalshepper.direccion_de_origen, '-') as direccion_r")
            ->selectRaw("coalesce(paquetes_int_postalshepper.direccion_destinatario, '-') as direccion_d")
            ->selectRaw("'-' as empresa")
            ->selectRaw('paquetes_int_postalshepper.cod_especial as cod_especial')
            ->selectRaw('paquetes_int_postalshepper.created_at as created_at')
            ->selectRaw('null as fecha_recojo')
            ->selectRaw("coalesce(paquetes_int_postalshepper.destino_original, paquetes_int_postalshepper.destino, '-') as destino_original")
            ->when($this->isAlmacenEms, function ($query) use ($userCity, $postalShopperOrigin, $estadoAlmacenId, $estadoRecibidoId) {
                $includeAlmacen = $this->almacenEstadoFiltro !== 'RECIBIDO' && !empty($estadoAlmacenId) && $postalShopperOrigin !== '';
                $includeRecibido = $this->almacenEstadoFiltro !== 'ALMACEN' && !empty($estadoRecibidoId) && $userCity !== '';
                if (!$includeAlmacen && !$includeRecibido) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($userCity, $postalShopperOrigin, $estadoAlmacenId, $estadoRecibidoId, $includeAlmacen, $includeRecibido) {
                    if ($includeAlmacen) {
                        $sub->where(function ($warehouse) use ($postalShopperOrigin, $estadoAlmacenId) {
                            $warehouse->where('paquetes_int_postalshepper.estados_id', (int) $estadoAlmacenId)
                                ->whereRaw('trim(upper(paquetes_int_postalshepper.origen)) = trim(upper(?))', [$postalShopperOrigin]);
                        });
                    }
                    if ($includeRecibido) {
                        $method = $includeAlmacen ? 'orWhere' : 'where';
                        $sub->{$method}(function ($warehouse) use ($userCity, $estadoRecibidoId) {
                            $warehouse->where('paquetes_int_postalshepper.estados_id', (int) $estadoRecibidoId)
                                ->whereRaw('trim(upper(paquetes_int_postalshepper.destino)) = trim(upper(?))', [$userCity]);
                        });
                    }
                });
            })
            ->when($this->isTransitoEms, function ($query) use ($estadoRecibirRegionalIds, $estadoTransitoId, $userCity) {
                if (empty($estadoRecibirRegionalIds)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->whereIn('paquetes_int_postalshepper.estados_id', $estadoRecibirRegionalIds);
                if (!empty($estadoTransitoId)) {
                    $query->where(function ($sub) use ($estadoTransitoId, $userCity) {
                        $sub->where('paquetes_int_postalshepper.estados_id', '<>', (int) $estadoTransitoId);
                        if ($userCity !== '') {
                            $sub->orWhere(function ($regional) use ($estadoTransitoId, $userCity) {
                                $regional->where('paquetes_int_postalshepper.estados_id', (int) $estadoTransitoId)
                                    ->whereRaw('trim(upper(paquetes_int_postalshepper.destino)) = trim(upper(?))', [$userCity]);
                            });
                        }
                    });
                }
            })
            ->when($this->isEnTransitoEms, function ($query) use ($estadoTransitoId) {
                if (empty($estadoTransitoId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }
                $query->where('paquetes_int_postalshepper.estados_id', (int) $estadoTransitoId);
            })
            ->when(!$this->isAlmacenEms && !$this->isTransitoEms && !$this->isEnTransitoEms, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($this->filtroServicioId !== '', function ($query) {
                $query->whereRaw('1 = 0');
            });

        $union = $emsQuery
            ->unionAll($contratosQuery)
            ->unionAll($solicitudesQuery)
            ->unionAll($paquetesIntQuery)
            ->unionAll($postalShopperQuery);

        $query = DB::query()
            ->fromSub($union, 'almacen_mix')
            ->when($this->isEnTransitoEms && $this->filtroOrigenTransito !== '', function ($query) {
                $query->whereRaw('trim(upper(origen)) = trim(upper(?))', [$this->filtroOrigenTransito]);
            })
            ->when($this->isEnTransitoEms && $this->filtroDestinoTransito !== '', function ($query) {
                $query->whereIn(DB::raw('trim(upper(destino))'), $this->transitoDestinoAliases($this->filtroDestinoTransito));
            })
            ->when($q !== '', function ($query) use ($q, $searchMeta, $isEnTransitoCn33Search) {
                $query->where(function ($sub) use ($q, $searchMeta, $isEnTransitoCn33Search) {
                    if ($isEnTransitoCn33Search) {
                        $sub->whereRaw('trim(upper(coalesce(cod_especial, \'\'))) = ?', [$searchMeta['upper']]);

                        return;
                    }

                    if ($searchMeta['is_identifier']) {
                        $prefix = $searchMeta['prefix_like'];

                        $sub->where('codigo', 'ILIKE', $prefix)
                            ->orWhere('cod_especial', 'ILIKE', $prefix);

                        return;
                    }

                    $sub->where('codigo', 'ILIKE', "%{$q}%")
                        ->orWhere('tipo', 'ILIKE', "%{$q}%")
                        ->orWhere('servicio', 'ILIKE', "%{$q}%")
                        ->orWhere('servicio_especial', 'ILIKE', "%{$q}%")
                        ->orWhere('origen', 'ILIKE', "%{$q}%")
                        ->orWhere('destino', 'ILIKE', "%{$q}%")
                        ->orWhere('direccion_r', 'ILIKE', "%{$q}%")
                        ->orWhere('direccion_d', 'ILIKE', "%{$q}%")
                        ->orWhere('contenido', 'ILIKE', "%{$q}%")
                        ->orWhere('remitente', 'ILIKE', "%{$q}%")
                        ->orWhere('destinatario', 'ILIKE', "%{$q}%")
                        ->orWhere('empresa', 'ILIKE', "%{$q}%")
                        ->orWhere('destino_original', 'ILIKE', "%{$q}%")
                        ->orWhere('cod_especial', 'ILIKE', "%{$q}%");
                });
            });

        if ($this->isEnTransitoEms) {
            if ($isEnTransitoCn33Search) {
                return $query
                    ->orderByDesc('created_at')
                    ->orderByDesc('record_id');
            }

            return DB::query()
                ->fromSub(
                    $query
                        ->selectRaw('almacen_mix.*')
                        ->selectRaw("
                            row_number() over (
                                partition by
                                    case
                                        when trim(coalesce(cod_especial, '')) = '' then codigo
                                        else trim(upper(cod_especial))
                                    end
                                order by created_at desc, record_id desc
                            ) as cod_especial_row_number
                        "),
                    'transito_grouped'
                )
                ->where('cod_especial_row_number', 1)
                ->orderByDesc('created_at')
                ->orderByDesc('record_id');
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('record_id');
    }

    protected function transitoFilterOptions(string $field): array
    {
        if (!$this->isEnTransitoEms || !in_array($field, ['origen', 'destino'], true)) {
            return [];
        }

        if ($field === 'destino') {
            return array_keys($this->transitoDepartamentoDestinoMap());
        }

        $estadoTransitoId = $this->findEstadoId('TRANSITO');
        if (empty($estadoTransitoId)) {
            return [];
        }

        $emsQuery = DB::table('paquetes_ems')
            ->leftJoin('paquetes_ems_formulario as formulario', 'formulario.paquete_ems_id', '=', 'paquetes_ems.id')
            ->leftJoin('tarifario', 'tarifario.id', '=', 'paquetes_ems.tarifario_id')
            ->leftJoin('destino', 'destino.id', '=', 'tarifario.destino_id')
            ->where('paquetes_ems.estado_id', (int) $estadoTransitoId)
            ->selectRaw($field === 'origen'
                ? "coalesce(paquetes_ems.origen, '-') as value"
                : "coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad, '-') as value"
            );

        $contratosQuery = DB::table('paquetes_contrato')
            ->where('paquetes_contrato.estados_id', (int) $estadoTransitoId)
            ->selectRaw($field === 'origen'
                ? "coalesce(paquetes_contrato.origen, '-') as value"
                : "coalesce(paquetes_contrato.destino, '-') as value"
            );

        $solicitudesQuery = DB::table('solicitud_clientes')
            ->leftJoin('destino', 'destino.id', '=', 'solicitud_clientes.destino_id')
            ->where('solicitud_clientes.estado_id', (int) $estadoTransitoId)
            ->selectRaw($field === 'origen'
                ? "coalesce(solicitud_clientes.origen, '-') as value"
                : "coalesce(solicitud_clientes.ciudad, destino.nombre_destino, '-') as value"
            );

        $paquetesIntQuery = DB::table('paquetes_int')
            ->where('paquetes_int.estado_id', (int) $estadoTransitoId)
            ->selectRaw($field === 'origen'
                ? "coalesce(paquetes_int.origen, '-') as value"
                : "coalesce(paquetes_int.destino, '-') as value"
            );

        $union = $emsQuery
            ->unionAll($contratosQuery)
            ->unionAll($solicitudesQuery)
            ->unionAll($paquetesIntQuery);

        return DB::query()
            ->fromSub($union, 'transito_options')
            ->selectRaw('trim(upper(value)) as value')
            ->whereRaw("trim(coalesce(value, '')) <> ''")
            ->whereRaw("trim(value) <> '-'")
            ->distinct()
            ->orderBy('value')
            ->pluck('value')
            ->values()
            ->all();
    }

    protected function transitoDepartamentoDestinoMap(): array
    {
        return [
            'BENI' => ['BENI', 'TRINIDAD'],
            'CHUQUISACA' => ['CHUQUISACA', 'SUCRE'],
            'COCHABAMBA' => ['COCHABAMBA'],
            'LA PAZ' => ['LA PAZ'],
            'ORURO' => ['ORURO'],
            'PANDO' => ['PANDO', 'COBIJA'],
            'POTOSI' => ['POTOSI'],
            'SANTA CRUZ' => ['SANTA CRUZ'],
            'TARIJA' => ['TARIJA'],
        ];
    }

    protected function transitoDestinoAliases(string $destino): array
    {
        $destino = strtoupper(trim($destino));

        return $this->transitoDepartamentoDestinoMap()[$destino] ?? [$destino];
    }

    protected function codEspecialDetalleRows(string $codEspecial): Collection
    {
        $codigo = strtoupper(trim($codEspecial));

        if ($codigo === '') {
            return collect();
        }

        $emsQuery = DB::table('paquetes_ems')
            ->leftJoin('paquetes_ems_formulario as formulario', 'formulario.paquete_ems_id', '=', 'paquetes_ems.id')
            ->leftJoin('tarifario', 'tarifario.id', '=', 'paquetes_ems.tarifario_id')
            ->leftJoin('destino', 'destino.id', '=', 'tarifario.destino_id')
            ->leftJoin('estados', 'estados.id', '=', 'paquetes_ems.estado_id')
            ->whereRaw('trim(upper(coalesce(paquetes_ems.cod_especial, \'\'))) = ?', [$codigo])
            ->selectRaw("'EMS' as tipo")
            ->selectRaw("coalesce(nullif(trim(formulario.codigo), ''), paquetes_ems.codigo) as codigo")
            ->selectRaw("coalesce(paquetes_ems.origen, '-') as origen")
            ->selectRaw("coalesce(destino.nombre_destino, formulario.ciudad, paquetes_ems.ciudad, '-') as destino")
            ->selectRaw("coalesce(formulario.nombre_destinatario, paquetes_ems.nombre_destinatario, '-') as destinatario")
            ->selectRaw('coalesce(formulario.peso, paquetes_ems.peso, 0) as peso')
            ->selectRaw("coalesce(estados.nombre_estado, '-') as estado")
            ->selectRaw('paquetes_ems.created_at as created_at');

        $contratosQuery = DB::table('paquetes_contrato')
            ->leftJoin('estados', 'estados.id', '=', 'paquetes_contrato.estados_id')
            ->whereRaw('trim(upper(coalesce(paquetes_contrato.cod_especial, \'\'))) = ?', [$codigo])
            ->selectRaw("'CONTRATO' as tipo")
            ->selectRaw('paquetes_contrato.codigo as codigo')
            ->selectRaw("coalesce(paquetes_contrato.origen, '-') as origen")
            ->selectRaw("coalesce(paquetes_contrato.destino, '-') as destino")
            ->selectRaw("coalesce(paquetes_contrato.nombre_d, '-') as destinatario")
            ->selectRaw('coalesce(paquetes_contrato.peso, 0) as peso')
            ->selectRaw("coalesce(estados.nombre_estado, '-') as estado")
            ->selectRaw('paquetes_contrato.created_at as created_at');

        $solicitudesQuery = DB::table('solicitud_clientes')
            ->leftJoin('destino', 'destino.id', '=', 'solicitud_clientes.destino_id')
            ->leftJoin('estados', 'estados.id', '=', 'solicitud_clientes.estado_id')
            ->whereRaw('trim(upper(coalesce(solicitud_clientes.cod_especial, \'\'))) = ?', [$codigo])
            ->selectRaw("'SOLICITUD' as tipo")
            ->selectRaw("coalesce(nullif(trim(solicitud_clientes.codigo_solicitud), ''), nullif(trim(solicitud_clientes.barcode), ''), 'SIN CODIGO') as codigo")
            ->selectRaw("coalesce(solicitud_clientes.origen, '-') as origen")
            ->selectRaw("coalesce(solicitud_clientes.ciudad, destino.nombre_destino, '-') as destino")
            ->selectRaw("coalesce(solicitud_clientes.nombre_destinatario, '-') as destinatario")
            ->selectRaw('coalesce(solicitud_clientes.peso, 0) as peso')
            ->selectRaw("coalesce(estados.nombre_estado, '-') as estado")
            ->selectRaw('solicitud_clientes.created_at as created_at');

        $paquetesIntQuery = DB::table('paquetes_int')
            ->leftJoin('estados', 'estados.id', '=', 'paquetes_int.estado_id')
            ->whereRaw('trim(upper(coalesce(paquetes_int.cod_especial, \'\'))) = ?', [$codigo])
            ->selectRaw("'INT' as tipo")
            ->selectRaw('paquetes_int.codigo as codigo')
            ->selectRaw("coalesce(paquetes_int.origen, '-') as origen")
            ->selectRaw("coalesce(paquetes_int.destino, '-') as destino")
            ->selectRaw("'-' as destinatario")
            ->selectRaw('coalesce(paquetes_int.peso, 0) as peso')
            ->selectRaw("coalesce(estados.nombre_estado, '-') as estado")
            ->selectRaw('paquetes_int.created_at as created_at');

        $union = $emsQuery
            ->unionAll($contratosQuery)
            ->unionAll($solicitudesQuery)
            ->unionAll($paquetesIntQuery);

        return DB::query()
            ->fromSub($union, 'cod_especial_detalle')
            ->orderBy('tipo')
            ->orderBy('codigo')
            ->get();
    }

    protected function contratosAlmacenQuery(): Builder
    {
        $q = trim($this->searchQuery);
        $userCity = $this->currentUserCity();
        $hasGlobalDepartmentAccess = $this->hasGlobalDepartmentAccess();
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');

        return RecojoContrato::query()
            ->with([
                'estadoRegistro:id,nombre_estado',
                'empresa:id,nombre,sigla',
                'user:id,name,empresa_id',
                'user.empresa:id,nombre,sigla',
            ])
            ->when(!empty($estadoAlmacenId), function ($query) use ($estadoAlmacenId) {
                $query->where('estados_id', (int) $estadoAlmacenId);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when(!$hasGlobalDepartmentAccess && $userCity !== '', function ($query) use ($userCity) {
                $query->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
            }, function ($query) use ($hasGlobalDepartmentAccess) {
                if ($hasGlobalDepartmentAccess) {
                    return;
                }

                $query->whereRaw('1 = 0');
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                      $sub->where('codigo', 'like', "%{$q}%")
                          ->orWhere('cod_especial', 'like', "%{$q}%")
                          ->orWhere('origen', 'like', "%{$q}%")
                          ->orWhere('destino', 'like', "%{$q}%")
                          ->orWhere('cantidad', 'like', "%{$q}%")
                          ->orWhere('nombre_r', 'like', "%{$q}%")
                          ->orWhere('nombre_d', 'like', "%{$q}%")
                        ->orWhere('telefono_r', 'like', "%{$q}%")
                        ->orWhere('telefono_d', 'like', "%{$q}%")
                        ->orWhereHas('estadoRegistro', function ($estadoQuery) use ($q) {
                            $estadoQuery->where('nombre_estado', 'like', "%{$q}%");
                        })
                        ->orWhereHas('user', function ($userQuery) use ($q) {
                            $userQuery->where('name', 'like', "%{$q}%");
                        })
                        ->orWhereHas('user.empresa', function ($empresaQuery) use ($q) {
                            $empresaQuery->where('nombre', 'like', "%{$q}%")
                                ->orWhere('sigla', 'like', "%{$q}%");
                        })
                        ->orWhereHas('empresa', function ($empresaQuery) use ($q) {
                            $empresaQuery->where('nombre', 'like', "%{$q}%")
                                ->orWhere('sigla', 'like', "%{$q}%");
                        });
                });
            })
            ->orderByDesc('id');
    }

    protected function baseSolicitudesQuery(): Builder
    {
        $q = trim((string) $this->searchQuery);
        $userCity = $this->currentUserCity();
        $hasGlobalDepartmentAccess = $this->hasGlobalDepartmentAccess();
        $estadoSolicitudId = $this->findEstadoId('SOLICITUD');
        $estadoAlmacenId = $this->findEstadoId('ALMACEN');
        $estadoRecibidoId = $this->findEstadoId('RECIBIDO');
        $estadoTransitoId = $this->findEstadoId('TRANSITO');
        $estadoRegionalRecepcionId = $this->resolveRegionalRecepcionEstado()['id'] ?? null;
        $estadoRecibirRegionalIds = $this->resolveRecibirRegionalEstadoIds();
        $estadoVentanillaId = $this->resolveVentanillaEstado()['id'] ?? null;

        return SolicitudCliente::query()
            ->leftJoin('servicio_extras', 'servicio_extras.id', '=', 'solicitud_clientes.servicio_extra_id')
            ->leftJoin('destino', 'destino.id', '=', 'solicitud_clientes.destino_id')
            ->select([
                'solicitud_clientes.*',
                DB::raw('servicio_extras.nombre as servicio_extra_nombre'),
                DB::raw('servicio_extras.descripcion as servicio_extra_descripcion'),
                DB::raw('destino.nombre_destino as destino_nombre'),
            ])
            ->when($this->isEnTransitoEms, function ($query) use ($userCity, $estadoTransitoId, $hasGlobalDepartmentAccess) {
                if ((!$hasGlobalDepartmentAccess && $userCity === '') || empty($estadoTransitoId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where('solicitud_clientes.estado_id', (int) $estadoTransitoId);

                if (!$hasGlobalDepartmentAccess) {
                    $query->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                }
            })
            ->when($this->isTransitoEms, function ($query) use ($estadoRecibirRegionalIds, $estadoRegionalRecepcionId) {
                if (empty($estadoRecibirRegionalIds) && empty($estadoRegionalRecepcionId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                if (!empty($estadoRecibirRegionalIds)) {
                    $query->whereIn('solicitud_clientes.estado_id', $estadoRecibirRegionalIds);
                    return;
                }

                $query->where('solicitud_clientes.estado_id', (int) $estadoRegionalRecepcionId);
            })
            ->when($this->isVentanillaEms, function ($query) use ($estadoVentanillaId) {
                if (empty($estadoVentanillaId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where('solicitud_clientes.estado_id', (int) $estadoVentanillaId);
            })
            ->when($this->isDevolucionEms, function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId, $hasGlobalDepartmentAccess) {
                if (!$hasGlobalDepartmentAccess && $userCity === '') {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId, $userCity, $hasGlobalDepartmentAccess) {
                    $sub->where(function ($q2) use ($estadoAlmacenId, $userCity) {
                        if ($estadoAlmacenId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q2->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoRecibidoId, $userCity) {
                        if ($estadoRecibidoId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q2->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoVentanillaId) {
                        if ($estadoVentanillaId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoVentanillaId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when($this->isAlmacenEms, function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $estadoSolicitudId, $hasGlobalDepartmentAccess) {
                if (!$hasGlobalDepartmentAccess && $userCity === '') {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($estadoAlmacenId, $estadoRecibidoId, $estadoSolicitudId, $userCity, $hasGlobalDepartmentAccess) {
                    if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                        $sub->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId);
                        if (!$hasGlobalDepartmentAccess) {
                            $sub->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                        }
                        return;
                    }

                    if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                        $sub->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId);
                        if (!$hasGlobalDepartmentAccess) {
                            $sub->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                        }
                        return;
                    }

                    $sub->where(function ($q2) use ($estadoAlmacenId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoAlmacenId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoAlmacenId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q2->whereRaw('trim(upper(solicitud_clientes.origen)) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoRecibidoId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoRecibidoId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoRecibidoId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q2->whereRaw('trim(upper(coalesce(solicitud_clientes.ciudad, destino.nombre_destino))) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q2) use ($estadoSolicitudId) {
                        if ($estadoSolicitudId) {
                            $q2->where('solicitud_clientes.estado_id', (int) $estadoSolicitudId);
                        } else {
                            $q2->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when(!$this->isAlmacenEms && !$this->isTransitoEms && !$this->isEnTransitoEms && !$this->isVentanillaEms && !$this->isDevolucionEms, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('solicitud_clientes.codigo_solicitud', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.barcode', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.cod_especial', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.origen', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.contenido', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.nombre_remitente', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.nombre_destinatario', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.telefono_remitente', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.telefono_destinatario', 'like', "%{$q}%")
                        ->orWhere('solicitud_clientes.ciudad', 'like', "%{$q}%")
                        ->orWhere('servicio_extras.nombre', 'like', "%{$q}%")
                        ->orWhere('servicio_extras.descripcion', 'like', "%{$q}%")
                        ->orWhere('destino.nombre_destino', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('solicitud_clientes.id');
    }

    protected function basePaquetesQuery(bool $applyServicioFilter = true): Builder
    {
        $q = trim($this->searchQuery);
        $searchMeta = $this->searchMeta($q);
        $userCity = $this->currentUserCity();
        $hasGlobalDepartmentAccess = $this->hasGlobalDepartmentAccess();
        $columns = [
            'origen',
            'tipo_correspondencia',
            'contenido',
            'cantidad',
            'peso',
            'codigo',
            'precio',
            'nombre_remitente',
            'nombre_envia',
            'carnet',
            'telefono_remitente',
            'nombre_destinatario',
            'telefono_destinatario',
            'direccion',
            'referencia',
            'ciudad',
            'cod_especial',
        ];

        $estadoIds = [];
        if ($this->isAlmacenEms) {
            $estadoAlmacen = $this->findEstadoId('ALMACEN');
            $estadoRecibido = $this->findEstadoId('RECIBIDO');
            if ($estadoAlmacen) {
                $estadoIds[] = $estadoAlmacen;
            }
            if ($estadoRecibido) {
                $estadoIds[] = $estadoRecibido;
            }
        } elseif ($this->isTransitoEms) {
            $estadoIds = $this->resolveRecibirRegionalEstadoIds();
        } elseif ($this->isVentanillaEms) {
            $estadoVentanillaId = $this->resolveVentanillaEstado()['id'] ?? null;
            if ($estadoVentanillaId) {
                $estadoIds[] = $estadoVentanillaId;
            }
        } elseif ($this->isDevolucionEms) {
            $estadoAlmacen = $this->findEstadoId('ALMACEN');
            $estadoRecibido = $this->findEstadoId('RECIBIDO');
            $estadoVentanillaId = $this->resolveVentanillaEstado()['id'] ?? null;
            foreach ([$estadoAlmacen, $estadoRecibido, $estadoVentanillaId] as $estadoId) {
                if ($estadoId) {
                    $estadoIds[] = $estadoId;
                }
            }
        } else {
            $estadoAdmision = $this->findEstadoId('ADMISIONES');
            if ($estadoAdmision) {
                $estadoIds[] = $estadoAdmision;
            }
        }

        $estadoAlmacenId = null;
        $estadoRecibidoId = null;
        if ($this->isAlmacenEms || $this->isDevolucionEms) {
            $estadoAlmacenId = $this->findEstadoId('ALMACEN');
            $estadoRecibidoId = $this->findEstadoId('RECIBIDO');
        }

        return PaqueteEms::query()
            ->leftJoin('tarifario', 'tarifario.id', '=', 'paquetes_ems.tarifario_id')
            ->leftJoin('servicio', 'servicio.id', '=', 'tarifario.servicio_id')
            ->leftJoin('destino', 'destino.id', '=', 'tarifario.destino_id')
            ->with(['formulario'])
            ->select([
                'paquetes_ems.*',
                DB::raw('servicio.nombre_servicio as servicio_nombre'),
                DB::raw('destino.nombre_destino as destino_nombre'),
            ])
            ->when(!empty($estadoIds), function ($query) use ($estadoIds) {
                $query->whereIn('paquetes_ems.estado_id', $estadoIds);
            })
            ->when(empty($estadoIds), function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($this->isAlmacenEms && ($hasGlobalDepartmentAccess || $userCity !== ''), function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $hasGlobalDepartmentAccess) {
                $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $hasGlobalDepartmentAccess) {
                    if ($this->almacenEstadoFiltro === 'ALMACEN' && $estadoAlmacenId) {
                        $sub->where('paquetes_ems.estado_id', $estadoAlmacenId);
                        if (!$hasGlobalDepartmentAccess) {
                            $sub->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                        }
                        return;
                    }

                    if ($this->almacenEstadoFiltro === 'RECIBIDO' && $estadoRecibidoId) {
                        $sub->where('paquetes_ems.estado_id', $estadoRecibidoId);
                        if (!$hasGlobalDepartmentAccess) {
                            $sub->whereRaw(
                                'trim(upper(COALESCE(destino.nombre_destino, paquetes_ems.ciudad))) = trim(upper(?))',
                                [$userCity]
                            );
                        }
                        return;
                    }

                    $sub->where(function ($q) use ($estadoAlmacenId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoAlmacenId) {
                            $q->where('paquetes_ems.estado_id', $estadoAlmacenId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q) use ($estadoRecibidoId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoRecibidoId) {
                            $q->where('paquetes_ems.estado_id', $estadoRecibidoId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q->whereRaw(
                                    'trim(upper(COALESCE(destino.nombre_destino, paquetes_ems.ciudad))) = trim(upper(?))',
                                    [$userCity]
                                );
                            }
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when($this->isDevolucionEms && ($hasGlobalDepartmentAccess || $userCity !== ''), function ($query) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $hasGlobalDepartmentAccess) {
                $estadoVentanillaId = $this->resolveVentanillaEstado()['id'] ?? null;

                $query->where(function ($sub) use ($userCity, $estadoAlmacenId, $estadoRecibidoId, $estadoVentanillaId, $hasGlobalDepartmentAccess) {
                    $sub->where(function ($q) use ($estadoAlmacenId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoAlmacenId) {
                            $q->where('paquetes_ems.estado_id', $estadoAlmacenId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
                            }
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q) use ($estadoRecibidoId, $userCity, $hasGlobalDepartmentAccess) {
                        if ($estadoRecibidoId) {
                            $q->where('paquetes_ems.estado_id', $estadoRecibidoId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q->whereRaw(
                                    'trim(upper(COALESCE(destino.nombre_destino, paquetes_ems.ciudad))) = trim(upper(?))',
                                    [$userCity]
                                );
                            }
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($q) use ($estadoVentanillaId) {
                        if ($estadoVentanillaId) {
                            $q->where('paquetes_ems.estado_id', (int) $estadoVentanillaId);
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    });
                });
            })
            ->when(!$hasGlobalDepartmentAccess && $userCity === '' && ($this->isAlmacenEms || $this->isDevolucionEms), function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($this->isAdmision && !$hasGlobalDepartmentAccess && $userCity !== '', function ($query) use ($userCity) {
                $query->whereRaw('trim(upper(paquetes_ems.origen)) = trim(upper(?))', [$userCity]);
            })
            ->when($this->isAdmision && !$hasGlobalDepartmentAccess && $userCity === '', function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($this->isTransitoEms, function ($query) use ($userCity, $hasGlobalDepartmentAccess) {
                $estadoRegionalRecepcionId = $this->resolveRegionalRecepcionEstado()['id'] ?? null;
                $estadoTransitoId = $this->findEstadoId('TRANSITO');

                if (empty($estadoRegionalRecepcionId) && empty($estadoTransitoId)) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($sub) use ($estadoRegionalRecepcionId, $estadoTransitoId, $userCity, $hasGlobalDepartmentAccess) {
                    if (!empty($estadoRegionalRecepcionId)) {
                        $sub->where('paquetes_ems.estado_id', (int) $estadoRegionalRecepcionId);
                    }

                    if (!empty($estadoTransitoId) && ($hasGlobalDepartmentAccess || $userCity !== '')) {
                        $sub->orWhere(function ($q2) use ($estadoTransitoId, $userCity, $hasGlobalDepartmentAccess) {
                            $q2->where('paquetes_ems.estado_id', (int) $estadoTransitoId);
                            if (!$hasGlobalDepartmentAccess) {
                                $q2->whereRaw('trim(upper(paquetes_ems.ciudad)) = trim(upper(?))', [$userCity]);
                            }
                        });
                    }
                });
            })
            ->when($applyServicioFilter && $this->filtroServicioId !== '', function ($query) {
                $query->where('tarifario.servicio_id', (int) $this->filtroServicioId);
            })
            ->when($q !== '', function ($query) use ($q, $columns, $searchMeta) {
                $query->where(function ($sub) use ($q, $columns, $searchMeta) {
                    if ($searchMeta['is_identifier']) {
                        $prefix = $searchMeta['prefix_like'];

                        $sub->where('paquetes_ems.codigo', 'like', $prefix)
                            ->orWhere('paquetes_ems.cod_especial', 'like', $prefix)
                            ->orWhereHas('formulario', function ($formQuery) use ($prefix) {
                                $formQuery->where('codigo', 'like', $prefix);
                            });

                        return;
                    }

                    foreach ($columns as $column) {
                        $sub->orWhere('paquetes_ems.' . $column, 'like', "%{$q}%");
                    }
                    $sub->orWhereHas('formulario', function ($formQuery) use ($q) {
                        $formQuery
                            ->where('tipo_correspondencia', 'like', "%{$q}%")
                            ->orWhere('servicio_especial', 'like', "%{$q}%")
                            ->orWhere('contenido', 'like', "%{$q}%")
                            ->orWhere('cantidad', 'like', "%{$q}%")
                            ->orWhere('peso', 'like', "%{$q}%")
                            ->orWhere('nombre_remitente', 'like', "%{$q}%")
                            ->orWhere('nombre_envia', 'like', "%{$q}%")
                            ->orWhere('carnet', 'like', "%{$q}%")
                            ->orWhere('telefono_remitente', 'like', "%{$q}%")
                            ->orWhere('nombre_destinatario', 'like', "%{$q}%")
                            ->orWhere('telefono_destinatario', 'like', "%{$q}%")
                            ->orWhere('direccion', 'like', "%{$q}%")
                            ->orWhere('ciudad', 'like', "%{$q}%");
                    });
                    $sub->orWhere('servicio.nombre_servicio', 'like', "%{$q}%");
                    $sub->orWhere('destino.nombre_destino', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('paquetes_ems.id');
    }

    protected function currentUserCity(): string
    {
        return trim((string) optional(Auth::user())->ciudad);
    }

    protected function hasGlobalDepartmentAccess(): bool
    {
        return (bool) optional(Auth::user())->hasGlobalDepartmentAccess();
    }

    protected function normalizePerPage($value): int
    {
        $allowed = [10, 25, 50, 100, 250, 500, 1000];
        $intValue = (int) $value;

        if (in_array($intValue, $allowed, true)) {
            return $intValue;
        }

        return 25;
    }

    protected function resolveTarifarioTiktokerYPrecio(
        int $servicioExtraId,
        string $origen,
        int $destinoId,
        float $peso,
        bool $pagoDestinatario = false,
        bool $paqueteMuyGrande = false,
        bool $recargoVolumen = false
    ): array
    {
        $origenNombre = strtoupper(trim($origen));

        $origenId = (int) (Origen::query()
            ->whereRaw('trim(upper(nombre_origen)) = ?', [$origenNombre])
            ->value('id') ?? 0);

        if ($origenId <= 0) {
            throw new \RuntimeException('No existe el origen ' . $origenNombre . ' en la tabla origen.');
        }

        $tarifario = TarifarioTiktoker::query()
            ->where('origen_id', $origenId)
            ->where('destino_id', $destinoId)
            ->where('servicio_extra_id', $servicioExtraId)
            ->first();

        if (!$tarifario) {
            throw new \RuntimeException('No existe tarifario Delivery Express para el servicio, origen y destino seleccionados.');
        }

        return [$tarifario, TiktokerTariffPriceCalculator::calculate(
            $tarifario,
            $peso,
            $pagoDestinatario,
            $paqueteMuyGrande,
            $recargoVolumen
        )];
    }

    protected function calculatePrecioTiktokerInterno(TarifarioTiktoker $tarifario, float $peso, bool $pagoDestinatario = false): float
    {
        return TiktokerTariffPriceCalculator::calculate($tarifario, $peso, $pagoDestinatario);
    }

    protected function setOrigenFromUser()
    {
        $user = Auth::user();
        if ($user && !empty($user->ciudad)) {
            $this->origen = $user->ciudad;
        }
    }

    protected function idsGeneradosHoyEnAdmision(): array
    {
        $estadoAdmisionId = $this->findEstadoId('ADMISIONES');
        if (!$estadoAdmisionId) {
            return [];
        }

        $userCity = trim((string) optional(Auth::user())->ciudad);
        if ($userCity === '') {
            return [];
        }

        return PaqueteEms::query()
            ->where('estado_id', $estadoAdmisionId)
            ->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity])
            ->whereDate('created_at', now()->toDateString())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function paquetesIntPendientesHoyEnAdmisionQuery()
    {
        $userCity = $this->resolveLoggedUserOrigin();

        return PaqueteInt::query()
            ->whereNull('enviado_admision_at')
            ->whereDate('created_at', now()->toDateString())
            ->when($userCity !== '', function ($query) use ($userCity) {
                $query->whereRaw('trim(upper(origen)) = trim(upper(?))', [$userCity]);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            });
    }

    protected function resolveLoggedUserOrigin(): string
    {
        $user = Auth::user();
        $origen = strtoupper(trim((string) optional($user)->ciudad));

        if ($origen === '') {
            $origen = strtoupper(trim((string) optional($user)->name));
        }

        return $origen;
    }

    protected function registerAdmisionEvento(PaqueteEms $paquete, int $userId): void
    {
        if (!$this->isAdmision && !$this->isCreateEms) {
            return;
        }

        $this->registerEventosEms(
            [$paquete],
            $userId,
            self::EVENTO_ID_PAQUETE_RECIBIDO_CLIENTE
        );
    }

    protected function registerEventosEms(iterable $paquetes, int $userId, int $eventoId): void
    {
        if ($userId <= 0 || $eventoId <= 0) {
            return;
        }

        $now = now();

        $rows = collect($paquetes)
            ->map(function ($paquete) use ($eventoId, $userId, $now) {
                $codigo = trim((string) ($paquete->codigo ?? ''));
                if ($codigo === '') {
                    return null;
                }

                return [
                    'codigo' => $codigo,
                    'evento_id' => (int) $eventoId,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if (empty($rows)) {
            return;
        }

        DB::table('eventos_ems')->insert($rows);
    }

    protected function registerEventosContrato(iterable $paquetes, int $userId, int $eventoId): void
    {
        if ($userId <= 0 || $eventoId <= 0) {
            return;
        }

        $now = now();

        $rows = collect($paquetes)
            ->map(function ($paquete) use ($eventoId, $userId, $now) {
                $codigo = trim((string) ($paquete->codigo ?? ''));
                if ($codigo === '') {
                    return null;
                }

                return [
                    'codigo' => $codigo,
                    'evento_id' => (int) $eventoId,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if (empty($rows)) {
            return;
        }

        DB::table('eventos_contrato')->insert($rows);
    }

    protected function registerEventosTiktoker(iterable $solicitudes, int $userId, int $eventoId): void
    {
        if ($userId <= 0 || $eventoId <= 0) {
            return;
        }

        $now = now();

        $rows = collect($solicitudes)
            ->map(function ($solicitud) use ($eventoId, $userId, $now) {
                $codigo = trim((string) ($solicitud->codigo_solicitud ?? $solicitud->barcode ?? ''));
                if ($codigo === '') {
                    return null;
                }

                return [
                    'codigo' => $codigo,
                    'evento_id' => (int) $eventoId,
                    'user_id' => $userId,
                    'cliente_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if (empty($rows)) {
            return;
        }

        DB::table('eventos_tiktoker')->insert($rows);
    }

    protected function registerEventosPostalShopper(iterable $paquetes, int $userId, int $eventoId): void
    {
        if ($userId <= 0 || $eventoId <= 0) {
            return;
        }

        $now = now();
        $rows = collect($paquetes)
            ->map(function ($paquete) use ($eventoId, $userId, $now) {
                $codigo = trim((string) ($paquete->codigo ?? ''));
                if ($codigo === '') {
                    return null;
                }

                return [
                    'codigo' => $codigo,
                    'evento_id' => (int) $eventoId,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if ($rows !== []) {
            DB::table('eventos_postal_shopper')->insert($rows);
        }
    }

    protected function setUserOrigenId()
    {
        $this->user_origen_id = null;
        $user = Auth::user();
        if (!$user || empty($user->ciudad)) {
            return;
        }

        $origen = Origen::query()
            ->whereRaw('trim(upper(nombre_origen)) = trim(upper(?))', [$user->ciudad])
            ->first();

        if ($origen) {
            $this->user_origen_id = $origen->id;
        }
    }

    public function updated($name, $value)
    {
        $property = explode('.', $name, 2)[0];
        if (in_array($property, self::PREVIEW_SELECTIONS, true)) {
            $this->normalizeSelectionProperty($property);
            return;
        }

        if ($name === 'perPagePaquetes') {
            $this->perPagePaquetes = $this->normalizePerPage($value);
            $this->resetPage();
            return;
        }

        if ($name === 'perPageContratos') {
            $this->perPageContratos = $this->normalizePerPage($value);
            $this->resetPage('contratosPage');
            return;
        }

        if ($name === 'filtroServicioId') {
            $this->selectedPaquetes = [];
            $this->resetPage();
            return;
        }

        if ($name === 'servicio_id') {
            $this->tarifario_id = '';
            $this->precio = '';
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
            if ($this->normalizePreregistroCode((string) $this->preregistro_codigo) === '') {
                $this->destino_id = '';
                $this->peso = '';
            }
            $this->refreshEmsState();
            if ($this->auto_codigo) {
                $this->codigo = $this->generateCodigo();
            }
            return;
        }

        if ($name === 'preregistro_codigo') {
            $this->applyPreregistroAutofill((string) $value);
            return;
        }

        if ($name === 'destino_id') {
            if ($this->destino_id) {
                $destino = $this->destinos->firstWhere('id', (int) $this->destino_id);
                if ($destino) {
                    $this->ciudad = $this->normalizeDestinoNombre((string) $destino->nombre_destino);
                }
            }
            $this->applyTarifarioMatch();
            return;
        }

        if ($name === 'peso') {
            $this->applyTarifarioMatch();
        }

        if ($name === 'servicio_especial') {
            $this->applyTarifarioMatch();
        }

        if ($name === 'tipo_correspondencia') {
            $this->applyTarifarioMatch();
        }

        if ($name === 'anadir_recargo_30') {
            $this->anadir_recargo_30 = (bool) $value;
            $this->applyTarifarioMatch();
        }

        if ($name === 'telefono_destinatario') {
            if ($this->isCreateEms) {
                $this->telefono_destinatario = preg_replace('/\D+/', '', (string) $value) ?? '';
            }
            $this->applyTarifarioMatch();
        }

        if ($name === 'telefono_remitente' && $this->isCreateEms) {
            $this->telefono_remitente = preg_replace('/\D+/', '', (string) $value) ?? '';
        }

        if ($name === 'mostrar_empresa' && !$this->mostrar_empresa) {
            $this->nombre_envia = '';
        }

        if ($name === 'auto_codigo') {
            if ($this->auto_codigo) {
                $this->codigo = $this->generateCodigo();
            }
        }

        // Autollenado por carnet deshabilitado temporalmente.
    }

    protected function normalizeSelectionProperty(string $property): void
    {
        $values = collect($this->{$property} ?? [])
            ->filter(fn ($id) => (is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0)
            ->map(fn ($id) => (string) ((int) $id))
            ->unique()
            ->values()
            ->all();

        $this->{$property} = $values;
    }

    public function clearSelectedPreview(): void
    {
        if (!$this->canUseSelectedPreview) {
            return;
        }

        $this->selectedPaquetes = [];
        $this->selectedPaquetesInt = [];
        $this->selectedContratos = [];
        $this->selectedSolicitudes = [];
        $this->selectedPostalShopper = [];
    }

    public function removeSelectedPreviewItem(string $tipo, int $id): void
    {
        if (!$this->canUseSelectedPreview || $id <= 0) {
            return;
        }

        $tipoNormalizado = strtoupper(trim($tipo));
        $target = match ($tipoNormalizado) {
            'EMS' => 'selectedPaquetes',
            'INT' => 'selectedPaquetesInt',
            'CONTRATO' => 'selectedContratos',
            'SOLICITUD' => 'selectedSolicitudes',
            'POSTAL_SHOPPER' => 'selectedPostalShopper',
            default => null,
        };

        if ($target === null) {
            return;
        }

        $this->{$target} = collect($this->{$target} ?? [])
            ->reject(fn ($selectedId) => (int) $selectedId === (int) $id)
            ->values()
            ->all();
    }

    public function toggleSelectedPreview(): void
    {
        if (!$this->canUseSelectedPreview) {
            return;
        }

        $this->showSelectedPreview = !$this->showSelectedPreview;
    }

    protected function refreshEmsState()
    {
        $this->is_ems = false;
        if (!$this->servicio_id) {
            return;
        }

        $servicio = $this->servicios->firstWhere('id', (int) $this->servicio_id);
        if ($servicio && strtoupper(trim($servicio->nombre_servicio)) === 'EMS') {
            $this->is_ems = true;
        }
    }

    protected function applyTarifarioMatch()
    {
        if ($this->isOficialShipment()) {
            $this->tarifario_id = null;
            $this->precio = 0;
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
            return;
        }

        if ($this->isCertificadoShipment()) {
            $this->tarifario_id = null;
            $this->precio = null;
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
            return;
        }

        $this->setUserOrigenId();

        if (
            !$this->servicio_id ||
            $this->peso === '' ||
            $this->peso === null
        ) {
            $this->tarifario_id = '';
            $this->precio = '';
            if ($this->isCreateEms || $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
            return;
        }

        $peso = (float) $this->peso;

        if ($this->isCreateEms || ($this->editingId && $this->tarifario_version_id)) {
            $versionId = $this->editingId
                ? $this->tarifario_version_id
                : AppSetting::getValue(self::TARIFARIO_VERSION_SETTING);

            if ($versionId !== null && $versionId !== '') {
                $version = TarifarioVersion::query()
                    ->with('tarifarioPadre')
                    ->whereKey((int) $versionId)
                    ->where('estado', 'PUBLICADA')
                    ->first();
                $versionItem = $version
                    ? TarifarioVersionItem::query()
                        ->where('tarifario_version_id', $version->id)
                        ->where('servicio_id', (int) $this->servicio_id)
                        ->where('peso_inicial', '<=', $peso)
                        ->where('peso_final', '>=', $peso)
                        ->orderBy('source_tarifario_id')
                        ->first()
                    : null;

                if (! $versionItem) {
                    $this->tarifario_id = '';
                    $this->tarifario_version_id = null;
                    $this->tarifario_snapshot = null;
                    $this->precio = '';
                    return;
                }

                $precioBase = (float) $versionItem->precio;
                $this->tarifario_id = (int) $versionItem->source_tarifario_id;
                $this->tarifario_version_id = (int) $version->id;
                $factorIdaVuelta = $this->servicio_especial === 'IDA Y VUELTA' ? 2.0 : 1.0;
                $precioTrasIdaVuelta = round(round($precioBase, 2) * $factorIdaVuelta, 2);
                $recargoTelefono = $this->hasTelefonoDestinatarioRecargo()
                    ? self::TELEFONO_DESTINATARIO_RECARGO
                    : 0.0;
                $subtotalAntesRecargo30 = round($precioTrasIdaVuelta + $recargoTelefono, 2);
                $factorRecargo30 = $this->anadir_recargo_30 ? 1.30 : 1.0;
                $this->precio = round($subtotalAntesRecargo30 * $factorRecargo30, 2);
                $this->tarifario_snapshot = [
                    'version_id' => (int) $version->id,
                    'version_codigo' => (string) $version->codigo,
                    'version_numero' => (int) $version->numero_version,
                    'tarifario_padre_id' => (int) $version->tarifario_padre_id,
                    'tarifario_padre' => (string) ($version->tarifarioPadre->nombre ?? ''),
                    'publicada_en' => optional($version->publicada_en)->toIso8601String(),
                    'checksum' => (string) $version->checksum,
                    'source_tarifario_id' => (int) $versionItem->source_tarifario_id,
                    'tarifa' => $versionItem->snapshot,
                    'regla_calculo_codigo' => 'EMS_PRECIO_V1',
                    'calculo' => [
                        'peso' => $peso,
                        'precio_base' => round($precioBase, 2),
                        'servicio_especial' => (string) $this->servicio_especial,
                        'recargo_telefono' => $this->hasTelefonoDestinatarioRecargo(),
                        'recargo_telefono_monto' => round($recargoTelefono, 2),
                        'factor_ida_vuelta' => $factorIdaVuelta,
                        'precio_tras_ida_vuelta' => $precioTrasIdaVuelta,
                        'recargo_30_por_ciento' => (bool) $this->anadir_recargo_30,
                        'factor_recargo_30' => $factorRecargo30,
                        'subtotal_antes_recargo_30' => $subtotalAntesRecargo30,
                        'precio_calculado' => round((float) $this->precio, 2),
                        'redondeo' => '2_DECIMALES_POR_ETAPA',
                    ],
                    'precio_final' => round((float) $this->precio, 2),
                    'moneda' => 'BOB',
                ];

                return;
            }

            if (! $this->editingId) {
                $this->tarifario_id = '';
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
                $this->precio = '';
                return;
            }
        }

        $tarifario = Tarifario::query()
            ->with(['peso'])
            ->where('servicio_id', $this->servicio_id)
            ->whereHas('peso', function ($query) use ($peso) {
                $query->where('peso_inicial', '<=', $peso)
                    ->where('peso_final', '>=', $peso);
            })
            ->orderBy('id')
            ->first();

        if (!$tarifario) {
            $this->tarifario_id = '';
            $this->precio = '';
            if ($this->isCreateEms && ! $this->editingId) {
                $this->tarifario_version_id = null;
                $this->tarifario_snapshot = null;
            }
            return;
        }

        $this->tarifario_id = $tarifario->id;
        $this->precio = $this->calculatePrecioFinal((float) $tarifario->precio);
    }

    protected function isCertificadoShipment(): bool
    {
        $tipo = strtoupper(trim((string) $this->tipo_correspondencia));
        return $tipo !== '' && (str_contains($tipo, 'OFICIAL') || str_contains($tipo, 'CERTIFIC'));
    }

    protected function isOficialShipment(): bool
    {
        $tipo = strtoupper(trim((string) $this->tipo_correspondencia));
        return $tipo !== '' && str_contains($tipo, 'OFICIAL');
    }

    protected function generateCodigo()
    {
        $prefix = $this->getCodigoPrefix();
        if ($prefix === null) {
            return $this->codigo;
        }
        $suffix = $this->getCodigoSuffix();

        $codigos = PaqueteEms::query()
            ->where('codigo', 'like', $prefix . '%' . $suffix)
            ->where(function ($query) {
                $query->whereNull('observacion')
                    ->orWhere('observacion', 'not like', 'ENVIO EMS NO REGISTRADO ENTREGADO DESDE EMS ENTREGADOS%');
            })
            ->pluck('codigo');

        $startNumber = $this->getCodigoResetStart($prefix);
        $maxNumber = $startNumber - 1;
        foreach ($codigos as $codigo) {
            $codigo = strtoupper(trim((string) $codigo));
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d{9})' . preg_quote($suffix, '/') . '$/', $codigo, $matches)) {
                $number = (int) $matches[1];
                if ($this->isCodigoNumberInActiveRange($prefix, $number)) {
                    $maxNumber = max($maxNumber, $number);
                }
            }
        }

        $nextNumber = $maxNumber + 1;
        do {
            $codigo = $prefix . str_pad((string) $nextNumber, 9, '0', STR_PAD_LEFT) . $suffix;
            $nextNumber++;
        } while (PaqueteEms::query()->whereRaw('trim(upper(codigo)) = ?', [$codigo])->exists());

        return $codigo;
    }

    protected function getCodigoResetStart(string $prefix): int
    {
        return in_array($prefix, ['EN', 'CP', 'EC', 'AG', 'OFICIAL'], true)
            ? self::EMS_CODE_RESET_START
            : 1;
    }

    protected function isCodigoNumberInActiveRange(string $prefix, int $number): bool
    {
        if (!in_array($prefix, ['EN', 'CP', 'EC', 'AG', 'OFICIAL'], true)) {
            return true;
        }

        return $number >= self::EMS_CODE_RESET_START
            && $number <= self::EMS_CODE_RESET_MAX_VALID;
    }

    protected function getCodigoPrefix()
    {
        if ($this->isOficialShipment()) {
            return 'OFICIAL';
        }

        if ($this->isAlmacenEms) {
            return 'AG';
        }

        if ($this->isCreateEms && $this->servicio_id) {
            return 'EN';
        }

        if (!$this->servicio_id) {
            return null;
        }

        $servicio = $this->servicios->firstWhere('id', (int) $this->servicio_id);
        if (!$servicio) {
            return null;
        }

        $name = strtoupper(trim($servicio->nombre_servicio));
        if ($this->usesEmsCodePrefix($name)) {
            return 'EN';
        }
        if ($name === 'ENCOMIENDA') {
            return 'CP';
        }
        if ($name === 'ECA') {
            return 'EC';
        }

        return null;
    }

    protected function usesEmsCodePrefix(string $serviceName): bool
    {
        return in_array(strtoupper(trim($serviceName)), self::EMS_CODE_SERVICE_NAMES, true);
    }

    protected function hasTelefonoDestinatarioRecargo(): bool
    {
        return trim((string) $this->telefono_destinatario) !== '';
    }

    protected function calculatePrecioFinal(float $basePrice): float
    {
        $price = round($basePrice, 2);

        if ($this->servicio_especial === 'IDA Y VUELTA') {
            $price = round($price * 2, 2);
        }

        if ($this->hasTelefonoDestinatarioRecargo()) {
            $price = round($price + self::TELEFONO_DESTINATARIO_RECARGO, 2);
        }

        if ($this->anadir_recargo_30) {
            $price = round($price * 1.30, 2);
        }

        return $price;
    }

    protected function getCodigoSuffix(): string
    {
        if ($this->isAlmacenEms) {
            return 'BC';
        }

        return $this->resolveOriginIsoSuffix();
    }

    protected function resolveOriginIsoSuffix(): string
    {
        $candidates = [
            strtoupper(trim((string) $this->origen)),
            strtoupper(trim((string) optional(Auth::user())->ciudad)),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }

            foreach (self::SPECIAL_CODE_PREFIX_BY_CITY as $city => $isoCode) {
                if ($candidate === $city || str_contains($candidate, $city)) {
                    return $isoCode;
                }
            }
        }

        return 'BO';
    }

    protected function setEstadoAdmision()
    {
        $this->estado_id = $this->findEstadoId('ADMISIONES');
    }

    protected function setEstadoByMode()
    {
        if ($this->isAlmacenEms) {
            $this->estado_id = $this->findEstadoId('ALMACEN');
            return;
        }

        if ($this->isEnTransitoEms) {
            $this->estado_id = $this->resolveRegionalEstado()['id'] ?? null;
            return;
        }

        if ($this->isTransitoEms) {
            $this->estado_id = $this->resolveRegionalEstado()['id'] ?? null;
            return;
        }

        if ($this->isVentanillaEms) {
            $this->estado_id = $this->resolveVentanillaEstado()['id'] ?? null;
            return;
        }

        if ($this->isDevolucionEms) {
            $this->estado_id = $this->findEstadoId('DEVOLUCION');
            return;
        }

        $this->setEstadoAdmision();
    }

    protected function findEstadoId(string $nombre): ?int
    {
        $cacheKey = strtoupper(trim($nombre));

        if ($cacheKey === '') {
            return null;
        }

        if (array_key_exists($cacheKey, $this->estadoIdCache)) {
            return $this->estadoIdCache[$cacheKey];
        }

        $id = Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', [$cacheKey])
            ->value('id');

        return $this->estadoIdCache[$cacheKey] = ($id ? (int) $id : null);
    }

    protected function findEventoIdByName(string $nombreEvento): ?int
    {
        $cacheKey = strtoupper(trim($nombreEvento));

        if ($cacheKey === '') {
            return null;
        }

        if (array_key_exists($cacheKey, $this->eventoIdCache)) {
            return $this->eventoIdCache[$cacheKey];
        }

        $id = DB::table('eventos')
            ->whereRaw('trim(upper(nombre_evento)) = ?', [$cacheKey])
            ->value('id');

        return $this->eventoIdCache[$cacheKey] = ($id ? (int) $id : null);
    }

    protected function devolucionEstadoIdsContrato(): array
    {
        return collect([
            $this->findEstadoId('ALMACEN'),
            $this->findEstadoId('RECIBIDO'),
        ])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    protected function resolveEstadoAnteriorDesdeVentanilla(
        string $origen,
        string $destino,
        string $userCity,
        ?int $estadoAlmacenId,
        ?int $estadoRecibidoId
    ): ?int {
        $origenNorm = strtoupper(trim($origen));
        $destinoNorm = strtoupper(trim($destino));
        $userCityNorm = strtoupper(trim($userCity));

        if ($userCityNorm !== '') {
            if ($origenNorm !== '' && $origenNorm === $userCityNorm && $estadoAlmacenId) {
                return (int) $estadoAlmacenId;
            }

            if ($destinoNorm !== '' && $destinoNorm === $userCityNorm && $estadoRecibidoId) {
                return (int) $estadoRecibidoId;
            }
        }

        if ($origenNorm !== '' && $estadoAlmacenId) {
            return (int) $estadoAlmacenId;
        }

        if ($destinoNorm !== '' && $estadoRecibidoId) {
            return (int) $estadoRecibidoId;
        }

        if ($estadoAlmacenId) {
            return (int) $estadoAlmacenId;
        }

        if ($estadoRecibidoId) {
            return (int) $estadoRecibidoId;
        }

        return null;
    }

    protected function storeDevolucionImage(?TemporaryUploadedFile $image): ?string
    {
        if (!$image) {
            return null;
        }

        return StoredImage::fromUploadedFile($image);
    }

    protected function storeEntregaImage(?TemporaryUploadedFile $image): ?string
    {
        if (!$image) {
            return null;
        }

        return StoredImage::fromUploadedFile($image);
    }

    protected function resolveRegionalEstado(): array
    {
        $transitoId = $this->findEstadoId('TRANSITO');
        if ($transitoId) {
            return [
                'id' => $transitoId,
                'nombre' => 'TRANSITO',
            ];
        }

        // Compatibilidad para instalaciones con flujo antiguo.
        $enviadoId = $this->findEstadoId('ENVIADO');
        if ($enviadoId) {
            return [
                'id' => $enviadoId,
                'nombre' => 'ENVIADO',
            ];
        }

        // Compatibilidad con instalaciones antiguas que usaban "ENVIADOS".
        $enviadosLegacyId = $this->findEstadoId('ENVIADOS');
        if ($enviadosLegacyId) {
            return [
                'id' => $enviadosLegacyId,
                'nombre' => 'ENVIADOS',
            ];
        }

        return [
            'id' => null,
            'nombre' => null,
        ];
    }

    protected function resolveRegionalRecepcionEstado(): array
    {
        $enviadoId = $this->findEstadoId('ENVIADO');
        if ($enviadoId) {
            return [
                'id' => $enviadoId,
                'nombre' => 'ENVIADO',
            ];
        }

        $enviadosLegacyId = $this->findEstadoId('ENVIADOS');
        if ($enviadosLegacyId) {
            return [
                'id' => $enviadosLegacyId,
                'nombre' => 'ENVIADOS',
            ];
        }

        return [
            'id' => null,
            'nombre' => null,
        ];
    }

    protected function resolveRecibirRegionalEstadoIds(): array
    {
        return collect([
            $this->resolveRegionalRecepcionEstado()['id'] ?? null,
            $this->findEstadoId('TRANSITO'),
        ])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    protected function resolveVentanillaEstado(): array
    {
        $ventanillaEmsId = $this->findEstadoId('VENTANILLA EMS');
        if ($ventanillaEmsId) {
            return [
                'id' => $ventanillaEmsId,
                'nombre' => 'VENTANILLA EMS',
            ];
        }

        $ventanillaId = $this->findEstadoId('VENTANILLA');
        if ($ventanillaId) {
            return [
                'id' => $ventanillaId,
                'nombre' => 'VENTANILLA',
            ];
        }

        return [
            'id' => null,
            'nombre' => null,
        ];
    }

    protected function saveRemitenteData(): void
    {
        $carnet = trim((string) $this->carnet);
        if ($carnet === '') {
            return;
        }

        RemitenteEms::updateOrCreate(
            ['carnet' => $carnet],
            [
                'nombre_remitente' => trim((string) $this->nombre_remitente),
                'telefono_remitente' => trim((string) $this->telefono_remitente),
                'nombre_envia' => trim((string) $this->nombre_envia),
            ]
        );
    }

    protected function syncFormularioData(PaqueteEms $paquete): void
    {
        PaqueteEmsFormulario::updateOrCreate(
            ['paquete_ems_id' => $paquete->id],
            [
                'origen' => $this->origen,
                'tipo_correspondencia' => $this->tipo_correspondencia,
                'servicio_especial' => $this->servicio_especial,
                'contenido' => $this->contenido,
                'cantidad' => $this->cantidad,
                'peso' => $this->peso,
                'codigo' => $this->codigo,
                'precio' => $this->precio,
                'nombre_remitente' => $this->nombre_remitente,
                'nombre_envia' => $this->nombre_envia,
                'carnet' => $this->carnet,
                'telefono_remitente' => $this->telefono_remitente,
                'nombre_destinatario' => $this->nombre_destinatario,
                'telefono_destinatario' => $this->telefono_destinatario,
                'correo_electronico' => trim((string) $this->correo_electronico) !== '' ? trim((string) $this->correo_electronico) : null,
                'direccion' => $this->direccion,
                'referencia' => $this->referencia,
                'ciudad' => $this->normalizeDestinoNombre((string) $this->ciudad),
                'servicio_id' => $this->servicio_id ?: null,
                'destino_id' => $this->destino_id ?: null,
                'tarifario_id' => $this->tarifario_id ?: null,
            ]
        );
    }

    protected function applyPreregistroAutofill(string $codigo): void
    {
        if ($this->editingId) {
            return;
        }

        $codigo = $this->normalizePreregistroCode($codigo);
        $this->preregistro_codigo = $codigo;

        if ($codigo === '') {
            $this->preregistroAutofillMessage = '';
            return;
        }

        $preregistro = Preregistro::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('trim(upper(COALESCE(codigo_preregistro, \'\'))) = ?', [$codigo])
                    ->orWhereRaw('trim(upper(COALESCE(codigo_generado, \'\'))) = ?', [$codigo]);
            })
            ->first();

        if (!$preregistro) {
            $this->preregistroAutofillMessage = 'No existe un preregistro con ese codigo.';
            return;
        }

        if (strtoupper(trim((string) $preregistro->estado)) === 'VALIDADO') {
            $this->preregistroAutofillMessage = 'Ese preregistro ya fue validado y convertido en EMS.';
            return;
        }

        $this->origen = (string) $preregistro->origen;
        $this->tipo_correspondencia = '';
        $this->servicio_especial = '';
        // La observacion pertenece a la admision EMS y nunca debe recuperarse
        // desde un preregistro, incluso si el registro es antiguo.
        $this->observacion = '';
        $this->contenido = (string) $preregistro->contenido;
        $this->cantidad = (string) $preregistro->cantidad;
        // El peso se obtiene en Correos usando la balanza de admision.
        $this->peso = '';
        $this->nombre_remitente = (string) $preregistro->nombre_remitente;
        $this->nombre_envia = (string) ($preregistro->nombre_envia ?? '');
        $this->mostrar_empresa = trim((string) $this->nombre_envia) !== '';
        $this->carnet = (string) $preregistro->carnet;
        $this->telefono_remitente = preg_replace('/\D+/', '', (string) ($preregistro->telefono_remitente ?? '')) ?? '';
        $this->nombre_destinatario = (string) $preregistro->nombre_destinatario;
        $this->telefono_destinatario = preg_replace('/\D+/', '', (string) ($preregistro->telefono_destinatario ?? '')) ?? '';
        $this->correo_electronico = (string) ($preregistro->correo_electronico ?? '');
        $this->direccion = (string) $preregistro->direccion;
        $this->referencia = (string) ($preregistro->referencia ?? '');
        $this->ciudad = $this->normalizeDestinoNombre((string) $preregistro->ciudad);
        if ($preregistro->servicio_id) {
            $this->servicio_id = (string) $preregistro->servicio_id;
        }
        $this->destino_id = (string) $preregistro->destino_id;
        $this->auto_codigo = true;

        $this->refreshEmsState();
        $this->applyTarifarioMatch();

        if ($this->auto_codigo) {
            $this->codigo = $this->generateCodigo();
        }

        $this->preregistroAutofillMessage = 'Datos del preregistro ' . $codigo . ' cargados correctamente.';
    }

    protected function linkPreregistroToPaquete(PaqueteEms $paquete, int $userId): void
    {
        $codigo = $this->normalizePreregistroCode((string) $this->preregistro_codigo);
        if ($codigo === '' || !$paquete->exists || $userId <= 0) {
            return;
        }

        $preregistro = Preregistro::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('trim(upper(COALESCE(codigo_preregistro, \'\'))) = ?', [$codigo])
                    ->orWhereRaw('trim(upper(COALESCE(codigo_generado, \'\'))) = ?', [$codigo]);
            })
            ->lockForUpdate()
            ->first();

        if (!$preregistro || strtoupper(trim((string) $preregistro->estado)) === 'VALIDADO') {
            return;
        }

        $preregistro->update([
            'estado' => 'VALIDADO',
            'validado_por' => $userId,
            'validado_at' => now(),
            'paquete_ems_id' => (int) $paquete->id,
            'codigo_generado' => (string) $paquete->codigo,
        ]);
    }

    protected function normalizePreregistroCode(string $codigo): string
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return '';
        }

        if (preg_match('/^\d{1,8}$/', $codigo) === 1) {
            return 'PRE' . str_pad($codigo, 8, '0', STR_PAD_LEFT);
        }

        if (preg_match('/^PRE\d{1,8}$/', $codigo) === 1) {
            return 'PRE' . str_pad(substr($codigo, 3), 8, '0', STR_PAD_LEFT);
        }

        return $codigo;
    }

    protected function nextSpecialCodeForLoggedUser(): string
    {
        $prefix = $this->resolveSpecialCodePrefixForLoggedUser();
        $specialCodes = PaqueteEms::query()
            ->whereNotNull('cod_especial')
            ->where('cod_especial', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('cod_especial')
            ->merge(
                RecojoContrato::query()
                    ->whereNotNull('cod_especial')
                    ->where('cod_especial', 'like', $prefix . '%')
                    ->lockForUpdate()
                    ->pluck('cod_especial')
            )->merge(
                SolicitudCliente::query()
                    ->whereNotNull('cod_especial')
                    ->where('cod_especial', 'like', $prefix . '%')
                    ->lockForUpdate()
                    ->pluck('cod_especial')
            )->merge(
                PaqueteIntPostalShepper::query()
                    ->whereNotNull('cod_especial')
                    ->where('cod_especial', 'like', $prefix . '%')
                    ->lockForUpdate()
                    ->pluck('cod_especial')
            );

        if ($specialCodes->isEmpty()) {
            return $prefix . '00001';
        }

        $maxCorrelative = 0;
        foreach ($specialCodes as $specialCode) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d{5})$/', (string) $specialCode, $matches)) {
                $value = (int) $matches[1];
                if ($value > $maxCorrelative) {
                    $maxCorrelative = $value;
                }
            }
        }

        return $prefix . str_pad((string) ($maxCorrelative + 1), 5, '0', STR_PAD_LEFT);
    }

    protected function resolveSpecialCodePrefixForLoggedUser(): string
    {
        $user = Auth::user();
        $candidates = [
            strtoupper(trim((string) optional($user)->ciudad)),
            strtoupper(trim((string) optional($user)->name)),
            strtoupper(trim((string) $this->origen)),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }

            foreach (self::SPECIAL_CODE_PREFIX_BY_CITY as $key => $prefix) {
                if ($candidate === $key || str_contains($candidate, $key)) {
                    return $prefix;
                }
            }
        }

        return 'EMS';
    }

    protected function regionalEligibleEstadoIds(): array
    {
        $estadoIds = [
            $this->findEstadoId('SOLICITUD'),
            $this->findEstadoId('ALMACEN'),
            $this->findEstadoId('RECIBIDO'),
        ];

        return collect($estadoIds)
            ->filter(fn ($id) => !empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveCn33Destino(string $codEspecial): ?string
    {
        $codigoNormalizado = strtoupper(trim($codEspecial));
        if ($codigoNormalizado === '') {
            return null;
        }

        $sources = [
            [PaqueteEms::class, 'ciudad'],
            [RecojoContrato::class, 'destino'],
            [SolicitudCliente::class, 'ciudad'],
            [PaqueteInt::class, 'destino'],
            [PaqueteIntPostalShepper::class, 'destino'],
        ];

        foreach ($sources as [$model, $destinationColumn]) {
            $destino = $model::query()
                ->whereRaw('trim(upper(COALESCE(cod_especial, \'\'))) = ?', [$codigoNormalizado])
                ->whereNotNull($destinationColumn)
                ->whereRaw('trim(' . $destinationColumn . ") <> ''")
                ->orderBy('id')
                ->value($destinationColumn);

            $destino = trim((string) $destino);
            if ($destino !== '') {
                return strtoupper($destino);
            }
        }

        return null;
    }

    protected function isExistingCn33Code(string $codigo): bool
    {
        $codigoNormalizado = strtoupper(trim($codigo));
        $prefixes = array_values(array_unique(array_merge(
            array_values(self::SPECIAL_CODE_PREFIX_BY_CITY),
            ['EMS']
        )));
        $prefixPattern = implode('|', array_map(
            fn (string $prefix) => preg_quote($prefix, '/'),
            $prefixes
        ));

        if (preg_match('/^(?:' . $prefixPattern . ')\d{5}$/', $codigoNormalizado) !== 1) {
            return false;
        }

        return $this->resolveCn33Destino($codigoNormalizado) !== null;
    }

    protected function regionalMismatchItemsForSelection(
        array $idsEms,
        array $idsInt,
        array $idsContratos,
        array $idsSolicitudes,
        array $idsPostalShopper,
        string $regionalDestino,
        array $eligibleEstadoIds
    ): array {
        $targetDestino = strtoupper(trim($regionalDestino));
        if ($targetDestino === '') {
            return [];
        }

        $items = collect();

        if (!empty($idsEms)) {
            $emsItems = PaqueteEms::query()
                ->whereIn('id', $idsEms)
                ->whereIn('estado_id', $eligibleEstadoIds)
                ->get($this->paqueteEmsColumns(['id', 'codigo', 'ciudad']))
                ->map(function ($row) use ($targetDestino) {
                    $destino = strtoupper(trim((string) ($row->ciudad ?? '')));
                    if ($destino === '' || $destino === $targetDestino) {
                        return null;
                    }

                    return [
                        'type' => 'ems',
                        'id' => (int) $row->id,
                        'key' => $this->regionalObservationKey('ems', (int) $row->id),
                        'codigo' => (string) ($row->codigo ?: 'SIN CODIGO'),
                        'destino' => $destino,
                        'observacion' => (string) ($row->observacion ?? ''),
                    ];
                })
                ->filter();

            $items = $items->merge($emsItems);
        }

        if (!empty($idsInt)) {
            $intItems = PaqueteInt::query()
                ->whereIn('id', $idsInt)
                ->whereIn('estado_id', $eligibleEstadoIds)
                ->get(['id', 'codigo', 'destino'])
                ->map(function ($row) use ($targetDestino) {
                    $destino = strtoupper(trim((string) ($row->destino ?? '')));
                    if ($destino === '' || $destino === $targetDestino) {
                        return null;
                    }

                    return [
                        'type' => 'int',
                        'id' => (int) $row->id,
                        'key' => $this->regionalObservationKey('int', (int) $row->id),
                        'codigo' => (string) ($row->codigo ?: 'SIN CODIGO'),
                        'destino' => $destino,
                        'observacion' => '',
                    ];
                })
                ->filter();

            $items = $items->merge($intItems);
        }

        if (!empty($idsContratos)) {
            $contratoItems = RecojoContrato::query()
                ->whereIn('id', $idsContratos)
                ->whereIn('estados_id', $eligibleEstadoIds)
                ->get(['id', 'codigo', 'destino', 'observacion'])
                ->map(function ($row) use ($targetDestino) {
                    $destino = strtoupper(trim((string) ($row->destino ?? '')));
                    if ($destino === '' || $destino === $targetDestino) {
                        return null;
                    }

                    return [
                        'type' => 'contrato',
                        'id' => (int) $row->id,
                        'key' => $this->regionalObservationKey('contrato', (int) $row->id),
                        'codigo' => (string) ($row->codigo ?: 'SIN CODIGO'),
                        'destino' => $destino,
                        'observacion' => (string) ($row->observacion ?? ''),
                    ];
                })
                ->filter();

            $items = $items->merge($contratoItems);
        }

        if (!empty($idsSolicitudes)) {
            $solicitudItems = SolicitudCliente::query()
                ->whereIn('id', $idsSolicitudes)
                ->whereIn('estado_id', $eligibleEstadoIds)
                ->get(['id', 'codigo_solicitud', 'barcode', 'ciudad', 'observacion'])
                ->map(function ($row) use ($targetDestino) {
                    $destino = strtoupper(trim((string) ($row->ciudad ?? '')));
                    if ($destino === '' || $destino === $targetDestino) {
                        return null;
                    }

                    $codigo = (string) ($row->codigo_solicitud ?: ($row->barcode ?: 'SIN CODIGO'));

                    return [
                        'type' => 'solicitud',
                        'id' => (int) $row->id,
                        'key' => $this->regionalObservationKey('solicitud', (int) $row->id),
                        'codigo' => $codigo,
                        'destino' => $destino,
                        'observacion' => (string) ($row->observacion ?? ''),
                    ];
                })
                ->filter();

            $items = $items->merge($solicitudItems);
        }

        if (!empty($idsPostalShopper)) {
            $postalShopperItems = PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsPostalShopper)
                ->whereIn('estados_id', $eligibleEstadoIds)
                ->get(['id', 'codigo', 'destino', 'destino_original', 'observacion'])
                ->map(function ($row) use ($targetDestino) {
                    $destinoOriginal = trim((string) ($row->destino_original ?? ''));
                    $destino = strtoupper(trim($destinoOriginal !== ''
                        ? $destinoOriginal
                        : (string) ($row->destino ?? '')));
                    if ($destino === '' || $destino === $targetDestino) {
                        return null;
                    }

                    return [
                        'type' => 'postal-shopper',
                        'id' => (int) $row->id,
                        'key' => $this->regionalObservationKey('postal-shopper', (int) $row->id),
                        'codigo' => (string) ($row->codigo ?: 'SIN CODIGO'),
                        'destino' => $destino,
                        'observacion' => (string) ($row->observacion ?? ''),
                    ];
                })
                ->filter();

            $items = $items->merge($postalShopperItems);
        }

        return $items
            ->unique(fn ($item) => $item['key'] ?? (($item['codigo'] ?? '') . '|' . ($item['destino'] ?? '')))
            ->values()
            ->all();
    }

    protected function regionalMismatchItemsForContracts(array $ids, string $regionalDestino, int $estadoAlmacenId): array
    {
        $targetDestino = strtoupper(trim($regionalDestino));
        if ($targetDestino === '' || empty($ids)) {
            return [];
        }

        return RecojoContrato::query()
            ->whereIn('id', $ids)
            ->where('estados_id', (int) $estadoAlmacenId)
            ->get(['id', 'codigo', 'destino', 'observacion'])
            ->map(function ($row) use ($targetDestino) {
                $destino = strtoupper(trim((string) ($row->destino ?? '')));
                if ($destino === '' || $destino === $targetDestino) {
                    return null;
                }

                return [
                    'type' => 'contrato',
                    'id' => (int) $row->id,
                    'key' => $this->regionalObservationKey('contrato', (int) $row->id),
                    'codigo' => (string) ($row->codigo ?: 'SIN CODIGO'),
                    'destino' => $destino,
                    'observacion' => (string) ($row->observacion ?? ''),
                ];
            })
            ->filter()
            ->unique(fn ($item) => $item['key'] ?? (($item['codigo'] ?? '') . '|' . ($item['destino'] ?? '')))
            ->values()
            ->all();
    }

    protected function buildRegionalMismatchObservationInputs(array $items): array
    {
        return collect($items)
            ->mapWithKeys(function ($item) {
                $key = (string) ($item['key'] ?? '');
                if ($key === '') {
                    return [];
                }

                return [$key => (string) ($item['observacion'] ?? '')];
            })
            ->all();
    }

    protected function regionalObservationForItem(string $type, int $id): ?string
    {
        $key = $this->regionalObservationKey($type, $id);
        if (!array_key_exists($key, $this->regionalMismatchObservaciones)) {
            return null;
        }

        $value = trim((string) $this->regionalMismatchObservaciones[$key]);

        return $value !== '' ? mb_substr($value, 0, 1000) : null;
    }

    protected function regionalObservationKey(string $type, int $id): string
    {
        return strtolower(trim($type)) . '_' . $id;
    }

    protected function postalShopperObservationForReport(PaqueteIntPostalShepper $paquete): string
    {
        $parts = [];
        $destinoOriginal = strtoupper(trim((string) ($paquete->destino_original ?? '')));
        $observacion = trim((string) ($paquete->observacion ?? ''));

        if ($destinoOriginal !== '') {
            $parts[] = 'DESTINO ORIGINAL: ' . $destinoOriginal;
        }
        if ($observacion !== '') {
            $parts[] = $observacion;
        }

        return implode(' | ', $parts);
    }

    protected function paqueteEmsColumns(array $columns): array
    {
        if ($this->paquetesEmsHasObservacionColumn() && !in_array('observacion', $columns, true)) {
            $columns[] = 'observacion';
        }

        return $columns;
    }

    protected function paquetesEmsHasObservacionColumn(): bool
    {
        static $hasColumn = null;

        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn('paquetes_ems', 'observacion');
        }

        return $hasColumn;
    }

    protected function validateRegionalMismatchObservaciones(): bool
    {
        $valid = true;

        foreach ($this->regionalMismatchItems as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '') {
                continue;
            }

            if (trim((string) ($this->regionalMismatchObservaciones[$key] ?? '')) === '') {
                $this->addError('regionalMismatchObservaciones.' . $key, 'El campo es obligatorio.');
                $valid = false;
            }
        }

        if (!$valid) {
            session()->flash('error', 'Completa las observaciones obligatorias antes de enviar a regional.');
        }

        return $valid;
    }

    protected function prepareRegionalPesoZeroData(array $idsEms, array $idsInt = [], array $idsContratos = [], array $idsSolicitudes = [], array $idsPostalShopper = []): void
    {
        $items = collect();
        $existingInputs = collect($this->regionalPesoInputs ?? []);

        if (!empty($idsEms)) {
            $items = $items->merge(
                PaqueteEms::query()
                    ->whereIn('id', $idsEms)
                    ->where(function ($query) {
                        $query->whereNull('peso')
                            ->orWhere('peso', '<=', 0);
                    })
                    ->orderBy('id')
                    ->get(['id', 'codigo', 'peso'])
                    ->map(function (PaqueteEms $paquete) use ($existingInputs) {
                        $key = 'ems_' . (int) $paquete->id;

                        return [
                            'key' => $key,
                            'type' => 'ems',
                            'id' => (int) $paquete->id,
                            'codigo' => (string) ($paquete->codigo ?: 'SIN CODIGO'),
                            'peso' => (float) ($paquete->peso ?? 0),
                            'input' => $existingInputs->get($key, ''),
                        ];
                    })
            );
        }

        if (!empty($idsInt)) {
            $items = $items->merge(
                PaqueteInt::query()
                    ->whereIn('id', $idsInt)
                    ->where(function ($query) {
                        $query->whereNull('peso')
                            ->orWhere('peso', '<=', 0);
                    })
                    ->orderBy('id')
                    ->get(['id', 'codigo', 'peso'])
                    ->map(function (PaqueteInt $paqueteInt) use ($existingInputs) {
                        $key = 'int_' . (int) $paqueteInt->id;

                        return [
                            'key' => $key,
                            'type' => 'int',
                            'id' => (int) $paqueteInt->id,
                            'codigo' => (string) ($paqueteInt->codigo ?: 'SIN CODIGO'),
                            'peso' => (float) ($paqueteInt->peso ?? 0),
                            'input' => $existingInputs->get($key, ''),
                        ];
                    })
            );
        }

        if (!empty($idsContratos)) {
            $items = $items->merge(
                RecojoContrato::query()
                    ->whereIn('id', $idsContratos)
                    ->where(function ($query) {
                        $query->whereNull('peso')
                            ->orWhere('peso', '<=', 0);
                    })
                    ->orderBy('id')
                    ->get(['id', 'codigo', 'peso'])
                    ->map(function (RecojoContrato $contrato) use ($existingInputs) {
                        $key = 'contrato_' . (int) $contrato->id;

                        return [
                            'key' => $key,
                            'type' => 'contrato',
                            'id' => (int) $contrato->id,
                            'codigo' => (string) ($contrato->codigo ?: 'SIN CODIGO'),
                            'peso' => (float) ($contrato->peso ?? 0),
                            'input' => $existingInputs->get($key, ''),
                        ];
                    })
            );
        }

        if (!empty($idsSolicitudes)) {
            $items = $items->merge(
                SolicitudCliente::query()
                    ->whereIn('id', $idsSolicitudes)
                    ->where(function ($query) {
                        $query->whereNull('peso')
                            ->orWhere('peso', '<=', 0);
                    })
                    ->orderBy('id')
                    ->get(['id', 'codigo_solicitud', 'barcode', 'peso'])
                    ->map(function (SolicitudCliente $solicitud) use ($existingInputs) {
                        $key = 'solicitud_' . (int) $solicitud->id;
                        $codigo = $solicitud->codigo_solicitud ?: ($solicitud->barcode ?: 'SIN CODIGO');

                        return [
                            'key' => $key,
                            'type' => 'solicitud',
                            'id' => (int) $solicitud->id,
                            'codigo' => (string) $codigo,
                            'peso' => (float) ($solicitud->peso ?? 0),
                            'input' => $existingInputs->get($key, ''),
                        ];
                    })
            );
        }

        if (!empty($idsPostalShopper)) {
            $items = $items->merge(
                PaqueteIntPostalShepper::query()
                    ->whereIn('id', $idsPostalShopper)
                    ->where(function ($query) {
                        $query->whereNull('peso')
                            ->orWhere('peso', '<=', 0);
                    })
                    ->orderBy('id')
                    ->get(['id', 'codigo', 'peso'])
                    ->map(function (PaqueteIntPostalShepper $paquete) use ($existingInputs) {
                        $key = 'postal_shopper_' . (int) $paquete->id;

                        return [
                            'key' => $key,
                            'type' => 'postal_shopper',
                            'id' => (int) $paquete->id,
                            'codigo' => (string) ($paquete->codigo ?: 'SIN CODIGO'),
                            'peso' => (float) ($paquete->peso ?? 0),
                            'input' => $existingInputs->get($key, ''),
                        ];
                    })
            );
        }

        $this->regionalPesoZeroItems = $items->values()->all();
        $this->regionalPesoInputs = $items
            ->mapWithKeys(fn (array $item) => [$item['key'] => $item['input']])
            ->all();
    }

    protected function ensureRegionalZeroWeightResolved(array $idsEms, array $idsInt = [], array $idsContratos = [], array $idsSolicitudes = [], array $idsPostalShopper = []): bool
    {
        $this->prepareRegionalPesoZeroData($idsEms, $idsInt, $idsContratos, $idsSolicitudes, $idsPostalShopper);

        if (empty($this->regionalPesoZeroItems)) {
            return true;
        }

        $rules = [];
        $messages = [];

        foreach ($this->regionalPesoZeroItems as $item) {
            $key = (string) ($item['key'] ?? '');
            $codigo = (string) ($item['codigo'] ?? 'SIN CODIGO');

            if ($key === '') {
                continue;
            }

            $rules['regionalPesoInputs.' . $key] = 'required|numeric|min:0.001';
            $messages['regionalPesoInputs.' . $key . '.required'] = 'Debes asignar el peso para ' . $codigo . '.';
            $messages['regionalPesoInputs.' . $key . '.numeric'] = 'El peso para ' . $codigo . ' debe ser numerico.';
            $messages['regionalPesoInputs.' . $key . '.min'] = 'El peso para ' . $codigo . ' debe ser mayor a 0.';
        }

        $validated = $this->validate($rules, $messages);
        $pesos = collect($validated['regionalPesoInputs'] ?? [])
            ->mapWithKeys(fn ($peso, $key) => [$key => round((float) $peso, 3)]);

        try {
            DB::transaction(function () use ($pesos) {
                foreach ($this->regionalPesoZeroItems as $item) {
                    $key = (string) ($item['key'] ?? '');
                    $type = (string) ($item['type'] ?? '');
                    $id = (int) ($item['id'] ?? 0);
                    $peso = $pesos->get($key);

                    if ($key === '' || $id <= 0 || $peso === null || $peso <= 0) {
                        continue;
                    }

                    if ($type === 'ems') {
                        PaqueteEms::query()
                            ->whereKey($id)
                            ->update(['peso' => $peso]);

                        PaqueteEmsFormulario::query()
                            ->where('paquete_ems_id', $id)
                            ->update(['peso' => $peso]);

                        continue;
                    }

                    if ($type === 'int') {
                        PaqueteInt::query()
                            ->whereKey($id)
                            ->update(['peso' => $peso]);

                        continue;
                    }

                    if ($type === 'contrato') {
                        $contrato = RecojoContrato::query()
                            ->whereKey($id)
                            ->lockForUpdate()
                            ->first([
                                'id',
                                'empresa_id',
                                'peso',
                                'precio',
                                'tarifa_contrato_id',
                            ]);

                        if (!$contrato) {
                            continue;
                        }

                        $teniaTarifaAsignada = (int) ($contrato->tarifa_contrato_id ?? 0) > 0;
                        $contrato->peso = $peso;
                        $this->applyTarifaContratoPricing($contrato, $teniaTarifaAsignada);
                        continue;
                    }

                    if ($type === 'solicitud') {
                        $solicitud = SolicitudCliente::query()
                            ->whereKey($id)
                            ->lockForUpdate()
                            ->first([
                                'id',
                                'peso',
                                'precio',
                                'servicio_extra_id',
                                'destino_id',
                                'origen',
                                'pago_destinatario',
                                'paquete_muy_grande',
                                'recargo_volumen',
                            ]);

                        if (!$solicitud) {
                            continue;
                        }

                        try {
                            [$tarifario, $precio] = $this->resolveTarifarioTiktokerYPrecio(
                                (int) $solicitud->servicio_extra_id,
                                (string) $solicitud->origen,
                                (int) $solicitud->destino_id,
                                $peso,
                                (bool) $solicitud->pago_destinatario,
                                (bool) $solicitud->paquete_muy_grande,
                                (bool) $solicitud->recargo_volumen
                            );
                        } catch (\RuntimeException $exception) {
                            throw new \RuntimeException($key . '|' . $exception->getMessage());
                        }

                        $solicitud->peso = $peso;
                        $solicitud->precio = $precio;
                        $solicitud->tarifario_tiktoker_id = (int) $tarifario->id;
                        $solicitud->save();

                        continue;
                    }

                    if ($type === 'postal_shopper') {
                        PaqueteIntPostalShepper::query()
                            ->whereKey($id)
                            ->update(['peso' => $peso]);
                    }
                }
            });
        } catch (\RuntimeException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, '|')) {
                [$errorKey, $errorMessage] = explode('|', $message, 2);
                $this->addError('regionalPesoInputs.' . $errorKey, $errorMessage);
                return false;
            }

            throw $exception;
        }

        $this->prepareRegionalPesoZeroData(
            $this->selectedPaquetesAsInt(),
            $this->selectedContratosAsInt(),
            $this->selectedSolicitudesAsInt()
        );

        return empty($this->regionalPesoZeroItems);
    }

    protected function selectedPaquetesAsInt(): array
    {
        return collect($this->selectedPaquetes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function selectedContratosAsInt(): array
    {
        return collect($this->selectedContratos)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function selectedSolicitudesAsInt(): array
    {
        return collect($this->selectedSolicitudes)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function refreshRemitenteSugerencias(string $value): void
    {
        $term = trim($value);
        if ($term === '') {
            $this->remitenteSugerencias = [];
            $this->autofillMessage = '';
            return;
        }

        $this->remitenteSugerencias = RemitenteEms::query()
            ->where('carnet', 'like', '%' . $term . '%')
            ->orderBy('carnet')
            ->limit(10)
            ->pluck('carnet')
            ->unique()
            ->values()
            ->all();
    }

    protected function applyRegisteredRemitenteByCarnet(string $value): void
    {
        $carnet = trim($value);
        if ($carnet === '') {
            $this->autofillMessage = '';
            return;
        }

        $remitente = RemitenteEms::query()
            ->whereRaw('trim(upper(carnet)) = trim(upper(?))', [$carnet])
            ->orderByDesc('updated_at')
            ->first();

        if (!$remitente) {
            $this->autofillMessage = '';
            return;
        }

        $this->nombre_remitente = $remitente->nombre_remitente;
        $this->telefono_remitente = $remitente->telefono_remitente;
        $this->carnet = $remitente->carnet;
        $this->nombre_envia = $remitente->nombre_envia;
        $this->autofillMessage = 'Datos del remitente autocompletados por carnet.';

        $this->applyLastFormularioDataByCarnet($carnet);
    }

    protected function applyLastFormularioDataByCarnet(string $carnet): void
    {
        if ($this->editingId) {
            return;
        }

        $formulario = PaqueteEmsFormulario::query()
            ->whereRaw('trim(upper(carnet)) = trim(upper(?))', [$carnet])
            ->orderByDesc('updated_at')
            ->first();

        if (!$formulario) {
            return;
        }

        $this->tipo_correspondencia = (string) ($formulario->tipo_correspondencia ?? $this->tipo_correspondencia);
        $servicioEspecial = (string) ($formulario->servicio_especial ?? $this->servicio_especial);
        if (!$this->isCreateEms || in_array($servicioEspecial, self::CREATE_EMS_SPECIAL_SERVICES, true)) {
            $this->servicio_especial = $servicioEspecial;
        }
        $this->contenido = (string) ($formulario->contenido ?? $this->contenido);
        $this->cantidad = $formulario->cantidad ?? $this->cantidad;
        $this->peso = $formulario->peso ?? $this->peso;
        $this->nombre_destinatario = (string) ($formulario->nombre_destinatario ?? $this->nombre_destinatario);
        $this->telefono_destinatario = (string) ($formulario->telefono_destinatario ?? $this->telefono_destinatario);
        $this->direccion = (string) ($formulario->direccion ?? $this->direccion);
        $this->referencia = (string) ($formulario->referencia ?? $this->referencia);
        $this->ciudad = $this->normalizeDestinoNombre((string) ($formulario->ciudad ?? $this->ciudad));

        if (!empty($formulario->servicio_id)) {
            $this->servicio_id = (string) $formulario->servicio_id;
        }

        if (!empty($formulario->destino_id)) {
            $this->destino_id = (string) $formulario->destino_id;
        }

        $this->autofillMessage = 'Se recuperaron tambien los ultimos datos usados con ese carnet.';
        $this->applyTarifarioMatch();

        if ($this->auto_codigo) {
            $this->codigo = $this->generateCodigo();
        }
    }

    protected function resetRegionalIntRows(): void
    {
        $this->regionalIntRows = [[
            'codigo' => '',
            'peso' => '',
        ]];
    }

    protected function normalizeUpperOrNull(mixed $value): ?string
    {
        $normalized = trim((string) ($value ?? ''));
        $normalized = function_exists('mb_strtoupper') ? mb_strtoupper($normalized, 'UTF-8') : strtoupper($normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?: '';

        return $normalized !== '' ? $normalized : null;
    }

    protected function validatedRegionalIntRows(): ?array
    {
        if (!$this->showRegionalIntSection) {
            return [];
        }

        $rows = [];

        foreach ((array) $this->regionalIntRows as $row) {
            $codigo = strtoupper(trim((string) data_get($row, 'codigo')));
            $pesoRaw = trim((string) data_get($row, 'peso'));

            if ($codigo === '' && $pesoRaw === '') {
                continue;
            }

            if ($codigo === '' || $pesoRaw === '') {
                session()->flash('error', 'Completa codigo y peso en cada fila de paquetes INT.');
                return null;
            }

            $peso = (float) str_replace(',', '.', $pesoRaw);
            if ($peso <= 0) {
                session()->flash('error', 'El peso de los paquetes INT debe ser mayor a 0.');
                return null;
            }

            $rows[] = [
                'codigo' => $codigo,
                'peso' => $peso,
            ];
        }

        return $rows;
    }
}
