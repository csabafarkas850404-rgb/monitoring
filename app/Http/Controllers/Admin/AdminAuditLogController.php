<?php

namespace App\Http\Controllers\Admin;

use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserMatch;
use App\Models\Expiration;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalAcceptance;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\LoggedEvent;
use App\Models\Profile;
use App\Models\Refund;
use App\Models\ReportedError;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRegion;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Models\WithdrawalRequest;
use App\Services\AuditLogService;
use App\Services\UserAuditTrailService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Az AuditLogService::historyFor() eddig sehonnan nem volt elérve (a
 * modelleken lévő HasQueuedAudits trait szorgalmasan írta az adatot, de nem
 * volt admin felület, ami vissza is olvassa) - ez a controller pótolja ezt,
 * két fülön:
 * - "Típus és azonosító": pontosan egy entitás (pl. egy adott user, egy adott
 *   számla) audit előzménye típus + ID alapján.
 * - "Felhasználóra keresés": előbb megkeresi a usert email/ID alapján, majd a
 *   választott (user-hez köthető) típushoz TARTOZÓ ÖSSZES rekord audit
 *   előzményét összefésülve mutatja - lásd App\Services\UserAuditTrailService
 *   (ugyanezt a logikát használja a GDPR export és a törléskori PII-redakció
 *   is, lásd annak docblockját).
 *
 * Admin-jogosultsághoz kötve (lásd App\Http\Middleware\EnsureUserIsAdmin).
 */
class AdminAuditLogController extends Controller
{
    /**
     * A HasQueuedAudits-ot használó modellek - lásd azok osztálynevét
     * `auditable_type`-ként tárolva a DynamoDB audit_logs táblában -, plusz
     * a modellhez nem kötött auth-események ("AuthEvent": sikertelen belépés
     * ismeretlen emailre, zárolás, SMS-kód, érvénytelen belépési link,
     * sikertelen social login; az azonosító az email cím, "phone:{hash}",
     * "login_link" vagy "social:{provider}").
     *
     * @return array<string, string>
     */
    private static function auditableTypes(): array
    {
        return [
            User::class => __('admin.audit_logs.types.user'),
            Profile::class => __('admin.audit_logs.types.profile'),
            BillingAccount::class => __('admin.audit_logs.types.billing_account'),
            Invoice::class => __('admin.audit_logs.types.invoice'),
            InvoiceItem::class => __('admin.audit_logs.types.invoice_item'),
            LegalAcceptance::class => __('admin.audit_logs.types.legal_acceptance'),
            LegalDocument::class => __('admin.audit_logs.types.legal_document'),
            LegalRegion::class => __('admin.audit_logs.types.legal_region'),
            LegalCountry::class => __('admin.audit_logs.types.legal_country'),
            SocialAccount::class => __('admin.audit_logs.types.social_account'),
            UserBlock::class => __('admin.audit_logs.types.user_block'),
            UserReport::class => __('admin.audit_logs.types.user_report'),
            UserReportAppeal::class => __('admin.audit_logs.types.user_report_appeal'),
            DynamoPaymentRecord::class => __('admin.audit_logs.types.payment_record'),
            Subscription::class => __('admin.audit_logs.types.subscription'),
            Refund::class => __('admin.audit_logs.types.refund'),
            UserRegion::class => __('admin.audit_logs.types.user_region'),
            DynamoUserMatch::class => __('admin.audit_logs.types.match'),
            SupportTicket::class => __('admin.audit_logs.types.support_ticket'),
            SupportTicketReply::class => __('admin.audit_logs.types.support_ticket_reply'),
            LegalDocumentCountry::class => __('admin.audit_logs.types.legal_document_country'),
            FaqCategory::class => __('admin.audit_logs.types.faq_category'),
            FaqItem::class => __('admin.audit_logs.types.faq_item'),
            Expiration::class => __('admin.audit_logs.types.expiration'),
            WithdrawalRequest::class => __('admin.audit_logs.types.withdrawal_request'),
            // Nem HasQueuedAudits-os modellek: csak az admin lezárása kerül a naplóba
            // (AdminReportedErrorsController / AdminLoggedEventsController::resolve()).
            ReportedError::class => __('admin.audit_logs.types.reported_error'),
            LoggedEvent::class => __('admin.audit_logs.types.logged_event'),
            UserAuditTrailService::AUTH_EVENT_TYPE => __('admin.audit_logs.types.auth_event'),
        ];
    }

    /**
     * Mindkét fül eredménye eleve teljes egészében memóriában van (lásd
     * AuditLogService/UserAuditTrailService docblockja - a DynamoDB
     * skip()/offset()-et nem támogat, a "felhasználóra keresés" fül pedig
     * amúgy is több partíciót fésül össze PHP-ben) - ezért egyszerűbb és
     * konzisztensebb a már betöltött Collection-t lapozni, mint valódi
     * DynamoDB cursor-alapú lapozást bevezetni csak az egyik fülhöz.
     */
    private const int PER_PAGE = 50;

