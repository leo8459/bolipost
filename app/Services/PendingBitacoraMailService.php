<?php

namespace App\Services;

use App\Support\BitacoraCn33Service;
use App\Support\BoliviaDepartments;

class PendingBitacoraMailService
{
    public const UNASSIGNED = 'SIN DEPARTAMENTO';

    public const RECIPIENTS_SETTING = 'operations.pending_bitacora_recipients';

    public function __construct(private readonly BitacoraCn33Service $cn33) {}

    public function report(): array
    {
        $generatedAt = now('America/La_Paz');
        $alert = $this->cn33->getPendingRegistrationAlert(previewLimit: null, includePackages: false);
        $byDepartment = $alert['rows']->groupBy(
            fn ($row) => DailyDeliveryReport::regionalFor($row->regional) ?? self::UNASSIGNED
        );

        $departments = collect(BoliviaDepartments::LABELS)
            ->map(fn ($label, $key) => [
                'label' => $label,
                'rows' => $byDepartment->get($key, collect()),
            ])
            ->sortBy([
                fn ($left, $right) => $right['rows']->count() <=> $left['rows']->count(),
                fn ($left, $right) => strcmp($left['label'], $right['label']),
            ]);

        if ($byDepartment->has(self::UNASSIGNED)) {
            $departments->put(self::UNASSIGNED, [
                'label' => 'Sin departamento identificado',
                'rows' => $byDepartment->get(self::UNASSIGNED),
            ]);
        }

        return [
            'generatedAt' => $generatedAt,
            'total' => $alert['count'],
            'graceHours' => $alert['grace_hours'],
            'startDate' => $alert['alert_start_date'],
            'departments' => $departments,
        ];
    }

    public function nationalSummary(array $report, array $recipients): array
    {
        $since = $report['startDate']->format('d/m/Y');
        $report['title'] = 'Bitácoras de las regionales';
        $report['unit'] = 'Bitácoras';
        $report['metric'] = 'CN-33 pendientes';
        $report['detailHeading'] = ['Responsable'];
        $report['filename'] = 'bitacoras-nacional-'.$report['generatedAt']->format('Y-m-d').'.png';
        $report['description'] = "Despachos CN-33 desde el {$since} con al menos {$report['graceHours']} horas sin bitácora.";
        $report['message'] = $report['total'] > 0
            ? 'Solicitamos a las regionales registrar las bitácoras pendientes en el SIOP.'
            : 'Todas las regionales están al día con sus bitácoras.';

        $report['departments'] = $report['departments']
            ->map(fn ($regional, $key) => [
                'label' => $regional['label'],
                'total' => $regional['rows']->count(),
                'detail' => empty($recipients[$key])
                    ? 'Sin asignar'
                    : implode(', ', array_unique($recipients[$key])),
            ])
            ->values()
            ->all();

        return $report;
    }
}
