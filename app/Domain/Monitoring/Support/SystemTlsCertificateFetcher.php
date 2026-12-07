<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;

/**
 * Valódi TLS-kézfogás (stream_socket_client). Először teljes ellenőrzéssel
 * (lánc + hostnév) próbál csatlakozni; ha az ellenőrzés bukik, ellenőrzés
 * nélkül újra, hogy a tanúsítvány adatai (lejárat, név) így is kiolvashatók
 * legyenek, és a hiba oka megállapítható legyen.
 */
class SystemTlsCertificateFetcher implements TlsCertificateFetcher
{
    public function fetch(string $address, int $port, string $host, int $timeoutSeconds): TlsHandshakeResult
    {
        $verified = $this->handshake($address, $port, $host, $timeoutSeconds, true);

        if ($verified['connected']) {
            return new TlsHandshakeResult(true, true, $verified['certificate']);
        }

        $unverified = $this->handshake($address, $port, $host, $timeoutSeconds, false);

        if (! $unverified['connected']) {
            return new TlsHandshakeResult(false, false, null, $unverified['error'] ?? $verified['error']);
        }

        return new TlsHandshakeResult(true, false, $unverified['certificate'], $verified['error']);
    }

    /**
     * @return array{connected: bool, certificate: array<string, mixed>|null, error: string|null}
     */
    private function handshake(string $address, int $port, string $host, int $timeoutSeconds, bool $verify): array
    {
        $target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "[{$address}]" : $address;

        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'peer_name' => $host,
            'SNI_enabled' => true,
            'SNI_server_name' => $host,
        ]]);

        $client = @stream_socket_client("ssl://{$target}:{$port}", $errorCode, $errorMessage, $timeoutSeconds, STREAM_CLIENT_CONNECT, $context);

        if ($client === false) {
            return ['connected' => false, 'certificate' => null, 'error' => $errorMessage !== '' ? $errorMessage : "error {$errorCode}"];
        }

        $resource = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);

        $parsed = $resource ? openssl_x509_parse($resource) : false;

        return ['connected' => true, 'certificate' => $parsed === false ? null : $parsed, 'error' => null];
    }
}
