<?php

use App\Models\Listing;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('listings:lifecycle')->dailyAt('03:10')->timezone('Europe/Istanbul')
    ->name('listing-lifecycle')->withoutOverlapping(1440);

// 7 günü dolan danışmanlık taleplerini "Süresi doldu" olarak işaretler (eşleşen/eşleşmeyen aynı).
Schedule::call(fn () => app(\App\Services\ConsultantMembershipService::class)->expireRequests())
    ->hourly()->name('consultant-requests-expire')->withoutOverlapping(60);

Artisan::command('mobile-drafts:key {email} {--name=Telefon} {--revoke}', function (): void {
    $user = \App\Models\User::where('email', $this->argument('email'))->firstOrFail();
    $name = (string) $this->option('name');
    \Illuminate\Support\Facades\DB::table('mobile_draft_tokens')->where('user_id', $user->id)->where('name', $name)->delete();
    if ($this->option('revoke')) {
        $this->info('Cihazın taslak aktarım anahtarı iptal edildi.');
        return;
    }
    $token = bin2hex(random_bytes(32));
    \Illuminate\Support\Facades\DB::table('mobile_draft_tokens')->insert([
        'user_id' => $user->id, 'name' => $name, 'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->info('Yalnızca bu hesabın taslak aktarımı için anahtar (bir kez gösterilir):');
    $this->line($token);
})->purpose('Cihaza özel taslak aktarım anahtarı oluşturur veya iptal eder; yayın/EİDS yetkisi vermez.');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    Listing::query()
        ->where('is_active', true)
        ->whereHas('eidsVerification', fn ($query) => $query->whereNotNull('expires_at')->where('expires_at', '<=', now()))
        ->eachById(fn (Listing $listing) => $listing->update(['is_active' => false, 'publication_status' => 'expired']));
})->hourly()->name('expire-eids-listings')->withoutOverlapping();

// Kira artış oranı: TÜİK TÜFE bülteni her ayın 3'ü (hafta sonu/tatilse ilk iş günü) 10:00'da çıkar.
// Ayın 3-10'u arası 10:00-11:55 her 5 dakikada, sonra 18:10'a kadar saat başı bakar.
// O ayın oranı kaydedildiği anda TÜİK'e hiç gitmeden durur.
Schedule::command('rent:sync-tuik')
    ->cron('*/5 10-11 3-10 * *')
    ->timezone('Europe/Istanbul')
    ->name('rent-rate-tuik-morning')
    ->withoutOverlapping(10)
    ->runInBackground();
Schedule::command('rent:sync-tuik')
    ->cron('10 12-18 3-10 * *')
    ->timezone('Europe/Istanbul')
    ->name('rent-rate-tuik')
    ->withoutOverlapping(30)
    ->runInBackground();

// Otomatik haber: Salı ve Cuma 10:00 (Türkiye saati). Kapatmak için Setting auto_news_enabled=false.
Schedule::command('news:auto')
    ->days([2, 5])
    ->at('10:00')
    ->timezone('Europe/Istanbul')
    ->name('auto-news')
    ->withoutOverlapping(30)
    ->runInBackground();

// WhatsApp Durum: ayarlı saatlerde (varsayılan 09:00 ve 19:00, Türkiye saati) ilan paylaşır.
// Komut her 5 dakikada bakar; her saat dilimi günde bir kez çalışır. Ayarlar: Admin > Sistem > WhatsApp Durum Paylaşımı.
Schedule::command('whatsapp:status')
    ->everyFiveMinutes()
    ->name('whatsapp-status')
    ->withoutOverlapping(30)
    ->runInBackground();

// Özel gün videoları: Cuma için Perşembe 18:00, bayram/Ramazan 08:00, kandil 17:00, resmî bayram 12:00 (Türkiye saati).
// Ayarlar: Admin > Sistem > Özel Gün Videoları. Her gün bir kez paylaşılır.
Schedule::command('greetings:run')
    ->everyFiveMinutes()
    ->name('special-day-videos')
    ->withoutOverlapping(60)
    ->runInBackground();
