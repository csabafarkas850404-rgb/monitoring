<?php

namespace App\Http\Middleware;

use App\Contracts\SubscriptionRepository;
use App\Support\ErrorReporting\ErrorSubscriptionToken;
use App\Support\ErrorReporting\ExceptionRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A web kérések 500-as válaszát a csomag barátságos, feliratkozó formos
 * hibaoldalára cseréli. A rögzítés maga NEM itt történik, hanem az
 * exception handlerben (lásd ExceptionRecorder) - az minden kivételt lát,
 * ez a middleware csak a saját helyétől befelé dobottakat.
 */
final class InterceptInternalErrors
{
    public function __construct(
        private ExceptionRecorder $recorder,
        private SubscriptionRepository $subscriptionRepository
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('error-reporter.enabled', true) || $response->getStatusCode() !== 500) {
            return $response;
        }

        $exception = $response->exception ?? null;

        // JSON-t váró (fetch/axios) kérésnél a frontend a JSON hibaválaszt
        // tudja feldolgozni, egy teljes HTML oldalt nem - a rögzítést
        // ilyenkor is elvégezte az exception handler.
        if (! $exception instanceof \Throwable || $request->expectsJson()) {
            return $response;
        }

        // KORÁBBAN itt Auth::check() is feltétel volt - vendégeknél (pl. a
        // regisztráció/bejelentkezés, tehát a legkritikusabb "anonymous
        // onboarding" útvonalak) egy 500-as hiba emiatt sosem kapott
        // reported_errors sort, és a vendég a nyers Laravel hibaoldalt látta
        // feliratkozási lehetőség nélkül. Mostantól bejelentkezve és
        // vendégként is ugyanez a barátságos hibaoldal jelenik meg - a
        // különbség csak annyi, hogy vendégnél nincs "már feliratkoztál
        // erre" előzetes ellenőrzés (nincs stabil azonosítója a kéréshez),
        // ő mindig látja a feliratkozó formot.
        //
        // Ha a rögzítés vagy a hibaoldal renderelése maga is elszáll
        // (tipikusan: a hibát épp az adatbázis kiesése okozta, és a layout
        // is kérdezne belőle), az eredeti hibaválasz megy ki - egy második
        // kivétel itt az eredeti hibaoldalt is elvenné a felhasználótól.
        try {
            $reportedError = $this->recorder->record($exception);

            if ($reportedError === null) {
                return $response;
            }

            $userId = Auth::id();

            $hasSubscribed = $userId !== null
                ? $this->subscriptionRepository->hasUserSubscribed((int) $userId, Auth::user()?->email, (int) $reportedError->id)
                : false;

            return response()->view('error-reporter.error-page', [
                'error' => $reportedError,
                'hasSubscribed' => $hasSubscribed,
                'user' => Auth::user(),
                'subscribeToken' => ErrorSubscriptionToken::issue((int) $reportedError->id),
            ], 500);
        } catch (\Throwable) {
            return $response;
        }
    }
}
