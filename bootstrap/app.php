<?php

use App\Domain\Monitoring\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\AcceptJson;
use App\Http\Middleware\ApplyWebLocale;
use App\Http\Middleware\BlockKnownBots;
use App\Http\Middleware\EnforceMinimumAppVersion;
use App\Http\Middleware\EnsureAccountNotSuspended;
use App\Http\Middleware\EnsureApiAccessGates;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureLegalCompliance;
use App\Http\Middleware\EnsureLocalEnvironment;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureNotProduction;
use App\Http\Middleware\EnsureProfileIsComplete;
use App\Http\Middleware\EnsureRegionSwitchCooldown;
use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Middleware\EnsureUserHasAdminPermission;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\InterceptInternalErrors;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Http\Middleware\LightThrottle;
use App\Http\Middleware\PreventDuringImpersonation;
use App\Http\Middleware\RequireApiConfirmation;
use App\Http\Middleware\RequireAppCheck;
use App\Http\Middleware\RequireJsonBody;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\ThrottleByEmail;
use App\Http\Middleware\TrackDynamoDbRequestLifecycle;
use App\Http\Middleware\TrackExternalApiRequestLifecycle;
use App\Http\Middleware\TrackSqlCacheRequestLifecycle;
use App\Http\Middleware\VerifyInternalServiceSecret;
use App\Support\ApiErrorResponse;
use App\Support\ExternalApiLog\ExternalApiLog;
use Dotenv\Dotenv;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Env;
use Symfony\Component\HttpKernel\Exception\HttpException;

$basePath = dirname(__DIR__);

// A lenti ->withMiddleware() closure ebben a Laravel verzióban a HTTP/
// console Kernel FELOLDÁSAKOR fut le (Container::afterResolving), ami MIND
// a két belépési ponton (public/index.php, artisan) korábban történik,
// mint a tényleges bootstrap() hívás - vagyis a .env/config betöltése előtt.
// Emiatt a closure-ben a config()/app()->environment() helperek még NEM
// hívhatók biztonságosan (a container 'config'/'env' bindingjai még
// nincsenek regisztrálva - ez korábban `Target class [config] does not
// exist` hibával el is szállt minden kérésnél/artisan parancsnál).
// Mivel a closure-nek csak az APP_ENV nyers értékére van szüksége, azt itt,
// még a closure regisztrálása előtt, a keretrendszer saját
// LoadEnvironmentVariables bootstrapperével megegyező módon betöltjük - az
// ottani (később, a tényleges bootstrap() alatt lefutó) betöltés emiatt
// biztonságosan no-op lesz ugyanarra a (Env::getRepository()) tárra.
Dotenv::create(Env::getRepository(), $basePath)->safeLoad();

return Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Auto-discovery: bármelyik app/Listeners-beli osztály handle*()/
    // __invoke() metódusa, aminek az első paramétere egy event-osztály,
    // automatikusan regisztrálódik arra az eseményre - nincs
    // EventServiceProvider ebben a projektben, enélkül ez korábban
    // egyáltalán nem futott volna le (lásd App\Listeners\LogSuccessfulLogin
    // és a többi auth-event audit listener).
    // A monitoring termék parancsai (app/Domain/Monitoring/Console).
    ->withCommands([$basePath.'/app/Domain/Monitoring/Console'])
    // A monitoring termék listenerei (app/Domain/Monitoring/Listeners) is bekerülnek az automatikus felderítésbe.
    ->withEvents(discover: [$basePath.'/app/Listeners', $basePath.'/app/Domain/Monitoring/Listeners'])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [
            'app_locale',
        ]);
        $middleware->prependToGroup('web', [
            ApplyWebLocale::class,
        ]);
        // Ugyanez a feltétel a config/sql-cache-admin-log.php 'enabled' alapértéke -
        // a profiler csak ott gyűjt, ahol ez a middleware el is menti.
        if (! str_contains(env('APP_ENV', ''), 'prod')) {
            $middleware->web(append: [
                TrackSqlCacheRequestLifecycle::class,
            ]);
        }
        // Csak local/staging - NEM 'testing': a DynamoDB naplózás minden
        // egyes AWS SDK híváshoz egy extra middleware-réteget told be (lásd
        // App\Support\DynamoDbAdminLog\LoggingDynamoDbClientService), ami a
        // teszt-környezet szűk (128M) memory_limit-je mellett, Xdebug
        // step-debug móddal kombinálva egy-két, sok DynamoDB-hívást végző
        // tesztet a limit fölé tolt - lásd App\Providers\
        // DynamoDbAdminLogServiceProvider ugyanezt a szűkítést.
        if (in_array(env('APP_ENV', ''), ['local', 'staging'], true)) {
            $middleware->web(append: [
                TrackDynamoDbRequestLifecycle::class,
            ]);
        }
        // Lásd App\Support\ExternalApiLog\* - a Stripe/Billingo
        // API-forgalom admin naplója. Élesben is fut (a megőrzési időt a
        // DynamoDB TTL adja), a teszt-futásokat kivéve - lásd
        // ExternalApiLog::isEnabled() (az az app még nem épült fel, ezért
        // itt az env() kell).
        if (! in_array(env('APP_ENV', ''), ExternalApiLog::DISABLED_ENVIRONMENTS, true)) {
            $middleware->web(append: [
                TrackExternalApiRequestLifecycle::class,
            ]);
        }
        $middleware->web(append: [
            InterceptInternalErrors::class,
            // Minden Ensure* ELŐTT: egy érvénytelenített session (lásd
            // ott) már semmilyen kapun ne jusson tovább bejelentkezve.
            EnsureSessionIsCurrent::class,
            // A többi Ensure* ELŐTT: amíg egy admin nem igazolta a második
            // faktort, semmi más (profil, jogi checkpoint stb.) nem érhető el.
            EnsureMfaVerified::class,
            // append (NEM prependToGroup) - ennek Auth::check()-re van
            // szüksége, ami csak a 'web' csoport beépített StartSession/
            // auth middleware-jei UTÁN érhető el; prependToGroup esetén a
            // session még nem indult volna el, Auth::check() mindig false
            // lenne, és a middleware némán no-op-olna.
            EnsureAccountNotSuspended::class,
            // Az aktiválás (e-mail-megerősítés) kötelező - lásd ott. A
            // felfüggesztés UTÁN (a felfüggesztett user a fellebbezésre kerül).
            EnsureEmailIsVerified::class,
            EnsureRegionSwitchCooldown::class,
            // Korábban a /home route-hoz volt kötve (routes/web.php) - lásd
            // EnsureLegalCompliance saját docblockja, miért lett globális.
            EnsureLegalCompliance::class,
            EnsureProfileIsComplete::class,
        ]);
        $middleware->prependToGroup('api', [
            AcceptJson::class,
        ]);
        // Az írási kérések törzse csak JSON lehet (415), a böngészős "simple
        // request"-ek (űrlap-kódolt POST) elleni védelem - lásd RequireJsonBody.
        // Utána az API nyelve (Accept-Language, a JWT claim a JwtAuthMiddleware-ben)
        // és az appverzió-ellenőrzés (426) - ebben a sorrendben, hogy a 426
        // üzenete már a kérés nyelvén menjen. A user mentett nyelvét (users.
        // locale) az API nem írja át, lásd App\Support\ApiLocale.
        $middleware->appendToGroup('api', [
            RequireJsonBody::class,
            SetApiLocale::class,
            EnforceMinimumAppVersion::class,
        ]);
        // Böngészőoldali védelmi fejlécek minden válaszra - lásd ott.
        $middleware->append(SetSecurityHeaders::class);
        // A throttle.light ugyanott fusson, mint a standard throttle (a
        // prioritási listában közvetlenül utána): a nem prioritásos
        // middleware-ek (pl. guest) ELŐTT, a route-paraméter kötése előtt -
        // így egy átirányított vagy 404-es kérés is a keretbe számít, ahogy a
        // standard throttle-nál (lásd routes/web.php).
        $middleware->appendToPriorityList(ThrottleRequests::class, LightThrottle::class);
        // A teszt-eszközök környezet-ellenőrzése (non-production, local-only) az auth ELŐTT
        // fusson: a route-middleware-eket a Laravel e lista szerint rendezi, enélkül egy
        // vendég productionben belépési átirányítást kapna 404 helyett (az oldal léte kiderülne).
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureNotProduction::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureLocalEnvironment::class);
        $middleware->alias([
            'internal.secret' => VerifyInternalServiceSecret::class,
            'admin' => EnsureUserIsAdmin::class,
            'admin.permission' => EnsureUserHasAdminPermission::class,
            'bot-block' => BlockKnownBots::class,
            'capture-attribution' => CaptureAttribution::class,
            'not-impersonating' => PreventDuringImpersonation::class,
            'non-production' => EnsureNotProduction::class,
            'local-only' => EnsureLocalEnvironment::class,
            'throttle.light' => LightThrottle::class,
            'throttle.email' => ThrottleByEmail::class,
            'jwt.auth' => JwtAuthMiddleware::class,
            'api.gates' => EnsureApiAccessGates::class,
            'api.confirmed' => RequireApiConfirmation::class,
            'api.app-check' => RequireAppCheck::class,
        ]);
        // A megbízható proxyk listája a config/trustedproxy.php-ban van (ALB,
        // Cloudflare mögött a Cloudflare-tartományok is) - ott az indoklás,
        // miért nem lehet 'at: *': az ALB a kliens saját X-Forwarded-For
        // értékét nem törli, csak hozzáfűz, és "mindenki megbízható" mellett
        // a Symfony épp a kliens által küldött első elemet adta kliens-IP-nek.
        // Az X-Forwarded-Host/-Prefix fejléceket egyik proxynk sem állítja,
        // csak a kliens küldhetné (pl. hogy a generált linkek a saját
        // domainjére mutassanak), ezért azokat nem fogadjuk el.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_AWS_ELB);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Az api/* kérések egységes hibaformátuma ({message, error[, errors]}),
        // lásd App\Support\ApiErrorResponse. ELSŐ a render-callbackek között,
        // hogy az API-kérésekre a webes callbackek (419) ne fussanak; a
        // hibajelentést (error-reporter) a renderelés nem érinti.
        $exceptions->render(fn (Throwable $e, Request $request) => ApiErrorResponse::render($e, $request));
        // Elavult/érvénytelen CSRF token (419) esetén a Laravel alapból egy
        // önálló, "Page Expired" hibaoldalt renderel - ez egy zsákutca: a
        // usernek vissza kell lapoznia, és az űrlap tartalma (amit
        // kitöltött) elveszik. Ehelyett visszaküldjük az előző oldalra
        // (amiről a kérés jött) egy FRISS CSRF tokennel (a redirect már egy
        // új GET, tehát a form @csrf-je is újratöltődik) + egy flash
        // hibaüzenettel - a user egyből újraküldheti az űrlapot, tartalom-
        // vesztés nélkül újra kitöltenie sem kell (withInput() megőrzi,
        // amit beírt).
        //
        // FONTOS: a Handler::prepareException() a TokenMismatchExceptiont
        // MÁR egy Symfony HttpException(419)-re lecserélve adja tovább a
        // render-callbackeknek (lásd Handler::prepareException() a
        // vendor/laravel/framework-ben) - egy TokenMismatchException-re
        // type-hintelt callback emiatt SOSEM futna le, a http státuszkódot
        // kell vizsgálni.
        $exceptions->render(function (HttpException $e, $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', 'cf-turnstile-response']))
                ->with('error', __('common.session_expired_retry'));
        });
    })->create();
