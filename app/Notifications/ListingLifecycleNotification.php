<?php

namespace App\Notifications;

use App\Models\Listing;
use App\Services\ListingLifecycleService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class ListingLifecycleNotification extends Notification
{
    public const FROM_ADDRESS = 'info@zydemlak.com';

    public const FROM_NAME = 'ZYDEMLAK';

    public function __construct(public Listing $listing, public string $kind) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $graceDays = (int) config('listings.renewal_grace_days');
        $deletesAt = app(ListingLifecycleService::class)->deletesAt($this->listing);
        [$subject, $line] = match ($this->kind) {
            'before_expiry' => ['İlanınızın süresi 3 gün sonra doluyor', 'İlanınızın süresi 3 gün sonra doluyor. Yayında kalması için ilanınızı yenileyin.'],
            'expired' => ["İlanınız yayından kaldırıldı, {$graceDays} gün içinde yenilemezseniz silinecek", "İlanınız yayından kaldırıldı. {$graceDays} gün içinde yenilemezseniz silinecek."],
            default => ['İlanınız 2 gün sonra kalıcı olarak silinecek', 'İlanınız 2 gün sonra fotoğraflarıyla birlikte kalıcı olarak silinecek. Silinmemesi için ilanınızı yenileyin.'],
        };

        $message = (new MailMessage)
            ->from(self::FROM_ADDRESS, self::FROM_NAME)
            ->subject($subject)
            ->greeting('Merhaba '.($notifiable->first_name ?: $notifiable->name).',')
            ->line($line)
            ->line('İlan başlığı: '.$this->listing->title)
            ->line('İlan numarası: '.str_pad((string) $this->listing->getKey(), 8, '0', STR_PAD_LEFT))
            ->line('Bitiş tarihi: '.self::date($this->listing->expires_at));

        if ($this->kind !== 'before_expiry' && $deletesAt) {
            $message->line('Silinme tarihi: '.self::date($deletesAt));
        }

        return $message
            ->action('İlanı Yenile', self::renewalUrl($this->listing))
            ->salutation('ZYDEMLAK — Ziyade Emlak');
    }

    /** E-postadaki tek tık yenileme bağlantısı; yenileme süresi bitene kadar geçerlidir. */
    public static function renewalUrl(Listing $listing): string
    {
        $validUntil = app(ListingLifecycleService::class)->deletesAt($listing)?->addDay()
            ?? ($listing->expires_at ?? now())->copy()->addDays((int) config('listings.renewal_grace_days') + 1);

        return URL::temporarySignedRoute('listings.renew.email', $validUntil->max(now()->addDay()), ['listing' => $listing->getKey()]);
    }

    private static function date(?Carbon $date): string
    {
        return $date ? $date->copy()->timezone('Europe/Istanbul')->format('d.m.Y') : '-';
    }
}
