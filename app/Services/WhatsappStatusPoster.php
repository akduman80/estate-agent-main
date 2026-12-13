<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Yayındaki ilanları WhatsApp Durum'da (status) sırayla paylaşır.
 * - Sadece yayında + EİDS'i geçerli ilanlar (Listing::published) seçilir; satılan/pasif/süresi dolan ilan otomatik düşer.
 * - Hiç paylaşılmamış ilanlar önce (en yeni önce), sonra en uzun süredir paylaşılmayanlar.
 * - Aynı gün aynı ilan iki kez paylaşılmaz.
 * EİDS, OTP ve ilan verisine yazmaz; yalnız whatsapp_status_shares tablosuna kayıt düşer.
 */
class WhatsappStatusPoster
{
    public function __construct(private EvolutionClient $client, private ListingSocialPreview $preview) {}

    public static function settings(): array
    {
        return [
            'enabled' => (bool) Setting::get('wa_status_enabled', false),
            'slots' => array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('wa_status_slots', '09:00,19:00'))), fn ($s) => preg_match('/^\d{2}:\d{2}$/', $s))),
            'per_slot' => max(1, min(5, (int) Setting::get('wa_status_per_slot', 2))),
            'only_own' => (bool) Setting::get('wa_status_only_own', false),
            'mode' => in_array(Setting::get('wa_status_mode', 'image'), ['image', 'text'], true) ? Setting::get('wa_status_mode', 'image') : 'image',
        ];
    }

    public static function saveSettings(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => 'wa_status_'.$key], ['value' => $value]);
            Setting::clearCache('wa_status_'.$key);
        }
    }

    /** Sıradaki ilanlar (önizleme ve paylaşım için). */
    public function queue(int $limit = 10): Collection
    {
        $settings = self::settings();
        $today = now('Europe/Istanbul')->toDateString();
        $sharedToday = WhatsappStatusShare::where('shared_on', $today)->whereIn('status', ['accepted', 'sending', 'uncertain'])->pluck('listing_id')->all();
        $lastShared = WhatsappStatusShare::whereIn('status', ['accepted', 'uncertain'])
            ->selectRaw('listing_id, MAX(created_at) as last_at')->groupBy('listing_id')->pluck('last_at', 'listing_id');

        return Listing::query()->published()
            ->with('images')
            ->when($settings['only_own'], fn ($q) => $q->whereIn('user_id', $this->ownUserIds()))
            ->whereNotIn('id', $sharedToday ?: [0])
            ->get()
            ->sortBy(fn (Listing $l) => isset($lastShared[$l->id])
                ? '1-'.$lastShared[$l->id]
                : '0-'.str_pad((string) (PHP_INT_MAX - ($l->created_at?->timestamp ?? 0)), 20, '0', STR_PAD_LEFT))
            ->take($limit)
            ->values();
    }

    /** Bir saat dilimi için paylaşım yapar. Aynı dilim aynı gün iki kez çalışmaz. */
    public function runSlot(string $slot): int
    {
        $settings = self::settings();
        $today = now('Europe/Istanbul')->toDateString();
        $done = WhatsappStatusShare::where('shared_on', $today)->where('slot', $slot)->where('is_test', false)->count();
        $count = 0;
        foreach ($this->queue(max(0, $settings['per_slot'] - $done)) as $listing) {
            if ($this->post($listing, $slot, false)) {
                $count++;
                sleep(20); // art arda gönderimi yumuşat
            }
        }

        return $count;
    }

    public function post(Listing $listing, ?string $slot, bool $isTest): bool
    {
        $share = WhatsappStatusShare::create([
            'listing_id' => $listing->id, 'slot' => $slot, 'is_test' => $isTest,
            'shared_on' => now('Europe/Istanbul')->toDateString(), 'status' => 'sending',
        ]);
        $caption = $this->caption($listing);
        $mode = self::settings()['mode'];

        try {
            $payload = ['type' => 'text', 'content' => $caption, 'backgroundColor' => '#0f1f4d', 'font' => 1, 'allContacts' => true];
            if ($mode === 'image') {
                $image = $this->preview->image($listing);
                $payload = ['type' => 'image', 'content' => $image['url'], 'caption' => $caption, 'allContacts' => true];
            }
            $path = '/message/sendStatus/'.$this->client->instancePath();
            $response = $this->client->request('POST', $path, $payload);
            if ($response->status() === 400) {
                // Evolution v1 gövdeyi statusMessage içinde bekler.
                $response = $this->client->request('POST', $path, ['statusMessage' => $payload]);
            }
            if ($response->successful()) {
                $id = $response->json('key.id');
                $accepted = is_string($id) && $id !== '' && $response->json('key.remoteJid') === 'status@broadcast';
                $share->update([
                    'status' => $accepted ? 'accepted' : 'uncertain',
                    'provider_id' => is_string($id) ? substr($id, 0, 200) : null,
                    'error_code' => $accepted ? null : 'unconfirmed_status_response',
                ]);

                return $accepted;
            }
            $share->update(['status' => 'failed', 'error_code' => 'http_'.$response->status()]);
        } catch (\LogicException) {
            $share->update(['status' => 'failed', 'error_code' => 'configuration']);
        } catch (\Throwable $exception) {
            report($exception);
            $share->update(['status' => 'uncertain', 'error_code' => Str::limit(class_basename($exception), 60, '')]);
        }

        return false;
    }

    public function caption(Listing $listing): string
    {
        $place = collect([$listing->district_name, $listing->city_name])->filter()->unique()->implode(', ');
        $price = is_numeric($listing->price) && (float) $listing->price > 0
            ? number_format((float) $listing->price, 0, ',', '.').' '.($listing->currency === 'TRY' || blank($listing->currency) ? 'TL' : $listing->currency)
            : null;
        $type = trim(($listing->type ?? '').' '.($listing->category ?? ''));

        return implode("\n", array_filter([
            '🏡 '.Str::limit(Str::squish((string) $listing->title), 90),
            $type !== '' ? '🏷️ '.$type : null,
            $place !== '' ? '📍 '.$place : null,
            $price ? '💰 '.$price : null,
            '👉 '.$this->preview->url('listings.show', ['listing' => $listing->slug]),
            '☎️ 0530 360 77 69 · ZYDEMLAK',
        ]));
    }

    private function ownUserIds(): array
    {
        return User::whereIn('role', ['supervisor'])->pluck('id')->all();
    }
}
