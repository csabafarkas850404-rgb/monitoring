<?php

namespace App\Domain\Monitoring\Contracts;

use App\Domain\Monitoring\Support\SystemTlsCertificateFetcher;
use App\Domain\Monitoring\Support\TlsHandshakeResult;
use Illuminate\Container\Attributes\Bind;

/**
 * TLS-kézfogást végez egy (már ellenőrzött) IP-címre, és kiolvassa a
 * tanúsítványt. Külön interfész, hogy a tesztek hálózat nélkül futhassanak.
 */
#[Bind(SystemTlsCertificateFetcher::class)]
interface TlsCertificateFetcher
{
    public function fetch(string $address, int $port, string $host, int $timeoutSeconds): TlsHandshakeResult;
}
