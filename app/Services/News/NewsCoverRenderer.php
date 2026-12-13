<?php

namespace App\Services\News;

use GdImage;
use RuntimeException;

/**
 * ZYDEMLAK haber kapak görseli (1200x630 PNG) üretir: lacivert zemin, turuncu etiket,
 * başlık, kısa açıklama, konuya göre ikon ve logo. Harici servis kullanmaz (GD).
 */
class NewsCoverRenderer
{
    public const ICONS = ['house', 'shield', 'calc', 'key', 'doc', 'chart'];

    private const S = 2; // kenar yumuşatma için 2x çizip küçültülür

    public function render(string $title, string $subtitle = '', string $tag = 'EMLAK REHBERİ', string $icon = 'house'): string
    {
        if (! function_exists('imagettftext')) {
            throw new RuntimeException('GD FreeType desteği gerekli.');
        }

        $s = self::S;
        $w = 1200 * $s;
        $h = 630 * $s;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);
        imageantialias($img, true);

        $navy = $this->rgb($img, '#0f1f4d');
        $blue = $this->rgb($img, '#1e3a8a');
        $orange = $this->rgb($img, '#f97316');
        $orangeLight = $this->rgb($img, '#fb923c');
        $white = $this->rgb($img, '#ffffff');
        $muted = $this->rgb($img, '#cbd5e1');
        $grey = $this->rgb($img, '#94a3b8');

        imagefilledrectangle($img, 0, 0, $w, $h, $navy);
        imagefilledellipse($img, 1110 * $s, 150 * $s, 620 * $s, 620 * $s, imagecolorallocatealpha($img, 249, 115, 22, 112));
        imagefilledellipse($img, 640 * $s, 620 * $s, 520 * $s, 520 * $s, imagecolorallocatealpha($img, 255, 255, 255, 120));

        $bold = $this->font('Montserrat-ExtraBold.ttf');
        $medium = $this->font('Montserrat-Medium.ttf');

        // Etiket
        $tag = mb_strtoupper(trim($tag) ?: 'EMLAK REHBERİ', 'UTF-8');
        $tagSize = 17 * $s;
        $box = imagettfbbox($tagSize, 0, $bold, $tag);
        $tagW = ($box[2] - $box[0]) + 40 * $s;
        $x = 70 * $s;
        $y = 150 * $s;
        $this->pill($img, $x, $y, $tagW, 44 * $s, $orange);
        imagettftext($img, $tagSize, 0, $x + 20 * $s, $y + 30 * $s, $white, $bold, $tag);

        // Başlık (en fazla 3 satır, sığmazsa küçülür)
        $maxW = 640 * $s;
        $size = 52;
        do {
            $lines = $this->wrap(trim($title), $bold, $size * $s, $maxW);
            $size -= 4;
        } while (count($lines) > 3 && $size >= 32);
        $lines = array_slice($lines, 0, 3);
        $titleSize = ($size + 4) * $s;
        $lineH = (int) round($titleSize * 1.32);
        $ty = $y + 44 * $s + 30 * $s + $titleSize;
        foreach ($lines as $i => $line) {
            imagettftext($img, $titleSize, 0, $x, $ty + $i * $lineH, $i === count($lines) - 1 && count($lines) > 1 ? $orangeLight : $white, $bold, $line);
        }

        // Alt açıklama (en fazla 2 satır)
        if (trim($subtitle) !== '') {
            $subSize = 21 * $s;
            $subLines = array_slice($this->wrap(trim($subtitle), $medium, $subSize, $maxW), 0, 2);
            $sy = $ty + (count($lines) - 1) * $lineH + 52 * $s;
            foreach ($subLines as $i => $line) {
                imagettftext($img, $subSize, 0, $x, $sy + $i * (int) round($subSize * 1.5), $muted, $medium, $line);
            }
        }

        $this->icon($img, in_array($icon, self::ICONS, true) ? $icon : 'house', 940 * $s, 300 * $s, $s, compact('blue', 'orange', 'white', 'navy'));

