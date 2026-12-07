<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Danışmanlık talebi ve atama sonuçları için e-posta. Site içi bildirim ayrıca veritabanına yazılır. */
class ConsultantMembershipMail extends Notification
{
    /**
     * @param  array<int, string>  $lines
     * @param  array{0: string, 1: string}|null  $action  [etiket, adres]
     * @param  array{0: string, 1: string}|null  $secondary  [etiket, adres] ikinci düğme (ör. Reddet)
     */
    public function __construct(
        public string $kind,
        public string $subject,
        public array $lines,
        public ?array $action = null,
        public ?array $secondary = null,
    ) {}

    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['mail'] : [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->from(ListingLifecycleNotification::FROM_ADDRESS, ListingLifecycleNotification::FROM_NAME)
            ->subject($this->subject)
            ->greeting('Merhaba '.($notifiable->first_name ?: $notifiable->name).',');

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        if ($this->action) {
            $message->action($this->action[0], $this->action[1]);
        }

        if ($this->secondary) {
            $message->line($this->secondary[0].': '.$this->secondary[1]);
        }

        return $message->salutation('ZYDEMLAK — Ziyade Emlak');
    }
}
