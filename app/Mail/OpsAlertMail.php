<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Plain-text operational email (error digest, failed jobs). Sent directly,
 * not queued: the queue may be what is broken.
 */
class OpsAlertMail extends Mailable
{
    use Queueable;

    public function __construct(public string $alertSubject, public string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[naegypt.org] '.$this->alertSubject);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.ops.alert');
    }
}
