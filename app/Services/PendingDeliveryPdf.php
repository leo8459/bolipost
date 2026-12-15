<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class PendingDeliveryPdf extends \FPDF
{
    private const COLUMNS = [
        'Estado' => 26,
        'Regional' => 29,
        'Responsable / Criterio' => 41,
        'Último cartero' => 35,
        'Último evento / Fecha y hora' => 49,
        'Usuario / Regional' => 35,
    ];

    private string $subtitle;

    private string $service;

    private array $columns;

    public function render(array $data): string
    {
        $scope = $data['departmentLabel'].'   ·   '.$data['period'];
        $this->SetTitle('Pendientes de entrega');
        $this->SetMargins(8, 8, 8);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(28, 44, 59);
        $this->SetFillColor(238, 244, 249);
        $this->SetDrawColor(209, 219, 228);
        foreach ($data['sections'] as $key => $section) {
            if ($section['rows']->isEmpty()) {
                continue;
            }
            $this->service = $section['label'];
            $this->subtitle = $scope.'   ·   '.$section['rows']->count().' guías pendientes';
            $this->columns = [
                ($key === 'contratos' ? 'Guía / Empresa' : 'Guía') => 33,
                $section['dateLabel'].' / Ruta' => 33,
                ...self::COLUMNS,
            ];
            $this->AddPage('L', 'A4');
            $this->drawSection($section);
        }
        if ($data['total'] === 0) {
            $this->service = implode(' · ', array_column($data['sections'], 'label'));
            $this->subtitle = $scope;
            $this->columns = [];
            $this->AddPage('L', 'A4');
            $this->Cell(0, 12, $this->encode('No hay guías pendientes para estos filtros.'), 0, 1, 'C');
        }

        return $this->Output('S');
    }

    private function drawSection(array $section): void
    {
        foreach ($section['rows'] as $index => $row) {
            $pickup = $row['pickup'] ? CarbonImmutable::parse($row['pickup'])->format('d/m/Y') : 'Sin fecha';
            $date = $row['eventDate'] ? CarbonImmutable::parse($row['eventDate'])->format('d/m/Y H:i:s') : '';
            $this->drawRow([
                $row['code'].($row['company'] ? "\n".$row['company'] : ''),
                $pickup."\n".$row['origin'].' - '.$row['destination'],
                $row['state'],
                $row['region'],
                $row['holder']."\n".$row['reason'],
                $row['courier'],
                $row['event']."\n".$date,
                $row['actor']."\n".$row['actorRegion'],
            ], $index % 2 === 1);
        }
    }

    public function Header(): void
    {
        $this->SetTextColor(23, 54, 85);
        $this->SetFont('Helvetica', 'B', 15);
        $this->Cell(0, 7, $this->encode('Pendientes de entrega  /  '.$this->service), 0, 1);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 7, $this->encode($this->subtitle), 0, 1);
        $this->SetFillColor(23, 54, 85);
        $this->SetTextColor(255);
        $this->SetFont('Helvetica', 'B', 8);
        foreach ($this->columns as $label => $width) {
            $this->Cell($width, 8, $this->encode($label), 0, 0, 'L', true);
        }
        $this->Ln();
    }

    public function Footer(): void
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(0, 5, $this->encode('Bolipost   ·   Página '.$this->PageNo().' de {nb}'), 0, 0, 'R');
    }

    private function drawRow(array $cells, bool $shade): void
    {
        $widths = array_values($this->columns);
        $lines = array_map($this->wrap(...), $cells, $widths);
        $height = 3 + 3.7 * max(array_map('count', $lines));
        if ($this->GetY() + $height > 198) {
            $this->AddPage('L', 'A4');
        }

        $x = $this->lMargin;
        $y = $this->GetY();
        if ($shade) {
            $this->Rect($x, $y, array_sum($widths), $height, 'F');
        }
        foreach ($lines as $i => $column) {
            $this->SetXY($x, $y + 1.5);
            foreach ($column as $line) {
                $this->Cell($widths[$i], 3.7, $line, 0, 2);
            }
            $x += $widths[$i];
        }
        $this->Line($this->lMargin, $y + $height, $x, $y + $height);
        $this->SetY($y + $height);
    }

    private function wrap(string $text, int $width): array
    {
        $lines = [];
        $available = $width - 2 * $this->cMargin;
        foreach (explode("\n", $this->encode($text)) as $paragraph) {
            $line = '';
            foreach (explode(' ', $paragraph) as $word) {
                if ($line !== '' && $this->GetStringWidth($line.' '.$word) > $available) {
                    $lines[] = $line;
                    $line = '';
                }
                while ($this->GetStringWidth($word) > $available) {
                    $length = 1;
                    while ($this->GetStringWidth(substr($word, 0, $length + 1)) <= $available) {
                        $length++;
                    }
                    $lines[] = substr($word, 0, $length);
                    $word = substr($word, $length);
                }
                $line = ltrim($line.' '.$word);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    private function encode(string $value): string
    {
        return mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
    }
}
