<?php

namespace Tests\Concerns;

use PHPUnit\Framework\Attributes\After;
use RuntimeException;

/**
 * Egy booker-node folyamatot helyettesítő, valódi Redis-feliratkozás a teszt
 * idejére: nyers socketen küldött SUBSCRIBE, amit a teszt végéig nyitva
 * tartunk. Így a PUBLISH visszatérési értéke (hány feliratkozó kapta meg)
 * ugyanúgy 1 lesz, mint élesben egy csatlakozott user csatornáján - a
 * phpredis subscribe() blokkolna, ezért nem azt használjuk.
 */
trait HoldsRealtimeSubscriptions
{
    /** @var list<resource> */
    private array $realtimeSubscriptions = [];

    protected function holdRealtimeSubscription(string $channel): void
    {
        $config = config('database.redis.pubsub');
        $socket = fsockopen($config['host'], (int) $config['port'], $errorCode, $errorMessage, 2);

        if ($socket === false) {
            throw new RuntimeException("Nem sikerült a Redishez kapcsolódni: {$errorMessage}");
        }

        stream_set_timeout($socket, 2);

        if (filled($config['password'] ?? null)) {
            $this->writeCommand($socket, array_values(array_filter(['AUTH', $config['username'] ?? null, $config['password']])));
            fgets($socket);
        }

        $this->writeCommand($socket, ['SUBSCRIBE', $channel]);

        // A visszaigazolás utolsó sora a feliratkozások száma (":1") - addig
        // olvasunk, hogy a PUBLISH biztosan már feliratkozott klienst találjon.
        while (($line = fgets($socket)) !== false && ! str_starts_with($line, ':')) {
        }

        $this->realtimeSubscriptions[] = $socket;
    }

    #[After]
    protected function closeRealtimeSubscriptions(): void
    {
        foreach ($this->realtimeSubscriptions as $socket) {
            fclose($socket);
        }

        $this->realtimeSubscriptions = [];
    }

    /**
     * @param  resource  $socket
     * @param  list<string>  $arguments
     */
    private function writeCommand($socket, array $arguments): void
    {
        $command = '*'.count($arguments)."\r\n";

        foreach ($arguments as $argument) {
            $command .= '$'.strlen($argument)."\r\n{$argument}\r\n";
        }

        fwrite($socket, $command);
    }
}
