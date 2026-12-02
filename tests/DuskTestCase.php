<?php

namespace Tests;

use App\Models\DynamoAuditLog;
use App\Models\DynamoFcmToken;
use App\Models\DynamoLegalAcceptance;
use App\Models\DynamoMessage;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\Sms\LogSmsSender;
use App\Support\DynamoBatchDelete;
use BaoPham\DynamoDb\DynamoDbModel;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;

abstract class DuskTestCase extends BaseTestCase
{
    use DatabaseTruncation;

    /**
     * Első futáskor `migrate:fresh --seed`, utána minden teszt előtt
     * truncate + újra-seed (lásd Illuminate\Foundation\Testing\DatabaseTruncation) -
     * a database/seeders/DatabaseSeeder (ezen keresztül a
     * LegalComplianceSeeder) nélkül a /register oldal 500-at dobna. A
     * `base_saas_dusk` egy erre a célra létrehozott, a fejlesztői `base-saas`
     * adatbázistól KÜLÖN MySQL adatbázis (lásd .env.dusk.local) - ez a
     * truncation így sosem érinti a fejlesztői adatokat.
     */
    protected $seed = true;

    /**
     * A `DatabaseTruncation` csak a MySQL táblákat üríti - a
     * SESSION_DRIVER=redis miatt a Laravel session-adat (a böngésző által
     * még mindig hordozott `base_saas_session` cookie-hoz tartozó
     * bejelentkezési állapot) enélkül túlélne egy truncate-et, és mivel a
     * truncate után az AUTO_INCREMENT-ek 1-től indulnak újra, egy korábbi
     * teszt beütött user ID-je könnyen egybeesne egy rákövetkező teszt
     * frissen létrehozott userének ID-jével - ez okozta, hogy egy "sikertelen
     * bejelentkezés" teszt ténylegesen már bejelentkezve találta magát, mert
     * az előző teszt munkamenete még élt. A `REDIS_DB` (lásd .env.dusk.local)
     * ezen a ponton már kizárólag Dusk-tesztek session-adatait tárolja, ezért
     * biztonságos minden teszt előtt teljesen kiüríteni.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Redis::connection()->flushdb();

        // A cache (REDIS_CACHE_DB, szintén csak a Dusk-é) tárolja a
        // rate limiter számlálóit is (pl. regisztráció, jelszó-emlékeztető
        // throttle) - enélkül a gyors egymás utáni tesztek/futások a korlát
        // miatt buknának el.
        Cache::flush();

        $this->clearDuskScopedTables();
    }

    /**
     * Ugyanaz az ok, mint a fenti Redis-ürítésnél: a DatabaseTruncation csak
     * a MySQL-t üríti, a DynamoDB-ben (matchek, üzenetek, értesítések, ...)
     * és a Postgres helyzet-táblában egy korábbi teszt adata a következő
     * teszt ugyanilyen (1-től újrainduló) ID-jű userjeinél jelenne meg. A
     * táblák Dusk alatt "_dusk" suffixet kapnak (lásd App\Models\Concerns\
     * UsesTestScopedTable) - ha egy tábla neve nem ilyen, a környezet rossz,
     * és ürítés helyett megállunk, hogy dev-adat ne vesszen el.
     */
    private function clearDuskScopedTables(): void
    {
        $dynamoModels = [
            DynamoUserMatch::class, DynamoUserLike::class, DynamoMessage::class, DynamoUserNotification::class, DynamoFcmToken::class,
            DynamoLegalAcceptance::class, DynamoAuditLog::class, DynamoPaymentRecord::class,
        ];

        foreach ($dynamoModels as $modelClass) {
            /** @var DynamoDbModel $model */
            $model = new $modelClass;
            $this->assertDuskScopedTable($model->getTable());

            DynamoBatchDelete::models($modelClass::all());
        }

        $locationsTable = (new UserLocation)->getTable();
        $this->assertDuskScopedTable($locationsTable);
        DB::connection('locations')->table($locationsTable)->truncate();
    }

