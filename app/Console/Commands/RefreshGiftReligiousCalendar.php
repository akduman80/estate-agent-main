<?php

namespace App\Console\Commands;

use App\Services\DiyanetGiftCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class RefreshGiftReligiousCalendar extends Command
{
    protected $signature = 'gifts:refresh-religious-calendar {--year= : Başlangıç yılı; varsayılan Türkiye’de geçerli yıl}';
    protected $description = 'Diyanet resmî takvimini doğrular; mevcut ve sonraki iki yılın yerel kopyasını günceller.';

    public function handle(DiyanetGiftCalendar $parser): int
    {
        $year = (int) ($this->option('year') ?: now('Europe/Istanbul')->year);
        if ($year < 2026 || $year > 2100) { $this->error('Yıl 2026–2100 aralığında olmalıdır.'); return self::FAILURE; }
        $disk = Storage::disk('local');
        $path = 'gift-occasions/religious.json';
        $existing = $disk->exists($path) ? json_decode($disk->get($path), true, 64, JSON_THROW_ON_ERROR) : [];
        $failed = false;
        for ($y = $year; $y <= $year + 2; $y++) {
            try {
                $url = 'https://vakithesaplama.diyanet.gov.tr/dinigunler.php?yil='.$y;
                $html = $this->fetch($url);
                try { $events = $parser->parse($html, $y); }
                catch (\RuntimeException) {
                    // Current official year pages are linked as icerik.php?icerik=… . No external host is followed.
                    $doc = new \DOMDocument;
                    $old = libxml_use_internal_errors(true);
                    $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
                    libxml_clear_errors(); libxml_use_internal_errors($old);
                    $link = null;
                    foreach ($doc->getElementsByTagName('a') as $a) {
                        if (str_contains($a->textContent, (string) $y) && str_contains(mb_strtolower($a->textContent), 'dini')) {
                            $href = $a->getAttribute('href');
                            if (preg_match('~^(?:https://vakithesaplama\.diyanet\.gov\.tr/)?/?(icerik\.php\?icerik=\d+)$~D', $href, $matches)) { $link = 'https://vakithesaplama.diyanet.gov.tr/'.$matches[1]; break; }
                        }
                    }
                    if (! $link) throw new \RuntimeException('Resmî yıl bağlantısı bulunamadı.');
                    $url = $link; $events = $parser->parse($this->fetch($url), $y);
                }
                $existing[$y] = ['source' => $url, 'checked_at' => now('Europe/Istanbul')->toDateString(), 'events' => $events];
                $this->info($y.' resmî takvimi doğrulandı.');
            } catch (\Throwable $e) {
                $failed = true;
                $this->warn($y.' güncellenemedi; önceki doğrulanmış takvim korundu.');
                report($e);
            }
        }
        $disk->makeDirectory('gift-occasions');
        // Atomic replacement prevents readers from observing a partially written calendar.
        $target = $disk->path($path);
        $temp = tempnam(dirname($target), '.calendar-');
        try {
            file_put_contents($temp, json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
            if (! rename($temp, $target)) throw new \RuntimeException('Takvim kaydedilemedi.');
        } finally { if (file_exists($temp)) unlink($temp); }
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function fetch(string $url): string
    {
        return Http::withUserAgent('Mozilla/5.0 (compatible; ZiyadeEmlakCalendar/1.0; +https://www.zydemlak.com/hediyelik)')
            ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])->get($url)->throw()->body();
    }
}
