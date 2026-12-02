<?php

namespace App\Listeners;

use App\Support\LocaleManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;

/**
 * Belépéskor (és a "remember me" süti visszaléptetésekor, valamint admin
 * átjelentkezéskor és visszaváltáskor) a user MENTETT nyelve (users.locale)
 * kerül a nyelvválasztó sütijébe: a mentett nyelv nyer a vendégként, vagy a
 * böngésző nyelvéből kitalált nyelv felett. Így egy új eszközön a user a saját
 * nyelvén kapja a felületet, és a sütiből SOSEM íródik vissza a DB-be - a
 * users.locale-t kizárólag a SwitchLanguageController (explicit választás)
 * módosítja. Az állapotmentes (API/JWT) guardnak nincs süti-válasza.
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class ApplySavedLocaleOnLogin
{
    public function __construct(private readonly LocaleManager $localeManager) {}

    public function handle(Login $event): void
    {
        if (! Auth::guard($event->guard) instanceof SessionGuard) {
            return;
        }

        $locale = $this->localeManager->resolveSubmittedLocale($event->user->locale ?? null);

        if ($locale === null) {
            return;
        }

        $this->localeManager->queueCookie($locale);
        $this->localeManager->setApplicationLocale($locale);
    }
}