    public function index(Request $request, AuditLogService $auditLogService, UserAuditTrailService $userAuditTrailService): View
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::auditableTypes()))],
            'id' => ['nullable', 'string', 'max:255'],
            'user_query' => ['nullable', 'string', 'max:255'],
            'user_type' => ['nullable', 'string', 'in:'.implode(',', array_merge(array_keys(UserAuditTrailService::types()), ['all']))],
        ]);

        $entries = collect();

        if (! empty($validated['type']) && ! empty($validated['id'])) {
            $entries = $auditLogService->historyFor($validated['type'], $validated['id']);
        }

        $foundUser = null;
        $userEntries = collect();

        if (! empty($validated['user_query'])) {
            $foundUser = User::findByEmailOrId($validated['user_query']);

            if ($foundUser && ! empty($validated['user_type'])) {
                $userEntries = $validated['user_type'] === 'all'
                    ? $userAuditTrailService->historyForAllTypes($foundUser)
                    : $userAuditTrailService->historyForType($foundUser, $validated['user_type']);
            }
        }

        return view('admin.audit-logs.index', [
            'activeTab' => ! empty($validated['user_query']) ? 'user-search' : 'type-id',
            'types' => self::auditableTypes(),
            'selectedType' => $validated['type'] ?? null,
            'selectedId' => $validated['id'] ?? null,
            'entries' => $this->paginate($entries, 'entries_page'),
            'userScopedTypes' => UserAuditTrailService::types(),
            'userQuery' => $validated['user_query'] ?? null,
            'selectedUserType' => $validated['user_type'] ?? null,
            'foundUser' => $foundUser,
            'userEntries' => $this->paginate($userEntries, 'user_entries_page'),
        ]);
    }

    /**
     * Az index()-szel egyező szűrőkkel (type+id VAGY user_query+user_type)
     * a TELJES, lapozás nélküli találati halmazt streameli ki CSV-ként -
     * lásd request()->query() felhasználását az index nézet export-linkjeiben.
     */
    public function export(Request $request, AuditLogService $auditLogService, UserAuditTrailService $userAuditTrailService): StreamedResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::auditableTypes()))],
            'id' => ['nullable', 'string', 'max:255'],
            'user_query' => ['nullable', 'string', 'max:255'],
            'user_type' => ['nullable', 'string', 'in:'.implode(',', array_merge(array_keys(UserAuditTrailService::types()), ['all']))],
        ]);

        $entries = collect();

        if (! empty($validated['type']) && ! empty($validated['id'])) {
            $entries = $auditLogService->historyFor($validated['type'], $validated['id']);
        } elseif (! empty($validated['user_query']) && ! empty($validated['user_type'])) {
            $foundUser = User::findByEmailOrId($validated['user_query']);

            if ($foundUser) {
                $entries = $validated['user_type'] === 'all'
                    ? $userAuditTrailService->historyForAllTypes($foundUser)
                    : $userAuditTrailService->historyForType($foundUser, $validated['user_type']);
            }
        }

        $filename = 'audit-log-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($entries) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM, hogy Excelben is helyesen jelenjenek meg az
            // ékezetes karakterek megnyitáskor. Az escape: '' az RFC 4180
            // szerinti idézést adja (PHP 8.4 óta kötelező megadni).
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                __('admin.audit_logs.date'),
                __('admin.audit_logs.type'),
                __('admin.audit_logs.record_id'),
                __('admin.audit_logs.event'),
                __('admin.audit_logs.user_id'),
                __('admin.audit_logs.impersonator_id'),
                __('admin.audit_logs.ip'),
                __('admin.audit_logs.user_agent'),
                __('admin.audit_logs.source'),
                __('admin.audit_logs.trace_id'),
                __('admin.audit_logs.old_values'),
                __('admin.audit_logs.new_values'),
            ], escape: '');

            foreach ($entries as $entry) {
                fputcsv($handle, array_map(self::csvCell(...), [
                    Carbon::parse($entry->created_at)->format('Y.m.d. H:i:s.v'),
                    self::auditableTypes()[$entry->auditable_type] ?? $entry->auditable_type,
                    $entry->auditable_id,
                    $entry->event,
                    $entry->user_id,
                    $entry->impersonator_id,
                    $entry->ip_address,
                    $entry->user_agent,
                    $entry->source,
                    $entry->trace_id,
                    json_encode($entry->old_values, JSON_UNESCAPED_UNICODE),
                    json_encode($entry->new_values, JSON_UNESCAPED_UNICODE),
                ]), escape: '');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * CSV-injekció elleni védelem: az "=", "+", "-", "@", tabulátor vagy CR
     * karakterrel kezdődő cellát az Excel (és a LibreOffice) képletként
     * értelmezné. Ezt a fájlt kifejezetten Excelben nyitják meg (lásd a BOM-ot
     * fent), a user_agent és az auth-események auditable_id-ja (egy beírt
     * email-cím) pedig bárki által szabadon megadható szöveg. Az ilyen cella
     * elé egy aposztróf kerül (OWASP ajánlás), így a táblázatkezelő szövegként
     * jeleníti meg. A null helyett kiírt "-" helyőrzőt ez nem érinti.
     */
    private static function csvCell(string|int|null $value): string
    {
        if ($value === null) {
            return '-';
        }

        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    private function paginate(Collection $items, string $pageName): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage($pageName);

        return new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => $pageName,
                'query' => request()->query(),
            ]
        );
    }
}
