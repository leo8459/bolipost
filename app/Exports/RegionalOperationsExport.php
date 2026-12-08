<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RegionalOperationsExport extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(private readonly array $report) {}

    public function array(): array
    {
        $contract = $this->report['services']['contratos'];
        $totals = $this->report['totals'];
        $rows = [
            ['Operación regional'],
            ['Departamento', $this->report['departmentLabel']],
            ['Período', $this->report['periodLabel']],
            [''],
            ['Servicio', 'Guías de salida', 'Peso salida (kg)', 'Guías de entrada', 'Peso entrada (kg)'],
        ];

        foreach ($this->report['services'] as $service) {
            $rows[] = [$service['label'], $service['dispatched'], $service['dispatch_weight'], $service['received'], $service['receipt_weight']];
        }

        $rows[] = ['Total', $totals['dispatched'], $totals['dispatch_weight'], $totals['received'], $totals['receipt_weight']];
        $rows[] = [''];
        $rows[] = ['Guías de contrato'];
        $rows[] = ['Guías únicas movidas', 'Admitidas', 'Despachadas', 'Recibidas', 'Entregadas'];
        $rows[] = [$contract['moved'], $contract['admitted'], $contract['dispatched'], $contract['received'], $contract['delivered']];
        $rows[] = [''];
        $rows[] = ['Guías entregadas por cartero'];
        $rows[] = ['Cartero', ...array_column($this->report['services'], 'label'), 'Total entregadas'];

        foreach ($this->report['couriers'] as $courier) {
            $byService = array_map(fn ($key) => $courier['services'][$key] ?? 0, array_keys($this->report['services']));
            $rows[] = [$courier['name'], ...$byService, $courier['total']];
        }
        $courierTotals = array_map(fn ($key) => $this->report['couriers']->sum('services.'.$key), array_keys($this->report['services']));
        $rows[] = ['Total', ...$courierTotals, $totals['courier_deliveries']];
        $rows[] = [''];

        return [...$rows, ...array_map(fn ($note) => [$note], $this->report['notes'])];
    }

    public function columnWidths(): array
    {
        return ['A' => 33, 'B' => 19, 'C' => 20, 'D' => 21, 'E' => 20];
    }

    public function styles(Worksheet $sheet): void
    {
        $loadTotal = 6 + count($this->report['services']);
        $contractTitle = $loadTotal + 2;
        $courierTitle = $loadTotal + 6;
        $courierTotal = $courierTitle + 2 + $this->report['couriers']->count();

        foreach ([1, 2, 3, $contractTitle, $courierTitle] as $row) {
            $sheet->mergeCells(($row === 2 || $row === 3 ? 'B' : 'A').$row.':E'.$row);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setRGB('173655');

        foreach ([5, $contractTitle + 1, $courierTitle + 1] as $row) {
            $sheet->getStyle('A'.$row.':E'.$row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '173655']],
            ]);
        }

        foreach ([$loadTotal, $contractTitle, $courierTitle, $courierTotal] as $row) {
            $sheet->getStyle('A'.$row.':E'.$row)->getFont()->setBold(true);
        }
        foreach (['C', 'E'] as $column) {
            $sheet->getStyle($column.'6:'.$column.$loadTotal)->getNumberFormat()->setFormatCode('#,##0.000');
        }
        for ($row = $courierTotal + 2; $row <= $sheet->getHighestRow(); $row++) {
            $sheet->mergeCells('A'.$row.':E'.$row);
            $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($row)->setRowHeight(32);
        }
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Operación regional';
    }
}
