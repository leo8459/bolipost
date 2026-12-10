<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SystemUsageArraySheetExport implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    /**
     * @param array<int, array<int, mixed>> $rows
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly array $rows,
        private readonly int $headerRow = 1,
        private readonly ?int $titleRow = null,
    ) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $lastRow = $sheet->getHighestRow();
                $sheet->getStyle('A1:'.$lastColumn.$lastRow)->getAlignment()
                    ->setVertical(Alignment::VERTICAL_TOP)
                    ->setWrapText(true);
                $sheet->getStyle('A'.$this->headerRow.':'.$lastColumn.$this->headerRow)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '173655']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getRowDimension($this->headerRow)->setRowHeight(28);
                $sheet->freezePane('A'.($this->headerRow + 1));
                $sheet->setAutoFilter('A'.$this->headerRow.':'.$lastColumn.$lastRow);

                if ($this->titleRow !== null) {
                    $sheet->getStyle('A'.$this->titleRow.':'.$lastColumn.$this->titleRow)
                        ->getFont()->setBold(true)->setSize(15)->getColor()->setRGB('173655');
                }
            },
        ];
    }
}
