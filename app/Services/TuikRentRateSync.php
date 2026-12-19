<?php

namespace App\Services;

use App\Models\RentPeriodRate;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Kira artış oranını (TÜFE on iki aylık ortalama değişim) TÜİK Veri Portalı'ndan otomatik çeker.
 *
 * Her TÜFE bülteni "lastPress" alanında en son yayımlanan TÜFE bültenini gösterir.
 * Bilinen son bültenden başlayıp en yenisine gidilir, metinden oran okunur ve
 * bülten ayının bir sonraki ayı için kira dönem oranı kaydedilir.
 */
class TuikRentRateSync
{
    public const BASE = 'https://veriportali.tuik.gov.tr';

    /** Kasım 2026 TÜFE bülteni: hiç kayıt bulunamazsa başlangıç noktası. */
    public const FALLBACK_PRESS_ID = '58299';

    private const MONTHS = ['ocak' => 1, 'şubat' => 2, 'mart' => 3, 'nisan' => 4, 'mayıs' => 5, 'haziran' => 6, 'temmuz' => 7, 'ağustos' => 8, 'eylül' => 9, 'ekim' => 10, 'kasım' => 11, 'aralık' => 12];

    /**
     * @return array{status: string, message: string, rate?: RentPeriodRate}
     */
    public function sync(): array
    {
        $latestId = $this->latestPressId();
        $press = $this->fetchPress($latestId);
        $parsed = $this->parse($press);

        $period = $parsed['bulletin_month']->addMonth()->startOfMonth();
        $sourceUrl = self::BASE.'/tr/press/'.$latestId;

        $existing = RentPeriodRate::whereDate('period', $period->toDateString())->first();
        if ($existing) {
            if (abs((float) $existing->rate - $parsed['rate']) > 0.0001) {
                Log::warning('TÜİK kira oranı kayıtlı oranla uyuşmuyor; elle girilen kayıt korunuyor.', [
                    'period' => $period->toDateString(), 'saved' => (string) $existing->rate, 'tuik' => $parsed['rate'],
                ]);

                return ['status' => 'conflict', 'message' => sprintf('%s dönemi zaten kayıtlı (%%%s), TÜİK %%%s diyor. Kayıt değiştirilmedi, kontrol edin.', $this->label($period), $existing->rate, number_format($parsed['rate'], 2, '.', '')), 'rate' => $existing];
            }

            $this->syncHomeSettings($existing);

            return ['status' => 'unchanged', 'message' => sprintf('%s dönemi zaten güncel: %%%s', $this->label($period), $existing->rate), 'rate' => $existing];
        }

        if ($period->gt(CarbonImmutable::now()->startOfMonth())) {
            return ['status' => 'not_yet', 'message' => 'Yeni dönem henüz başlamadı.'];
        }

        $rate = RentPeriodRate::create([
            'period' => $period->toDateString(),
            'rate' => number_format($parsed['rate'], 2, '.', ''),
            'source_url' => $sourceUrl,
            'published_on' => $parsed['published_on']->toDateString(),
        ]);
        $this->syncHomeSettings($rate);

        return ['status' => 'created', 'message' => sprintf('%s kira artış oranı TÜİK\'ten eklendi: %%%s', $this->label($period), $rate->rate), 'rate' => $rate];
    }

    /** Bilinen en son bültenden TÜİK'in gösterdiği en yeni TÜFE bültenine gider. */
    public function latestPressId(): string
    {
        $anchor = $this->knownPressId();
        $press = $this->fetchPress($anchor);
        $url = data_get($press, 'lastPress.url');

        if (is_string($url) && preg_match('~/press/(\d+)$~', $url, $m)) {
            return $m[1];
        }

        return $anchor; // lastPress yoksa bu bülten zaten en yenisidir.
    }

    /** Kayıtlı kaynak adreslerinin en yenisinden bülten numarasını çıkarır. */
    private function knownPressId(): string
    {
        $urls = RentPeriodRate::query()->orderByDesc('period')->limit(6)->pluck('source_url');
        foreach ($urls as $url) {
            if (preg_match('~/press/(\d+)~', (string) $url, $m) || preg_match('~-(\d{5,})(?:&|$)~', (string) $url, $m)) {
                return $m[1];
            }
        }

        return self::FALLBACK_PRESS_ID;
    }

    /** @return array<string, mixed> */
    public function fetchPress(string $id): array
    {
        $response = Http::withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json, text/plain, */*',
            'Referer' => self::BASE.'/tr/press/'.$id,
        ])->withUserAgent('Mozilla/5.0 (compatible; ZYDEMLAK kira orani; +https://www.zydemlak.com)')
            ->timeout(20)->retry(2, 2000, throw: false)
            ->get(self::BASE.'/api/tr/press/'.$id);

        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || ($json['isError'] ?? true) || ! is_array($json['data'] ?? null)) {
            throw new RuntimeException("TÜİK bülteni okunamadı (#{$id}, HTTP {$response->status()}).");
        }

        return $json['data'];
    }

    /**
     * @param  array<string, mixed>  $press
     * @return array{rate: float, bulletin_month: CarbonImmutable, published_on: CarbonImmutable}
     */
    public function parse(array $press): array
    {
        if (trim((string) ($press['title'] ?? '')) !== 'Tüketici Fiyat Endeksi') {
            throw new RuntimeException('TÜİK bülteni TÜFE bülteni değil: '.($press['title'] ?? '-'));
        }

        if (! preg_match('/^\s*(\S+)\s+(\d{4})\s*$/u', (string) ($press['period'] ?? ''), $p) || ! isset(self::MONTHS[mb_strtolower($p[1], 'UTF-8')])) {
            throw new RuntimeException('TÜİK bülten dönemi anlaşılamadı: '.($press['period'] ?? '-'));
        }
        $month = CarbonImmutable::create((int) $p[2], self::MONTHS[mb_strtolower($p[1], 'UTF-8')], 1);

        $text = html_entity_decode(strip_tags((string) ($press['content'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        if (! preg_match('/on iki aylık ortalamalara göre\s*%\s*([0-9]{1,3},[0-9]{1,2})\s*artış/iu', $text, $r)) {
            throw new RuntimeException('TÜİK bülteninde on iki aylık ortalama oranı bulunamadı.');
        }
        $rate = (float) str_replace(',', '.', $r[1]);
        if ($rate <= 0 || $rate > 999) {
            throw new RuntimeException('TÜİK oranı geçersiz: '.$r[1]);
        }

        $published = CarbonImmutable::parse((string) ($press['date'] ?? ''), 'Europe/Istanbul')->startOfDay();

        return ['rate' => $rate, 'bulletin_month' => $month, 'published_on' => $published];
    }

    /** Ana sayfadaki yedek ayarları da güncel tutar (ay başında yeni oran çıkana kadar son oran görünür). */
    private function syncHomeSettings(RentPeriodRate $rate): void
    {
        $values = [
            'rent_increase_rate' => (float) $rate->rate,
            'rent_increase_period' => $this->label(CarbonImmutable::parse($rate->period)),
            'rent_increase_updated_at' => CarbonImmutable::parse($rate->published_on)->toDateString(),
        ];
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            Setting::clearCache($key);
        }
    }

    private function label(CarbonImmutable $date): string
    {
        return $date->locale('tr')->translatedFormat('F Y');
    }
}
