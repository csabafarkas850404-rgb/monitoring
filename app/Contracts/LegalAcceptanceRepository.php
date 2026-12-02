<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface LegalAcceptanceRepository
{
    /**
     * A user összes elfogadási rekordja, dátum szerint csökkenő sorrendben,
     * a hozzá tartozó dokumentummal együtt.
     */
    public function getHistoryForUser(int|string $userId): Collection;

    /**
     * A user legutóbbi elfogadása egy adott type + region_code kombinációra.
     * Ez kb csak régióváltásnál van használva.
     */
    public function getAcceptanceForUser(string $type, string $regionCode, int|string $userId): ?object;

    public function logAcceptance(array $attributes): void;
}
