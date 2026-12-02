<?php

namespace App\Enums;

/**
 * A lokális reset (lásd App\Services\LocalEnvironmentResetService) mit tegyen
 * a jogi alapadatokkal (legal_regions, legal_countries, legal_documents,
 * legal_document_countries - a felhasználói elfogadások, legal_acceptances,
 * mindig törlődnek).
 */
enum LegalResetMode: string
{
    /** A törlés előtti tartalom visszatöltése (az S3-as hivatkozásokkal együtt). */
    case Keep = 'keep';

    /** Az alap LegalComplianceSeeder futtatása. */
    case Seed = 'seed';

    /** Üresen marad, az admin felületen kell felvenni. */
    case None = 'none';
}
