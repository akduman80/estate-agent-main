<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EidsExpiryMail extends Mailable
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [300, 1800];

    public function __construct(public string $title, public string $body, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ZYDEMLAK - '.$this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.eids-expiry');
    }
}
