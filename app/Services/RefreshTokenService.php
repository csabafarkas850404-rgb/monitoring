<?php

namespace App\Services;

use App\DTOs\IssuedRefreshToken;
use App\Exceptions\InvalidRefreshTokenException;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\RefreshToken;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refresh token kiadás és rotáció - lásd config/auth.php és a
 * refresh_tokens migráció.
 *
 * Egy bejelentkezés (eszköz) egy sor a refresh_tokens táblában (family_id,
 * az access token "sid" claimje). Rotációkor ugyanezt a sort írjuk felül
 * (UPDATE): az új token lesz az aktuális, a beküldött az előző. Így a tábla
 * mérete a bejelentkezések számával nő, nem a frissítésekével, és a
 * visszavont tokeneket sem kell napokig megőrizni a lopás-észleléshez.
 *
 * A token formátuma "{family_id}.{titok}.{aláírás}": a family_id-ből
 * találjuk meg a sort, az aláírás (HMAC, APP_KEY-ből származtatott kulccsal)
 * pedig igazolja, hogy a tokent mi adtuk ki. A szabályok:
 *
 * - Aktuális token: rotáció, új token a családban.
 * - Az előző token a grace perioden belül: párhuzamos kérés vagy elveszett
 *   válasz utáni újrapróbálás. UGYANAZT az utódot kapja vissza, amit az
 *   első rotáció kiadott (így a kliens bármelyik választ is tartja meg,
 *   érvényes tokene marad).
 * - Bármely más, általunk aláírt token a családból: egy már elforgatott
 *   tokent küldött be valaki, vagyis a token jó eséllyel kiszivárgott. Az
 *   egész családot töröljük (a támadó és a jogos kliens is kijelentkezik),
 *   és auditáljuk (OAuth 2.0 Security BCP, RFC 9700 4.14.2). Egy aláírás
 *   nélküli (kitalált) token csak elutasítást kap: az access tokenből
 *   kiolvasható family_id önmagában nem elég mások kijelentkeztetéséhez.
 *
 * A kijelentkezett (vagy lopás miatt visszavont) család sora törlődik,
 * ezért ott a tokenje egyszerűen ismeretlen - nincs grace period és nincs
 * lopás-riasztás.
 */
class RefreshTokenService
{
    use DispatchesAuthAudit;

    /**
     * Új bejelentkezés: új család, első token.
     */
    public function issue(User $user): IssuedRefreshToken
    {
        $familyId = (string) Str::uuid();
        $plainTextToken = self::newToken($familyId);
        $expiresAt = self::newExpiry();

        RefreshToken::query()->create([
            'user_id' => $user->id,
            'family_id' => $familyId,
            'token_hash' => self::hash($plainTextToken),
            'expires_at' => $expiresAt,
        ]);

        return new IssuedRefreshToken($user, $plainTextToken, $familyId, $expiresAt);
    }

