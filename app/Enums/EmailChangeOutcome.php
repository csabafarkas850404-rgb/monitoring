<?php

namespace App\Enums;

/**
 * Az e-mail-cím cseréjének megerősítése (AccountEmailChangeService::confirm())
 * eredménye.
 */
enum EmailChangeOutcome
{
    /** A cím megváltozott, az új cím megerősítettnek számít. */
    case Changed;

    /** Az új címet közben másik fiók lefoglalta: a függő csere megszűnt. */
    case EmailTaken;

    /** Nincs függő csere, vagy a link nem az aktuális függő címhez tartozik. */
    case Invalid;
}
