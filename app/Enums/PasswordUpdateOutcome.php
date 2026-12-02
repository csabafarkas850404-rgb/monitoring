<?php

namespace App\Enums;

/**
 * A jelszócsere (AccountPasswordService::update()) eredménye.
 */
enum PasswordUpdateOutcome
{
    /** Jelszó nélküli fióknál ez az első jelszó: nincs mit kijelentkeztetni. */
    case FirstPasswordSet;

    /** A jelszó megváltozott, a többi belépés (session, refresh token) érvénytelen. */
    case Changed;

    /** Az új jelszó megegyezik a régivel: nem történt változás. */
    case Unchanged;
}
