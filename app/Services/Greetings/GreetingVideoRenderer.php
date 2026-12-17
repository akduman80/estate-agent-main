<?php

namespace App\Services\Greetings;

use GdImage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Özel gün videosu (720x1280 çıktı, ~400 KB, 15 sn, sessiz ses izi) üretir: 3 sahne (tebrik, mesaj, ZYDEMLAK kartı),
 * yavaş yakınlaşma ve geçişlerle. GD + ffmpeg kullanır; harici servis yoktur.
 */
class GreetingVideoRenderer
{
    private const W = 1080;
    private const H = 1920;

    private const THEMES = [
        'cuma' => ['bg' => '#0b3d2e', 'bg2' => '#0f5240', 'accent' => '#e0b13a', 'text' => '#ffffff', 'muted' => '#cfe7dc'],
        'kandil' => ['bg' => '#0b1736', 'bg2' => '#132a5e', 'accent' => '#f4c95d', 'text' => '#ffffff', 'muted' => '#c9d4ef'],
        'ramazan' => ['bg' => '#1b1240', 'bg2' => '#2e1f66', 'accent' => '#f4c95d', 'text' => '#ffffff', 'muted' => '#d6cff2'],
        'ramazan_bayrami' => ['bg' => '#0f1f4d', 'bg2' => '#1e3a8a', 'accent' => '#f59e0b', 'text' => '#ffffff', 'muted' => '#cbd5e1'],
        'kurban_bayrami' => ['bg' => '#3b1d0f', 'bg2' => '#6b3416', 'accent' => '#f5b942', 'text' => '#ffffff', 'muted' => '#f1dccb'],
        'resmi' => ['bg' => '#c8102e', 'bg2' => '#e30a17', 'accent' => '#ffffff', 'text' => '#ffffff', 'muted' => '#ffe4e6'],
    ];

