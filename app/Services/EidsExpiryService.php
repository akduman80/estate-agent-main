<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Portal\Resources\ListingResource;
use App\Mail\EidsExpiryMail;
use App\Models\Listing;
use App\Models\ListingEidsVerification;
use App\Models\User;
use App\Models\WhatsappOutbox;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * EİDS yetki süresinin takibi. Sitenin 30 günlük ilan süresinden bağımsızdır:
 * uyarı gönderilememiş olsa bile yetkisi biten ilan yayından kalkar, ama hiçbir zaman silinmez.
 */
class EidsExpiryService
{
    public const STATUS = 'eids_expired';

    public const WHATSAPP_EVENT = 'eids_expiry';

    private const WARNINGS = ['d1' => 1, 'd3' => 3, 'd7' => 7];

    /** @var array<int, array{listing: Listing, ends_at: Carbon, kind: string, text: string}> */
    private array $adminItems = [];

    public function __construct(private readonly EidsService $eids, private readonly WhatsappNotifications $whatsapp) {}

    /** Yayında olan ve EİDS bitiş tarihi bilinen ilanlar. */
    public function monitored(): Builder
    {
        return Listing::query()->where('eids_exempt', false)->where('publication_status', 'approved')->where('is_active', true)
            ->whereHas('eidsVerification', fn (Builder $q) => $q->whereNotNull('expires_at'));
    }

    /** @return array{closed: array<int>, extended: array<int>, warned: array<int>, failed: array<int>} */
    public function run(): array
    {
        $this->adminItems = [];
        $result = ['closed' => [], 'extended' => [], 'warned' => [], 'failed' => []];
        $limit = now()->addDays(max(self::WARNINGS));

        $this->monitored()->with(['user', 'eidsVerification'])
            ->whereHas('eidsVerification', fn (Builder $q) => $q->where('expires_at', '<=', $limit))
            ->eachById(function (Listing $listing) use (&$result): void {
                try {
                    if ($outcome = $this->process($listing)) {
                        $result[$outcome][] = $listing->id;
                    }
                } catch (\Throwable $error) {
                    report($error);
                    $result['failed'][] = $listing->id;
                }
            });

        $this->notifyAdminOnWhatsapp();

        return $result;
    }

    private function process(Listing $listing): ?string
    {
        $endsAt = $listing->eidsVerification->expires_at;
        $due = $endsAt->isPast();
        $check = $due || $this->needsCheck($listing->eidsVerification) ? $this->refresh($listing) : null;
        $current = $listing->eidsVerification->expires_at;

        if ($check && $check['state'] === 'valid' && $current->gt($endsAt)) {
            return 'extended';
        }

        if ($current->isPast()) {
            return $this->close($listing, $check) ? 'closed' : null;
        }

        if ($check && $check['state'] === 'rejected') {
            $this->notifyAdmins($listing, 'revoked', 'EİDS yetkiyi bulamadı',
                "İlan #{$listing->id} için EİDS \"yetki yok\" cevabı verdi. Kayıtlı bitiş ".self::format($current).'; ilan o tarihe kadar yayında kalır. Yetkiyi EİDS\'ten kontrol edin.');
        }

        return $this->warn($listing) ? 'warned' : null;
    }

    /** EİDS'e sorar ve yalnız geçerli cevapta tarihi günceller. İlanın durumunu değiştirmez. */
    public function refresh(Listing $listing): array
    {
        $check = $this->eids->queryAuthorization($listing);
        $verification = $listing->eidsVerification;
        $values = ['expiry_checked_at' => now(), 'expiry_check_result' => $check['state']];
        if ($check['state'] === 'valid' && $check['expires_at']) {
            $values += ['expires_at' => $check['expires_at'], 'response' => $check['payload']];
        }
        $verification->forceFill($values)->save();

        return $check;
    }

    private function needsCheck(ListingEidsVerification $verification): bool
    {
        $minutesLeft = now()->diffInMinutes($verification->expires_at, false);
        $every = $minutesLeft <= 60 ? 15 : ($minutesLeft <= 1440 ? 180 : 1200);

        return ! $verification->expiry_checked_at || $verification->expiry_checked_at->lte(now()->subMinutes($every));
    }

    private function close(Listing $listing, ?array $check): bool
    {
        $closed = DB::transaction(function () use ($listing): bool {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->first();
            $endsAt = $current?->eidsVerification()->value('expires_at');
            if (! $current || ! $current->is_active || $current->publication_status !== 'approved' || ! $endsAt || Carbon::parse($endsAt)->isFuture()) {
                return false;
            }
            $current->forceFill(['publication_status' => self::STATUS, 'is_active' => false])->save();

            return true;
        });
        if (! $closed) {
            return false;
        }

        $note = match ($check['state'] ?? 'unavailable') {
            'rejected' => 'EİDS\'e yeniden soruldu: geçerli yetki bulunamadı.',
            'valid' => 'EİDS\'e yeniden soruldu: süre uzatılmamış.',
            default => 'EİDS cevap vermedi; kayıtlı bitiş tarihine göre işlem yapıldı.',
        };
        $this->notifyEveryone($listing, 'expired', 'EİDS süresi doldu, ilan yayından kalktı',
            "\"{$listing->title}\" (İlan #{$listing->id}) yayından kaldırıldı. Yetki bitişi: ".self::format($listing->eidsVerification->expires_at).'. '
            .'İlan silinmedi. Yetkiyi EİDS\'te yeniledikten sonra İlanlar > "EİDS\'ten kontrol et ve yayınla" ile tekrar yayına alabilirsiniz.', $note);

        return true;
    }

