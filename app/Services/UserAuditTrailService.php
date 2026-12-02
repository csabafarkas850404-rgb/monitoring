<?php

namespace App\Services;

use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserMatch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalAcceptance;
use App\Models\Profile;
use App\Models\Refund;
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
use Illuminate\Support\Collection;

/**
 * Egy adott userhez köthető audit-előzmény (DynamoDB audit_logs, lásd
 * AuditLogService) feloldása és összefésülése - eredetileg az admin
 * "Felhasználóra keresés" fülhöz készült (AdminAuditLogController), de a
 * GDPR export (AccountExportService::export()) és a fiók törléskori PII-
 * redakció (RedactUserAuditTrailJob, lásd AccountDeletionService) is
 * ugyanerre a "mely (típus, ID) párok tartoznak ehhez a userhez" logikára
 * épül - innen egy helyről mindhárom hívó ugyanazt az eredményt kapja.
 */
class UserAuditTrailService
{
    /**
     * A nem modellhez kötött auth-események (sikertelen belépés ismeretlen
     * userre, zárolás, SMS-kód) auditable_type-ja - az auditable_id az email
     * cím vagy "phone:{users.phone_hash}" (lásd LogLoginLockout,
     * PhoneCodeService).
     */
    public const string AUTH_EVENT_TYPE = 'AuthEvent';

    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Az AdminAuditLogController::auditableTypes()-nak csak az a részhalmaza,
     * ami egyértelműen visszavezethető egy konkrét userre (lásd
     * resolveIds()) - a LegalDocument/LegalRegion/LegalCountry szándékosan
     * kimaradt, mert azok megosztott, nem user-specifikus rekordok, "ehhez a
     * userhez tartozó jogi dokumentum" fogalmilag nem értelmezhető.
     *
     * @return array<string, string> osztálynév (vagy "AuthEvent") => felirat
     */
    public static function types(): array
    {
        return [
            User::class => __('account-export.audit_types.user'),
            Profile::class => __('account-export.audit_types.profile'),
            BillingAccount::class => __('account-export.audit_types.billing_account'),
            Invoice::class => __('account-export.audit_types.invoices'),
            InvoiceItem::class => __('account-export.audit_types.invoice_items'),
            LegalAcceptance::class => __('account-export.audit_types.legal_acceptances'),
            SocialAccount::class => __('account-export.audit_types.social_accounts'),
            UserBlock::class => __('account-export.audit_types.blocks'),
            UserReport::class => __('account-export.audit_types.reports'),
            UserReportAppeal::class => __('account-export.audit_types.appeals'),
            DynamoPaymentRecord::class => __('account-export.audit_types.payment_events'),
            Subscription::class => __('account-export.audit_types.subscriptions'),
            Refund::class => __('account-export.audit_types.refunds'),
            UserRegion::class => __('account-export.audit_types.region'),
            DynamoUserMatch::class => __('account-export.audit_types.matches'),
            SupportTicket::class => __('account-export.audit_types.support_tickets'),
            SupportTicketReply::class => __('account-export.audit_types.support_ticket_replies'),
            WithdrawalRequest::class => __('account-export.audit_types.withdrawal_requests'),
            self::AUTH_EVENT_TYPE => __('account-export.audit_types.auth_events'),
        ];
    }

    /**
     * A DynamoAuditLog partíciója pontosan EGY (type, id) párra szól (lásd
     * AuditLogService docblockja) - egy userhez több rekord is tartozhat egy
     * adott típusból (pl. több számla), ezért végig kell menni mindegyiken,
     * és a találatokat created_at szerint csökkenő sorrendbe összefésülni.
     */
    public function historyForType(User $user, string $type): Collection
    {
        $entries = collect();

        foreach ($this->resolveIds($user, $type) as $id) {
            $entries = $entries->concat($this->auditLogService->historyFor($type, $id));
        }

        return $entries->sortByDesc('created_at')->values();
    }

    /**
     * Minden TYPES-beli típuson végigmegy, és egy közös, created_at szerint
     * csökkenő listába fésüli a találatokat (admin "Összes" opció / GDPR
     * export audit blokkja).
     */
    public function historyForAllTypes(User $user): Collection
    {
        $entries = collect();

        foreach (array_keys(self::types()) as $type) {
            $entries = $entries->concat($this->historyForType($user, $type));
        }

        return $entries->sortByDesc('created_at')->values();
    }

