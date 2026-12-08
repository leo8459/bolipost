<?php

namespace App\Services;

use App\Support\BoliviaDepartments;
use App\Support\CarteroEvent;
use App\Support\ContractReportScope;
use App\Support\EncargadoEvent;
use App\Support\TiktokerEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RegionalOperationsReport
{
    public const TIMEZONE = 'America/La_Paz';

    private const CN33_DISPATCH = 240;

    private const TRANSIT_RECEIPT = 297;

    private const DESTINATION_RECEIPT = 310;

    private const SENT_TO_COUNTER = 312;

    private const LEGACY_COURIER_ASSIGNMENT = 184;

    private const ACTOR_LOCATION = "UPPER(TRIM(REPLACE(actor.ciudad, 'í', 'Í')))";

    private const SERVICES = [
        'ems' => ['EMS', 'paquetes_ems', 'eventos_ems', 'estado_id', 'ciudad', 'id_paquetes_ems'],
        'contratos' => ['Contratos', 'paquetes_contrato', 'eventos_contrato', 'estados_id', 'destino', 'id_paquetes_contrato'],
        'express' => ['Delivery Express', 'solicitud_clientes', 'eventos_tiktoker', 'estado_id', 'ciudad', 'id_solicitud_cliente'],
    ];

    public function build(?string $department, string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from, self::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($to, self::TIMEZONE)->addDay()->startOfDay()->setTimezone(config('app.timezone'));
        $regions = array_map(
            BoliviaDepartments::aliases(...),
            $department === null ? array_keys(BoliviaDepartments::LABELS) : [$department],
        );
        $locations = array_merge(...$regions);
        $states = DB::table('estados')
            ->whereIn(DB::raw('UPPER(TRIM(nombre_estado))'), ['CANCELADO', 'ENTREGADO'])
            ->selectRaw('id, UPPER(TRIM(nombre_estado)) AS state_name')
            ->get()->pluck('id', 'state_name');
        $dispatchIds = [self::CN33_DISPATCH, ...$this->eventIds([
            TiktokerEvent::ENVIADA_SACA_INTERNA, 'Solicitud Delivery Express enviada en saca interna.',
        ])];
        $expressReceipts = $this->eventIds([
            TiktokerEvent::RECIBIDA_TRANSITO, 'Solicitud Delivery Express recibida en oficina origen de transito.',
        ]);
        $counterIds = [self::SENT_TO_COUNTER, ...$this->eventIds([
            TiktokerEvent::RECIBIDA_VENTANILLA, 'Solicitud Delivery Express recibida en ventanilla EMS.',
            CarteroEvent::INTENTO_VENTANILLA, EncargadoEvent::DEVUELTO_VENTANILLA,
        ])];
        $assignmentIds = [self::LEGACY_COURIER_ASSIGNMENT, ...$this->eventIds([
            CarteroEvent::ASIGNADO, CarteroEvent::CAMBIADO, EncargadoEvent::CARTERO_CAMBIADO,
        ])];

        $services = [];
        $couriers = [];

        foreach (self::SERVICES as $key => [$label, $table, $eventTable, $state, $destination, $assignmentKey]) {
            $receiptIds = [self::TRANSIT_RECEIPT, self::DESTINATION_RECEIPT];
            if ($key === 'express') {
                $receiptIds = [...$receiptIds, ...$expressReceipts];
            }
            $code = $key === 'express'
                ? "COALESCE(NULLIF(TRIM(pkg.codigo_solicitud), ''), NULLIF(TRIM(pkg.barcode), ''))"
                : 'pkg.codigo';
            $events = DB::table($eventTable.' as ev')
                ->join($table.' as pkg', 'ev.codigo', '=', DB::raw($code))
                ->join('users as actor', 'actor.id', '=', 'ev.user_id')
                ->whereIn(DB::raw(self::ACTOR_LOCATION), $locations)
                ->where('ev.created_at', '>=', $start)
                ->where('ev.created_at', '<', $end)
                ->whereRaw("TRIM(ev.codigo) <> ''");

            if ($states->has('CANCELADO')) {
                $events->where(fn (Builder $query) => $query->whereNull('pkg.'.$state)
                    ->orWhere('pkg.'.$state, '<>', $states['CANCELADO']));
            }
            if ($key === 'contratos') {
                $events->whereNotExists(ContractReportScope::excludedCompanyQuery('pkg'));
            }

            $counts = $this->movementTotals($events, $key, $dispatchIds, $receiptIds, $destination, $regions);
            $services[$key] = ['label' => $label, ...$counts];

            $deliveries = $this->courierTotals($events, $eventTable, $assignmentKey, $states->get('ENTREGADO'), $counterIds, $assignmentIds);
            foreach ($deliveries as $row) {
                $couriers[$row->user_id] ??= ['name' => $row->name, 'total' => 0, 'services' => []];
                $couriers[$row->user_id]['services'][$key] = (int) $row->total;
                $couriers[$row->user_id]['total'] += (int) $row->total;
            }
        }

        $totals = [];
        foreach (['dispatched', 'dispatch_weight', 'received', 'receipt_weight'] as $metric) {
            $totals[$metric] = array_sum(array_column($services, $metric));
        }

        $couriers = collect($couriers)->sortBy([['total', 'desc'], ['name', 'asc']])->values();
        $totals['courier_deliveries'] = $couriers->sum('total');

        return [
            'department' => $department,
            'departmentLabel' => $department === null ? 'Todos los departamentos' : BoliviaDepartments::LABELS[$department],
            'periodLabel' => $start->setTimezone(self::TIMEZONE)->format('d/m/Y').' al '.$end->setTimezone(self::TIMEZONE)->subDay()->format('d/m/Y'),
            'from' => $from,
            'to' => $to,
            'services' => $services,
            'totals' => $totals,
            'couriers' => $couriers,
            'notes' => [
                'Carga: una guía por servicio y sentido, según la fecha del evento y la regional del usuario que lo registró. El peso corresponde al valor registrado en la guía.',
                'Contratos: cada guía se cuenta una vez en el total de guías movidas aunque figure en varias etapas.',
                'Carteros: se muestran las entregas vinculadas al cartero que las registró.',
            ],
        ];
    }

    private function eventIds(array $names): array
    {
        return DB::table('eventos')->whereIn(DB::raw('UPPER(TRIM(nombre_evento))'), array_map('mb_strtoupper', $names))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function movementTotals(Builder $events, string $service, array $dispatchIds, array $receiptIds, string $destination, array $regions): array
    {
        $dispatch = implode(', ', $dispatchIds);
        $receipt = implode(', ', $receiptIds);
        // Event 297 and its Express equivalent are also used to receive freight at origin.
        // Only count an ambiguous receipt when the operator belongs to the destination region.
        $receiptBindings = [self::DESTINATION_RECEIPT];
        $regionalMatches = [];
        foreach ($regions as $aliases) {
            $placeholders = implode(', ', array_fill(0, count($aliases), '?'));
            $regionalMatches[] = '('.self::ACTOR_LOCATION." IN ($placeholders) AND UPPER(TRIM(REPLACE(pkg.$destination, 'í', 'Í'))) IN ($placeholders))";
            array_push($receiptBindings, ...$aliases, ...$aliases);
        }
        $received = "ev.evento_id IN ($receipt) AND (ev.evento_id = ? OR ".implode(' OR ', $regionalMatches).')';

        $eventIds = [...$dispatchIds, ...$receiptIds];
        $admissions = '0';
        $deliveries = '0';
        if ($service === 'contratos') {
            $admissionId = ContratoPickupService::EVENTO_ID_CONTRATO_RECOGIDO;
            $eventIds = [...$eventIds, $admissionId, CarteroEvent::ENTREGADO_ID];
            $admissions = "MAX(CASE WHEN ev.evento_id = $admissionId THEN 1 ELSE 0 END)";
            $deliveries = 'MAX(CASE WHEN ev.evento_id = '.CarteroEvent::ENTREGADO_ID.' THEN 1 ELSE 0 END)';
        }

        $guides = (clone $events)->whereIn('ev.evento_id', $eventIds)
            ->groupByRaw('UPPER(TRIM(ev.codigo))')
            ->selectRaw("MAX(CASE WHEN ev.evento_id IN ($dispatch) THEN 1 ELSE 0 END) AS dispatched")
            ->selectRaw("MAX(CASE WHEN ev.evento_id IN ($dispatch) THEN COALESCE(pkg.peso, 0) ELSE 0 END) AS dispatch_weight")
            ->selectRaw("MAX(CASE WHEN $received THEN 1 ELSE 0 END) AS received", $receiptBindings)
            ->selectRaw("MAX(CASE WHEN $received THEN COALESCE(pkg.peso, 0) ELSE 0 END) AS receipt_weight", $receiptBindings)
            ->selectRaw("$admissions AS admitted, $deliveries AS delivered");

        $summary = DB::query()->fromSub($guides, 'guides')->selectRaw('
            SUM(dispatched) AS dispatched, SUM(dispatch_weight) AS dispatch_weight,
            SUM(received) AS received, SUM(receipt_weight) AS receipt_weight,
            SUM(admitted) AS admitted, SUM(delivered) AS delivered,
            SUM(CASE WHEN dispatched + received + admitted + delivered > 0 THEN 1 ELSE 0 END) AS moved
        ')->first();

        return [
            'dispatched' => (int) $summary->dispatched,
            'dispatch_weight' => round((float) $summary->dispatch_weight, 3),
            'received' => (int) $summary->received,
            'receipt_weight' => round((float) $summary->receipt_weight, 3),
            'admitted' => (int) $summary->admitted,
            'delivered' => (int) $summary->delivered,
            'moved' => (int) $summary->moved,
        ];
    }

    private function courierTotals(Builder $events, string $eventTable, string $assignmentKey, ?int $deliveredState, array $counterIds, array $assignmentIds): iterable
    {
        if ($deliveredState === null) {
            return [];
        }

        // Ventanilla may also leave a delivered row in cartero. Use the last routing event before delivery.
        $counter = implode(', ', $counterIds);
        $lastRouting = DB::table($eventTable.' as routing')
            ->whereColumn('routing.codigo', 'ev.codigo')
            ->whereIn('routing.evento_id', [...$counterIds, ...$assignmentIds])
            ->whereRaw('(routing.created_at, routing.id) < (ev.created_at, ev.id)')
            ->orderByDesc('routing.created_at')->orderByDesc('routing.id')->limit(1)
            ->selectRaw("CASE WHEN routing.evento_id IN ($counter) THEN 1 ELSE 0 END");

        $deliveries = (clone $events)->where('ev.evento_id', CarteroEvent::ENTREGADO_ID)
            ->whereRaw('COALESCE(('.$lastRouting->toSql().'), 0) = 0', $lastRouting->getBindings())
            ->whereExists(function (Builder $query) use ($assignmentKey, $deliveredState): void {
                // A classification event can share the delivery code without a delivery assignment.
                $query->from('cartero as assignment')->selectRaw('1')
                    ->whereColumn('assignment.'.$assignmentKey, 'pkg.id')
                    ->whereColumn('assignment.id_user', 'ev.user_id')
                    ->where('assignment.id_estados', $deliveredState);
            })
            ->select('ev.user_id', 'actor.name')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY UPPER(TRIM(ev.codigo)) ORDER BY ev.created_at DESC, ev.id DESC) AS delivery_rank');

        return DB::query()->fromSub($deliveries, 'deliveries')
            ->where('delivery_rank', 1)
            ->groupBy('user_id', 'name')
            ->selectRaw('user_id, name, COUNT(*) AS total')
            ->get();
    }
}
