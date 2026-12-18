<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * İlanı "Sosyal Medya" uygulaması üzerinden bağlı tüm hesaplarda (Instagram, Facebook, TikTok,
 * LinkedIn, Threads, Telegram, X…) paylaşır. Uygulamanın adresi ve dış bağlantı anahtarı
 * Yönetim > Sosyal Medya Bağlantısı sayfasından girilir. EİDS ile ilgisi yoktur.
 */
class SosyalMedyaHub
{
    public function __construct(private ListingSocialPreview $preview, private WhatsappStatusPoster $whatsapp) {}

    public static function settings(): array
    {
        return [
            'url' => rtrim((string) Setting::get('sosyal_medya_url', ''), '/'),
            'has_key' => filled(Setting::getSecret('sosyal_medya_api_key')),
        ];
    }

    public static function saveSettings(string $url, ?string $key): void
    {
        Setting::updateOrCreate(['key' => 'sosyal_medya_url'], ['value' => rtrim(trim($url), '/')]);
        Setting::clearCache('sosyal_medya_url');
        if (filled($key)) {
            Setting::putSecret('sosyal_medya_api_key', trim($key));
        }
    }

    public function configured(): bool
    {
        $s = self::settings();

        return $s['url'] !== '' && $s['has_key'];
    }

    /** Uygulamadaki açık hesapları getirir (bağlantı denemesi için). */
    public function accounts(): array
    {
        return $this->request('get', '/dis.php?a=hesaplar')['hesaplar'] ?? [];
    }

    /**
     * İlanı paylaşır. Dönüş: ['hub' => uygulamanın yanıtı veya hata, 'whatsapp' => durum sonucu]
     */
    public function share(Listing $listing, bool $whatsappStatus = true): array
    {
        $result = ['hub' => null, 'hub_error' => null, 'whatsapp' => null];

        if ($this->configured()) {
            try {
                $image = $this->preview->image($listing);
                $result['hub'] = $this->request('post', '/dis.php?a=paylas', [
                    'metin' => $this->whatsapp->caption($listing),
                    'medya_url' => $image['url'],
                ]);
            } catch (Throwable $e) {
                report($e);
                $result['hub_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'Sosyal Medya uygulamasına ulaşılamadı.';
            }
        } else {
            $result['hub_error'] = 'Sosyal Medya uygulaması bağlı değil. Yönetim > Sosyal Medya Bağlantısı sayfasından adres ve anahtarı girin.';
        }

        if ($whatsappStatus) {
            $result['whatsapp'] = $this->whatsappStatus($listing);
        }

        return $result;
    }

    public function status(int $id): array
    {
        return $this->request('get', '/dis.php?a=durum&id='.$id);
    }

    /** Mevcut otomatik WhatsApp Durum sistemiyle (Evolution) ilanı hemen paylaşır. */
    private function whatsappStatus(Listing $listing): array
    {
        try {
            if (! WhatsappStatusPoster::settings()['enabled']) {
                return ['ok' => false, 'message' => 'WhatsApp Durum otomatik paylaşımı kapalı.'];
            }
            if (app(EvolutionClient::class)->state() !== 'open') {
                return ['ok' => false, 'message' => 'WhatsApp bağlı değil.'];
            }
            $ok = $this->whatsapp->post($listing, null, false);

            return ['ok' => $ok, 'message' => $ok ? 'WhatsApp Durum\'da paylaşıldı.' : 'Bu ilan daha önce WhatsApp Durum\'da paylaşılmış veya sırada.'];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => 'WhatsApp Durum paylaşımı yapılamadı.'];
        }
    }

    private function request(string $method, string $path, array $json = []): array
    {
        $s = self::settings();
        $key = Setting::getSecret('sosyal_medya_api_key');
        if ($s['url'] === '' || blank($key)) {
            throw new RuntimeException('Sosyal Medya uygulaması bağlı değil.');
        }
        $http = Http::withHeaders(['X-Api-Anahtar' => $key])->acceptJson()->timeout(90)->connectTimeout(10);
        $response = $method === 'post' ? $http->post($s['url'].$path, $json) : $http->get($s['url'].$path);
        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new RuntimeException(is_array($data) && isset($data['hata']) ? (string) $data['hata'] : 'Sosyal Medya uygulaması yanıt vermedi (HTTP '.$response->status().').');
        }

        return $data;
    }
}
