<?php

namespace App\Domain\Monitoring\Checks;

/**
 * Egy ellenőrzés eredménye. Az uptime-ellenőrzéseknél (HTTP, TCP) a passed az
 * "elérhető" állapot, a többinél (SSL, DNS, domain, headerek) azt jelenti, hogy
 * az ellenőrzés hibátlan. Az error stabil hibakód (opcionális ": részlet"
 * résszel), a megjelenő szöveg ebből épül; a details az ellenőrzés-specifikus
 * adatok (lejárat, hiányzó headerek...).
 */
final readonly class CheckOutcome
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public bool $passed,
        public ?int $statusCode = null,
        public ?int $responseTimeMs = null,
        public ?string $error = null,
        public array $details = [],
    ) {}

    /**
     * @param  array<string, mixed>  $details
     */
    public static function passed(?int $statusCode = null, ?int $responseTimeMs = null, array $details = []): self
    {
        return new self(true, $statusCode, $responseTimeMs, null, $details);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function failed(string $error, ?int $statusCode = null, ?int $responseTimeMs = null, array $details = []): self
    {
        return new self(false, $statusCode, $responseTimeMs, mb_substr($error, 0, 255), $details);
    }
}
