<?php

namespace App\Mail;

use App\Mail\Concerns\SendsInBackground;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SecurityNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SendsInBackground, SerializesModels;

    public function __construct(public User $user, public string $messageText) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ZYDEMLAK hesap güvenliği bildirimi');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.security-notice');
    }
}
