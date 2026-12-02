<?php

namespace App\Jobs;

use App\Models\DynamoMessage;
use App\Services\ChatService;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Egy cross-region match (App\Models\DynamoUserMatch home_region_code !==
 * peer_region_code) esetén a címzett SAJÁT régiójabeli másolatát írja meg -
 * lásd App\Services\ChatService::sendMessage() docblockja: a küldő saját
 * régiójába szinkron ír, ezt a MÁSODIK írást (a címzett régiójába) végzi ez a
 * Job, hogy a beszélgetés mindkét fél saját régiójából olvasható legyen
 * (dual-write, lásd /admin/docs/chat 1.5 pont).
 *
 * Idempotens: a $messageAttributes (köztük a sort_key) a küldő-oldali
 * write-tal AZONOS, determinisztikus érték - egy retry/redelivery ugyanazt
 * az itemet írja felül (PutItem), nem duplikál.
 *
 * A címzett real-time értesítését (badge-számláló + pub/sub - lásd
 * ChatService::notifyRecipientOfNewMessage()) SZÁNDÉKOSAN ez a Job végzi, a
 * write UTÁN, nem a sendMessage() szinkron ága - enélkül a badge/real-time
 * push megelőzhetné a tényleges adat elérhetőségét a címzett saját régiós
 * tábláján.
 */
class WriteCrossRegionMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly string $peerRegionCode,
        public readonly array $messageAttributes,
    ) {
        $this->onQueue(Queues::CROSS_REGION_MESSAGES);
    }

    /**
     * Gyakori (minden cross-region üzenetnél lefutó) esemény, ezért a
     * RecordHybridAuditLogJob-éhoz hasonló, tranziens AWS hibákra szabott,
     * viszonylag rövid backoff (10s, 30s, 2perc, 10perc, 30perc) - nem a
     * DeleteUserDynamoDataJob-féle, ritka/jogi eseményekre szabott,
     * több órás ablak.
     */
    public function backoff(): array
    {
        return JobBackoff::SHORT;
    }

    public function handle(ChatService $chatService): void
    {
        $message = DynamoMessage::onRegion($this->peerRegionCode)->newInstance($this->messageAttributes);
        $message->save();

        $chatService->notifyRecipientOfNewMessage($message);
    }

    public function failed(Throwable $e): void
    {
        // Egy elveszett cross-region üzenet a usernek látható törést jelent
        // (a címzett sosem kapja meg), ezért - a RecordHybridAuditLogJob-tól
        // eltérően - report()-tal is jelezzük, nem csak logoljuk.
        report($e);

        Log::error('Cross-region üzenet írása véglegesen sikertelen', [
            'peer_region_code' => $this->peerRegionCode,
            'match_id' => $this->messageAttributes['match_id'] ?? null,
            'sort_key' => $this->messageAttributes['sort_key'] ?? null,
            'exception' => $e->getMessage(),
        ]);
    }
}
