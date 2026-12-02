<?php

namespace App\Support\ErrorReporting;

/**
 * A Log::* hívások context tömbje bármit tartalmazhat - leggyakrabban egy
 * \Throwable-t az 'exception' kulcs alatt (ezt teszi a Laravel default
 * report() folyamata is), de akár más, JSON-ba natívan nem szerializálható
 * objektumot is. A `logged_events.context` oszlop json castolt, ezért itt
 * mindent egyszerű, JSON-biztos alakra hozunk, MIELŐTT DB-be írnánk -
 * különben egy sima Throwable json_encode-ja szinte semmit nem adna vissza
 * (az Exception publikus propertyjei üresek), a hibaüzenet lényegi tartalma
 * (osztály/üzenet/file/line) pedig elveszne.
 *
 * A szöveges értékek (és a kivétel üzenete) maszkolva kerülnek be - az e-mail, token,
 * telefonszám és SQL-literál nem tárolódik (lásd SensitiveDataMasker), a nyers szöveg
 * csak a stderr/CloudWatch naplósorban él.
 *
 * A szövegeket érvényes UTF-8-ra tisztítja és levágja (egy hibás bájt a
 * json_encode-ot, egy tömeges SQL-üzenet a mentést buktatná el), a mélységet és
 * az elemszámot korlátozza, a végeredmény pedig soha nem nagyobb MAX_JSON_BYTES-nál.
 */
final class ContextSanitizer
{
    private const int STRING_MAX_BYTES = 2000;

    private const int MAX_DEPTH = 5;

    private const int MAX_ITEMS = 50;

    private const int MAX_JSON_BYTES = 30000;

    public static function sanitize(array $context): array
    {
        $sanitized = self::sanitizeArray($context, 0);

        $json = json_encode($sanitized, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if ($json === false || strlen($json) > self::MAX_JSON_BYTES) {
            // Az 'exception' kulcs a legfontosabb, azt megtartjuk, a többit eldobjuk.
            return array_filter([
                'exception' => $sanitized['exception'] ?? null,
                '_truncated' => true,
            ], fn ($value) => $value !== null);
        }

        return $sanitized;
    }

    private static function sanitizeArray(array $values, int $depth): array
    {
        $sanitized = [];

        foreach (array_slice($values, 0, self::MAX_ITEMS, true) as $key => $value) {
            $sanitized[is_string($key) ? TextSanitizer::clean($key, 200) : $key] = self::sanitizeValue($value, $depth);
        }

        return $sanitized;
    }

    private static function sanitizeValue(mixed $value, int $depth): mixed
    {
        if ($value instanceof \Throwable) {
            return [
                'class' => $value::class,
                'message' => self::maskedString($value->getMessage()),
                'file' => TextSanitizer::clean($value->getFile(), 255),
                'line' => $value->getLine(),
            ];
        }

        if (is_array($value)) {
            return $depth >= self::MAX_DEPTH ? '[...]' : self::sanitizeArray($value, $depth + 1);
        }

        if (is_object($value) && ! ($value instanceof \JsonSerializable)) {
            return self::maskedString(method_exists($value, '__toString') ? (string) $value : $value::class);
        }

        if (is_string($value)) {
            return self::maskedString($value);
        }

        return $value;
    }

    /**
     * Személyes adat nélküli (maszkolt), érvényes UTF-8-ra tisztított, levágott szöveg.
     */
    private static function maskedString(string $text): string
    {
        return TextSanitizer::clean(SensitiveDataMasker::mask($text, self::STRING_MAX_BYTES), self::STRING_MAX_BYTES);
    }
}
