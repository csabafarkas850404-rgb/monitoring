<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\LogRepository;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\LoggedEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A naplózott (logged_events) warning+ bejegyzések és report()-olt
 * kivételek admin listája - lásd App\Support\ErrorReporting\
 * DatabaseLogHandler a rögzítésről.
 */
class AdminLoggedEventsController extends Controller
{
    use DispatchesAuthAudit;

    private const int PER_PAGE = 50;

    public function __construct(private readonly LogRepository $logRepository) {}

    public function index(): View
    {
        return view('admin.logged-events.index', [
            'events' => $this->logRepository->paginateAggregated(self::PER_PAGE),
        ]);
    }

    public function show(int $id): View
    {
        $event = $this->logRepository->findById($id) ?? abort(404);

        return view('admin.logged-events.show', compact('event'));
    }

    /**
     * Csak a nyitott -> megoldott átmenet kerül az audit naplóba (ki, mikor) - lásd
     * AdminReportedErrorsController::resolve().
     */
    public function resolve(int $id, Request $request): RedirectResponse
    {
        $this->logRepository->findById($id) ?? abort(404);

        if (! $this->logRepository->markAsResolved($id)) {
            return redirect()->route('admin.logged-events.show', $id)->with('info', __('error-reporter.already_resolved'));
        }

        $this->dispatchAuthAudit(
            auditableType: LoggedEvent::class,
            auditableId: (string) $id,
            event: 'error_resolved',
            userId: Auth::id(),
            ipAddress: $request->ip(),
        );

        return redirect()->route('admin.logged-events.index')->with('success', __('error-reporter.event_resolved'));
    }
}
