<?php

namespace App\Mail\Concerns;

use App\Services\MailEvents;
use Illuminate\Contracts\Queue\Factory as Queue;

/**
 * Mail kuyruktan gider; hata, işlemi yapan kullanıcıya yansımaz, kayda geçer ve yöneticiye bildirilir.
 * Doğrulama kodları (OtpCodeMail) bilerek bu yolu KULLANMAZ.
 */
trait SendsInBackground
{
    public int $tries = 5;

    public array $backoff = MailEvents::BACKOFF;

    public ?int $queuedAt = null;

    public function queue(Queue $queue)
    {
        $this->queuedAt ??= now()->timestamp;
        try {
            return parent::queue($queue);
        } catch (\Throwable $error) {
            report($error);
            MailEvents::failed(static::class, $this->recipients(), $this->envelope()->subject, 'Kuyruğa alınamadı: '.$error->getMessage());

            return null;
        }
    }

    public function send($mailer)
    {
        if ($this->queuedAt && MailEvents::skipIfStale($this->queuedAt, static::class, $this->recipients(), $this->envelope()->subject)) {
            return null;
        }

        return parent::send($mailer);
    }

    private function recipients(): string
    {
        return implode(', ', array_column($this->to, 'address'));
    }
}
