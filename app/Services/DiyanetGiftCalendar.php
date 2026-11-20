<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Support\Str;
use RuntimeException;

final class DiyanetGiftCalendar
{
    public function parse(string $html, int $year): array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $months = ['OCAK' => 1, 'SUBAT' => 2, 'MART' => 3, 'NISAN' => 4, 'MAYIS' => 5, 'HAZIRAN' => 6, 'TEMMUZ' => 7, 'AGUSTOS' => 8, 'EYLUL' => 9, 'EKIM' => 10, 'KASIM' => 11, 'ARALIK' => 12];
        $events = [];
        foreach ($doc->getElementsByTagName('tr') as $row) {
            $cells = [];
            foreach ($row->childNodes as $cell) if (strtolower($cell->nodeName) === 'td') $cells[] = trim(preg_replace('/\s+/u', ' ', $cell->textContent));
            if (count($cells) !== 7) continue;
            $name = strtoupper(Str::ascii($cells[6], 'tr'));
            $name = preg_replace('/\s+/', ' ', $name);
            $title = match (true) {
                str_contains($name, 'MIRAC') => 'Miraç Kandili',
                str_contains($name, 'BERAT') => 'Berat Kandili',
                str_contains($name, 'KADIR') => 'Kadir Gecesi',
                str_contains($name, 'MEVLI') => 'Mevlid Kandili',
                str_contains($name, 'REGA') => 'Regaip Kandili',
                str_contains($name, 'UC AYLAR') => 'Üç Ayların Başlangıcı',
                str_contains($name, 'RAMAZAN BASLANGICI') => 'Ramazan Ayı',
                str_contains($name, 'HICRI YILBASI') => 'Hicri Yılbaşı',
                str_contains($name, 'ASURE') => 'Aşure Günü',
                str_contains($name, 'RAMAZAN BAYRAMI') && preg_match('/1\.?\s*G/i', $name) => 'Ramazan Bayramı',
                str_contains($name, 'KURBAN BAYRAMI') && preg_match('/1\.?\s*G/i', $name) => 'Kurban Bayramı',
                default => null,
            };
            if (! $title) continue;
            $monthYear = strtoupper(Str::ascii($cells[4], 'tr'));
            if (! str_contains($monthYear, (string) $year)) throw new RuntimeException('Diyanet tablosunun yılı uyuşmuyor.');
            $month = null;
            foreach ($months as $label => $number) if (str_contains($monthYear, $label)) { $month = $number; break; }
            $day = (int) preg_replace('/\s+/', '', explode('/', $cells[3])[0]);
            if (! $month || ! checkdate($month, $day, $year)) throw new RuntimeException('Diyanet tarihinde geçersiz gün.');
            $events[] = [sprintf('%04d-%02d-%02d', $year, $month, $day), $title, $title === 'Ramazan Bayramı' ? 3 : ($title === 'Kurban Bayramı' ? 4 : 1)];
        }
        $names = array_column($events, 1);
        foreach (['Berat Kandili', 'Kadir Gecesi', 'Ramazan Ayı', 'Ramazan Bayramı', 'Kurban Bayramı', 'Mevlid Kandili', 'Regaip Kandili'] as $required) {
            if (! in_array($required, $names, true)) throw new RuntimeException('Resmî takvim eksik; önceki takvim korunuyor.');
        }
        foreach ($events as &$event) {
            if ($event[1] === 'Ramazan Ayı') {
                $feast = collect($events)->first(fn ($e) => $e[1] === 'Ramazan Bayramı');
                $event[2] = (int) CarbonImmutable::parse($event[0])->diffInDays(CarbonImmutable::parse($feast[0]));
                if (! in_array($event[2], [29, 30], true)) throw new RuntimeException('Ramazan süresi doğrulanamadı.');
            }
        }
        unset($event);
        foreach (['Ramazan Bayramı', 'Kurban Bayramı'] as $name) {
            $feast = collect($events)->first(fn ($e) => $e[1] === $name);
            $events[] = [CarbonImmutable::parse($feast[0])->subDay()->toDateString(), $name.' Arefesi', 1];
        }
        usort($events, fn ($a, $b) => strcmp($a[0], $b[0]));
        return $events;
    }
}
