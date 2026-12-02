<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ErrorFixedNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $customMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: trans('error-reporter.error_fixed'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.error-fixed-notification',
            with: ['customMessage' => $this->customMessage]
        );
    }
}