    public function render(array $day, string $outputPath): void
    {
        $theme = self::THEMES[$day['type']] ?? self::THEMES['cuma'];
        $dir = sys_get_temp_dir().'/zyd-greet-'.bin2hex(random_bytes(6));
        if (! mkdir($dir, 0700) && ! is_dir($dir)) {
            throw new RuntimeException('Geçici klasör oluşturulamadı.');
        }

        try {
            $scenes = [
                $this->sceneTitle($day, $theme),
                $this->sceneMessage($day, $theme),
                $this->sceneBrand($day, $theme),
            ];
            $files = [];
            foreach ($scenes as $i => $img) {
                $files[$i] = $dir."/s{$i}.png";
                imagepng($img, $files[$i], 3);
                imagedestroy($img);
            }

            $dur = 5.4;
            $fade = 0.7;
            $inputs = [];
            $filters = [];
            foreach ($files as $i => $file) {
                array_push($inputs, '-i', $file);
                $filters[] = "[{$i}:v]scale=1188:2112,zoompan=z='min(zoom+0.0006,1.08)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=".(int) ($dur * 30).':s=1080x1920:fps=30,setsar=1,format=yuv420p'."[v{$i}]";
            }
            $filters[] = "[v0][v1]xfade=transition=fade:duration={$fade}:offset=".($dur - $fade).'[x1]';
            $filters[] = "[x1][v2]xfade=transition=fade:duration={$fade}:offset=".(2 * $dur - 2 * $fade).',fade=t=in:st=0:d=0.5,fade=t=out:st='.(3 * $dur - 2 * $fade - 0.6).':d=0.6,scale=720:1280,setsar=1[vout]';
            $total = 3 * $dur - 2 * $fade;

            $cmd = array_merge([config('news_video.ffmpeg', 'ffmpeg'), '-nostdin', '-hide_banner', '-loglevel', 'error', '-y'],
                $inputs,
                ['-f', 'lavfi', '-t', (string) $total, '-i', 'anullsrc=channel_layout=stereo:sample_rate=44100',
                    '-filter_complex_threads', '1', '-filter_complex', implode(';', $filters), '-map', '[vout]', '-map', '3:a',
                    // WhatsApp Durum: Evolution videoyu her 10 kişilik grup için ayrı yükler; dosya küçük olmalı (~400 KB).
                    '-c:v', 'libx264', '-profile:v', 'main', '-level', '3.1', '-preset', 'medium',
                    '-b:v', '220k', '-maxrate', '300k', '-bufsize', '600k', '-pix_fmt', 'yuv420p', '-r', '30',
                    '-c:a', 'aac', '-b:a', '48k', '-ac', '1', '-shortest', '-movflags', '+faststart', '-f', 'mp4', $outputPath]);
            $process = new Process($cmd);
            $process->setTimeout(300);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($outputPath) || filesize($outputPath) < 10000) {
                throw new RuntimeException('Video oluşturulamadı: '.mb_substr($process->getErrorOutput(), 0, 300));
            }
        } finally {
            foreach (glob($dir.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }

    /** Videonun tebrik sahnesinden (3. saniye) JPEG kare çıkarır; WhatsApp Durum'da resim olarak paylaşılır. */
    public function still(string $videoPath, string $imagePath): void
    {
        $process = new Process([config('news_video.ffmpeg', 'ffmpeg'), '-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
            '-ss', '3', '-i', $videoPath, '-frames:v', '1', '-q:v', '3', '-f', 'image2', $imagePath]);
        $process->setTimeout(60);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($imagePath) || filesize($imagePath) < 1000) {
            throw new RuntimeException('Resim oluşturulamadı: '.mb_substr($process->getErrorOutput(), 0, 300));
        }
    }

    private function sceneTitle(array $day, array $t): GdImage
    {
        $img = $this->canvas($t);
        $this->stars($img, $t, $day['type']);
        $this->emblem($img, $day['type'], $t, (int) (self::W / 2), 560);
        $this->silhouette($img, $day['type'], $t);
        $end = $this->centered($img, $day['title'], $this->font('ExtraBold'), 84, 960, $t['text'], 900, 1.15);
        $this->centered($img, $day['subtitle'], $this->font('Medium'), 40, $end + 130, $t['muted'], 900, 1.4);

        return $img;
    }

    private function sceneMessage(array $day, array $t): GdImage
    {
        $img = $this->canvas($t);
        $this->stars($img, $t, $day['type']);
        $c = $this->hex($img, $t['accent']);
        imagefilledrectangle($img, 440, 620, 640, 628, $c);
        $end = $this->centered($img, $day['message'], $this->font('ExtraBold'), 62, 760, $t['text'], 880, 1.4);
        imagefilledrectangle($img, 440, $end + 70, 640, $end + 78, $c);
        $this->silhouette($img, $day['type'], $t);

        return $img;
    }

    private function sceneBrand(array $day, array $t): GdImage
    {
        $img = $this->canvas($t);
        $white = $this->hex($img, '#ffffff');
        $this->rounded($img, 240, 520, 600, 380, 40, $white);
        $logoPath = public_path('fe-assets/assets/img/zydemlak-logo-transparent.png');
        if (is_file($logoPath) && ($logo = @imagecreatefrompng($logoPath))) {
            $ratio = min(520 / imagesx($logo), 300 / imagesy($logo));
            $w = (int) (imagesx($logo) * $ratio);
            $h = (int) (imagesy($logo) * $ratio);
            imagecopyresampled($img, $logo, (int) ((self::W - $w) / 2), 520 + (int) ((380 - $h) / 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }
        $this->centered($img, 'Ziyade Emlak', $this->font('ExtraBold'), 64, 1060, $t['text'], 900, 1.2);
        $end = $this->centered($img, $day['title'], $this->font('Medium'), 40, 1160, $t['muted'], 900, 1.3);
        $this->centered($img, '0530 360 77 69', $this->font('ExtraBold'), 56, max(1380, $end + 150), $t['accent'] === '#ffffff' ? '#ffffff' : $t['accent'], 900, 1.2);
        $this->centered($img, 'www.zydemlak.com', $this->font('Medium'), 44, max(1470, $end + 240), $t['text'], 900, 1.2);

        return $img;
    }

    private function canvas(array $t): GdImage
    {
        $img = imagecreatetruecolor(self::W, self::H);
        imageantialias($img, true);
        [$r1, $g1, $b1] = sscanf($t['bg'], '#%02x%02x%02x');
        [$r2, $g2, $b2] = sscanf($t['bg2'], '#%02x%02x%02x');
        for ($y = 0; $y < self::H; $y++) {
            $k = $y / self::H;
            $col = imagecolorallocate($img, (int) ($r2 + ($r1 - $r2) * $k), (int) ($g2 + ($g1 - $g2) * $k), (int) ($b2 + ($b1 - $b2) * $k));
            imageline($img, 0, $y, self::W, $y, $col);
        }

        return $img;
    }

    private function stars(GdImage $img, array $t, string $type): void
    {
        if (! in_array($type, ['kandil', 'ramazan', 'cuma', 'ramazan_bayrami'], true)) {
            return;
        }
        mt_srand(crc32($type));
        for ($i = 0; $i < 70; $i++) {
            $a = imagecolorallocatealpha($img, 255, 255, 255, mt_rand(40, 100));
            $s = mt_rand(2, 6);
            imagefilledellipse($img, mt_rand(0, self::W), mt_rand(0, 900), $s, $s, $a);
        }
        mt_srand();
    }

    private function emblem(GdImage $img, string $type, array $t, int $cx, int $cy): void
    {
        if ($type === 'resmi') {
            // Türk bayrağı ay-yıldız oranları (G=bayrak yüksekliği; burada G=600 ölçeğinde)
            $g = 600;
            $white = $this->hex($img, '#ffffff');
            $red = $this->hex($img, '#e30a17');
            imagefilledellipse($img, $cx, $cy, (int) ($g * 0.5), (int) ($g * 0.5), $white);
            imagefilledellipse($img, $cx + (int) ($g * 0.0625), $cy, (int) ($g * 0.4), (int) ($g * 0.4), $red);
            $this->star($img, $cx + (int) ($g * 0.0625) + (int) ($g * 0.2) + (int) ($g * 0.0333) + (int) ($g * 0.125), $cy, (int) ($g * 0.125), $white, 180);
            return;
        }
        $gold = $this->hex($img, $t['accent']);
        $bg = $this->hex($img, $t['bg2']);
        imagefilledellipse($img, $cx, $cy, 300, 300, $gold);
        imagefilledellipse($img, $cx + 70, $cy - 30, 270, 270, $bg);
        $this->star($img, $cx + 150, $cy - 90, 50, $gold, -90);
    }

    private function silhouette(GdImage $img, string $type, array $t): void
    {
        if ($type === 'resmi') {
            return;
        }
        $c = imagecolorallocatealpha($img, 0, 0, 0, 70);
        $base = self::H - 160;
        imagefilledrectangle($img, 0, $base, self::W, self::H, $c);
        // Kubbeler
        imagefilledellipse($img, 540, $base, 420, 360, $c);
        imagefilledellipse($img, 330, $base + 20, 220, 180, $c);
        imagefilledellipse($img, 750, $base + 20, 220, 180, $c);
        // Minareler
        foreach ([150, 930] as $x) {
            imagefilledrectangle($img, $x - 18, $base - 420, $x + 18, $base, $c);
            imagefilledpolygon($img, [$x - 26, $base - 420, $x, $base - 520, $x + 26, $base - 420], $c);
            imagefilledrectangle($img, $x - 30, $base - 300, $x + 30, $base - 285, $c);
        }
        imagefilledrectangle($img, 535, $base - 270, 545, $base - 180, $c);
    }

    private function star(GdImage $img, int $cx, int $cy, int $r, int $color, float $rot): void
    {
        $pts = [];
        for ($i = 0; $i < 10; $i++) {
            $rad = deg2rad($rot + $i * 36);
            $rr = $i % 2 ? $r * 0.382 : $r;
            $pts[] = (int) round($cx + cos($rad) * $rr);
            $pts[] = (int) round($cy + sin($rad) * $rr);
        }
        imagefilledpolygon($img, $pts, $color);
    }

    private function centered(GdImage $img, string $text, string $font, int $size, int $y, string $color, int $maxW, float $lh): int
    {
        $col = $this->hex($img, $color);
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = $line === '' ? $word : $line.' '.$word;
            $b = imagettfbbox($size, 0, $font, $try);
            if ($b[2] - $b[0] > $maxW && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        foreach ($lines as $i => $l) {
            $b = imagettfbbox($size, 0, $font, $l);
            imagettftext($img, $size, 0, (int) ((self::W - ($b[2] - $b[0])) / 2), $y + (int) ($i * $size * $lh * 1.33), $col, $font, $l);
        }

        return $y + (int) ((count($lines) - 1) * $size * $lh * 1.33);
    }

    private function rounded(GdImage $img, int $x, int $y, int $w, int $h, int $r, int $c): void
    {
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $c);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $c);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$px, $py]) {
            imagefilledellipse($img, $px, $py, $r * 2, $r * 2, $c);
        }
    }

    private function hex(GdImage $img, string $hex): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return imagecolorallocate($img, $r, $g, $b);
    }

    private function font(string $weight): string
    {
        return resource_path('fonts/Montserrat-'.$weight.'.ttf');
    }
}
