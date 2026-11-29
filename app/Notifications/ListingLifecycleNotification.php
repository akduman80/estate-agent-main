<?php

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ListingLifecycleNotification extends Notification
{
    public function __construct(public Listing $listing, public string $kind) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = match ($this->kind) {
            'before_expiry' => 'İlanınızın süresi 3 gün sonra doluyor, yenileyin.',
            'expired' => 'İlanınız yayından kaldırıldı, 10 gün içinde yenilemezseniz silinecek.',
            'before_deletion' => 'Son uyarı: İlanınız 1 gün içinde yenilenmezse fotoğraflarıyla birlikte kalıcı olarak silinecek.',
        };

        return (new MailMessage)->subject('ZYDEMLAK — İlan süresi')
            ->greeting('Merhaba,')->line($this->listing->title)->line($message)
            ->action('İlanımı yönet', url('/portal/listings'));
    }
}
