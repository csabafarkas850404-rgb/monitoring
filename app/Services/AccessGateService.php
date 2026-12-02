<?php

namespace App\Services;

use App\Enums\AccessGate;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Carbon;

/**
 * A "kapuk" (felfüggesztés, e-mail-megerősítés, régiózár, jogi kapu,
 * profil) döntési logikájának EGYETLEN helye. Két fogyasztója van, külön
 * kivétel-listákkal és válasszal:
 * - a webes Ensure* middleware-ek (EnsureAccountNotSuspended,
 *   EnsureEmailIsVerified, EnsureRegionSwitchCooldown, EnsureLegalCompliance,
 *   EnsureProfileIsComplete): átirányítás / GateResponse,
 * - az API (EnsureApiAccessGates): 403 gépi hibakóddal (App\Enums\AccessGate).
 *
 * A metódusok a webessel azonos cache-elt olvasásokat használják
 * (Profile::cachedByUserId(), UserRegion::cached(), a publikált jogi
 * dokumentumok cache-e). A megadott User modellnek TELJESNEK kell lennie: a
 * JWT-claimekből épített részleges user (JwtService::userFromClaims()) nem
 * jó, abban a suspended_at, a régiókódok stb. mind null.
 */
class AccessGateService
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    public function isSuspended(User $user): bool
    {
        return (bool) $user->suspended_at;
    }

    public function isEmailUnverified(User $user): bool
    {
        return $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail();
    }

    /**
     * "Impossible travel" védelem: a user utoljára megerősített
     * infra-régiója eltér a kiszolgálóétól, és a régióváltás óta még nem telt
     * le a várakozási idő (config('region-guard.cooldown_minutes')).
     *
     * Mellékhatás (mint a webes middleware-ben mindig): ha a usernek még nincs
     * régió-bejegyzése, vagy a várakozási idő letelt, a mostani régiót rögzíti.
     */
    public function isRegionSwitchBlocked(int $userId): bool
    {
        $currentRegion = config('region-guard.region');

        if (! $currentRegion) {
            return false;
        }

        $userRegion = UserRegion::cached($userId);

        if (! $userRegion) {
            UserRegion::recordRegion($userId, $currentRegion, rowIsMissing: true);

            return false;
        }

        if ($userRegion->region_code === $currentRegion) {
            return false;
        }

        if (now()->greaterThanOrEqualTo($this->regionSwitchAvailableAt($userRegion))) {
            UserRegion::recordRegion($userId, $currentRegion);

            return false;
        }

        return true;
    }

    /**
     * A régióváltás utáni várakozási idő vége (a webes RegionGuardController
     * és az API kapuja is ebből számolja a hátralévő időt).
     */
    public function regionSwitchAvailableAt(UserRegion $userRegion): Carbon
    {
        return Carbon::instance($userRegion->switched_at)->addMinutes((int) config('region-guard.cooldown_minutes'));
    }

    /**
     * A blokkoló várakozási idő vége az API-hibaválaszhoz. Null, ha a usernek
     * nincs (cache-elt) régió-bejegyzése.
     */
    public function regionSwitchAvailableAtForUser(int $userId): ?Carbon
    {
        $userRegion = UserRegion::cached($userId);

        return $userRegion === null ? null : $this->regionSwitchAvailableAt($userRegion);
    }

    /**
     * A kérés országa nincs a user (alap- vagy ideiglenes) régiójában.
     */
    public function isRegionCheckRequired(User $user): bool
    {
        $requestCountry = $this->legalCompliance->getRequestCountry();

        // Lásd LegalComplianceService::resetTempRegionIfBackHome() docblockját.
        $this->legalCompliance->resetTempRegionIfBackHome($user, $requestCountry);

        return ! $this->legalCompliance->isCountryInRegion($requestCountry, $user->default_region_code)
            && ! $this->legalCompliance->isCountryInRegion($requestCountry, $user->temp_region_code);
    }

    /**
     * Van elfogadandó jogi dokumentum (adatkezelési tájékoztató, a user
     * régiójának ÁSZF-je, marketing-hozzájárulás új verziója) - ugyanabból a
     * számításból, amiből a checkpoint oldal dönt.
     */
    public function isLegalAcceptanceRequired(User $user): bool
    {
        return array_filter($this->legalCompliance->getComplianceCheckpointState($user)['required']) !== [];
    }

    /**
     * A jogi kapu egyben (a webes EnsureLegalCompliance ezt használja): előbb
     * a régió-ellenőrzés, csak ha az rendben van, jön a jogi elfogadás.
     *
     * @return AccessGate|null RegionCheckRequired, LegalAcceptanceRequired, vagy null, ha nincs akadály
     */
    public function legalGate(User $user): ?AccessGate
    {
        if ($this->isRegionCheckRequired($user)) {
            return AccessGate::RegionCheckRequired;
        }

        return $this->isLegalAcceptanceRequired($user) ? AccessGate::LegalAcceptanceRequired : null;
    }

    public function isProfileIncomplete(int $userId): bool
    {
        return ! Profile::cachedByUserId($userId)?->isComplete();
    }

    /**
     * Az első olyan kapu, amin a user elakad - a webes middleware-ek
     * láncának sorrendjében. A $skip a route-ra jellemző kivételek (pl. a
     * profilkitöltő végpont nem kérheti a profil meglétét).
     *
     * @param  array<int, AccessGate>  $skip
     */
    public function firstFailingGate(User $user, array $skip = []): ?AccessGate
    {
        $applies = fn (AccessGate $gate): bool => ! in_array($gate, $skip, true);

        if ($applies(AccessGate::AccountSuspended) && $this->isSuspended($user)) {
            return AccessGate::AccountSuspended;
        }

        if ($applies(AccessGate::EmailNotVerified) && $this->isEmailUnverified($user)) {
            return AccessGate::EmailNotVerified;
        }

        if ($applies(AccessGate::RegionSwitchCooldown) && $this->isRegionSwitchBlocked($user->id)) {
            return AccessGate::RegionSwitchCooldown;
        }

        if ($applies(AccessGate::RegionCheckRequired) && $this->isRegionCheckRequired($user)) {
            return AccessGate::RegionCheckRequired;
        }

        if ($applies(AccessGate::LegalAcceptanceRequired) && $this->isLegalAcceptanceRequired($user)) {
            return AccessGate::LegalAcceptanceRequired;
        }

        if ($applies(AccessGate::ProfileIncomplete) && $this->isProfileIncomplete($user->id)) {
            return AccessGate::ProfileIncomplete;
        }

        return null;
    }
}
