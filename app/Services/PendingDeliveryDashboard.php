<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class PendingDeliveryDashboard
{
    /** Los totales corresponden a todas las páginas de la consulta autorizada. */
    public static function summarize(array $sections, array $filters = []): array
    {
        $states = [];
        $regions = [];
        $people = [];
        $dates = [];
        $counts = ['regional' => 0, 'courier' => 0, 'unknown' => 0];

        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $state = self::stateLabel($row['state']);
                $states[$state] = ($states[$state] ?? 0) + 1;
                $region = $row['region'];
                $regions[$region] = ($regions[$region] ?? 0) + 1;

                $key = $row['holderKey'];
                $day = substr((string) $row['pickup'], 0, 10);
                $dates[$day] ??= [0, 0];
                $dates[$day][0]++;
                if ($key === 'regional' || $key === 'unknown') {
                    $counts[$key]++;

                    continue;
                }

                $counts['courier']++;
                $dates[$day][1]++;
                $people[$key] ??= ['name' => $row['holder'], 'count' => 0, 'regions' => []];
                $people[$key]['count']++;
                $people[$key]['regions'][$region] = true;
            }
        }

        $names = array_count_values(array_column($people, 'name'));
        foreach ($people as $key => &$person) {
            if ($names[$person['name']] > 1) {
                $person['name'] .= ' (usuario '.Str::after($key, ':').')';
            }
            $person['regions'] = implode(', ', array_keys($person['regions']));
        }
        unset($person);

        uasort($people, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['name'], $b['name']));
        ksort($regions, SORT_NATURAL | SORT_FLAG_CASE);
        arsort($regions);
        arsort($states);

        $timeline = self::timeline($dates, $filters);

        return compact('counts', 'regions', 'people', 'states', 'timeline');
    }

    /** Agrupa los pendientes actuales por fecha de recojo o ingreso, sin reconstruir saldos históricos. */
    private static function timeline(array $dates, array $filters): array
    {
        $undated = $dates[''][0] ?? 0;
        unset($dates['']);
        $points = [];
        $unit = 'día';
        if ($dates) {
            ksort($dates);
            $start = CarbonImmutable::parse($filters['desde'] ?? array_key_first($dates))->locale('es');
            $end = CarbonImmutable::parse($filters['hasta'] ?? array_key_last($dates))->locale('es');
            $days = $start->diffInDays($end) + 1;
            [$unit, $interval] = match (true) {
                $days <= 31 => ['día', 'day'],
                $days <= 180 => ['semana', 'week'],
                $days <= 730 => ['mes', 'month'],
                default => ['año', 'year'],
            };
            $cursor = $start;
            $day = array_key_first($dates);
            while ($cursor <= $end) {
                $stop = $cursor->endOf($interval)->min($end);
                $total = $assigned = 0;
                while ($day !== null && $day <= $stop->toDateString()) {
                    $total += $dates[$day][0];
                    $assigned += $dates[$day][1];
                    next($dates);
                    $day = key($dates);
                }
                $label = $cursor->isoFormat(match ($unit) {
                    'año' => 'YYYY',
                    'mes' => 'MMM YY',
                    default => 'D MMM',
                });
                $range = $cursor->format('d/m/Y').($cursor->isSameDay($stop) ? '' : ' – '.$stop->format('d/m/Y'));
                $points[] = compact('label', 'range', 'total', 'assigned');
                $cursor = $stop->addDay()->startOfDay();
            }
        }

        return compact('points', 'unit', 'undated');
    }

    public static function stateLabel(string $state): string
    {
        return match (Str::ascii($state)) {
            'ALMACEN' => 'En almacén',
            'TRANSITO' => 'En tránsito',
            'RECIBIDO' => 'Recibido',
            'CARTERO' => 'Cartero',
            'ASIGNADO' => 'Asignado',
            'PROVINCIA' => 'Provincia',
            default => Str::ucfirst(mb_strtolower($state)) ?: 'Sin estado',
        };
    }
}
