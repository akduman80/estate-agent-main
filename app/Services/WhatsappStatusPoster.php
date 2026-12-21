<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Yayındaki ilanları WhatsApp Durum'da (status) sırayla paylaşır.
 * - Sadece yayında + EİDS'i geçerli ilanlar (Listing::published) seçilir; satılan/pasif/süresi dolan ilan otomatik düşer.
 * En yeni, daha önce gönderilmemiş ilanlar önce seçilir.
 * EİDS, OTP ve ilan verisine yazmaz; yalnız whatsapp_status_shares tablosuna kayıt düşer.
 */
class WhatsappStatusPoster
{
    // Evolution 2.3.7 sends the status to the full audience in one message.
    private const SEND_TIMEOUT_SECONDS = 300;
    private const NO_RETRY_STATUSES = ['sending', 'accepted', 'uncertain'];
    private const RESHARE_AFTER_DAYS = 3;
    public const DEFAULT_MAX_RECIPIENTS = 300;
    private const RECIPIENT_OFFSET_KEY = 'wa_status_recipient_offset';

    public function __construct(private EvolutionClient $client, private ListingSocialPreview $preview) {}

    public static function settings(): array
    {
        return [
            'enabled' => (bool) Setting::get('wa_status_enabled', false),
            'slots' => array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('wa_status_slots', '09:00,19:00'))), fn ($s) => preg_match('/^\d{2}:\d{2}$/', $s))),
            'per_slot' => max(1, min(5, (int) Setting::get('wa_status_per_slot', 2))),
            'only_own' => (bool) Setting::get('wa_status_only_own', false),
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
        $fresh = $this->freshListings()
            ->with('images')
            ->latest('listings.created_at')
            ->orderByDesc('listings.id')
            ->limit($limit)
            ->get();
        if ($fresh->count() >= $limit) {
            return $fresh;
        }

        // Hiç paylaşılmamış ilan kalmadıysa en uzun süredir paylaşılmayan ilanlar yeniden sıraya girer.
        $cutoff = now('Europe/Istanbul')->startOfDay()->subDays(self::RESHARE_AFTER_DAYS - 1);
        $eligible = WhatsappStatusShare::query()->select('listing_id')
            ->where(fn ($query) => $query->whereNotNull('shared_at')->orWhereIn('status', ['accepted', 'uncertain']))
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'sending'))
            ->where(fn ($query) => $query->whereNull('shared_on')->orWhere('shared_on', '<', $cutoff->toDateString()))
            ->where(fn ($query) => $query->whereNull('shared_at')->orWhere('shared_at', '<', $cutoff->copy()->utc()));
        $lastShared = WhatsappStatusShare::query()->selectRaw('COALESCE(shared_on, shared_at)')
            ->whereColumn('whatsapp_status_shares.listing_id', 'listings.id')->limit(1);
        $rotation = $this->publishedListings()
            ->with('images')
            ->whereIn('listings.id', $eligible)
            ->whereNotIn('listings.id', $fresh->pluck('id')->all())
            ->orderBy($lastShared)
            ->orderBy('listings.id')
            ->limit($limit - $fresh->count())
            ->get();

        return $fresh->concat($rotation)->values();
    }

    /** Yayındaki, hiç paylaşılmamış (ya da yalnızca başarısız denenmiş) ilanlar. */
    private function freshListings(): Builder
    {
        $today = now('Europe/Istanbul')->toDateString();
        $unavailable = WhatsappStatusShare::query()
            ->whereNotNull('listing_id')
            // Elle paylaşım kuyruğunda ayrılmış ama hiç paylaşılmamış kayıtlar otomatik paylaşıma açıktır.
            ->where(fn ($query) => $query->whereNotNull('shared_at')
                ->orWhereIn('status', self::NO_RETRY_STATUSES)
                ->orWhere(fn ($query) => $query->where('shared_on', $today)->whereNotNull('status')));

        return $this->publishedListings()->whereNotIn('listings.id', $unavailable->select('listing_id'));
    }

    private function publishedListings(): Builder
    {
        return Listing::query()->published()
            ->when(self::settings()['only_own'], fn ($q) => $q->whereIn('listings.user_id', $this->ownUserIds()));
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
        $listings = $this->queue(max(0, $settings['per_slot'] - $done));
        if ($done < $settings['per_slot'] && $listings->isEmpty() && Cache::add('whatsapp-status:empty-warned:'.$today.':'.$slot, true, now()->addDay())) {
            Log::warning('WhatsApp listing status queue is empty', ['slot' => $slot]);
        }
        foreach ($listings as $index => $listing) {
            if ($index > 0) {
                sleep(20);
            }
            if ($this->post($listing, $slot, false)) {
                $count++;
            }
        }

        return $count;
    }

    public function post(Listing $listing, ?string $slot, bool $isTest): bool
    {
        return Cache::lock('whatsapp-status:send', self::SEND_TIMEOUT_SECONDS + 120)
            ->get(fn () => $this->sendListing($listing, $slot, $isTest));
    }

    private function sendListing(Listing $listing, ?string $slot, bool $isTest): bool
    {
        $settings = self::settings();
        if (! $isTest && ! $settings['enabled']) {
            return false;
        }

        $now = now('Europe/Istanbul');
        $today = $now->toDateString();
        $share = Cache::lock('whatsapp-status:claim', 60)->get(function () use ($listing, $slot, $isTest, $now, $today) {
            $share = WhatsappStatusShare::firstOrNew(['listing_id' => $listing->id]);
            $sharedBefore = $share->shared_at !== null || in_array($share->status, ['accepted', 'uncertain'], true);
            $cutoff = $now->copy()->startOfDay()->subDays(self::RESHARE_AFTER_DAYS - 1);
            if ($share->status === 'sending'
                || ($share->status !== null && $share->shared_on?->toDateString() === $today)
                // Daha önce paylaşılan ilan, ancak hiç paylaşılmamış ilan kalmadığında ve en az 3 gün geçtiyse yeniden paylaşılır.
                || ($sharedBefore && (
                    ($share->shared_on !== null && $share->shared_on->toDateString() >= $cutoff->toDateString())
                    || ($share->shared_at !== null && $share->shared_at->gte($cutoff))
                    || $this->freshListings()->exists()
                ))) {
                return null;
            }

            $share->fill([
                'shared_at' => null,
                'slot' => $slot, 'is_test' => $isTest, 'shared_on' => $today, 'status' => 'sending',
                'scheduled_at' => null, 'position' => null,
                'provider_id' => null, 'error_code' => null,
                'created_at' => $now->copy()->utc(), 'updated_at' => $now->copy()->utc(),
            ])->save();

            return $share;
        });
        if (! $share instanceof WhatsappStatusShare) {
            return false;
        }
        $metrics = [
            'contact_count' => null, 'valid_count' => null, 'unconfirmed_contact_count' => null,
            'target_count' => 0, 'delivery_count' => null, 'view_count' => null,
            'audience_fingerprint' => null, 'api_elapsed_ms' => null,
        ];
        $targetGroups = [];
        $requestStarted = null;
        try {
            $image = $this->preview->image($listing);
            $audience = $this->listingStatusAudience();
            $recipients = $audience['statusJidList'];
            $ownerJid = $audience['owner_jid'] ?? null;
            unset($audience['statusJidList'], $audience['owner_jid']);
            $metrics = array_replace($metrics, $audience);
            if ($recipients === []) {
                $share->update(['status' => 'failed', 'error_code' => 'no_status_recipients']);

                return false;
            }
            if (! $metrics['privacy_verified']) {
                $share->update(['status' => 'failed', 'error_code' => 'status_privacy_not_verified']);

                return false;
            }

            $payload = [
                'type' => 'image',
                'content' => $image['url'],
                'caption' => ($isTest ? "Deneme paylaşımı\n" : '').$this->caption($listing),
                'allContacts' => false,
                // Kendi numara da listede olmalı; yoksa Durum gönderen telefonda (Durumum) görünmez.
                'statusJidList' => self::withOwner($recipients, $ownerJid),
            ];
            $path = '/message/sendStatus/'.$this->client->instancePath();
            $metrics['target_count'] = count($recipients);
            $metrics['audience_fingerprint'] = hash_hmac('sha256', implode("\n", $recipients), (string) config('app.key'));
            // Tek mesaj: tüm alıcılar aynı (tek) gruptadır.
            $metrics['target_group_count'] = 1;
            foreach ($recipients as $jid) {
                $targetGroups[$share->targetDigest($jid)] = 1;
            }
            $requestStarted = hrtime(true);
            $response = $this->client->request('POST', $path, $payload, timeout: self::SEND_TIMEOUT_SECONDS);
            if ($response->successful()) {
                $id = $response->json('key.id');
                $hasMessageId = is_string($id) && $id !== '' && $response->json('key.remoteJid') === 'status@broadcast';
                $providerError = in_array($response->json('status'), ['ERROR', 0, '0'], true);
                $accepted = $hasMessageId && ! $providerError;
                $error = match (true) {
                    $providerError => 'provider_message_error',
                    ! $hasMessageId => 'unconfirmed_status_response',
                    default => null,
                };
                $share->update([
                    'status' => $accepted ? 'accepted' : 'uncertain',
                    'provider_id' => is_string($id) ? substr($id, 0, 200) : null,
                    'error_code' => $error,
                ]);

                return $accepted;
            }
            $share->update([
                'status' => in_array($response->status(), [401, 403, 404, 413, 422, 429], true) ? 'failed' : 'uncertain',
                'error_code' => 'http_'.$response->status(),
            ]);
        } catch (ConnectionException) {
            $share->update([
                'status' => $requestStarted === null ? 'failed' : 'uncertain',
                'error_code' => $requestStarted === null ? 'audience_connection_error' : 'send_connection_error',
            ]);
        } catch (\UnexpectedValueException $exception) {
            $share->update([
                'status' => $requestStarted === null ? 'failed' : 'uncertain',
                'error_code' => $exception->getMessage(),
            ]);
        } catch (\Throwable $exception) {
            $share->update([
                'status' => $requestStarted === null ? 'failed' : 'uncertain',
                'error_code' => Str::limit(class_basename($exception), 60, ''),
            ]);
        } finally {
            if ($requestStarted !== null) {
                $metrics['api_elapsed_ms'] = (int) round((hrtime(true) - $requestStarted) / 1_000_000);
            }
            $share->recordMetrics($metrics + ['target_groups' => $targetGroups]);

            Log::info('WhatsApp listing status result', [
                'listing_id' => $listing->id,
                'share_id' => $share->id,
                'is_test' => $isTest,
                'status' => $share->status,
                'provider_id' => $share->provider_id,
                'error_code' => $share->error_code,
            ] + $metrics);
        }

        return false;
    }

    public function listingStatusAudience(): array
    {
        $instance = $this->client->instancePath();
        $version = $this->client->request('GET', '/');
        if (! $version->successful() || $version->json('version') !== '2.3.7') {
            throw new \UnexpectedValueException('unverified_evolution_version');
        }

        $owner = $this->ownerJid($instance);
        $contacts = $this->recipientRows('POST', '/chat/findContacts/'.$instance);
        $valid = [];
        $eligible = [];
        foreach ($contacts as $contact) {
            $jid = $contact['remoteJid'] ?? null;
            if (! is_string($jid) || ! preg_match('/^([1-9][0-9]*)(?::[0-9]+)?@(s\.whatsapp\.net|lid)$/D', $jid, $parts)) {
                continue;
            }

            $jid = $parts[1].'@'.$parts[2];
            if ($jid === $owner) {
                continue;
            }

            $valid[$jid] = true;
            // Evolution 2.3.7 derives isSaved from the stored name or photo.
            if (($contact['isSaved'] ?? null) === true) {
                $eligible[$jid] = true;
            }
        }

        $recipients = array_keys($eligible);
        sort($recipients, SORT_STRING);
        $privacy = $this->client->request('GET', '/chat/fetchPrivacySettings/'.$instance);

        return [
            'statusJidList' => $recipients,
            'owner_jid' => $owner,
            'contact_count' => count($contacts),
            'valid_count' => count($valid),
            'unconfirmed_contact_count' => count($valid) - count($eligible),
            'privacy_verified' => $privacy->successful() && $privacy->json('status') === 'all',
        ];
    }

    /**
     * Durum alıcı listesinin başına hesabın kendi numarasını ekler.
     * WhatsApp, bağlı cihazdan atılan Durum'u sahibin telefonunda yalnızca kendi numarası listedeyse gösterir.
     *
     * @param  list<string>  $recipients
     * @return list<string>
     */
    public static function withOwner(array $recipients, ?string $ownerJid): array
    {
        if ($recipients === [] || ! is_string($ownerJid) || $ownerJid === '') {
            return $recipients;
        }

        return array_values(array_unique(array_merge([$ownerJid], $recipients)));
    }

    /** @return array{statusJidList: list<string>} */
    public function statusAudience(): array
    {
        $limit = max(1, (int) Setting::get('wa_status_max_recipients', self::DEFAULT_MAX_RECIPIENTS));

        return ['statusJidList' => $this->statusRecipients($limit)];
    }

    /** @return list<string> */
    private function statusRecipients(int $limit): array
    {
        $instance = $this->client->instancePath();
        $ownerJid = $this->ownerJid($instance);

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

    private function ownerJid(string $instance): string
    {
        $instances = $this->recipientRows('GET', '/instance/fetchInstances?instanceName='.$instance);
        $account = collect($instances)->first(
            fn (array $row) => (data_get($row, 'name') ?? data_get($row, 'instance.instanceName')) === rawurldecode($instance),
        );
        $owner = data_get($account, 'ownerJid') ?? data_get($account, 'instance.ownerJid') ?? data_get($account, 'instance.owner');
        if (! is_string($owner) || ! preg_match('/^(\d+)(?::\d+)?@s\.whatsapp\.net$/D', $owner, $match)) {
            throw new \RuntimeException('WhatsApp instance owner unavailable');
        }
        return $match[1].'@s.whatsapp.net';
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
            '👉 https://www.zydemlak.com'.route('listings.show', ['listing' => $listing->slug], false),
            '☎️ 0530 360 77 69 · ZYDEMLAK',
        ]));
    }

    private function ownUserIds(): array
    {
        return User::whereIn('role', ['supervisor'])->pluck('id')->all();
    }
}
