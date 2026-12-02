<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\ErrorRepository;
use App\Contracts\SubscriptionRepository;
use App\Jobs\NotifySubscribersJob;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\ReportedError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A rögzített (reported_errors) hibák admin listája, részletei és lezárása
 * (opcionálisan a feliratkozók értesítésével) - lásd
 * App\Support\ErrorReporting\ExceptionRecorder a rögzítésről.
 */
class AdminReportedErrorsController extends Controller
{
    use DispatchesAuthAudit;

    private const int PER_PAGE = 50;

    public function __construct(
        private readonly ErrorRepository $errorRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
    ) {}

    public function index(): View
    {
        // Nem $errors: az a nézetekben a validációs hibák (ViewErrorBag) megosztott neve.
        return view('admin.error-reporter.index', [
            'reportedErrors' => $this->errorRepository->paginateAggregated(self::PER_PAGE),
        ]);
    }

    public function show(int $id): View
    {
        $error = $this->errorRepository->findById($id) ?? abort(404);

        // Csak a még nem értesített feliratkozók nyelvei, és mindig az angol (tartalék szöveg).
        $locales = $error->subscriptions->whereNull('notified_at')->pluck('locale')->push('en')->unique()->values();

        return view('admin.error-reporter.show', compact('error', 'locales'));
    }

    /**
     * Lezárás, "értesítéssel" gombnál a feliratkozók a saját nyelvükön megadott üzenetet
     * kapják; ha ahhoz a nyelvhez nincs szöveg, az angol (majd az első kitöltött) a tartalék,
     * így senki sem marad ki csendben. Csak a még nem értesített feliratkozók kapnak levelet:
     * egy újranyílt és újra lezárt hibánál a korábban értesítettek nem kapnak másodszor.
     * Csak a nyitott -> megoldott átmenet értesít és kerül az audit naplóba (ki,
     * mikor): egy dupla beküldés vagy egy már lezárt hiba újbóli lezárása nem küld újra
     * levelet.
     */
    public function resolve(int $id, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'translations' => ['nullable', 'array'],
            'translations.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $error = $this->errorRepository->findById($id) ?? abort(404);

        // Lezárás + értesítés szöveg nélkül: a hiba lezáródna, de senki nem kapna levelet, és
        // utólag sem lehetne pótolni - ezért ilyenkor nem zárjuk le, hanem hibát adunk.
        if ($request->has('resolve_and_notify')
            && $error->subscriptions->whereNull('notified_at')->isNotEmpty()
            && collect($validated['translations'] ?? [])->filter(fn ($text) => filled($text))->isEmpty()) {
            throw ValidationException::withMessages(['translations' => __('error-reporter.resolve_notify_text_required')]);
        }

        if (! $this->errorRepository->markAsResolved($id)) {
            return redirect()->route('admin.error-reporter.show', $id)->with('info', __('error-reporter.already_resolved'));
        }

        $notified = 0;

        if ($request->has('resolve_and_notify')) {
            $translations = $validated['translations'] ?? [];

            $fallbackText = collect($translations)->filter(fn ($text) => filled($text))->first(default: '');
            $fallbackText = filled($translations['en'] ?? null) ? $translations['en'] : $fallbackText;

            foreach ($error->subscriptions->whereNull('notified_at') as $subscription) {
                $messageText = filled($translations[$subscription->locale] ?? null) ? $translations[$subscription->locale] : $fallbackText;

                if ($messageText !== '') {
                    $this->subscriptionRepository->saveResolutionMessage((int) $subscription->id, $messageText);
                    dispatch(new NotifySubscribersJob($subscription->email, $messageText, $subscription->locale));
                    $notified++;
                }
            }
        }

        $this->dispatchAuthAudit(
            auditableType: ReportedError::class,
            auditableId: (string) $id,
            event: 'error_resolved',
            userId: Auth::id(),
            ipAddress: $request->ip(),
            newValues: ['notified_subscribers' => $notified],
        );

        return redirect()->route('admin.error-reporter.index')
            ->with('success', __('error-reporter.resolved_success', ['count' => $notified]));
    }
}
