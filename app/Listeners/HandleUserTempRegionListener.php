<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\LegalComplianceService;
use Illuminate\Auth\Events\Login;

/**
 * Lásd LegalComplianceService::resetTempRegionIfBackHome() docblockja - ez a login-kori
 * hívási pont; a másik App\Http\Middleware\EnsureLegalCompliance (minden
 * /home látogatáskor), mert egy hosszan élő, kijelentkezés nélküli session
 * esetén a user hazatérése login nélkül is bekövetkezhet.
 *
 * Sima auto-discovered listener (lásd bootstrap/app.php ->withEvents()
 * docblockja, és a testvér App\Listeners\LogSuccessfulLogin@handle ugyanezt
 * a mintát) - nincs hozzá se App\Providers\EventServiceProvider, se explicit
 * Event::subscribe() sehol, a `handle(Login $event)` aláírás alapján a
 * Laravel automatikusan megtalálja és regisztrálja.
 */
class HandleUserTempRegionListener
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    public function handle(Login $event): void
    {
        // A Login::$user deklarált típusa Illuminate\Contracts\Auth\
        // Authenticatable (bármelyik auth guard bármelyik user-providere
        // dobhatja ezt az eseményt) - ebben az appban ez mindig App\Models\
        // User, de a resetTempRegionIfBackHome() a default_region_code/
        // temp_region_code mezőket és a save()-et User-specifikusan várja,
        // ezért itt egy explicit instanceof-fal szűkítjük.
        if (! $event->user instanceof User) {
            return;
        }

        $this->legalCompliance->resetTempRegionIfBackHome($event->user, $this->legalCompliance->getRequestCountry());
    }
}
