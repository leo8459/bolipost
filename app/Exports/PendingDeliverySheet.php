<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PendingDeliverySheet extends DefaultValueBinder implements FromGenerator, WithColumnWidths, WithCustomValueBinder, WithStyles, WithTitle
{
    public function __construct(private readonly string $key, private readonly array $section, private readonly string $subtitle) {}

    public function title(): string
    {
        return $this->section['label'];
    }

    public function generator(): \Generator
    {
        $contracts = $this->key === 'contratos';
        yield ['Pendientes de entrega · '.$this->title()];
        yield [$this->subtitle.' · '.$this->section['rows']->count().' guías pendientes'];
        yield [
            'Código de guía', $contracts ? 'Empresa' : 'Servicio', 'Fecha de '.mb_strtolower($this->section['dateLabel']),
            'Origen', 'Destino', 'Estado', 'Regional responsable',
            'Responsable actual', 'Criterio', 'Último cartero asignado', 'Último evento', 'Fecha y hora del evento',
            'Registrado por', 'Regional del usuario',
        ];

        foreach ($this->section['rows'] as $row) {
            yield [
                $row['code'], $contracts ? $row['company'] : $this->title(), $this->date($row['pickup']), $row['origin'], $row['destination'],
                $row['state'], $row['region'], $row['holder'], $row['reason'], $row['courier'], $row['event'],
                $this->date($row['eventDate']), $row['actor'], $row['actorRegion'],
            ];
        }
    }

    private function date(?string $value): ?float
    {
        return $value ? Date::dateTimeToExcel(CarbonImmutable::parse($value)) : null;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnWidths(): array
    {
        return ['A' => 20, 'B' => 24, 'C' => 19, 'D' => 20, 'E' => 20, 'F' => 18, 'G' => 26,
            'H' => 31, 'I' => 26, 'J' => 32, 'K' => 46, 'L' => 27, 'M' => 32, 'N' => 25];
    }

    public function styles(Worksheet $sheet): void
    {
        $last = $sheet->getHighestDataRow();
        $sheet->mergeCells('A1:N1')->mergeCells('A2:N2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('173655');
        $sheet->getStyle('A1:N'.$last)->getAlignment()->setVertical('center');
        $sheet->getStyle('A3:N3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '173655']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getRowDimension(3)->setRowHeight(26);
        if ($last >= 4) {
            $sheet->getStyle('A4:N'.$last)->getAlignment()->setWrapText(true);
            $sheet->getStyle('C4:C'.$last)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->getStyle('L4:L'.$last)->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm:ss');
            $sheet->setAutoFilter('A3:N'.$last);
        }
        $sheet->freezePane('B4');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A3)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 3);
    }
}
