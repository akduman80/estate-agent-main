<?php

namespace App\Support\Seo;

use App\Models\Listing;
use App\Models\Post;
use App\Models\Setting;
use App\Support\SeoLandings;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * ZİYADE EMLAK Dahili SEO ve AI Hazırlık Puanı.
 *
 * Bu, OpenAI, Google veya başka bir firmanın resmî puanı değildir. Her puan, aşağıdaki
 * testlerden gelir ve sitenin kendi kodu ile veritabanından SALT OKUNUR hesaplanır.
 * Ölçülemeyen testler (ör. PageSpeed bağlantısı yokken mobil performans) puana katılmaz;
 * "veri yok" olarak gösterilir ve toplamın tavanından düşülür.
 */
class SeoAudit
{
    public const STATUS_PASS = 'pass';
    public const STATUS_WARN = 'warn';
    public const STATUS_FAIL = 'fail';
    public const STATUS_NO_DATA = 'no_data';

    /** Başlangıç ağırlıkları (toplam 100). */
    public const WEIGHTS = [
        'technical' => ['Teknik SEO', 20],
        'indexing' => ['İndekslenebilirlik', 15],
        'structured' => ['Yapılandırılmış veri', 15],
        'content' => ['İçerik kalitesi ve kapsamı', 15],
        'local' => ['Yerel SEO', 10],
        'bots' => ['Bot erişimi', 10],
        'mobile' => ['Mobil performans', 10],
        'brand' => ['Marka bilgi tutarlılığı', 5],
    ];

    private ?RobotsTxt $robots = null;

    /**
     * @return array{score:int, measurable:int, categories: array<string, array{label:string, weight:int, earned:float, measurable:float, checks: array<int, array{label:string, status:string, detail:string, points:float, max:float}>}>}
     */
    public function run(): array
    {
        $categories = [];
        foreach (self::WEIGHTS as $key => [$label, $weight]) {
            $checks = $this->{$key}();
            $totalMax = array_sum(array_column($checks, 'max')) ?: 1;
            $scale = $weight / $totalMax;
            $earned = 0.0;
            $measurable = 0.0;
            foreach ($checks as &$check) {
                $check['max'] = round($check['max'] * $scale, 2);
                $check['points'] = round($check['points'] * $scale, 2);
                if ($check['status'] !== self::STATUS_NO_DATA) {
                    $earned += $check['points'];
                    $measurable += $check['max'];
                }
            }
            unset($check);
            $categories[$key] = compact('label', 'weight', 'earned', 'measurable', 'checks');
        }

        return [
            'score' => (int) round(array_sum(array_column($categories, 'earned'))),
            'measurable' => (int) round(array_sum(array_column($categories, 'measurable'))),
            'categories' => $categories,
        ];
    }

