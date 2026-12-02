<?php

namespace App\Notifications\Concerns;

use App\Support\Queues;

/**
 * A "mail" queue-ra küldött, a user által a képernyő előtt várt levelek
 * közös beállításai - lásd App\Support\Queues::MAIL.
 *
 * Az újrapróbálkozás a SES pillanatnyi fojtását (küldési sebesség-kvóta)
 * hidalja át: néhány másodperces várakozásokkal, hogy a levél egy rövid csúcs
 * után is perceken belül megérkezzen. A notification maga ShouldBeEncrypted:
 * a payload (belépési link, kód, aktiváló URL) titkosítva ül a queue-ban.
 */
trait SendsOnMailQueue
{
    public int $tries = 6;

    /**
     * @return array<string, string>
     */
    public function viaQueues(): array
    {
        return ['mail' => Queues::MAIL];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [2, 5, 10, 30, 60];
    }
}