        // Alt bilgi: logo + marka
        $logoPath = public_path('fe-assets/assets/img/zydemlak-logo-transparent.png');
        $fy = 532 * $s;
        if (is_file($logoPath) && ($logo = @imagecreatefrompng($logoPath))) {
            $lw = 96 * $s;
            $lh = 58 * $s;
            $this->roundedRect($img, $x, $fy, $lw, $lh, 12 * $s, $white);
            $ratio = min(($lw - 16 * $s) / imagesx($logo), ($lh - 10 * $s) / imagesy($logo));
            $dw = (int) (imagesx($logo) * $ratio);
            $dh = (int) (imagesy($logo) * $ratio);
            imagecopyresampled($img, $logo, $x + (int) (($lw - $dw) / 2), $fy + (int) (($lh - $dh) / 2), 0, 0, $dw, $dh, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }
        imagettftext($img, 20 * $s, 0, $x + 112 * $s, $fy + 25 * $s, $white, $bold, 'ZYDEMLAK');
        imagettftext($img, 15 * $s, 0, $x + 112 * $s, $fy + 50 * $s, $grey, $medium, 'Ziyade Emlak · Osmaniye');

        $out = imagecreatetruecolor(1200, 630);
        imagecopyresampled($out, $img, 0, 0, 0, 0, 1200, 630, $w, $h);
        imagedestroy($img);
        ob_start();
        imagepng($out, null, 6);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    private function icon(GdImage $img, string $icon, int $cx, int $cy, int $s, array $c): void
    {
        // Beyaz kart
        $this->roundedRect($img, $cx - 130 * $s, $cy - 170 * $s, 260 * $s, 340 * $s, 26 * $s, $c['white']);
        $t = 10 * $s;
        switch ($icon) {
            case 'shield':
                $this->house($img, $cx, $cy - 20 * $s, $s, $c);
                imagefilledellipse($img, $cx + 120 * $s, $cy + 110 * $s, 150 * $s, 150 * $s, $c['navy']);
                imagefilledellipse($img, $cx + 120 * $s, $cy + 110 * $s, 130 * $s, 130 * $s, $this->rgb($img, '#16a34a'));
                imagesetthickness($img, 16 * $s);
                imageline($img, $cx + 88 * $s, $cy + 110 * $s, $cx + 112 * $s, $cy + 134 * $s, $c['white']);
                imageline($img, $cx + 112 * $s, $cy + 134 * $s, $cx + 156 * $s, $cy + 88 * $s, $c['white']);
                break;
            case 'calc':
                $this->roundedRect($img, $cx - 100 * $s, $cy - 140 * $s, 200 * $s, 70 * $s, 12 * $s, $c['blue']);
                $font = $this->font('Montserrat-ExtraBold.ttf');
                imagettftext($img, 30 * $s, 0, $cx + 30 * $s, $cy - 92 * $s, $c['white'], $font, '%');
                $light = $this->rgb($img, '#e2e8f0');
                for ($r = 0; $r < 3; $r++) {
                    for ($col = 0; $col < 3; $col++) {
                        $this->roundedRect($img, $cx - 100 * $s + $col * 70 * $s, $cy - 50 * $s + $r * 60 * $s, 56 * $s, 44 * $s, 8 * $s, $col === 2 ? $c['orange'] : $light);
                    }
                }
                break;
            case 'key':
                $this->house($img, $cx, $cy - 40 * $s, $s, $c);
                imagefilledellipse($img, $cx - 40 * $s, $cy + 110 * $s, 90 * $s, 90 * $s, $c['orange']);
                imagefilledellipse($img, $cx - 40 * $s, $cy + 110 * $s, 36 * $s, 36 * $s, $c['white']);
                imagefilledrectangle($img, $cx, $cy + 100 * $s, $cx + 110 * $s, $cy + 120 * $s, $c['orange']);
                imagefilledrectangle($img, $cx + 80 * $s, $cy + 120 * $s, $cx + 96 * $s, $cy + 145 * $s, $c['orange']);
                break;
            case 'doc':
                $light = $this->rgb($img, '#cbd5e1');
                $this->roundedRect($img, $cx - 100 * $s, $cy - 140 * $s, 200 * $s, 50 * $s, 10 * $s, $c['blue']);
                for ($i = 0; $i < 6; $i++) {
                    $this->roundedRect($img, $cx - 100 * $s, $cy - 60 * $s + $i * 34 * $s, ($i % 2 ? 140 : 200) * $s, 14 * $s, 7 * $s, $light);
                }
                imagefilledellipse($img, $cx + 110 * $s, $cy + 120 * $s, 110 * $s, 110 * $s, $c['orange']);
                break;
            case 'chart':
                $bars = [60, 100, 80, 140, 180];
                foreach ($bars as $i => $bh) {
                    $this->roundedRect($img, $cx - 100 * $s + $i * 42 * $s, $cy + 120 * $s - $bh * $s, 30 * $s, $bh * $s, 6 * $s, $i === 4 ? $c['orange'] : $c['blue']);
                }
                break;
            default:
                $this->house($img, $cx, $cy, $s, $c);
        }
        imagesetthickness($img, 1);
    }

    private function house(GdImage $img, int $cx, int $cy, int $s, array $c): void
    {
        $fill = $this->rgb($img, '#fde7d4');
        imagefilledpolygon($img, [$cx - 85 * $s, $cy, $cx, $cy - 70 * $s, $cx + 85 * $s, $cy, $cx + 85 * $s, $cy + 80 * $s, $cx - 85 * $s, $cy + 80 * $s], $fill);
        imagesetthickness($img, 12 * $s);
        imageline($img, $cx - 100 * $s, $cy + 6 * $s, $cx, $cy - 78 * $s, $c['blue']);
        imageline($img, $cx, $cy - 78 * $s, $cx + 100 * $s, $cy + 6 * $s, $c['blue']);
        imagesetthickness($img, 1);
        imagefilledrectangle($img, $cx - 18 * $s, $cy + 26 * $s, $cx + 18 * $s, $cy + 80 * $s, $c['blue']);
    }

    private function wrap(string $text, string $font, int $size, int $maxW): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', $text) as $word) {
            $try = $line === '' ? $word : $line.' '.$word;
            $box = imagettfbbox($size, 0, $font, $try);
            if (($box[2] - $box[0]) > $maxW && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    private function pill(GdImage $img, int $x, int $y, int $w, int $h, int $color): void
    {
        $this->roundedRect($img, $x, $y, $w, $h, (int) ($h / 2), $color);
    }

    private function roundedRect(GdImage $img, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = min($r, (int) ($w / 2), (int) ($h / 2));
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $color);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $color);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$px, $py]) {
            imagefilledellipse($img, $px, $py, $r * 2, $r * 2, $color);
        }
    }

    private function rgb(GdImage $img, string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocate($img, $r, $g, $b);
    }

    private function font(string $name): string
    {
        $path = resource_path('fonts/'.$name);
        if (! is_file($path)) {
            throw new RuntimeException('Yazı tipi bulunamadı: '.$name);
        }

        return $path;
    }
}
