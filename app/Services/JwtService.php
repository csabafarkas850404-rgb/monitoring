<?php

namespace App\Services;

use App\DTOs\AccessTokenClaims;
use App\DTOs\IssuedAccessToken;
use App\Enums\AccessTokenError;
use App\Exceptions\InvalidAccessTokenException;
use App\Models\User;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Rövid életű (alapból 5 perces) access tokenek kiadása és ellenőrzése a
 * firebase/php-jwt csomaggal - lásd config/auth.php 'jwt' blokk és
 * App\Http\Middleware\JwtAuthMiddleware.
 *
 * Az ellenőrzés tisztán memóriában történik (HS256 aláírás, exp, iss, aud,
 * typ), ezért a védett végpontok sem DB-t, sem Redist nem érnek el. Ennek az
 * ára: egy user tiltása, törlése vagy role-váltása legfeljebb az access
 * token élettartamáig nem hat a már kiadott tokenekre - a következő
 * refresh már friss DB-adatból dönt (lásd RefreshTokenService::rotate()).
 *
 * A "typ" fejléc "at+jwt" (RFC 9068): így egy ugyanezzel a kulccsal
 * aláírt, más célú JWT-t (ha valaha lesz ilyen) nem lehet access tokenként
 * felhasználni.
 */
class JwtService
{
    public const string ALGORITHM = 'HS256';

    public const string TOKEN_TYPE = 'at+jwt';

    /**
     * HS256-hoz legalább a hash kimenetének hossza (256 bit) - a
     * firebase/php-jwt is ezt követeli meg, itt csak korábban (és érthetőbb
     * hibaüzenettel) állunk meg.
     */
    private const int MINIMUM_SECRET_BYTES = 32;

    private readonly string $signingKey;

    public function __construct()
    {
        $this->signingKey = self::resolveSigningKey();
    }

    /**
     * Új access token a userhez; a $sessionId a refresh token családja
     * (refresh_tokens.family_id), ez alapján lehet kijelentkezéskor
     * pontosan ezt a bejelentkezést visszavonni.
     */
    public function generate(User $user, string $sessionId): IssuedAccessToken
    {
        $issuedAt = now()->getTimestamp();

        $claims = new AccessTokenClaims(
            userId: $user->id,
            tokenId: (string) Str::uuid(),
            sessionId: $sessionId,
            issuedAt: $issuedAt,
            expiresAt: $issuedAt + (int) config('auth.jwt.access_token_ttl_seconds'),
            name: $user->name,
            email: $user->email,
            role: $user->role->value,
            locale: $user->locale,
            emailVerifiedAt: $user->email_verified_at?->getTimestamp(),
        );

        return new IssuedAccessToken($this->encode($this->toPayload($claims)), $claims);
    }

    /**
     * Tetszőleges payload aláírása - a generate() ezt használja, a
     * tesztek pedig ezzel állítanak elő hibás/lejárt tokent.
     *
     * @param  array<string, mixed>  $payload
     */
    public function encode(array $payload): string
    {
        return JWT::encode($payload, $this->signingKey, self::ALGORITHM, head: ['typ' => self::TOKEN_TYPE]);
    }

    /**
     * @throws InvalidAccessTokenException
     */
    public function decode(string $token): AccessTokenClaims
    {
        $headers = new stdClass;

        // A firebase/php-jwt a time()-ot használja; a statikus
        // JWT::$timestamp-pel az app órájához (now()) igazítjuk, hogy a
        // lejárat ugyanazt az időt lássa, mint a kiadás - a tesztekben a
        // travel()/freezeTime() így erre is hat. A kérés-feldolgozás
        // egyszálú, a finally visszaállítja, tehát más hívót nem érint.
        $previousTimestamp = JWT::$timestamp;
        JWT::$timestamp = now()->getTimestamp();

        try {
            $payload = JWT::decode($token, new Key($this->signingKey, self::ALGORITHM), $headers);
        } catch (ExpiredException $e) {
            throw new InvalidAccessTokenException(AccessTokenError::Expired, $e);
        } catch (Throwable $e) {
            // Támadói input: minden más parse-/aláírás-hiba egyszerűen
            // érvénytelen token. A kulcs hibáit a konstruktor már korábban
            // jelzi, azok ide nem jutnak el.
            throw new InvalidAccessTokenException(AccessTokenError::Invalid, $e);
        } finally {
            JWT::$timestamp = $previousTimestamp;
        }

        return $this->claimsFromPayload($headers, $payload);
    }

