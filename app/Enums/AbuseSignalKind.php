<?php

namespace App\Enums;

/**
 * Visszaélés elleni jel fajtája - lásd App\Services\AbuseBlocklistService.
 */
enum AbuseSignalKind: string
{
    case Email = 'email';

    /** A Stripe kártya-ujjlenyomata (card.fingerprint) - ugyanaz a kártyaszám mindig ugyanazt adja. */
    case Card = 'card';

    /**
     * Az SMS-kóddal igazolt telefonszám (E.164). Csak tiltott fiókok esetén őrizzük (a vásárlásos
     * törlésnél nem), és csak a hash-ét - lásd AbuseSignalService.
     */
    case Phone = 'phone';
}
