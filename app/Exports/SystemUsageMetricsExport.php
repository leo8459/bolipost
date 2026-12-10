<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SystemUsageMetricsExport implements WithMultipleSheets
{
    /** @param array<string, mixed> $report */
    public function __construct(private readonly array $report) {}

    public function sheets(): array
    {
        $highlights = $this->report['highlights'];
        $totals = $this->report['totals'];
        $departments = $this->report['departments'];
        $departmentScope = $this->report['department_scope'];

        $summary = [
            ['Métricas de uso del sistema Bolipost'],
            ['Periodo', $this->report['period']['label']],
            ['Indicador', 'Valor', 'Qué representa'],
            ['Entradas a pantallas', $totals['screen_entries'], 'Aperturas registradas por la auditoría.'],
            ['Cuentas activas', $totals['active_accounts'], 'Cuentas con al menos una entrada a pantalla.'],
            ['Área con más actividad', $highlights['module']['label'], $highlights['module']['entries'].' entradas ('.$highlights['module']['share'].' % del total).'],
            ['Pantalla más visitada', $highlights['screen']['label'], $highlights['screen']['entries'].' entradas.'],
            ['Función más invocada', $highlights['function']['label'], $highlights['function']['invocations'].' invocaciones registradas.'],
            ['Departamento con más entradas (sin empresa)', $highlights['department']['label'], $highlights['department']['entries'].' entradas; '.$highlights['department']['active_accounts'].' cuentas activas.'],
            ['Cuenta con más entradas', $highlights['user']['name'], $highlights['user']['entries'].' entradas; regional '.$highlights['user']['regional'].'.'],
            ['Total de entradas de usuarios sin empresa', $departmentScope['total_entries'], 'El ranking de departamentos usa únicamente cuentas sin empresa asociada.'],
            ['Entradas sin departamento asignado', $departmentScope['unassigned_entries'], $departmentScope['unassigned_accounts'].' cuentas sin Regional reconocida.'],
            ['Nota de lectura', 'Entradas no son personas únicas ni clics exactos.', 'Una cuenta puede abrir pantallas varias veces.'],
        ];

        $monthly = [['Mes', 'Entradas a pantallas']];
        foreach ($this->report['monthly'] as $row) {
            $monthly[] = [$row['label'], $row['entries']];
        }

        $modules = [['Área o módulo', 'Entradas', 'Porcentaje del total']];
        foreach ($this->report['modules'] as $row) {
            $modules[] = [$row['label'], $row['entries'], $row['share']];
        }

        $departmentRows = [['Departamento', 'Entradas de cuentas sin empresa', 'Cuentas activas']];
        foreach ($departments as $row) {
            $departmentRows[] = [$row['label'], $row['entries'], $row['active_accounts']];
        }
        if ($departmentScope['unassigned_entries'] > 0) {
            $departmentRows[] = ['Sin departamento asignado', $departmentScope['unassigned_entries'], $departmentScope['unassigned_accounts']];
        }

        $screens = [['Puesto', 'Pantalla', 'Entradas', 'Porcentaje del total']];
        foreach ($this->report['screens'] as $index => $row) {
            $screens[] = [$index + 1, $row['label'], $row['entries'], $row['share']];
        }

        $functions = [['Puesto', 'Función', 'Invocaciones']];
        foreach ($this->report['functions'] as $index => $row) {
            $functions[] = [$index + 1, $row['label'], $row['invocations']];
        }

        $users = [['Puesto', 'Cuenta', 'Regional', 'Entradas a pantallas']];
        foreach ($this->report['users'] as $row) {
            $users[] = [$row['rank'], $row['name'], $row['regional'], $row['entries']];
        }

        return [
            new SystemUsageArraySheetExport('Resumen', $summary, 3, 1),
            new SystemUsageArraySheetExport('Actividad mensual', $monthly),
            new SystemUsageArraySheetExport('Áreas y módulos', $modules),
            new SystemUsageArraySheetExport('Departamentos', $departmentRows),
            new SystemUsageArraySheetExport('Pantallas', $screens),
            new SystemUsageArraySheetExport('Funciones', $functions),
            new SystemUsageArraySheetExport('Cuentas', $users),
        ];
    }
}
