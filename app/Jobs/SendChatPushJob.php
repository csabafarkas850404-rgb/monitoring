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
 * "Új üzenet" FCM push egy olyan címzettnek, akihez az esemény élőben nem jutott
 * el - App\Services\OfflinePushDispatcher állítja sorba, ha egy kliens-osztály
 * csatornáját egyetlen booker-node sem kapta meg és az osztály nem pollozó-online.
 * A $platforms azoknak az FCM-platformoknak a listája (web/ios/android), amikre a
 * push megy; az üres lista minden platformot jelent (régi, már sorban álló
 * jobok és az átmeneti belső végpont).
 *
 * A lassú külső (Google) hívás az "external" queue-n fut (lásd
 * App\Support\Queues), nem az üzenetküldő kérésben: korábban a booker-node
 * minden, websocketen nem kézbesíthető eseményre párhuzamossági korlát nélkül
 * HTTP-n hívta a Laravelt, és egy hullám a web-réteg PHP-FPM workereit kötötte
 * le. Egy beszélgetésről legfeljebb config('chat.push_coalesce_seconds')-onként
 * megy push (lásd PushNotificationService::sendNewMessageNotification()).
 */
class SendChatPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /**
     * @param  list<string>  $platforms  az FCM-platformok, amikre a push megy; üres = mind
     */
    public function __construct(
        public readonly int $senderId,
        public readonly int $recipientId,
        public readonly string $matchId,
        public readonly array $platforms = [],
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function handle(PushNotificationService $push): void
    {
        $sender = User::findCached($this->senderId);
        $recipient = User::findCached($this->recipientId);

        if (! $sender || ! $recipient) {
            return;
        }

        $push->sendNewMessageNotification($recipient, $sender, $this->matchId, $this->platforms);
    }
}
