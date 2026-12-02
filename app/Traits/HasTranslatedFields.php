<?php

namespace App\Traits;

use App\Support\Localization;

/**
 * Egyszerű, DB-oldali (json cast-olt {hu,en,de,...} tömb) fordítás-tárolás
 * a GYIK tartalmához (App\Models\FaqCategory::$title, App\Models\FaqItem::
 * $question/$answer) - nincs külön fordítási tábla, mert a tartalom kicsi
 * és mindig a támogatott locale-ok köre (config('language-selector.locales')),
 * így egy JSON oszlop elég, admin CRUD-ból is egyszerűen szerkeszthető.
 */
trait HasTranslatedFields
{
    /**
     * @param  array<string, string>|null  $overrideValues  ha nincs megadva, a modell mentett attribútumát olvassa
     */
    public function translated(string $field, ?string $locale = null, ?array $overrideValues = null): ?string
    {
        return Localization::pick($overrideValues ?? ($this->{$field} ?? []), $locale);
    }
}
