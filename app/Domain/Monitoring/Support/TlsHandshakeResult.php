<?php

namespace App\Domain\Monitoring\Support;

/**
 * A TLS-kézfogás eredménye. A certificate az openssl_x509_parse() kimenete;
 * a verified azt jelzi, hogy a lánc és a hostnév ellenőrzése is sikerült.
 */
final readonly class TlsHandshakeResult
{
    /**
     * @param  array<string, mixed>|null  $certificate
     */
    public function __construct(
        public bool $connected,
        public bool $verified,
        public ?array $certificate,
        public ?string $error = null,
    ) {}
}