    private function warn(Listing $listing): bool
    {
        if (! self::within('warn_from', 'warn_until')) {
            return false;
        }
        $endsAt = $listing->eidsVerification->expires_at;
        foreach (self::WARNINGS as $kind => $days) {
            if ($endsAt->lte(now()->addDays($days))) {
                return $this->notifyEveryone($listing, $kind, "EİDS yetkisinin bitmesine {$days} gün veya daha az kaldı",
                    "\"{$listing->title}\" (İlan #{$listing->id}) için EİDS yetkisi ".self::format($endsAt).' tarihinde bitiyor. '
                    .'Yetki yenilenmezse ilan bu saatte yayından kalkar; silinmez.');
            }
        }

        return false;
    }

    private function notifyEveryone(Listing $listing, string $kind, string $title, string $body, string $adminNote = ''): bool
    {
        $sent = $this->notifyAdmins($listing, $kind, $title, trim($body.' '.$adminNote));
        $owner = $listing->user;
        if ($owner && ! $owner->isAdmin()) {
            $sent = $this->notifyUser($listing, $kind, $owner, 'portal', $title, $body) || $sent;
        }

        return $sent;
    }

    private function notifyAdmins(Listing $listing, string $kind, string $title, string $body): bool
    {
        $sent = false;
        foreach (User::query()->where('role', UserRole::SUPERVISOR->value)->where('is_admin', true)->get() as $admin) {
            $text = $listing->user && ! $listing->user->isAdmin() ? $body.' İlan sahibi: '.$listing->user->name.'.' : $body;
            $sent = $this->notifyUser($listing, $kind, $admin, 'admin', $title, $text) || $sent;
        }
        $this->adminItems[] = ['listing' => $listing, 'ends_at' => $listing->eidsVerification->expires_at, 'kind' => $kind, 'text' => $body];

        return $sent;
    }

    private function notifyUser(Listing $listing, string $kind, User $user, string $panel, string $title, string $body): bool
    {
        $endsAt = $listing->eidsVerification->expires_at;
        $url = ListingResource::getUrl($panel === 'admin' ? 'edit' : 'index', $panel === 'admin' ? ['record' => $listing] : [], panel: $panel);
        $sent = $this->once($listing, $endsAt, $kind, 'panel', 'user:'.$user->id, function () use ($user, $title, $body, $url): bool {
            Notification::make()->warning()->title($title)->body($body)
                ->actions([NotificationAction::make('open')->label('İlanı aç')->url($url)->button()])->sendToDatabase($user);

            return true;
        });

        if (self::mailEnabled() && filled($user->email)) {
            $sent = $this->once($listing, $endsAt, $kind, 'mail', 'user:'.$user->id, function () use ($user, $title, $body, $url): bool {
                Mail::to($user->email)->queue(new EidsExpiryMail($title, $body, $url));

                return true;
            }) || $sent;
        }

        return $sent;
    }

    /** Yöneticiye her çalışmada en fazla BİR WhatsApp mesajı; ilan sahiplerine WhatsApp gönderilmez. */
    private function notifyAdminOnWhatsapp(): void
    {
        $claimed = array_values(array_filter($this->adminItems, fn (array $i): bool => $this->claim($i['listing'], $i['ends_at'], $i['kind'], 'whatsapp', 'admin')));
        $this->adminItems = [];
        if (! $claimed) {
            return;
        }
        $key = hash('sha256', implode('|', array_map(fn (array $i): string => $i['listing']->id.':'.$i['ends_at']->timestamp.':'.$i['kind'], $claimed)));
        $lines = ['ZYDEMLAK | EİDS yetki süresi', ...array_map(fn (array $i): string => '• '.$i['text'], $claimed)];
        try {
            $queued = $this->whatsapp->record(self::WHATSAPP_EVENT, $key, $lines, self::nextWhatsappTime());
        } catch (\Throwable $error) {
            report($error);
            $queued = null;
        }
        if (! $queued) {
            foreach ($claimed as $i) {
                $this->release($i['listing'], $i['ends_at'], $i['kind'], 'whatsapp', 'admin');
            }
        }
    }

    private function once(Listing $listing, Carbon $endsAt, string $kind, string $channel, string $recipient, callable $send): bool
    {
        if (! $this->claim($listing, $endsAt, $kind, $channel, $recipient)) {
            return false;
        }
        try {
            return $send();
        } catch (\Throwable $error) {
            $this->release($listing, $endsAt, $kind, $channel, $recipient);
            report($error);

            return false;
        }
    }

