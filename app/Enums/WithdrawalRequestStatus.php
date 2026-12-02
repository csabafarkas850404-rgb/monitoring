<?php

namespace App\Enums;

/**
 * Egy elállási nyilatkozat (WithdrawalRequest) feldolgozási állapota.
 */
enum WithdrawalRequestStatus: string
{
    /** Beérkezett, az admin még nem számolt el vele. */
    case Pending = 'pending';

    /** Az admin a Visszatérítések oldalon visszatérítést utalt hozzá. */
    case Refunded = 'refunded';

    /** Az admin megjegyzéssel lezárta visszatérítés nélkül (pl. határidőn túli, duplikált). */
    case Closed = 'closed';
}
