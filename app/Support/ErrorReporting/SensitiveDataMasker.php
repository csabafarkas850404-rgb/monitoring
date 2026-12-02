<?php

namespace App\Support\ErrorReporting;

/**
 * A GitHubra (workflow-naplókba, onnan Claude-hoz) küldött hibaüzenetből kiveszi a
 * személyes adatot. Egy adatbázis-hibánál az üzenet a teljes SQL-t a beírt
 * értékekkel hordozza (e-mail, telefonszám, token), a "Duplicate entry '...'"
 * és a PostgreSQL "Key (email)=(...)" részletek is az értéket mutatják.
 *
 * Az SQL-literálokat, az e-mail-címeket, a plusz-jeles telefonszámokat és az
 * átlátszatlan tokeneket cseréli le; az SQL szerkezete, a táblák/oszlopok nevei és
 * a hibakódok megmaradnak, így a hiba továbbra is érthető.
 */
final class SensitiveDataMasker
{
    public static function mask(string $message, int $maxChars): string
    {
        $message = TextSanitizer::clean($message, 65000);

        // Duplikált kulcs: az érték a hibaüzenet része (MySQL és PostgreSQL).
        $message = preg_replace("/(Duplicate entry )'(?:[^'\\\\]|\\\\.|'')*'/i", "$1'?'", $message) ?? $message;
        $message = preg_replace('/(\)=)\((?:[^()]|\([^()]*\))*\)/', '$1(?)', $message) ?? $message;

        // Az SQL szövege ("(Connection: ..., SQL: ...)"): minden idézőjeles literál.
        $sqlStart = stripos($message, 'SQL:');
        if ($sqlStart !== false) {
            $head = substr($message, 0, $sqlStart);
            $sql = substr($message, $sqlStart);
            $sql = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "'?'", $sql) ?? $sql;
            $sql = preg_replace('/"(?:[^"\\\\]|\\\\.)*"/s', '"?"', $sql) ?? $sql;
            $message = $head.$sql;
        }

        $patterns = [
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[email]',
            '/\beyJ[\w\-]+\.[\w\-]+\.[\w\-]+/' => '[token]',
            '/\bBearer\s+[A-Za-z0-9._~+\/=\-]{10,}/i' => 'Bearer [token]',
            '/\+\d[\d\s().\-]{7,}\d/' => '[phone]',
            // Átlátszatlan azonosító: legalább 24 jegy/betű/_/-, benne betű ÉS számjegy is.
            '/\b(?=[A-Za-z0-9_\-]*\d)(?=[A-Za-z0-9_\-]*[A-Za-z])[A-Za-z0-9_\-]{24,}\b/' => '[token]',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $message = preg_replace($pattern, $replacement, $message) ?? $message;
        }

        return mb_strlen($message) > $maxChars ? mb_substr($message, 0, $maxChars).'… [csonkolva]' : $message;
    }
}