    private function claim(Listing $listing, Carbon $endsAt, string $kind, string $channel, string $recipient): bool
    {
        return DB::table('eids_expiry_notices')->insertOrIgnore([
            'listing_id' => $listing->id, 'ends_at' => $endsAt->toDateTimeString(), 'kind' => $kind,
            'channel' => $channel, 'recipient' => $recipient, 'sent_at' => now(),
        ]) === 1;
    }

    private function release(Listing $listing, Carbon $endsAt, string $kind, string $channel, string $recipient): void
    {
        DB::table('eids_expiry_notices')->where(['listing_id' => $listing->id, 'ends_at' => $endsAt->toDateTimeString(),
            'kind' => $kind, 'channel' => $channel, 'recipient' => $recipient])->delete();
    }

    public function canRepublish(Listing $listing, ?User $user): bool
    {
        return $user && $listing->publication_status === self::STATUS
            && ($user->role === UserRole::SUPERVISOR || app(ListingLifecycleService::class)->canManage($listing, $user));
    }

    /** Yetki EİDS'te yenilenmişse ilanı yeniden yayına alır. */
    public function republish(Listing $listing, User $user): void
    {
        abort_unless($this->canRepublish($listing, $user), 403);
        $listing->load(['user', 'eidsVerification']);
        if ($listing->user?->account_status !== AccountStatus::ACTIVE) {
            throw ValidationException::withMessages(['listing' => 'İlan sahibinin hesabı aktif değil.']);
        }
        $check = $this->refresh($listing);
        if ($check['state'] !== 'valid' || ! $check['expires_at']?->isFuture()) {
            throw ValidationException::withMessages(['listing' => match ($check['state']) {
                'valid' => 'EİDS\'teki yetki süresi hâlâ dolmuş görünüyor.',
                'rejected' => 'EİDS\'te geçerli yetki bulunamadı.',
                default => 'EİDS şu anda cevap vermiyor. Daha sonra tekrar deneyin.',
            }]);
        }
        DB::transaction(function () use ($listing): void {
            User::whereKey($listing->user_id)->lockForUpdate()->firstOrFail();
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($current->publication_status !== self::STATUS) {
                return;
            }
            app(ListingQuotaService::class)->assertAvailable($current->user);
            $siteTerm = $current->expires_at;
            $current->forceFill(['publication_status' => 'approved', 'is_active' => true, 'eids_status' => 'verified'])->save();
            // Sitenin 30 günlük süresi sürüyorsa kalan süre korunur, baştan başlatılmaz.
            if ($siteTerm?->isFuture() && $current->expires_at) {
                $current->forceFill(['expires_at' => $siteTerm])->saveQuietly();
            }
        });
        $listing->refresh();
    }

    /** Kayıtlı EİDS cevaplarındaki bitiş tarihini ayrı alana aktarır. @return Collection<int, string> */
    public function backfill(): Collection
    {
        $done = collect();
        ListingEidsVerification::query()->whereNull('expires_at')->whereNotNull('response')->eachById(function (ListingEidsVerification $row) use ($done): void {
            if ($endsAt = $this->eids->authorizationEndsAt((array) data_get($row->response, 'data'))) {
                $row->forceFill(['expires_at' => $endsAt])->save();
                $done->push("#{$row->listing_id} ".self::format($endsAt));
            }
        });
        // Eski genel "expired" durumuyla kapatılmış, yetkisi bitmiş ilanlar yeni duruma geçer.
        Listing::query()->where('publication_status', 'expired')->whereNull('expired_at')->where('eids_exempt', false)
            ->whereHas('eidsVerification', fn (Builder $q) => $q->where('expires_at', '<=', now()))
            ->eachById(function (Listing $listing) use ($done): void {
                $listing->forceFill(['publication_status' => self::STATUS])->save();
                $done->push("#{$listing->id} durumu: EİDS süresi doldu");
            });

        return $done;
    }

    public static function mailEnabled(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public static function whatsappOpen(): bool
    {
        return self::within('whatsapp_from', 'whatsapp_until')
            && ! WhatsappOutbox::where('event_type', self::WHATSAPP_EVENT)->where('claimed_at', '>', now()->subSeconds((int) config('eids_expiry.whatsapp_gap_seconds')))->exists();
    }

    private static function nextWhatsappTime(): Carbon
    {
        if (self::within('whatsapp_from', 'whatsapp_until')) {
            return now();
        }
        $next = now('Europe/Istanbul')->setTimeFromTimeString(config('eids_expiry.whatsapp_from'));

        return ($next->isPast() ? $next->addDay() : $next)->utc();
    }

    private static function within(string $from, string $until): bool
    {
        $time = now('Europe/Istanbul')->format('H:i');

        return $time >= config("eids_expiry.$from") && $time < config("eids_expiry.$until");
    }

    public static function format(?\Carbon\CarbonInterface $date): string
    {
        return $date ? $date->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') : '-';
    }
}
