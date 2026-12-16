<?php

namespace App\Services;

use App\Support\BoliviaDepartments;
use App\Support\CarteroEvent;
use App\Support\ContractDeliveryImage;
use App\Support\ContractReportScope;
use App\Support\EncargadoEvent;
use App\Support\TiktokerEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PendingDeliveryReport
{
    public const SERVICES = [
        'contratos' => 'Contratos',
        'ems' => 'EMS',
        'express' => 'Delivery Express',
    ];

    private const SOURCES = [
        'contratos' => ['paquetes_contrato', 'eventos_contrato', 'CONTRATO', 'id_paquetes_contrato'],
        'ems' => ['paquetes_ems', 'eventos_ems', 'EMS', 'id_paquetes_ems'],
        'express' => ['solicitud_clientes', 'eventos_tiktoker', 'SOLICITUD', 'id_solicitud_cliente'],
    ];

    private const COURIER_STATES = ['CARTERO', 'ASIGNADO', 'PROVINCIA'];

    private const EMS_WAREHOUSE_EVENT = 295;

    public function build(?string $department, ?string $from, ?string $to, ?string $service = null): array
    {
        $start = $from ? CarbonImmutable::parse($from)->startOfDay() : null;
        $end = $to ? CarbonImmutable::parse($to)->startOfDay() : null;
        $sections = [];
        $total = 0;
        foreach (self::SERVICES as $key => $label) {
            if ($service !== null && $key !== $service) {
                continue;
            }
            $rows = $this->serviceRows($key, $department, $start, $end);
            $total += $rows->count();
            $sections[$key] = [
                'label' => $label,
                'dateLabel' => $key === 'contratos' ? 'Recojo' : 'Ingreso',
                'rows' => $rows,
            ];
        }

        return [
            'departmentLabel' => BoliviaDepartments::LABELS[$department] ?? 'Todos los departamentos',
            'period' => $start && $end ? 'Del '.$start->format('d/m/Y').' al '.$end->format('d/m/Y') : 'Todas las fechas',
            'sections' => $sections,
            'total' => $total,
        ];
    }

    private function packages(string $key): Builder
    {
        [$table, $events, , $assignmentKey] = self::SOURCES[$key];
        $contracts = $key === 'contratos';
        $state = $contracts ? 'p.estados_id' : 'p.estado_id';
        $destination = $contracts ? 'p.destino' : 'p.ciudad';
        $code = $key === 'express'
            ? "COALESCE(NULLIF(TRIM(p.codigo_solicitud), ''), NULLIF(TRIM(p.barcode), ''))"
            : 'TRIM(p.codigo)';

        $packages = DB::table($table.' as p')
            ->join('estados as s', 's.id', '=', $state)
            ->leftJoin('cartero as c', 'c.'.$assignmentKey, '=', 'p.id')
            ->leftJoin('estados as cs', 'cs.id', '=', 'c.id_estados')
            ->leftJoin('users as courier', 'courier.id', '=', 'c.id_user')
            ->whereNotIn(DB::raw('UPPER(TRIM(s.nombre_estado))'), [
                'ENTREGADO', 'CANCELADO', 'ANULADO', 'DEVUELTO', 'SOLICITUD', ...ContractDeliveryImage::RETURN_STATES,
            ])
            ->whereRaw("$code <> ''")
            ->select([
                'p.id', 'p.origen', $destination.' as destino', 's.nombre_estado as state',
                'cs.nombre_estado as assignment_state', 'courier.id as courier_id', 'courier.name as courier', 'courier.ciudad as courier_city',
            ])
            ->selectRaw("$code AS codigo");

        $this->excludePhotos($packages, $table);

        if ($contracts) {
            $company = "COALESCE(NULLIF(TRIM(company.sigla), ''), NULLIF(TRIM(company.nombre), ''))";

            return $packages->leftJoin('users as creator', 'creator.id', '=', 'p.user_id')
                ->join('empresa as company', 'company.id', '=', DB::raw('COALESCE(p.empresa_id, creator.empresa_id)'))
                ->whereRaw("$company IS NOT NULL")
                ->whereNotExists(ContractReportScope::excludedCompanyQuery('p'))
                ->addSelect('p.fecha_recojo as report_date')
                ->selectRaw("$company AS company");
        }

        // EMS y Delivery Express registran el ingreso en el historial, sin fecha_recojo.
        $admission = DB::table($events.' as entry')->selectRaw('MIN(entry.created_at)')
            ->whereRaw("entry.codigo = $code");
        if ($key === 'ems') {
            $admission->where('entry.evento_id', self::EMS_WAREHOUSE_EVENT);
        } else {
            $admission->whereIn('entry.evento_id', DB::table('eventos')->select('id')
                ->whereIn(DB::raw('UPPER(TRIM(nombre_evento))'), [
                    mb_strtoupper(TiktokerEvent::RECIBIDA_ALMACEN), 'SOLICITUD DELIVERY EXPRESS RECIBIDA EN ALMACEN.',
                ]));
        }

        return $packages->selectRaw('COALESCE(('.$admission->toSql().'), p.created_at) AS report_date', $admission->getBindings());
    }

    private function excludePhotos(Builder $packages, string $table): void
    {
        $columns = ['c.imagen', 'c.imagen_devolucion'];
        $assignmentColumns = Schema::getColumnListing('cartero');
        if (in_array('foto', $assignmentColumns, true)) {
            $columns[] = 'c.foto';
        }
        if ($table === 'paquetes_contrato' && in_array('imagen_contrato_anterior', $assignmentColumns, true)) {
            $columns[] = 'c.imagen_contrato_anterior';
        }
        // Las bases anteriores a la migración de imágenes de Contratos aún usan p.imagen.
        if (Schema::hasColumn($table, 'imagen')) {
            $columns[] = 'p.imagen';
        }

        foreach ($columns as $column) {
            $empty = "NULLIF(TRIM($column), '') IS NULL";
            // PostgreSQL puede consultar el tamaño sin descomprimir las fotos en base64.
            $packages->whereRaw(DB::getDriverName() === 'pgsql'
                ? "CASE WHEN OCTET_LENGTH($column) > 2048 THEN FALSE ELSE $empty END"
                : $empty);
        }
    }

    private function serviceRows(string $key, ?string $department, ?CarbonImmutable $start, ?CarbonImmutable $end): Collection
    {
        [, $eventTable, $type] = self::SOURCES[$key];
        $rows = collect();
        $packages = DB::query()->fromSub($this->packages($key), 'guides')
            ->when($start, fn ($query) => $query->where('report_date', '>=', $start))
            ->when($end, fn ($query) => $query->where('report_date', '<', $end->addDay()));

        // El último evento y la asignación se consultan solo en el servicio de la guía, sin límite de fecha.
        $packages->chunkById(500, function (Collection $batch) use ($rows, $department, $eventTable, $type): void {
            $history = DB::table($eventTable.' as ev')
                ->leftJoin('eventos as e', 'e.id', '=', 'ev.evento_id')
                ->leftJoin('users as actor', 'actor.id', '=', 'ev.user_id')
                ->when($type === 'SOLICITUD', fn ($query) => $query->leftJoin('clientes as client', 'client.id', '=', 'ev.cliente_id'))
                ->whereIn('ev.codigo', $batch->pluck('codigo'))
                ->orderByRaw('CASE WHEN ev.created_at IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('ev.created_at')->orderByDesc('ev.id')
                ->get(['ev.codigo', 'ev.created_at', 'ev.evento_id', 'ev.user_id', 'ev.detalle_evento', 'e.nombre_evento',
                    $type === 'SOLICITUD' ? DB::raw("COALESCE(NULLIF(TRIM(actor.name), ''), client.name) as actor") : 'actor.name as actor',
                    'actor.ciudad as city', $type === 'SOLICITUD' ? 'ev.cliente_id' : DB::raw('NULL as cliente_id')])
                ->groupBy('codigo');

            $assignments = DB::table('cartero_assignment_report_items as item')
                ->join('cartero_assignment_reports as r', 'r.id', '=', 'item.cartero_assignment_report_id')
                ->leftJoin('users as courier', 'courier.id', '=', 'r.assigned_user_id')
                ->leftJoin('users as actor', 'actor.id', '=', 'r.actor_user_id')
                ->where('item.tipo_paquete', $type)
                ->whereIn('item.paquete_id', $batch->pluck('id'))
                ->orderByDesc('r.assigned_at')->orderByDesc('r.id')
                ->get(['item.paquete_id', 'r.assigned_user_id', 'courier.name as courier', 'actor.name as actor', 'actor.ciudad as city'])
                ->uniqueStrict('paquete_id')->keyBy('paquete_id');

            foreach ($batch as $package) {
                $events = $history->get($package->codigo, collect());
                if ($events->contains('evento_id', CarteroEvent::ENTREGADO_ID)) {
                    continue;
                }

                [$region, $holder, $reason, $holderKey] = $this->responsibility($package, $events);
                if ($department !== null && $region !== $department) {
                    continue;
                }

                $assignment = $assignments->get($package->id);
                $last = $events->first();
                [$actor, $city] = $this->eventActor($last, $assignment);
                $rows->push([
                    'code' => $package->codigo,
                    'company' => $package->company ?? null,
                    'pickup' => $package->report_date,
                    'origin' => $package->origen ?: '—',
                    'destination' => $package->destino ?: '—',
                    'state' => mb_strtoupper(trim($package->state)),
                    'region' => BoliviaDepartments::LABELS[$region] ?? 'Sin identificar',
                    'holder' => $holder,
                    'holderKey' => $holderKey,
                    'reason' => $reason,
                    'courier' => $this->lastCourier($package, $events, $assignment) ?: '—',
                    'event' => $last?->nombre_evento ?: ($last?->detalle_evento ?: 'Sin evento registrado'),
                    'eventDate' => $last?->created_at,
                    'actor' => $actor ?: '—',
                    'actorRegion' => BoliviaDepartments::LABELS[BoliviaDepartments::forLocation($city)] ?? ($city ?: '—'),
                ]);
            }
        });

        return $rows->sortBy([['region', 'asc'], ['pickup', 'asc'], ['code', 'asc']])->values();
    }

    private function responsibility(object $package, Collection $events): array
    {
        $state = Str::ascii(mb_strtoupper(trim($package->state)));
        $origin = BoliviaDepartments::forLocation($package->origen);
        $destination = BoliviaDepartments::forLocation($package->destino);

        if ($state === 'TRANSITO') {
            return [$destination, 'Regional', 'Regional de destino', 'regional'];
        }
        if ($this->hasCourier($package)) {
            return [BoliviaDepartments::forLocation($package->courier_city) ?? $destination, $package->courier, 'Cartero asignado', 'user:'.$package->courier_id];
        }
        if ($state === 'ALMACEN') {
            return [$origin, 'Regional', 'Almacén de origen', 'regional'];
        }
        if ($state === 'RECIBIDO') {
            $receipt = $events->first(fn ($ev) => in_array((int) $ev->evento_id, [297, 310], true)
                || in_array($ev->nombre_evento, ['Paquete recibido en oficina origen de transito.', TiktokerEvent::RECIBIDA_TRANSITO,
                    'Solicitud Delivery Express recibida en oficina origen de transito.', EncargadoEvent::DEVUELTO_DESTINO], true));
            $region = $receipt?->nombre_evento === EncargadoEvent::DEVUELTO_DESTINO
                ? $destination : BoliviaDepartments::forLocation($receipt?->city);

            return [$region ?? $destination, 'Regional', $region ? 'Oficina de recepción' : 'Regional de destino', 'regional'];
        }

        return [BoliviaDepartments::forLocation($events->first()?->city) ?? $destination, 'Sin asignación', 'Sin cartero activo', 'unknown'];
    }

    private function hasCourier(object $package): bool
    {
        // Al devolver a almacén, cartero.id_user puede guardar al operador de la devolución.
        return filled($package->courier)
            && in_array(mb_strtoupper(trim($package->state)), self::COURIER_STATES, true)
            && in_array(mb_strtoupper(trim((string) $package->assignment_state)), self::COURIER_STATES, true);
    }

    private function eventActor(?object $event, ?object $assignment): array
    {
        // En la asignación, el user_id del evento corresponde al destinatario de la asignación.
        if ($event && $this->isAssignment($event)) {
            if ($assignment?->actor && $assignment->assigned_user_id === $event->user_id) {
                return [$assignment->actor, $assignment->city];
            }
            $detail = $event->detalle_evento ?: $event->nombre_evento;
            if (preg_match('/Asignado a CARTERO por (.+?) a .+\.$/iu', (string) $detail, $matches)) {
                return [$matches[1], null];
            }
        }

        return [$event?->actor, $event?->city];
    }

    private function isAssignment(object $event): bool
    {
        // También existen asignaciones anteriores a la unificación de eventos de cartero.
        return (int) $event->evento_id === 184 || $event->nombre_evento === CarteroEvent::ASIGNADO
            || Str::contains(mb_strtolower((string) $event->nombre_evento), [
                'asignado a cartero', 'camino para entrega fisica', 'transferido al agente de entrega',
            ]);
    }

    private function lastCourier(object $package, Collection $events, ?object $assignment): ?string
    {
        if ($this->hasCourier($package)) {
            return $package->courier;
        }
        foreach ($events as $event) {
            $detail = $event->detalle_evento ?: $event->nombre_evento;
            if (preg_match('/(?:Cambio de cartero realizado por .+\. De .+ a |Asign[oó] al cartero: )(.+)\.$/iu', (string) $detail, $matches)
                || preg_match('/Cartero anterior: (.+)\. El envio quedo sin cartero/iu', (string) $detail, $matches)) {
                return $matches[1];
            }
            if ($this->isAssignment($event)) {
                return $event->actor ?: $assignment?->courier;
            }
        }

        // Una asignación previa puede conservarse aunque el estado de la guía ya sea otro.
        if (in_array(mb_strtoupper(trim((string) $package->assignment_state)), self::COURIER_STATES, true)) {
            return $package->courier ?: $assignment?->courier;
        }

        return $assignment?->courier;
    }
}
