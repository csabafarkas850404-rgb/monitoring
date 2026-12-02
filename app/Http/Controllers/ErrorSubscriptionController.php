<?php

namespace App\Http\Controllers;

use App\Contracts\SubscriptionRepository;
use App\DTOs\SubscriptionData;
use App\Models\ReportedError;
use App\Support\ErrorReporting\ErrorSubscriptionToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Feliratkozás egy rögzített hiba javításáról szóló értesítésre (a
 * barátságos hibaoldalról, vendégként is), és a "saját hibaértesítéseim"
 * oldalak.
 */
class ErrorSubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionRepository $subscriptionRepository) {}

    /**
     * A feliratkozás a hibaoldalon kapott jegyhez (error_token) kötött: csak arra a hibára
     * lehet feliratkozni, amelyet a látogató ténylegesen látott, és csak létező hibára.
     * Bejelentkezett usernél a fiók e-mail címe a cél (a beküldött érték figyelmen kívül
     * marad), vendégnél a megadott cím. Egy cím egyszer iratkozhat fel ugyanarra a hibára.
     * Siker után (és "már feliratkoztál" esetén) bejelentkezettet a saját feliratkozásai
     * oldalára, vendéget a nyitóoldalra irányítja - mindkettő a layout flash-üzenetével.
     * A route kéréskorlátos (throttle:error-subscribe), lásd routes/web.php.
     */
    public function subscribe(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'error_token' => ['required', 'string'],
            // Bejelentkezettnél a fiók címe számít, a form értéke csak előtöltés.
            'email' => [filled($user?->email) ? 'nullable' : 'required', 'email', 'max:255'],
        ]);

        $errorId = ErrorSubscriptionToken::resolve($validated['error_token']);

        if ($errorId === null || ! ReportedError::whereKey($errorId)->exists()) {
            throw ValidationException::withMessages(['error_token' => __('error-reporter.subscribe_invalid')]);
        }

        $supportedLocales = config('language-selector.locales', [config('app.locale')]);
        $locale = in_array($user?->locale, $supportedLocales, true) ? $user->locale : app()->getLocale();

        $subscription = $this->subscriptionRepository->create(new SubscriptionData(
            errorId: $errorId,
            userId: Auth::id(),
            email: (string) (filled($user?->email) ? $user->email : $validated['email']),
            locale: $locale
        ));

        // Nem back(): a Referer a hibás kérés URL-je, és ha az egy POST-only
        // útvonal volt, a visszairányítás GET-je 405-öt adna (és a flash elveszne).
        $target = Auth::check() ? route('error-reporter.subscriptions.index') : url('/');

        return redirect($target)->with(
            $subscription->wasRecentlyCreated ? 'success' : 'info',
            trans($subscription->wasRecentlyCreated ? 'error-reporter.subscribtion_success' : 'error-reporter.already_subscribed')
        );
    }

    public function index(): View
    {
        $subscriptions = $this->subscriptionRepository->getSubscriptionsForUser((int) Auth::id());

        return view('error-reporter.subscriptions.index', compact('subscriptions'));
    }

    public function show(int $id): View
    {
        $subscription = $this->subscriptionRepository->findUserSubscription((int) Auth::id(), $id);
        if (! $subscription) {
            abort(404);
        }

        return view('error-reporter.subscriptions.show', compact('subscription'));
    }
}
