<?php

namespace App\Http\Middleware;

use App\Support\LocaleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A web kérés nyelvét állítja be: a nyelvválasztó sütije (config('language-
 * selector.cookie_name')), ennek hiányában a böngésző Accept-Language
 * fejléce, végül az alapértelmezett nyelv - lásd LocaleManager::resolveWeb().
 * Ha a nyelv nem sütiből jött, a válaszba sütit tesz, hogy a következő
 * kérések már ne a fejlécből találgassanak.
 *
 * A bootstrap/app.php a 'web' csoport ELEJÉRE teszi (a süti-titkosítás elé,
 * ezért az 'app_locale' ki van véve az encryptCookies-ból).
 */
class ApplyWebLocale
{
    public function __construct(private readonly LocaleManager $localeManager) {}

    public function handle(Request $request, Closure $next): Response
    {
        $resolved = $this->localeManager->resolveWeb($request);

        $this->localeManager->setApplicationLocale($resolved->locale);
        $response = $next($request);

        if ($resolved->shouldPersistCookie && ! $this->responseSetsLocaleCookie($response)) {
            // Közvetlenül a válaszra (nem queueCookie-val): ez a middleware a
            // 'web' csoport legkülső eleme, a sorba állított sütiket csatoló
            // AddQueuedCookiesToResponse ekkorra már lefutott. Az 'app_locale'
            // ki van véve a titkosításból, ezért nyers érték kerül a sütibe.
            $response->headers->setCookie($this->localeManager->makeCookie($resolved->locale));
        }

        return $response;
    }

    /**
     * A nyelvválasztó beküldése (SwitchLanguageController) a választott
     * nyelvet már sütibe tette - azt az észlelt nyelv nem írhatja felül.
     */
    private function responseSetsLocaleCookie(Response $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $this->localeManager->cookieName()) {
                return true;
            }
        }

        return false;
    }
}