    /**
     * A $ensureUserMayAuthenticate a frissen beolvasott userre fut le, a
     * tranzakción belül: ha kivételt dob (pl. felfüggesztett fiók), semmi
     * nem változik, a token továbbra is érvényes marad.
     *
     * @param  Closure(User): void  $ensureUserMayAuthenticate
     *
     * @throws InvalidRefreshTokenException
     */
    public function rotate(#[\SensitiveParameter] string $plainTextToken, Closure $ensureUserMayAuthenticate): IssuedRefreshToken
    {
        $familyId = self::verifiedFamilyId($plainTextToken);

        if ($familyId === null) {
            throw new InvalidRefreshTokenException;
        }

        $reusedFamily = null;

        $issued = DB::transaction(function () use ($plainTextToken, $familyId, $ensureUserMayAuthenticate, &$reusedFamily): ?IssuedRefreshToken {
            $reusedFamily = null;

            $family = RefreshToken::query()
                ->where('family_id', $familyId)
                ->lockForUpdate()
                ->first();

            if ($family === null || $family->expires_at->isPast()) {
                return null;
            }

            $presentedHash = self::hash($plainTextToken);
            $isCurrent = hash_equals($family->token_hash, $presentedHash);
            $graceSuccessor = $isCurrent ? null : $this->graceSuccessor($family, $plainTextToken, $presentedHash);

            if (! $isCurrent && $graceSuccessor === null) {
                $family->delete();
                $reusedFamily = $family;

                return null;
            }

            // A SoftDeletes scope miatt a törölt fiók itt null - a családja
            // már semmire sem jó.
            $user = User::query()->find($family->user_id);

            if ($user === null) {
                $family->delete();

                return null;
            }

            $ensureUserMayAuthenticate($user);

            if ($graceSuccessor !== null) {
                return new IssuedRefreshToken($user, $graceSuccessor, $familyId, $family->expires_at);
            }

            $successor = self::newToken($familyId);
            $expiresAt = self::newExpiry();

            $family->update([
                'token_hash' => self::hash($successor),
                'previous_token_hash' => $presentedHash,
                'rotated_at' => now(),
                'successor_ciphertext' => self::successorEncrypter($plainTextToken)->encryptString($successor),
                'expires_at' => $expiresAt,
            ]);

            return new IssuedRefreshToken($user, $successor, $familyId, $expiresAt);
        });

        // A tranzakción kívül: az audit job ne fusson le egy esetleg
        // visszagörgetett állapotra (sync queue a tesztekben).
        if ($reusedFamily !== null) {
            $this->dispatchAuthAudit(
                auditableType: User::class,
                auditableId: (string) $reusedFamily->user_id,
                event: 'refresh_token_reuse',
                userId: $reusedFamily->user_id,
                ipAddress: request()->ip(),
                newValues: ['family_id' => $reusedFamily->family_id],
            );
        }

        if ($issued === null) {
            throw new InvalidRefreshTokenException;
        }

        return $issued;
    }

    /**
     * Egy bejelentkezés (eszköz) kijelentkeztetése. A user_id szűrés miatt
     * más user családját akkor sem lehet visszavonni, ha valaki egy idegen
     * sid-et küldene.
     */
    public function revokeFamily(int $userId, string $familyId): void
    {
        RefreshToken::query()->where('user_id', $userId)->where('family_id', $familyId)->delete();
    }

    /**
     * Minden eszköz kijelentkeztetése (jelszócsere, "kijelentkezés
     * mindenhonnan"). A már kiadott access tokenek a lejáratukig élnek.
     */
    public function revokeAllForUser(int $userId): void
    {
        RefreshToken::query()->where('user_id', $userId)->delete();
    }

    /**
     * Minden eszköz kijelentkeztetése EGY kivételével (jelszócsere az appból:
     * a cserét végző eszköz bejelentkezve marad). A kivétel családja nem
     * tartozhat más userhez: a user_id szűrés a többi userét sosem érinti.
     */
    public function revokeAllForUserExceptFamily(int $userId, string $familyId): void
    {
        RefreshToken::query()->where('user_id', $userId)->where('family_id', '!=', $familyId)->delete();
    }

    /**
     * Ha a beküldött token a család előző tokenje, és a rotációja óta még
     * nem telt le a grace period: az akkor kiadott utód (az aktuális token),
     * különben null.
     */
    private function graceSuccessor(RefreshToken $family, #[\SensitiveParameter] string $plainTextToken, string $presentedHash): ?string
    {
        $gracePeriodStart = now()->subSeconds((int) config('auth.refresh_grace_period_seconds'));

        if ($family->previous_token_hash === null
            || ! hash_equals($family->previous_token_hash, $presentedHash)
            || $family->rotated_at === null
            || $family->rotated_at->lessThanOrEqualTo($gracePeriodStart)
            || $family->successor_ciphertext === null) {
            return null;
        }

        try {
            $successor = self::successorEncrypter($plainTextToken)->decryptString($family->successor_ciphertext);
        } catch (DecryptException) {
            return null;
        }

        return hash_equals($family->token_hash, self::hash($successor)) ? $successor : null;
    }

    private static function newToken(string $familyId): string
    {
        $secret = bin2hex(random_bytes(32));

        return $familyId.'.'.$secret.'.'.self::signature($familyId, $secret);
    }

    /**
     * A token family_id-je, ha a token általunk aláírt ("{family_id}.{titok}.
     * {aláírás}"), különben null.
     */
    private static function verifiedFamilyId(#[\SensitiveParameter] string $plainTextToken): ?string
    {
        $parts = explode('.', $plainTextToken);

        if (count($parts) !== 3) {
            return null;
        }

        [$familyId, $secret, $signature] = $parts;

        return hash_equals(self::signature($familyId, $secret), $signature) ? $familyId : null;
    }

    /**
     * Az APP_KEY-ből HKDF-fel származtatott, csak erre a célra használt
     * kulccsal (mint a JwtService aláíró kulcsa).
     */
    private static function signature(string $familyId, #[\SensitiveParameter] string $secret): string
    {
        $key = hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'monitoring-api-refresh-token-signature');

        return hash_hmac('sha256', $familyId.'.'.$secret, $key);
    }

    /**
     * Az utód titkosítója: a kulcs az ELŐZŐ tokenből származik, így a
     * successor_ciphertext-et csak az fejtheti vissza, akinél az előző token
     * van - egy DB-szivárgás (akár az APP_KEY-jel együtt) nem adja ki az
     * aktuális tokeneket.
     */
    private static function successorEncrypter(#[\SensitiveParameter] string $previousToken): Encrypter
    {
        return new Encrypter(hash_hkdf('sha256', $previousToken, 32, 'monitoring-api-refresh-token-successor'), 'aes-256-gcm');
    }

    private static function newExpiry(): Carbon
    {
        return now()->addDays((int) config('auth.refresh_token_ttl_days'));
    }

    private static function hash(#[\SensitiveParameter] string $plainTextToken): string
    {
        return hash('sha256', $plainTextToken);
    }
}
