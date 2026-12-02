<?php

namespace App\DTOs;

/**
 * Provider-független ÁFA/adó reprezentáció egy tételen.
 *
 * A ráta szándékosan string (pl. "27%", vagy speciális kódok mint "AAM" /
 * "TAM" a mentességekre) - ez a magyar számlázó providerek (Billingo,
 * Számlázz.hu) elterjedt formátuma, és a domainnek nem kell értelmeznie,
 * csak továbbadnia. Ha egy jövőbeli provider más formátumot vár, az adapter
 * felelőssége a leképezés.
 */
final class TaxData
{
    public function __construct(
        public readonly string $rate,
    ) {}
}