    /**
     * Minden TYPES-beli típushoz feloldja, mely (típus, ID) párak tartoznak
     * a userhez - a RedactUserAuditTrailJob ezt hívja, MIELŐTT
     * AccountDeletionService bármit módosítana/törölne (pl. a
     * SocialAccount sorokat), mert utána egyes relációk (pl. a törölt
     * social fiókok) már nem lennének feloldhatók.
     *
     * @return array<class-string, array<int, int|string>>
     */
    public function resolveAllIds(User $user): array
    {
        $result = [];

        foreach (array_keys(self::types()) as $type) {
            $result[$type] = $this->resolveIds($user, $type);
        }

        return $result;
    }

    /**
     * @return array<int, int|string>
     */
    public function resolveIds(User $user, string $type): array
    {
        if ($type === User::class) {
            return [$user->id];
        }

        if ($type === Profile::class) {
            return collect([$user->profile?->getKey()])->filter()->all();
        }

        if ($type === SocialAccount::class) {
            // Az adatexport a relációt már betöltötte (AccountExportService) - nem kérdezzük újra.
            return $user->relationLoaded('socialAccounts')
                ? $user->socialAccounts->pluck('id')->all()
                : $user->socialAccounts()->pluck('id')->all();
        }

        if ($type === UserBlock::class) {
            return UserBlock::where('blocker_id', $user->id)->orWhere('blocked_id', $user->id)
                ->get(['blocker_id', 'blocked_id'])
                ->map(fn (UserBlock $block) => UserBlock::auditId($block->blocker_id, $block->blocked_id))
                ->all();
        }

        if ($type === UserReport::class) {
            return UserReport::where('reporter_id', $user->id)->orWhere('reported_user_id', $user->id)->pluck('id')->all();
        }

        if ($type === LegalAcceptance::class) {
            return LegalAcceptance::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === UserReportAppeal::class) {
            return UserReportAppeal::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === Subscription::class) {
            return Subscription::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === Refund::class) {
            return Refund::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === UserRegion::class) {
            return UserRegion::where('user_id', $user->id)->pluck('user_id')->all();
        }

        if ($type === SupportTicket::class) {
            return SupportTicket::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === WithdrawalRequest::class) {
            return WithdrawalRequest::where('user_id', $user->id)->pluck('id')->all();
        }

        if ($type === SupportTicketReply::class) {
            return SupportTicketReply::whereIn('support_ticket_id', SupportTicket::where('user_id', $user->id)->select('id'))->pluck('id')->all();
        }

        if ($type === self::AUTH_EVENT_TYPE) {
            // Az email cím (normalizálva, mint a LogLoginLockout-ban) és a
            // telefonszám hash-e - ezeknél maga a kulcs személyes adat, ezért
            // a fiók törlésekor a bejegyzések törlődnek (RedactUserAuditTrailJob).
            return array_values(array_filter([
                mb_strtolower(trim($user->email)),
                $user->phone_hash === null ? null : PhoneCodeService::AUDIT_ID_PREFIX.$user->phone_hash,
            ]));
        }

        if ($type === DynamoUserMatch::class || $type === DynamoPaymentRecord::class) {
            // A DynamoPaymentRecord és a DynamoUserMatch elsődleges kulcsa
            // maga a user_id (lásd a modellek docblockját - "hash key:
            // user_id"), a HasQueuedAudits ezért ezt írja auditable_id-ként
            // is, tehát ugyanaz az egy partíció tartalmazza a user ÖSSZES
            // fizetési eseményét, illetve saját match-sorát.
            return [$user->id];
        }

        // BillingAccount / Invoice / InvoiceItem: a user -> billing_account
        // -> invoices -> invoice_items láncon keresztül érhetők el (lásd
        // User::billingAccount() - a billing_accounts.user_id unique, tehát
        // 1:1 - / BillingAccount::invoices() / Invoice::items()).
        $billingAccountIds = collect([$user->billingAccount?->id])->filter();

        if ($type === BillingAccount::class || $billingAccountIds->isEmpty()) {
            return $billingAccountIds->all();
        }

        // Az InvoiceItem subqueryvel (nem az Invoice id-k előzetes pluck()-
        // jával): a resolveAllIds() mindkét típust kéri, így az invoices
        // lekérdezés nem fut le kétszer.
        $invoiceIds = Invoice::whereIn('billing_account_id', $billingAccountIds)->select('id');

        if ($type === Invoice::class) {
            return $invoiceIds->pluck('id')->all();
        }

        if ($type === InvoiceItem::class) {
            return InvoiceItem::whereIn('invoice_id', $invoiceIds)->pluck('id')->all();
        }

        return [];
    }
}
