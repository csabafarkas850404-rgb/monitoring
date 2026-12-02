<?php

namespace App\Mail;

use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A 10 percenkénti hibabejelentő összefoglaló (lásd App\Console\Commands\
 * SendErrorSummaryCommand és SendSubscriptionSummaryCommand). Az ütemező
 * taskból megy ki, ezért a "mail" queue-n küldjük, ahol a queue-worker a
 * SES-konfigurációval és újrapróbálkozással küldi - korábban szinkron ment,
 * és az ütemező task env-jében nem volt mailer, így "log"-ra esett vissza.
 */
class ErrorAdminSummaryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 6;

    public function __construct(public string $title, public int $count)
    {
        $this->onQueue(Queues::MAIL);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [2, 5, 10, 30, 60];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.error-admin-summary',
            with: ['title' => $this->title, 'count' => $this->count]
        );
    }
}
