<?php

namespace App\Http\Middleware;

use App\Enums\AccessGate;
use App\Services\AccessGateService;
use App\Support\GateResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Korábban SZŰK: csak a /home route-ra volt rácsatolva (routes/web.php),
 * ezért egy user, aki sosem látogatott el /home-ra (pl. egyenesen
 * /profile-ra navigált egy könyvjelzőről), teljesen megkerülhette a
 * jogi/régió-ellenőrzést, és a temp_region_code sem frissült. Az
 * EnsureAccountNotSuspended/EnsureProfileIsComplete/EnsureRegionSwitchCooldown
 * mintáját követve mostantól GLOBÁLIS 'web' middleware (lásd
 * bootstrap/app.php) - a saját route-jai (checkpoint, accept, region.check,
 * region.store, documents, documents.list, history), a logout, az impersonate.stop és az
 * EnsureProfileIsComplete-hez hasonlóan az appeal.* (felfüggesztett user
 * fellebbezése) és a verification.* (email-megerősítő link mindig
 * működjön) kivételével, hogy ne alakuljon ki átirányítási kör, és ezek a
 * más middleware-eknek fenntartott "menekülőút" route-ok itt is
 * elérhetők maradjanak.
 * A RIGHTS_ROUTES (adatexport kérése és letöltése, fióktörlés, marketing-visszavonás, lemondás, elállás)
 * szintén kivétel. A legal-compliance.admin::* (régiók, országok, dokumentumok szerkesztése)
 * is kivétel: üres/félkész jogi adatoknál (pl. első kirakás után) a régió-
 * és dokumentum-ellenőrzés épp azt az oldalt zárná el, ahol ezeket az admin
 * felveszi.
 */
class EnsureLegalCompliance
{
    /**
     * A függő elfogadástól független jogok útvonalai (GDPR 15-17., 20. cikk,
     * a hozzájárulás visszavonása a 7. cikk (3) szerint, fogyasztói elállás és
     * az előfizetés lemondása): az elfogadás megtagadása nem zárhatja el őket,
     * különben a user csak kijelentkezni tudna. Az account.edit és a
     * subscription.* oldalak azért szerepelnek, mert ezeken vannak a gombok;
     * a fiók többi módosító útvonala (e-mail, jelszó, telefon stb.) zárt marad.
     */
    private const array RIGHTS_ROUTES = [
        'account.edit',
        'account.export',
        'account.export.download',
        'account.destroy',
        'account.marketing-consent.destroy',
        'subscription.index',
        'subscription.cancel',
        'subscription.withdrawal.*',
    ];

    public function __construct(private readonly AccessGateService $gates) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        // A háttér poll-/heartbeat-végpontokon ez a middleware el sem indul
        // (routes/web.php $pollingEndpointExclusions).
        if ($request->routeIs(['legal-compliance::*', 'legal-compliance.admin::*', 'logout', 'impersonate.stop', 'appeal.*', 'verification.*', 'mfa.*', 'cookie-consent.*', 'language.update', ...self::RIGHTS_ROUTES])) {
            return $next($request);
        }

        // A régió-ellenőrzés, majd az elfogadandó jogi dokumentumok (adatkezelési
        // tájékoztató, a user országában elérhető régió ÁSZF-je, marketing-
        // hozzájárulás új verziója) - lásd AccessGateService::legalGate().
        return match ($this->gates->legalGate(Auth::user())) {
            AccessGate::RegionCheckRequired => GateResponse::redirectTo($request, 'legal-compliance::region.check'),
            AccessGate::LegalAcceptanceRequired => GateResponse::redirectTo($request, 'legal-compliance::checkpoint'),
            default => $next($request),
        };
    }
}
