<?php

namespace App\Support;

/**
 * Az audit naplóba (DynamoDB + S3, lásd App\Jobs\RecordHybridAuditLogJob)
 * kerülő old_values/new_values-ban SOHA nem szabad jelszónak, tokennek,
 * vagy más hitelesítő adatnak megjelennie - ezt a helpert használja minden
 * auditáló hely (App\Traits\HasQueuedAudits, App\Listeners\Log*).
 *
 * Két védelmi réteg (defense in depth), NEM csak egy:
 * 1. Explicit "hidden" kulcslista (a hívó adja át, tipikusan
 *    $model->getHidden()) - amit a fejlesztő már úgyis eldöntött, hogy
 *    érzékeny (pl. User::password, remember_token).
 * 2. Kulcsnév-minta alapú felismerés - VÉDELMI HÁLÓ arra az esetre, ha
 *    valaki a jövőben új érzékeny mezőt vesz fel egy auditált modellen,
 *    és elfelejti a $hidden listához adni. Ez a réteg a $hidden-től
 *    FÜGGETLENÜL is működik.
 *
 * FONTOS: a kulcsot NEM töröljük, csak az értéket cseréljük placeholderre
 * - így az audit trailből még mindig kiderül, HOGY egy érzékeny mező
 * megváltozott (ami önmagában is releváns biztonsági információ, pl.
 * "mikor változott meg valakinek a jelszava"), csak az ÉRTÉKE nem
 * szivárog ki. Ha a kulcsot simán eldobnánk, egy olyan módosítás, ami
 * KIZÁRÓLAG érzékeny mezőt érintett, nyomtalanul eltűnne az audit
 * trailből.
 */
class AuditRedaction
{
    private const string PLACEHOLDER = '[REDACTED]';

    /**
     * A GDPR 17. cikk (törléshez való jog) szerinti fiók-anonimizáláskor
     * (lásd App\Jobs\RedactUserAuditTrailJob / App\Services\AccountDeletionService)
     * használt, SZŰKEBB kulcslista, mint a redact() - szándékosan csak a
     * "közvetlenül azonosító" mezőkre (név, email), NEM a redact()-tal azonos
     * hitelesítő-adat mintára. A kettő külön metódus, mert eltérő pillanatban,
     * eltérő okból fut le: a redact() minden íráskor lefut (hitelesítő adat
     * sosem kerülhet be), ez itt csak TÖRLÉSKOR, utólag, a már meglévő
     * bejegyzéseken.
     */
    private const string PERSONAL_DATA_KEY_PATTERN = '/^(name|email|pending_email|attempted_email|phone_masked)$/i';

    /**
     * Case-insensitive, kulcsnévre illesztett minta - szándékosan a
     * "hitelesítő adat"-szerű mezőkre szűkítve (jelszó, token, API-kulcs,
     * bankkártya-adat), NEM általános PII-ra (pl. cím, adószám) - azok egy
     * számlázási audit trailben pont hogy KELLENEK, a cél itt csak a
     * fiók-átvételre/csalásra közvetlenül felhasználható adatok kiszűrése.
     */
    private const string SENSITIVE_KEY_PATTERN = '/password|passwd|pwd|secret|token|api[_-]?key|private[_-]?key|card[_-]?number|\bcvv\b|\bcvc\b|\bssn\b/i';

    /**
     * @param  array<string, mixed>  $attributes
     * @param  string[]  $additionalHiddenKeys  tipikusan $model->getHidden()
     * @return array<string, mixed> ugyanazok a kulcsok, az érzékenyek
     *                              értéke placeholderre cserélve
     */
    public static function redact(array $attributes, array $additionalHiddenKeys = []): array
    {
        $hidden = array_flip($additionalHiddenKeys);

        $redacted = [];
        foreach ($attributes as $key => $value) {
            $redacted[$key] = (isset($hidden[$key]) || preg_match(self::SENSITIVE_KEY_PATTERN, (string) $key))
                ? self::PLACEHOLDER
                : $value;
        }

        return $redacted;
    }

    /**
     * Csak a "közvetlenül azonosító" mezőket (név, email címek, maszkolt
     * telefonszám) cseréli
     * placeholderre - lásd PERSONAL_DATA_KEY_PATTERN docblockja. A kulcsokat
     * itt is megtartjuk (nem dobjuk el), ugyanazon indokból, mint redact()-nál.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function redactPersonalData(array $attributes): array
    {
        $redacted = [];
        foreach ($attributes as $key => $value) {
            $redacted[$key] = preg_match(self::PERSONAL_DATA_KEY_PATTERN, (string) $key)
                ? self::PLACEHOLDER
                : $value;
        }

        return $redacted;
    }
}