    /**
     * A tokenből DB-lekérdezés nélkül felépített User - a JwtAuthMiddleware
     * ezt állítja be authentikált userként.
     *
     * FONTOS: ez a modell CSAK a claimekben lévő attribútumokat
     * tartalmazza (id, name, email, role, locale, email_verified_at). Minden
     * más mező (pl. suspended_at, restricted_at, password) null-nak
     * látszik, a kapcsolatok (profile stb.) pedig lustán, DB-ből töltődnek.
     * Biztonsági döntéshez, ami ezeken a mezőkön múlik, töltsd be frissen
     * (User::query()->findOrFail($user->id)), és SOSE hívj rajta save()-et.
     */
    public function userFromClaims(AccessTokenClaims $claims): User
    {
        $attributes = [
            'id' => $claims->userId,
            'name' => $claims->name,
            'email' => $claims->email,
            'role' => $claims->role,
            'locale' => $claims->locale,
            'email_verified_at' => $claims->emailVerifiedAt === null
                ? null
                : Date::createFromTimestamp($claims->emailVerifiedAt, date_default_timezone_get())->format('Y-m-d H:i:s'),
        ];

        // A DB-ből betöltött modellek a connection nevét is hordozzák;
        // enélkül a $user->is($masikUser) (pl. policy-kben) mindig false
        // lenne.
        return (new User)->newFromBuilder($attributes, DB::getDefaultConnection());
    }

    /**
     * @return array<string, mixed>
     */
    private function toPayload(AccessTokenClaims $claims): array
    {
        return [
            'iss' => config('auth.jwt.issuer'),
            'aud' => config('auth.jwt.audience'),
            'sub' => (string) $claims->userId,
            'jti' => $claims->tokenId,
            'sid' => $claims->sessionId,
            'iat' => $claims->issuedAt,
            'exp' => $claims->expiresAt,
            'name' => $claims->name,
            'email' => $claims->email,
            'role' => $claims->role,
            'locale' => $claims->locale,
            'email_verified_at' => $claims->emailVerifiedAt,
        ];
    }

    /**
     * Az aláírás és az exp már ellenőrzött; itt a típusokat és a
     * kötelező claimeket nézzük, hogy egy (pl. régebbi formátumú) token se
     * jusson tovább hiányos userrel.
     *
     * @throws InvalidAccessTokenException
     */
    private function claimsFromPayload(stdClass $headers, stdClass $payload): AccessTokenClaims
    {
        $isValid = ($headers->typ ?? null) === self::TOKEN_TYPE
            && ($payload->iss ?? null) === config('auth.jwt.issuer')
            && ($payload->aud ?? null) === config('auth.jwt.audience')
            && is_string($payload->sub ?? null) && ctype_digit($payload->sub)
            && is_string($payload->jti ?? null) && $payload->jti !== ''
            && is_string($payload->sid ?? null) && $payload->sid !== ''
            && is_int($payload->iat ?? null)
            && is_int($payload->exp ?? null)
            && is_string($payload->name ?? null)
            && is_string($payload->email ?? null)
            && is_int($payload->role ?? null)
            && (($payload->locale ?? null) === null || is_string($payload->locale))
            && (($payload->email_verified_at ?? null) === null || is_int($payload->email_verified_at));

        if (! $isValid) {
            throw new InvalidAccessTokenException(AccessTokenError::Invalid);
        }

        return new AccessTokenClaims(
            userId: (int) $payload->sub,
            tokenId: $payload->jti,
            sessionId: $payload->sid,
            issuedAt: $payload->iat,
            expiresAt: $payload->exp,
            name: $payload->name,
            email: $payload->email,
            role: $payload->role,
            locale: $payload->locale ?? null,
            emailVerifiedAt: $payload->email_verified_at ?? null,
        );
    }

    /**
     * JWT_SECRET, vagy ha üres, az APP_KEY-ből HKDF-fel származtatott,
     * csak erre a célra használt kulcs (az APP_KEY maga így sosem lesz
     * JWT-kulcs).
     */
    private static function resolveSigningKey(): string
    {
        $secret = (string) config('auth.jwt.secret');

        if ($secret !== '') {
            $secret = self::decodeKey($secret, 'JWT_SECRET');

            if (strlen($secret) < self::MINIMUM_SECRET_BYTES) {
                throw new RuntimeException('A JWT_SECRET túl rövid (legalább '.self::MINIMUM_SECRET_BYTES.' bájt kell).');
            }

            return $secret;
        }

        $appKey = self::decodeKey((string) config('app.key'), 'APP_KEY');

        if ($appKey === '') {
            throw new RuntimeException('Sem JWT_SECRET, sem APP_KEY nincs beállítva a JWT aláírásához.');
        }

        return hash_hkdf('sha256', $appKey, self::MINIMUM_SECRET_BYTES, 'monitoring-api-access-token-hs256');
    }

    private static function decodeKey(string $key, string $source): string
    {
        if (! str_starts_with($key, 'base64:')) {
            return $key;
        }

        $decoded = base64_decode(substr($key, 7), true);

        if ($decoded === false) {
            throw new RuntimeException("A(z) {$source} nem érvényes base64.");
        }

        return $decoded;
    }
}
