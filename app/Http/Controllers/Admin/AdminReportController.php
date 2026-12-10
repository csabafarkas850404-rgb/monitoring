<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppealStatus;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Http\Requests\ActionUserReportRequest;
use App\Jobs\TriageUserReportJob;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\AppealDecisionNotification;
use App\Notifications\ReportOutcomeNotification;
use App\Services\AbuseSignalService;
use App\Services\AppealResponseDrafter;
use App\Services\SuspensionBillingService;
use App\Services\UserSafetyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin review-felület a UserReport-okhoz (jelentések) és a
 * UserReportAppeal-ekhez (fellebbezések) - eddig egyik sem volt bárhonnan
 * kezelhető, a jelentések örökre "pending" státuszban maradtak. Felhasználói
 * bejelentés már nincs: a jelentés az adatbázisban a felfüggesztés (és a fellebbezés) alapja.
 *
 * Admin-jogosultsághoz kötve (lásd App\Http\Middleware\EnsureUserIsAdmin).
 */
class AdminReportController extends Controller
{
    /**
     * Két fül (lásd resources/views/admin/reports/index.blade.php): "Jelentések"
     * (pending/reviewed státuszú UserReport-ok, a "kiskorú" ok mindig legfelül)
     * és "Fellebbezések" (pending státuszú UserReportAppeal-ek).
     */
    public function index(Request $request): View
    {
        $activeTab = match ($request->query('tab')) {
            'appeals' => 'appeals',
            'signals' => 'signals',
            default => 'reports',
        };

        $reports = collect();
        $appeals = collect();
        $signalUsers = collect();
        $signalKindsByUser = [];
        $abuseSignals = app(AbuseSignalService::class);

        if ($activeTab === 'reports') {
            $reports = UserReport::with(['reporter', 'reportedUser'])
                ->whereIn('status', [ReportStatus::Pending->value, ReportStatus::Reviewed->value])
                ->orderByRaw("reason = 'underage' desc")
                // AI-triázs (App\Jobs\TriageUserReportJob) - a "kiskorú" ok
                // után, de a létrehozás dátuma előtt rendez; null (még nem
                // triázsolt, vagy AI nincs konfigurálva) a lista végére esik,
                // NEM tolja el a többi jelentést.
                ->orderByRaw("CASE ai_priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")
                ->orderBy('created_at')
                ->paginate(20, ['*'], 'reports_page');
        } elseif ($activeTab === 'signals') {
            $signalUsers = $abuseSignals->usersAwaitingSignalReview()
                ->orderBy('restricted_at')
                ->paginate(20, ['*'], 'signals_page');
            $signalKindsByUser = $abuseSignals->matchedBannedKindsFor($signalUsers->getCollection());
        } else {
            $appeals = UserReportAppeal::with(['user', 'report'])
                ->where('status', AppealStatus::Pending->value)
                ->orderBy('created_at')
                ->paginate(20, ['*'], 'appeals_page');
        }

        return view('admin.reports.index', compact('activeTab', 'reports', 'appeals', 'signalUsers', 'signalKindsByUser'));
    }

    public function show(int $id): View
    {
        $report = UserReport::with(['reporter', 'reportedUser', 'reviewer'])->findOrFail($id);

        $priorReportsCount = UserReport::where('reported_user_id', $report->reported_user_id)
            ->where('id', '!=', $report->id)
            ->count();

        return view('admin.reports.show', compact('report', 'priorReportsCount'));
    }

    /**
     * AI-priorizálást + rövid összegzést készít egy jelentéshez, gombnyomásra
     * (lásd App\Jobs\TriageUserReportJob docblockja, miért NEM automatikus).
     * dispatchSync(): az admin a redirect után azonnal látja az eredményt,
     * nem kell a queue worker-re várnia.
     */
    public function triage(int $id): RedirectResponse
    {
        $report = UserReport::findOrFail($id);

        TriageUserReportJob::dispatchSync($report);

        if ($report->fresh()->ai_priority === null) {
            return redirect()->route('admin.reports.show', $id)->with('error', __('admin.reports.ai_triage_failed'));
        }

        return redirect()->route('admin.reports.show', $id)->with('success', __('admin.reports.ai_triage_done'));
    }

