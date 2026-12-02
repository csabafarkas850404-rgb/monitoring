<?php

namespace App\Providers;

use App\Contracts\AppCheckVerifier;
use App\Contracts\SmsSender;
use App\Models\Subscription;
use App\Services\AppCheck\FirebaseAppCheckVerifier;
use App\Services\AwsCostService;
use App\Services\AwsMonitoringService;
use App\Services\CookieConsent\AllowedCookieResolver;
use App\Services\CookieConsent\BrowserCookieCleaner;
use App\Services\CookieConsent\ConsentCookieFactory;
use App\Services\CookieConsent\CookieConsentManager;
use App\Services\CookieConsent\CookieConsentViewDataFactory;
use App\Services\JwtService;
use App\Services\LikeQuotaService;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SnsSmsSender;
use App\Services\Social\AppleSocialiteProvider;
use App\Support\AuditContext;
use App\Support\CookieConsentState;
use App\Support\LocaleManager;
use App\Support\PrefetchingUserProvider;
use App\Validation\HungarianArticleValidator;
use Aws\CloudWatch\CloudWatchClient;
use Aws\CostExplorer\CostExplorerClient;
use Aws\Ecs\EcsClient;
use Aws\Sns\SnsClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Stripe\HttpClient\CurlClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Az /admin/aws-monitoring csak-olvasó kliensei - lustán jönnek
        // létre (bind, nem singleton), lásd App\Services\AwsMonitoringService.
        $this->app->bind(CloudWatchClient::class, fn () => new CloudWatchClient(AwsMonitoringService::clientConfig()));
        $this->app->bind(EcsClient::class, fn () => new EcsClient(AwsMonitoringService::clientConfig()));

        // Az /admin/aws-cost csak-olvasó Cost Explorer kliense - szintén
        // lustán, lásd App\Services\AwsCostService.
        $this->app->bind(CostExplorerClient::class, fn () => new CostExplorerClient(AwsCostService::clientConfig()));

        // A mobilapp eszköz-hitelesítése (Firebase App Check) - lásd
        // config/mobile.php 'app_check'. Tesztben hamis implementáció köthető be.
        $this->app->singleton(AppCheckVerifier::class, FirebaseAppCheckVerifier::class);

        // Az SMS-küldő (belépési kód) - lásd config/login.php 'sms.driver'.
        $this->app->bind(SmsSender::class, function () {
            return match ($driver = config('login.sms.driver')) {
                'sns' => new SnsSmsSender(new SnsClient(array_filter([
                    'version' => 'latest',
                    'region' => config('services.sns.region'),
                    // Az SDK alapból nem ad timeoutot - a belépési kód
                    // küldése web-kérésben fut, egy beragadt SNS-hívás
                    // különben a php-fpm request_terminate_timeout-jáig
                    // lefogna egy workert. Az értékek: config/services.php 'sns'.
                    'http' => ['connect_timeout' => config('services.sns.connect_timeout'), 'timeout' => config('services.sns.timeout')],
                    'credentials' => filled(config('services.sns.key')) ? [
                        'key' => config('services.sns.key'),
                        'secret' => config('services.sns.secret'),
                    ] : null,
                ])), config('services.sns.sender_id')),
                'log' => new LogSmsSender,
                default => throw new InvalidArgumentException("Ismeretlen SMS driver: \"{$driver}\". Ellenőrizd az SMS_DRIVER env változót / config/login.php-t."),
            };
        });

        // Kérésenként egyszer származtatja az aláíró kulcsot (a middleware
        // és az Api\AuthController ugyanazt a példányt kapja).
        $this->app->singleton(JwtService::class);
        // Kérésenként egy példány: a lájk utáni keret-válasz a növeléskor
        // kapott értékből jön (lásd LikeQuotaService::used()).
        $this->app->scoped(LikeQuotaService::class);

        // A nyelvválasztó: a támogatott nyelvek és a nyelv-süti (lásd
        // App\Support\LocaleManager, ApplyWebLocale).
        $this->app->singleton(LocaleManager::class);

        // A süti-hozzájárulás (lásd App\Services\CookieConsent\*): a kérés
        // sütijét olvasó állapot és az ezt használó szolgáltatások - kérésenként
        // egy példány.
        foreach ([
            AllowedCookieResolver::class,
            BrowserCookieCleaner::class,
            ConsentCookieFactory::class,
            CookieConsentManager::class,
            CookieConsentViewDataFactory::class,
            CookieConsentState::class,
        ] as $cookieConsentClass) {
            $this->app->scoped($cookieConsentClass);
        }

        // Az audit-bejegyzések forrás/trace/aktor mezői - az állapotát a
        // boot()-ban bekötött események frissítik, ezért egy példány kell.
        $this->app->singleton(AuditContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Szigorú Eloquent production kívül: N+1 lekérdezés (lazy loading), hiányzó attribútum
        // (részleges select) és csendben eldobott mass assignment kivételt dob. Productionben
        // a viselkedés változatlan.
        Model::shouldBeStrict(! $this->app->isProduction());

        // whereNumber() helyett (routes/web.php): legfeljebb 18 számjegy. A korlátlan hosszú szám int típusú
        // controller-paraméterre PHP_INT_MAX fölött TypeError-t (500-at) dobna, a 18 jegy mindig belefér.
        // Egy túl hosszú azonosító így a többi nem létező azonosítóhoz hasonlóan 404-et kap.
        RoutingRoute::macro('whereId', function (array|string $parameters) {
            /** @var RoutingRoute $this */
            return $this->where(
                collect((array) $parameters)->mapWithKeys(fn (string $name) => [$name => '[0-9]{1,18}'])->all()
            );
        });

        // Jelszó-erősség EGYETLEN, központi helye - minden Password::defaults()-ot
        // használó validáció (regisztráció, jelszóváltás, jelszó-reset, lásd
        // App\Http\Controllers\Auth\RegisterController, App\Http\Controllers\
        // AccountController::updatePassword(), Illuminate\Foundation\Auth\
        // ResetsPasswords trait) innen kapja a szabályt - ha valaha módosulnia
        // kell (pl. symbols() hozzáadása), csak itt kell.
        Password::defaults(fn () => Password::min(8)->mixedCase()->numbers()->symbols());

        // Magyar validációs üzeneteknél a fordított mezőnevek elé helyes névelőt
        // ír az "A(z)" helyett - lásd App\Validation\HungarianArticleValidator.
        Validator::resolver(fn ($translator, array $data, array $rules, array $messages, array $attributes) => new HungarianArticleValidator($translator, $data, $rules, $messages, $attributes));

        // Minden generált abszolút URL (route(), url(), asset()) az APP_URL-ből
        // épül, nem a kérés Host fejlécéből: az nginx minden hostnevet
        // kiszolgál (server_name _), így egy "Host: attacker.example"
        // kéréssel a kérés közben, szinkron küldött levelek linkje (pl. a
        // belépő link, App\Services\LoginLinkService) a támadó domainjére
        // mutatott volna - a linkre kattintó áldozat tokenje így a
        // támadóhoz került volna. A queue-ban futó levelek eddig is az
        // APP_URL-t használták (ott nincs kérés).
        URL::forceRootUrl(config('app.url'));

        // Élesben (APP_ENV=production) letiltja a destruktív adatbázis-
        // parancsokat (db:wipe, migrate:fresh/refresh/reset/rollback), hogy egy
        // elírt kézi parancs se törölhesse az éles adatot. A deploy csak
        // `migrate --force`-t futtat (booker-commands deploy/deploy.sh), azt ez
        // nem érinti - egy hibás migrációt élesben új, javító migrációval kell
        // visszafordítani, nem rollbackkel.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Az állapotmentes 'jwt' guard (config/auth.php): a usert az
        // App\Http\Middleware\JwtAuthMiddleware állítja be a token
        // ellenőrzése után; magától sosem old fel usert (fail-closed).
        Auth::viaRequest('jwt', fn (): null => null);

        // A cache-elt user provider (config/auth.php): a user mellé a profil-
        // és régió-cache-bejegyzést is ugyanabban az MGET-ben olvassa - lásd
        // App\Support\PrefetchingUserProvider.
        Auth::provider('prefetching-cacheable-eloquent', fn ($app, array $config) => new PrefetchingUserProvider($app['hash'], $config['model']));

        // Sign in with Apple a weben: saját Socialite provider (csomag nélkül),
        // lásd App\Services\Social\AppleSocialiteProvider. A redirect URL
        // alapértéke a POST visszatérési route (social.apple.callback).
        Socialite::extend('apple', function ($app): AbstractProvider {
            $config = $app['config']['services.apple'];
            $config['redirect'] = filled($config['redirect'] ?? null) ? $config['redirect'] : route('social.apple.callback');

            return Socialite::buildProvider(AppleSocialiteProvider::class, $config);
        });

        // Az API login és refresh IP-nkénti plafonja, KÜLÖN limiterként: a
        // refresh sokkal gyakoribb (minden aktív eszközön az access token
        // lejártakor), egy közös számláló mellett egy NAT mögötti
        // refresh-lavina a belépéseket is kiéheztette volna. A login ezen
        // felül email+IP szerint is zárol (App\Http\Requests\ApiLoginRequest).
        RateLimiter::for('api-login', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('api-refresh', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        // A közösségi belépés külső hívásokkal jár (Facebook debug_token, Apple kód-
        // beváltás), ezért külön, IP-nkénti plafon.
        RateLimiter::for('api-social', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        // A hibaoldal vendég-feliratkozó végpontja (POST /error-reporter/subscribe): IP-nként percenként és
        // óránként is korlátozva, mert minden feliratkozás egy levelet jelent a domain nevében.
        RateLimiter::for('error-subscribe', fn (Request $request): array => [
            Limit::perMinute(3)->by('error_subscribe_minute:'.$request->ip()),
            Limit::perHour(15)->by('error_subscribe_hour:'.$request->ip()),
        ]);

        $this->registerAuditContextListeners();

        // Az előfizetések (és állapotváltozásaik: létrejötte, lemondása,
        // csomagváltás - jellemzően a Stripe webhookból) is az audit naplóba
        // kerülnek, lásd App\Models\Subscription.
        Cashier::useSubscriptionModel(Subscription::class);

        // A Stripe SDK alapértéke 80 mp (kapcsolódás: 30 mp) - lásd
        // config('services.stripe.timeout'). Minden StripeClient (a Cashier
        // is) ezt a közös CurlClient-példányt használja, a külső API-napló
        // (App\Providers\ExternalApiLogServiceProvider) is ezt dekorálja.
        CurlClient::instance()
            ->setTimeout(config('services.stripe.timeout'))
            ->setConnectTimeout(config('services.stripe.connect_timeout'));
    }

    /**
     * Lásd App\Support\AuditContext: a route/parancs/job eseményekből tudja,
     * honnan jön egy audit-bejegyzés, és a queue-ba tett jobok payloadjába
     * (Context) beleteszi az indító kérés aktorát.
     */
    private function registerAuditContextListeners(): void
    {
        $auditContext = fn (): AuditContext => $this->app->make(AuditContext::class);

        Event::listen(RouteMatched::class, fn (RouteMatched $event) => $auditContext()->routeMatched($event->route));
        Event::listen(RequestHandled::class, fn () => $auditContext()->requestHandled());
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $auditContext()->commandStarting($event->command));
        Event::listen(CommandFinished::class, fn () => $auditContext()->commandFinished());
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $auditContext()->jobStarted($event->job->resolveName()));
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => $auditContext()->jobFinished());

        Context::dehydrating(fn (ContextRepository $context) => $auditContext()->addOriginTo($context));
    }
}
