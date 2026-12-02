<?php

namespace App\Http\Middleware;

use App\Contracts\AppCheckVerifier;
use App\Exceptions\AppCheckVerificationException;
use App\Services\TurnstileVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A mobilapp eszköz-hitelesítése ('api.app-check'): Firebase App Check (Play
 * Integrity Androidon, App Attest / DeviceCheck iOS-en). Az app a tokent az
 * X-Firebase-AppCheck fejlécben küldi. A vendég auth-végpontokon és a pénzbe
 * kerülő (SMS, e-mail, AI) végpontokon ez adja azt, amit a webes oldalon a
 * Turnstile és a bot-block: a kérés valódi, aláírt appból jön.
 *
 * Opció: 'api.app-check:consume' - egyszer használatos (replay-védett)
 * ellenőrzés, +1 Firebase API-hívással; csak a legdrágább végpontokon (SMS,
 * regisztráció). Az app ezekhez korlátozott felhasználású (limited-use) tokent
 * kér.
 *
 * Módok (config/mobile.php 'app_check.mode'):
 *  - off: semmit nem csinál, nulla I/O;
 *  - report: ellenőriz (ha van fejléc), de MINDENT átenged; a hibát (hiányzó,
 *    érvénytelen, ismeretlen app, nem elérhető ellenőrzés) a hibajelentőn át
 *    óránként okonként egyszer jelzi. A bevezetés mérő fázisa: megmutatja,
 *    hány valódi kliens bukna el.
 *  - enforce: hiányzó/érvénytelen token 403 app_check_failed.
 *
 * Tartalék (Turnstile): Play Integrity / App Attest nélküli eszközökön (pl.
 * Google-szolgáltatások nélküli Huawei) az app egy Turnstile WebView-t mutat,
 * és az eredményt az X-Turnstile-Token fejlécben küldi. Csak akkor fogadjuk el,
 * ha a 'turnstile_fallback' be van kapcsolva ÉS a Turnstile titkos kulcsa be
 * van állítva. A Turnstile-token egyszer használatos (a Cloudflare utasítja el
 * az ismétlést), tehát a 'consume' végpontokon is érvényes.
 *
 * Infrastruktúra-hiba (a Google kulcsai elérhetetlenek és nincs cache-elt
 * példány, a replay-hívás elbukott, nincs Firebase-hitelesítés): enforce
 * módban zárva marad (403) - a nyitott meghibásodás minden védelmet kikapcsolna
 * épp egy kiesés idején -, kivéve érvényes Turnstile-tartalék tokennél. Ezt
 * minden módban jelentjük, hogy a tulajdonos tudjon róla.
 */
class RequireAppCheck
{
    public const string TOKEN_HEADER = 'X-Firebase-AppCheck';

    public const string TURNSTILE_HEADER = 'X-Turnstile-Token';

    public const string MODE_OFF = 'off';

    public const string MODE_REPORT = 'report';

    public const string MODE_ENFORCE = 'enforce';

    public function __construct(
        private readonly AppCheckVerifier $verifier,
        private readonly TurnstileVerifier $turnstile,
    ) {}

    /**
     * A beállított mód; ismeretlen érték kikapcsolt (off).
     */
    public static function mode(): string
    {
        $mode = strtolower(trim((string) config('mobile.app_check.mode')));

        return in_array($mode, [self::MODE_REPORT, self::MODE_ENFORCE], true) ? $mode : self::MODE_OFF;
    }

    /**
     * @param  string  ...$options  'consume': replay-védett ellenőrzés
     */
    public function handle(Request $request, Closure $next, string ...$options): Response
    {
        $mode = self::mode();

        if ($mode === self::MODE_OFF) {
            return $next($request);
        }

        $failure = $this->verifyDevice($request, in_array('consume', $options, true));

        if ($failure === null) {
            return $next($request);
        }

        if ($this->passesTurnstileFallback($request)) {
            // Az infrastruktúra-hibát a tartalékkal átjutó kérésnél is jelezzük.
            if ($failure->infrastructure) {
                $this->reportOnce($failure, $request, $mode);
            }

            return $next($request);
        }

        // Enforce módban a hiányzó/érvénytelen token rutinszerű (botok), azt nem
        // jelentjük; az infrastruktúra-hiba viszont minden módban a tulajdonosé.
        if ($mode === self::MODE_REPORT || $failure->infrastructure) {
            $this->reportOnce($failure, $request, $mode);
        }

        if ($mode === self::MODE_REPORT) {
            return $next($request);
        }

        return response()->json([
            'message' => __('api-errors.app_check_failed'),
            'error' => 'app_check_failed',
        ], Response::HTTP_FORBIDDEN);
    }

    /**
     * Null, ha az eszköz tokenje érvényes és az app engedélyezett.
     */
    private function verifyDevice(Request $request, bool $consume): ?AppCheckVerificationException
    {
        $token = trim((string) $request->header(self::TOKEN_HEADER));

        if ($token === '') {
            return new AppCheckVerificationException('missing');
        }

        try {
            $appId = $this->verifier->verify($token, $consume);
        } catch (AppCheckVerificationException $e) {
            return $e;
        }

        $allowedAppIds = (array) config('mobile.app_check.app_ids');

        if ($allowedAppIds !== [] && ! in_array($appId, $allowedAppIds, true)) {
            return new AppCheckVerificationException('unknown_app', false, 'A token app_id-ja nincs az engedélyezettek között: '.mb_substr($appId, 0, 80));
        }

        return null;
    }

    private function passesTurnstileFallback(Request $request): bool
    {
        if (! config('mobile.app_check.turnstile_fallback') || ! $this->turnstile->isConfigured()) {
            return false;
        }

        $token = trim((string) $request->header(self::TURNSTILE_HEADER));

        return $token !== '' && $this->turnstile->verify($token, $request->ip());
    }

    /**
     * Okonként és módonként óránként legfeljebb egy jelentés, hogy a
     * hibajelentőt egy botforgalom ne árassza el.
     */
    private function reportOnce(AppCheckVerificationException $failure, Request $request, string $mode): void
    {
        if (! Cache::add('app_check_reported:'.$mode.':'.$failure->reason, true, now()->addHour())) {
            return;
        }

        report(new RuntimeException(sprintf(
            'App Check (%s): %s%s - %s %s (platform: %s, verzió: %s). Óránként okonként egyszer jelentve.',
            $mode,
            $failure->reason,
            $failure->infrastructure ? ' [infrastruktúra-hiba]' : '',
            $request->getMethod(),
            $request->path(),
            mb_substr((string) $request->header(EnforceMinimumAppVersion::PLATFORM_HEADER), 0, 16) ?: '-',
            mb_substr((string) $request->header(EnforceMinimumAppVersion::VERSION_HEADER), 0, 16) ?: '-',
        ).($failure->getMessage() !== $failure->reason ? ' '.$failure->getMessage() : ''), 0, $failure));
    }
}
