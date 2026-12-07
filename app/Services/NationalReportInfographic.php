<?php

namespace App\Services;

use App\Support\BolivianNumber;
use GdImage;
use RuntimeException;

class NationalReportInfographic
{
    private const NAVY = 0x082E60;
    private const DARK = 0x071B35;
    private const GOLD = 0xFFCF36;
    private const WHITE = 0xFFFFFF;
    private const BOLD = 'DejaVuSans-Bold.ttf';
    private const REGULAR = 'DejaVuSans.ttf';

    public function render(array $report): string
    {
        $image = imagecreatetruecolor(1536, 1024);
        imagefill($image, 0, 0, 0xF5FAFE);
        imageantialias($image, true);
        imagefilledpolygon($image, [0, 97, 112, 0, 266, 0, 0, 262], 0xEAF3FB);
        imagefilledpolygon($image, [0, 360, 387, 0, 470, 0, 0, 476], 0xEAF3FB);
        imagefilledpolygon($image, [208, 828, 933, 122, 1108, 122, 375, 828], 0xEAF3FB);

        $this->drawHeading($image, $report['title']);
        $this->placeImage($image, 'bolivia-departamentos-bitacoras.png', 13, 173, 447, 609);
        $this->drawTable($image, $report);
        $this->drawFooter($image, $report);

        $stream = fopen('php://temp', 'w+b');
        try {
            if (! imagepng($image, $stream)) {
                throw new RuntimeException('No se pudo generar la imagen del informe nacional.');
            }
            rewind($stream);

            return stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    private function drawHeading(GdImage $image, string $title): void
    {
        $this->placeImage($image, 'correos-de-bolivia-logo.png', 12, 30, 412, 135);
        imagefilledrectangle($image, 434, 20, 437, 159, self::NAVY);
        imagefilledpolygon($image, [481, 22, 1513, 22, 1513, 162, 450, 162], self::NAVY);
        $this->text($image, mb_strtoupper($title), 493, 61, 855, 36, self::WHITE);
        $this->text($image, 'NIVEL NACIONAL', 493, 120, 855, 48, self::GOLD);
        $this->icon($image, "\u{f46c}", 1360, 84, 107, 61, self::WHITE);
        $this->icon($image, "\u{f0e0}", 1430, 120, 64, 31, self::GOLD);
    }

    private function drawTable(GdImage $image, array $report): void
    {
        $left = 474;
        $firstDivider = 874;
        $secondDivider = 1174;
        $right = 1512;
        $bodyTop = 262;
        $bodyBottom = 722;
        $namesWidth = $right - $secondDivider;
        $rowHeight = ($bodyBottom - $bodyTop) / count($report['departments']);

        $this->roundedBox($image, $left, 182, $right, 803, 20, self::NAVY);
        $this->text($image, 'DEPARTAMENTO', $left, 222, $firstDivider - $left, 25, self::WHITE);
        $this->text($image, 'CANTIDAD DE', $firstDivider, 207, $secondDivider - $firstDivider, 22, self::WHITE);
        $this->text($image, mb_strtoupper($report['unit']), $firstDivider, 239, $secondDivider - $firstDivider, 22, self::WHITE);
        $headerTop = count($report['detailHeading']) === 1 ? 222 : 207;
        foreach ($report['detailHeading'] as $number => $line) {
            $this->text($image, mb_strtoupper($line), $secondDivider, $headerTop + $number * 32, $namesWidth, 22, self::WHITE);
        }

        foreach ($report['departments'] as $index => $department) {
            $top = (int) round($bodyTop + $index * $rowHeight);
            $bottom = (int) round($bodyTop + ($index + 1) * $rowHeight);
            $middle = intdiv($top + $bottom, 2);
            $background = $index % 2 === 0 ? self::WHITE : 0xF0F6FC;
            imagefilledrectangle($image, $left + 2, $top, $right - 2, $bottom - 1, $background);
            imageline($image, $left + 2, $bottom - 1, $right - 2, $bottom - 1, 0x9AB2CC);

            $this->icon($image, "\u{f3c5}", $left + 12, $middle, 46, 23, 0xE5A500);
            $this->text($image, mb_strtoupper($department['label']), $left + 67, $middle, $firstDivider - $left - 78, 25, self::DARK, 'left');
            $this->text($image, BolivianNumber::format($department['total']), $firstDivider + 10, $middle, $secondDivider - $firstDivider - 20, 32, self::DARK);
            $this->text($image, $department['detail'], $secondDivider + 12, $middle, $namesWidth - 24, 22, self::NAVY);
        }

        foreach ([$firstDivider, $secondDivider] as $divider) {
            imageline($image, $divider, 182, $divider, $bodyTop - 1, self::WHITE);
            imageline($image, $divider, $bodyTop, $divider, $bodyBottom - 1, 0x7694B5);
        }

        $this->text($image, 'TOTAL NACIONAL', $left + 15, 763, $firstDivider - $left - 30, 28, self::WHITE);
        $this->roundedBox($image, $firstDivider + 25, 731, $secondDivider - 25, 795, 22, self::GOLD);
        $this->text($image, BolivianNumber::format($report['total']), $firstDivider + 35, 762, $secondDivider - $firstDivider - 70, 48, self::DARK);
        $this->text($image, mb_strtoupper($report['unit']), $secondDivider, 748, $namesWidth, 22, self::WHITE);
        $this->text($image, 'PENDIENTES', $secondDivider, 778, $namesWidth, 22, self::WHITE);
    }

    private function drawFooter(GdImage $image, array $report): void
    {
        imagefilledpolygon($image, [0, 750, 80, 784, 175, 808, 268, 824, 370, 833, 0, 852], self::GOLD);
        imagefilledpolygon($image, [0, 782, 78, 808, 175, 827, 272, 839, 0, 850], self::NAVY);

        $this->roundedBox($image, 22, 836, 1511, 942, 21, self::NAVY);
        $this->roundedBox($image, 25, 839, 1508, 939, 19, self::WHITE);
        $this->icon($image, "\u{f058}", 45, 890, 73, 48, self::NAVY);
        $this->text($image, $report['message'], 137, 872, 1330, 24, self::NAVY, 'left');
        $this->text($image, $report['description'], 137, 908, 1330, 16, self::NAVY, 'left', self::REGULAR);

        imagefilledpolygon($image, [0, 929, 138, 961, 305, 975, 512, 982, 768, 978, 1024, 974, 1265, 961, 1535, 937, 1535, 1023, 0, 1023], self::GOLD);
        imagefilledpolygon($image, [0, 958, 132, 982, 305, 989, 551, 989, 768, 981, 1024, 975, 1275, 977, 1535, 964, 1535, 1023, 0, 1023], self::NAVY);
        $cut = $report['generatedAt']->format('d/m/Y H:i');
        $this->text($image, "Corte del sistema · {$cut} (hora de Bolivia)", 27, 1002, 708, 13, self::WHITE, 'left');
        $this->text($image, 'Mapa referencial · Lab TecnoSocial, CPV 2024 · CC BY 4.0', 775, 1002, 733, 12, self::WHITE, 'right', self::REGULAR);
    }

    private function roundedBox(GdImage $image, int $left, int $top, int $right, int $bottom, int $radius, int $color): void
    {
        imagefilledrectangle($image, $left + $radius, $top, $right - $radius, $bottom, $color);
        imagefilledrectangle($image, $left, $top + $radius, $right, $bottom - $radius, $color);
        foreach ([[$left + $radius, $top + $radius], [$right - $radius, $top + $radius],
            [$left + $radius, $bottom - $radius], [$right - $radius, $bottom - $radius]] as [$x, $y]) {
            imagefilledellipse($image, $x, $y, 2 * $radius, 2 * $radius, $color);
        }
    }

    private function placeImage(GdImage $canvas, string $file, int $x, int $y, int $width, int $height): void
    {
        $image = imagecreatefrompng(public_path('images/'.$file));
        imagecopyresampled($canvas, $image, $x, $y, 0, 0, $width, $height, imagesx($image), imagesy($image));
    }

    private function icon(GdImage $image, string $icon, int $x, int $y, int $width, int $size, int $color): void
    {
        $this->text($image, $icon, $x, $y, $width, $size, $color, 'center', public_path('vendor/fontawesome-free/webfonts/fa-solid-900.ttf'));
    }

    private function text(GdImage $image, string $text, int $x, int $y, int $width, int $size, int $color, string $align = 'center', string $font = self::BOLD): void
    {
        if ($font === self::BOLD || $font === self::REGULAR) {
            $font = base_path('vendor/dompdf/dompdf/lib/fonts/'.$font);
        }

        $text = mb_strimwidth($text, 0, 180, '…');
        $box = imagettfbbox($size, 0, $font, $text);
        if ($box[2] - $box[0] > $width) {
            $size = max(12, (int) floor($size * $width / ($box[2] - $box[0])));
            $box = imagettfbbox($size, 0, $font, $text);
        }
        while ($box[2] - $box[0] > $width && mb_strlen($text) > 1) {
            $charactersToRemove = str_ends_with($text, '…') ? 2 : 1;
            $text = mb_substr($text, 0, -$charactersToRemove).'…';
            $box = imagettfbbox($size, 0, $font, $text);
        }

        $remaining = $width - ($box[2] - $box[0]);
        $offset = match ($align) {
            'left' => 0,
            'right' => $remaining,
            default => intdiv($remaining, 2),
        };
        $baseline = $y - intdiv($box[1] + $box[7], 2);
        imagettftext($image, $size, 0, $x + $offset - $box[0], $baseline, $color, $font, $text);
    }
}
