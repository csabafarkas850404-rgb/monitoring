<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\Profile;
use App\Services\AccessGateService;
use App\Support\GateResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A EnsureAccountNotSuspended mintáját követve: authentikált userre, ha még
 * nincs kitöltve a profilja (lásd App\Models\Profile::isComplete()), minden
 * más oldalról az onboardingra irányít (App\Http\Controllers\
 * OnboardingController): előbb a személyes adatok (becenév, születési dátum,
 * nem), utána a profilkép oldalára. Kivétel az onboarding.*, a profile.*
 * (az onboarding képválasztója a profilkép mentő végpontjait hívja, és a
 * /profile oldal változatlanul elérhető marad), a süti-hozzájárulás mentése
 * (cookie-consent.*: különben egy új böngészőben az onboarding alatt a
 * süti sosem állna be, és a felugró ablak minden oldalon újra megjelenne), a
 * nyelvválasztó beküldése (language.update: a láblécben az onboarding alatt is látszik),
 * a logout és az
 * appeal.* (felfüggesztett usereknek fenntartott) route-ok, hogy
 * ne alakuljon ki átirányítási kör, és egy felfüggesztett user továbbra is
 * el tudjon jutni a fellebbezés-oldalig a profilja állapotától függetlenül.
 * A verification.* is kivétel, hogy az emailben kapott megerősítő link
 * mindig működjön, a profil kitöltésétől függetlenül. Az impersonate.stop is
 * kivétel, hogy egy hiányos profilú usert megszemélyesítő admin
 * (App\Http\Controllers\ImpersonateController) mindig vissza tudjon váltani.
 * A legal-compliance::* is kivétel: a App\Http\Middleware\EnsureLegalCompliance
 * a profil-oldalról is a checkpointra irányít, amíg van elfogadandó jogi
 * dokumentum - ha a checkpoint innen a profilra irányítana vissza, végtelen
 * átirányítási kör alakulna ki (pl. social regisztráció után, ha a
 * regisztrációkor még nem volt publikált dokumentum).
 * Az mfa.* is kivétel: az admin kétlépcsős azonosítása (EnsureMfaVerified)
 * minden más előtt kell, hogy lefusson.
 * A password.*, account.* és support.* is kivétel - ugyanazok a "menekülő
 * utak", amiket az App\Http\Middleware\EnsureEmailIsVerified az aktiválatlan
 * usereknek nyitva hagy. Egy frissen regisztrált, még aktiválatlan usernek
 * még nincs profilja: e nélkül az elírt e-mail-cím javítása a Fiókom oldalon,
 * az aktiválás jelszó-visszaállítással (az /email/verify oldal linkje) és a
 * hibajegy is a profil-oldalra, onnan pedig vissza az /email/verify-ra
 * vezetne. A fiókbeállítások (adatexport, fiók törlése) és az ügyfélszolgálat
 * egy aktivált, de profil nélküli usernek is járnak.
 * Az admin (role != Regular) userek az /admin/* oldalakat profil nélkül is
 * elérik: üres adatbázisnál a kezdő Superadmin (lásd a
 * create_initial_admin_user migrációt) a társkereső-profil kitöltése nélkül
 * is fel tudja venni a jogi régiókat/országokat és dokumentumokat.
 *
 * Auth::user()->profile helyett Profile::cachedByUserId()-t használ - ez fut
 * le szinte minden bejelentkezett kérésnél, a cache elkerüli az egyébként
 * minden kérésnél lefutó SQL-lekérdezést a "profiles" táblán (lásd ott a
 * docblockot az invalidálásról). A döntés az App\Services\AccessGateService::
 * isProfileIncomplete()-ben van (az API kapuival közös).
 */
class EnsureProfileIsComplete
{
    public function __construct(private readonly AccessGateService $gates) {}

    public function handle(Request $request, Closure $next): Response
    {
        // A háttér poll-/heartbeat-végpontokon ez a middleware el sem indul
        // (routes/web.php $pollingEndpointExclusions).
        if (! Auth::check()) {
            return $next($request);
        }

        if (! $this->gates->isProfileIncomplete(Auth::id())) {
            return $next($request);
        }

        if (Auth::user()->role !== Role::Regular && $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        if ($request->routeIs(['onboarding.*', 'profile.*', 'cookie-consent.*', 'language.update', 'logout', 'appeal.*', 'verification.*', 'impersonate.stop', 'legal-compliance::*', 'mfa.*', 'password.*', 'account.*', 'support.*'])) {
            return $next($request);
        }

        // Magyarázat nélkül úgy tűnne, mintha minden link a profil-oldalra
        // mutatna - különösen egy profil nélküli adminnak, aki az /admin/*
        // oldalakról a társkereső-oldalakra kattint.
        $message = Auth::user()->role !== Role::Regular
            ? __('profile.complete_profile_first_admin')
            : __('profile.complete_profile_first');

        // Ugyanaz a (kérésen belüli memóból olvasott) cache-bejegyzés, amit az isProfileIncomplete() használt.
        $step = Profile::cachedByUserId(Auth::id())?->hasPersonalDetails() ? 'onboarding.avatar' : 'onboarding.details';

        return GateResponse::redirectTo($request, $step, $message);
    }
}
