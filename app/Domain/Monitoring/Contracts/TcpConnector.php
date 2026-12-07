<?php

namespace App\Domain\Monitoring\Contracts;

use App\Domain\Monitoring\Support\SystemTcpConnector;
use Illuminate\Container\Attributes\Bind;

/**
 * TCP-kapcsolatot nyit egy (már ellenőrzött) IP-címre. Külön interfész, hogy a
 * tesztek hálózat nélkül futhassanak.
 */
#[Bind(SystemTcpConnector::class)]
interface TcpConnector
{
    /**
     * @return string|null null, ha a kapcsolat létrejött, különben hibakód (timeout, connection_refused, connection_failed)
     */
    public function connect(string $address, int $port, int $timeoutSeconds): ?string;
}
