<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Egy host HTTPS-tanúsítványának lejárati idejét olvassa ki (TLS
 * handshake, a tanúsítvány ellenőrzése nélkül - csak a dátum kell, egy
 * helyi mkcert tanúsítványnál is). Az 'expirations.tls_connect_address'
 * megadásával a kapcsolat máshová mehet, mint a host (pl. helyben a
 * monitoring-nginx konténerre, ahol a /etc/hosts-beli fejlesztői domain nem
 * oldható fel) - a SNI ilyenkor is a host marad.
 */
class TlsCertificateInspector
{
    public function expiresAt(string $host): ?CarbonImmutable
    {
        $address = config('expirations.tls_connect_address') ?: "{$host}:443";

        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);

        $client = @stream_socket_client("ssl://{$address}", $errorCode, $errorMessage, 10, STREAM_CLIENT_CONNECT, $context);

        if ($client === false) {
            return null;
        }

        $certificate = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);

        $validTo = $certificate ? (openssl_x509_parse($certificate)['validTo_time_t'] ?? null) : null;

        return $validTo ? CarbonImmutable::createFromTimestamp($validTo) : null;
    }
}
