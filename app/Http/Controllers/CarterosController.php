<?php

namespace App\Http\Controllers;

use App\Mail\PaqueteEmsDistribucionMail;
use App\Models\AppSetting;
use App\Models\Cartero;
use App\Models\CarteroAssignmentReport;
use App\Models\Estado;
use App\Models\Evento;
use App\Models\PaqueteCerti;
use App\Models\PaqueteEms;
use App\Models\PaqueteOrdi;
use App\Models\PaqueteIntPostalShepper;
use App\Models\Recojo as RecojoContrato;
use App\Models\SolicitudCliente;
use App\Models\User;
use App\Support\CarteroEvent;
use App\Support\ChasquiCartero;
use App\Support\StoredImage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CarterosController extends Controller
{
    private const EVENTO_ID_PAQUETE_CAMINO_ENTREGA_FISICA = 184;

    private const EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE = 316;

    private const EVENTO_ID_INTENTO_FALLIDO_ENTREGA = 315;

    private const EVENTO_DESASIGNAR_CARTERO = 'Quitar cartero. Paquete devuelto a estado anterior desde Carteros Asignados.';

    private const RETURN_TO_WINDOW_OBSERVATIONS = [
        'DESCONOCIDO',
        'SE MUDO',
        'DIRECCION INSUFICIENTE',
        'SE AUSENTO',
        'RECHAZADO',
        'NO RECLAMADO',
        'NOTIFICADO',
    ];

    private const DISTRIBUTION_ASSIGNEE_ROLES = ChasquiCartero::ROLES;

    private const DEPARTMENT_CAPITALS = [
        'COCHABAMBA',
        'LA PAZ',
        'ORURO',
        'POTOSI',
        'SANTA CRUZ',
        'SUCRE',
        'TARIJA',
        'TRINIDAD',
        'COBIJA',
    ];

    public function distribucion()
    {
        return view('carteros.distribucion');
    }

    public function asignados()
    {
        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $carteroIds = Cartero::query()
            ->where('id_estados', $estadoCarteroId)
            ->whereNotNull('id_user')
            ->pluck('id_user')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $carterosAsignados = User::query()
            ->whereIn('id', $carteroIds ?: [0])
            ->orderBy('name')
            ->get(['id', 'name', 'ciudad'])
            ->map(function (User $user) {
                $normalizedCity = $this->normalizeUserCity((string) $user->ciudad);

                return [
                    'id' => (int) $user->id,
                    'name' => (string) $user->name,
                    'city' => $normalizedCity,
                    'city_label' => $normalizedCity !== ''
                        ? Str::title(mb_strtolower($normalizedCity))
                        : 'Sin ciudad',
                ];
            })
            ->values();

        $ciudadesAsignadas = $this->assignedPackageDestinationCities();

        return view('carteros.asignados', [
            'carterosAsignados' => $carterosAsignados,
            'ciudadesAsignadas' => $ciudadesAsignadas,
            'carterosDisponibles' => $this->availableCarteroUsersForActor(auth()->user()),
        ]);
    }

    public function assignedHistoryReport(Request $request)
    {
        $this->authorizeRoutePermission('carteros.asignados');
        $this->authorizeFeaturePermission('feature.carteros.asignados.report');

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
        ]);

        $cartero = $this->availableCarteroUsersForActor($request->user())
            ->firstWhere('id', (int) $validated['user_id']);

        if (! $cartero) {
            throw ValidationException::withMessages([
                'user_id' => 'El cartero seleccionado no pertenece a tu departamento o no esta habilitado.',
            ]);
        }

        $desde = Carbon::createFromFormat('Y-m-d', $validated['fecha_desde'])->startOfDay();
        $hasta = Carbon::createFromFormat('Y-m-d', $validated['fecha_hasta'])->endOfDay();
        $rows = $this->historicalAssignmentEvents($cartero, $desde, $hasta);
        $summaryByType = $rows->groupBy('tipo_paquete')->map->count()->all();

        $pdf = Pdf::loadView('carteros.asignados-reporte', [
            'cartero' => $cartero,
            'actor' => $request->user(),
            'fechaDesde' => $desde,
            'fechaHasta' => $hasta,
            'rows' => $rows,
            'summaryByType' => $summaryByType,
        ])->setPaper('A4', 'landscape');

        return $pdf->stream(
            'reporte-paquetes-cartero-'.Str::slug((string) $cartero->name).'-'.$validated['fecha_desde'].'-'.$validated['fecha_hasta'].'.pdf'
        );
    }

    public function cartero()
    {
        return view('carteros.cartero');
    }

    public function devolucion(Request $request)
    {
        $userCity = $this->normalizeUserCity((string) optional($request->user())->ciudad);
        $carterosDepartamento = collect();

        if ($userCity !== '') {
            $carterosDepartamento = User::query()
                ->whereHas('roles', function ($query) {
                    $query->whereIn(DB::raw('LOWER(name)'), self::DISTRIBUTION_ASSIGNEE_ROLES);
                })
                ->whereRaw('TRIM(UPPER(ciudad)) = ?', [$userCity])
                ->orderBy('name')
                ->get(['id', 'name', 'ciudad']);
        }

        return view('carteros.devolucion', [
            'carterosDepartamento' => $carterosDepartamento,
        ]);
    }

    public function domicilio()
    {
        return view('carteros.domicilio');
    }

    public function distributionAssignmentReport(Request $request, string $token)
    {
        $this->authorizeRoutePermission('carteros.distribucion');
        $this->authorizeAnyFeaturePermission([
            'feature.carteros.distribucion.assign',
            'feature.carteros.distribucion.selfassign',
        ]);

        $storedReport = CarteroAssignmentReport::query()
            ->with(['assignedUser:id,name,ciudad', 'actorUser:id,name,ciudad'])
            ->where('token', $token)
            ->orWhere('codigo', $token)
            ->first();

        $report = $storedReport ? [
            'rows' => $storedReport->rows ?? [],
            'assigned_at' => $storedReport->assigned_at,
            'assigned_user' => $storedReport->assignedUser,
            'actor_user' => $storedReport->actorUser,
            'regional' => $storedReport->regional,
            'summary_by_type' => $storedReport->summary_by_type ?? [],
            'total_assigned' => (int) $storedReport->total_assigned,
            'codigo_reporte' => $storedReport->codigo,
        ] : null;

        if (! $report) {
            $reports = (array) $request->session()->get('carteros.assignment_reports', []);
            $report = $reports[$token] ?? null;
        }

        if (! is_array($report) || empty($report['rows'])) {
            abort(404, 'No se encontro el reporte de asignacion solicitado.');
        }

        $filename = 'reporte-asignacion-cartero-'.($report['codigo_reporte'] ?? $token).'.pdf';
        $pdf = Pdf::loadView('carteros.asignacion-reporte', $report)->setPaper('A4', 'portrait');

        return $pdf->stream($filename);
    }

    public function entregaForm(Request $request)
    {
        $data = $request->validate([
            'tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
            'id' => ['required', 'integer'],
        ]);

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoProvinciaId = $this->resolveEstadoProvinciaId();
        $asignacion = $this->findAssignmentForUserByStates(
            $data['tipo_paquete'],
            (int) $data['id'],
            (int) $request->user()->id,
            [$estadoCarteroId, $estadoProvinciaId]
        );

        $paquete = $this->getPackageForType($data['tipo_paquete'], (int) $data['id']);
        $ultimoEventoAt = $this->latestPackageEventTimestamp($data['tipo_paquete'], (int) $data['id']);
        $fechaEntregaMin = $ultimoEventoAt?->copy()->startOfMinute();
        if ($ultimoEventoAt !== null && $ultimoEventoAt->greaterThan($fechaEntregaMin)) {
            $fechaEntregaMin->addMinute();
        }

        return view('carteros.entrega', [
            'tipo_paquete' => $data['tipo_paquete'],
            'id' => (int) $data['id'],
            'paquete' => $paquete,
            'asignacion' => $asignacion,
            'ultimoEventoAt' => $ultimoEventoAt,
            'fechaEntregaMin' => $fechaEntregaMin,
        ]);
    }

    public function users(): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.distribucion');
        $this->authorizeFeaturePermission('feature.carteros.distribucion.assign');

        return response()->json([
            'data' => $this->availableCarteroUsersForActor(auth()->user()),
        ]);
    }

    public function changeAssignedCartero(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.asignados');
        $this->authorizeFeaturePermission('feature.carteros.asignados.change');

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);

        $actorUser = $request->user();
        $actorUserId = (int) $actorUser->id;
        $newAssignee = User::query()->findOrFail((int) $validated['user_id'], ['id', 'name', 'ciudad']);

        $assigneeHasAllowedRole = User::query()
            ->whereKey($newAssignee->id)
            ->whereHas('roles', function ($query) {
                $query->whereIn(DB::raw('LOWER(name)'), self::DISTRIBUTION_ASSIGNEE_ROLES);
            })
            ->exists();

        if (! $assigneeHasAllowedRole) {
            throw ValidationException::withMessages([
                'user_id' => 'El usuario seleccionado no tiene un rol habilitado para distribucion.',
            ]);
        }

        if (! $this->isSameUserCity($actorUser, $newAssignee)) {
            throw ValidationException::withMessages([
                'user_id' => 'Solo puedes cambiar a un cartero de tu mismo departamento.',
            ]);
        }

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $items = collect($validated['items'])
            ->map(fn ($item) => [
                'id' => (int) $item['id'],
                'tipo_paquete' => (string) $item['tipo_paquete'],
            ])
            ->unique(fn ($item) => $item['tipo_paquete'].'-'.$item['id'])
            ->values();

        $assignments = $items
            ->map(function (array $item) use ($estadoCarteroId) {
                $assignment = $this->findAssignmentByStates($item['tipo_paquete'], $item['id'], [$estadoCarteroId]);

                return [
                    'item' => $item,
                    'assignment' => $assignment,
                    'previous_user_id' => (int) ($assignment->id_user ?? 0),
                ];
            })
            ->values();

        $currentAssigneeIds = $assignments
            ->pluck('previous_user_id')
            ->filter(fn ($id) => (int) $id > 0)
            ->unique()
            ->values();

        if ($currentAssigneeIds->count() === 1 && (int) $currentAssigneeIds->first() === (int) $newAssignee->id) {
            throw ValidationException::withMessages([
                'user_id' => 'El paquete ya esta asignado a ese cartero.',
            ]);
        }

        $previousAssignee = null;
        if ($currentAssigneeIds->count() === 1) {
            $previousAssignee = User::query()->find((int) $currentAssigneeIds->first(), ['id', 'name', 'ciudad']);
        }

        $eventDetail = $this->changeCarteroEventName($actorUser, $previousAssignee, $newAssignee);
        $eventoId = $this->resolveDynamicEventId(CarteroEvent::CAMBIADO);

        $updated = 0;

        DB::transaction(function () use ($assignments, $newAssignee, $actorUserId, $eventoId, $eventDetail, &$updated) {
            foreach ($assignments as $entry) {
                /** @var Cartero $assignment */
                $assignment = $entry['assignment'];
                if ((int) ($assignment->id_user ?? 0) === (int) $newAssignee->id) {
                    continue;
                }

                $assignment->id_user = (int) $newAssignee->id;
                $assignment->updated_at = now();
                $assignment->save();
                $updated++;

                $this->insertEventoPorPaquete(
                    (string) $entry['item']['tipo_paquete'],
                    (int) $entry['item']['id'],
                    $eventoId,
                    $actorUserId,
                    null,
                    $eventDetail
                );
            }
        });

        return response()->json([
            'message' => $updated > 0
                ? 'Cartero cambiado correctamente.'
                : 'No hubo cambios de cartero para los paquetes seleccionados.',
            'updated' => [
                'total' => $updated,
            ],
        ]);
    }

    public function distribucionData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.distribucion');

        return $this->combinedDataResponse(
            $request,
            null,
            null,
            false,
            false,
            false,
            null,
            $this->normalizeUserCity((string) optional($request->user())->ciudad),
            true,
            ['CERTI', 'ORDI']
        );
    }

    public function asignadosData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.asignados');

        return $this->combinedDataResponse($request, $this->resolveEstadoCarteroId(), null, true);
    }

    public function carteroData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');

        return $this->combinedDataResponse(
            $request,
            $this->resolveEstadoCarteroId(),
            (int) $request->user()->id,
            true
        );
    }

    public function chasquiAssignedData(Request $request): JsonResponse
    {
        return $this->combinedDataResponse(
            $request,
            $this->resolveEstadoCarteroId(),
            (int) $request->user()->id,
            true
        );
    }

    public function chasquiSearchPackage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'codigo' => ['required', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $request->query->set('codigo', mb_strtoupper(trim((string) $validated['codigo']), 'UTF-8'));
        $request->query->set('per_page', (int) ($validated['per_page'] ?? 10));
        $request->query->set('page', 1);

        return $this->combinedDataResponse(
            $request,
            null,
            null,
            false,
            false,
            false,
            null,
            $this->normalizeUserCity((string) optional($request->user())->ciudad),
            true
        );
    }

    public function provinciaData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');
        $this->authorizeFeaturePermission('feature.carteros.cartero.province');

        return $this->combinedDataResponse(
            $request,
            $this->resolveEstadoProvinciaId(),
            (int) $request->user()->id,
            true
        );
    }

    public function devolucionData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.devolucion');

        $allowedPackageTypes = $this->devolucionPackageTypesForUser($request->user());

        return $this->combinedDataResponse(
            $request,
            $this->resolveEstadoDevolucionId(),
            (int) $request->user()->id,
            false,
            false,
            true,
            $allowedPackageTypes
        );
    }

    public function domicilioData(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.domicilio');

        $response = $this->combinedDataResponse(
            $request,
            $this->resolveEstadoByName('ENTREGADO'),
            null,
            false,
            true
        );

        $payload = $response->getData(true);
        $payload['data'] = collect($payload['data'] ?? [])->map(function (array $row) {
            $image = $row['imagen'] ?? $row['foto'] ?? null;
            $row['imagen_url'] = ! empty($image)
                ? route('delivery-images.package', [
                    'type' => strtolower((string) ($row['tipo_paquete'] ?? '')),
                    'id' => (int) ($row['id'] ?? 0),
                ])
                : null;

            unset($row['imagen'], $row['foto'], $row['imagen_devolucion']);

            return $row;
        })->all();

        return response()->json($payload, $response->getStatusCode());
    }

    public function assign(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.distribucion');

        return $this->performAssignment($request);
    }

    public function assignChasqui(Request $request): JsonResponse
    {
        $request->merge([
            'assignment_mode' => 'auto',
            'user_id' => null,
        ]);

        return $this->performAssignment($request, true);
    }

    public function deliverChasquiPackage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
            'id' => ['required', 'integer'],
            'recibido_por' => ['required', 'string', 'max:255'],
            'fecha_entrega' => ['required', 'date_format:Y-m-d\\TH:i'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'foto' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,heif'],
        ], [
            'fecha_entrega.required' => 'Coloque fecha de entrega, por favor.',
            'fecha_entrega.date_format' => 'La fecha y hora de entrega no tienen un formato valido. Use YYYY-MM-DDTHH:mm.',
            'foto.required' => 'La fotografia de la entrega es obligatoria.',
        ]);

        $tipoPaquete = (string) $validated['tipo_paquete'];
        $paqueteId = (int) $validated['id'];
        $userId = (int) $request->user()->id;
        $fechaEntrega = Carbon::createFromFormat('Y-m-d\\TH:i', $validated['fecha_entrega']);

        $this->validateDeliveryDateAgainstLastEvent($tipoPaquete, $paqueteId, $fechaEntrega);

        $eventoExiste = DB::table('eventos')
            ->where('id', self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE)
            ->exists();

        if (! $eventoExiste) {
            throw ValidationException::withMessages([
                'id' => 'No existe el evento de paquete entregado exitosamente (ID '
                    .self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE.').',
            ]);
        }

        $asignacion = $this->findAssignmentForUserByStates(
            $tipoPaquete,
            $paqueteId,
            $userId,
            [$this->resolveEstadoCarteroId(), $this->resolveEstadoProvinciaId()]
        );
        $paquete = $this->getPackageForType($tipoPaquete, $paqueteId);
        $estadoEntregadoId = $this->resolveEstadoByName('ENTREGADO');
        $imagenPath = $this->storeDeliveryPhoto($request, $asignacion->imagen ?? $asignacion->foto);

        DB::transaction(function () use (
            $validated,
            $tipoPaquete,
            $paqueteId,
            $userId,
            $fechaEntrega,
            $asignacion,
            $estadoEntregadoId,
            $imagenPath
        ): void {
            $this->updatePackageState($tipoPaquete, $paqueteId, $estadoEntregadoId, $fechaEntrega);
            $asignacion->id_estados = $estadoEntregadoId;
            $asignacion->recibido_por = $validated['recibido_por'];
            $asignacion->descripcion = $validated['descripcion'] ?? null;
            $asignacion->imagen = $imagenPath;
            $asignacion->updated_at = $fechaEntrega;
            $asignacion->save();

            $this->updatePackageImage($tipoPaquete, $paqueteId, $imagenPath, $fechaEntrega);
            if ($tipoPaquete === 'SOLICITUD') {
                $this->updateSolicitudDeliveryData(
                    $paqueteId,
                    $validated['recibido_por'],
                    $validated['descripcion'] ?? null,
                    $imagenPath,
                    $fechaEntrega
                );
            }
            $this->insertEventoPorPaquete(
                $tipoPaquete,
                $paqueteId,
                self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE,
                $userId,
                $fechaEntrega
            );
        });

        return response()->json([
            'message' => 'Correspondencia entregada correctamente.',
            'data' => [
                'id' => $paqueteId,
                'tipo_paquete' => $tipoPaquete,
                'codigo' => (string) ($paquete['codigo'] ?? ''),
                'estado' => 'ENTREGADO',
                'recibido_por' => $validated['recibido_por'],
                'descripcion' => $validated['descripcion'] ?? null,
                'fecha_entrega' => $fechaEntrega->toIso8601String(),
                'foto_guardada' => ! empty($imagenPath),
            ],
        ]);
    }

    public function chasquiPendingNotification(Request $request): JsonResponse
    {
        $intervalMinutes = min(1440, max(
            1,
            (int) AppSetting::getValue('chasqui.notifications.interval_minutes', '15')
        ));
        $enabled = AppSetting::getValue('chasqui.notifications.enabled', '1') === '1';
        $pendingByType = $this->pendingPackageCountsForUser((int) $request->user()->id);
        $pendingTotal = array_sum($pendingByType);

        return response()->json([
            'should_notify' => $enabled && $pendingTotal > 0,
            'pending_packages' => $pendingTotal,
            'notification' => [
                'enabled' => $enabled,
                'channel_id' => 'chasqui_paquetes_pendientes',
                'notification_id' => 2401,
                'title' => AppSetting::getValue('chasqui.notifications.title', 'ChasquiApp'),
                'message' => AppSetting::getValue('chasqui.notifications.message', 'Tienes paquetes pendientes'),
                'interval_minutes' => $intervalMinutes,
                'interval_seconds' => $intervalMinutes * 60,
            ],
            'pending_by_type' => $pendingByType,
            'checked_at' => now()->toIso8601String(),
            'next_check_at' => now()->addMinutes($intervalMinutes)->toIso8601String(),
        ]);
    }

    private function performAssignment(Request $request, bool $fromChasqui = false): JsonResponse
    {
        $validated = $request->validate([
            'assignment_mode' => ['required', 'in:auto,user'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);

        if (! $fromChasqui && $validated['assignment_mode'] === 'auto') {
            $this->authorizeAnyFeaturePermission([
                'feature.carteros.distribucion.assign',
                'feature.carteros.distribucion.selfassign',
            ]);
        } elseif (! $fromChasqui) {
            $this->authorizeFeaturePermission('feature.carteros.distribucion.assign');
        }

        $assigneeUserId = $validated['assignment_mode'] === 'auto'
            ? (int) $request->user()->id
            : (int) ($validated['user_id'] ?? 0);
        if ($assigneeUserId <= 0) {
            throw ValidationException::withMessages([
                'user_id' => 'Debes seleccionar un usuario para asignar.',
            ]);
        }
        $actorUserId = (int) $request->user()->id;
        $actorUser = User::query()->find($actorUserId, ['id', 'name', 'ciudad']);
        $assigneeUser = User::query()->find($assigneeUserId, ['id', 'name', 'ciudad']);

        if (! $assigneeUser) {
            throw ValidationException::withMessages([
                'user_id' => 'No se encontro el usuario que recibira los paquetes.',
            ]);
        }

        if ($validated['assignment_mode'] === 'user') {
            $assigneeHasAllowedRole = User::query()
                ->whereKey($assigneeUserId)
                ->whereHas('roles', function ($query) {
                    $query->whereIn(DB::raw('LOWER(name)'), self::DISTRIBUTION_ASSIGNEE_ROLES);
                })
                ->exists();

            if (! $assigneeHasAllowedRole) {
                throw ValidationException::withMessages([
                    'user_id' => 'El usuario seleccionado no tiene un rol habilitado para distribucion.',
                ]);
            }

            if (! $this->isSameUserCity($request->user(), $assigneeUser)) {
                throw ValidationException::withMessages([
                    'user_id' => 'Solo puedes asignar a usuarios de tu mismo departamento.',
                ]);
            }
        }
        $eventDetail = $this->assignmentEventName($actorUser, $assigneeUser);
        $eventoId = $this->resolveDynamicEventId(CarteroEvent::ASIGNADO);
        $estadoAsignadoId = $this->resolveEstadoCarteroId();
        $emsIds = collect($validated['items'])
            ->where('tipo_paquete', 'EMS')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $certiIds = collect($validated['items'])
            ->where('tipo_paquete', 'CERTI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $ordiIds = collect($validated['items'])
            ->where('tipo_paquete', 'ORDI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $contratoIds = collect($validated['items'])
            ->where('tipo_paquete', 'CONTRATO')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $postalShopperIds = collect($validated['items'])->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $solicitudIds = collect($validated['items'])
            ->where('tipo_paquete', 'SOLICITUD')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $updatedEms = 0;
        $updatedCerti = 0;
        $updatedOrdi = 0;
        $updatedContrato = 0;
        $updatedPostalShopper = 0;
        $updatedSolicitud = 0;
        $previousEmsStates = PaqueteEms::query()->whereIn('id', $emsIds)->pluck('estado_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousCertiStates = PaqueteCerti::query()->whereIn('id', $certiIds)->pluck('fk_estado', 'id')->map(fn ($value) => (int) $value)->all();
        $previousOrdiStates = PaqueteOrdi::query()->whereIn('id', $ordiIds)->pluck('fk_estado', 'id')->map(fn ($value) => (int) $value)->all();
        $previousContratoStates = RecojoContrato::query()->whereIn('id', $contratoIds)->pluck('estados_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousPostalShopperStates = PaqueteIntPostalShepper::query()->whereIn('id', $postalShopperIds)->pluck('estados_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousSolicitudStates = SolicitudCliente::query()->whereIn('id', $solicitudIds)->pluck('estado_id', 'id')->map(fn ($value) => (int) $value)->all();
        $distributionEligibilityConflicts = $this->distributionEligibilityConflicts($validated['items'], (string) ($assigneeUser?->ciudad ?? ''));
        if ($distributionEligibilityConflicts !== []) {
            throw ValidationException::withMessages([
                'items' => 'No se puede asignar: '.implode(' ', $distributionEligibilityConflicts),
            ]);
        }

        $assignmentConflicts = $this->assignedToAnotherUserConflicts($validated['items'], $assigneeUserId);
        if ($assignmentConflicts !== []) {
            throw ValidationException::withMessages([
                'items' => 'No se puede asignar: '.implode(' ', $assignmentConflicts),
            ]);
        }

        DB::transaction(function () use (
            &$updatedEms,
            &$updatedCerti,
            &$updatedOrdi,
            &$updatedContrato,
            &$updatedPostalShopper,
            &$updatedSolicitud,
            $emsIds,
            $certiIds,
            $ordiIds,
            $contratoIds,
            $postalShopperIds,
            $solicitudIds,
            $estadoAsignadoId,
            $assigneeUserId,
            $eventoId,
            $eventDetail,
            $previousEmsStates,
            $previousCertiStates,
            $previousOrdiStates,
            $previousContratoStates,
            $previousPostalShopperStates,
            $previousSolicitudStates,
            $validated
        ) {
            $assignmentConflicts = $this->assignedToAnotherUserConflicts($validated['items'], $assigneeUserId, true);
            if ($assignmentConflicts !== []) {
                throw ValidationException::withMessages([
                    'items' => 'No se puede asignar: '.implode(' ', $assignmentConflicts),
                ]);
            }

            if (! empty($emsIds)) {
                $updatedEms = PaqueteEms::query()
                    ->whereIn('id', $emsIds)
                    ->update([
                        'estado_id' => $estadoAsignadoId,
                    ]);
                foreach ($emsIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ems' => $id]);
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousEmsStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('EMS', $emsIds, $eventoId, $assigneeUserId, $eventDetail);
            }
            if (! empty($certiIds)) {
                $updatedCerti = PaqueteCerti::query()
                    ->whereIn('id', $certiIds)
                    ->update([
                        'fk_estado' => $estadoAsignadoId,
                    ]);
                foreach ($certiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_certi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousCertiStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('CERTI', $certiIds, $eventoId, $assigneeUserId, $eventDetail);
            }
            if (! empty($ordiIds)) {
                $updatedOrdi = PaqueteOrdi::query()
                    ->whereIn('id', $ordiIds)
                    ->update([
                        'fk_estado' => $estadoAsignadoId,
                    ]);
                foreach ($ordiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ordi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousOrdiStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('ORDI', $ordiIds, $eventoId, $assigneeUserId, $eventDetail);
            }
            if (! empty($contratoIds)) {
                $updatedContrato = RecojoContrato::query()
                    ->whereIn('id', $contratoIds)
                    ->update([
                        'estados_id' => $estadoAsignadoId,
                    ]);
                foreach ($contratoIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_contrato' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousContratoStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('CONTRATO', $contratoIds, $eventoId, $assigneeUserId, $eventDetail);
            }
            if (! empty($postalShopperIds)) {
                $updatedPostalShopper = PaqueteIntPostalShepper::query()
                    ->whereIn('id', $postalShopperIds)
                    ->update(['estados_id' => $estadoAsignadoId]);
                foreach ($postalShopperIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_int_postalshepper' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousPostalShopperStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('POSTAL_SHOPPER', $postalShopperIds, $eventoId, $assigneeUserId, $eventDetail);
            }
            if (! empty($solicitudIds)) {
                $updatedSolicitud = SolicitudCliente::query()
                    ->whereIn('id', $solicitudIds)
                    ->update([
                        'estado_id' => $estadoAsignadoId,
                    ]);
                foreach ($solicitudIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_solicitud_cliente' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_estados = $estadoAsignadoId;
                    $asignacion->id_estado_anterior = $previousSolicitudStates[$id] ?? null;
                    $asignacion->id_user = $assigneeUserId;
                    $asignacion->save();
                }
                $this->insertEventosPorTipoDesdeIds('SOLICITUD', $solicitudIds, $eventoId, $assigneeUserId, $eventDetail);
            }
        });

        $correoDistribucionResultado = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        if ($updatedEms > 0 && ! empty($emsIds)) {
            $paquetesEmsNotificar = PaqueteEms::query()
                ->with('formulario:id,paquete_ems_id,correo_electronico')
                ->whereIn('id', $emsIds)
                ->orderBy('id')
                ->get([
                    'id',
                    'codigo',
                    'cod_especial',
                    'origen',
                    'ciudad',
                    'nombre_remitente',
                    'correo_electronico',
                ]);

            $correoDistribucionResultado = $this->sendPaquetesDistribucionEmails(
                $paquetesEmsNotificar,
                $assigneeUser,
                now()
            );
        }

        $responseMessage = 'Paquetes asignados correctamente en estado CARTERO.';
        if ($correoDistribucionResultado['sent'] > 0) {
            $responseMessage .= ' Se enviaron '.$correoDistribucionResultado['sent'].' notificacion(es) por correo.';
        }
        if ($correoDistribucionResultado['failed'] > 0) {
            $responseMessage .= ' La asignacion se guardo, pero '.$correoDistribucionResultado['failed'].' correo(s) no pudieron enviarse.';
        }

        return response()->json([
            'message' => $responseMessage,
            'updated' => [
                'ems' => $updatedEms,
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'contrato' => $updatedContrato,
                'postal_shopper' => $updatedPostalShopper,
                'solicitud' => $updatedSolicitud,
                'total' => $updatedEms + $updatedCerti + $updatedOrdi + $updatedContrato + $updatedPostalShopper + $updatedSolicitud,
            ],
            'report_url' => route('carteros.distribucion.report', [
                'token' => $this->storeAssignmentReport(
                    $request,
                    $validated['items'],
                    $assigneeUserId,
                    (int) $request->user()->id
                ),
            ]),
        ]);
    }

    protected function sendPaquetesDistribucionEmails(Collection $paquetes, User $cartero, $fechaSalida): array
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

            try {
                Mail::to($correo)->send(new PaqueteEmsDistribucionMail(
                    $paquete,
                    $cartero,
                    $fechaSalida
                ));
                $resultado['sent']++;
            } catch (\Throwable $exception) {
                $resultado['failed']++;
                Log::error('No se pudo enviar el correo de salida a distribucion del paquete EMS.', [
                    'paquete_id' => $paquete->id,
                    'codigo' => $paquete->codigo,
                    'correo_electronico' => $correo,
                    'cartero_id' => $cartero->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $resultado;
    }

    public function returnToAlmacen(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.devolucion');
        $this->authorizeFeaturePermission('feature.carteros.devolucion.restore');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);
        $estadoRecibidoId = $this->resolveEstadoByName('RECIBIDO');
        $actorUserId = (int) $request->user()->id;
        $emsIds = collect($validated['items'])->where('tipo_paquete', 'EMS')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $certiIds = collect($validated['items'])->where('tipo_paquete', 'CERTI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $ordiIds = collect($validated['items'])->where('tipo_paquete', 'ORDI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $contratoIds = collect($validated['items'])->where('tipo_paquete', 'CONTRATO')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $postalShopperIds = collect($validated['items'])->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $postalShopperReturnedEventId = $postalShopperIds !== []
            ? $this->resolveDynamicEventId(CarteroEvent::POSTAL_SHOPPER_DEVUELTO_ALMACEN)
            : null;
        $solicitudIds = collect($validated['items'])->where('tipo_paquete', 'SOLICITUD')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $updatedEms = 0;
        $updatedCerti = 0;
        $updatedOrdi = 0;
        $updatedContrato = 0;
        $updatedPostalShopper = 0;
        $updatedSolicitud = 0;
        DB::transaction(function () use (&$updatedEms, &$updatedCerti, &$updatedOrdi, &$updatedContrato, &$updatedPostalShopper, &$updatedSolicitud, $emsIds, $certiIds, $ordiIds, $contratoIds, $postalShopperIds, $solicitudIds, $estadoRecibidoId, $actorUserId, $postalShopperReturnedEventId) {
            if (! empty($emsIds)) {
                $updatedEms = PaqueteEms::query()->whereIn('id', $emsIds)->update(['estado_id' => $estadoRecibidoId]);
                foreach ($emsIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ems' => $id]);
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($certiIds)) {
                $updatedCerti = PaqueteCerti::query()->whereIn('id', $certiIds)->update(['fk_estado' => $estadoRecibidoId]);
                foreach ($certiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_certi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($ordiIds)) {
                $updatedOrdi = PaqueteOrdi::query()->whereIn('id', $ordiIds)->update(['fk_estado' => $estadoRecibidoId]);
                foreach ($ordiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ordi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($contratoIds)) {
                $updatedContrato = RecojoContrato::query()->whereIn('id', $contratoIds)->update(['estados_id' => $estadoRecibidoId]);
                foreach ($contratoIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_contrato' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($postalShopperIds)) {
                $updatedPostalShopper = PaqueteIntPostalShepper::query()->whereIn('id', $postalShopperIds)->update(['estados_id' => $estadoRecibidoId]);
                foreach ($postalShopperIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_int_postalshepper' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }

                $this->insertEventosPorTipoDesdeIds(
                    'POSTAL_SHOPPER',
                    $postalShopperIds,
                    (int) $postalShopperReturnedEventId,
                    $actorUserId
                );
            }
            if (! empty($solicitudIds)) {
                $updatedSolicitud = SolicitudCliente::query()->whereIn('id', $solicitudIds)->update(['estado_id' => $estadoRecibidoId]);
                foreach ($solicitudIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_solicitud_cliente' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_estados = $estadoRecibidoId;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
        });

        return response()->json([
            'message' => 'Paquetes devueltos a RECIBIDO.',
            'updated' => [
                'ems' => $updatedEms,
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'contrato' => $updatedContrato,
                'postal_shopper' => $updatedPostalShopper,
                'solicitud' => $updatedSolicitud,
                'total' => $updatedEms + $updatedCerti + $updatedOrdi + $updatedContrato + $updatedPostalShopper + $updatedSolicitud,
            ],
        ]);
    }

    public function acceptPackages(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);
        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $actorUserId = (int) $request->user()->id;
        $emsIds = collect($validated['items'])->where('tipo_paquete', 'EMS')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $certiIds = collect($validated['items'])->where('tipo_paquete', 'CERTI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $ordiIds = collect($validated['items'])->where('tipo_paquete', 'ORDI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $contratoIds = collect($validated['items'])->where('tipo_paquete', 'CONTRATO')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $postalShopperIds = collect($validated['items'])->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $solicitudIds = collect($validated['items'])->where('tipo_paquete', 'SOLICITUD')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $updatedEms = 0;
        $updatedCerti = 0;
        $updatedOrdi = 0;
        $updatedContrato = 0;
        $updatedPostalShopper = 0;
        $updatedSolicitud = 0;
        $previousEmsStates = PaqueteEms::query()->whereIn('id', $emsIds)->pluck('estado_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousCertiStates = PaqueteCerti::query()->whereIn('id', $certiIds)->pluck('fk_estado', 'id')->map(fn ($value) => (int) $value)->all();
        $previousOrdiStates = PaqueteOrdi::query()->whereIn('id', $ordiIds)->pluck('fk_estado', 'id')->map(fn ($value) => (int) $value)->all();
        $previousContratoStates = RecojoContrato::query()->whereIn('id', $contratoIds)->pluck('estados_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousPostalShopperStates = PaqueteIntPostalShepper::query()->whereIn('id', $postalShopperIds)->pluck('estados_id', 'id')->map(fn ($value) => (int) $value)->all();
        $previousSolicitudStates = SolicitudCliente::query()->whereIn('id', $solicitudIds)->pluck('estado_id', 'id')->map(fn ($value) => (int) $value)->all();
        $postalShopperAcceptedEventId = $postalShopperIds !== []
            ? $this->resolveDynamicEventId(CarteroEvent::POSTAL_SHOPPER_ACEPTADO)
            : null;
        $assignmentConflicts = $this->assignedToAnotherUserConflicts($validated['items'], $actorUserId);
        if ($assignmentConflicts !== []) {
            throw ValidationException::withMessages([
                'items' => 'No se puede aceptar: '.implode(' ', $assignmentConflicts),
            ]);
        }

        DB::transaction(function () use (&$updatedEms, &$updatedCerti, &$updatedOrdi, &$updatedContrato, &$updatedPostalShopper, &$updatedSolicitud, $emsIds, $certiIds, $ordiIds, $contratoIds, $postalShopperIds, $solicitudIds, $previousEmsStates, $previousCertiStates, $previousOrdiStates, $previousContratoStates, $previousPostalShopperStates, $previousSolicitudStates, $postalShopperAcceptedEventId, $estadoCarteroId, $actorUserId, $validated) {
            $assignmentConflicts = $this->assignedToAnotherUserConflicts($validated['items'], $actorUserId, true);
            if ($assignmentConflicts !== []) {
                throw ValidationException::withMessages([
                    'items' => 'No se puede aceptar: '.implode(' ', $assignmentConflicts),
                ]);
            }

            if (! empty($emsIds)) {
                $updatedEms = PaqueteEms::query()->whereIn('id', $emsIds)->update(['estado_id' => $estadoCarteroId]);
                foreach ($emsIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ems' => $id]);
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousEmsStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($certiIds)) {
                $updatedCerti = PaqueteCerti::query()->whereIn('id', $certiIds)->update(['fk_estado' => $estadoCarteroId]);
                foreach ($certiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_certi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousCertiStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($ordiIds)) {
                $updatedOrdi = PaqueteOrdi::query()->whereIn('id', $ordiIds)->update(['fk_estado' => $estadoCarteroId]);
                foreach ($ordiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ordi' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousOrdiStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($contratoIds)) {
                $updatedContrato = RecojoContrato::query()->whereIn('id', $contratoIds)->update(['estados_id' => $estadoCarteroId]);
                foreach ($contratoIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_contrato' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousContratoStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
            if (! empty($postalShopperIds)) {
                $updatedPostalShopper = PaqueteIntPostalShepper::query()->whereIn('id', $postalShopperIds)->update(['estados_id' => $estadoCarteroId]);
                foreach ($postalShopperIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_int_postalshepper' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousPostalShopperStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }

                $this->insertEventosPorTipoDesdeIds(
                    'POSTAL_SHOPPER',
                    $postalShopperIds,
                    (int) $postalShopperAcceptedEventId,
                    $actorUserId
                );
            }
            if (! empty($solicitudIds)) {
                $updatedSolicitud = SolicitudCliente::query()->whereIn('id', $solicitudIds)->update(['estado_id' => $estadoCarteroId]);
                foreach ($solicitudIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_solicitud_cliente' => $id]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_estados = $estadoCarteroId;
                    $asignacion->id_estado_anterior = $previousSolicitudStates[$id] ?? null;
                    $asignacion->id_user = $actorUserId;
                    $asignacion->save();
                }
            }
        });

        return response()->json([
            'message' => 'Paquetes aceptados correctamente y enviados a estado CARTERO.',
            'updated' => [
                'ems' => $updatedEms,
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'contrato' => $updatedContrato,
                'postal_shopper' => $updatedPostalShopper,
                'solicitud' => $updatedSolicitud,
                'total' => $updatedEms + $updatedCerti + $updatedOrdi + $updatedContrato + $updatedPostalShopper + $updatedSolicitud,
            ],
        ]);
    }

    public function dropOffSelected(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');
        $this->authorizeFeaturePermission('feature.carteros.cartero.deliver');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:CERTI,ORDI'],
        ]);

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoEntregadoId = $this->resolveEstadoByName('ENTREGADO');
        $actorUserId = (int) $request->user()->id;

        $certiIds = collect($validated['items'])
            ->where('tipo_paquete', 'CERTI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ordiIds = collect($validated['items'])
            ->where('tipo_paquete', 'ORDI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $certiIds = Cartero::query()
            ->where('id_user', $actorUserId)
            ->where('id_estados', $estadoCarteroId)
            ->whereIn('id_paquetes_certi', $certiIds ?: [0])
            ->pluck('id_paquetes_certi')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ordiIds = Cartero::query()
            ->where('id_user', $actorUserId)
            ->where('id_estados', $estadoCarteroId)
            ->whereIn('id_paquetes_ordi', $ordiIds ?: [0])
            ->pluck('id_paquetes_ordi')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($certiIds) && empty($ordiIds)) {
            throw ValidationException::withMessages([
                'items' => 'Selecciona certificados u ordinarios que esten en tu bandeja CARTERO.',
            ]);
        }

        $updatedCerti = 0;
        $updatedOrdi = 0;

        DB::transaction(function () use (&$updatedCerti, &$updatedOrdi, $certiIds, $ordiIds, $estadoEntregadoId, $actorUserId) {
            if (! empty($certiIds)) {
                $updatedCerti = PaqueteCerti::query()
                    ->whereIn('id', $certiIds)
                    ->update(['fk_estado' => $estadoEntregadoId]);

                Cartero::query()
                    ->whereIn('id_paquetes_certi', $certiIds)
                    ->where('id_user', $actorUserId)
                    ->update(['id_estados' => $estadoEntregadoId]);

                $this->insertEventosPorTipoDesdeIds('CERTI', $certiIds, self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE, $actorUserId);
            }

            if (! empty($ordiIds)) {
                $updatedOrdi = PaqueteOrdi::query()
                    ->whereIn('id', $ordiIds)
                    ->update(['fk_estado' => $estadoEntregadoId]);

                Cartero::query()
                    ->whereIn('id_paquetes_ordi', $ordiIds)
                    ->where('id_user', $actorUserId)
                    ->update(['id_estados' => $estadoEntregadoId]);

                $this->insertEventosPorTipoDesdeIds('ORDI', $ordiIds, self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE, $actorUserId);
            }
        });

        return response()->json([
            'message' => 'Paquetes dados de baja correctamente y enviados a ENTREGADO.',
            'updated' => [
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'total' => $updatedCerti + $updatedOrdi,
            ],
        ]);
    }

    public function returnSelectedToVentanilla(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');
        $this->authorizeFeaturePermission('feature.carteros.cartero.returnwindow');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:CERTI,ORDI'],
            'observacion' => ['required', 'string', 'in:'.implode(',', self::RETURN_TO_WINDOW_OBSERVATIONS)],
        ]);

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoDevolucionId = $this->resolveEstadoDevolucionId();
        $actorUserId = (int) $request->user()->id;
        $actorName = trim((string) ($request->user()->name ?? 'SIN USUARIO'));
        $observacion = trim((string) $validated['observacion']);
        $eventDetail = 'Intento de entrega registrado por '
            .($actorName !== '' ? $actorName : 'SIN USUARIO')
            .'. Devuelto a ventanilla: '.$observacion.'.';
        $eventoId = $this->resolveDynamicEventId(CarteroEvent::INTENTO_VENTANILLA);

        $certiIds = collect($validated['items'])
            ->where('tipo_paquete', 'CERTI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ordiIds = collect($validated['items'])
            ->where('tipo_paquete', 'ORDI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $certiIds = Cartero::query()
            ->where('id_user', $actorUserId)
            ->where('id_estados', $estadoCarteroId)
            ->whereIn('id_paquetes_certi', $certiIds ?: [0])
            ->pluck('id_paquetes_certi')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ordiIds = Cartero::query()
            ->where('id_user', $actorUserId)
            ->where('id_estados', $estadoCarteroId)
            ->whereIn('id_paquetes_ordi', $ordiIds ?: [0])
            ->pluck('id_paquetes_ordi')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($certiIds) && empty($ordiIds)) {
            throw ValidationException::withMessages([
                'items' => 'Selecciona certificados u ordinarios que esten en tu bandeja CARTERO.',
            ]);
        }

        $updatedCerti = 0;
        $updatedOrdi = 0;

        DB::transaction(function () use (&$updatedCerti, &$updatedOrdi, $certiIds, $ordiIds, $estadoDevolucionId, $actorUserId, $eventoId, $eventDetail, $observacion) {
            if (! empty($certiIds)) {
                $updatedCerti = PaqueteCerti::query()
                    ->whereIn('id', $certiIds)
                    ->update([
                        'fk_estado' => $estadoDevolucionId,
                        'observaciones' => $observacion,
                    ]);

                Cartero::query()
                    ->whereIn('id_paquetes_certi', $certiIds)
                    ->where('id_user', $actorUserId)
                    ->update([
                        'id_estados' => $estadoDevolucionId,
                        'intento' => DB::raw('COALESCE(intento, 0) + 1'),
                        'descripcion' => $observacion,
                    ]);

                $this->insertEventosPorTipoDesdeIds('CERTI', $certiIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($ordiIds)) {
                $updatedOrdi = PaqueteOrdi::query()
                    ->whereIn('id', $ordiIds)
                    ->update([
                        'fk_estado' => $estadoDevolucionId,
                        'observaciones' => $observacion,
                    ]);

                Cartero::query()
                    ->whereIn('id_paquetes_ordi', $ordiIds)
                    ->where('id_user', $actorUserId)
                    ->update([
                        'id_estados' => $estadoDevolucionId,
                        'intento' => DB::raw('COALESCE(intento, 0) + 1'),
                        'descripcion' => $observacion,
                    ]);

                $this->insertEventosPorTipoDesdeIds('ORDI', $ordiIds, $eventoId, $actorUserId, $eventDetail);
            }
        });

        return response()->json([
            'message' => 'Intento registrado y paquetes enviados a DEVOLUCION para devolver a ventanilla.',
            'updated' => [
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'total' => $updatedCerti + $updatedOrdi,
            ],
        ]);
    }

    public function unassignFromCartero(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.asignados');
        $this->authorizeFeaturePermission('feature.carteros.asignados.unassign');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);

        $actorUser = $request->user();
        $actorUserId = (int) $actorUser->id;
        $eventDetail = $this->removeCarteroEventName($actorUser);
        $eventoId = $this->resolveDynamicEventId(CarteroEvent::QUITADO);

        $emsIds = collect($validated['items'])->where('tipo_paquete', 'EMS')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $certiIds = collect($validated['items'])->where('tipo_paquete', 'CERTI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $ordiIds = collect($validated['items'])->where('tipo_paquete', 'ORDI')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $contratoIds = collect($validated['items'])->where('tipo_paquete', 'CONTRATO')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $postalShopperIds = collect($validated['items'])->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $solicitudIds = collect($validated['items'])->where('tipo_paquete', 'SOLICITUD')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $updatedEms = 0;
        $updatedCerti = 0;
        $updatedOrdi = 0;
        $updatedContrato = 0;
        $updatedPostalShopper = 0;
        $updatedSolicitud = 0;

        DB::transaction(function () use (
            &$updatedEms,
            &$updatedCerti,
            &$updatedOrdi,
            &$updatedContrato,
            &$updatedPostalShopper,
            &$updatedSolicitud,
            $emsIds,
            $certiIds,
            $ordiIds,
            $contratoIds,
            $postalShopperIds,
            $solicitudIds,
            $actorUserId,
            $eventoId,
            $eventDetail
        ) {
            if (! empty($emsIds)) {
                foreach ($emsIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ems' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('EMS', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    PaqueteEms::query()->where('id', $id)->update([
                        'estado_id' => $targetEstadoId,
                    ]);

                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedEms++;
                }

                $this->insertEventosPorTipoDesdeIds('EMS', $emsIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($certiIds)) {
                foreach ($certiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_certi' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('CERTI', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    PaqueteCerti::query()->where('id', $id)->update([
                        'fk_estado' => $targetEstadoId,
                    ]);

                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedCerti++;
                }

                $this->insertEventosPorTipoDesdeIds('CERTI', $certiIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($ordiIds)) {
                foreach ($ordiIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_ordi' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('ORDI', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    PaqueteOrdi::query()->where('id', $id)->update([
                        'fk_estado' => $targetEstadoId,
                    ]);

                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedOrdi++;
                }

                $this->insertEventosPorTipoDesdeIds('ORDI', $ordiIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($contratoIds)) {
                foreach ($contratoIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_contrato' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('CONTRATO', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    RecojoContrato::query()->where('id', $id)->update([
                        'estados_id' => $targetEstadoId,
                    ]);

                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedContrato++;
                }

                $this->insertEventosPorTipoDesdeIds('CONTRATO', $contratoIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($solicitudIds)) {
                foreach ($solicitudIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_solicitud_cliente' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('SOLICITUD', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    SolicitudCliente::query()->where('id', $id)->update([
                        'estado_id' => $targetEstadoId,
                    ]);

                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedSolicitud++;
                }

                $this->insertEventosPorTipoDesdeIds('SOLICITUD', $solicitudIds, $eventoId, $actorUserId, $eventDetail);
            }

            if (! empty($postalShopperIds)) {
                foreach ($postalShopperIds as $id) {
                    $asignacion = Cartero::query()->firstOrNew(['id_paquetes_int_postalshepper' => $id]);
                    $targetEstadoId = $this->resolvePreviousStateForAssignment('POSTAL_SHOPPER', $id, $asignacion);
                    if ($targetEstadoId <= 0) {
                        continue;
                    }

                    PaqueteIntPostalShepper::query()->where('id', $id)->update(['estados_id' => $targetEstadoId]);
                    $asignacion->id_paquetes_ems = null;
                    $asignacion->id_paquetes_certi = null;
                    $asignacion->id_paquetes_ordi = null;
                    $asignacion->id_paquetes_contrato = null;
                    $asignacion->id_solicitud_cliente = null;
                    $asignacion->id_estados = $targetEstadoId;
                    $asignacion->id_user = null;
                    $asignacion->save();
                    $updatedPostalShopper++;
                }

                $this->insertEventosPorTipoDesdeIds('POSTAL_SHOPPER', $postalShopperIds, $eventoId, $actorUserId, $eventDetail);
            }
        });

        return response()->json([
            'message' => 'Cartero quitado correctamente y paquete devuelto a su estado anterior.',
            'updated' => [
                'ems' => $updatedEms,
                'certi' => $updatedCerti,
                'ordi' => $updatedOrdi,
                'contrato' => $updatedContrato,
                'postal_shopper' => $updatedPostalShopper,
                'solicitud' => $updatedSolicitud,
                'total' => $updatedEms + $updatedCerti + $updatedOrdi + $updatedContrato + $updatedPostalShopper + $updatedSolicitud,
            ],
        ]);
    }

    public function registerGuide(Request $request): JsonResponse
    {
        $this->authorizeRoutePermission('carteros.cartero');
        $this->authorizeFeaturePermission('feature.carteros.cartero.guide');

        $validated = $request->validate([
            'transportadora' => ['required', 'string', 'max:255'],
            'provincia' => ['required', 'string', 'max:255'],
            'factura' => ['nullable', 'string', 'max:255'],
            'precio_total' => ['nullable', 'numeric', 'min:0'],
            'peso_total' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
        ]);

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoProvinciaId = $this->resolveEstadoProvinciaId();
        $userId = (int) $request->user()->id;

        $items = collect($validated['items'])
            ->map(fn ($item) => [
                'id' => (int) $item['id'],
                'tipo_paquete' => (string) $item['tipo_paquete'],
            ])
            ->unique(fn ($item) => $item['tipo_paquete'].'-'.$item['id'])
            ->values();

        $emsIds = $items->where('tipo_paquete', 'EMS')->pluck('id')->all();
        $certiIds = $items->where('tipo_paquete', 'CERTI')->pluck('id')->all();
        $contratoIds = $items->where('tipo_paquete', 'CONTRATO')->pluck('id')->all();
        $ordiIds = $items->where('tipo_paquete', 'ORDI')->pluck('id')->all();
        $solicitudIds = $items->where('tipo_paquete', 'SOLICITUD')->pluck('id')->all();
        $postalShopperIds = $items->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->all();
        $postalShopperGuideEventId = $postalShopperIds !== []
            ? $this->resolveDynamicEventId(CarteroEvent::POSTAL_SHOPPER_GUIA_PROVINCIA)
            : null;

        $allowedBase = Cartero::query()
            ->where('id_user', $userId)
            ->where('id_estados', $estadoCarteroId);

        $allowedEmsIds = (clone $allowedBase)
            ->whereNotNull('id_paquetes_ems')
            ->pluck('id_paquetes_ems')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allowedCertiIds = (clone $allowedBase)
            ->whereNotNull('id_paquetes_certi')
            ->pluck('id_paquetes_certi')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allowedContratoIds = (clone $allowedBase)
            ->whereNotNull('id_paquetes_contrato')
            ->pluck('id_paquetes_contrato')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allowedOrdiIds = (clone $allowedBase)
            ->whereNotNull('id_paquetes_ordi')
            ->pluck('id_paquetes_ordi')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allowedSolicitudIds = (clone $allowedBase)
            ->whereNotNull('id_solicitud_cliente')
            ->pluck('id_solicitud_cliente')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allowedPostalShopperIds = (clone $allowedBase)
            ->whereNotNull('id_paquetes_int_postalshepper')
            ->pluck('id_paquetes_int_postalshepper')
            ->map(fn ($id) => (int) $id)
            ->all();

        $invalidEms = collect($emsIds)->diff($allowedEmsIds)->values()->all();
        $invalidCerti = collect($certiIds)->diff($allowedCertiIds)->values()->all();
        $invalidContrato = collect($contratoIds)->diff($allowedContratoIds)->values()->all();
        $invalidOrdi = collect($ordiIds)->diff($allowedOrdiIds)->values()->all();
        $invalidSolicitud = collect($solicitudIds)->diff($allowedSolicitudIds)->values()->all();
        $invalidPostalShopper = collect($postalShopperIds)->diff($allowedPostalShopperIds)->values()->all();

        if (! empty($invalidEms) || ! empty($invalidCerti) || ! empty($invalidContrato) || ! empty($invalidOrdi) || ! empty($invalidSolicitud) || ! empty($invalidPostalShopper)) {
            throw ValidationException::withMessages([
                'items' => 'Incluiste paquetes que no pertenecen a tu bandeja CARTERO.',
            ]);
        }

        $emsRows = PaqueteEms::query()
            ->whereIn('id', $emsIds ?: [0])
            ->get(['id', 'codigo', 'peso', 'precio'])
            ->keyBy('id');

        $certiRows = PaqueteCerti::query()
            ->whereIn('id', $certiIds ?: [0])
            ->get(['id', 'codigo'])
            ->keyBy('id');

        $contratoRows = RecojoContrato::query()
            ->whereIn('id', $contratoIds ?: [0])
            ->get(['id', 'codigo', 'peso'])
            ->keyBy('id');

        $ordiRows = PaqueteOrdi::query()
            ->whereIn('id', $ordiIds ?: [0])
            ->get(['id', 'codigo', 'peso'])
            ->keyBy('id');
        $solicitudRows = SolicitudCliente::query()
            ->whereIn('id', $solicitudIds ?: [0])
            ->get(['id', 'codigo_solicitud', 'barcode', 'peso', 'precio'])
            ->keyBy('id');
        $postalShopperRows = PaqueteIntPostalShepper::query()
            ->whereIn('id', $postalShopperIds ?: [0])
            ->get(['id', 'codigo', 'peso'])
            ->keyBy('id');

        foreach ($items as $item) {
            if ($item['tipo_paquete'] === 'EMS' && ! isset($emsRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o mas paquetes EMS ya no existen.',
                ]);
            }
            if ($item['tipo_paquete'] === 'CERTI' && ! isset($certiRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o mas paquetes CERTI ya no existen.',
                ]);
            }
            if ($item['tipo_paquete'] === 'CONTRATO' && ! isset($contratoRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o mas paquetes CONTRATO ya no existen.',
                ]);
            }
            if ($item['tipo_paquete'] === 'ORDI' && ! isset($ordiRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o mas paquetes ORDI ya no existen.',
                ]);
            }
            if ($item['tipo_paquete'] === 'SOLICITUD' && ! isset($solicitudRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Una o mas solicitudes ya no existen.',
                ]);
            }
            if ($item['tipo_paquete'] === 'POSTAL_SHOPPER' && ! isset($postalShopperRows[$item['id']])) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o mas paquetes Postal Shopper ya no existen.',
                ]);
            }
        }

        $result = DB::transaction(function () use ($validated, $userId, $items, $emsIds, $certiIds, $contratoIds, $ordiIds, $solicitudIds, $postalShopperIds, $postalShopperGuideEventId, $emsRows, $certiRows, $contratoRows, $ordiRows, $solicitudRows, $postalShopperRows, $estadoProvinciaId) {
            $guia = $this->nextGuideNumber();
            $rowsToInsert = [];
            $manualPesoTotal = $validated['peso_total'] ?? null;
            $manualPrecioTotal = $validated['precio_total'] ?? null;
            $lastIndex = max(0, $items->count() - 1);

            foreach ($items->values() as $index => $item) {
                if ($item['tipo_paquete'] === 'EMS') {
                    $pkg = $emsRows[$item['id']];
                } elseif ($item['tipo_paquete'] === 'CONTRATO') {
                    $pkg = $contratoRows[$item['id']];
                } elseif ($item['tipo_paquete'] === 'ORDI') {
                    $pkg = $ordiRows[$item['id']];
                } elseif ($item['tipo_paquete'] === 'SOLICITUD') {
                    $pkg = $solicitudRows[$item['id']];
                } elseif ($item['tipo_paquete'] === 'POSTAL_SHOPPER') {
                    $pkg = $postalShopperRows[$item['id']];
                } else {
                    $pkg = $certiRows[$item['id']];
                }

                $rowsToInsert[] = [
                    'guia' => $guia,
                    'transportadora' => $validated['transportadora'],
                    'provincia' => $validated['provincia'],
                    'user_id' => $userId,
                    'factura' => $validated['factura'] ?? null,
                    'codigo' => (string) ($pkg->codigo ?? $pkg->codigo_solicitud ?? $pkg->barcode ?? 'SIN CODIGO'),
                    'precio_total' => $index === $lastIndex ? $manualPrecioTotal : null,
                    'peso_total' => $index === $lastIndex ? $manualPesoTotal : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('cartero_guias')->insert($rowsToInsert);

            if (! empty($emsIds)) {
                PaqueteEms::query()
                    ->whereIn('id', $emsIds)
                    ->update(['estado_id' => $estadoProvinciaId]);
            }

            if (! empty($certiIds)) {
                PaqueteCerti::query()
                    ->whereIn('id', $certiIds)
                    ->update(['fk_estado' => $estadoProvinciaId]);
            }

            if (! empty($contratoIds)) {
                RecojoContrato::query()
                    ->whereIn('id', $contratoIds)
                    ->update(['estados_id' => $estadoProvinciaId]);
            }

            if (! empty($ordiIds)) {
                PaqueteOrdi::query()
                    ->whereIn('id', $ordiIds)
                    ->update(['fk_estado' => $estadoProvinciaId]);
            }
            if (! empty($solicitudIds)) {
                SolicitudCliente::query()
                    ->whereIn('id', $solicitudIds)
                    ->update(['estado_id' => $estadoProvinciaId]);
            }
            if (! empty($postalShopperIds)) {
                PaqueteIntPostalShepper::query()
                    ->whereIn('id', $postalShopperIds)
                    ->update(['estados_id' => $estadoProvinciaId]);

                $this->insertEventosPorTipoDesdeIds(
                    'POSTAL_SHOPPER',
                    $postalShopperIds,
                    (int) $postalShopperGuideEventId,
                    $userId
                );
            }

            Cartero::query()
                ->where('id_user', $userId)
                ->where(function ($query) use ($emsIds, $certiIds, $contratoIds, $ordiIds, $solicitudIds, $postalShopperIds) {
                    if (! empty($emsIds)) {
                        $query->whereIn('id_paquetes_ems', $emsIds);
                    }
                    if (! empty($certiIds)) {
                        $query->orWhereIn('id_paquetes_certi', $certiIds);
                    }
                    if (! empty($contratoIds)) {
                        $query->orWhereIn('id_paquetes_contrato', $contratoIds);
                    }
                    if (! empty($ordiIds)) {
                        $query->orWhereIn('id_paquetes_ordi', $ordiIds);
                    }
                    if (! empty($solicitudIds)) {
                        $query->orWhereIn('id_solicitud_cliente', $solicitudIds);
                    }
                    if (! empty($postalShopperIds)) {
                        $query->orWhereIn('id_paquetes_int_postalshepper', $postalShopperIds);
                    }
                })
                ->update(['id_estados' => $estadoProvinciaId]);

            return [
                'guia' => $guia,
                'total_registros' => count($rowsToInsert),
                'suma_peso' => $manualPesoTotal,
                'suma_precio' => $manualPrecioTotal,
            ];
        });

        return response()->json([
            'message' => 'Guia registrada correctamente.',
            'data' => $result,
        ]);
    }

    public function deliverPackage(Request $request)
    {
        $this->authorizeAnyFeaturePermission([
            'feature.carteros.entrega.deliver',
            'feature.carteros.cartero.deliver',
        ]);

        $validated = $request->validate([
            'tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
            'id' => ['required', 'integer'],
            'recibido_por' => ['required', 'string', 'max:255'],
            'fecha_entrega' => ['required', 'date_format:Y-m-d\\TH:i'],
            'descripcion' => ['nullable', 'string'],
            'foto' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,heif'],
        ], [
            'fecha_entrega.required' => 'Coloque fecha de entrega, por favor.',
            'fecha_entrega.date_format' => 'La fecha y hora de entrega no tienen un formato valido.',
        ]);

        $fechaEntrega = Carbon::createFromFormat('Y-m-d\\TH:i', $validated['fecha_entrega']);
        $this->validateDeliveryDateAgainstLastEvent(
            $validated['tipo_paquete'],
            (int) $validated['id'],
            $fechaEntrega
        );

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoProvinciaId = $this->resolveEstadoProvinciaId();
        // Para entregas por cartero, marcar como ENTREGADO
        $estadoEntregadoId = $this->resolveEstadoByName('ENTREGADO');
        $userId = (int) $request->user()->id;
        $eventoEntregaId = self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE;

        $eventoExiste = DB::table('eventos')
            ->where('id', $eventoEntregaId)
            ->exists();

        if (! $eventoExiste) {
            throw ValidationException::withMessages([
                'id' => "No existe el evento con ID {$eventoEntregaId} (Paquete entregado exitosamente.).",
            ]);
        }

        $asignacion = $this->findAssignmentForUserByStates(
            $validated['tipo_paquete'],
            (int) $validated['id'],
            $userId,
            [$estadoCarteroId, $estadoProvinciaId]
        );
        $imagenPath = $this->storeDeliveryPhoto($request, $asignacion->imagen ?? $asignacion->foto);

        DB::transaction(function () use ($validated, $asignacion, $estadoEntregadoId, $userId, $eventoEntregaId, $imagenPath, $fechaEntrega) {
            $this->updatePackageState($validated['tipo_paquete'], (int) $validated['id'], $estadoEntregadoId, $fechaEntrega);
            $asignacion->id_estados = $estadoEntregadoId;
            $asignacion->recibido_por = $validated['recibido_por'];
            $asignacion->descripcion = $validated['descripcion'] ?? null;
            $asignacion->imagen = $imagenPath;
            $asignacion->updated_at = $fechaEntrega;
            $asignacion->save();
            $this->updatePackageImage($validated['tipo_paquete'], (int) $validated['id'], $imagenPath, $fechaEntrega);
            if ($validated['tipo_paquete'] === 'SOLICITUD') {
                $this->updateSolicitudDeliveryData(
                    (int) $validated['id'],
                    $validated['recibido_por'],
                    $validated['descripcion'] ?? null,
                    $imagenPath,
                    $fechaEntrega
                );
            }
            $this->insertEventoPorPaquete($validated['tipo_paquete'], (int) $validated['id'], $eventoEntregaId, $userId, $fechaEntrega);
        });

        $redirect = redirect()
            ->route('carteros.cartero')
            ->with('success', 'Correspondencia entregada correctamente.');

        return $redirect;
    }

    public function deliverRoundTripPackage(Request $request)
    {
        $this->authorizeAnyFeaturePermission([
            'feature.carteros.entrega.deliver',
            'feature.carteros.cartero.deliver',
        ]);

        $validated = $request->validate([
            'tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
            'id' => ['required', 'integer'],
            'recibido_por' => ['required', 'string', 'max:255'],
            'fecha_entrega' => ['required', 'date_format:Y-m-d\\TH:i'],
            'descripcion' => ['nullable', 'string'],
            'foto' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,heif'],
        ], [
            'fecha_entrega.required' => 'Coloque fecha de entrega, por favor.',
            'fecha_entrega.date_format' => 'La fecha y hora de entrega no tienen un formato valido.',
        ]);

        $fechaEntrega = Carbon::createFromFormat('Y-m-d\\TH:i', $validated['fecha_entrega']);
        $this->validateDeliveryDateAgainstLastEvent(
            $validated['tipo_paquete'],
            (int) $validated['id'],
            $fechaEntrega
        );

        $tiposPermitidos = ['CONTRATO', 'EMS', 'SOLICITUD', 'POSTAL_SHOPPER'];
        if (! in_array((string) ($validated['tipo_paquete'] ?? ''), $tiposPermitidos, true)) {
            throw ValidationException::withMessages([
                'tipo_paquete' => 'Esta accion solo aplica a EMS, CONTRATO o SOLICITUD.',
            ]);
        }

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoProvinciaId = $this->resolveEstadoProvinciaId();
        $estadoRecibidoId = $this->resolveEstadoByName('RECIBIDO');
        $userId = (int) $request->user()->id;
        $eventoEntregaId = self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE;

        $eventoExiste = DB::table('eventos')
            ->where('id', $eventoEntregaId)
            ->exists();

        if (! $eventoExiste) {
            throw ValidationException::withMessages([
                'id' => "No existe el evento con ID {$eventoEntregaId} (Paquete entregado exitosamente.).",
            ]);
        }

        $asignacion = $this->findAssignmentForUserByStates(
            $validated['tipo_paquete'],
            (int) $validated['id'],
            $userId,
            [$estadoCarteroId, $estadoProvinciaId]
        );
        $imagenPath = $this->storeDeliveryPhoto($request, $asignacion->imagen ?? $asignacion->foto);

        DB::transaction(function () use ($validated, $asignacion, $estadoRecibidoId, $userId, $eventoEntregaId, $imagenPath, $fechaEntrega) {
            $this->updatePackageState($validated['tipo_paquete'], (int) $validated['id'], $estadoRecibidoId, $fechaEntrega);
            $asignacion->id_estados = $estadoRecibidoId;
            $asignacion->recibido_por = $validated['recibido_por'];
            $asignacion->descripcion = $validated['descripcion'] ?? null;
            $asignacion->imagen = $imagenPath;
            $asignacion->updated_at = $fechaEntrega;
            $asignacion->save();
            $this->updatePackageImage($validated['tipo_paquete'], (int) $validated['id'], $imagenPath, $fechaEntrega);
            if ($validated['tipo_paquete'] === 'SOLICITUD') {
                $this->updateSolicitudDeliveryData(
                    (int) $validated['id'],
                    $validated['recibido_por'],
                    $validated['descripcion'] ?? null,
                    $imagenPath,
                    $fechaEntrega
                );
            }
            $this->insertEventoPorPaquete($validated['tipo_paquete'], (int) $validated['id'], $eventoEntregaId, $userId, $fechaEntrega);
        });

        return redirect()
            ->route('carteros.cartero')
            ->with('success', 'Paquete ida y vuelta enviado a ALMACEN con estado RECIBIDO.');
    }

    public function addAttempt(Request $request)
    {
        $this->authorizeAnyFeaturePermission([
            'feature.carteros.entrega.attempt',
            'feature.carteros.cartero.deliver',
        ]);

        $validated = $request->validate([
            'tipo_paquete' => ['required', 'in:EMS,CERTI,CONTRATO,ORDI,SOLICITUD,POSTAL_SHOPPER'],
            'id' => ['required', 'integer'],
            'descripcion' => ['nullable', 'string'],
            'foto' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,heif'],
        ]);

        $estadoCarteroId = $this->resolveEstadoCarteroId();
        $estadoProvinciaId = $this->resolveEstadoProvinciaId();
        $estadoDevolucionId = $this->resolveEstadoDevolucionId();
        $userId = (int) $request->user()->id;
        $eventoIntentoId = self::EVENTO_ID_INTENTO_FALLIDO_ENTREGA;

        $eventoExiste = DB::table('eventos')
            ->where('id', $eventoIntentoId)
            ->exists();

        if (! $eventoExiste) {
            throw ValidationException::withMessages([
                'id' => "No existe el evento con ID {$eventoIntentoId} (Intento fallido de entrega del paquete.).",
            ]);
        }

        $asignacion = $this->findAssignmentForUserByStates(
            $validated['tipo_paquete'],
            (int) $validated['id'],
            $userId,
            [$estadoCarteroId, $estadoProvinciaId]
        );
        $imagenDevolucionPath = $this->storeDeliveryPhoto($request, $asignacion->imagen_devolucion);

        DB::transaction(function () use ($validated, $asignacion, $estadoDevolucionId, $userId, $eventoIntentoId, $imagenDevolucionPath) {
            $this->updatePackageState($validated['tipo_paquete'], (int) $validated['id'], $estadoDevolucionId);
            $asignacion->intento = ((int) $asignacion->intento) + 1;
            $asignacion->id_estados = $estadoDevolucionId;
            $asignacion->descripcion = $validated['descripcion'] ?? $asignacion->descripcion;
            $asignacion->imagen_devolucion = $imagenDevolucionPath;
            $asignacion->save();
            if ($validated['tipo_paquete'] === 'SOLICITUD') {
                $this->updateSolicitudDeliveryData(
                    (int) $validated['id'],
                    null,
                    $validated['descripcion'] ?? $asignacion->descripcion,
                    $imagenDevolucionPath
                );
            }
            $this->insertEventoPorPaquete($validated['tipo_paquete'], (int) $validated['id'], $eventoIntentoId, $userId);
        });

        return redirect()
            ->route('carteros.devolucion')
            ->with('success', 'Intento registrado y paquete enviado a DEVOLUCION.');
    }

    private function storeAssignmentReport(Request $request, array $items, int $assigneeUserId, int $actorUserId): string
    {
        $rows = $this->buildAssignmentReportRows($items);
        $token = (string) Str::uuid();
        $codigo = $this->nextAssignmentReportCode();
        $assignee = User::query()->find($assigneeUserId, ['id', 'name', 'ciudad']);
        $actor = User::query()->find($actorUserId, ['id', 'name', 'ciudad']);
        $assignedAt = now();

        $summaryByType = collect($rows)
            ->groupBy('tipo_paquete')
            ->map(fn ($group) => $group->count())
            ->all();

        $reports = (array) $request->session()->get('carteros.assignment_reports', []);
        $reports[$token] = [
            'rows' => $rows,
            'assigned_at' => $assignedAt,
            'assigned_user' => $assignee,
            'actor_user' => $actor,
            'regional' => $this->resolveAssignmentRegional($rows, $assignee, $actor),
            'summary_by_type' => $summaryByType,
            'total_assigned' => count($rows),
            'codigo_reporte' => $codigo,
        ];

        DB::transaction(function () use ($codigo, $token, $assigneeUserId, $actorUserId, $assignedAt, $summaryByType, $rows) {
            $report = CarteroAssignmentReport::query()->create([
                'codigo' => $codigo,
                'token' => $token,
                'assigned_user_id' => $assigneeUserId > 0 ? $assigneeUserId : null,
                'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'regional' => $this->resolveAssignmentRegional(
                    $rows,
                    User::query()->find($assigneeUserId, ['id', 'name', 'ciudad']),
                    User::query()->find($actorUserId, ['id', 'name', 'ciudad'])
                ),
                'assigned_at' => $assignedAt,
                'total_assigned' => count($rows),
                'summary_by_type' => $summaryByType,
                'rows' => $rows,
            ]);

            $items = collect($rows)
                ->map(fn ($row) => [
                    'tipo_paquete' => strtoupper((string) ($row['tipo_paquete'] ?? '')),
                    'paquete_id' => (int) ($row['id'] ?? 0),
                    'codigo' => (string) ($row['codigo'] ?? ''),
                ])
                ->filter(fn ($row) => $row['tipo_paquete'] !== '' && $row['paquete_id'] > 0)
                ->values();

            foreach ($items as $item) {
                $report->items()->create($item);
            }
        });

        if (count($reports) > 10) {
            $reports = array_slice($reports, -10, null, true);
        }

        $request->session()->put('carteros.assignment_reports', $reports);

        return $token;
    }

    private function nextAssignmentReportCode(): string
    {
        do {
            $code = 'RS-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));
        } while (CarteroAssignmentReport::query()->where('codigo', $code)->exists());

        return $code;
    }

    private function buildAssignmentReportRows(array $items): array
    {
        $items = collect($items)
            ->map(fn ($item) => [
                'id' => (int) ($item['id'] ?? 0),
                'tipo_paquete' => strtoupper(trim((string) ($item['tipo_paquete'] ?? ''))),
            ])
            ->filter(fn ($item) => $item['id'] > 0 && in_array($item['tipo_paquete'], ['EMS', 'CERTI', 'ORDI', 'CONTRATO', 'SOLICITUD', 'POSTAL_SHOPPER'], true))
            ->unique(fn ($item) => $item['tipo_paquete'].':'.$item['id'])
            ->values();

        $emsIds = $items->where('tipo_paquete', 'EMS')->pluck('id')->all();
        $certiIds = $items->where('tipo_paquete', 'CERTI')->pluck('id')->all();
        $ordiIds = $items->where('tipo_paquete', 'ORDI')->pluck('id')->all();
        $contratoIds = $items->where('tipo_paquete', 'CONTRATO')->pluck('id')->all();
        $solicitudIds = $items->where('tipo_paquete', 'SOLICITUD')->pluck('id')->all();
        $postalShopperIds = $items->where('tipo_paquete', 'POSTAL_SHOPPER')->pluck('id')->all();

        $emsRows = PaqueteEms::query()
            ->whereIn('id', $emsIds ?: [0])
            ->get(['id', 'codigo', 'cod_especial', 'nombre_destinatario', 'direccion', 'ciudad', 'peso', 'created_at'])
            ->keyBy('id');

        $certiRows = PaqueteCerti::query()
            ->whereIn('id', $certiIds ?: [0])
            ->get(['id', 'codigo', 'destinatario', 'cuidad', 'zona', 'peso'])
            ->keyBy('id');

        $ordiRows = PaqueteOrdi::query()
            ->whereIn('id', $ordiIds ?: [0])
            ->get(['id', 'codigo', 'destinatario', 'ciudad', 'zona', 'peso'])
            ->keyBy('id');

        $contratoRows = RecojoContrato::query()
            ->whereIn('id', $contratoIds ?: [0])
            ->get(['id', 'codigo', 'cod_especial', 'nombre_d', 'direccion_d', 'destino', 'peso', 'created_at'])
            ->keyBy('id');
        $solicitudRows = SolicitudCliente::query()
            ->whereIn('id', $solicitudIds ?: [0])
            ->get(['id', 'codigo_solicitud', 'barcode', 'nombre_destinatario', 'direccion', 'ciudad', 'peso'])
            ->keyBy('id');
        $postalShopperRows = PaqueteIntPostalShepper::query()
            ->whereIn('id', $postalShopperIds ?: [0])
            ->get(['id', 'codigo', 'direccion_destinatario', 'destino', 'peso', 'created_at'])
            ->keyBy('id');

        return $items->values()->map(function ($item, $index) use ($emsRows, $certiRows, $ordiRows, $contratoRows, $solicitudRows, $postalShopperRows) {
            $tipo = $item['tipo_paquete'];
            $id = $item['id'];

            if ($tipo === 'EMS' && isset($emsRows[$id])) {
                $pkg = $emsRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) $pkg->codigo,
                    'codigo_regional' => (string) ($pkg->cod_especial ?? ''),
                    'fecha_registro' => optional($pkg->created_at)->format('d/m/Y H:i'),
                    'destinatario' => (string) $pkg->nombre_destinatario,
                    'direccion' => (string) ($pkg->direccion ?? ''),
                    'ciudad' => (string) ($pkg->ciudad ?? ''),
                    'peso' => $pkg->peso,
                ];
            }

            if ($tipo === 'CERTI' && isset($certiRows[$id])) {
                $pkg = $certiRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) $pkg->codigo,
                    'destinatario' => (string) $pkg->destinatario,
                    'direccion' => $this->joinAddressParts([$pkg->zona ?? null, $pkg->cuidad ?? null]),
                    'ciudad' => (string) ($pkg->cuidad ?? ''),
                    'peso' => $pkg->peso,
                ];
            }

            if ($tipo === 'ORDI' && isset($ordiRows[$id])) {
                $pkg = $ordiRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) $pkg->codigo,
                    'destinatario' => (string) $pkg->destinatario,
                    'direccion' => $this->joinAddressParts([$pkg->zona ?? null, $pkg->ciudad ?? null]),
                    'ciudad' => (string) ($pkg->ciudad ?? ''),
                    'peso' => $pkg->peso,
                ];
            }

            if ($tipo === 'CONTRATO' && isset($contratoRows[$id])) {
                $pkg = $contratoRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) $pkg->codigo,
                    'codigo_regional' => (string) ($pkg->cod_especial ?? ''),
                    'fecha_registro' => optional($pkg->created_at)->format('d/m/Y H:i'),
                    'destinatario' => (string) $pkg->nombre_d,
                    'direccion' => (string) ($pkg->direccion_d ?? ''),
                    'ciudad' => (string) ($pkg->destino ?? ''),
                    'peso' => $pkg->peso,
                ];
            }

            if ($tipo === 'SOLICITUD' && isset($solicitudRows[$id])) {
                $pkg = $solicitudRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) ($pkg->codigo_solicitud ?: $pkg->barcode ?: 'SIN CODIGO'),
                    'destinatario' => (string) $pkg->nombre_destinatario,
                    'direccion' => (string) ($pkg->direccion ?? ''),
                    'ciudad' => (string) ($pkg->ciudad ?? ''),
                    'peso' => $pkg->peso,
                ];
            }

            if ($tipo === 'POSTAL_SHOPPER' && isset($postalShopperRows[$id])) {
                $pkg = $postalShopperRows[$id];

                return [
                    'no' => $index + 1,
                    'id' => $id,
                    'tipo_paquete' => $tipo,
                    'codigo' => (string) $pkg->codigo,
                    'destinatario' => (string) ($pkg->direccion_destinatario ?? ''),
                    'direccion' => (string) ($pkg->direccion_destinatario ?? ''),
                    'ciudad' => (string) ($pkg->destino ?? ''),
                    'peso' => $pkg->peso,
                    'fecha_registro' => optional($pkg->created_at)->format('d/m/Y H:i'),
                ];
            }

            return null;
        })->filter()->values()->all();
    }

    private function joinAddressParts(array $parts): string
    {
        return collect($parts)
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->join(' / ');
    }

    private function resolveAssignmentRegional(array $rows, ?User $assignee, ?User $actor): string
    {
        $regional = trim((string) ($assignee?->ciudad ?? ''));

        if ($regional === '') {
            $regional = trim((string) ($actor?->ciudad ?? ''));
        }

        if ($regional === '') {
            $regional = trim((string) collect($rows)->pluck('ciudad')->filter()->first());
        }

        return strtoupper($regional !== '' ? $regional : 'SIN REGIONAL');
    }

    private function combinedDataResponse(Request $request, ?int $estadoId = null, ?int $userId = null, bool $useUpdatedAtAsFecha = false, bool $includePackageStateMatches = false, bool $matchUserCity = false, ?array $allowedPackageTypes = null, ?string $destinationCity = null, bool $distributionEligibilityOnly = false, array $excludedPackageTypes = []): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $search = trim((string) $request->query('search', ''));
        $assignedUserId = max(0, (int) $request->query('user_id', 0));
        $packageCity = $this->normalizeUserCity(trim((string) $request->query('ciudad', '')));
        $codigo = trim((string) $request->query('codigo', ''));
        $cartero = trim((string) $request->query('cartero', ''));
        $nombre = trim((string) $request->query('nombre', ''));
        $fechaInicio = trim((string) $request->query('fecha_inicio', ''));
        $fechaFin = trim((string) $request->query('fecha_fin', ''));
        if ($search !== '') {
            $codigo = '';
        }

        $emsFilterIds = null;
        $certiFilterIds = null;
        $ordiFilterIds = null;
        $contratoFilterIds = null;
        $solicitudFilterIds = null;
        $postalShopperFilterIds = null;
        $deliveryEventCodes = $includePackageStateMatches
            ? $this->deliveredEventCodeSubqueries(self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE)
            : [];

        if ($estadoId !== null || $userId !== null) {
            $base = Cartero::query();

            if ($estadoId !== null) {
                $base->where('id_estados', $estadoId);
            }

            if ($userId !== null) {
                if ($matchUserCity) {
                    $userCity = $this->normalizeUserCity((string) optional($request->user())->ciudad);
                    $base->where(function ($query) use ($userId, $userCity) {
                        $query->where('id_user', $userId);

                        if ($userCity !== '') {
                            $query->orWhereHas('user', function ($userQuery) use ($userCity) {
                                $userQuery->whereRaw('TRIM(UPPER(ciudad)) = ?', [$userCity]);
                            });
                        }
                    });
                } else {
                    $base->where('id_user', $userId);
                }
            }

            // Keep these filters in SQL so large assignments never become oversized PHP whereIn lists.
            $emsFilterIds = (clone $base)->whereNotNull('id_paquetes_ems')->select('id_paquetes_ems');
            $certiFilterIds = (clone $base)->whereNotNull('id_paquetes_certi')->select('id_paquetes_certi');
            $contratoFilterIds = (clone $base)->whereNotNull('id_paquetes_contrato')->select('id_paquetes_contrato');
            $ordiFilterIds = (clone $base)->whereNotNull('id_paquetes_ordi')->select('id_paquetes_ordi');
            $solicitudFilterIds = (clone $base)->whereNotNull('id_solicitud_cliente')->select('id_solicitud_cliente');
            $postalShopperFilterIds = (clone $base)->whereNotNull('id_paquetes_int_postalshepper')->select('id_paquetes_int_postalshepper');
        }

        $ems = PaqueteEms::query()
            ->select([
                'id',
                'codigo',
                'origen',
                'nombre_destinatario as destinatario',
                'telefono_destinatario as telefono',
                'direccion',
                'ciudad',
                'peso',
                'precio',
                'estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->whereRaw('LOWER(codigo) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($emsFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($emsFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $emsFilterIds)
                            ->orWhere('estado_id', $estadoId)
                            ->orWhereIn('codigo', $deliveryEventCodes['EMS'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $emsFilterIds);
                if ($estadoId !== null) {
                    $query->where('estado_id', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'EMS',
                    'codigo' => $item->codigo,
                    'origen' => $item->origen,
                    'destinatario' => $item->destinatario,
                    'telefono' => $item->telefono,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->direccion,
                    'peso' => $item->peso,
                    'precio' => $item->precio,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $certi = PaqueteCerti::query()
            ->select([
                'id',
                'codigo',
                'cod_especial',
                'destinatario',
                'telefono',
                'cuidad as ciudad',
                'zona',
                'peso',
                'fk_estado as estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->where(function ($sub) use ($codigo) {
                    $sub->whereRaw('LOWER(codigo) LIKE ?', ['%'.mb_strtolower($codigo).'%'])
                        ->orWhereRaw('LOWER(COALESCE(cod_especial, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
                });
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($certiFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($certiFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $certiFilterIds)
                            ->orWhere('fk_estado', $estadoId)
                            ->orWhereIn('codigo', $deliveryEventCodes['CERTI'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $certiFilterIds);
                if ($estadoId !== null) {
                    $query->where('fk_estado', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'CERTI',
                    'codigo' => $item->codigo,
                    'codigo_aux' => (string) ($item->cod_especial ?? ''),
                    'origen' => null,
                    'destinatario' => $item->destinatario,
                    'telefono' => $item->telefono,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->zona,
                    'peso' => $item->peso,
                    'precio' => 0,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $ordi = PaqueteOrdi::query()
            ->select([
                'id',
                'codigo',
                'cod_especial',
                'destinatario',
                'telefono',
                'ciudad',
                'zona',
                'peso',
                'fk_estado as estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->where(function ($sub) use ($codigo) {
                    $sub->whereRaw('LOWER(codigo) LIKE ?', ['%'.mb_strtolower($codigo).'%'])
                        ->orWhereRaw('LOWER(COALESCE(cod_especial, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
                });
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($ordiFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($ordiFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $ordiFilterIds)
                            ->orWhere('fk_estado', $estadoId)
                            ->orWhereIn('codigo', $deliveryEventCodes['ORDI'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $ordiFilterIds);
                if ($estadoId !== null) {
                    $query->where('fk_estado', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'ORDI',
                    'codigo' => $item->codigo,
                    'codigo_aux' => (string) ($item->cod_especial ?? ''),
                    'origen' => null,
                    'destinatario' => $item->destinatario,
                    'telefono' => $item->telefono,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->zona,
                    'peso' => $item->peso,
                    'precio' => 0,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $contratos = RecojoContrato::query()
            ->select([
                'id',
                'codigo',
                'cod_especial',
                'origen',
                'nombre_d as destinatario',
                'telefono_d as telefono',
                'destino as ciudad',
                'direccion_d as zona',
                'peso',
                'estados_id as estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->where(function ($sub) use ($codigo) {
                    $sub->whereRaw('LOWER(codigo) LIKE ?', ['%'.mb_strtolower($codigo).'%'])
                        ->orWhereRaw('LOWER(COALESCE(cod_especial, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
                });
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($contratoFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($contratoFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $contratoFilterIds)
                            ->orWhere('estados_id', $estadoId)
                            ->orWhereIn('codigo', $deliveryEventCodes['CONTRATO'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $contratoFilterIds);
                if ($estadoId !== null) {
                    $query->where('estados_id', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'CONTRATO',
                    'codigo' => $item->codigo,
                    'codigo_aux' => (string) ($item->cod_especial ?? ''),
                    'origen' => $item->origen,
                    'destinatario' => $item->destinatario,
                    'telefono' => $item->telefono,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->zona,
                    'peso' => $item->peso,
                    'precio' => 0,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $solicitudes = SolicitudCliente::query()
            ->select([
                'id',
                DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO') as codigo"),
                'cod_especial',
                'origen',
                'nombre_destinatario as destinatario',
                'telefono_destinatario as telefono',
                'ciudad',
                'direccion',
                'peso',
                'precio',
                'estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->where(function ($sub) use ($codigo) {
                    $sub->whereRaw('LOWER(COALESCE(codigo_solicitud, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%'])
                        ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%'])
                        ->orWhereRaw('LOWER(COALESCE(cod_especial, \'\')) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
                });
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($solicitudFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($solicitudFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $solicitudFilterIds)
                            ->orWhere('estado_id', $estadoId)
                            ->orWhereIn(DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO')"), $deliveryEventCodes['SOLICITUD'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $solicitudFilterIds);
                if ($estadoId !== null) {
                    $query->where('estado_id', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'SOLICITUD',
                    'codigo' => $item->codigo,
                    'codigo_aux' => (string) ($item->cod_especial ?? ''),
                    'origen' => $item->origen,
                    'destinatario' => $item->destinatario,
                    'telefono' => $item->telefono,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->direccion,
                    'peso' => $item->peso,
                    'precio' => $item->precio,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'imagen' => null,
                    'imagen_devolucion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $postalShopper = PaqueteIntPostalShepper::query()
            ->select([
                'id',
                'codigo',
                'origen',
                'destino as ciudad',
                'direccion_destinatario as zona',
                'peso',
                'estados_id as estado_id',
                'created_at',
                'updated_at',
            ])
            ->when($codigo !== '', function ($query) use ($codigo) {
                $query->whereRaw('LOWER(codigo) LIKE ?', ['%'.mb_strtolower($codigo).'%']);
            })
            ->when($estadoId !== null || $userId !== null, function ($query) use ($postalShopperFilterIds, $estadoId, $userId, $includePackageStateMatches, $deliveryEventCodes) {
                if ($includePackageStateMatches && $estadoId !== null && $userId === null) {
                    $query->where(function ($sub) use ($postalShopperFilterIds, $estadoId, $deliveryEventCodes) {
                        $sub->whereIn('id', $postalShopperFilterIds)
                            ->orWhere('estados_id', $estadoId)
                            ->orWhereIn('codigo', $deliveryEventCodes['POSTAL_SHOPPER'] ?? []);
                    });

                    return;
                }

                $query->whereIn('id', $postalShopperFilterIds);
                if ($estadoId !== null) {
                    $query->where('estados_id', $estadoId);
                }
            })
            ->get()
            ->map(function ($item) use ($useUpdatedAtAsFecha) {
                $fecha = $useUpdatedAtAsFecha ? $item->updated_at : $item->created_at;

                return [
                    'id' => $item->id,
                    'tipo_paquete' => 'POSTAL_SHOPPER',
                    'codigo' => $item->codigo,
                    'origen' => $item->origen,
                    'destinatario' => $item->zona,
                    'telefono' => null,
                    'ciudad' => $item->ciudad,
                    'zona' => $item->zona,
                    'peso' => $item->peso,
                    'precio' => 0,
                    'estado_id' => $item->estado_id,
                    'user_id' => null,
                    'asignado_a' => null,
                    'intento' => 0,
                    'recibido_por' => null,
                    'descripcion' => null,
                    'created_at' => optional($fecha)->toDateTimeString(),
                ];
            });

        $all = $ems
            ->concat($certi)
            ->concat($ordi)
            ->concat($contratos)
            ->concat($solicitudes)
            ->concat($postalShopper);

        if ($excludedPackageTypes !== []) {
            $excludedTypes = collect($excludedPackageTypes)
                ->map(fn ($type) => mb_strtoupper(trim((string) $type)))
                ->filter()
                ->flip();

            $all = $all->reject(function (array $row) use ($excludedTypes) {
                $type = mb_strtoupper(trim((string) ($row['tipo_paquete'] ?? '')));

                return $excludedTypes->has($type);
            });
        }

        $all = $all->sortByDesc('created_at')->values();

        if ($distributionEligibilityOnly) {
            $all = $this->filterDistributionEligibleRows($all, (string) $destinationCity);
        }

        $destinationCity = $this->normalizeUserCity((string) $destinationCity);
        if ($destinationCity !== '') {
            $all = $all
                ->filter(function ($row) use ($destinationCity) {
                    $tipo = mb_strtoupper(trim((string) ($row['tipo_paquete'] ?? '')));
                    if ($this->distributionTypeIgnoresRestrictions($tipo)) {
                        return true;
                    }

                    return $this->normalizeUserCity((string) ($row['ciudad'] ?? '')) === $destinationCity;
                })
                ->values();
        }

        if (is_array($allowedPackageTypes)) {
            $allowedPackageTypes = collect($allowedPackageTypes)
                ->map(fn ($type) => mb_strtoupper(trim((string) $type)))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $all = $all
                ->filter(fn ($row) => in_array(mb_strtoupper((string) ($row['tipo_paquete'] ?? '')), $allowedPackageTypes, true))
                ->values();
        }

        if ($includePackageStateMatches) {
            $all = $this->attachDeliveryEventData($all)
                ->sortByDesc('created_at')
                ->values();
        }

        if ($packageCity !== '') {
            $all = $all
                ->filter(fn ($row) => $this->normalizeUserCity((string) ($row['ciudad'] ?? '')) === $packageCity)
                ->values();
        }

        if ($assignedUserId > 0) {
            $all = $this->attachCarteroData($all);

            if ($assignedUserId > 0) {
                $all = $all
                    ->filter(fn ($row) => (int) ($row['user_id'] ?? 0) === $assignedUserId)
                    ->values();
            }
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $all = $this->attachCarteroData($all)
                ->filter(function ($row) use ($needle) {
                    $fields = [
                        $row['tipo_paquete'] ?? '',
                        $row['codigo'] ?? '',
                        $row['codigo_aux'] ?? '',
                        $row['destinatario'] ?? '',
                        $row['telefono'] ?? '',
                        $row['ciudad'] ?? '',
                        $row['zona'] ?? '',
                        $row['peso'] ?? '',
                        $row['estado'] ?? '',
                        $row['asignado_a'] ?? '',
                        $row['recibido_por'] ?? '',
                        $row['descripcion'] ?? '',
                        $row['created_at'] ?? '',
                    ];

                    foreach ($fields as $value) {
                        if (str_contains(mb_strtolower((string) $value), $needle)) {
                            return true;
                        }
                    }

                    return false;
                })
                ->values();
        }

        if ($cartero !== '') {
            $needle = mb_strtolower($cartero);
            $all = $this->attachCarteroData($all)
                ->filter(function ($row) use ($needle) {
                    return str_contains(
                        mb_strtolower((string) ($row['asignado_a'] ?? '')),
                        $needle
                    );
                })
                ->values();
        }

        if ($nombre !== '') {
            $needle = mb_strtolower($nombre);
            $all = $this->attachDeliveryEventData($this->attachCarteroData($all))
                ->filter(function ($row) use ($needle) {
                    return str_contains(mb_strtolower((string) ($row['destinatario'] ?? '')), $needle)
                        || str_contains(mb_strtolower((string) ($row['asignado_a'] ?? '')), $needle)
                        || str_contains(mb_strtolower((string) ($row['recibido_por'] ?? '')), $needle);
                })
                ->values();
        }

        if ($fechaInicio !== '' || $fechaFin !== '') {
            $all = $all
                ->filter(function ($row) use ($fechaInicio, $fechaFin) {
                    $fecha = substr((string) ($row['created_at'] ?? ''), 0, 10);

                    if ($fecha === '') {
                        return false;
                    }

                    if ($fechaInicio !== '' && $fecha < $fechaInicio) {
                        return false;
                    }

                    if ($fechaFin !== '' && $fecha > $fechaFin) {
                        return false;
                    }

                    return true;
                })
                ->values();
        }

        $total = $all->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $pageRows = $all->slice($offset, $perPage)->values();
        $pageRows = $this->attachCarteroData($pageRows);
        if ($includePackageStateMatches) {
            $pageRows = $this->attachDeliveryEventData($pageRows);
        }
        $estadoNombres = Estado::query()
            ->pluck('nombre_estado', 'id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
            ->all();
        $pageRows = collect($pageRows)->map(function ($row) use ($estadoNombres) {
            $row['estado'] = $estadoNombres[(int) ($row['estado_id'] ?? 0)] ?? null;

            return $row;
        })->values();

        return response()->json([
            'data' => $pageRows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
            'lookup_issue' => $distributionEligibilityOnly && $codigo !== '' && $total === 0
                ? $this->findDistributionLookupIssue($codigo, (string) $destinationCity)
                : null,
        ]);
    }

    private function deliveredEventCodeSubqueries(int $eventId): array
    {
        $tables = [
            'EMS' => 'eventos_ems',
            'CERTI' => 'eventos_certi',
            'ORDI' => 'eventos_ordi',
            'CONTRATO' => 'eventos_contrato',
            'SOLICITUD' => 'eventos_tiktoker',
            'POSTAL_SHOPPER' => 'eventos_postal_shopper',
        ];

        $codes = [];

        foreach ($tables as $type => $table) {
            $codes[$type] = DB::table($table)
                ->selectRaw('TRIM(codigo)')
                ->where('evento_id', $eventId)
                ->whereNotNull('codigo')
                ->whereRaw("TRIM(codigo) <> ''")
                ->distinct();
        }

        return $codes;
    }

    private function attachDeliveryEventData($rows)
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return $rows;
        }

        $tables = [
            'EMS' => 'eventos_ems',
            'CERTI' => 'eventos_certi',
            'ORDI' => 'eventos_ordi',
            'CONTRATO' => 'eventos_contrato',
            'SOLICITUD' => 'eventos_tiktoker',
            'POSTAL_SHOPPER' => 'eventos_postal_shopper',
        ];

        $eventMaps = [];
        $estadoEntregadoId = $this->safeResolveEstadoByName('ENTREGADO');

        foreach ($tables as $type => $table) {
            $codes = $rows
                ->where('tipo_paquete', $type)
                ->pluck('codigo')
                ->map(fn ($codigo) => trim((string) $codigo))
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (empty($codes)) {
                $eventMaps[$type] = [];

                continue;
            }

            $events = DB::table($table.' as ep')
                ->leftJoin('users as u', 'u.id', '=', 'ep.user_id')
                ->where('ep.evento_id', self::EVENTO_ID_PAQUETE_ENTREGADO_EXITOSAMENTE)
                ->whereIn('ep.codigo', $codes)
                ->orderByDesc('ep.created_at')
                ->orderByDesc('ep.id')
                ->get([
                    'ep.codigo',
                    'ep.user_id',
                    'ep.created_at',
                    'u.name as user_name',
                ]);

            $eventMaps[$type] = [];
            foreach ($events as $event) {
                $codigo = trim((string) $event->codigo);
                if ($codigo !== '' && ! isset($eventMaps[$type][$codigo])) {
                    $eventMaps[$type][$codigo] = $event;
                }
            }
        }

        return $rows->map(function ($row) use ($eventMaps, $estadoEntregadoId) {
            $type = (string) ($row['tipo_paquete'] ?? '');
            $codigo = trim((string) ($row['codigo'] ?? ''));
            $event = $eventMaps[$type][$codigo] ?? null;

            if ($event) {
                if (empty($row['user_id']) && ! empty($event->user_id)) {
                    $row['user_id'] = (int) $event->user_id;
                }

                if (empty($row['asignado_a']) && ! empty($event->user_name)) {
                    $row['asignado_a'] = (string) $event->user_name;
                }

                if (! empty($event->created_at)) {
                    $row['created_at'] = (string) $event->created_at;
                    $row['entregado_at'] = (string) $event->created_at;
                }

                if ($estadoEntregadoId > 0) {
                    $row['estado_id'] = $estadoEntregadoId;
                }
            }

            return $row;
        })->values();
    }

    private function attachCarteroData($rows)
    {
        $emsIds = collect($rows)
            ->where('tipo_paquete', 'EMS')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $certiIds = collect($rows)
            ->where('tipo_paquete', 'CERTI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ordiIds = collect($rows)
            ->where('tipo_paquete', 'ORDI')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $contratoIds = collect($rows)
            ->where('tipo_paquete', 'CONTRATO')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $postalShopperIds = collect($rows)
            ->where('tipo_paquete', 'POSTAL_SHOPPER')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $solicitudIds = collect($rows)
            ->where('tipo_paquete', 'SOLICITUD')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($emsIds) && empty($certiIds) && empty($ordiIds) && empty($contratoIds) && empty($solicitudIds) && empty($postalShopperIds)) {
            return $rows;
        }

        $asignaciones = Cartero::query()
            ->with('user:id,name,ciudad')
            ->where(function ($query) use ($emsIds, $certiIds, $ordiIds, $contratoIds, $solicitudIds, $postalShopperIds) {
                if (! empty($emsIds)) {
                    $query->whereIn('id_paquetes_ems', $emsIds);
                }
                if (! empty($certiIds)) {
                    $query->orWhereIn('id_paquetes_certi', $certiIds);
                }
                if (! empty($ordiIds)) {
                    $query->orWhereIn('id_paquetes_ordi', $ordiIds);
                }
                if (! empty($contratoIds)) {
                    $query->orWhereIn('id_paquetes_contrato', $contratoIds);
                }
                if (! empty($solicitudIds)) {
                    $query->orWhereIn('id_solicitud_cliente', $solicitudIds);
                }
                if (! empty($postalShopperIds)) {
                    $query->orWhereIn('id_paquetes_int_postalshepper', $postalShopperIds);
                }
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $mapEms = [];
        $mapCerti = [];
        $mapOrdi = [];
        $mapContrato = [];
        $mapSolicitud = [];
        $mapPostalShopper = [];

        foreach ($asignaciones as $a) {
            if ($a->id_paquetes_ems && ! isset($mapEms[$a->id_paquetes_ems])) {
                $mapEms[$a->id_paquetes_ems] = $a;
            }
            if ($a->id_paquetes_certi && ! isset($mapCerti[$a->id_paquetes_certi])) {
                $mapCerti[$a->id_paquetes_certi] = $a;
            }
            if ($a->id_paquetes_ordi && ! isset($mapOrdi[$a->id_paquetes_ordi])) {
                $mapOrdi[$a->id_paquetes_ordi] = $a;
            }
            if ($a->id_paquetes_contrato && ! isset($mapContrato[$a->id_paquetes_contrato])) {
                $mapContrato[$a->id_paquetes_contrato] = $a;
            }
            if ($a->id_solicitud_cliente && ! isset($mapSolicitud[$a->id_solicitud_cliente])) {
                $mapSolicitud[$a->id_solicitud_cliente] = $a;
            }
            if ($a->id_paquetes_int_postalshepper && ! isset($mapPostalShopper[$a->id_paquetes_int_postalshepper])) {
                $mapPostalShopper[$a->id_paquetes_int_postalshepper] = $a;
            }
        }

        return collect($rows)->map(function ($row) use ($mapEms, $mapCerti, $mapOrdi, $mapContrato, $mapSolicitud, $mapPostalShopper) {
            $asignacion = null;
            if ($row['tipo_paquete'] === 'EMS' && isset($mapEms[$row['id']])) {
                $asignacion = $mapEms[$row['id']];
            }
            if ($row['tipo_paquete'] === 'CERTI' && isset($mapCerti[$row['id']])) {
                $asignacion = $mapCerti[$row['id']];
            }
            if ($row['tipo_paquete'] === 'ORDI' && isset($mapOrdi[$row['id']])) {
                $asignacion = $mapOrdi[$row['id']];
            }
            if ($row['tipo_paquete'] === 'CONTRATO' && isset($mapContrato[$row['id']])) {
                $asignacion = $mapContrato[$row['id']];
            }
            if ($row['tipo_paquete'] === 'SOLICITUD' && isset($mapSolicitud[$row['id']])) {
                $asignacion = $mapSolicitud[$row['id']];
            }
            if ($row['tipo_paquete'] === 'POSTAL_SHOPPER' && isset($mapPostalShopper[$row['id']])) {
                $asignacion = $mapPostalShopper[$row['id']];
            }

            if ($asignacion) {
                $row['estado_id'] = $asignacion->id_estados;
                $row['user_id'] = $asignacion->id_user;
                $row['asignado_a'] = optional($asignacion->user)->name;
                $row['asignado_ciudad'] = optional($asignacion->user)->ciudad;
                $row['intento'] = (int) $asignacion->intento;
                $row['recibido_por'] = $asignacion->recibido_por;
                $row['descripcion'] = $asignacion->descripcion;
                $row['imagen'] = $asignacion->imagen ?? ($row['tipo_paquete'] === 'CONTRATO' ? null : $asignacion->foto);
                $row['foto'] = $row['imagen'];
                $row['imagen_devolucion'] = $asignacion->imagen_devolucion;
            }

            return $row;
        })->values();
    }

    /** @return array<string, int> */
    private function pendingPackageCountsForUser(int $userId): array
    {
        $pendingStateIds = [
            $this->resolveEstadoCarteroId(),
            $this->resolveEstadoProvinciaId(),
        ];
        $types = [
            'EMS' => ['table' => 'paquetes_ems', 'foreign_key' => 'id_paquetes_ems', 'state_column' => 'estado_id'],
            'CERTI' => ['table' => 'paquetes_certi', 'foreign_key' => 'id_paquetes_certi', 'state_column' => 'fk_estado'],
            'ORDI' => ['table' => 'paquetes_ordi', 'foreign_key' => 'id_paquetes_ordi', 'state_column' => 'fk_estado'],
            'CONTRATO' => ['table' => 'paquetes_contrato', 'foreign_key' => 'id_paquetes_contrato', 'state_column' => 'estados_id'],
            'SOLICITUD' => ['table' => 'solicitud_clientes', 'foreign_key' => 'id_solicitud_cliente', 'state_column' => 'estado_id'],
            'POSTAL_SHOPPER' => ['table' => 'paquetes_int_postalshepper', 'foreign_key' => 'id_paquetes_int_postalshepper', 'state_column' => 'estados_id'],
        ];

        return collect($types)->mapWithKeys(function (array $definition, string $type) use ($userId, $pendingStateIds): array {
            if (! Schema::hasTable($definition['table'])) {
                return [$type => 0];
            }

            $count = DB::table('cartero as c')
                ->join($definition['table'].' as p', 'p.id', '=', 'c.'.$definition['foreign_key'])
                ->where('c.id_user', $userId)
                ->whereIn('c.id_estados', $pendingStateIds)
                ->whereIn('p.'.$definition['state_column'], $pendingStateIds)
                ->distinct()
                ->count('p.id');

            return [$type => $count];
        })->all();
    }

    private function storeDeliveryPhoto(Request $request, ?string $currentPath = null): ?string
    {
        if (! $request->hasFile('foto')) {
            return $currentPath;
        }

        $newPath = StoredImage::fromUploadedFile($request->file('foto'));

        if (! empty($currentPath) && StoredImage::isStoragePath($currentPath) && Storage::disk('public')->exists($currentPath)) {
            Storage::disk('public')->delete($currentPath);
        }

        return $newPath;
    }

    private function updatePackageImage(
        string $tipoPaquete,
        int $id,
        ?string $imagePath,
        ?Carbon $occurredAt = null
    ): void {
        if (empty($imagePath) || in_array($tipoPaquete, ['CONTRATO', 'POSTAL_SHOPPER'], true)) {
            return;
        }

        $updates = ['imagen' => $imagePath];
        if ($occurredAt !== null) {
            $updates['updated_at'] = $occurredAt;
        }

        if ($tipoPaquete === 'EMS') {
            PaqueteEms::query()->where('id', $id)->update($updates);

            return;
        }

        if ($tipoPaquete === 'CERTI') {
            PaqueteCerti::query()->where('id', $id)->update($updates);

            return;
        }

        if ($tipoPaquete === 'ORDI') {
            PaqueteOrdi::query()->where('id', $id)->update($updates);

            return;
        }

        if ($tipoPaquete === 'SOLICITUD' && Schema::hasColumn('solicitud_clientes', 'imagen')) {
            SolicitudCliente::query()->where('id', $id)->update($updates);
        }
    }

    private function updateSolicitudDeliveryData(
        int $id,
        ?string $recepcionadoPor,
        ?string $observacion,
        ?string $imagePath,
        ?Carbon $occurredAt = null
    ): void {
        $updates = [];

        if (Schema::hasColumn('solicitud_clientes', 'recepcionado_por')) {
            $updates['recepcionado_por'] = $recepcionadoPor;
        }

        if (Schema::hasColumn('solicitud_clientes', 'observacion')) {
            $updates['observacion'] = $observacion;
        }

        if (! empty($imagePath) && Schema::hasColumn('solicitud_clientes', 'imagen')) {
            $updates['imagen'] = $imagePath;
        }

        if ($occurredAt !== null && Schema::hasColumn('solicitud_clientes', 'updated_at')) {
            $updates['updated_at'] = $occurredAt;
        }

        if (! empty($updates)) {
            SolicitudCliente::query()->where('id', $id)->update($updates);
        }
    }

    private function insertEventosPorTipoDesdeIds(
        string $tipoPaquete,
        array $ids,
        int $eventoId,
        int $userId,
        ?string $detalleEvento = null
    ): void {
        $ids = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return;
        }

        $codigos = $this->getCodigosPorTipo($tipoPaquete, $ids);
        $this->insertEventosPorTipoYCodigos($tipoPaquete, $codigos, $eventoId, $userId, null, $detalleEvento);
    }

    private function insertEventoPorPaquete(
        string $tipoPaquete,
        int $id,
        int $eventoId,
        int $userId,
        ?Carbon $occurredAt = null,
        ?string $detalleEvento = null
    ): void {
        if ($id <= 0) {
            return;
        }

        $codigos = $this->getCodigosPorTipo($tipoPaquete, [$id]);
        $this->insertEventosPorTipoYCodigos($tipoPaquete, $codigos, $eventoId, $userId, $occurredAt, $detalleEvento);
    }

    private function insertEventosPorTipoYCodigos(
        string $tipoPaquete,
        iterable $codigos,
        int $eventoId,
        int $userId,
        ?Carbon $occurredAt = null,
        ?string $detalleEvento = null
    ): void {
        $codigos = collect($codigos)
            ->map(fn ($codigo) => trim((string) $codigo))
            ->filter(fn ($codigo) => $codigo !== '')
            ->values();

        if ($codigos->isEmpty()) {
            return;
        }

        $tablaEventos = $this->resolveTablaEventosPorTipo($tipoPaquete);
        $eventTimestamp = $occurredAt ?? now();

        $rows = $codigos->map(function ($codigo) use ($eventoId, $userId, $eventTimestamp, $detalleEvento, $tablaEventos) {
            $row = [
                'codigo' => $codigo,
                'evento_id' => $eventoId,
                'user_id' => $userId,
                'created_at' => $eventTimestamp,
                'updated_at' => $eventTimestamp,
            ];

            if (Schema::hasColumn($tablaEventos, 'detalle_evento')) {
                $row['detalle_evento'] = trim((string) $detalleEvento) !== ''
                    ? trim((string) $detalleEvento)
                    : null;
            }

            return $row;
        })->all();

        DB::table($tablaEventos)->insert($rows);
    }

    private function validateDeliveryDateAgainstLastEvent(
        string $tipoPaquete,
        int $id,
        Carbon $deliveryDate
    ): void {
        if ($deliveryDate->gt(now())) {
            throw ValidationException::withMessages([
                'fecha_entrega' => 'La fecha y hora de entrega no pueden ser posteriores al momento actual.',
            ]);
        }

        $latestEventAt = $this->latestPackageEventTimestamp($tipoPaquete, $id);

        if ($latestEventAt === null || ! $deliveryDate->lt($latestEventAt)) {
            return;
        }

        throw ValidationException::withMessages([
            'fecha_entrega' => 'La fecha de entrega no puede ser anterior al ultimo evento registrado ('
                .$latestEventAt->format('d/m/Y H:i').').',
        ]);
    }

    private function latestPackageEventTimestamp(string $tipoPaquete, int $id): ?Carbon
    {
        if ($id <= 0) {
            return null;
        }

        $codigo = trim((string) $this->getCodigosPorTipo($tipoPaquete, [$id])->first());
        if ($codigo === '') {
            return null;
        }

        $latestTimestamp = DB::table($this->resolveTablaEventosPorTipo($tipoPaquete))
            ->whereRaw('TRIM(UPPER(codigo)) = TRIM(UPPER(?))', [$codigo])
            ->max('created_at');

        return $latestTimestamp ? Carbon::parse($latestTimestamp) : null;
    }

    private function resolvePreviousStateForAssignment(string $tipoPaquete, int $id, Cartero $asignacion): int
    {
        $assigneeCity = '';
        if ((int) ($asignacion->id_user ?? 0) > 0) {
            $assigneeCity = (string) (User::query()->whereKey((int) $asignacion->id_user)->value('ciudad') ?? '');
        }

        $fromEvents = $this->resolvePreviousStateFromEvents($tipoPaquete, $id, $assigneeCity);
        if ($fromEvents > 0) {
            return $fromEvents;
        }

        $stored = (int) ($asignacion->id_estado_anterior ?? 0);
        if ($stored > 0) {
            return $stored;
        }

        return $this->inferPreviousStateByPackageContext($tipoPaquete, $id, $assigneeCity);
    }

    private function resolvePreviousStateFromEvents(string $tipoPaquete, int $id, string $assigneeCity): int
    {
        $codigo = trim((string) $this->getCodigosPorTipo($tipoPaquete, [$id])->first());
        if ($codigo === '') {
            return 0;
        }

        $tablaEventos = $this->resolveTablaEventosPorTipo($tipoPaquete);
        $eventos = DB::table($tablaEventos.' as t')
            ->leftJoin('eventos as e', 'e.id', '=', 't.evento_id')
            ->whereRaw('TRIM(UPPER(t.codigo)) = TRIM(UPPER(?))', [$codigo])
            ->orderByDesc('t.created_at')
            ->orderByDesc('t.id')
            ->limit(25)
            ->get([
                't.evento_id',
                'e.nombre_evento',
            ]);

        foreach ($eventos as $evento) {
            $estadoId = $this->mapEventNameToStateId(
                (string) ($evento->nombre_evento ?? ''),
                $tipoPaquete,
                $id,
                $assigneeCity
            );

            if ($estadoId > 0 && $estadoId !== $this->resolveEstadoCarteroId()) {
                return $estadoId;
            }
        }

        return 0;
    }

    private function mapEventNameToStateId(string $eventName, string $tipoPaquete, int $id, string $assigneeCity): int
    {
        $texto = mb_strtolower(trim($eventName));
        if ($texto === '') {
            return 0;
        }

        $estadoCarteroId = $this->safeResolveEstadoByName('CARTERO');
        $estadoEntregadoId = $this->safeResolveEstadoByName('ENTREGADO');
        $estadoDevolucionId = $this->safeResolveEstadoByName('DEVOLUCION');
        $estadoProvinciaId = $this->safeResolveEstadoByName('PROVINCIA');
        $estadoRecibidoId = $this->safeResolveEstadoByName('RECIBIDO');
        $estadoAlmacenId = $this->safeResolveEstadoByName('ALMACEN');
        $estadoRezagoId = $this->safeResolveEstadoByName('REZAGO');
        $estadoVentanillaId = $this->resolveVentanillaLikeStateId($tipoPaquete);
        $estadoTransitoId = $this->safeResolveEstadoByName('TRANSITO');
        $estadoEnviadoId = $this->safeResolveEstadoByName('ENVIADO');

        if (str_contains($texto, 'desasignado de cartero') || str_contains($texto, 'quitar cartero')) {
            return 0;
        }

        if (str_contains($texto, 'entregado exitosamente')) {
            return $estadoEntregadoId;
        }

        if (str_contains($texto, 'devuelto a almacen con estado recibido')) {
            return $estadoRecibidoId;
        }

        if (str_contains($texto, 'intento fallido') || str_contains($texto, 'devoluci')) {
            return $estadoDevolucionId;
        }

        if (
            str_contains($texto, 'camino para entrega fisica')
            || str_contains($texto, 'asignado a cartero')
            || str_contains($texto, 'transferido al agente de entrega')
            || str_contains($texto, 'recibido por cartero para reparto')
        ) {
            return $estadoCarteroId;
        }

        if (str_contains($texto, 'enviado a provincia con guia')) {
            return $estadoProvinciaId;
        }

        if (str_contains($texto, 'retenido en punto de entrega')) {
            return $estadoRezagoId;
        }

        if (
            str_contains($texto, 'ventanilla')
            || str_contains($texto, 'punto de recogida')
        ) {
            return $estadoVentanillaId;
        }

        if (
            str_contains($texto, 'oficina destino de transito')
            || str_contains($texto, 'oficina de entrega')
            || str_contains($texto, 'ubicacion especifica')
            || str_contains($texto, 'oficina de transito nacional')
            || str_contains($texto, 'oficina de transito internacional')
            || str_contains($texto, 'recibido automaticamente en oficina de transito')
            || str_contains($texto, 'recibido desde el extranjero')
            || str_contains($texto, 'oficina origen de transito')
        ) {
            return $this->resolveReceivedOrProvinceState($tipoPaquete, $id, $assigneeCity, $estadoRecibidoId, $estadoProvinciaId, $estadoAlmacenId);
        }

        if (
            str_contains($texto, 'saca interna creada')
            || str_contains($texto, 'registro postal shopper')
            || str_contains($texto, 'saca nacional recibido en ubicacion')
            || str_contains($texto, 'recibido del cliente')
            || str_contains($texto, 'documento oficial registrado')
            || str_contains($texto, 'datos digitalizados para transporte')
        ) {
            return $estadoAlmacenId;
        }

        if (
            str_contains($texto, 'camino a ubicacion nacional')
            || str_contains($texto, 'incluido en la saca')
            || str_contains($texto, 'saca nacional enviado a ubicacion')
            || str_contains($texto, 'despacho')
            || str_contains($texto, 'enviado al extranjero')
            || str_contains($texto, 'centro de procesamiento')
        ) {
            return $estadoTransitoId > 0 ? $estadoTransitoId : $estadoEnviadoId;
        }

        return 0;
    }

    private function resolveReceivedOrProvinceState(
        string $tipoPaquete,
        int $id,
        string $assigneeCity,
        int $estadoRecibidoId,
        int $estadoProvinciaId,
        int $estadoAlmacenId
    ): int {
        $destino = '';

        if ($tipoPaquete === 'EMS') {
            $destino = (string) (PaqueteEms::query()->whereKey($id)->value('ciudad') ?? '');
        } elseif ($tipoPaquete === 'CONTRATO') {
            $destino = (string) (RecojoContrato::query()->whereKey($id)->value('destino') ?? '');
        } elseif ($tipoPaquete === 'ORDI') {
            $destino = (string) (PaqueteOrdi::query()->whereKey($id)->value('ciudad') ?? '');
        } elseif ($tipoPaquete === 'CERTI') {
            $destino = (string) (PaqueteCerti::query()->whereKey($id)->value('cuidad') ?? '');
        } elseif ($tipoPaquete === 'SOLICITUD') {
            $destino = (string) (SolicitudCliente::query()->whereKey($id)->value('ciudad') ?? '');
        } elseif ($tipoPaquete === 'POSTAL_SHOPPER') {
            $destino = (string) (PaqueteIntPostalShepper::query()->whereKey($id)->value('destino') ?? '');
        }

        $destinoNorm = strtoupper(trim($destino));
        $assigneeCityNorm = strtoupper(trim($assigneeCity));

        if ($estadoProvinciaId > 0 && $destinoNorm !== '' && $assigneeCityNorm !== '' && $destinoNorm !== $assigneeCityNorm) {
            return $estadoProvinciaId;
        }

        if ($estadoRecibidoId > 0) {
            return $estadoRecibidoId;
        }

        if ($estadoAlmacenId > 0) {
            return $estadoAlmacenId;
        }

        return 0;
    }

    private function resolveVentanillaLikeStateId(string $tipoPaquete): int
    {
        if (in_array($tipoPaquete, ['EMS', 'SOLICITUD'], true)) {
            $estadoVentanillaEms = $this->safeResolveEstadoByName('VENTANILLA EMS');
            if ($estadoVentanillaEms > 0) {
                return $estadoVentanillaEms;
            }
        }

        return $this->safeResolveEstadoByName('VENTANILLA');
    }

    private function inferPreviousStateByPackageContext(string $tipoPaquete, int $id, string $assigneeCity): int
    {
        $estadoAlmacenId = $this->safeResolveEstadoByName('ALMACEN');
        $estadoRecibidoId = $this->safeResolveEstadoByName('RECIBIDO');
        $estadoProvinciaId = $this->safeResolveEstadoByName('PROVINCIA');

        $origen = '';
        $destino = '';

        if ($tipoPaquete === 'EMS') {
            $pkg = PaqueteEms::query()->whereKey($id)->first(['origen', 'ciudad']);
            $origen = (string) ($pkg->origen ?? '');
            $destino = (string) ($pkg->ciudad ?? '');
        } elseif ($tipoPaquete === 'CONTRATO') {
            $pkg = RecojoContrato::query()->whereKey($id)->first(['origen', 'destino']);
            $origen = (string) ($pkg->origen ?? '');
            $destino = (string) ($pkg->destino ?? '');
        } elseif ($tipoPaquete === 'ORDI') {
            $pkg = PaqueteOrdi::query()->whereKey($id)->first(['ciudad']);
            $destino = (string) ($pkg->ciudad ?? '');
        } elseif ($tipoPaquete === 'CERTI') {
            $pkg = PaqueteCerti::query()->whereKey($id)->first(['cuidad']);
            $destino = (string) ($pkg->cuidad ?? '');
        } elseif ($tipoPaquete === 'SOLICITUD') {
            $pkg = SolicitudCliente::query()->whereKey($id)->first(['origen', 'ciudad']);
            $origen = (string) ($pkg->origen ?? '');
            $destino = (string) ($pkg->ciudad ?? '');
        } elseif ($tipoPaquete === 'POSTAL_SHOPPER') {
            $pkg = PaqueteIntPostalShepper::query()->whereKey($id)->first(['origen', 'destino']);
            $origen = (string) ($pkg->origen ?? '');
            $destino = (string) ($pkg->destino ?? '');
        }

        $origenNorm = strtoupper(trim($origen));
        $destinoNorm = strtoupper(trim($destino));
        $assigneeCityNorm = strtoupper(trim($assigneeCity));

        if ($assigneeCityNorm !== '') {
            if ($destinoNorm !== '' && $destinoNorm === $assigneeCityNorm && $estadoRecibidoId > 0) {
                return $estadoRecibidoId;
            }

            if ($origenNorm !== '' && $origenNorm === $assigneeCityNorm && $estadoAlmacenId > 0) {
                return $estadoAlmacenId;
            }
        }

        if ($estadoProvinciaId > 0 && $destinoNorm !== '' && $assigneeCityNorm !== '' && $destinoNorm !== $assigneeCityNorm) {
            return $estadoProvinciaId;
        }

        if ($estadoRecibidoId > 0 && $destinoNorm !== '') {
            return $estadoRecibidoId;
        }

        if ($estadoAlmacenId > 0) {
            return $estadoAlmacenId;
        }

        if ($estadoProvinciaId > 0) {
            return $estadoProvinciaId;
        }

        return $this->resolveEstadoAsignadoId();
    }

    private function resolveDynamicEventId(string $eventName): int
    {
        return (int) Evento::query()->firstOrCreate([
            'nombre_evento' => $eventName,
        ])->id;
    }

    private function assignmentEventName(?User $actor, ?User $assignee): string
    {
        $actorName = trim((string) ($actor?->name ?? 'SIN USUARIO'));
        $assigneeName = trim((string) ($assignee?->name ?? 'SIN USUARIO'));

        return 'Paquete en camino para entrega fisica. Asignado a CARTERO por '
            .($actorName !== '' ? $actorName : 'SIN USUARIO')
            .' a '
            .($assigneeName !== '' ? $assigneeName : 'SIN USUARIO')
            .'.';
    }

    private function changeCarteroEventName(?User $actor, ?User $previousAssignee, ?User $newAssignee): string
    {
        $actorName = trim((string) ($actor?->name ?? 'SIN USUARIO'));
        $previousName = trim((string) ($previousAssignee?->name ?? 'SIN CARTERO'));
        $newName = trim((string) ($newAssignee?->name ?? 'SIN USUARIO'));

        return 'Cambio de cartero realizado por '
            .($actorName !== '' ? $actorName : 'SIN USUARIO')
            .'. De '
            .($previousName !== '' ? $previousName : 'SIN CARTERO')
            .' a '
            .($newName !== '' ? $newName : 'SIN USUARIO')
            .'.';
    }

    private function removeCarteroEventName(?User $actor): string
    {
        $actorName = trim((string) ($actor?->name ?? 'SIN USUARIO'));

        return self::EVENTO_DESASIGNAR_CARTERO.' Ejecutado por '
            .($actorName !== '' ? $actorName : 'SIN USUARIO')
            .'.';
    }

    private function assignedToAnotherUserConflicts(array $items, int $assigneeUserId, bool $lockForUpdate = false): array
    {
        if ($assigneeUserId <= 0 || $items === []) {
            return [];
        }

        $idsByType = collect(['EMS', 'CERTI', 'ORDI', 'CONTRATO', 'SOLICITUD', 'POSTAL_SHOPPER'])
            ->mapWithKeys(function ($type) use ($items) {
                return [
                    $type => collect($items)
                        ->where('tipo_paquete', $type)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => $id > 0)
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all();

        if (collect($idsByType)->flatten()->isEmpty()) {
            return [];
        }

        $assignmentsQuery = Cartero::query()
            ->with('user:id,name')
            ->whereNotNull('id_user')
            ->where('id_user', '<>', $assigneeUserId)
            ->where('id_estados', $this->resolveEstadoCarteroId())
            ->where(function ($query) use ($idsByType) {
                if ($idsByType['EMS'] !== []) {
                    $query->orWhereIn('id_paquetes_ems', $idsByType['EMS']);
                }
                if ($idsByType['CERTI'] !== []) {
                    $query->orWhereIn('id_paquetes_certi', $idsByType['CERTI']);
                }
                if ($idsByType['ORDI'] !== []) {
                    $query->orWhereIn('id_paquetes_ordi', $idsByType['ORDI']);
                }
                if ($idsByType['CONTRATO'] !== []) {
                    $query->orWhereIn('id_paquetes_contrato', $idsByType['CONTRATO']);
                }
                if ($idsByType['SOLICITUD'] !== []) {
                    $query->orWhereIn('id_solicitud_cliente', $idsByType['SOLICITUD']);
                }
                if ($idsByType['POSTAL_SHOPPER'] !== []) {
                    $query->orWhereIn('id_paquetes_int_postalshepper', $idsByType['POSTAL_SHOPPER']);
                }
            });

        if ($lockForUpdate) {
            $assignmentsQuery->lockForUpdate();
        }

        $assignments = $assignmentsQuery->get();

        if ($assignments->isEmpty()) {
            return [];
        }

        $codes = [
            'EMS' => PaqueteEms::query()->whereIn('id', $idsByType['EMS'])->pluck('codigo', 'id')->all(),
            'CERTI' => PaqueteCerti::query()->whereIn('id', $idsByType['CERTI'])->pluck('codigo', 'id')->all(),
            'ORDI' => PaqueteOrdi::query()->whereIn('id', $idsByType['ORDI'])->pluck('codigo', 'id')->all(),
            'CONTRATO' => RecojoContrato::query()->whereIn('id', $idsByType['CONTRATO'])->pluck('codigo', 'id')->all(),
            'SOLICITUD' => SolicitudCliente::query()
                ->whereIn('id', $idsByType['SOLICITUD'])
                ->select(['id', DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO') as codigo")])
                ->pluck('codigo', 'id')
                ->all(),
            'POSTAL_SHOPPER' => PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsByType['POSTAL_SHOPPER'])
                ->pluck('codigo', 'id')
                ->all(),
        ];

        return $assignments
            ->map(function (Cartero $assignment) use ($codes) {
                [$type, $id] = $this->assignmentTypeAndPackageId($assignment);
                $code = $codes[$type][$id] ?? ('ID '.$id);
                $assignedTo = trim((string) optional($assignment->user)->name);

                return "{$type} {$code} ya esta asignado a ".($assignedTo !== '' ? $assignedTo : 'otro usuario').'.';
            })
            ->unique()
            ->values()
            ->all();
    }

    private function packageDestinationConflicts(array $items, string $expectedCity): array
    {
        $expectedCity = $this->normalizeUserCity($expectedCity);
        if ($expectedCity === '' || $items === []) {
            return [];
        }

        $idsByType = collect(['EMS', 'CERTI', 'ORDI', 'CONTRATO', 'SOLICITUD', 'POSTAL_SHOPPER'])
            ->mapWithKeys(function ($type) use ($items) {
                return [
                    $type => collect($items)
                        ->where('tipo_paquete', $type)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => $id > 0)
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all();

        $rows = collect();

        if ($idsByType['EMS'] !== []) {
            $rows = $rows->concat(PaqueteEms::query()
                ->whereIn('id', $idsByType['EMS'])
                ->get(['id', 'codigo', 'ciudad'])
                ->map(fn ($item) => ['tipo' => 'EMS', 'codigo' => $item->codigo, 'ciudad' => $item->ciudad]));
        }

        if ($idsByType['CERTI'] !== []) {
            $rows = $rows->concat(PaqueteCerti::query()
                ->whereIn('id', $idsByType['CERTI'])
                ->get(['id', 'codigo', 'cuidad'])
                ->map(fn ($item) => ['tipo' => 'CERTI', 'codigo' => $item->codigo, 'ciudad' => $item->cuidad]));
        }

        if ($idsByType['ORDI'] !== []) {
            $rows = $rows->concat(PaqueteOrdi::query()
                ->whereIn('id', $idsByType['ORDI'])
                ->get(['id', 'codigo', 'ciudad'])
                ->map(fn ($item) => ['tipo' => 'ORDI', 'codigo' => $item->codigo, 'ciudad' => $item->ciudad]));
        }

        if ($idsByType['CONTRATO'] !== []) {
            $rows = $rows->concat(RecojoContrato::query()
                ->whereIn('id', $idsByType['CONTRATO'])
                ->get(['id', 'codigo', 'destino'])
                ->map(fn ($item) => ['tipo' => 'CONTRATO', 'codigo' => $item->codigo, 'ciudad' => $item->destino]));
        }

        if ($idsByType['SOLICITUD'] !== []) {
            $rows = $rows->concat(SolicitudCliente::query()
                ->whereIn('id', $idsByType['SOLICITUD'])
                ->select(['id', DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO') as codigo"), 'ciudad'])
                ->get()
                ->map(fn ($item) => ['tipo' => 'SOLICITUD', 'codigo' => $item->codigo, 'ciudad' => $item->ciudad]));
        }

        if ($idsByType['POSTAL_SHOPPER'] !== []) {
            $rows = $rows->concat(PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsByType['POSTAL_SHOPPER'])
                ->get(['id', 'codigo', 'destino'])
                ->map(fn ($item) => ['tipo' => 'POSTAL_SHOPPER', 'codigo' => $item->codigo, 'ciudad' => $item->destino]));
        }

        return $rows
            ->filter(fn ($row) => $this->normalizeUserCity((string) ($row['ciudad'] ?? '')) !== $expectedCity)
            ->map(function ($row) use ($expectedCity) {
                $destino = trim((string) ($row['ciudad'] ?? 'SIN DESTINO'));

                return "{$row['tipo']} {$row['codigo']} tiene destino {$destino}, no {$expectedCity}.";
            })
            ->values()
            ->all();
    }

    private function distributionEligibilityConflicts(array $items, string $userCity): array
    {
        $userCity = $this->normalizeUserCity($userCity);
        if ($userCity === '' || $items === []) {
            return [];
        }

        return $this->distributionEligibilityRowsForItems($items)
            ->map(function ($row) use ($userCity) {
                return $this->distributionEligibilityMessageForRow($row, $userCity);
            })
            ->filter()
            ->values()
            ->all();
    }

    private function distributionEligibilityRowsForItems(array $items)
    {
        $idsByType = collect(['EMS', 'CERTI', 'ORDI', 'CONTRATO', 'SOLICITUD', 'POSTAL_SHOPPER'])
            ->mapWithKeys(function ($type) use ($items) {
                return [
                    $type => collect($items)
                        ->where('tipo_paquete', $type)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => $id > 0)
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all();

        $rows = collect();

        if ($idsByType['EMS'] !== []) {
            $rows = $rows->concat(PaqueteEms::query()
                ->whereIn('id', $idsByType['EMS'])
                ->get(['id', 'codigo', 'origen', 'ciudad', 'estado_id'])
                ->map(fn ($item) => ['tipo' => 'EMS', 'codigo' => $item->codigo, 'origen' => $item->origen, 'ciudad' => $item->ciudad, 'estado_id' => (int) $item->estado_id]));
        }

        if ($idsByType['CERTI'] !== []) {
            $rows = $rows->concat(PaqueteCerti::query()
                ->whereIn('id', $idsByType['CERTI'])
                ->get(['id', 'codigo', 'cuidad', 'fk_estado'])
                ->map(fn ($item) => ['tipo' => 'CERTI', 'codigo' => $item->codigo, 'origen' => null, 'ciudad' => $item->cuidad, 'estado_id' => (int) $item->fk_estado]));
        }

        if ($idsByType['ORDI'] !== []) {
            $rows = $rows->concat(PaqueteOrdi::query()
                ->whereIn('id', $idsByType['ORDI'])
                ->get(['id', 'codigo', 'ciudad', 'fk_estado'])
                ->map(fn ($item) => ['tipo' => 'ORDI', 'codigo' => $item->codigo, 'origen' => null, 'ciudad' => $item->ciudad, 'estado_id' => (int) $item->fk_estado]));
        }

        if ($idsByType['CONTRATO'] !== []) {
            $rows = $rows->concat(RecojoContrato::query()
                ->whereIn('id', $idsByType['CONTRATO'])
                ->get(['id', 'codigo', 'origen', 'destino', 'estados_id'])
                ->map(fn ($item) => ['tipo' => 'CONTRATO', 'codigo' => $item->codigo, 'origen' => $item->origen, 'ciudad' => $item->destino, 'estado_id' => (int) $item->estados_id]));
        }

        if ($idsByType['SOLICITUD'] !== []) {
            $rows = $rows->concat(SolicitudCliente::query()
                ->whereIn('id', $idsByType['SOLICITUD'])
                ->select(['id', DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO') as codigo"), 'origen', 'ciudad', 'estado_id'])
                ->get()
                ->map(fn ($item) => ['tipo' => 'SOLICITUD', 'codigo' => $item->codigo, 'origen' => $item->origen, 'ciudad' => $item->ciudad, 'estado_id' => (int) $item->estado_id]));
        }

        if ($idsByType['POSTAL_SHOPPER'] !== []) {
            $rows = $rows->concat(PaqueteIntPostalShepper::query()
                ->whereIn('id', $idsByType['POSTAL_SHOPPER'])
                ->get(['id', 'codigo', 'origen', 'destino', 'estados_id'])
                ->map(fn ($item) => ['tipo' => 'POSTAL_SHOPPER', 'codigo' => $item->codigo, 'origen' => $item->origen, 'ciudad' => $item->destino, 'estado_id' => (int) $item->estados_id]));
        }

        return $rows;
    }

    private function filterDistributionEligibleRows($rows, string $userCity)
    {
        $userCity = $this->normalizeUserCity($userCity);
        if ($userCity === '') {
            return collect();
        }

        return collect($rows)
            ->filter(fn ($row) => $this->distributionEligibilityMessageForRow((array) $row, $userCity) === null)
            ->values();
    }

    private function findDistributionLookupIssue(string $codigo, string $userCity): ?array
    {
        $codigo = $this->normalizeUserCity($codigo);
        $userCity = $this->normalizeUserCity($userCity);

        if ($codigo === '' || $userCity === '') {
            return null;
        }

        $row = $this->findDistributionPackageByCode($codigo);
        if (! $row) {
            return null;
        }

        $message = $this->distributionEligibilityMessageForRow($row, $userCity);
        if ($message === null) {
            return null;
        }

        return [
            'message' => $message,
            'tracking_url' => $this->trackingUrlForPackage(
                (string) ($row['tipo'] ?? ''),
                (string) ($row['codigo'] ?? '')
            ),
        ];
    }

    private function findDistributionPackageByCode(string $codigo): ?array
    {
        $ems = PaqueteEms::query()
            ->whereRaw('TRIM(UPPER(codigo)) = ?', [$codigo])
            ->first(['codigo', 'origen', 'ciudad', 'estado_id']);
        if ($ems) {
            return ['tipo' => 'EMS', 'codigo' => $ems->codigo, 'origen' => $ems->origen, 'ciudad' => $ems->ciudad, 'estado_id' => (int) $ems->estado_id];
        }

        $certi = PaqueteCerti::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('TRIM(UPPER(codigo)) = ?', [$codigo])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(cod_especial, \'\'))) = ?', [$codigo]);
            })
            ->first(['codigo', 'cuidad', 'fk_estado']);
        if ($certi) {
            return ['tipo' => 'CERTI', 'codigo' => $certi->codigo, 'origen' => null, 'ciudad' => $certi->cuidad, 'estado_id' => (int) $certi->fk_estado];
        }

        $ordi = PaqueteOrdi::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('TRIM(UPPER(codigo)) = ?', [$codigo])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(cod_especial, \'\'))) = ?', [$codigo]);
            })
            ->first(['codigo', 'ciudad', 'fk_estado']);
        if ($ordi) {
            return ['tipo' => 'ORDI', 'codigo' => $ordi->codigo, 'origen' => null, 'ciudad' => $ordi->ciudad, 'estado_id' => (int) $ordi->fk_estado];
        }

        $contrato = RecojoContrato::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('TRIM(UPPER(codigo)) = ?', [$codigo])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(cod_especial, \'\'))) = ?', [$codigo]);
            })
            ->first(['codigo', 'origen', 'destino', 'estados_id']);
        if ($contrato) {
            return ['tipo' => 'CONTRATO', 'codigo' => $contrato->codigo, 'origen' => $contrato->origen, 'ciudad' => $contrato->destino, 'estado_id' => (int) $contrato->estados_id];
        }

        $solicitud = SolicitudCliente::query()
            ->where(function ($query) use ($codigo) {
                $query->whereRaw('TRIM(UPPER(COALESCE(codigo_solicitud, \'\'))) = ?', [$codigo])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(barcode, \'\'))) = ?', [$codigo])
                    ->orWhereRaw('TRIM(UPPER(COALESCE(cod_especial, \'\'))) = ?', [$codigo]);
            })
            ->select([DB::raw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), ''), 'SIN CODIGO') as codigo"), 'origen', 'ciudad', 'estado_id'])
            ->first();
        if ($solicitud) {
            return ['tipo' => 'SOLICITUD', 'codigo' => $solicitud->codigo, 'origen' => $solicitud->origen, 'ciudad' => $solicitud->ciudad, 'estado_id' => (int) $solicitud->estado_id];
        }

        $postalShopper = PaqueteIntPostalShepper::query()
            ->whereRaw('TRIM(UPPER(codigo)) = ?', [$codigo])
            ->first(['codigo', 'origen', 'destino', 'estados_id']);
        if ($postalShopper) {
            return ['tipo' => 'POSTAL_SHOPPER', 'codigo' => $postalShopper->codigo, 'origen' => $postalShopper->origen, 'ciudad' => $postalShopper->destino, 'estado_id' => (int) $postalShopper->estados_id];
        }

        return null;
    }

    private function distributionEligibilityMessageForRow(array $row, string $userCity): ?string
    {
        static $distributionStateIds = null;

        if ($distributionStateIds === null) {
            $distributionStateIds = [
                'almacen' => $this->safeResolveEstadoByName('ALMACEN'),
                'recibido' => $this->safeResolveEstadoByName('RECIBIDO'),
            ];
        }

        $userCity = $this->normalizeUserCity($userCity);
        $codigo = trim((string) ($row['codigo'] ?? 'SIN CODIGO'));
        $tipo = trim((string) ($row['tipo_paquete'] ?? $row['tipo'] ?? 'PAQUETE'));
        $destino = $this->normalizeUserCity((string) ($row['ciudad'] ?? ''));
        $origen = $this->normalizeUserCity((string) ($row['origen'] ?? ''));
        $estadoId = (int) ($row['estado_id'] ?? 0);
        $estadoAlmacenId = (int) ($distributionStateIds['almacen'] ?? 0);
        $estadoRecibidoId = (int) ($distributionStateIds['recibido'] ?? 0);
        if ($this->distributionTypeIgnoresRestrictions($tipo)) {
            return null;
        }

        if ($estadoId !== $estadoAlmacenId && $estadoId !== $estadoRecibidoId) {
            return "El paquete {$codigo} no se encuentra en almacen ni recibido. Revisa los eventos del paquete.";
        }

        if ($destino === '' || $destino !== $userCity) {
            return "El paquete {$codigo} no se encuentra en almacen para {$userCity}. Su destino es ".($destino !== '' ? $destino : 'SIN DESTINO').'. Revisa los eventos del paquete.';
        }

        if ($estadoId === $estadoAlmacenId && ($origen === '' || $origen !== $destino)) {
            return "El paquete {$codigo} no se encuentra en almacen de destino; se encuentra en almacen de origen. Revisa los eventos del paquete.";
        }

        return null;
    }

    private function distributionTypeIgnoresRestrictions(string $tipo): bool
    {
        return in_array(mb_strtoupper(trim($tipo)), ['CERTI', 'ORDI'], true);
    }

    private function trackingUrlForPackage(string $tipoPaquete, string $codigo): ?string
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }

        $route = match (mb_strtoupper(trim($tipoPaquete))) {
            'CONTRATO' => 'eventos-contrato.index',
            'CERTI' => 'eventos-certi.index',
            'ORDI' => 'eventos-ordi.index',
            'SOLICITUD', 'TIKTOKER' => 'eventos-tiktoker.index',
            'POSTAL_SHOPPER' => 'eventos-postal-shopper.index',
            default => 'eventos-ems.index',
        };

        return route($route, ['q' => $codigo], false);
    }

    private function assignmentTypeAndPackageId(Cartero $assignment): array
    {
        if ((int) ($assignment->id_paquetes_ems ?? 0) > 0) {
            return ['EMS', (int) $assignment->id_paquetes_ems];
        }
        if ((int) ($assignment->id_paquetes_certi ?? 0) > 0) {
            return ['CERTI', (int) $assignment->id_paquetes_certi];
        }
        if ((int) ($assignment->id_paquetes_ordi ?? 0) > 0) {
            return ['ORDI', (int) $assignment->id_paquetes_ordi];
        }
        if ((int) ($assignment->id_paquetes_contrato ?? 0) > 0) {
            return ['CONTRATO', (int) $assignment->id_paquetes_contrato];
        }
        if ((int) ($assignment->id_paquetes_int_postalshepper ?? 0) > 0) {
            return ['POSTAL_SHOPPER', (int) $assignment->id_paquetes_int_postalshepper];
        }

        return ['SOLICITUD', (int) $assignment->id_solicitud_cliente];
    }

    private function devolucionPackageTypesForUser(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        $roleNames = $user->getRoleNames()
            ->push((string) ($user->role ?? ''))
            ->map(function ($role) {
                $role = mb_strtolower(trim((string) $role));

                return str_replace(['-', '_'], ' ', $role);
            })
            ->filter()
            ->unique()
            ->values();

        $allowedTypes = [];

        foreach ($roleNames as $role) {
            if (str_contains($role, 'ems')) {
                $allowedTypes = array_merge($allowedTypes, ['EMS', 'CONTRATO', 'POSTAL_SHOPPER']);
            }

            if (str_contains($role, 'urbano')) {
                $allowedTypes = array_merge($allowedTypes, ['CERTI', 'ORDI']);
            }
        }

        $allowedTypes = array_values(array_unique($allowedTypes));

        return $allowedTypes === [] ? null : $allowedTypes;
    }

    private function normalizeUserCity(string $city): string
    {
        $city = mb_strtoupper(trim($city));
        $city = preg_replace('/\s+/', ' ', $city) ?? $city;

        return $city;
    }

    private function assignedPackageDestinationCities()
    {
        return collect(self::DEPARTMENT_CAPITALS)
            ->map(fn ($city) => [
                'value' => $city,
                'label' => Str::title(mb_strtolower((string) $city)),
            ]);
    }

    private function isSameUserCity(?User $actor, ?User $assignee): bool
    {
        if (! $actor || ! $assignee) {
            return false;
        }

        $actorCity = $this->normalizeUserCity((string) ($actor->ciudad ?? ''));
        $assigneeCity = $this->normalizeUserCity((string) ($assignee->ciudad ?? ''));

        if ($actorCity === '' || $assigneeCity === '') {
            return false;
        }

        return $actorCity === $assigneeCity;
    }

    private function availableCarteroUsersForActor(?User $actor)
    {
        $actorCity = $this->normalizeUserCity((string) optional($actor)->ciudad);
        if ($actorCity === '') {
            return collect();
        }

        return User::query()
            ->whereHas('roles', function ($query) {
                $query->whereIn(DB::raw('LOWER(name)'), self::DISTRIBUTION_ASSIGNEE_ROLES);
            })
            ->whereRaw('TRIM(UPPER(ciudad)) = ?', [$actorCity])
            ->orderBy('name')
            ->get(['id', 'name', 'ciudad']);
    }

    /**
     * Recupera las salidas desde los eventos, incluso si el paquete ya fue
     * entregado, devuelto o reasignado y dejo de estar en estado CARTERO.
     */
    protected function historicalAssignmentEvents(User $cartero, Carbon $desde, Carbon $hasta)
    {
        $carteroName = mb_strtolower(trim((string) $cartero->name));
        $changeSuffix = '% a '.$carteroName.'.';
        $encargadoSuffix = '%asigno al cartero: '.$carteroName.'.';
        $rows = collect();

        foreach ([
            'EMS' => 'eventos_ems',
            'CERTI' => 'eventos_certi',
            'ORDI' => 'eventos_ordi',
            'CONTRATO' => 'eventos_contrato',
            'SOLICITUD' => 'eventos_tiktoker',
            'POSTAL_SHOPPER' => 'eventos_postal_shopper',
        ] as $tipo => $table) {
            $supportsEventDetail = Schema::hasColumn($table, 'detalle_evento');
            $eventTextSql = $supportsEventDetail
                ? "LOWER(COALESCE(NULLIF(TRIM(ep.detalle_evento), ''), e.nombre_evento))"
                : 'LOWER(e.nombre_evento)';
            $eventDisplaySql = $supportsEventDetail
                ? "COALESCE(NULLIF(TRIM(ep.detalle_evento), ''), e.nombre_evento)"
                : 'e.nombre_evento';
            $events = DB::table($table.' as ep')
                ->join('eventos as e', 'e.id', '=', 'ep.evento_id')
                ->whereBetween('ep.created_at', [$desde, $hasta])
                ->where(function ($query) use ($cartero, $changeSuffix, $encargadoSuffix, $eventTextSql) {
                    $query->where(function ($assignment) use ($cartero, $eventTextSql) {
                        $assignment->where('ep.user_id', (int) $cartero->id)
                            ->where(function ($eventName) use ($eventTextSql) {
                                $eventName
                                    ->whereRaw($eventTextSql.' LIKE ?', ['%camino para entrega fisica%'])
                                    ->orWhereRaw($eventTextSql.' LIKE ?', ['%asignado a cartero%'])
                                    ->orWhereRaw($eventTextSql.' LIKE ?', ['%transferido al agente de entrega%']);
                            });
                    })
                        ->orWhere(function ($change) use ($changeSuffix, $eventTextSql) {
                            $change->whereRaw($eventTextSql.' LIKE ?', ['cambio de cartero realizado por%'])
                                ->whereRaw($eventTextSql.' LIKE ?', [$changeSuffix]);
                        })
                        ->orWhereRaw($eventTextSql.' LIKE ?', [$encargadoSuffix]);
                })
                ->orderBy('ep.created_at')
                ->orderBy('ep.id')
                ->get([
                    'ep.codigo',
                    'ep.created_at as fecha_evento',
                    DB::raw($eventDisplaySql.' as evento'),
                ])
                ->map(fn ($event) => [
                    'tipo_paquete' => $tipo,
                    'codigo' => trim((string) $event->codigo),
                    'fecha_evento' => Carbon::parse($event->fecha_evento),
                    'evento' => trim((string) $event->evento),
                ]);

            $rows = $rows->concat($events);
        }

        return $rows
            ->filter(fn (array $row) => $row['codigo'] !== '')
            ->sortBy('fecha_evento')
            ->unique(fn (array $row) => $row['tipo_paquete'].'|'.mb_strtoupper($row['codigo']))
            ->values();
    }

    private function getCodigosPorTipo(string $tipoPaquete, array $ids)
    {
        if ($tipoPaquete === 'EMS') {
            return PaqueteEms::query()
                ->whereIn('id', $ids)
                ->pluck('codigo');
        }

        if ($tipoPaquete === 'CERTI') {
            return PaqueteCerti::query()
                ->whereIn('id', $ids)
                ->pluck('codigo');
        }

        if ($tipoPaquete === 'ORDI') {
            return PaqueteOrdi::query()
                ->whereIn('id', $ids)
                ->pluck('codigo');
        }

        if ($tipoPaquete === 'CONTRATO') {
            return RecojoContrato::query()
                ->whereIn('id', $ids)
                ->pluck('codigo');
        }

        if ($tipoPaquete === 'SOLICITUD') {
            return SolicitudCliente::query()
                ->whereIn('id', $ids)
                ->selectRaw("COALESCE(NULLIF(TRIM(codigo_solicitud), ''), NULLIF(TRIM(barcode), '')) as codigo")
                ->pluck('codigo');
        }

        if ($tipoPaquete === 'POSTAL_SHOPPER') {
            return PaqueteIntPostalShepper::query()
                ->whereIn('id', $ids)
                ->pluck('codigo');
        }

        return collect();
    }

    private function resolveTablaEventosPorTipo(string $tipoPaquete): string
    {
        if ($tipoPaquete === 'EMS') {
            return 'eventos_ems';
        }

        if ($tipoPaquete === 'CERTI') {
            return 'eventos_certi';
        }

        if ($tipoPaquete === 'ORDI') {
            return 'eventos_ordi';
        }

        if ($tipoPaquete === 'CONTRATO') {
            return 'eventos_contrato';
        }

        if ($tipoPaquete === 'SOLICITUD') {
            return 'eventos_tiktoker';
        }

        if ($tipoPaquete === 'POSTAL_SHOPPER') {
            return 'eventos_postal_shopper';
        }

        throw ValidationException::withMessages([
            'tipo_paquete' => "Tipo de paquete no soportado para eventos: {$tipoPaquete}.",
        ]);
    }

    private function resolveEstadoAsignadoId(): int
    {
        return $this->resolveEstadoByName('ASIGNADO');
    }

    private function resolveEstadoCarteroId(): int
    {
        return $this->resolveEstadoByName('CARTERO');
    }

    private function resolveEstadoDomicilioId(): int
    {
        return $this->resolveEstadoByName('DOMICILIO');
    }

    private function resolveEstadoDevolucionId(): int
    {
        return $this->resolveEstadoByName('DEVOLUCION');
    }

    private function resolveEstadoProvinciaId(): int
    {
        return $this->resolveEstadoByName('PROVINCIA');
    }

    private function findAssignmentForUser(string $tipoPaquete, int $id, int $userId, int $estadoId): Cartero
    {
        return Cartero::query()
            ->where('id_user', $userId)
            ->where('id_estados', $estadoId)
            ->where(function ($q) use ($tipoPaquete, $id) {
                if ($tipoPaquete === 'EMS') {
                    $q->where('id_paquetes_ems', $id);
                } elseif ($tipoPaquete === 'SOLICITUD') {
                    $q->where('id_solicitud_cliente', $id);
                } elseif ($tipoPaquete === 'ORDI') {
                    $q->where('id_paquetes_ordi', $id);
                } elseif ($tipoPaquete === 'CONTRATO') {
                    $q->where('id_paquetes_contrato', $id);
                } elseif ($tipoPaquete === 'POSTAL_SHOPPER') {
                    $q->where('id_paquetes_int_postalshepper', $id);
                } else {
                    $q->where('id_paquetes_certi', $id);
                }
            })
            ->firstOrFail();
    }

    private function findAssignmentForUserByStates(string $tipoPaquete, int $id, int $userId, array $estadoIds): Cartero
    {
        return Cartero::query()
            ->where('id_user', $userId)
            ->whereIn('id_estados', $estadoIds)
            ->where(function ($q) use ($tipoPaquete, $id) {
                if ($tipoPaquete === 'EMS') {
                    $q->where('id_paquetes_ems', $id);
                } elseif ($tipoPaquete === 'SOLICITUD') {
                    $q->where('id_solicitud_cliente', $id);
                } elseif ($tipoPaquete === 'ORDI') {
                    $q->where('id_paquetes_ordi', $id);
                } elseif ($tipoPaquete === 'CONTRATO') {
                    $q->where('id_paquetes_contrato', $id);
                } elseif ($tipoPaquete === 'POSTAL_SHOPPER') {
                    $q->where('id_paquetes_int_postalshepper', $id);
                } else {
                    $q->where('id_paquetes_certi', $id);
                }
            })
            ->firstOrFail();
    }

    private function findAssignmentByStates(string $tipoPaquete, int $id, array $estadoIds): Cartero
    {
        return Cartero::query()
            ->whereIn('id_estados', $estadoIds)
            ->where(function ($q) use ($tipoPaquete, $id) {
                if ($tipoPaquete === 'EMS') {
                    $q->where('id_paquetes_ems', $id);
                } elseif ($tipoPaquete === 'SOLICITUD') {
                    $q->where('id_solicitud_cliente', $id);
                } elseif ($tipoPaquete === 'ORDI') {
                    $q->where('id_paquetes_ordi', $id);
                } elseif ($tipoPaquete === 'CONTRATO') {
                    $q->where('id_paquetes_contrato', $id);
                } elseif ($tipoPaquete === 'POSTAL_SHOPPER') {
                    $q->where('id_paquetes_int_postalshepper', $id);
                } else {
                    $q->where('id_paquetes_certi', $id);
                }
            })
            ->firstOrFail();
    }

    private function getPackageForType(string $tipoPaquete, int $id): array
    {
        if ($tipoPaquete === 'EMS') {
            $pkg = PaqueteEms::query()
                ->where('id', $id)
                ->firstOrFail(['id', 'codigo', 'nombre_destinatario as destinatario', 'ciudad']);

            return [
                'codigo' => $pkg->codigo,
                'destinatario' => $pkg->destinatario,
                'ciudad' => $pkg->ciudad,
            ];
        }

        if ($tipoPaquete === 'CONTRATO') {
            $pkg = RecojoContrato::query()
                ->where('id', $id)
                ->firstOrFail(['id', 'codigo', 'nombre_d as destinatario', 'destino as ciudad']);

            return [
                'codigo' => $pkg->codigo,
                'destinatario' => $pkg->destinatario,
                'ciudad' => $pkg->ciudad,
            ];
        }

        if ($tipoPaquete === 'POSTAL_SHOPPER') {
            $pkg = PaqueteIntPostalShepper::query()
                ->where('id', $id)
                ->firstOrFail(['id', 'codigo', 'direccion_destinatario as destinatario', 'destino as ciudad']);

            return [
                'codigo' => $pkg->codigo,
                'destinatario' => $pkg->destinatario,
                'ciudad' => $pkg->ciudad,
            ];
        }

        if ($tipoPaquete === 'ORDI') {
            $pkg = PaqueteOrdi::query()
                ->where('id', $id)
                ->firstOrFail(['id', 'codigo', 'destinatario', 'ciudad']);

            return [
                'codigo' => $pkg->codigo,
                'destinatario' => $pkg->destinatario,
                'ciudad' => $pkg->ciudad,
            ];
        }

        if ($tipoPaquete === 'SOLICITUD') {
            $pkg = SolicitudCliente::query()
                ->where('id', $id)
                ->firstOrFail(['id', 'codigo_solicitud', 'barcode', 'nombre_destinatario as destinatario', 'ciudad']);

            return [
                'codigo' => (string) ($pkg->codigo_solicitud ?: $pkg->barcode ?: 'SIN CODIGO'),
                'destinatario' => $pkg->destinatario,
                'ciudad' => $pkg->ciudad,
            ];
        }

        $pkg = PaqueteCerti::query()
            ->where('id', $id)
            ->firstOrFail(['id', 'codigo', 'destinatario', 'cuidad as ciudad']);

        return [
            'codigo' => $pkg->codigo,
            'destinatario' => $pkg->destinatario,
            'ciudad' => $pkg->ciudad,
        ];
    }

    private function updatePackageState(
        string $tipoPaquete,
        int $id,
        int $estadoId,
        ?Carbon $occurredAt = null
    ): void {
        $timestampUpdates = $occurredAt !== null ? ['updated_at' => $occurredAt] : [];

        if ($tipoPaquete === 'EMS') {
            PaqueteEms::query()->where('id', $id)->update(['estado_id' => $estadoId] + $timestampUpdates);

            return;
        }

        if ($tipoPaquete === 'CONTRATO') {
            RecojoContrato::query()->where('id', $id)->update(['estados_id' => $estadoId] + $timestampUpdates);

            return;
        }

        if ($tipoPaquete === 'POSTAL_SHOPPER') {
            PaqueteIntPostalShepper::query()->where('id', $id)->update(['estados_id' => $estadoId] + $timestampUpdates);

            return;
        }

        if ($tipoPaquete === 'ORDI') {
            PaqueteOrdi::query()->where('id', $id)->update(['fk_estado' => $estadoId] + $timestampUpdates);

            return;
        }

        if ($tipoPaquete === 'SOLICITUD') {
            SolicitudCliente::query()->where('id', $id)->update(['estado_id' => $estadoId] + $timestampUpdates);

            return;
        }

        PaqueteCerti::query()->where('id', $id)->update(['fk_estado' => $estadoId] + $timestampUpdates);
    }

    private function resolveEstadoByName(string $estadoNombre): int
    {
        $estadoId = Estado::query()
            ->whereRaw('UPPER(nombre_estado) = ?', [mb_strtoupper($estadoNombre)])
            ->value('id');

        if (! $estadoId) {
            throw ValidationException::withMessages([
                'estado' => "No existe el estado {$estadoNombre} en la tabla estados.",
            ]);
        }

        return (int) $estadoId;
    }

    private function safeResolveEstadoByName(string $estadoNombre): int
    {
        try {
            return $this->resolveEstadoByName($estadoNombre);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function nextGuideNumber(): string
    {
        $prefix = 'AGBC';

        $last = DB::table('cartero_guias')
            ->where('guia', 'like', $prefix.'-%')
            ->orWhere('guia', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('guia');

        $next = 1;
        if ($last && preg_match('/^AGBC(\d{5})$/', (string) $last, $matches)) {
            $value = (int) $matches[1];
            if ($value > 0) {
                $next = $value + 1;
            }
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    private function authorizeFeaturePermission(string $permission): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(403, 'No tienes permiso para realizar esta accion.');
        }

        $superAdminRole = (string) config('acl.super_admin_role', 'administrador');

        if ($superAdminRole !== '' && method_exists($user, 'hasRole') && $user->hasRole($superAdminRole)) {
            return;
        }

        if ($user->can($permission)) {
            return;
        }

        abort(403, 'No tienes permiso para realizar esta accion.');
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function authorizeAnyFeaturePermission(array $permissions): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(403, 'No tienes permiso para realizar esta accion.');
        }

        $superAdminRole = (string) config('acl.super_admin_role', 'administrador');

        if ($superAdminRole !== '' && method_exists($user, 'hasRole') && $user->hasRole($superAdminRole)) {
            return;
        }

        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return;
            }
        }

        abort(403, 'No tienes permiso para realizar esta accion.');
    }

    private function authorizeRoutePermission(string $permission): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(403, 'No tienes permiso para acceder a esta ventana o accion.');
        }

        $superAdminRole = (string) config('acl.super_admin_role', 'administrador');

        if ($superAdminRole !== '' && method_exists($user, 'hasRole') && $user->hasRole($superAdminRole)) {
            return;
        }

        if ($user->can($permission)) {
            return;
        }

        abort(403, 'No tienes permiso para acceder a esta ventana o accion.');
    }
}
