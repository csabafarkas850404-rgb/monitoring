<?php

namespace App\Domain\Monitoring\Contracts;

use App\Domain\Monitoring\Support\SystemHostResolver;
use Illuminate\Container\Attributes\Bind;

/**
 * Egy hostnevet IP-címekre old fel. Külön interfész, hogy a tesztek hálózat
 * nélkül, kiszámítható címekkel tudják lefuttatni az SSRF-védelmet.
 */
#[Bind(SystemHostResolver::class)]
interface HostResolver
{
    /**
     * Az A és AAAA rekordok címei (üres tömb, ha a név nem oldható fel).
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
