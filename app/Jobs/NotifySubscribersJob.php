<?php

namespace App\Jobs;

use App\Mail\ErrorFixedNotificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

final class NotifySubscribersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public string $email, public string $messageText, public ?string $locale = null) {}

    public function handle(): void
    {
        // A levél tárgya és fejléce a feliratkozó nyelvén megy, nem a küldő (queue worker) alapértelmezettjén.
        Mail::to($this->email)->locale($this->locale)->send(new ErrorFixedNotificationMail($this->messageText));
    }
}
