<?php

namespace App\Domain\Monitoring\Jobs;

use App\Domain\Monitoring\Delivery\AlertMessage;
use App\Domain\Monitoring\Delivery\ChannelDispatcher;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Egy riasztás kézbesítése egy Slack/Discord/Telegram/webhook csatornára a
 * külső (lassú) hívásoknak szánt "external" queue-n. Hiba esetén kétszer
 * újrapróbálkozik, hogy egy rövid kiesés ne nyelje el a riasztást; egy közben
 * törölt vagy nem megerősített csatornára már nem küld.
 */
class SendChannelAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(public readonly int $channelId, public readonly array $message)
    {
        $this->onQueue(Queues::EXTERNAL);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(ChannelDispatcher $dispatcher): void
    {
        $channel = AlertChannel::find($this->channelId);

        if ($channel === null || ! $channel->is_verified) {
            return;
        }

        $dispatcher->send($channel, AlertMessage::fromArray($this->message));
    }
}
