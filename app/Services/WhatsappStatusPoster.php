<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
    private const SEND_TIMEOUT_SECONDS = 120;
    public const DEFAULT_MAX_RECIPIENTS = 300;
    private const RECIPIENT_OFFSET_KEY = 'wa_status_recipient_offset';

    public function __construct(private EvolutionClient $client, private ListingSocialPreview $preview) {}

    public static function settings(): array
    {
        return [
            'enabled' => (bool) Setting::get('wa_status_enabled', false),
            'slots' => array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('wa_status_slots', '09:00,19:00'))), fn ($s) => preg_match('/^\d{2}:\d{2}$/', $s))),
            'per_slot' => max(1, min(5, (int) Setting::get('wa_status_per_slot', 2))),
            'max_recipients' => max(1, (int) Setting::get('wa_status_max_recipients', self::DEFAULT_MAX_RECIPIENTS)),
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
        $startOfToday = now('Europe/Istanbul')->startOfDay()->utc();
        $unavailable = WhatsappStatusShare::query()
            ->where(fn ($query) => $query->whereNotNull('scheduled_at')->whereNull('shared_at'))
            ->orWhere('shared_at', '>=', $startOfToday)
            ->orWhere(fn ($query) => $query->where('shared_on', $today)->whereNotNull('status'));
        $lastShared = WhatsappStatusShare::query()
            ->whereNotNull('shared_at')->orWhereIn('status', ['accepted', 'uncertain'])
            ->selectRaw('listing_id, COALESCE(shared_at, updated_at) as last_at')->pluck('last_at', 'listing_id');

        return Listing::query()->published()
            ->with('images')
            ->when($settings['only_own'], fn ($q) => $q->whereIn('user_id', $this->ownUserIds()))
            ->whereNotIn('id', $unavailable->select('listing_id'))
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
        if (! $settings['enabled']) {
            return 0;
        }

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
        $settings = self::settings();
        if (! $isTest && ! $settings['enabled']) {
            return false;
        }

        $now = now('Europe/Istanbul');
        $today = $now->toDateString();
        $share = Cache::lock('whatsapp-status:prepare', 60)->get(function () use ($listing, $slot, $isTest, $now, $today) {
            $share = WhatsappStatusShare::firstOrNew(['listing_id' => $listing->id]);
            if (($share->scheduled_at && ! $share->shared_at)
                || $share->shared_at?->gte($now->copy()->startOfDay()->utc())
                || ($share->status !== null && $share->shared_on?->toDateString() === $today)) {
                return null;
            }

            $share->fill([
                'slot' => $slot, 'is_test' => $isTest, 'shared_on' => $today, 'status' => 'sending',
                'provider_id' => null, 'error_code' => null,
                'created_at' => $now->copy()->utc(), 'updated_at' => $now->copy()->utc(),
            ])->save();

            return $share;
        });
        if (! $share instanceof WhatsappStatusShare) {
            return false;
        }
        try {
            $audience = $this->statusAudience();
        } catch (ConnectionException | LockTimeoutException | \RuntimeException) {
            $share->update(['status' => 'failed', 'error_code' => 'recipient_lookup_failed']);

            return false;
        } catch (\LogicException) {
            $share->update(['status' => 'failed', 'error_code' => 'configuration']);

            return false;
        }

        if ($audience['statusJidList'] === []) {
            $share->update(['status' => 'failed', 'error_code' => 'no_status_recipients']);

            return false;
        }

        try {
            $caption = $this->caption($listing);
            $payload = ['type' => 'text', 'content' => $caption, 'backgroundColor' => '#0f1f4d', 'font' => 1];
            if ($settings['mode'] === 'image') {
                $image = $this->preview->image($listing);
                $payload = ['type' => 'image', 'content' => $image['url'], 'caption' => $caption];
            }
            $payload += ['allContacts' => false] + $audience;
            $path = '/message/sendStatus/'.$this->client->instancePath();
            $response = $this->client->request('POST', $path, $payload, timeout: self::SEND_TIMEOUT_SECONDS);
            if ($response->status() === 400) {
                // Evolution v1 gövdeyi statusMessage içinde bekler.
                $response = $this->client->request('POST', $path, ['statusMessage' => $payload], timeout: self::SEND_TIMEOUT_SECONDS);
            }
            if ($response->successful()) {
                $id = $response->json('key.id');
                $accepted = is_string($id) && $id !== '' && $response->json('key.remoteJid') === 'status@broadcast';
                $share->update([
                    'status' => $accepted ? 'accepted' : 'uncertain',
                    'shared_at' => $accepted ? now()->utc() : $share->shared_at,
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

    /** @return array{statusJidList: list<string>} */
    public function statusAudience(): array
    {
        return ['statusJidList' => $this->statusRecipients(self::settings()['max_recipients'])];
    }

    /** @return list<string> */
    private function statusRecipients(int $limit): array
    {
        $instance = $this->client->instancePath();
        $instances = $this->recipientRows('GET', '/instance/fetchInstances?instanceName='.$instance);
        $account = collect($instances)->first(
            fn (array $row) => (data_get($row, 'name') ?? data_get($row, 'instance.instanceName')) === rawurldecode($instance),
        );
        $owner = data_get($account, 'ownerJid') ?? data_get($account, 'instance.ownerJid') ?? data_get($account, 'instance.owner');
        if (! is_string($owner) || ! preg_match('/^(\d+)(?::\d+)?@s\.whatsapp\.net$/D', $owner, $match)) {
            throw new \RuntimeException('WhatsApp instance owner unavailable');
        }
        $ownerJid = $match[1].'@s.whatsapp.net';

        $chats = collect($this->recipientRows('POST', '/chat/findChats/'.$instance))
            ->sortByDesc(static function (array $chat): int {
                $timestamp = data_get($chat, 'lastMessage.messageTimestamp') ?? ($chat['updatedAt'] ?? null);

                return is_numeric($timestamp) ? (int) $timestamp : (is_string($timestamp) ? (strtotime($timestamp) ?: 0) : 0);
            });

        $personalJids = static fn (Collection $rows): Collection => $rows->pluck('remoteJid')
            ->filter(static fn ($jid) => is_string($jid) && $jid !== $ownerJid && preg_match('/^\d+@s\.whatsapp\.net$/D', $jid))
            ->uniqueStrict();

        $recipients = $personalJids($chats);
        if ($recipients->count() < $limit) {
            $contacts = collect($this->recipientRows('POST', '/chat/findContacts/'.$instance))
                ->reject(static fn (array $contact) => ($contact['isSaved'] ?? null) === false);
            $contactJids = $personalJids($contacts);
            if ($recipients->isEmpty()) {
                return $this->rotateContacts($contactJids, $limit);
            }

            $recipients = $recipients->concat($contactJids)->uniqueStrict();
        }

        return $recipients->take($limit)->values()->all();
    }

    /** @return list<string> */
    private function rotateContacts(Collection $contacts, int $limit): array
    {
        $contacts = $contacts->sort(SORT_STRING)->values();
        $count = $contacts->count();
        if ($count === 0) {
            return [];
        }

        // Reserve the next batch before sending so overlapping posts cannot pick it twice.
        return Cache::lock('whatsapp-status:recipient-offset', 30)->block(5, function () use ($contacts, $count, $limit): array {
            $storedOffset = Setting::where('key', self::RECIPIENT_OFFSET_KEY)->first()?->value;
            $offset = max(0, (int) $storedOffset) % $count;
            $size = min($limit, $count);
            $batch = $contacts->slice($offset, $size);
            $wrappedCount = $size - $batch->count();

            self::saveSettings(['recipient_offset' => ($offset + $size) % $count]);

            return $batch->concat($contacts->take($wrappedCount))->values()->all();
        });
    }

    private function recipientRows(string $method, string $path): array
    {
        $response = $this->client->request($method, $path);
        $rows = $response->json();
        if (! $response->successful() || ! is_array($rows) || ! array_is_list($rows)) {
            throw new \RuntimeException('Invalid Evolution recipient response');
        }

        return array_filter($rows, 'is_array');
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
