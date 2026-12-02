<?php

namespace App\Enums;

/**
 * Miért őrzünk meg egy jelet (e-mail, kártya, eszköz; hash-ként) a fiók törlése után - lásd
 * App\Services\AbuseBlocklistService.
 */
enum AbuseBlocklistReason: string
{
    /**
     * Felfüggesztett (tiltott) fiók jele. E-mailnél a regisztráció tiltott; kártyánál és
     * eszköznél az új fiók automatikusan korlátozott állapotba kerül, admin ellenőrzésre.
     */
    case Banned = 'banned';

    /**
     * Vásárlással rendelkező, törölt fiók (e-mail, kártya): a regisztrációt NEM
     * akadályozza, de az új fiókra a megőrzési időn belül nem adunk újabb önkiszolgáló
     * visszatérítést, és az admin figyelmeztetést kap az elállási kérésnél
     * ("használ, töröl, újraregisztrál, újra elál" visszaélés ellen).
     */
    case DeletedWithPurchase = 'deleted_with_purchase';
}
