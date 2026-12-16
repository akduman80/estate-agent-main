<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Support\Seo\SeoAudit;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * SEO ve Yapay Zekâ Görünürlük Merkezi PRO.
 * Yalnızca okur: ilanlara, EİDS'e, WhatsApp'a veya diğer entegrasyonlara yazmaz.
 * SEO_CENTER_ENABLED=false ile kapatılır.
 */
class SeoCenter extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass-circle';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'SEO ve Yapay Zekâ Merkezi';
    protected static ?string $title = 'SEO ve Yapay Zekâ Görünürlük Merkezi PRO';
    protected static ?string $slug = 'seo-merkezi';
    protected static string $view = 'filament.pages.seo-center';

    public static function canAccess(): bool
    {
        return config('seo.enabled') && auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function seoReport(): array
    {
        return Cache::remember('seo.center.report.v1', now()->addMinutes(10), fn () => [
            'audit' => app(SeoAudit::class)->run(),
            'bots' => app(SeoAudit::class)->botAccess(),
            'listings' => app(SeoAudit::class)->listingIssues(),
            'checked_at' => now('Europe/Istanbul')->format('d.m.Y H:i'),
        ]);
    }

    public function recalculate(): void
    {
        abort_unless(static::canAccess(), 403);
        $key = 'seo-center:refresh:'.auth()->id();
        abort_if(RateLimiter::tooManyAttempts($key, 6), 429);
        RateLimiter::hit($key, 60);
        Cache::forget('seo.center.report.v1');
    }

    /** Dış servisler: henüz bağlanmadı. Bağlamak kullanıcı onayı ve hesap yetkisi ister. */
    public function integrations(): array
    {
        return [
            ['name' => 'Google Search Console', 'gives' => 'Gösterim, tıklama, indekslenen sayfalar', 'cost' => 'Ücretsiz'],
            ['name' => 'Google Analytics 4', 'gives' => 'Ziyaretçi, yapay zekâ sitelerinden gelen ziyaret, dönüşüm', 'cost' => 'Ücretsiz (çerez onayı gerekir)'],
            ['name' => 'Bing Webmaster Tools', 'gives' => 'Bing ve Copilot gösterimleri', 'cost' => 'Ücretsiz'],
            ['name' => 'Google PageSpeed Insights', 'gives' => 'Mobil hız ve Core Web Vitals', 'cost' => 'Ücretsiz (API anahtarı)'],
            ['name' => 'Google İşletme Profili', 'gives' => 'Haritalarda ad/adres/telefon uyumu', 'cost' => 'Ücretsiz'],
            ['name' => 'IndexNow', 'gives' => 'Yeni ilanları Bing/Yandex\'e anında bildirme', 'cost' => 'Ücretsiz'],
            ['name' => 'Yapay zekâ API testleri', 'gives' => 'Marka adının yapay zekâ cevaplarında geçme oranı', 'cost' => 'Ücretli, varsayılan kapalı'],
        ];
    }
}
