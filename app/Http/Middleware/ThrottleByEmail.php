<?php

namespace App\Http\Middleware;

use App\Support\FixedWindowCounter;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

/**
 * E-mail-címenkénti, IP-független korlát ("throttle.email:előtag,max,perc"):
 * a kérésben küldött e-mail-cím a kulcs, bárhonnan is jön a kérés.
 *
 * Az IP-nkénti korlát (throttle) elosztott, sok IP-ről érkező támadásnál nem
 * véd egy konkrét cím ellen (jelszópróba, regisztráció- és levélküldés-
 * áradat). Ez a kettő kiegészíti egymást. A mobil API belépés, regisztráció,
 * aktiválás-újraküldés és jelszó-visszaállítás route-jain van (a belépés
 * hibás-próbálkozás számlálója az ApiLoginRequest-ben).
 *
 * A címet a body email mezőjéből olvassa, vagy - a jelszó-visszaállító
 * linkből - az encrypted_email mezőből. Cím nélküli kérésnél nem korlátoz:
 * azt a validáció úgyis elutasítja.
 */
class ThrottleByEmail
{
    public function __construct(private readonly FixedWindowCounter $counter) {}

    public function handle(Request $request, Closure $next, string $prefix, int $maxAttempts, int $decayMinutes): Response
    {
        $email = $this->emailOf($request);

        if ($email === null) {
            return $next($request);
        }

        $key = 'email:'.$prefix.':'.sha1($email);

        // Számol és ellenőriz egy lépésben (Redisen egy kör, lásd
        // FixedWindowCounter) - a korábbi tooManyAttempts() + hit() 4 kör volt.
        $retryAfter = $this->counter->hit($key, $maxAttempts, $decayMinutes * 60);

        if ($retryAfter !== null) {
            throw new ThrottleRequestsException(__('errors.429.text'), null, ['Retry-After' => $retryAfter]);
        }

        return $next($request);
    }

    private function emailOf(Request $request): ?string
    {
        $email = $request->input('email');

        if (! is_string($email) && is_string($request->input('encrypted_email'))) {
            try {
                $email = Crypt::decryptString($request->input('encrypted_email'));
            } catch (DecryptException) {
                return null;
            }
        }

        return is_string($email) && $email !== '' ? mb_strtolower(trim($email)) : null;
    }
}
