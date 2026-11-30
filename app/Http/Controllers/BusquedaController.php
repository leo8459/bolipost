<?php

namespace App\Http\Controllers;

use App\Models\Destino;
use App\Models\TrackingSubscription;
use App\Services\TrackingLocalEventRuleService;
use App\Services\TrackingProgressService;
use App\Services\SitraIpsClient;
use App\Services\ApiIntegracionTrackingClient;
use App\Support\CodigoContinuacionEvent;
use App\Support\CarteroEvent;
use App\Support\EncargadoEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class BusquedaController extends Controller
{
    private const TRACKING_CAPTCHA_SESSION_KEY = 'tracking_captcha';
    private const TRACKING_CAPTCHA_VERIFIED_UNTIL_SESSION_KEY = 'tracking_captcha_verified_until';
    private const TRACKING_CAPTCHA_VERIFIED_MINUTES = 5;
    private const LANDING_ANNOUNCEMENT_CACHE_KEY = 'landing_announcement_from_apiweb';
    private const LANDING_ANNOUNCEMENT_CACHE_MINUTES = 10;

    private const FUENTES_LOCALES = [
        ['tabla' => 'eventos_ems', 'servicio' => 'EMS'],
        ['tabla' => 'eventos_certi', 'servicio' => 'CERTI'],
        ['tabla' => 'eventos_contrato', 'servicio' => 'CONTRATO'],
        ['tabla' => 'eventos_ordi', 'servicio' => 'ORDI'],
        ['tabla' => 'eventos_tiktoker', 'servicio' => 'SOLICITUD'],
    ];

    public static function trackingLocalSources(): array
    {
        return self::FUENTES_LOCALES;
    }

    public function landing(Request $request): View
    {
        // Siempre generar uno nuevo al entrar a la landing para evitar
        // reutilizacion al volver con el boton "atras".
        $captcha = $this->refrescarCaptchaTracking($request);
        $captchaPublico = $this->formatearCaptchaPublico($captcha);

        return view('welcome', [
            'captchaPregunta' => $captcha['question'],
            'captchaChallenge' => $captchaPublico['challenge'],
            'landingAnnouncement' => $this->landingAnnouncement(),
            'landingNewsTicker' => $this->landingNewsTicker(),
            'preregistroDestinos' => $this->cachedPreregistroDestinos(),
            'preregistroCiudades' => [
                'LA PAZ',
                'SANTA CRUZ',
                'COBIJA',
                'TRINIDAD',
                'TARIJA',
                'SUCRE',
                'ORURO',
                'COCHABAMBA',
                'POTOSI',
            ],
        ]);
    }

    public function captchaTracking(Request $request): JsonResponse
    {
        $captcha = $this->refrescarCaptchaTracking($request);
        $captchaPublico = $this->formatearCaptchaPublico($captcha);

        return response()->json([
            'pregunta' => $captcha['question'],
            'challenge' => $captchaPublico['challenge'],
            'expires_at' => $captchaPublico['expires_at'],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function captchaTrackingPublico(): JsonResponse
    {
        $captcha = $this->generarCaptchaTracking();

        return response()
            ->json($this->formatearCaptchaPublico($captcha))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function mostrarTracking(Request $request): View|RedirectResponse
    {
        if ($captchaError = $this->validarCaptchaTracking($request)) {
            return redirect('/')
                ->with('tracking_error', $captchaError);
        }

        return $this->renderTrackingDetalle($request);
    }

    public function mostrarTrackingFirmado(Request $request): View|RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            $codigo = $request->query('codigo');
            $codigoPrefill = is_string($codigo)
                && preg_match('/^[A-Za-z0-9\/-]{1,50}$/', $codigo) === 1
                ? strtoupper($codigo)
                : '';

            return redirect()
                ->route('welcome')
                ->withInput(['codigo' => $codigoPrefill])
                ->with('tracking_error', 'El enlace del seguimiento venció o ya no es válido. Vuelve a buscar tu envío.');
        }

        // A valid temporary link is issued only after the public captcha passes.
        // Restore that verification in Bolipost's browser session so the
        // "Volver a buscar" form can submit without prompting again.
        $request->session()->put(
            self::TRACKING_CAPTCHA_VERIFIED_UNTIL_SESSION_KEY,
            now()->addMinutes(self::TRACKING_CAPTCHA_VERIFIED_MINUTES)->timestamp
        );

        return $this->renderTrackingDetalle($request);
    }

    public function consultarEventosTracking(Request $request): JsonResponse
    {
        if ($captchaError = $this->validarCaptchaTracking($request)) {
            return response()->json([
                'message' => $captchaError,
                'captcha' => $this->datosCaptchaTracking($request),
            ], 422);
        }

        return $this->responderEventosTracking($request);
    }

    public function consultarEventosTrackingPublico(Request $request): JsonResponse
    {
        return $this->responderEventosTracking($request);
    }

    public function autorizarTrackingPublico(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'captcha_answer' => ['required', 'string', 'max:20'],
            'captcha_challenge' => ['required', 'string'],
        ]);

        $codigo = $this->normalizeTrackingCode((string) $validated['codigo']);

        if (! $this->validarCaptchaPublico(
            (string) $validated['captcha_answer'],
            (string) $validated['captcha_challenge']
        )) {
            return response()->json([
                'message' => 'La verificacion de seguridad no es correcta.',
                'captcha' => $this->formatearCaptchaPublico($this->generarCaptchaTracking()),
            ], 422);
        }

        return response()->json([
            'codigo' => strtoupper($codigo),
            'redirect_url' => URL::temporarySignedRoute(
                'tracking.demo.signed',
                now()->addMinutes(self::TRACKING_CAPTCHA_VERIFIED_MINUTES),
                [
                    'codigo' => $codigo,
                    'tracking_source' => in_array($request->input('source'), ['frontweb_home', 'bolipost_home'], true)
                        ? $request->input('source')
                        : 'bolipost_home',
                ]
            ),
        ]);
    }

    private function responderEventosTracking(Request $request): JsonResponse
    {
        $codigo = $this->obtenerCodigoValidado($request);
        $resultado = $this->buscarEventosPorCodigo($codigo);
        $eventos = $resultado['eventos'];
        $this->enriquecerCiudadDestinoTracking($codigo, $eventos);
        $this->reportTrackingAnalytics($request, $codigo, $eventos, $resultado['fuente'], 'bolipost_home');

        if ($eventos->isEmpty()) {
            return response()->json([
                'tipo' => 'tracking_eventos',
                'filtro' => ['codigo' => $codigo],
                'existe_paquete' => false,
                'fuente' => $resultado['fuente'],
                'total_registros' => 0,
                'resultado' => [],
                'message' => 'No existe dicho paquete',
            ], 404);
        }

        $avisoPagoQr = $this->obtenerAvisoPagoQr($codigo, $eventos);

        return response()->json([
            'tipo' => 'tracking_eventos',
            'filtro' => ['codigo' => $codigo],
            'existe_paquete' => true,
            'fuente' => $resultado['fuente'],
            'total_registros' => $eventos->count(),
            'resultado' => $this->formatearEventosAgrupados($eventos),
            'aviso_pago_qr' => $avisoPagoQr,
        ]);
    }

    private function renderTrackingDetalle(Request $request): View|RedirectResponse
    {
        $codigo = $this->obtenerCodigoValidado($request);
        $resultado = $this->buscarEventosPorCodigo($codigo);
        $eventos = $resultado['eventos'];
        $this->enriquecerCiudadDestinoTracking($codigo, $eventos);

        // The homepage AJAX query already recorded Bolipost's own searches.
        // Frontweb and the result-page retry arrive directly here.
        if ($request->query('tracking_source') !== 'bolipost_home') {
            $source = $request->query('tracking_source') === 'frontweb_home'
                ? 'frontweb_home'
                : 'bolipost_retry';
            $this->reportTrackingAnalytics($request, $codigo, $eventos, $resultado['fuente'], $source);
        }

        if ($eventos->isEmpty()) {
            return redirect('/')
                ->with('tracking_error', 'Paquete no encontrado');
        }

        $progress = app(TrackingProgressService::class)->resolve(
            $eventos,
            (string) ($eventos->first()->servicio ?? 'EMS')
        );

        $avisoPagoQr = $this->obtenerAvisoPagoQr($codigo, $eventos, $progress);

        return view('tracking-demo', [
            'codigo' => strtoupper($codigo),
            'eventos' => $eventos,
            'ultimoEvento' => $eventos->first(),
            'fuenteTracking' => $resultado['fuente'],
            'trackingProgress' => $progress,
            'avisoPagoQr' => $avisoPagoQr,
            'landingAnnouncement' => $this->landingAnnouncement(),
            'landingNewsTicker' => $this->landingNewsTicker(),
            'preregistroDestinos' => $this->cachedPreregistroDestinos(),
            'preregistroCiudades' => [
                'LA PAZ',
                'SANTA CRUZ',
                'COBIJA',
                'TRINIDAD',
                'TARIJA',
                'SUCRE',
                'ORURO',
                'COCHABAMBA',
                'POTOSI',
            ],
        ]);
    }

    /**
     * Información de cobro al destinatario compartida por la web y la app móvil.
     * Se devuelve solo para envíos vigentes con importe final registrado.
     */
    private function obtenerAvisoPagoQr(string $codigo, Collection $eventos, ?array $progress = null): ?array
    {
        if (! Schema::hasTable('solicitud_clientes')) {
            return null;
        }

        $progress ??= app(TrackingProgressService::class)->resolve(
            $eventos,
            (string) ($eventos->first()->servicio ?? 'EMS')
        );
        $pasoPagoSolicitud = $progress['steps'][$progress['current_index']] ?? null;
        if (
            ! in_array($pasoPagoSolicitud, ['Expedicion', 'Ventanilla', 'Cartero'], true)
            || ($progress['is_cancelled'] ?? false)
            || ($progress['is_returning'] ?? false)
        ) {
            return null;
        }

        $solicitud = DB::table('solicitud_clientes')
            ->where(function ($query) use ($codigo): void {
                $query->whereRaw('TRIM(UPPER(COALESCE(codigo_solicitud, ?))) = ?', ['', strtoupper(trim($codigo))])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(barcode, ?))) = ?', ['', strtoupper(trim($codigo))]);
            })
            ->first(['forma_pago', 'pago_destinatario', 'precio']);

        $formaPago = mb_strtolower(trim((string) ($solicitud->forma_pago ?? '')));
        $porCobrar = $formaPago === 'destino'
            || ($formaPago === '' && (bool) ($solicitud->pago_destinatario ?? false));
        $importeFinal = is_numeric($solicitud->precio ?? null) ? (float) $solicitud->precio : 0.0;

        if (! $solicitud || ! $porCobrar || $importeFinal <= 0) {
            return null;
        }

        return [
            'etapa' => $pasoPagoSolicitud,
            'importe' => number_format($importeFinal, 2, ',', '.'),
        ];
    }

    private function obtenerCodigoValidado(Request $request): string
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9\/-]+$/'],
        ]);

        return $this->normalizeTrackingCode((string) $validated['codigo']);
    }

    private function reportTrackingAnalytics(Request $request, string $codigo, Collection $eventos, string $fuente, string $source): void
    {
        $endpoint = trim((string) env('APIWEB_ANALYTICS_COLLECT_URL', ''));
        if ($endpoint === '') {
            $cmsEndpoint = rtrim((string) env('SITE_CMS_HOME_API_URL', 'http://localhost/apiweb/public/api/site/pages/home'), '/');
            $endpoint = preg_replace('~/api/site/pages/home$~', '/api/analytics/collect', $cmsEndpoint) ?? '';
        }
        if ($endpoint === '') {
            return;
        }

        $status = $eventos->isNotEmpty() ? 'found' : 'not_found';
        $service = $eventos->first()?->servicio;
        if (! $service) {
            $service = $this->determinarServicio([], ['codigo' => $codigo], $codigo);
        }
        $visitor = hash('sha256', 'bolipost:' . (string) $request->ip() . ':' . (string) $request->userAgent());
        // Public tracking is stateless: do not create or read a Laravel session.
        // Reuse the anonymous visitor token for analytics' session field.
        $session = $visitor;
        $common = [
            'visitor_token' => $visitor,
            'session_token' => $session,
            'page_path' => '/trackingbo',
            'page_name' => 'Seguimiento de paquetes',
            'section_key' => 'tracking_form',
            'searched_term' => strtoupper($codigo),
        ];
        $metadata = ['service' => (string) $service, 'source' => $source, 'tracking_status' => $status];

        try {
            Http::connectTimeout(1)->timeout(2)->acceptJson()->post($endpoint, $common + [
                'event_name' => 'tracking_search',
                'label' => 'consulta_tracking',
                'metadata' => ['service' => (string) $service, 'source' => $source],
            ]);
            Http::connectTimeout(1)->timeout(2)->acceptJson()->post($endpoint, $common + [
                'event_name' => 'tracking_result',
                'label' => 'resultado_tracking',
                'metadata' => $metadata,
            ]);
        } catch (\Throwable $exception) {
            Log::notice('No se pudo enviar la analitica de tracking a APIWeb.', ['message' => $exception->getMessage()]);
        }
    }

    private function landingAnnouncement(): array
    {
        $payload = $this->fetchLandingPageFromApiweb();

        if (! is_array($payload)) {
            return $this->emptyLandingAnnouncement();
        }

        $announcementSection = collect(data_get($payload, 'sections', []))
            ->firstWhere('key', 'announcement_modal');

        if (! is_array($announcementSection)) {
            return $this->emptyLandingAnnouncement();
        }

        $settings = data_get($announcementSection, 'settings', []);
        $items = collect(data_get($announcementSection, 'items', []))
            ->map(function ($item, int $index) {
                $data = data_get($item, 'data', []);
                $posterImage = trim((string) data_get($data, 'poster_image', ''));

                if ($posterImage === '') {
                    return null;
                }

                return [
                    'key' => data_get($item, 'id') ?: data_get($data, 'title') ?: 'announcement-' . $index,
                    'poster_image' => $posterImage,
                    'poster_alt' => trim((string) data_get($data, 'poster_alt', '')),
                    'poster_title' => trim((string) data_get($data, 'poster_title', data_get($data, 'title', ''))),
                    'poster_caption' => trim((string) data_get($data, 'poster_caption', '')),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'enabled' => (bool) data_get($settings, 'enabled', false),
            'show_once' => (bool) data_get($settings, 'show_once', true),
            'storage_key' => trim((string) data_get($settings, 'storage_key', 'cb-home-announcement')),
            'modal_title' => trim((string) data_get($settings, 'modal_title', 'Mensaje informativo')),
            'close_label' => 'Cerrar aviso',
            'slides' => $items,
        ];
    }

    private function landingNewsTicker(): array
    {
        $payload = $this->fetchLandingPageFromApiweb();

        if (! is_array($payload)) {
            return [
                'label' => '',
                'items' => [],
            ];
        }

        $headerSection = collect(data_get($payload, 'sections', []))
            ->firstWhere('key', 'header');

        if (! is_array($headerSection)) {
            return [
                'label' => '',
                'items' => [],
            ];
        }

        $settings = data_get($headerSection, 'settings', []);
        $items = collect(data_get($settings, 'news_ticker_items', []))
            ->map(function ($item, int $index) {
                $title = trim((string) data_get($item, 'title', data_get($item, 'label', '')));
                $url = trim((string) data_get($item, 'url', ''));

                if ($title === '') {
                    return null;
                }

                return [
                    'key' => data_get($item, 'id') ?: 'ticker-' . $index,
                    'title' => $title,
                    'url' => $url,
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'label' => trim((string) data_get($settings, 'news_ticker_label', 'Novedades')),
            'items' => $items,
        ];
    }

    private function fetchLandingPageFromApiweb(): ?array
    {
        $endpoint = rtrim((string) env('SITE_CMS_HOME_API_URL', 'http://localhost/apiweb/public/api/site/pages/home'), '/');

        if ($endpoint === '') {
            return Cache::get(self::LANDING_ANNOUNCEMENT_CACHE_KEY);
        }

        try {
            $response = Http::withOptions([
                'verify' => filter_var(env('SITE_CMS_HOME_API_VERIFY_SSL', false), FILTER_VALIDATE_BOOL),
            ])
                ->timeout(10)
                ->acceptJson()
                ->get($endpoint);

            if ($response->successful()) {
                $payload = $response->json();

                if (is_array($payload)) {
                    Cache::put(
                        self::LANDING_ANNOUNCEMENT_CACHE_KEY,
                        $payload,
                        now()->addMinutes(self::LANDING_ANNOUNCEMENT_CACHE_MINUTES)
                    );

                    return $payload;
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('No se pudo cargar la portada CMS desde apiweb.', [
                'endpoint' => $endpoint,
                'message' => $exception->getMessage(),
            ]);
        }

        return Cache::get(self::LANDING_ANNOUNCEMENT_CACHE_KEY);
    }

    private function emptyLandingAnnouncement(): array
    {
        return [
            'enabled' => false,
            'show_once' => true,
            'storage_key' => 'cb-home-announcement',
            'modal_title' => 'Mensaje informativo',
            'close_label' => 'Cerrar aviso',
            'slides' => [],
        ];
    }

    private function validarCaptchaTracking(Request $request): ?string
    {
        $respuesta = trim((string) $request->input('captcha_answer', ''));
        $challenge = trim((string) $request->input('captcha_challenge', ''));

        // Si llega captcha desde el formulario, SIEMPRE se valida aunque
        // exista una verificacion previa en sesion.
        if ($challenge !== '' || $respuesta !== '') {
            if ($respuesta === '') {
                return 'Completa la verificacion de seguridad.';
            }

            if ($challenge !== '') {
                if (! $this->validarCaptchaPublico($respuesta, $challenge)) {
                    $this->refrescarCaptchaTracking($request);

                    return 'La verificacion de seguridad no es correcta.';
                }
            } else {
                $captcha = $request->session()->get(self::TRACKING_CAPTCHA_SESSION_KEY);

                if (!is_array($captcha) || !array_key_exists('answer', $captcha)) {
                    $this->refrescarCaptchaTracking($request);

                    return 'Completa la verificacion de seguridad.';
                }

                if (!hash_equals((string) $captcha['answer'], strtoupper($respuesta))) {
                    $this->refrescarCaptchaTracking($request);

                    return 'La verificacion de seguridad no es correcta.';
                }
            }

            $request->session()->put(
                self::TRACKING_CAPTCHA_VERIFIED_UNTIL_SESSION_KEY,
                now()->addMinutes(self::TRACKING_CAPTCHA_VERIFIED_MINUTES)->timestamp
            );
            $request->session()->forget(self::TRACKING_CAPTCHA_SESSION_KEY);

            return null;
        }

        // Sin captcha en el request (ej. redireccion al detalle), permite
        // continuar solo si ya fue verificado recientemente.
        if ($this->captchaTrackingYaFueVerificado($request)) {
            return null;
        }

        $captcha = $request->session()->get(self::TRACKING_CAPTCHA_SESSION_KEY);

        if (!is_array($captcha) || !array_key_exists('answer', $captcha)) {
            $this->refrescarCaptchaTracking($request);

            return 'Completa la verificacion de seguridad.';
        }

        return 'Completa la verificacion de seguridad.';
    }

    private function cachedPreregistroDestinos()
    {
        return Cache::remember('lookup:preregistro:destinos:v2', now()->addMinutes(30), function () {
            return Destino::query()->get()->sortBy('nombre_preregistro')->values();
        });
    }

    private function captchaTrackingYaFueVerificado(Request $request): bool
    {
        $verifiedUntil = (int) $request->session()->get(self::TRACKING_CAPTCHA_VERIFIED_UNTIL_SESSION_KEY, 0);

        return $verifiedUntil > now()->timestamp;
    }

    private function obtenerOCrearCaptchaTracking(Request $request): array
    {
        $captcha = $request->session()->get(self::TRACKING_CAPTCHA_SESSION_KEY);

        if (!is_array($captcha) || !array_key_exists('question', $captcha) || !array_key_exists('answer', $captcha)) {
            $captcha = $this->refrescarCaptchaTracking($request);
        }

        return $captcha;
    }

    private function refrescarCaptchaTracking(Request $request): array
    {
        $captcha = $this->generarCaptchaTracking();

        $request->session()->forget(self::TRACKING_CAPTCHA_VERIFIED_UNTIL_SESSION_KEY);
        $request->session()->put(self::TRACKING_CAPTCHA_SESSION_KEY, $captcha);

        return $captcha;
    }

    private function datosCaptchaTracking(Request $request): array
    {
        $captcha = $this->obtenerOCrearCaptchaTracking($request);
        $captchaPublico = $this->formatearCaptchaPublico($captcha);

        return [
            'pregunta' => $captcha['question'],
            'challenge' => $captchaPublico['challenge'],
            'expires_at' => $captchaPublico['expires_at'],
        ];
    }

    private function generarCaptchaTracking(): array
    {
        $caracteres = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codigo = '';

        for ($i = 0; $i < 5; $i++) {
            $codigo .= $caracteres[random_int(0, strlen($caracteres) - 1)];
        }

        return [
            'question' => $codigo,
            'answer' => $codigo,
        ];
    }

    private function formatearCaptchaPublico(array $captcha): array
    {
        $expiresAt = now()->addMinutes(self::TRACKING_CAPTCHA_VERIFIED_MINUTES)->timestamp;

        return [
            'pregunta' => $captcha['question'],
            'challenge' => Crypt::encryptString(json_encode([
                'answer' => $captcha['answer'],
                'expires_at' => $expiresAt,
            ], JSON_THROW_ON_ERROR)),
            'expires_at' => $expiresAt,
        ];
    }

    private function validarCaptchaPublico(string $answer, string $challenge): bool
    {
        try {
            $payload = json_decode(Crypt::decryptString($challenge), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            return false;
        }

        if (! is_array($payload)) {
            return false;
        }

        $expected = strtoupper(trim((string) ($payload['answer'] ?? '')));
        $expiresAt = (int) ($payload['expires_at'] ?? 0);
        $provided = strtoupper(trim($answer));

        if ($expected === '' || $provided === '' || $expiresAt <= now()->timestamp) {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    private function formatearEventosAgrupados(Collection $eventos): Collection
    {
        return $eventos
            ->groupBy('codigo')
            ->map(function (Collection $grupo, string $codigo) {
                return [
                    'codigo' => $codigo,
                    'total_eventos' => $grupo->count(),
                    'eventos' => $grupo->values(),
                ];
            })
            ->values();
    }

    private function buscarEventosPorCodigo(string $codigo): array
    {
        $eventosApi = collect();

        try {
            $eventosApi = $this->consultarEventosDesdeApi($codigo);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $eventosApi = $eventosApi
                ->merge(app(ApiIntegracionTrackingClient::class)->events($codigo))
                ->values();
        } catch (\Throwable $e) {
            report($e);
        }

        $eventosLocales = $this->consultarEventosLocales($codigo);

        $eventos = $this->ordenarEventosTracking(
            $eventosApi->merge($eventosLocales)->values()
        );

        if ($eventos->isNotEmpty()) {
            return [
                'eventos' => $eventos,
                'fuente' => $this->resolverFuenteTracking($eventosApi, $eventosLocales),
            ];
        }

        return [
            'eventos' => collect(),
            'fuente' => 'ninguna',
        ];
    }

    private function buscarCiudadDestinoPaquete(string $codigo): ?string
    {
        $opciones = [
            ['paquetes_ordi', 'ciudad'],
            ['paquetes_certi', 'cuidad'],
            ['paquetes_ems', 'ciudad'],
            ['paquetes_contrato', 'destino'],
            ['recojos', 'destino'],
            ['solicitud_clientes', 'ciudad'],
        ];

        foreach ($opciones as [$tabla, $columna]) {
            if (!Schema::hasTable($tabla)
                || !Schema::hasColumn($tabla, 'codigo')
                || !Schema::hasColumn($tabla, $columna)) {
                continue;
            }

            $ciudad = trim((string) DB::table($tabla)
                ->whereRaw('UPPER(TRIM(codigo)) = ?', [strtoupper(trim($codigo))])
                ->value($columna));

            if ($ciudad !== '') {
                return $ciudad;
            }
        }

        return null;
    }

    private function enriquecerCiudadDestinoTracking(string $codigo, Collection $eventos): void
    {
        if ($eventos->isEmpty()) {
            return;
        }

        // El endpoint de eventos puede responder solo "Bolivia" y la versión
        // desplegada de SITRA aún puede no incluir meta.destination_city.
        // Primero usamos un destino municipal ya conocido en Bolipost.
        $ciudadDestino = $this->buscarCiudadDestinoPaquete($codigo);
        if ($ciudadDestino === null) {
            $ciudadDestino = $eventos
                ->pluck('ciudad_destino')
                ->map(fn ($ciudad) => trim((string) $ciudad))
                ->first(fn (string $ciudad) => $ciudad !== '' && !in_array(
                    mb_strtolower($ciudad),
                    ['bo', 'bolivia', 'plurinational state of bolivia'],
                    true
                ));
        }

        // El local_id de IPS permite determinar la oficina de destino cuando
        // hay una liberación aduanera. No inferimos destino a partir de la
        // oficina actual: podría ser solo una escala en tránsito.
        $ultimoEvento = $eventos->first();
        $codigoEvento = (int) ($ultimoEvento->codigo_evento ?? $ultimoEvento->event_code ?? 0);
        if ($ciudadDestino === null && in_array($codigoEvento, [32, 34, 38, 75], true)) {
            try {
                $paqueteIps = app(SitraIpsClient::class)->package($codigo);
                $localId = strtoupper(trim((string) data_get($paqueteIps, 'package.local_id', '')));
                $ciudadDestino = config('tracking.local_id_destination_cities.' . $localId);
            } catch (\Throwable $exception) {
                // El historial sigue disponible aunque la consulta auxiliar de
                // IPS no responda; sin destino verificado no se marca recojo.
                report($exception);
            }
        }

        if (is_string($ciudadDestino) && trim($ciudadDestino) !== '') {
            $eventos->each(function ($evento) use ($ciudadDestino): void {
                $evento->ciudad_destino = $ciudadDestino;
            });
        }
    }

    private function consultarEventosDesdeApi(string $codigo): Collection
    {
        $codigo = $this->normalizeTrackingCode($codigo);
        ['base_url' => $baseUrl, 'token' => $token] = $this->resolveTrackingApiConfig();

        if ($codigo === '' || $baseUrl === '' || $token === '') {
            return collect();
        }

        $request = function (string $url, string $requestToken) use ($codigo) {
            return Http::connectTimeout(3)
                ->timeout((int) config('services.tracking_sqlserver.timeout', 15))
                ->withOptions([
                    'verify' => (bool) config('services.tracking_sqlserver.ssl_verify', false),
                ])
                ->acceptJson()
                ->withToken($requestToken)
                ->get($url, ['codigo' => $codigo]);
        };

        try {
            $response = $request($baseUrl, $token);
        } catch (\Throwable $primaryError) {
            // El SITRA local puede estar detenido durante desarrollo. En ese
            // caso usa el endpoint público configurado como respaldo, en vez
            // de convertir un fallo de conexión en “paquete inexistente”.
            $fallbackUrl = $this->resolveTrackingApiUrl(
                trim((string) config('services.tracking_sqlserver.fallback_base_url', ''))
            );
            $fallbackToken = $this->normalizarTokenBearer(
                trim((string) config('services.tracking_sqlserver.fallback_token', ''))
            );
            if ($fallbackUrl === '' || $fallbackToken === '' || $fallbackUrl === $baseUrl) {
                throw $primaryError;
            }
            Log::warning('API local de tracking no disponible; usando respaldo.', [
                'base_url' => $baseUrl,
                'fallback_url' => $fallbackUrl,
            ]);
            $response = $request($fallbackUrl, $fallbackToken);
        }

        if ($response->status() === 422) {
            Log::notice('Tracking externo rechazo el codigo por validacion.', [
                'codigo' => $codigo,
                'base_url' => $baseUrl,
            ]);

            return collect();
        }

        if (!$response->ok()) {
            $fallbackUrl = $this->resolveTrackingApiUrl(
                trim((string) config('services.tracking_sqlserver.fallback_base_url', ''))
            );
            $fallbackToken = $this->normalizarTokenBearer(
                trim((string) config('services.tracking_sqlserver.fallback_token', ''))
            );
            if ($fallbackUrl !== '' && $fallbackToken !== '' && $fallbackUrl !== $baseUrl) {
                $response = $request($fallbackUrl, $fallbackToken);
            }
            if (!$response->ok()) {
                throw new \RuntimeException('Error consultando API externa de tracking. HTTP ' . $response->status());
            }
        }

        $payload = $response->json();
        $eventosApi = collect(data_get($payload, 'eventos_locales', []))
            ->merge(data_get($payload, 'eventos_externos', []))
            ->values();

        return $this->ordenarEventosTracking(
            $eventosApi->map(fn ($item, $index) => $this->transformarEventoApi($item, $index, $codigo, $payload))
        );
    }

    private function resolveTrackingApiConfig(): array
    {
        $primaryBaseUrl = $this->resolveTrackingApiUrl(
            trim((string) config('services.tracking_sqlserver.base_url', ''))
        );
        $primaryToken = $this->normalizarTokenBearer(
            trim((string) config('services.tracking_sqlserver.token', ''))
        );

        if (! $this->trackingApiPointsToCurrentApp($primaryBaseUrl)) {
            return [
                'base_url' => $primaryBaseUrl,
                'token' => $primaryToken,
            ];
        }

        $fallbackBaseUrl = $this->resolveTrackingApiUrl(
            trim((string) config('services.tracking_sqlserver.fallback_base_url', ''))
        );
        $fallbackToken = $this->normalizarTokenBearer(
            trim((string) config('services.tracking_sqlserver.fallback_token', ''))
        );

        if ($fallbackBaseUrl !== '' && ! $this->trackingApiPointsToCurrentApp($fallbackBaseUrl)) {
            Log::warning('Tracking externo configurado hacia la misma app; usando fallback.', [
                'primary_base_url' => $primaryBaseUrl,
                'fallback_base_url' => $fallbackBaseUrl,
            ]);

            return [
                'base_url' => $fallbackBaseUrl,
                'token' => $fallbackToken,
            ];
        }

        return [
            'base_url' => $primaryBaseUrl,
            'token' => $primaryToken,
        ];
    }

    private function normalizarTokenBearer(string $token): string
    {
        $token = trim($token);

        if (str_starts_with(strtolower($token), 'bearer ')) {
            return trim(substr($token, 7));
        }

        return $token;
    }

    private function normalizeTrackingCode(string $codigo): string
    {
        $codigo = strtoupper(trim($codigo));
        $codigo = preg_replace('/[\s\/-]+/', '', $codigo) ?? $codigo;

        return trim($codigo);
    }

    private function resolveTrackingApiUrl(string $configuredUrl): string
    {
        if ($configuredUrl === '') {
            return '';
        }

        $parts = parse_url($configuredUrl);
        $path = trim((string) ($parts['path'] ?? ''));

        if ($path === '' || $path === '/') {
            return rtrim($configuredUrl, '/') . '/api/tracking/eventos';
        }

        if ($path === '/api/sqlserver/busqueda') {
            return preg_replace('#/api/sqlserver/busqueda$#', '/api/tracking/eventos', $configuredUrl) ?: $configuredUrl;
        }

        return $configuredUrl;
    }

    private function trackingApiPointsToCurrentApp(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        $target = parse_url($url);
        $current = parse_url((string) config('app.url', ''));

        if (! is_array($target) || ! is_array($current)) {
            return false;
        }

        $targetHost = strtolower((string) ($target['host'] ?? ''));
        $currentHost = strtolower((string) ($current['host'] ?? ''));
        $targetPort = (int) ($target['port'] ?? 80);
        $currentPort = (int) ($current['port'] ?? 80);

        if ($targetHost === '' || $currentHost === '') {
            return false;
        }

        return $targetHost === $currentHost && $targetPort === $currentPort;
    }

    private function transformarEventoApi(mixed $item, int $index, string $codigo, array $payload): object
    {
        $evento = is_array($item) ? $item : (array) $item;
        $office = trim((string) ($evento['office'] ?? ''));
        $nextOffice = trim((string) ($evento['nextOffice'] ?? ''));
        $detail = trim((string) ($evento['detail'] ?? ''));
        $paisOrigenIso2 = trim((string) (
            $evento['origin_country_code']
            ?? data_get($payload, 'meta.origin_country_code')
            ?? ''
        ));
        $paisDestinoIso2 = trim((string) (
            $evento['destination_country_code']
            ?? data_get($payload, 'meta.destination_country_code')
            ?? ''
        ));
        $paisOrigenNombre = trim((string) (
            $evento['origin_country_name']
            ?? data_get($payload, 'meta.origin_country_name')
            ?? data_get($payload, 'origen')
            ?? ''
        ));
        $paisDestinoNombre = trim((string) (
            $evento['destination_country_name']
            ?? data_get($payload, 'meta.destination_country_name')
            ?? data_get($payload, 'destino')
            ?? data_get($payload, 'pais_destino')
            ?? data_get($payload, 'country_destino')
            ?? ''
        ));
        $ciudadOrigen = trim((string) (
            $evento['ciudad_origen']
            ?? $evento['origen']
            ?? data_get($payload, 'origen')
            ?? ''
        ));
        $ciudadDestino = trim((string) (
            $evento['ciudad_destino']
            ?? $evento['destination_city']
            ?? data_get($payload, 'meta.destination_city')
            ?? $evento['destino']
            ?? data_get($payload, 'destino')
            ?? data_get($payload, 'pais_destino')
            ?? data_get($payload, 'country_destino')
            ?? data_get($payload, 'meta.destino')
            ?? data_get($payload, 'meta.pais_destino')
            ?? ''
        ));
        $nombreEvento = (string) (
            $evento['nombre_evento']
            ?? $evento['eventType']
            ?? $evento['evento']
            ?? $evento['descripcion_evento']
            ?? $evento['descripcion']
            ?? 'Evento de seguimiento'
        );
        $eventDateLocal = $evento['eventDateLocal'] ?? null;
        $eventDateUtc = $evento['eventDateUtc'] ?? null;
        $captureDateUtc = $evento['captureDateUtc'] ?? null;
        $createdAt = (string) (
            $evento['created_at']
            ?? $eventDateLocal
            ?? $eventDateUtc
            ?? $captureDateUtc
            ?? $evento['eventDate']
            ?? $evento['fecha_hora']
            ?? $evento['fecha_registro']
            ?? $evento['fecha']
            ?? now()->toDateTimeString()
        );

        // Convert IPS UTC values using that event's own local offset.
        $sourceTable = strtoupper(trim((string) ($evento['tabla_origen'] ?? $evento['origen_evento'] ?? '')));
        $timezoneLabel = null;
        if (! empty($eventDateUtc) || $sourceTable === 'IPS5DB') {
            try {
                $eventTimezone = 'UTC';
                $timezoneLabel = 'UTC';
                if (is_numeric($evento['eventLocalOffset'] ?? null)) {
                    $offsetMinutes = (int) round((float) $evento['eventLocalOffset'] * 60);
                    $offsetSign = $offsetMinutes < 0 ? '-' : '+';
                    $absoluteOffset = abs($offsetMinutes);
                    $eventTimezone = sprintf(
                        '%s%02d:%02d',
                        $offsetSign,
                        intdiv($absoluteOffset, 60),
                        $absoluteOffset % 60
                    );
                    $timezoneLabel = 'UTC'.$eventTimezone;
                }
                $createdAt = \Illuminate\Support\Carbon::parse($createdAt, 'UTC')
                    ->setTimezone($eventTimezone)
                    ->toIso8601String();
            } catch (\Throwable) {
                // Leave the source value available if it is not a parseable timestamp.
            }
        } elseif (! empty($captureDateUtc)) {
            $timezoneLabel = 'UTC · captura';
        } elseif (! empty($eventDateLocal)) {
            $timezoneLabel = 'Hora local del origen';
        }

        $timelineSortAt = (string) ($evento['eventDateUtc'] ?? $evento['captureDateUtc'] ?? $createdAt);
        $timestamp = strtotime($timelineSortAt);

        return (object) [
            'id' => $evento['id'] ?? null,
            'codigo' => $this->obtenerCodigoEvento($evento, $payload, $codigo),
            'evento_id' => $evento['evento_id'] ?? $evento['id_evento'] ?? null,
            'codigo_evento' => $evento['codigo_evento']
                ?? $evento['eventCode']
                ?? $evento['event_type_cd']
                ?? $evento['event_code']
                ?? $evento['event_tag']
                ?? $evento['eventTag']
                ?? null,
            'user_id' => $evento['user_id'] ?? null,
            'created_at' => $createdAt,
            'sort_at' => $timelineSortAt,
            'timezone_label' => $timezoneLabel,
            'delivery_mode' => $evento['delivery_mode'] ?? null,
            'updated_at' => $evento['updated_at'] ?? $createdAt,
            'nombre_evento' => $nombreEvento,
            'servicio' => $this->determinarServicio($evento, $payload, $codigo),
            'tabla_origen' => $evento['tabla_origen'] ?? $evento['origen_evento'] ?? 'api_sqlserver',
            'office' => $office,
            'next_office' => $nextOffice,
            'next_office_code' => $evento['next_office_code'] ?? null,
            'reason_code' => $evento['reason_code'] ?? null,
            'attempted_delivery_location' => trim((string) ($evento['attempted_delivery_location'] ?? '')) ?: null,
            'descripcion' => $detail !== '' ? $detail : null,
            'ciudad_origen' => $ciudadOrigen !== '' ? $ciudadOrigen : null,
            'ciudad_destino' => $ciudadDestino !== '' ? $ciudadDestino : null,
            'pais_origen_iso2' => $paisOrigenIso2 !== '' ? strtoupper($paisOrigenIso2) : null,
            'pais_destino_iso2' => $paisDestinoIso2 !== '' ? strtoupper($paisDestinoIso2) : null,
            'pais_origen_nombre' => $paisOrigenNombre !== '' ? $paisOrigenNombre : null,
            'pais_destino_nombre' => $paisDestinoNombre !== '' ? $paisDestinoNombre : null,
            'condition' => trim((string) ($evento['condition'] ?? '')),
            // Estado postal pertenece al envío completo, por eso se replica en
            // cada evento para que el motor de progreso pueda priorizarlo.
            'postal_status_cd' => $evento['postal_status_cd']
                ?? data_get($payload, 'codigo_estado_postal')
                ?? data_get($payload, 'meta.postal_status_cd'),
            'postal_status' => trim((string) (
                $evento['postal_status']
                ?? $evento['estado_postal']
                ?? data_get($payload, 'estado_postal')
                ?? data_get($payload, 'meta.postal_status_name')
                ?? ''
            )),
            '_sort_ts' => $timestamp !== false ? $timestamp : (PHP_INT_MAX - $index),
            '_sort_priority' => $this->calcularPrioridadEvento($nombreEvento),
        ];
    }

    private function extraerIso2DestinoDesdeRuta(string $texto): ?string
    {
        $raw = strtoupper(trim($texto));
        if ($raw === '') {
            return null;
        }

        // Regla prioritaria para cadenas de receptaculo/despacho:
        // [ORIGEN6][DESTINO6]...
        // Ej saliente: BOLPBBESMADB... => destino ES
        // Ej entrante: DEFRAABOLPBA... => destino BO (no internacional de salida)
        if (preg_match('/([A-Z0-9]{12,})/', $raw, $longTokenMatch)) {
            $token = (string) ($longTokenMatch[1] ?? '');
            if (strlen($token) >= 12) {
                $primerBloque = substr($token, 0, 6);
                $segundoBloque = substr($token, 6, 6);
                $origenIso = substr($primerBloque, 0, 2);
                $destinoIso = substr($segundoBloque, 0, 2);
                if ($origenIso === 'BO' && $destinoIso !== 'BO' && $this->nombrePaisDesdeIso2Simple($destinoIso) !== null) {
                    return $destinoIso;
                }
                if ($origenIso !== 'BO' && $destinoIso === 'BO') {
                    return 'BO';
                }
            }
        }

        // Captura codigos de oficina UPU incrustados (ej: ESMADB, BOLPBB) incluso dentro de cadenas largas
        // como receptaculos/despachos (ej: BOLPBBESMADBAEN60014...).
        preg_match_all('/(?=([A-Z]{2}[A-Z]{3}))/', $raw, $matches);
        $bloques = $matches[1] ?? [];
        $candidatos = array_map(static fn (string $bloque) => substr($bloque, 0, 2), $bloques);

        foreach ($candidatos as $iso2) {
            $iso2 = strtoupper((string) $iso2);
            if ($iso2 !== '' && $iso2 !== 'BO' && $this->nombrePaisDesdeIso2Simple($iso2) !== null) {
                return $iso2;
            }
        }

        return null;
    }

    private function extraerIso2OrigenDesdeRuta(string $texto): ?string
    {
        $raw = strtoupper(trim($texto));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-Z0-9]{12,})/', $raw, $longTokenMatch)) {
            $token = (string) ($longTokenMatch[1] ?? '');
            if (strlen($token) >= 12) {
                $primerBloque = substr($token, 0, 6);
                $origenIso = substr($primerBloque, 0, 2);
                if ($origenIso !== '' && $this->nombrePaisDesdeIso2Simple($origenIso) !== null) {
                    return $origenIso;
                }
            }
        }

        return null;
    }

    private function nombrePaisDesdeIso2Simple(?string $iso2): ?string
    {
        $iso2 = strtoupper(trim((string) $iso2));
        if ($iso2 === '') {
            return null;
        }

        return [
            'ES' => 'Spain',
            'AR' => 'Argentina',
            'BR' => 'Brazil',
            'CL' => 'Chile',
            'PE' => 'Peru',
            'US' => 'United States',
            'FR' => 'France',
            'DE' => 'Germany',
            'IT' => 'Italy',
            'GB' => 'United Kingdom',
            'CN' => 'China',
            'JP' => 'Japan',
            'KR' => 'South Korea',
            'MX' => 'Mexico',
            'CO' => 'Colombia',
            'UY' => 'Uruguay',
            'PY' => 'Paraguay',
            'EC' => 'Ecuador',
            'VE' => 'Venezuela',
        ][$iso2] ?? null;
    }

    private function obtenerCodigoEvento(array $evento, array $payload, string $codigoDefault): string
    {
        $codigoEvento = trim((string) ($evento['codigo'] ?? ''));
        if ($codigoEvento !== '') {
            return $codigoEvento;
        }

        $codigoExterno = trim((string) ($evento['mailitM_FID'] ?? ''));
        if ($codigoExterno !== '') {
            return $codigoExterno;
        }

        return (string) ($payload['codigo'] ?? $codigoDefault);
    }

    private function consultarEventosLocales(string $codigo): Collection
    {
        $queries = collect(self::FUENTES_LOCALES)
            ->filter(fn (array $fuente) => Schema::hasTable($fuente['tabla']))
            ->map(fn (array $fuente) => $this->construirConsultaEventosLocales($fuente, $codigo))
            ->values();

        if ($queries->isEmpty()) {
            return collect();
        }

        $union = $queries->shift();
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        $eventos = DB::query()
            ->fromSub($union, 'tracking')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $this->aplicarReglasEventosLocales($eventos);
    }

    private function aplicarReglasEventosLocales(Collection $eventos): Collection
    {
        /** @var TrackingLocalEventRuleService $ruleService */
        $ruleService = app(TrackingLocalEventRuleService::class);

        return $eventos
            ->map(function (object $evento) use ($ruleService) {
                $nombreVisible = $ruleService->present(
                    isset($evento->nombre_evento) ? (string) $evento->nombre_evento : '',
                    isset($evento->tabla_origen) ? (string) $evento->tabla_origen : '',
                    $evento->evento_id ?? null
                );

                if ($nombreVisible === null) {
                    return null;
                }

                $evento->nombre_evento = $nombreVisible;

                return $evento;
            })
            ->filter()
            ->values();
    }

    private function ordenarEventosTracking(Collection $eventos): Collection
    {
        return $eventos
            ->values()
            ->filter(function ($evento) use ($eventos) {
                // Un registro interno de entrega puede quedar desfasado frente
                // al evento oficial de IPS. Si existe una entrega oficial
                // posterior, no mostramos el registro interno duplicado.
                $nombre = mb_strtolower(trim((string) ($evento->nombre_evento ?? '')));
                $esEntregaInterna = in_array((string) ($evento->tabla_origen ?? ''), array_column(self::FUENTES_LOCALES, 'tabla'), true)
                    && str_contains($nombre, 'paquete entregado exitosamente');

                if (! $esEntregaInterna) {
                    $codigo = (int) ($evento->codigo_evento ?? 0);
                    if ($codigo !== 1) {
                        return true;
                    }

                    // La admisión genérica suele repetirse cuando IPS registra
                    // inmediatamente la recepción en la oficina de origen.
                    // Conservamos el evento posterior, que aporta la ubicación.
                    $fecha = strtotime((string) ($evento->created_at ?? '')) ?: 0;
                    $dia = substr((string) ($evento->created_at ?? ''), 0, 10);
                    return ! $eventos->contains(function ($otro) use ($fecha, $dia) {
                        $otroCodigo = (int) ($otro->codigo_evento ?? 0);
                        $otraFechaTexto = (string) ($otro->created_at ?? '');
                        $otraFecha = strtotime($otraFechaTexto) ?: 0;
                        return $otroCodigo === 3
                            && substr($otraFechaTexto, 0, 10) === $dia
                            && $otraFecha > $fecha;
                    });
                }

                $fechaInterna = strtotime((string) ($evento->created_at ?? '')) ?: 0;
                return ! $eventos->contains(function ($otro) use ($fechaInterna) {
                    $codigo = (int) ($otro->codigo_evento ?? 0);
                    $fecha = strtotime((string) ($otro->created_at ?? '')) ?: 0;
                    return in_array($codigo, [37, 1250], true) && $fecha > $fechaInterna;
                });
            })
            ->map(function ($evento, int $index) {
                $item = (object) $evento;
                $createdAt = (string) ($item->created_at ?? '');
                $nombreEventoBase = trim((string) ($item->nombre_evento ?? ''));
                $nombreEventoBase = CodigoContinuacionEvent::nombreMostrado(
                    $nombreEventoBase,
                    $item->codigo_relacionado ?? null
                );
                // Public tracking must describe the shipment state without exposing the operator name.
                $nombreEventoBase = trim($nombreEventoBase) === EncargadoEvent::CANCELADO
                    ? 'Envio cancelado.'
                    : EncargadoEvent::nombreMostrado(
                        $nombreEventoBase,
                        $item->detalle_evento ?? null
                    );
                $nombreEventoBase = CarteroEvent::nombreMostrado(
                    $nombreEventoBase,
                    $item->detalle_evento ?? null
                );
                $nombreEventoBase = preg_replace('/Asignado a CARTERO por .*? a .*?(?=\s*-\s*|$)/iu', 'Asignado a cartero', $nombreEventoBase) ?? $nombreEventoBase;
                $nombreEventoBase = preg_replace('/\s*por\s+[^-]+?\s+a\s+[^-]+?(?=\s*-\s*|$)/iu', '', $nombreEventoBase) ?? $nombreEventoBase;
                $timestamp = strtotime((string) ($item->sort_at ?? $createdAt));

                $item->_sort_ts = $timestamp !== false ? $timestamp : (PHP_INT_MAX - $index);
                $item->_sort_priority = $this->calcularPrioridadEvento($nombreEventoBase);
                $item->_sort_id = (int) ($item->id ?? 0);
                // El lugar pertenece a este registro histórico y no forma
                // parte del estado actual. Se muestra debajo como “Dónde
                // está” para no dar a entender que el paquete sigue allí.
                $item->nombre_evento = $nombreEventoBase;

                return $item;
            })
            // SITRA puede entregar el mismo escaneo desde IPS5Db y EDI. Para
            // el público es un solo evento cuando coinciden código, fecha,
            // nombre y oficina, aunque tengan identificadores internos distintos.
            ->unique(function (object $evento) {
                return implode('|', [
                    (string) ($evento->codigo_evento ?? ''),
                    // La interfaz muestra precisión al minuto; agrupa también
                    // capturas duplicadas con segundos distintos dentro del mismo minuto.
                    substr((string) ($evento->created_at ?? ''), 0, 16),
                    mb_strtolower(trim((string) ($evento->nombre_evento ?? ''))),
                    mb_strtolower(trim((string) ($evento->office ?? ''))),
                ]);
            })
            ->sort(function ($a, $b) {
                $ts = ((int) ($b->_sort_ts ?? 0)) <=> ((int) ($a->_sort_ts ?? 0));
                if ($ts !== 0) {
                    return $ts;
                }

                $priority = ((int) ($b->_sort_priority ?? 0)) <=> ((int) ($a->_sort_priority ?? 0));
                if ($priority !== 0) {
                    return $priority;
                }

                return ((int) ($b->_sort_id ?? 0)) <=> ((int) ($a->_sort_id ?? 0));
            })
            ->map(function (object $evento) {
                unset($evento->_sort_ts, $evento->_sort_priority, $evento->_sort_id);

                return $evento;
            })
            ->values();
    }

    private function concatenarEventoConLugar(string $nombreEvento, object $evento): string
    {
        $nombreEvento = trim($nombreEvento);
        if ($nombreEvento === '') {
            return $nombreEvento;
        }

        $lugar = $this->resolverLugarEvento($evento);
        if ($lugar === '') {
            return $nombreEvento;
        }
        $lugarNormalizadoRaw = mb_strtolower(trim($lugar));
        if (str_starts_with($lugarNormalizadoRaw, 'paÃ­s origen:')
            || str_starts_with($lugarNormalizadoRaw, 'pais origen:')) {
            return $nombreEvento;
        }

        $nombreNormalizado = mb_strtolower(trim($nombreEvento));
        $lugarNormalizado = mb_strtolower(trim($lugar));

        if ($nombreNormalizado === $lugarNormalizado || str_contains($nombreNormalizado, ' - '.$lugarNormalizado)) {
            return $nombreEvento;
        }

        // Cuando el lugar es un país, una preposición hace que el mensaje
        // resulte natural ("... en Estados Unidos"). Para oficinas
        // conservamos el separador que permite identificar el código postal.
        $lugarEsPais = preg_match('/^(?:Estados Unidos|Reino Unido|Bolivia|Brasil|Canad[aá]|Chile|Colombia|Ecuador|Espa[ñn]a|Francia|Alemania|Italia|Jap[oó]n|China|M[eé]xico|Per[uú]|Argentina|Paraguay|Uruguay|Venezuela|Suiza|B[eé]lgica)$/iu', $lugar) === 1;

        return $lugarEsPais
            ? $nombreEvento.' en '.$lugar
            : $nombreEvento.' - '.$lugar;
    }

    private function resolverLugarEvento(object $evento): string
    {
        $candidatos = [
            $evento->office ?? null,
            $evento->ciudad_evento ?? null,
            $evento->ciudad_origen ?? null,
            $evento->ciudad_destino ?? null,
            $evento->next_office ?? null,
        ];

        foreach ($candidatos as $valor) {
            $texto = trim((string) $valor);
            if ($texto !== '') {
                return $texto;
            }
        }

        return '';
    }

    private function resolverFuenteTracking(Collection $eventosApi, Collection $eventosLocales): string
    {
        if ($eventosApi->isNotEmpty() && $eventosLocales->isNotEmpty()) {
            return 'mixta';
        }

        if ($eventosApi->isNotEmpty()) {
            return 'api';
        }

        if ($eventosLocales->isNotEmpty()) {
            return 'local';
        }

        return 'ninguna';
    }

    private function construirConsultaEventosLocales(array $fuente, string $codigo)
    {
        $query = DB::table($fuente['tabla'] . ' as ee')
            ->leftJoin('eventos as e', 'e.id', '=', 'ee.evento_id')
            ->leftJoin('users as uev', 'uev.id', '=', 'ee.user_id');

        if (
            $fuente['tabla'] === 'eventos_contrato'
            && Schema::hasTable('paquetes_contrato')
            && Schema::hasColumn('paquetes_contrato', 'codigo_madre')
        ) {
            $query->where(function ($sub) use ($codigo) {
                $sub->whereRaw('TRIM(UPPER(ee.codigo)) = TRIM(UPPER(?))', [$codigo])
                    ->orWhereIn('ee.codigo', function ($childQuery) use ($codigo) {
                        $childQuery->select('codigo')
                            ->from('paquetes_contrato')
                            ->whereRaw('TRIM(UPPER(codigo_madre)) = TRIM(UPPER(?))', [$codigo]);
                    });
            });
        } else {
            $query->whereRaw('TRIM(UPPER(ee.codigo)) = TRIM(UPPER(?))', [$codigo]);
        }

        $select = [
            'ee.id',
            'ee.codigo',
            'ee.evento_id',
            'ee.user_id',
            'ee.created_at',
            'ee.updated_at',
            'e.nombre_evento',
            Schema::hasColumn($fuente['tabla'], 'codigo_relacionado')
                ? 'ee.codigo_relacionado'
                : DB::raw('NULL as codigo_relacionado'),
            Schema::hasColumn($fuente['tabla'], 'detalle_evento')
                ? 'ee.detalle_evento'
                : DB::raw('NULL as detalle_evento'),
            DB::raw("'" . $fuente['servicio'] . "' as servicio"),
            DB::raw("'" . $fuente['tabla'] . "' as tabla_origen"),
            DB::raw('NULL as office'),
            DB::raw('NULL as next_office'),
            DB::raw('NULL as condition'),
            DB::raw("NULLIF(TRIM(uev.ciudad), '') as ciudad_evento"),
        ];

        if ($fuente['tabla'] === 'eventos_ems') {
            $query->leftJoin('paquetes_ems as p', 'p.codigo', '=', 'ee.codigo');
            $select[] = DB::raw('p.origen as ciudad_origen');
            $select[] = DB::raw('p.ciudad as ciudad_destino');
        } elseif ($fuente['tabla'] === 'eventos_certi') {
            $query->leftJoin('paquetes_certi as p', 'p.codigo', '=', 'ee.codigo');
            $select[] = DB::raw("(SELECT u.ciudad FROM eventos_certi ec LEFT JOIN users u ON u.id = ec.user_id WHERE ec.codigo = ee.codigo ORDER BY ec.created_at ASC, ec.id ASC LIMIT 1) as ciudad_origen");
            $select[] = DB::raw('p.cuidad as ciudad_destino');
        } elseif ($fuente['tabla'] === 'eventos_ordi') {
            $query->leftJoin('paquetes_ordi as p', 'p.codigo', '=', 'ee.codigo');
            $select[] = DB::raw("(SELECT u.ciudad FROM eventos_ordi eo LEFT JOIN users u ON u.id = eo.user_id WHERE eo.codigo = ee.codigo ORDER BY eo.created_at ASC, eo.id ASC LIMIT 1) as ciudad_origen");
            $select[] = DB::raw('p.ciudad as ciudad_destino');
        } elseif ($fuente['tabla'] === 'eventos_tiktoker' && Schema::hasTable('solicitud_clientes')) {
            $query->leftJoin('solicitud_clientes as p', function ($join) {
                $join->on(
                    DB::raw('TRIM(UPPER(ee.codigo))'),
                    '=',
                    DB::raw("TRIM(UPPER(COALESCE(NULLIF(TRIM(p.codigo_solicitud), ''), NULLIF(TRIM(p.barcode), ''), '')))")
                );
            });
            $select[] = DB::raw("(SELECT u.ciudad FROM eventos_tiktoker et LEFT JOIN users u ON u.id = et.user_id WHERE et.codigo = ee.codigo ORDER BY et.created_at ASC, et.id ASC LIMIT 1) as ciudad_origen");
            $select[] = DB::raw('p.ciudad as ciudad_destino');
        } elseif ($fuente['tabla'] === 'eventos_contrato' && Schema::hasTable('paquetes_contrato')) {
            $query->leftJoin('paquetes_contrato as p', 'p.codigo', '=', 'ee.codigo');
            $select[] = DB::raw("(COALESCE((SELECT NULLIF(TRIM(u.ciudad), '') FROM eventos_contrato ec LEFT JOIN users u ON u.id = ec.user_id WHERE ec.codigo = ee.codigo ORDER BY ec.created_at ASC, ec.id ASC LIMIT 1), NULLIF(TRIM(p.origen), ''))) as ciudad_origen");
            $select[] = DB::raw('NULLIF(TRIM(p.destino), \'\') as ciudad_destino');
        } elseif ($fuente['tabla'] === 'eventos_contrato' && Schema::hasTable('recojos')) {
            // Compatibilidad con bases antiguas antes del rename a paquetes_contrato.
            $query->leftJoin('recojos as r', 'r.codigo', '=', 'ee.codigo');
            $select[] = DB::raw("(COALESCE((SELECT NULLIF(TRIM(u.ciudad), '') FROM eventos_contrato ec LEFT JOIN users u ON u.id = ec.user_id WHERE ec.codigo = ee.codigo ORDER BY ec.created_at ASC, ec.id ASC LIMIT 1), NULLIF(TRIM(r.origen), ''))) as ciudad_origen");
            $select[] = DB::raw('NULLIF(TRIM(r.destino), \'\') as ciudad_destino');
        } else {
            $select[] = DB::raw('NULL as ciudad_origen');
            $select[] = DB::raw('NULL as ciudad_destino');
        }

        return $query->select($select);
    }

    private function calcularPrioridadEvento(string $nombreEvento): int
    {
        $texto = mb_strtolower($nombreEvento);

        return match (true) {
            str_contains($texto, 'entregado exitosamente') => 100,
            str_contains($texto, 'intento fallido') => 90,
            str_contains($texto, 'listo para entregar') => 80,
            str_contains($texto, 'devoluci') => 70,
            str_contains($texto, 'camino a ubicaci') => 60,
            str_contains($texto, 'oficina de tr') => 50,
            str_contains($texto, 'aduana del paquete registrada') => 40,
            str_contains($texto, 'send item to customs') => 30,
            str_contains($texto, 'saca de env') => 20,
            str_contains($texto, 'recibido del cliente') => 10,
            default => 0,
        };
    }

    private function determinarServicio(array $evento, array $payload, string $codigoDefault): string
    {
        $candidatos = [
            $payload['servicio'] ?? null,
            $payload['tipo_servicio'] ?? null,
            $payload['service'] ?? null,
            $payload['service_type'] ?? null,
            $evento['servicio'] ?? null,
            $evento['tipo_servicio'] ?? null,
            $evento['service'] ?? null,
            $evento['service_type'] ?? null,
        ];

        foreach ($candidatos as $valor) {
            $servicio = strtoupper(trim((string) $valor));
            if ($servicio !== '') {
                return $servicio;
            }
        }

        $codigo = trim((string) ($evento['mailitM_FID'] ?? ''));
        if ($codigo === '') {
            $codigo = trim((string) ($payload['codigo'] ?? $codigoDefault));
        }

        $codigo = strtoupper($codigo);

        if (preg_match('/^R[A-Z]\d{9}[A-Z]{2}$/', $codigo) === 1) {
            return 'CERTIFICADAS';
        }

        if (preg_match('/^E[A-Z]\d{9}[A-Z]{2}$/', $codigo) === 1) {
            return 'EMS';
        }

        return 'TRACKING';
    }

    public function subscribe(Request $request)
{
    $data = $request->validate([
        'codigo' => ['required', 'size:13'],
        'fcm_token' => ['required', 'string'],
        'package_name' => ['nullable', 'string', 'max:120'],
    ]);

    $sub = TrackingSubscription::firstOrNew([
        'codigo' => $data['codigo'],
        'fcm_token' => $data['fcm_token'],
    ]);

    // guardar/actualizar nombre siempre que venga
    if (array_key_exists('package_name', $data) && $data['package_name'] !== null) {
        $sub->package_name = trim($data['package_name']);
    }

    if (!$sub->exists) {
        $sub->last_sig = null; // se llena en el cron
    }

    $sub->save();

    return response()->json(['ok' => true]);
}

public function unsubscribe(Request $request)
{
    $data = $request->validate([
        'codigo' => ['required', 'size:13'],
        'fcm_token' => ['required', 'string'],
    ]);

    TrackingSubscription::where('codigo', $data['codigo'])
        ->where('fcm_token', $data['fcm_token'])
        ->delete();

    return response()->json(['ok' => true]);
}

}
