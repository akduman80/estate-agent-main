<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Filament\Pages\MailStatus;
use App\Mail\AccountDecisionMail;
use App\Mail\ApprovalRequestedMail;
use App\Mail\EidsExpiryMail;
use App\Mail\SecurityNoticeMail;
use App\Models\User;
use App\Notifications\ConsultantMembershipMail;
use App\Notifications\ListingLifecycleNotification;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Site maillerinin sonucu: kayıt (storage/logs/mail-gonderim-*.log), yöneticiye panel bildirimi.
 * Buradaki hiçbir hata, maili tetikleyen işlemi bozmaz. Doğrulama kodları kaydedilmez.
 */
class MailEvents
{
    /** Başarısız mail 5 kez denenir: hemen, sonra 1 dk, 5 dk, 15 dk ve 1 saat arayla. */
    public const BACKOFF = [60, 300, 900, 3600];

    /** Kuyrukta bundan uzun bekleyen mail artık gönderilmez (uzun arızadan sonra toplu gönderim olmasın). */
    public const STALE_HOURS = 24;

    public const KINDS = [
        ApprovalRequestedMail::class => 'Onay talebi',
        AccountDecisionMail::class => 'İşletme başvuru sonucu',
        SecurityNoticeMail::class => 'Hesap güvenliği bildirimi',
        ConsultantMembershipMail::class => 'Danışmanlık bildirimi',
        ListingLifecycleNotification::class => 'İlan süre uyarısı',
        EidsExpiryMail::class => 'EİDS süre uyarısı',
    ];

    public const STATUSES = [
        'sent' => 'Gönderildi', 'not_sent' => 'Gönderilmedi', 'retry' => 'Tekrar denenecek', 'failed' => 'Başarısız',
    ];

    public static function enabled(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public static function listen(): void
    {
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            rescue(function () use ($event): void {
                $class = $event->data['__laravel_mailable'] ?? $event->data['__laravel_notification'] ?? null;
                if (! isset(self::KINDS[$class])) {
                    return;
                }
                $delivered = ! in_array($event->data['mailer'] ?? null, ['log', 'array'], true);
                self::record($delivered ? 'sent' : 'not_sent', $class, implode(', ', array_map(fn ($a) => $a->getAddress(), $event->message->getTo())),
                    (string) $event->message->getSubject(), $delivered ? null : 'Site mail ayarı kapalı');
            });
        });
        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event): void {
            if (! $event->job->hasFailed()) {
                self::jobProblem($event->job, $event->exception, false);
            }
        });
        Event::listen(JobFailed::class, fn (JobFailed $event) => self::jobProblem($event->job, $event->exception, true));
    }

    private static function jobProblem($job, \Throwable $error, bool $final): void
    {
        rescue(function () use ($job, $error, $final): void {
            $payload = $job->payload();
            $class = $payload['displayName'] ?? null;
            if (! isset(self::KINDS[$class])) {
                return;
            }
            [$to, $subject] = rescue(function () use ($payload): array {
                $command = unserialize($payload['data']['command']);

                return match (true) {
                    $command instanceof SendQueuedMailable => [implode(', ', array_column($command->mailable->to, 'address')), (string) $command->mailable->envelope()->subject],
                    $command instanceof SendQueuedNotifications => [collect($command->notifiables)->pluck('email')->implode(', '), (string) ($command->notification->subject ?? '')],
                    default => ['', ''],
                };
            }, ['', ''], false);
            $final ? self::failed($class, $to, $subject, $error->getMessage()) : self::record('retry', $class, $to, $subject, $error->getMessage());
        });
    }

    public static function failed(string $class, string $to, ?string $subject, string $error): void
    {
        self::record('failed', $class, $to, $subject, $error);
        self::notifyAdmins('Mail gönderilemedi: '.(self::KINDS[$class] ?? 'Site maili'),
            Str::limit(($to ?: 'Alıcı okunamadı').' — '.$error, 400).' Aynı tür hatalar için 6 saat yeni bildirim gelmez.', $class, 6);
    }

    public static function skipIfStale(int $queuedAt, string $class, string $to, ?string $subject): bool
    {
        if ($queuedAt > now()->subHours(self::STALE_HOURS)->timestamp) {
            return false;
        }
        self::record('not_sent', $class, $to, $subject, 'Kuyrukta '.self::STALE_HOURS.' saatten uzun bekledi, eski olduğu için gönderilmedi');

        return true;
    }

    public static function record(string $status, string $class, string $to, ?string $subject, ?string $error = null, ?int $listingId = null): void
    {
        rescue(fn () => Log::channel('mail_events')->info($status, [
            'kind' => self::KINDS[$class] ?? class_basename($class), 'to' => $to, 'subject' => Str::limit((string) $subject, 150),
            'error' => $error === null ? null : Str::limit(trim(preg_replace('/\s+/u', ' ', mb_scrub($error)) ?? ''), 300), 'listing_id' => $listingId,
        ]));
    }

    /** Yöneticiye panel bildirimi; aynı anahtar için belirtilen süre içinde yalnız bir kez. */
    public static function notifyAdmins(string $title, string $body, string $key, int $hours): void
    {
        rescue(function () use ($title, $body, $key, $hours): void {
            $cacheKey = 'mail-event-notice:'.hash('sha256', $key);
            if (! Cache::add($cacheKey, true, now()->addHours($hours))) {
                return;
            }
            try {
                foreach (User::query()->where('role', UserRole::SUPERVISOR->value)->where('is_admin', true)->get() as $admin) {
                    Notification::make()->danger()->title($title)->body($body)
                        ->actions([NotificationAction::make('open')->label('Mail durumunu aç')->url(MailStatus::getUrl(panel: 'admin'))->button()])
                        ->sendToDatabase($admin);
                }
            } catch (\Throwable $error) {
                Cache::forget($cacheKey);
                throw $error;
            }
        });
    }

    /** En yeni kayıt başta. @return Collection<int, array{at: \Illuminate\Support\Carbon, status: string, kind: string, to: string, subject: string, error: ?string, listing_id: ?int}> */
    public static function recent(int $limit = 100, int $days = 30): Collection
    {
        $base = Str::beforeLast((string) config('logging.channels.mail_events.path'), '.log');
        $files = collect(glob($base.'-*.log') ?: [])->sortDesc()->take($days);
        $rows = collect();
        foreach ($files as $file) {
            foreach (array_reverse(@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
                $row = json_decode($line, true);
                if (is_array($row) && isset($row['context']['kind'], $row['datetime'])) {
                    $rows->push([...$row['context'], 'status' => $row['message'], 'at' => \Illuminate\Support\Carbon::parse($row['datetime'])]);
                }
                if ($rows->count() >= $limit) {
                    return $rows;
                }
            }
        }

        return $rows;
    }
}
