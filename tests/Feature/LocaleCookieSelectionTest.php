<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LocaleCookieSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/test-locale-cookie', function () {
            return response()->json([
                'locale' => app()->currentLocale(),
            ]);
        });
    }

    public function test_web_locale_uses_the_configured_cookie_name(): void
    {
        config()->set('language-selector.cookie_name', 'frontend_locale');

        // 'en'-t használunk, mert az app config/language-selector.php-ja
        // csak 'en'/'hu'-t deklarál támogatottnak (a default_locale 'hu') -
        // egy nem támogatott kód (pl. 'de') a LocaleManager::resolveWeb()
        // allowlistjén elakadva a defaultra esne vissza, ami nem a sütis
        // felülírást tesztelné.
        //
        // Két külön dolog kell itt, egyik se magától értetődő:
        //
        // 1. withCredentials(): a MakesHttpRequests::prepareCookiesForJsonRequest()
        //    a getJson()/postJson()-féle "JSON" hívásoknál (a böngészők
        //    cross-origin fetch/XHR credentials:'omit' alapértelmezését
        //    szimulálva) SZÁNDÉKOSAN eldobja a beállított cookie-kat, amíg
        //    ezt explicit be nem kapcsoljuk.
        // 2. withUnencryptedCookie() (NEM withCookie()): az ApplyWebLocale
        //    middleware bootstrap/app.php-ban prependToGroup('web', [...])-vel
        //    van regisztrálva, tehát a beépített EncryptCookies middleware
        //    ELŐTT fut - éles környezetben ez pont azért működik az "app_locale"
        //    cookie-val, mert az explicit ki van véve a titkosításból
        //    (encryptCookies(except: ['app_locale'])). Egy tetszőleges (itt:
        //    "frontend_locale") cookie-név viszont NINCS ezen a kivétel-listán,
        //    így egy withCookie()-vel (titkosítva) beállított értéket a
        //    middleware még titkosítva látna.
        //
        // E két hiba nélkül ez a teszt a cookie-felülírás helyett csak a
        // nyelvválasztó Accept-Language fallback-jét mérte volna (ami itt
        // véletlenül szintén 'en'-t adott, elrejtve, hogy a cookie valójában
        // sosem jutott el érvényesen a szerverig).
        $response = $this->withUnencryptedCookie('frontend_locale', 'en')->withCredentials()->getJson('/test-locale-cookie');

        $response->assertOk()
            ->assertJson([
                'locale' => 'en',
            ]);
    }
}
