<?php

namespace App\Services\Greetings;

use App\Models\Setting;
use App\Services\EvolutionClient;
use App\Services\WhatsappStatusPoster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cuma, bayram, kandil ve resmî bayram videolarını üretir ve WhatsApp Durum, Instagram (Reels) ve
 * Facebook Sayfası'nda paylaşır. Her özel gün kaydı bir kez paylaşılır (Setting greeting_done:*).
 */
class GreetingPublisher
{
    public function __construct(private SpecialDays $days, private GreetingVideoRenderer $renderer) {}

    public static function settings(): array
    {
        return [
            'enabled' => (bool) Setting::get('greetings_enabled', false),
            'whatsapp' => (bool) Setting::get('greetings_whatsapp', true),
            'instagram' => (bool) Setting::get('greetings_instagram', false),
            'facebook' => (bool) Setting::get('greetings_facebook', false),
            'instagram_user_id' => (string) Setting::get('instagram_user_id', ''),
            'facebook_page_id' => (string) Setting::get('facebook_page_id', ''),
            'has_instagram_token' => filled(Setting::getSecret('instagram_access_token')),
            'has_facebook_token' => filled(Setting::getSecret('facebook_page_token')),
        ];
    }

    public static function saveSettings(array $values, ?string $instagramToken = null, ?string $facebookToken = null): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            Setting::clearCache($key);
        }
        foreach (['instagram_access_token' => $instagramToken, 'facebook_page_token' => $facebookToken] as $key => $token) {
            if (filled($token)) {
                Setting::updateOrCreate(['key' => $key], ['value' => Crypt::encryptString(trim($token))]);
                Setting::clearCache($key);
            }
        }
    }

    /** Zamanı gelmiş ve henüz paylaşılmamış özel günleri paylaşır. */
    public function runDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Europe/Istanbul');
        $results = [];
        foreach ($this->days->on($now->startOfDay()) as $day) {
            $at = $now->setTimeFromTimeString($day['time']);
            if ($now->lt($at) || $now->gte($at->addMinutes(90)) || $this->isDone($day['key'])) {
                continue;
            }
            $results[$day['key']] = $this->publish($day);
        }

        return $results;
    }

    public function preview(array $day): string
    {
        return $this->renderAndStore($day, 'onizleme')['video'];
    }

    public function publish(array $day): array
    {
        $this->markDone($day['key']); // aynı günün iki kez paylaşılmasını önlemek için önce işaretle
        $settings = self::settings();
        $result = ['title' => $day['title'], 'date' => $day['date'], 'at' => now('Europe/Istanbul')->format('d.m.Y H:i')];

        try {
            $media = $this->renderAndStore($day, 'video');
            $url = $media['video'];
            $result['video'] = $url;
            $result['image'] = $media['image'];
        } catch (\Throwable $exception) {
            report($exception);
            $result['error'] = 'video: '.$exception->getMessage();
            $this->log($result);

            return $result;
        }

        $caption = $this->caption($day);
        foreach (['whatsapp', 'instagram', 'facebook'] as $channel) {
            if (! $settings[$channel]) {
                continue;
            }
            try {
                $result[$channel] = match ($channel) {
                    'whatsapp' => $this->whatsapp($media['image'], $caption),
                    'instagram' => $this->instagram($url, $caption),
                    'facebook' => $this->facebook($url, $caption),
                };
            } catch (\Throwable $exception) {
                report($exception);
                $result[$channel] = 'hata: '.Str::limit($exception->getMessage(), 160);
            }
        }
        $this->log($result);

        return $result;
    }

    public function caption(array $day): string
    {
        $tags = match ($day['type']) {
            'cuma' => '#hayırlıcumalar #cuma',
            'kandil' => '#kandil #hayırlıkandiller',
            'ramazan' => '#ramazan #hayırlıramazanlar',
            'ramazan_bayrami' => '#ramazanbayramı #bayram',
            'kurban_bayrami' => '#kurbanbayramı #bayram',
            default => '#bayram',
        };

        return $day['title']."\n".$day['message']."\n\nZiyade Emlak · 0530 360 77 69\nwww.zydemlak.com\n\n#osmaniye #ziyadeemlak #zydemlak ".$tags;
    }

    public function log(array $entry): void
    {
        $log = (array) Setting::get('greetings_log', []);
        array_unshift($log, $entry);
        Setting::updateOrCreate(['key' => 'greetings_log'], ['value' => array_slice($log, 0, 30)]);
        Setting::clearCache('greetings_log');
    }

    /** @return array{video: string, image: string} */
    private function renderAndStore(array $day, string $prefix): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zydv');
        $still = $tmp === false ? false : $tmp.'.jpg';
        if ($tmp === false) {
            throw new RuntimeException('Geçici video dosyası oluşturulamadı.');
        }
        try {
            $this->renderer->render($day, $tmp);
            $this->renderer->still($tmp, $still);
            $disk = Storage::disk(config('news_video.disk', 'public'));
            $base = 'ozel-gun-'.$prefix.'-'.$day['date'].'-'.Str::slug($day['type']).'-'.Str::lower(Str::random(6));

            return [
                'video' => $this->store($disk, $base.'.mp4', $tmp, 'video/mp4'),
                'image' => $this->store($disk, $base.'.jpg', $still, 'image/jpeg'),
            ];
        } finally {
            @unlink($tmp);
            @unlink($still);
        }
    }

    private function store($disk, string $path, string $file, string $type): string
    {
        $stream = fopen($file, 'rb');
        try {
            if (! $disk->put($path, $stream, ['visibility' => 'public', 'ContentType' => $type])) {
                throw new RuntimeException('Dosya kaydedilemedi.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $url = $disk->url($path);
        if (str_starts_with($url, '/')) {
            $origin = config('app.url') ?: config('whatsapp.site_url');
            $url = rtrim($origin, '/').$url;
        }

        return $url;
    }

    // Evolution 2.3.7 Durum videolarını alıcılara dağıtmıyor (17.12.2026'da iki kez denendi, 0 görüntüleme);
    // resim Durum'ları dağıtılıyor. Bu yüzden WhatsApp'ta videonun tebrik karesi resim olarak paylaşılır.
    private function whatsapp(string $url, string $caption): string
    {
        $client = app(EvolutionClient::class);
        if ($client->state() !== 'open') {
            return 'bağlı değil';
        }

        // İlan paylaşımlarıyla aynı kilit: iki büyük Durum gönderimi aynı anda Evolution'a yüklenmez.
        return Cache::lock('whatsapp-status:send', 420)->block(900, function () use ($client, $url, $caption): string {
            // İlan Durum'larıyla aynı kitle: rehberde kayıtlı tüm kişiler, gizlilik doğrulanmış olmalı.
            $audience = app(WhatsappStatusPoster::class)->listingStatusAudience();
            if (! $audience['privacy_verified']) {
                return 'WhatsApp Durum gizliliği doğrulanamadı';
            }
            if ($audience['statusJidList'] === []) {
                return 'WhatsApp Durum alıcısı bulunamadı';
            }

            $payload = [
                'type' => 'image', 'content' => $url, 'caption' => $caption,
                'allContacts' => false,
                'statusJidList' => WhatsappStatusPoster::withOwner($audience['statusJidList'], $audience['owner_jid'] ?? null),
            ];
            $response = $client->request('POST', '/message/sendStatus/'.$client->instancePath(), $payload, timeout: 300);
            if (! $response->successful()) {
                return 'hata http_'.$response->status();
            }

            $id = $response->json('key.id');

            return is_string($id) && $id !== '' && $response->json('key.remoteJid') === 'status@broadcast'
                ? 'paylaşıldı ('.count($audience['statusJidList']).' kişi)'
                : 'paylaşım doğrulanamadı';
        });
    }

    private function instagram(string $url, string $caption): string
    {
        $userId = (string) Setting::get('instagram_user_id', '');
        $token = Setting::getSecret('instagram_access_token');
        if ($userId === '' || blank($token)) {
            return 'bağlantı ayarlı değil';
        }
        $base = 'https://graph.instagram.com/'.config('services.instagram_graph_version', 'v23.0');
        $create = Http::timeout(60)->asForm()->post("{$base}/{$userId}/media", [
            'media_type' => 'REELS', 'video_url' => $url, 'caption' => Str::limit($caption, 2100, ''), 'share_to_feed' => 'true', 'access_token' => $token,
        ]);
        $containerId = $create->json('id');
        if (! $create->successful() || ! is_string($containerId)) {
            return 'hata (oluşturma) '.Str::limit((string) $create->json('error.message', $create->status()), 120);
        }
        for ($i = 0; $i < 30; $i++) {
            sleep(10);
            $status = Http::timeout(30)->get("{$base}/{$containerId}", ['fields' => 'status_code', 'access_token' => $token])->json('status_code');
            if ($status === 'FINISHED') {
                $publish = Http::timeout(60)->asForm()->post("{$base}/{$userId}/media_publish", ['creation_id' => $containerId, 'access_token' => $token]);

                return $publish->successful() ? 'paylaşıldı' : 'hata (yayın) '.Str::limit((string) $publish->json('error.message', $publish->status()), 120);
            }
            if (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                return 'hata (işleme) '.$status;
            }
        }

        return 'hata (zaman aşımı)';
    }

    private function facebook(string $url, string $caption): string
    {
        $pageId = (string) Setting::get('facebook_page_id', '');
        $token = Setting::getSecret('facebook_page_token');
        if ($pageId === '' || blank($token)) {
            return 'bağlantı ayarlı değil';
        }
        $response = Http::timeout(120)->asForm()->post('https://graph-video.facebook.com/'.config('services.facebook_graph_version', 'v23.0')."/{$pageId}/videos", [
            'file_url' => $url, 'description' => $caption, 'access_token' => $token,
        ]);

        return $response->successful() ? 'paylaşıldı' : 'hata '.Str::limit((string) $response->json('error.message', $response->status()), 120);
    }

    private function isDone(string $key): bool
    {
        return (bool) Setting::get('greeting_done:'.$key, false);
    }

    private function markDone(string $key): void
    {
        Setting::updateOrCreate(['key' => 'greeting_done:'.$key], ['value' => true]);
        Setting::clearCache('greeting_done:'.$key);
    }
}