    /** İlan bazında eksikler (yalnızca yayındaki, herkese açık ilanlar). */
    public function listingIssues(int $limit = 25): array
    {
        try {
            return Listing::query()->published()->withCount('images')->latest()->limit(500)
                ->get(['id', 'slug', 'title', 'description', 'price', 'square_meters', 'district_id', 'city_id', 'created_at'])
                ->map(function (Listing $listing) {
                    $issues = array_values(array_filter([
                        mb_strlen(trim(strip_tags((string) $listing->description))) < 150 ? 'Açıklama 150 karakterden kısa' : null,
                        $listing->images_count < 3 ? 'Fotoğraf sayısı 3\'ten az' : null,
                        ! is_numeric($listing->price) || (float) $listing->price <= 0 ? 'Fiyat yok' : null,
                        blank($listing->district_id) ? 'İlçe bilgisi yok' : null,
                        mb_strlen((string) $listing->title) > 70 ? 'Başlık 70 karakterden uzun (aramada kesilebilir)' : null,
                    ]));

                    return ['id' => $listing->id, 'title' => $listing->title, 'url' => route('listings.show', $listing->slug), 'issues' => $issues];
                })
                ->filter(fn ($row) => $row['issues'] !== [])
                ->take($limit)->values()->all();
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /** Bot erişim tablosu: robots.txt kurallarına göre. CDN/güvenlik duvarı buradan ölçülemez. */
    public function botAccess(): array
    {
        $robots = $this->robots();
        $rows = [];
        foreach (config('seo.search_bots', []) as $bot => $purpose) {
            $rows[] = ['bot' => $bot, 'purpose' => $purpose, 'kind' => 'Arama', 'allowed' => $robots->allows($bot, '/ilanlar'), 'admin_blocked' => ! $robots->allows($bot, '/admin')];
        }
        foreach (config('seo.training_bots', []) as $bot => $purpose) {
            $rows[] = ['bot' => $bot, 'purpose' => $purpose, 'kind' => 'Eğitim', 'allowed' => $robots->allows($bot, '/ilanlar'), 'admin_blocked' => ! $robots->allows($bot, '/admin')];
        }

        return $rows;
    }

    private function technical(): array
    {
        $layout = $this->view('components/layouts/modern.blade.php');

        return [
            $this->check('Sayfa başlığı ve meta açıklaması tüm sayfalarda üretiliyor', str_contains($layout, '<title>') && str_contains($layout, 'name="description"'), 4),
            $this->check('Canonical adres etiketi var', str_contains($layout, 'rel="canonical"'), 4),
            $this->check('Open Graph ve Twitter paylaşım etiketleri var', str_contains($layout, 'og:title') && str_contains($layout, 'twitter:card'), 4),
            $this->check('Otomatik XML site haritası (/sitemap.xml)', Route::has('sitemap'), 4),
            $this->check('Site haritasında ilan fotoğrafları (görsel sitemap)', str_contains($this->file(app_path('Http/Controllers/SitemapController.php')), 'image:image'), 2),
            $this->check('robots.txt site haritasını gösteriyor', $this->robots()->sitemaps() !== [], 2),
        ];
    }

    private function indexing(): array
    {
        $robots = $this->robots();
        $privateBlocked = collect(['/admin', '/portal', '/hesap', '/eids/', '/api/'])->every(fn ($path) => ! $robots->allows('Googlebot', $path));
        $publicOpen = collect(['/', '/ilanlar', '/emlak/osmaniye', '/haberler', '/projeler'])->every(fn ($path) => $robots->allows('Googlebot', $path));

        $published = $this->safe(fn () => Listing::query()->published()->count());
        $withoutSlug = $this->safe(fn () => Listing::query()->published()->where(fn ($q) => $q->whereNull('slug')->orWhere('slug', ''))->count());

        return [
            $this->check('Yönetim paneli, üye alanı, EİDS ve API adresleri arama motorlarına kapalı', $privateBlocked, 5),
            $this->check('Herkese açık sayfalar arama motorlarına açık', $publicOpen, 5),
            $published === null
                ? $this->noData('Yayındaki ilanların adresi (slug) var', 'Veritabanı okunamadı', 3)
                : $this->check('Yayındaki ilanların adresi (slug) var', $withoutSlug === 0, 3, $published.' yayındaki ilan, '.$withoutSlug.' tanesinde adres eksik'),
            $this->noData('Google\'da indekslenen sayfa sayısı', 'Google Search Console bağlı değil', 2),
        ];
    }

    private function structured(): array
    {
        return [
            $this->check('Ana sayfada RealEstateAgent ve WebSite şeması', str_contains($this->view('components/layouts/modern.blade.php'), 'RealEstateAgent'), 4),
            $this->check('İlan sayfasında RealEstateListing + Offer şeması', str_contains($this->view('listings/show.blade.php'), 'RealEstateListing'), 4),
            $this->check('İlan sayfasında BreadcrumbList', str_contains($this->view('listings/show.blade.php'), 'BreadcrumbList'), 2),
            $this->check('Bölge sayfalarında CollectionPage + ItemList şeması', str_contains($this->view('listings/index.blade.php'), 'ItemList'), 3),
            $this->check('Haber sayfasında NewsArticle şeması', str_contains($this->view('blogs/show.blade.php'), 'NewsArticle'), 2),
            $this->check('Sık sorulan sorular (FAQPage) sayfası', Route::has('seo.faq'), 2, null, self::STATUS_WARN),
        ];
    }

    private function content(): array
    {
        $published = $this->safe(fn () => Listing::query()->published()->count());
        if (! $published) {
            return [
                $this->noData('İlan açıklamaları yeterince ayrıntılı', 'Yayında ilan yok veya veritabanı okunamadı', 5),
                $this->noData('İlanlarda en az 3 fotoğraf var', 'Yayında ilan yok veya veritabanı okunamadı', 5),
                $this->haberCheck(),
            ];
        }
        $longDescription = $this->safe(fn () => Listing::query()->published()->get(['id', 'description'])
            ->filter(fn ($listing) => mb_strlen(trim(strip_tags((string) $listing->description))) >= 150)->count()) ?? 0;
        $withPhotos = $this->safe(fn () => Listing::query()->published()->has('images', '>=', 3)->count()) ?? 0;

        return [
            $this->ratio('İlan açıklamaları en az 150 karakter', $longDescription, $published, 5),
            $this->ratio('İlanlarda en az 3 fotoğraf var', $withPhotos, $published, 5),
            $this->haberCheck(),
        ];
    }

    private function haberCheck(): array
    {
        $recent = $this->safe(fn () => Post::query()->where('status', 'published')->where('created_at', '>=', now()->subDays(30))->count());

        return $recent === null
            ? $this->noData('Son 30 günde yayımlanan haber/rehber', 'Veritabanı okunamadı', 5)
            : $this->check('Son 30 günde yayımlanan haber/rehber', $recent >= 4, 5, $recent.' içerik', $recent > 0 ? self::STATUS_WARN : self::STATUS_FAIL);
    }

    private function local(): array
    {
        $landings = $this->safe(fn () => SeoLandings::available()->count());
        $districts = $this->safe(fn () => SeoLandings::available()->pluck('district')->filter()->unique()->count());

        return [
            $landings === null
                ? $this->noData('Osmaniye bölge/tür açılış sayfaları', 'Veritabanı okunamadı', 4)
                : $this->check('Osmaniye bölge/tür açılış sayfaları (yalnızca ilanı olanlar)', $landings > 0, 4, $landings.' sayfa'),
            $districts === null
                ? $this->noData('İlçe kapsamı', 'Veritabanı okunamadı', 3)
                : $this->ratio('İlanı olan ilçe sayısı', $districts, count(SeoLandings::DISTRICTS), 3),
            $this->check('Adres, telefon ve e-posta ana sayfa şemasında', str_contains($this->view('components/layouts/modern.blade.php'), 'PostalAddress'), 2),
            $this->noData('Google İşletme Profili ile ad/adres/telefon uyumu', 'Google İşletme Profili bağlı değil', 1),
        ];
    }

    private function bots(): array
    {
        $rows = collect($this->botAccess())->where('kind', 'Arama');
        $allowed = $rows->where('allowed', true)->count();

        return [
            $this->ratio('Arama ve yapay zekâ arama botlarına robots.txt izni', $allowed, $rows->count(), 6),
            $this->check('/llms.txt özeti yayında (isteğe bağlı, zorunlu standart değil)', Route::has('seo.llms') && config('seo.enabled'), 2, null, self::STATUS_WARN),
            $this->noData('Cloudflare / güvenlik duvarı botları engellemiyor', 'Sunucu dışından test gerekir; buradan ölçülemez', 2),
        ];
    }

    private function mobile(): array
    {
        return [
            $this->check('Mobil görünüm (viewport) etiketi var', str_contains($this->view('components/layouts/modern.blade.php'), 'name="viewport"'), 2),
            $this->noData('Core Web Vitals (LCP, INP, CLS)', 'PageSpeed Insights bağlı değil', 8),
        ];
    }

    private function brand(): array
    {
        $phone = preg_replace('/\D/', '', (string) Setting::get('site_phone', '0530 360 77 69'));
        $email = strtolower((string) Setting::get('site_email', 'info@zydemlak.com'));

        return [
            $this->check('Site ayarındaki telefon 0530 360 77 69', str_ends_with($phone, '5303607769'), 3, 'Ayar: '.Setting::get('site_phone', '0530 360 77 69')),
            $this->check('Site ayarındaki e-posta info@zydemlak.com', $email === 'info@zydemlak.com', 2, 'Ayar: '.$email),
        ];
    }

    // ---- yardımcılar ----

    private function check(string $label, bool $ok, float $max, ?string $detail = null, string $failStatus = self::STATUS_FAIL): array
    {
        return ['label' => $label, 'status' => $ok ? self::STATUS_PASS : $failStatus, 'detail' => $detail ?? ($ok ? 'Tamam' : 'Eksik'), 'points' => $ok ? $max : 0, 'max' => $max];
    }

    private function ratio(string $label, int $part, int $total, float $max): array
    {
        if ($total <= 0) {
            return $this->noData($label, 'Ölçülecek kayıt yok', $max);
        }
        $rate = $part / $total;

        return [
            'label' => $label,
            'status' => $rate >= 0.9 ? self::STATUS_PASS : ($rate >= 0.5 ? self::STATUS_WARN : self::STATUS_FAIL),
            'detail' => $part.' / '.$total.' (%'.(int) round($rate * 100).')',
            'points' => round($max * $rate, 2),
            'max' => $max,
        ];
    }

    private function noData(string $label, string $reason, float $max): array
    {
        return ['label' => $label, 'status' => self::STATUS_NO_DATA, 'detail' => 'Veri yok: '.$reason, 'points' => 0, 'max' => $max];
    }

    private function robots(): RobotsTxt
    {
        return $this->robots ??= RobotsTxt::fromPublic();
    }

    private function view(string $relative): string
    {
        return $this->file(resource_path('views/'.$relative));
    }

    private function file(string $path): string
    {
        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    private function safe(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
