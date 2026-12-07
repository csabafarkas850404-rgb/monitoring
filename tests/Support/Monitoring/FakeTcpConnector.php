<?php

namespace Tests\Support\Monitoring;

use App\Domain\Monitoring\Contracts\TcpConnector;

/**
 * Hálózat nélküli TCP-összekötő a tesztekhez: rögzíti a hívásokat, és a
 * megadott hibakódot (vagy null-t, ha sikeres) adja vissza.
 */
class FakeTcpConnector implements TcpConnector
{
    /** @var list<array{string, int}> */
    public array $calls = [];

    public function __construct(private readonly ?string $error = null) {}

    public function connect(string $address, int $port, int $timeoutSeconds): ?string
    {
        $this->calls[] = [$address, $port];

        return $this->error;
    }
}
