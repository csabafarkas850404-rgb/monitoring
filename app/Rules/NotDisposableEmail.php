<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rövid, kézzel karbantartott lista a legelterjedtebb "eldobható"
 * (disposable/temporary) email szolgáltatókról - NEM egy teljes, naprakész
 * adatbázis (ahhoz külső API/csomag kellene, pl. egy rendszeresen frissülő
 * lista letöltése), csak egy olcsó, karbantartás-igény nélküli első szűrő a
 * legnyilvánvalóbb, tömeges hamis regisztrációk ellen.
 */
class NotDisposableEmail implements ValidationRule
{
    private const BLOCKED_DOMAINS = [
        'mailinator.com',
        '10minutemail.com',
        'guerrillamail.com',
        'tempmail.com',
        'temp-mail.org',
        'throwawaymail.com',
        'yopmail.com',
        'trashmail.com',
        'sharklasers.com',
        'getnada.com',
        'dispostable.com',
        'maildrop.cc',
        'fakeinbox.com',
        'mailnesia.com',
        'mintemail.com',
        '33mail.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_contains($value, '@')) {
            return;
        }

        $domain = strtolower(trim(substr($value, strrpos($value, '@') + 1)));

        if (in_array($domain, self::BLOCKED_DOMAINS, true)) {
            $fail(__('auth.disposable_email'));
        }
    }
}
