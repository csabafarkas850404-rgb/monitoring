<?php

namespace App\Support\ErrorReporting;

/**
 * A hibabejelentő szöveges mezőinek (üzenet, hívási lánc, kontextus) mentés
 * előtti tisztítása. Egy tömeges adatbázis-írás hibájának üzenete a teljes SQL-t
 * tartalmazza az összes értékkel (akár több száz KB), egy hibás karakterkódolású
 * üzenet pedig MySQL-en elbuktatná az INSERT-et - a rögzítés ilyenkor csendben
 * elszállt volna, és a hiba sehová sem kerül be.
 */
final class TextSanitizer
{
    private const string TRUNCATION_MARKER = '… [csonkolva]';

    /**
     * Érvényes UTF-8-ra hozza (a hibás bájtokat a mb_substitute_character, alapból "?" váltja), kiveszi a NUL
     * karaktereket, és legfeljebb $maxBytes bájtra vágja (karaktert nem szakít el).
     */
    public static function clean(?string $text, int $maxBytes): string
    {
        $text = str_replace("\0", '', mb_scrub((string) $text, 'UTF-8'));

        if (strlen($text) <= $maxBytes) {
            return $text;
        }

        $markerLength = strlen(self::TRUNCATION_MARKER);

        return mb_strcut($text, 0, max(0, $maxBytes - $markerLength), 'UTF-8').self::TRUNCATION_MARKER;
    }

    public static function cleanNullable(?string $text, int $maxBytes): ?string
    {
        return $text === null ? null : self::clean($text, $maxBytes);
    }
}
