<?php

namespace App\Http\Middleware;

use App\Support\FixedWindowCounter;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Illuminate\Routing\Middleware\ThrottleRequests könnyített változata
 * ("throttle.light", lásd bootstrap/app.php) - a standard throttle a válasz
 * ELKÉSZÜLTE UTÁN is újraolvassa a számlálót (RateLimiter::attempts() ->
 * Cache::get()), hogy fel tudja építeni az X-RateLimit-* válaszfejléceket
 * (lásd ThrottleRequests::handleRequest()). Ezeket a fejléceket a webes
 * kliensünk sosem olvassa (a heartbeat-beaconök fire-and-forget módon,
 * a többi végpont axios-szal vagy sima űrlappal hív), ezért ez a middleware
 * csak a KÉRÉS ELŐTTI ellenőrzést + számlálást végzi el. Eredetileg a
 * presence-, location- és CSRF-heartbeatekhez készült (ThrottleHeartbeat
 * néven); azóta minden olyan webes végpont ezt használja, aminek csak
 * visszaélés elleni korlát kell (chat-üzenet, jelentés, avatar stb., lásd
 * routes/web.php).
 *
 * Redis cache-store mellett (élesben) a számlálás EGYETLEN Redis-kör
 * (lásd App\Support\FixedWindowCounter): a RateLimiter tooManyAttempts()/hit()
 * párosa 4 kört jelentett (GET, két ADD-script, INCRBY), a standard
 * throttle a fejlécekkel együtt 5-öt. Más store-oknál (tesztek: array) a
 * RateLimiter-re esik vissza, ugyanazzal a fix ablakos szemantikával.
 *
 * A harmadik paraméter ("throttle.light:12,1,presence") a számláló
 * kulcsának előtagja: előtag nélkül a kulcs csak a user (vagy az IP)
 * azonosítója, és minden más előtag nélküli throttle közös számlálót kapna
 * vele - lásd routes/web.php. A kulcs alakja: lásd keyFor().
 */
class LightThrottle
{
    public function __construct(private readonly FixedWindowCounter $counter) {}

    public function handle(Request $request, Closure $next, int $maxAttempts, int $decayMinutes = 1, string $prefix = ''): Response
    {
        $key = $this->keyFor($request, $prefix);

        $retryAfter = $this->counter->hit($key, $maxAttempts, 60 * $decayMinutes);

        if ($retryAfter !== null) {
            // A Retry-After fejléc megmondja a kliensnek, mennyi idő múlva próbálkozhat újra (a
            // webes kliens ebből ír "próbáld újra X múlva" üzenetet, lásd avatar-cropper.js).
            // Az üzenet JSON-kérésre a kliensig jut (lásd resources/js/http-errors.js), ezért a user nyelvén adjuk meg.
            throw new ThrottleRequestsException(__('errors.429.text'), null, ['Retry-After' => $retryAfter]);
        }

        return $next($request);
    }

    /**
     * Tömör számláló-kulcs: "{előtag}:u{user-id}" belépett usernél, "{előtag}:ip{ip}"
     * vendégnél (előtag nélkül csak a "u{id}" / "ip{ip}"). A típusjelölő ('u' / 'ip')
     * miatt egy user-azonosító sosem ütközhet IP-címmel; az IPv6-cím kettőspontjai
     * a kulcs végén vannak, így nem zavarják az elemzést. A korábbi sha1() 40
     * karakteres kulcsot adott minden aktív userhez és útvonal-ablakhoz, miközben
     * egy IPv4-címnél a hash adatvédelmi nyereséget sem hozott (4 milliárd cím
     * azonnal visszafejthető).
     */
    private function keyFor(Request $request, string $prefix): string
    {
        $userId = $request->user()?->getAuthIdentifier();
        $subject = $userId !== null ? 'u'.$userId : 'ip'.$request->ip();

        return $prefix !== '' ? $prefix.':'.$subject : $subject;
    }
}
