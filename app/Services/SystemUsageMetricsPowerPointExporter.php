<?php

namespace App\Services;

use PhpOffice\PhpPresentation\DocumentLayout;
use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\AutoShape;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Slide\Slide;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Fill;
use Throwable;

class SystemUsageMetricsPowerPointExporter
{
    private const WIDTH = 1280;
    private const HEIGHT = 720;
    private const NAVY = '173655';
    private const BLUE = '24549A';
    private const RED = 'E31E24';
    private const GREEN = '168A4A';
    private const TEXT = '263746';
    private const MUTED = '65717E';
    private const TRACK = 'E8EDF3';
    private const PALE = 'F5F8FB';
    private string $currentPeriodLabel = '';

    /** @param array<string, mixed> $report */
    public function createFile(array $report): string
    {
        $this->currentPeriodLabel = (string) $report['period']['label'];
        $path = tempnam(sys_get_temp_dir(), 'bolipost-uso-');
        if (! is_string($path)) {
            throw new \RuntimeException('No se pudo crear el archivo temporal de PowerPoint.');
        }

        try {
            $presentation = new PhpPresentation();
            $presentation->getLayout()->setDocumentLayout(DocumentLayout::LAYOUT_SCREEN_16X9);
            $presentation->getDocumentProperties()
                ->setCreator('Bolipost')
                ->setCompany('Correos de Bolivia')
                ->setTitle('Métricas de uso del sistema Bolipost')
                ->setSubject('Resumen de uso del sistema')
                ->setDescription('Reporte generado desde los registros de auditoría de Bolipost.');

            $this->addCover($presentation, $report);
            $this->addSummary($presentation, $report);
            $this->addMonthlySlide($presentation, $report);
            $this->addRankingSlide(
                $presentation,
                'Uso por área',
                'Entradas a pantallas agrupadas por módulo o área del sistema.',
                $report['modules'],
                'label',
                'entries',
                'entries',
                'El porcentaje se calcula sobre todas las entradas a pantallas del periodo.',
                true,
            );
            $this->addDepartmentsSlide($presentation, $report);
            $this->addRankingSlide(
                $presentation,
                'Pantallas más visitadas',
                'Lugares de Bolipost que las cuentas abrieron con más frecuencia.',
                array_slice($report['screens'], 0, 6),
                'label',
                'entries',
                'entries',
                'Una misma cuenta puede abrir la misma pantalla varias veces.',
            );
            $this->addRankingSlide(
                $presentation,
                'Funciones más utilizadas',
                'Búsquedas que se invocaron más veces durante el periodo.',
                array_slice($report['functions'], 0, 6),
                'label',
                'invocations',
                'invocations',
                'La auditoría no distingue si la búsqueda se activó con un botón o con Enter.',
            );
            $this->addUsersSlide($presentation, $report);
            $this->addMethodologySlide($presentation, $report);

            IOFactory::createWriter($presentation, 'PowerPoint2007')->save($path);

            return $path;
        } catch (Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $report */
    private function addCover(PhpPresentation $presentation, array $report): void
    {
        $slide = $presentation->getActiveSlide();
        $this->addRect($slide, 0, 0, self::WIDTH, self::HEIGHT, self::NAVY);
        $this->addRect($slide, 64, 95, 74, 8, self::RED);
        $this->addText($slide, 'EXPOSICIÓN DEL SISTEMA', 64, 130, 680, 32, 16, 'F1C845', true);
        $this->addText($slide, 'Métricas de uso\ndel sistema Bolipost', 64, 186, 800, 150, 40, 'FFFFFF', true);
        $this->addText($slide, 'Qué se utiliza más y cómo se distribuye la actividad registrada.', 66, 365, 840, 42, 18, 'FFFFFF');
        $this->addText($slide, 'Periodo: '.$report['period']['label'], 66, 455, 780, 30, 15, 'FFFFFF', true);
        $this->addText($slide, 'Fuente: auditoría del sistema · Correos de Bolivia', 66, 650, 780, 20, 10, 'D8E1EB');
    }

    /** @param array<string, mixed> $report */
    private function addSummary(PhpPresentation $presentation, array $report): void
    {
        $slide = $this->newSlide($presentation, 'Resumen del periodo', 'Indicadores principales de actividad registrada en Bolipost.');
        $highlights = $report['highlights'];
        $cards = [
            ['Entradas a pantallas', $this->formatNumber($report['totals']['screen_entries']), $this->formatNumber($report['totals']['active_accounts']).' cuentas activas'],
            ['Área con más actividad', $highlights['module']['label'], $this->formatNumber($highlights['module']['entries']).' entradas · '.number_format($highlights['module']['share'], 1, ',', '.').'%'],
            ['Pantalla más visitada', $highlights['screen']['label'], $this->formatNumber($highlights['screen']['entries']).' entradas'],
            ['Función más invocada', $highlights['function']['label'], $this->formatNumber($highlights['function']['invocations']).' invocaciones'],
            ['Departamento líder*', $highlights['department']['label'], $this->formatNumber($highlights['department']['entries']).' entradas · '.$this->formatNumber($highlights['department']['active_accounts']).' cuentas'],
            ['Cuenta con más entradas', $highlights['user']['name'], $this->formatNumber($highlights['user']['entries']).' entradas · '.$highlights['user']['regional']],
        ];

        foreach ($cards as $index => [$label, $value, $detail]) {
            $column = $index % 3;
            $row = intdiv($index, 3);
            $x = 58 + ($column * 400);
            $y = 156 + ($row * 218);
            $this->addMetricCard($slide, $x, $y, 370, 176, $label, $value, $detail, $index === 0 ? self::RED : self::BLUE);
        }

        $this->addText($slide, '*El ranking departamental considera solo usuarios sin empresa asociada.', 62, 607, 1120, 25, 11, self::MUTED);
        $this->addFooter($slide, 2, $report['period']['label']);
    }

    /** @param array<string, mixed> $report */
    private function addMonthlySlide(PhpPresentation $presentation, array $report): void
    {
        $slide = $this->newSlide($presentation, 'Actividad mensual', 'Cantidad de entradas a pantallas registradas cada mes.');
        $this->addText($slide, 'MES', 66, 144, 170, 20, 10, self::MUTED, true);
        $this->addText($slide, 'ENTRADAS', 1100, 144, 112, 20, 10, self::MUTED, true, Alignment::HORIZONTAL_RIGHT);
        $maxValue = max(1, (int) collect($report['monthly'])->max('entries'));

        foreach ($report['monthly'] as $index => $row) {
            $y = 176 + ($index * 43);
            $this->addText($slide, $row['label'], 66, $y, 170, 25, 14, self::TEXT, $index === 0);
            $this->addRect($slide, 252, $y + 4, 780, 16, self::TRACK);
            $this->addRect($slide, 252, $y + 4, max(6, (int) round(780 * ($row['entries'] / $maxValue))), 16, $index === 0 ? self::RED : self::BLUE);
            $this->addText($slide, $this->formatNumber($row['entries']), 1060, $y, 152, 25, 13, self::TEXT, true, Alignment::HORIZONTAL_RIGHT);
        }

        $this->addText($slide, 'Los meses de inicio y cierre pueden incluir periodos parciales según las fechas seleccionadas.', 66, 626, 1120, 24, 11, self::MUTED);
        $this->addFooter($slide, 3, $report['period']['label']);
    }

    /** @param array<string, mixed> $report */
    private function addDepartmentsSlide(PhpPresentation $presentation, array $report): void
    {
        $slide = $this->newSlide($presentation, 'Entradas por departamento', 'Solo usuarios sin empresa asociada; la Regional del perfil se normaliza a departamento.');
        $this->addText($slide, 'DEPARTAMENTO', 66, 144, 235, 20, 10, self::MUTED, true);
        $this->addText($slide, 'ENTRADAS · CUENTAS ACTIVAS', 1000, 144, 212, 20, 10, self::MUTED, true, Alignment::HORIZONTAL_RIGHT);
        $maxValue = max(1, (int) collect($report['departments'])->max('entries'));

        foreach ($report['departments'] as $index => $row) {
            $y = 175 + ($index * 45);
            $this->addText($slide, $row['label'], 66, $y, 230, 26, 14, self::TEXT, $index === 0);
            $this->addRect($slide, 310, $y + 5, 600, 15, self::TRACK);
            $this->addRect($slide, 310, $y + 5, max(6, (int) round(600 * ($row['entries'] / $maxValue))), 15, $index === 0 ? self::RED : self::BLUE);
            $value = $this->formatNumber($row['entries']).' · '.$this->formatNumber($row['active_accounts']);
            $this->addText($slide, $value, 948, $y, 264, 26, 13, self::TEXT, true, Alignment::HORIZONTAL_RIGHT);
        }

        $note = sprintf(
            'No se asignan %s entradas de %s cuentas sin Regional reconocida.',
            $this->formatNumber($report['department_scope']['unassigned_entries']),
            $this->formatNumber($report['department_scope']['unassigned_accounts']),
        );
        $this->addText($slide, $note, 66, 620, 1120, 24, 10, self::MUTED);
        $this->addFooter($slide, 5, $report['period']['label']);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function addRankingSlide(
        PhpPresentation $presentation,
        string $title,
        string $subtitle,
        array $rows,
        string $labelKey,
        string $valueKey,
        string $countKey,
        string $note,
        bool $showShare = false,
    ): void {
        $slide = $this->newSlide($presentation, $title, $subtitle);
        $this->addText($slide, 'PUESTO', 66, 144, 74, 20, 10, self::MUTED, true);
        $this->addText($slide, 'ELEMENTO', 150, 144, 290, 20, 10, self::MUTED, true);
        $this->addText($slide, strtoupper($countKey === 'entries' ? 'ENTRADAS' : 'INVOCACIONES'), 1085, 144, 127, 20, 10, self::MUTED, true, Alignment::HORIZONTAL_RIGHT);
        $maxValue = max(1, (int) collect($rows)->max($valueKey));
        $rowStep = count($rows) > 7 ? 48 : 61;

        foreach ($rows as $index => $row) {
            $y = 177 + ($index * $rowStep);
            $value = (int) ($row[$valueKey] ?? 0);
            $position = (int) ($row['rank'] ?? ($index + 1));
            $this->addText($slide, $position.'.', 66, $y, 64, 26, 13, self::MUTED, $index === 0);
            $this->addText($slide, (string) ($row[$labelKey] ?? ''), 150, $y, 285, 30, 13, self::TEXT, $index === 0);
            $this->addRect($slide, 455, $y + 5, 570, 15, self::TRACK);
            $this->addRect($slide, 455, $y + 5, max(6, (int) round(570 * ($value / $maxValue))), 15, $index === 0 ? self::RED : self::BLUE);
            $suffix = $showShare && isset($row['share']) ? ' ('.number_format((float) $row['share'], 1, ',', '.').'%)' : '';
            $this->addText($slide, $this->formatNumber($value).$suffix, 1040, $y, 172, 26, 13, self::TEXT, true, Alignment::HORIZONTAL_RIGHT);
        }

        $this->addText($slide, $note, 66, 626, 1120, 24, 10, self::MUTED);
        $page = match ($title) {
            'Uso por área' => 4,
            'Pantallas más visitadas' => 6,
            default => 7,
        };
        $this->addFooter($slide, $page, $this->currentPeriodLabel);
    }

    /** @param array<string, mixed> $report */
    private function addUsersSlide(PhpPresentation $presentation, array $report): void
    {
        $slide = $this->newSlide($presentation, 'Cuentas con más entradas', 'Ranking de cuentas por cantidad de pantallas abiertas en el periodo.');
        $rows = $report['users'];
        $this->addText($slide, 'PUESTO', 66, 144, 74, 20, 10, self::MUTED, true);
        $this->addText($slide, 'CUENTA · REGIONAL', 150, 144, 350, 20, 10, self::MUTED, true);
        $this->addText($slide, 'ENTRADAS', 1085, 144, 127, 20, 10, self::MUTED, true, Alignment::HORIZONTAL_RIGHT);
        $maxValue = max(1, (int) collect($rows)->max('entries'));

        foreach ($rows as $index => $row) {
            $y = 183 + ($index * 58);
            $label = $row['name'].' · '.$row['regional'];
            $position = (int) ($row['rank'] ?? ($index + 1));
            $this->addText($slide, $position.'.', 66, $y, 64, 26, 13, self::MUTED, $index === 0);
            $this->addText($slide, $label, 150, $y, 345, 28, 13, self::TEXT, $index === 0);
            $this->addRect($slide, 510, $y + 5, 515, 15, self::TRACK);
            $this->addRect($slide, 510, $y + 5, max(6, (int) round(515 * ($row['entries'] / $maxValue))), 15, $index === 0 ? self::RED : self::BLUE);
            $this->addText($slide, $this->formatNumber($row['entries']), 1060, $y, 152, 26, 13, self::TEXT, true, Alignment::HORIZONTAL_RIGHT);
        }

        $this->addText($slide, 'Incluye todas las cuentas, con y sin empresa asociada. Una cuenta puede generar muchas entradas.', 66, 626, 1120, 24, 10, self::MUTED);
        $this->addFooter($slide, 8, $report['period']['label']);
    }

    /** @param array<string, mixed> $report */
    private function addMethodologySlide(PhpPresentation $presentation, array $report): void
    {
        $slide = $this->newSlide($presentation, 'Cómo leer estos datos', 'El reporte resume actividad registrada en la auditoría del sistema.');
        $items = [
            ['Entradas a pantallas', $report['methodology']['screen_entries']],
            ['Áreas y pantallas', 'Se agrupan a partir del nombre de la pantalla o ruta registrada.'],
            ['Funciones', $report['methodology']['functions']],
            ['Departamentos', $report['methodology']['departments']],
            ['Cuentas', $report['methodology']['users']],
        ];

        foreach ($items as $index => [$label, $description]) {
            $column = $index % 2;
            $row = intdiv($index, 2);
            $x = 66 + ($column * 585);
            $y = 165 + ($row * 145);
            $this->addRect($slide, $x, $y, 545, 116, self::PALE);
            $this->addRect($slide, $x, $y, 5, 116, $index === 0 ? self::RED : self::BLUE);
            $this->addText($slide, $label, $x + 20, $y + 16, 500, 24, 15, self::NAVY, true);
            $this->addText($slide, $description, $x + 20, $y + 48, 500, 56, 11, self::TEXT);
        }

        $this->addText($slide, 'Periodo analizado: '.$report['period']['label'], 66, 625, 1120, 24, 11, self::MUTED, true);
        $this->addFooter($slide, 9, $report['period']['label']);
    }

    private function newSlide(PhpPresentation $presentation, string $title, string $subtitle): Slide
    {
        $slide = $presentation->createSlide();
        $this->addRect($slide, 0, 0, self::WIDTH, self::HEIGHT, 'FFFFFF');
        $this->addRect($slide, 58, 35, 38, 6, self::RED);
        $this->addText($slide, $title, 58, 56, 1160, 42, 27, self::NAVY, true);
        $this->addText($slide, $subtitle, 58, 104, 1160, 24, 13, self::MUTED);

        return $slide;
    }

    private function addMetricCard(Slide $slide, int $x, int $y, int $width, int $height, string $label, string $value, string $detail, string $accent): void
    {
        $this->addRect($slide, $x, $y, $width, $height, self::PALE);
        $this->addRect($slide, $x, $y, $width, 5, $accent);
        $this->addText($slide, $label, $x + 18, $y + 20, $width - 36, 22, 11, self::MUTED, true);
        $fontSize = mb_strlen($value) > 25 ? 17 : (mb_strlen($value) > 17 ? 20 : 27);
        $this->addText($slide, $value, $x + 18, $y + 52, $width - 36, 62, $fontSize, self::NAVY, true);
        $this->addText($slide, $detail, $x + 18, $y + 125, $width - 36, 32, 11, self::MUTED);
    }

    private function addFooter(Slide $slide, int $page, string $period): void
    {
        $this->addRect($slide, 58, 680, 1160, 1, 'D8E0E8');
        $this->addText($slide, 'Fuente: auditoría del sistema · '.$period, 58, 687, 1000, 20, 9, self::MUTED);
        $this->addText($slide, sprintf('%02d / 09', $page), 1110, 687, 108, 20, 9, self::MUTED, false, Alignment::HORIZONTAL_RIGHT);
    }

    private function addText(
        Slide $slide,
        string $text,
        int $x,
        int $y,
        int $width,
        int $height,
        int $fontSize,
        string $color,
        bool $bold = false,
        string $alignment = Alignment::HORIZONTAL_LEFT,
    ): void {
        $shape = $slide->createRichTextShape();
        $shape->setOffsetX($x)->setOffsetY($y)->setWidth($width)->setHeight($height)
            ->setInsetLeft(0)->setInsetRight(0)->setInsetTop(0)->setInsetBottom(0)
            ->setAutoFit(RichText::AUTOFIT_NORMAL);
        $shape->getActiveParagraph()->getAlignment()->setHorizontal($alignment);
        $shape->createTextRun($text)->getFont()
            ->setName('Arial')
            ->setSize($fontSize)
            ->setBold($bold)
            ->setColor(new Color('FF'.$color));
    }

    private function addRect(Slide $slide, int $x, int $y, int $width, int $height, string $color): void
    {
        $shape = $slide->createAutoShape();
        $shape->setType(AutoShape::TYPE_RECTANGLE)
            ->setOffsetX($x)->setOffsetY($y)->setWidth($width)->setHeight($height);
        $shape->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->setStartColor(new Color('FF'.$color))
            ->setEndColor(new Color('FF'.$color));
        $shape->getOutline()->setWidth(0);
    }

    private function formatNumber(mixed $value): string
    {
        return number_format((int) $value, 0, ',', '.');
    }
}