    public function dismiss(int $id, UserSafetyService $userSafetyService): RedirectResponse
    {
        $report = $this->decideReport($id, ['status' => ReportStatus::Dismissed]);

        if ($report === null) {
            return $this->alreadyDecided();
        }

        // Ha nincs más, még elbírálatlan jelentés a jelentett user ellen, a
        // (lásd UserSafetyService::maybeAutoRestrict()) korlátozást is
        // feloldjuk - "nincs szabályszegés" döntés mellett nem maradhat
        // korlátozva.
        $userSafetyService->liftRestrictionIfNoPendingReports($report->reported_user_id);

        // A bejelentő azóta törölhette a fiókját - a jelentés ettől még elbírálható.
        $report->reporter?->notify(new ReportOutcomeNotification(ReportStatus::Dismissed));

        return redirect()->route('admin.reports.index')->with('success', __('admin.reports.dismissed'));
    }

    /**
     * A jelentés jogosnak minősítése - felfüggeszti a jelentett usert (lásd
     * UserSafetyService::suspend()), és mindkét felet értesíti.
     */
    public function action(ActionUserReportRequest $request, int $id): RedirectResponse
    {
        // Törölt (soft-delete-elt) fiókot nem lehet felfüggeszteni: a fióktörlés a függő
        // jelentéseket lezárja (AccountDeletionService), ez a régebben maradt sorokra véd -
        // a státusz ilyenkor NEM változik.
        if (UserReport::with('reportedUser')->findOrFail($id)->reportedUser === null) {
            return redirect()->route('admin.reports.show', $id)->with('error', __('admin.reports.reported_account_deleted'));
        }

        $report = $this->decideReport($id, [
            'status' => ReportStatus::Actioned,
            'resolution_note' => $request->validated('resolution_note'),
        ]);

        if ($report === null) {
            return $this->alreadyDecided();
        }

        app(UserSafetyService::class)->suspend($report, $report->reason->label());

        $report->reporter?->notify(new ReportOutcomeNotification(ReportStatus::Actioned));
        $report->reportedUser->notify(new AccountSuspendedNotification($report->reason->label()));

        return redirect()->route('admin.reports.index')->with('success', __('admin.reports.actioned'));
    }

    /**
     * "Jel-egyezések" fül: hamis találat - a user jelei többé nem korlátoznak,
     * a korlátozás feloldódik (ha nincs más függő jelentés).
     */
    public function clearSignalMatch(int $id, AbuseSignalService $abuseSignals): RedirectResponse
    {
        $user = $abuseSignals->usersAwaitingSignalReview()->whereKey($id)->first();

        if ($user === null) {
            return $this->signalMatchGone();
        }

        $abuseSignals->clearSignalReview($user);

        return redirect()->route('admin.reports.index', ['tab' => 'signals'])->with('success', __('admin.reports.signal_cleared'));
    }

    /**
     * "Jel-egyezések" fül: jogos találat - a fiók felfüggesztése. A felfüggesztés
     * (és a fellebbezés) jelentéshez kötött, ezért az admin nevében egy
     * "Egyéb" okú, azonnal intézkedettnek jelölt jelentés készül.
     */
    public function suspendSignalMatch(Request $request, int $id, AbuseSignalService $abuseSignals, UserSafetyService $userSafetyService): RedirectResponse
    {
        $resolutionNote = $request->validate(['resolution_note' => ['nullable', 'string', 'max:2000']])['resolution_note'] ?? null;
        $user = $abuseSignals->usersAwaitingSignalReview()->whereKey($id)->first();

        if ($user === null) {
            return $this->signalMatchGone();
        }

        $report = UserReport::create([
            'reporter_id' => auth()->id(),
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Other,
            'description' => __('admin.reports.signal_match_report_description', [], 'hu'),
            'status' => ReportStatus::Actioned,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
            'resolution_note' => $resolutionNote,
        ]);

        $userSafetyService->suspend($report, ReportReason::Other->label());
        $user->notify(new AccountSuspendedNotification(ReportReason::Other->label()));

        return redirect()->route('admin.reports.index', ['tab' => 'signals'])->with('success', __('admin.reports.signal_suspended'));
    }

