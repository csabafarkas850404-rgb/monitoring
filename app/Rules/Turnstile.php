<?php

namespace App\Rules;

use App\Services\TurnstileVerifier;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Cloudflare Turnstile szerver oldali ellenőrzése (lásd
 * https://developers.cloudflare.com/turnstile/get-started/server-side-validation/).
 *
 * Amíg a services.turnstile.secret_key üres (lásd config/services.php
 * docblockja), ez a szabály mindig átmegy - a widget sem jelenik meg
 * (resources/views/components/turnstile.blade.php), így lokálban/teszteknél
 * nem kell hozzá valódi Cloudflare fiók.
 */
class Turnstile implements ValidationRule
{
    /**
     * Implicit: a hiányzó/üres tokenen is lefut (különben a Laravel a nem
     * implicit szabályt kihagyná, és a token elhagyásával a captcha
     * megkerülhető lenne - a lenti `! filled($value)` ág elérhetetlen volna).
     */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secretKey = config('services.turnstile.secret_key');

        if (! filled($secretKey)) {
            // Élesben a hiányzó kulcs azt jelenti, hogy a regisztráció, a
            // belépés és a jelszó-emlékeztető captcha nélkül fut - ezt (óránként
            // legfeljebb egyszer) jelezzük a hibajelentőn át. A kérést nem
            // utasítjuk el: egy hiányzó kulcs ne zárja ki az összes usert.
            if (app()->isProduction() && Cache::add('turnstile_not_configured_reported', true, now()->addHour())) {
                report(new RuntimeException('Turnstile: élesben nincs TURNSTILE_SECRET_KEY beállítva - a regisztráció, a belépés és a jelszó-emlékeztető captcha nélkül fut.'));
            }

            return;
        }

        if (! filled($value)) {
            $fail(__('auth.captcha_failed'));

            return;
        }

        if (! app(TurnstileVerifier::class)->verify((string) $value, request()->ip())) {
            $fail(__('auth.captcha_failed'));
        }
    }
}
