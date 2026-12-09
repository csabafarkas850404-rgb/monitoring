<?php

namespace App\Enums;

/**
 * Egy EU-s közösségi adószám ellenőrzésének (VIES) eredménye.
 */
enum VatVerification: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';

    /** A VIES (vagy a tagállami adatbázis) nem elérhető: sem érvényesnek, sem érvénytelennek nem tekinthető. */
    case Unavailable = 'unavailable';
}