    public function approveAppeal(Request $request, int $id, UserSafetyService $userSafetyService): RedirectResponse
    {
        $adminResponse = $request->validate(['admin_response' => 'nullable|string|max:2000'])['admin_response'] ?? null;

        if ($deleted = $this->denyIfAppellantDeleted($id)) {
            return $deleted;
        }

        $appeal = $this->decideAppeal($id, AppealStatus::Approved, $adminResponse);

        if ($appeal === null) {
            return $this->alreadyDecided(['tab' => 'appeals']);
        }

        // A fellebbezés a beadáskori felfüggesztő jelentésre szól (lásd AppealController::store()).
        // Ha a fiókot azóta egy MÁSIK jelentés alapján függesztették fel, a jóváhagyás csak a
        // fellebbezett jelentést bírálja felül: a mostani felfüggesztés marad, a user ez ellen
        // külön fellebbezhet.
        $suspendingReportId = $appeal->user->suspended_by_report_id;

        if ($appeal->user->suspended_at !== null && $appeal->user_report_id !== null && $suspendingReportId !== null
            && (int) $suspendingReportId !== (int) $appeal->user_report_id) {
            $appeal->user->notify(new AppealDecisionNotification(true, $adminResponse, stillSuspended: true));

            return redirect()->route('admin.reports.index', ['tab' => 'appeals'])
                ->with('warning', __('admin.reports.appeal_approved_still_suspended', ['report' => $suspendingReportId]));
        }

        $userSafetyService->unsuspend($appeal->user_id);
        $appeal->user->notify(new AppealDecisionNotification(true, $adminResponse));

        return redirect()->route('admin.reports.index', ['tab' => 'appeals'])->with('success', __('admin.reports.appeal_approved'));
    }

    public function denyAppeal(Request $request, int $id): RedirectResponse
    {
        $adminResponse = $request->validate(['admin_response' => 'nullable|string|max:2000'])['admin_response'] ?? null;

        if ($deleted = $this->denyIfAppellantDeleted($id)) {
            return $deleted;
        }

        $appeal = $this->decideAppeal($id, AppealStatus::Denied, $adminResponse);

        if ($appeal === null) {
            return $this->alreadyDecided(['tab' => 'appeals']);
        }

        // Végleges kizárás: az előfizetés lemondásra kerül, a kifizetett időszak díját nem térítjük
        // vissza (lásd SuspensionBillingService, ÁSZF).
        $subscriptionCancelled = app(SuspensionBillingService::class)->cancelSubscriptions($appeal->user) > 0;

        $appeal->user->notify(new AppealDecisionNotification(false, $adminResponse, $subscriptionCancelled));

        return redirect()->route('admin.reports.index', ['tab' => 'appeals'])->with('success', __('admin.reports.appeal_denied'));
    }

