<?php

namespace App\Exports;

use App\Support\BolivianNumber;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PendingDeliverySummarySheet extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    private int $peopleTitle;

    public function __construct(private readonly array $sections, private readonly string $subtitle)
    {
        // Los nombres son texto literal, incluso si comienzan con "=".
        $this->setNumericConversion(false);
    }

    public function title(): string
    {
        return 'Resumen';
    }

    public function array(): array
    {
        $empty = array_fill_keys(array_keys($this->sections), 0);
        $regions = [];
        $people = [];
        $personal = $empty;
        $total = 0;

        foreach ($this->sections as $service => $section) {
            foreach ($section['rows'] as $row) {
                $region = $row['region'];
                $regions[$region] ??= $empty;
                $regions[$region][$service]++;
                $total++;

                $key = $row['holderKey'];
                if ($key === 'regional' || $key === 'unknown') {
                    continue;
                }
                $people[$key] ??= ['name' => $row['holder'], 'regions' => [], 'counts' => $empty];
                $people[$key]['regions'][$region] = true;
                $people[$key]['counts'][$service]++;
                $personal[$service]++;
            }
        }

        $columns = array_column($this->sections, 'label');
        if (count($columns) > 1) {
            $columns[] = 'Total';
        }
        $scope = count($columns) === 1 ? $columns[0].'   ·   '.$this->subtitle : $this->subtitle;
        $rows = [
            ['Guías pendientes de entrega', null, $total],
            [$scope.'   ·   Generado el '.now('America/La_Paz')->format('d/m/Y')],
            [null],
        ];
        if ($total === 0) {
            $rows[] = ['No hay guías pendientes de entrega para los filtros seleccionados.'];

            return $rows;
        }

        $rows[] = ['¿Cuántas guías corresponden a cada regional?'];
        $rows[] = ['Cada guía se cuenta una sola vez en la regional responsable.'];
        $rows[] = ['Regional responsable', null, ...$columns];
        ksort($regions, SORT_NATURAL | SORT_FLAG_CASE);
        uasort($regions, fn ($a, $b) => array_sum($b) <=> array_sum($a));
        foreach ($regions as $region => $counts) {
            $rows[] = $this->countRow($region, null, $counts);
        }

        $rows[] = [null];
        $rows[] = ['¿Qué personas figuran como responsables?'];
        $this->peopleTitle = count($rows);
        if ($people === []) {
            $rows[] = ['Ninguna guía tiene una persona responsable identificada.'];

            return $rows;
        }
        $individual = array_sum($personal);
        $rows[] = [match (true) {
            $total === 1 => 'La guía pendiente está a cargo de la persona que figura a continuación.',
            $individual === $total => 'Todas las guías pendientes tienen una persona responsable.',
            $individual === 1 => 'Solo 1 de las '.BolivianNumber::format($total).' guías pendientes tiene una persona responsable.',
            default => 'De las '.BolivianNumber::format($total).' guías pendientes, '.BolivianNumber::format($individual).' tienen una persona responsable.',
        }];
        $rows[] = ['Regional', 'Persona responsable', ...$columns];
        $names = array_count_values(array_column($people, 'name'));
        $personalRows = [];
        foreach ($people as $key => $person) {
            $name = $person['name'];
            if ($names[$name] > 1) {
                [$type, $id] = explode(':', $key);
                $name .= ($type === 'user' ? ' (usuario ' : ' (cliente ').$id.')';
            }
            $personalRows[] = $this->countRow(implode(', ', array_keys($person['regions'])), $name, $person['counts']);
        }
        usort($personalRows, fn ($a, $b) => strcasecmp($a[0], $b[0]) ?: strnatcasecmp($a[1], $b[1]));
        array_push($rows, ...$personalRows);
        $rows[] = $this->countRow('Total a cargo de carteros y personal de despacho', null, $personal);

        return $rows;
    }

    private function countRow(string $label, ?string $name, array $counts): array
    {
        $row = [$label, $name, ...array_values($counts)];
        if (count($counts) > 1) {
            $row[] = array_sum($counts);
        }

        return $row;
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 27, 'B' => 48];
        foreach (array_values($this->sections) as $index => $section) {
            $widths[Coordinate::stringFromColumnIndex($index + 3)] = max(14, mb_strlen($section['label']) + 5);
        }
        if (count($this->sections) > 1) {
            $widths[Coordinate::stringFromColumnIndex(count($widths) + 1)] = 13;
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): void
    {
        $end = array_key_last($this->columnWidths());
        $last = $sheet->getHighestDataRow();
        $sheet->setShowGridlines(false);
        $sheet->getStyle("A1:$end$last")->getAlignment()->setVertical('center');
        $sheet->getDefaultRowDimension()->setRowHeight(19);
        $sheet->getRowDimension(1)->setRowHeight(33);
        $sheet->getRowDimension(2)->setRowHeight($end === 'C' ? 32 : 21);
        $sheet->getStyle('A2')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(3)->setRowHeight(9);
        $sheet->mergeCells('A1:B1')->mergeCells("A2:{$end}2");
        if ($end !== 'C') {
            $sheet->mergeCells("C1:{$end}1");
        }
        $this->band($sheet, "A1:{$end}1", '173655', 'FFFFFF', 16);
        $sheet->getStyle('C1')->getFont()->setSize(21);
        $sheet->getStyle('C1')->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('C1')->getAlignment()->setHorizontal('center');
        $sheet->getStyle('A2')->getFont()->getColor()->setRGB('465B70');
        $sheet->freezePane('A3');
        $sheet->getPageMargins()->setLeft(0.25)->setRight(0.25)->setTop(0.3)->setBottom(0.3);
        $sheet->getPageSetup()->setOrientation($end === 'C' ? PageSetup::ORIENTATION_PORTRAIT : PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 2);

        if ($last === 4) {
            $sheet->mergeCells("A4:{$end}4");

            return;
        }

        $title = $this->peopleTitle;
        $hasPeople = $last > $title + 1;
        foreach ([4, $title] as $row) {
            $sheet->mergeCells("A$row:$end$row");
            $sheet->getRowDimension($row)->setRowHeight(22);
            $sheet->getRowDimension($row - 1)->setRowHeight(7);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('173655');
        }
        foreach ([5, $title + 1] as $row) {
            $sheet->mergeCells("A$row:$end$row");
            $sheet->getRowDimension($row)->setRowHeight($end === 'C' ? 28 : 19);
            $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true);
            $sheet->getStyle('A'.$row)->getFont()->setSize(10)->getColor()->setRGB('465B70');
        }
        foreach (range(6, $title - 2) as $row) {
            $sheet->mergeCells("A$row:B$row");
        }
        foreach ($hasPeople ? [6, $title + 2] : [6] as $row) {
            $sheet->getRowDimension($row)->setRowHeight(21);
            $sheet->getStyle("C$row:$end$row")->getAlignment()->setHorizontal('right');
            $this->band($sheet, "A$row:$end$row", '28536F', 'FFFFFF');
        }
        $sheet->getStyle("C6:$end$last")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle($end.'6:'.$end.$last)->getFont()->setBold(true);
        if ($hasPeople) {
            $sheet->mergeCells("A$last:B$last");
            $sheet->getRowDimension($last)->setRowHeight(23);
            $this->band($sheet, "A$last:$end$last", 'DFEDF6', '173655');
            $sheet->getStyle('A'.($title + 3).':B'.($last - 1))->getAlignment()->setWrapText(true);
        }
    }

    private function band(Worksheet $sheet, string $range, string $fill, string $color, int $size = 11): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => $size, 'color' => ['rgb' => $color]],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $fill]],
        ]);
    }
}
