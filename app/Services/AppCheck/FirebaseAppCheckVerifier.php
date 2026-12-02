<?php

namespace App\Services\AppCheck;

use App\Contracts\AppCheckVerifier;
use App\Exceptions\AppCheckVerificationException;
use Google\Auth\Cache\FileSystemCacheItemPool;
use GuzzleHttp\Exception\GuzzleException;
use Kreait\Firebase\Contract\AppCheck;
use Kreait\Firebase\Contract\AppCheckWithReplayProtection;
use Kreait\Firebase\Exception\AppCheck\FailedToVerifyAppCheckReplayProtection;
use Kreait\Firebase\Exception\AppCheckException;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Http\HttpClientOptions;
use Psr\Http\Client\ClientExceptionInterface;
use Throwable;
use UnexpectedValueException;

/**
 * A Firebase App Check token ellenőrzése a kreait/firebase-php csomaggal.
 *
 * Normál ellenőrzés: helyi JWT-ellenőrzés a Google nyilvános kulcsaival (JWKS,
 * https://firebaseappcheck.googleapis.com/v1/jwks), amit a csomag 6 órára
 * tartós (fájl alapú) cache-be tesz - normál esetben nincs hálózati hívás.
 * Replay-védett ($consume): +1 Firebase API-hívás a token elhasználására.
 *
 * Hibabesorolás: a hibás/lejárt/idegen tokent a csomag és a JWT-könyvtár
 * egyaránt FailedToVerifyAppCheckToken-be csomagolja, ezért a kivétel-láncban
 * keresünk HTTP-kliens hibát vagy a kulcskészlet nem 200-as válaszát (a Google
 * kulcsai elérhetetlenek, és a cache lejárt vagy nincs benne a token kulcsa);
 * az infrastruktúra-hiba (unavailable) az érvénytelen tokentól (invalid_token)
 * elkülönül, mert más a teendő (nem a kliens a hibás), és enforce módban csak
 * ez kerül a hibajelentőbe.
 */
class FirebaseAppCheckVerifier implements AppCheckVerifier
{
    /**
     * A php-jwt CachedKeySet ezzel az üzenet-előtaggal dob UnexpectedValueException-t,
     * ha a kulcskészlet (JWKS) lekérése nem 200-as választ ad.
     */
    private const string JWKS_HTTP_ERROR_PREFIX = 'HTTP Error:';

    /**
     * @param  (AppCheck&AppCheckWithReplayProtection)|null  $appCheck  csak teszthez; alapból a Firebase-konfigurációból épül
     */
    public function __construct(private (AppCheck&AppCheckWithReplayProtection)|null $appCheck = null) {}

    public function verify(string $token, bool $consume = false): string
    {
        $appCheck = $this->appCheck();

        try {
            $response = $consume
                ? $appCheck->verifyTokenWithReplayProtection($token)
                : $appCheck->verifyToken($token);
        } catch (FailedToVerifyAppCheckReplayProtection $e) {
            throw new AppCheckVerificationException('unavailable', true, 'App Check replay-ellenőrzés sikertelen: '.$e->getMessage(), $e);
        } catch (AppCheckException $e) {
            throw $this->isTransportFailure($e)
                ? new AppCheckVerificationException('unavailable', true, 'App Check kulcsok nem elérhetők: '.$e->getMessage(), $e)
                : new AppCheckVerificationException('invalid_token', false, $e->getMessage(), $e);
        } catch (Throwable $e) {
            // Pl. hiányzó claim a dekódolt tokenben: a token hibás, nem az infrastruktúra.
            throw new AppCheckVerificationException('invalid_token', false, $e->getMessage(), $e);
        }

        if ($response->alreadyConsumed === true) {
            throw new AppCheckVerificationException('replayed');
        }

        return $response->appId;
    }

    private function appCheck(): AppCheck&AppCheckWithReplayProtection
    {
        if ($this->appCheck !== null) {
            return $this->appCheck;
        }

        if (! filled(config('services.firebase.credentials'))) {
            throw new AppCheckVerificationException('not_configured', true, 'App Check: nincs FIREBASE_CREDENTIALS beállítva.');
        }

        try {
            return $this->appCheck = (new Factory)
                ->withServiceAccount(config('services.firebase.credentials'))
                ->withKeySetCache(new FileSystemCacheItemPool((string) config('mobile.app_check.key_cache_path')))
                ->withHttpClientOptions(HttpClientOptions::default()
                    ->withConnectTimeout((float) config('services.firebase.connect_timeout'))
                    ->withTimeout((float) config('services.firebase.timeout')))
                ->createAppCheck();
        } catch (Throwable $e) {
            throw new AppCheckVerificationException('not_configured', true, 'App Check kliens nem hozható létre: '.$e->getMessage(), $e);
        }
    }

    private function isTransportFailure(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ClientExceptionInterface || $cause instanceof GuzzleException) {
                return true;
            }

            if ($cause instanceof UnexpectedValueException && str_starts_with($cause->getMessage(), self::JWKS_HTTP_ERROR_PREFIX)) {
                return true;
            }
        }

        return false;
    }
}