    /**
     * AI-draftot generál az admin_response mezőhöz - az admin ÁTNÉZI/
     * SZERKESZTI a szöveget a form textarea-jában, mielőtt ténylegesen
     * approveAppeal()/denyAppeal()-lel elküldi. Az AI SOSEM küld semmit
     * közvetlenül a felhasználónak.
     */
    public function draftAppealResponse(Request $request, int $id, AppealResponseDrafter $drafter): RedirectResponse
    {
        $appeal = UserReportAppeal::with(['user', 'report'])->findOrFail($id);
        $decision = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'deny'])],
        ])['decision'];

        $draft = $drafter->draft($appeal, $decision === 'approve');

        if ($draft === null) {
            return redirect()->route('admin.reports.index', ['tab' => 'appeals'])
                ->with('error', __('admin.reports.ai_draft_failed'));
        }

        return redirect()->route('admin.reports.index', ['tab' => 'appeals'])
            ->with('ai_draft_appeal_id', $appeal->id)
            ->with('ai_draft_text', $draft)
            ->with('success', __('admin.reports.ai_draft_generated'));
    }

    /**
     * A form textarea JELENLEGI szövegét (AI-draft vagy már kézzel
     * szerkesztett) fordítja le a fellebbező felhasználó saját nyelvére
     * (users.locale) - ugyanabba a textarea-ba kerül vissza, az admin
     * onnantól ugyanúgy átnézi/szerkeszti, mielőtt approveAppeal()/
     * denyAppeal()-lel ténylegesen elküldi.
     */
    public function translateAppealResponse(Request $request, int $id, AppealResponseDrafter $drafter): RedirectResponse
    {
        $appeal = UserReportAppeal::with('user')->findOrFail($id);
        $text = $request->validate([
            'admin_response' => ['required', 'string', 'max:2000'],
        ])['admin_response'];

        $translated = $drafter->translate($text, $appeal->user->locale ?? config('app.locale'));

        if ($translated === null) {
            return redirect()->route('admin.reports.index', ['tab' => 'appeals'])
                ->with('error', __('admin.reports.ai_translate_failed'));
        }

        return redirect()->route('admin.reports.index', ['tab' => 'appeals'])
            ->with('ai_draft_appeal_id', $appeal->id)
            ->with('ai_draft_text', $translated)
            ->with('success', __('admin.reports.ai_translate_done'));
    }

    /**
     * A jelentés elbírálása csak akkor történik meg, ha még függő/megnézett
     * (pending/reviewed): a státusz-ellenőrzés és az átírás egy zárolt
     * tranzakcióban fut, így dupla kattintás vagy két admin egyidejű döntése
     * mellett is pontosan egyszer megy ki az értesítés / felfüggesztés.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function decideReport(int $id, array $attributes): ?UserReport
    {
        return DB::transaction(function () use ($id, $attributes): ?UserReport {
            $report = UserReport::with(['reporter', 'reportedUser'])->lockForUpdate()->findOrFail($id);

            if (! in_array($report->status, [ReportStatus::Pending, ReportStatus::Reviewed], true)) {
                return null;
            }

            $report->update($attributes + [
                'reviewed_at' => now(),
                'reviewed_by' => auth()->id(),
            ]);

            return $report;
        });
    }

    /**
     * A fellebbezés elbírálása csak függő (pending) állapotban - lásd
     * decideReport().
     */
    private function decideAppeal(int $id, AppealStatus $status, ?string $adminResponse): ?UserReportAppeal
    {
        return DB::transaction(function () use ($id, $status, $adminResponse): ?UserReportAppeal {
            $appeal = UserReportAppeal::with('user')->lockForUpdate()->findOrFail($id);

            if ($appeal->status !== AppealStatus::Pending) {
                return null;
            }

            $appeal->update([
                'status' => $status,
                'reviewed_at' => now(),
                'reviewed_by' => auth()->id(),
                'admin_response' => $adminResponse,
            ]);

            return $appeal;
        });
    }

    /**
     * Törölt fiók fellebbezéséről nem lehet dönteni (nincs kit visszaállítani / kinek
     * lemondani az előfizetését) - a fióktörlés a függő fellebbezést lezárja
     * (AccountDeletionService), ez a régebben maradt sorokra véd, állapotváltozás nélkül.
     */
    private function denyIfAppellantDeleted(int $id): ?RedirectResponse
    {
        if (UserReportAppeal::with('user')->findOrFail($id)->user !== null) {
            return null;
        }

        return redirect()->route('admin.reports.index', ['tab' => 'appeals'])->with('error', __('admin.reports.appeal_account_deleted'));
    }

    private function signalMatchGone(): RedirectResponse
    {
        return redirect()->route('admin.reports.index', ['tab' => 'signals'])->with('error', __('admin.reports.signal_gone'));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function alreadyDecided(array $query = []): RedirectResponse
    {
        return redirect()->route('admin.reports.index', $query)->with('error', __('admin.reports.already_decided'));
    }
}
