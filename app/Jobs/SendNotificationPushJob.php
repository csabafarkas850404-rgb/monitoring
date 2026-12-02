<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\PushNotificationService;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Értesítés-push az "external" queue-n egy olyan címzettnek, akihez az
 * értesítés élőben nem jutott el - lásd App\Services\OfflinePushDispatcher és
 * SendChatPushJob docblockját. Egy admin-broadcast (BroadcastNotificationJob)
 * lapjánál ez offline címzettenként egy job, de már nem egy-egy belső HTTP-kérés.
 */
class SendNotificationPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /**
     * @param  list<string>  $platforms  az FCM-platformok, amikre a push megy; üres = mind
     */
    public function __construct(
        public readonly int $recipientId,
        public readonly string $title,
        public readonly string $body,
        public readonly string $type,
        public readonly ?string $url = null,
        public readonly ?string $notificationId = null,
        public readonly array $platforms = [],
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function handle(PushNotificationService $push): void
    {
        $recipient = User::findCached($this->recipientId);

        if (! $recipient) {
            return;
        }

        $push->sendGenericNotification($recipient, $this->title, $this->body, $this->type, $this->url, $this->notificationId, $this->platforms);
    }
}
