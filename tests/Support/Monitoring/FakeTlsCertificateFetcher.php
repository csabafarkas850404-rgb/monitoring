<?php

namespace Tests\Support\Monitoring;

use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;
use App\Domain\Monitoring\Support\TlsHandshakeResult;

/**
 * Hálózat nélküli TLS-kézfogás a tesztekhez, előre megadott tanúsítvánnyal.
 */
class FakeTlsCertificateFetcher implements TlsCertificateFetcher
{
    public int $calls = 0;

    public function __construct(private readonly TlsHandshakeResult $result) {}

    public function fetch(string $address, int $port, string $host, int $timeoutSeconds): TlsHandshakeResult
    {
        $this->calls++;

        return $this->result;
    }

    /**
     * @param  list<string>  $dnsNames
     */
    public static function certificate(int $validToTimestamp, array $dnsNames, string $commonName = 'example.com'): TlsHandshakeResult
    {
        return new TlsHandshakeResult(true, true, [
            'validTo_time_t' => $validToTimestamp,
            'issuer' => ['O' => "Let's Encrypt", 'CN' => 'R3'],
            'subject' => ['CN' => $commonName],
            'extensions' => ['subjectAltName' => implode(', ', array_map(fn (string $name): string => "DNS:{$name}", $dnsNames))],
        ]);
    }
}