    private function assertDuskScopedTable(string $table): void
    {
        if (! str_ends_with($table, '_dusk')) {
            throw new RuntimeException("A Dusk-tesztek a(z) \"{$table}\" táblát ürítenék - ez nem egy \"_dusk\" tábla. A Dusk-nak APP_ENV=dusk.local környezetben kell futnia (lásd tests/Browser/env).");
        }
    }

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        // Docker Compose-ban egy külön "base-saas-selenium" konténer (Selenium
        // Standalone Chromium) adja a WebDrivert - lásd docker-compose.yml és
        // .env.dusk.local (DUSK_DRIVER_URL). Ha ez be van állítva, nem kell
        // (és nem is lehet - nincs telepítve Chrome ebben a konténerben) helyi
        // chromedriver-t indítani.
        if (! static::runningInSail() && ! env('DUSK_DRIVER_URL')) {
            static::startChromeDriver(['--port=9515']);
        }
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
            '--lang=hu-HU',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all())
            // Az ApplyWebLocale a nyelvválasztó cookie hiányában a
            // böngésző Accept-Language fejléce szerint választ nyelvet - a
            // tesztek a magyar felületre írnak, ezért a böngésző nyelvét
            // rögzítjük, hogy ne a futtató gép (CI: en-US) döntsön.
            ->setExperimentalOption('prefs', ['intl.accept_languages' => 'hu-HU,hu']);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }

    /**
     * Lásd Database\Factories\UserFactory::compliant() docblockja. A `$seed
     * = true` miatt minden Dusk-teszt előtt lefut a LegalComplianceSeeder
     * (HU ország + EU régió + v1 privacy_policy/terms), ezért egy region/
     * accepted_compliance nélküli sima User::factory()->create() bármelyik
     * védett oldalra navigálva a region-check/checkpoint oldalra irányulna,
     * mielőtt a teszt alatt álló oldalt egyáltalán elérné.
     *
     * @param  array<string, mixed>  $attributes  Felülírja/kiegészíti az
     *                                            alapértelmezett attribútumokat (lásd User::factory()->create()).
     */
    /**
     * A jelszavas regisztráció utáni kötelező onboarding mindkét lépése (lásd
     * App\Http\Controllers\OnboardingController): személyes adatok, majd egy
     * illusztrált avatar kiválasztása - a "Tovább" gomb a kép elmentéséig
     * inaktív. A böngésző az onboarding első lépésén kell, hogy álljon.
     */
    protected function completeOnboarding(Browser $browser, string $name, string $gender = 'male', string $birthdate = '1990-05-15'): Browser
    {
        $browser->waitForLocation('/onboarding/details')
            ->type('name', $name)
            ->tap(fn (Browser $browser) => $this->fillDate($browser, 'birthdate', $birthdate))
            ->radio('gender', $gender)
            ->press(__('onboarding.details_submit'))
            ->waitForLocation('/onboarding/avatar')
            ->waitFor('.avatar-illustrated-set:not(.d-none) [data-illustrated-avatar]')
            ->click('.avatar-illustrated-set:not(.d-none) [data-illustrated-avatar]')
            ->waitUntilEnabled('[data-save-illustrated]')
            ->click('[data-save-illustrated]')
            ->waitUsing(5, 100, fn () => (bool) $browser->script("return ! document.querySelector('[data-enable-on-avatar]').classList.contains('disabled');")[0], 'A Tovább gomb a kép elmentése után sem lett aktív.')
            ->click('[data-enable-on-avatar]');

        return $browser;
    }

    /**
     * Egy <input type="date"> kitöltése nyelvfüggetlenül: a gépelt dátum
     * sorrendje a böngésző nyelvétől függ (hu: év-hó-nap, en-US: hó/nap/év),
     * a mező értéke viszont mindig ISO (Y-m-d) - ezt állítjuk be közvetlenül.
     */
    protected function fillDate(Browser $browser, string $field, string $isoDate): Browser
    {
        $browser->script(sprintf(
            "document.querySelector('[name=\"%s\"]').value = '%s';",
            $field,
            $isoDate,
        ));

        return $browser;
    }

    /**
     * Egy "kötelező mező" validációs üzenet pontosan úgy, ahogy az oldal
     * megjeleníti (ugyanaz a fordítási logika, a lang/hu/validation.php
     * felülírásaival és az en fallbackkel együtt) - így a teszt nem egy
     * beégetett, nyelvfüggő szövegre vár. Az $attribute az oldal által
     * megadott egyedi mezőnév (pl. a "name" mező "becenév"-ként jelenik meg).
     */
    protected function requiredFieldMessage(string $field, ?string $attribute = null): string
    {
        return Validator::make([], [$field => 'required'], [], $attribute === null ? [] : [$field => $attribute])->errors()->first($field);
    }

    /**
     * Egy validációs üzenet úgy, ahogy az alkalmazás megjeleníti: a "A(z)"
     * kezdetet a HungarianArticleValidator A/Az-ra cseréli, ezért a nyers
     * fordítás nem kereshető az oldalon. Az üzenetet a valódi validátoron
     * vezetjük át ("required" szabállyal, egyedi üzenettel).
     *
     * @param  string  $translationKey  pl. "validation.max.string"
     * @param  array<string, mixed>  $replace  a nem :attribute helyettesítések
     */
    protected function validationMessage(string $field, string $translationKey, array $replace = [], ?string $attribute = null): string
    {
        return Validator::make(
            [],
            [$field => 'required'],
            [$field.'.required' => __($translationKey, $replace)],
            $attribute === null ? [] : [$field => $attribute],
        )->errors()->first($field);
    }

    /**
     * A böngésző konzoljának hibái a legutóbbi kiolvasás óta (a lekérés ki is
     * üríti a naplót): a JS-kivételek (source "javascript" - pl. egy fel nem
     * oldható modul-import, mint a 2026-09-25-i elavult build hibájánál) és a
     * console.error() hívások. A hálózati bejegyzéseket (source "network")
     * szándékosan kihagyjuk: Dusk alatt a realtime-token 503-at ad (nincs
     * booker-node), gyors oldalváltásnál a presence-heartbeat 429-et - ezeket
     * a JS kezeli. Egy oldal saját API-hívásának hibáját a JS console.error()-
     * ral jelzi, az így is ide kerül.
     *
     * Kivétel a Laravel Boost böngésző-naplózójának (csak helyi/Dusk
     * környezetben beinjektált script, lásd BOOST_BROWSER_LOGS_WATCHER) saját
     * "Failed to send logs:" hibája: ha a teszt egy konzol-üzenet (pl. a
     * realtime-token 503 figyelmeztetése) elküldése közben navigál tovább, a
     * böngésző megszakítja a feltöltést. Ez nem az alkalmazás hibája.
     *
     * @return list<string>
     */
    protected function javascriptErrors(Browser $browser): array
    {
        return collect($browser->driver->manage()->getLog('browser'))
            ->filter(fn (array $entry): bool => $entry['level'] === 'SEVERE' && in_array($entry['source'] ?? null, ['javascript', 'console-api'], true))
            ->reject(fn (array $entry): bool => str_contains($entry['message'], '"Failed to send logs:"'))
            ->pluck('message')
            ->values()
            ->all();
    }

    /**
     * Az utoljára kiküldött SMS-kód. Az SMS a log driverrel csak a logba és -
     * számonként - a cache-be kerül (lásd App\Services\Sms\LogSmsSender); a
     * Dusk-folyamat és a tesztelt alkalmazás ugyanazt a Redis-cache-t látja.
     * A kódot kívülről nem lehet felülírni: a kérő sessionjéhez kötődik (lásd
     * PhoneCodeService).
     */
    protected function sentPhoneCode(string $phoneNumber): string
    {
        $message = (string) Cache::get(LogSmsSender::lastMessageKey($phoneNumber));

        if (preg_match('/\b\d{6}\b/', $message, $matches) !== 1) {
            throw new RuntimeException('Nem ment ki SMS-kód erre a számra.');
        }

        return $matches[0];
    }

    protected function createCompliantUser(array $attributes = []): User
    {
        return User::factory()->compliant()->create($attributes);
    }

    /**
     * A süti-hozzájárulás modalja (lásd resources/views/components/
     * cookie-consent-modal.blade.php) minden friss böngésző-munkamenetben
     * megjelenik (nincs még "cookie_consent" cookie beállítva), és
     * `backdrop: 'static'` miatt eltakarja/blokkolja az űrlapokat, amíg be
     * nem záródik - ezért minden tesztben az első `visit()` UTÁN hívandó,
     * mielőtt bármilyen form-mezővel interakcióba lépnénk.
     *
     * FONTOS sorrend, amire diagnosztikai teszteléssel derült fény: a
     * Bootstrap Modal .show()-ja (amit a page saját, module-betöltéskor
     * lefutó JS-e indít el) a CSS fade-animáció időtartamához igazodó
     * BELSŐ setTimeout-tal fejeződik be - ha a mi takarításunk (DOM-
     * manipuláció) ELŐBB fut le, mint ez a belső timeout, az utóbbi
     * FELÜLÍRJA a mi állapotunkat (visszateszi display:block-ra és a
     * .show osztályt), a mi korábbi beavatkozásunktól teljesen
     * függetlenül. Emiatt ELŐSZÖR meg kell várni, amíg a modal TÉNYLEG,
     * stabilan megjelenik (display:block), és csak utána szabad
     * eltüntetni - onnantól nincs több függőben lévő Bootstrap-timer, ami
     * felülírhatná.
     *
     * A formot NEM `form.submit()`-tel submitoljuk - az a valós
     * böngészőben egy TELJES oldalnavigációt indítana a `/cookie-consent`
     * route-ra (aminek a válasza csak egy sima "OK" szöveg, lásd
     * CookieConsentController), mert a `resources/js/cookie-consent.js`
     * valójában egy `submit` EVENT LISTENER-en keresztül fogja el a formot
     * (`event.preventDefault()` + `fetch()`) - ezt az eseményt viszont csak
     * `form.requestSubmit()` váltja ki, a natív `form.submit()` NEM (jól
     * ismert JS-különbség).
     */
    protected function acceptCookies(Browser $browser): Browser
    {
        $shouldShow = $browser->script(
            "return document.getElementById('cookieModal')?.hasAttribute('data-cookie-consent-should-show') ?? false;"
        )[0];

        if (! $shouldShow) {
            return $browser;
        }

        $browser->waitUsing(5, 100, function () use ($browser) {
            return (bool) $browser->script(
                "var el = document.getElementById('cookieModal'); return el ? getComputedStyle(el).display === 'block' : false;"
            )[0];
        }, 'A cookie-consent modal sosem jelent meg stabilan.');

        // A cookie-consent.js a süti beállítása UTÁN teljes újratöltést indít, ha a
        // választható kategóriák változtak (selectedOptionalGroups() !== mentett).
        // Ugyanezt előre kiszámoljuk, és egy jelölővel megvárjuk az újratöltést,
        // különben a később megkeresett elemek elavulnak (StaleElementReference).
        $reloadExpected = (bool) $browser->script(
            "var f = document.getElementById('cookie-consent');"
            ." var sel = Array.from(f.querySelectorAll('input[type=\"checkbox\"]:checked:not(:disabled)'))"
            .'  .map(function (c) { return (c.name.match(/^allow_cookies\\[([^\\]]+)\\]$/) || [])[1]; })'
            ."  .filter(Boolean).sort().join(',');"
            ." return sel !== (f.dataset.cookieConsentSaved || '');"
        )[0];

        $browser->script("window.__cookieAcceptMarker = true; document.getElementById('cookie-consent').requestSubmit();");

        $browser->waitUsing(5, 100, function () use ($browser) {
            return (bool) $browser->script("return document.cookie.includes('cookie_consent=');")[0];
        }, 'A cookie-consent AJAX kérés nem fejeződött be 5 másodperc alatt.');

        // Várt újratöltésnél 5 mp-ig várunk rá; egyébként is adunk egy rövid türelmi
        // időt: a jelző eltűnése (új dokumentum) jelzi, hogy az oldal újratöltődött.
        try {
            $browser->waitUsing($reloadExpected ? 5 : 1.5, 100, function () use ($browser) {
                return (bool) $browser->script(
                    "return typeof window.__cookieAcceptMarker === 'undefined' && document.readyState === 'complete';"
                )[0];
            }, 'A cookie-consent után az oldal nem töltődött újra.');

            return $browser;
        } catch (TimeoutException $e) {
            if ($reloadExpected) {
                throw $e;
            }
        }

        // A cookie már be van állítva, és a fenti várakozás miatt a
        // Bootstrap Modal show-átmenete is már véglegesen lezárult -
        // biztonságosan, animáció-időzítéstől függetlenül eltüntethető.
        $browser->script(
            "var el = document.getElementById('cookieModal');"
            ." if (el) { el.classList.remove('show'); el.style.display = 'none'; el.removeAttribute('data-cookie-consent-should-show'); }"
            ." document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });"
            ." document.body.classList.remove('modal-open');"
            ." document.body.style.removeProperty('padding-right');"
        );

        return $browser;
    }
}
