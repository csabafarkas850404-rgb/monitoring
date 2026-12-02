<?php

namespace Tests\Unit\Services;

use App\Exceptions\AppCheckVerificationException;
use App\Services\AppCheck\FirebaseAppCheckVerifier;
use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Kreait\Firebase\AppCheck\AppCheckToken;
use Kreait\Firebase\AppCheck\AppCheckTokenOptions;
use Kreait\Firebase\AppCheck\DecodedAppCheckToken;
use Kreait\Firebase\AppCheck\VerifyAppCheckTokenResponse;
use Kreait\Firebase\Contract\AppCheck;
use Kreait\Firebase\Contract\AppCheckWithReplayProtection;
use Kreait\Firebase\Exception\AppCheck\FailedToVerifyAppCheckReplayProtection;
use Kreait\Firebase\Exception\AppCheck\FailedToVerifyAppCheckToken;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;
use UnexpectedValueException;

/**
 * A Firebase App Check válaszainak és hibáinak besorolása (érvényes, elhasznált,
 * érvénytelen token, illetve infrastruktúra-hiba) - a kreait klienst egy
 * kézzel írt helyettesítő adja, hálózati hívás nincs.
 */
class FirebaseAppCheckVerifierTest extends TestCase
{
    private const string APP_ID = '1:123456:android:abcdef';

    public function test_it_returns_the_app_id_of_a_valid_token(): void
    {
        $verifier = new FirebaseAppCheckVerifier($this->appCheck(fn () => $this->response()));

        $this->assertSame(self::APP_ID, $verifier->verify('token'));
    }

    public function test_an_already_consumed_token_is_rejected_as_replayed(): void
    {
        $verifier = new FirebaseAppCheckVerifier($this->appCheck(fn () => $this->response(alreadyConsumed: true)));

        $failure = $this->failureOf(fn () => $verifier->verify('token', consume: true));

        $this->assertSame('replayed', $failure->reason);
        $this->assertFalse($failure->infrastructure);
    }

    #[DataProvider('failureProvider')]
    public function test_failures_are_classified_as_invalid_tokens_or_infrastructure(Throwable $exception, string $expectedReason, bool $expectedInfrastructure): void
    {
        $verifier = new FirebaseAppCheckVerifier($this->appCheck(fn () => throw $exception));

        $failure = $this->failureOf(fn () => $verifier->verify('token'));

        $this->assertSame($expectedReason, $failure->reason);
        $this->assertSame($expectedInfrastructure, $failure->infrastructure);
    }

    /**
     * @return array<string, array{Throwable, string, bool}>
     */
    public static function failureProvider(): array
    {
        return [
            'wrong issuer' => [new FailedToVerifyAppCheckToken('The provided App Check token has incorrect "iss" (issuer) claim.'), 'invalid_token', false],
            'malformed token' => [new FailedToVerifyAppCheckToken('Wrong number of segments', previous: new LogicException('Wrong number of segments')), 'invalid_token', false],
            // A php-jwt CachedKeySet a nem 200-as JWKS-választ UnexpectedValueException-nel jelzi.
            'key set answers 503' => [new FailedToVerifyAppCheckToken('HTTP Error: 503', previous: new UnexpectedValueException('HTTP Error: 503 Service Unavailable for URI "https://firebaseappcheck.googleapis.com/v1/jwks"', 503)), 'unavailable', true],
            'key set unreachable' => [new FailedToVerifyAppCheckToken('Connection refused', previous: new ConnectException('Connection refused', new Request('GET', 'https://firebaseappcheck.googleapis.com/v1/jwks'))), 'unavailable', true],
            'replay check failed' => [new FailedToVerifyAppCheckReplayProtection('Unable to verify App Check token replay protection'), 'unavailable', true],
        ];
    }

    private function failureOf(Closure $callback): AppCheckVerificationException
    {
        try {
            $callback();
        } catch (AppCheckVerificationException $e) {
            return $e;
        }

        $this->fail('AppCheckVerificationException expected.');
    }

    private function response(?bool $alreadyConsumed = null): VerifyAppCheckTokenResponse
    {
        return new VerifyAppCheckTokenResponse(self::APP_ID, DecodedAppCheckToken::fromArray([
            'app_id' => self::APP_ID,
            'aud' => ['projects/123456'],
            'exp' => time() + 3600,
            'iat' => time(),
            'iss' => 'https://firebaseappcheck.googleapis.com/123456',
            'sub' => self::APP_ID,
        ]), $alreadyConsumed);
    }

    /**
     * A kreait AppCheck helyettesítője: mindkét ellenőrző metódus a megadott closure-t futtatja.
     *
     * @param  Closure(): VerifyAppCheckTokenResponse  $verify
     */
    private function appCheck(Closure $verify): AppCheck&AppCheckWithReplayProtection
    {
        return new class($verify) implements AppCheck, AppCheckWithReplayProtection
        {
            public function __construct(private readonly Closure $verify) {}

            public function createToken(string $appId, AppCheckTokenOptions|array|null $options = null): AppCheckToken
            {
                throw new LogicException('Not used in this test.');
            }

            public function verifyToken(string $appCheckToken): VerifyAppCheckTokenResponse
            {
                return ($this->verify)();
            }

            public function verifyTokenWithReplayProtection(string $appCheckToken): VerifyAppCheckTokenResponse
            {
                return ($this->verify)();
            }
        };
    }
}
