<?php

namespace App\Console\Commands;

use App\Enums\AiUsageFeature;
use App\Enums\AppealStatus;
use App\Enums\ErrorStatus;
use App\Enums\EventInvitePlan;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\WithdrawalRequestStatus;
use App\Jobs\RecordHybridAuditLogJob;
use App\Mail\OpsDailyDigest;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use App\Models\Subscription;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Models\WithdrawalRequest;
use App\Services\ClaudeClient;
use App\Services\InvoiceReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Stripe\Subscription as StripeSubscription;
use Throwable;

/**
 * Naponta összegyűjti a legfontosabb üzemeltetési mutatókat (nyitott
 * hibák, elbírálásra váró moderációs jelentések/fellebbezések,
 * számla-egyeztetési eltérések) és elküldi a MAIL_ERROR_ADDRESSES
 * címzettjeinek - ugyanaz a címlista, mint az invoices:reconcile
 * riasztásnál, egy helyen minden üzemeltetési email.
 *
 * Ha az App\Services\ClaudeClient konfigurálva van, a nyers számok mellé
 * egy pár mondatos, prózai összefoglalót is kér (mit érdemes elsőként
 * megnézni) - ha nincs (vagy a hívás hibázik), a digest a nyers
 * számokkal is hasznos, csak az AI-rész marad ki, lásd
 * emails.ops-daily-digest.
 */
class SendOpsDigestCommand extends Command
{
    protected $signature = 'ops:daily-digest';

    protected $description = 'Napi üzemeltetési összefoglaló elküldése (hibák, moderáció, egyeztetés), opcionálisan AI-összefoglalóval.';

    public function handle(InvoiceReconciliationService $reconciliationService, ClaudeClient $claude): int
    {
        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->comment('MAIL_ERROR_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        $reconcileResult = $reconciliationService->reconcile();

        $stats = [
            'open_errors' => ReportedError::where('status', ErrorStatus::Open)->count(),
            'open_job_errors' => LoggedEvent::openJobErrors()->count(),
            'pending_reports' => UserReport::whereIn('status', [ReportStatus::Pending->value, ReportStatus::Reviewed->value])->count(),
            'pending_appeals' => UserReportAppeal::where('status', AppealStatus::Pending->value)->count(),
            // A jogszabály szerint 14 napon belül vissza kell téríteni - az
            // automatikus visszatérítésből kimaradt (ismételt vásárló, Stripe-
            // hiba, nincs számla) kérelmekről a beküldéskor csak egy levél megy.
            'pending_withdrawals' => WithdrawalRequest::where('status', WithdrawalRequestStatus::Pending)->count(),
            'oldest_pending_withdrawal_days' => $this->oldestPendingWithdrawalDays(),
            'subscriptions_with_unknown_price' => $this->activeSubscriptionsWithUnknownPrice(),
            'reconciliation_issues' => $reconciliationService->issueCount($reconcileResult),
            'audit_s3_buffer_length' => $this->auditS3BufferLength(),
        ];

        Mail::to($recipients)->send(new OpsDailyDigest($stats, $this->summarize($claude, $stats)));

        $this->info('Napi digest elküldve: '.implode(', ', $recipients));

        return self::SUCCESS;
    }

    /**
     * Az audit S3-puffer (Redis lista) aktuális hossza: ha az audit-logs:flush-s3 tartósan hibázik,
     * ez nő. A parancs a primary régióban fut, ezért a primary régió helyi Redisének puffere látszik.
     */
    private function auditS3BufferLength(): int
    {
        try {
            return (int) Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY);
        } catch (Throwable) {
            return -1;
        }
    }

    /**
     * Hány napja vár a legrégebbi függő elállási kérelem (null, ha nincs ilyen).
     */
    private function oldestPendingWithdrawalDays(): ?int
    {
        $oldest = WithdrawalRequest::where('status', WithdrawalRequestStatus::Pending)->min('requested_at');

        return $oldest === null ? null : (int) Carbon::parse($oldest)->diffInDays(now());
    }

    /**
     * Aktív előfizetések, amelyek price ID-ját egyik csomag sem ismeri fel
     * (sem aktuálisként, sem a config/services.php 'legacy_plans' listájában).
     * Az ilyen előfizető fizet, de a csomagja Free (TieredPlan::forUser()) -
     * jellemzően egy .env-ben lecserélt price ID után, ha a régi nem került
     * a legacy listára.
     */
    private function activeSubscriptionsWithUnknownPrice(): int
    {
        return collect([SubscriptionPlan::class, EventInvitePlan::class])->sum(
            fn (string $planLadder): int => Subscription::query()
                ->where('type', $planLadder::subscriptionType())
                ->whereIn('stripe_status', [StripeSubscription::STATUS_ACTIVE, StripeSubscription::STATUS_TRIALING, StripeSubscription::STATUS_PAST_DUE])
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('stripe_price')->orWhereNotIn('stripe_price', $planLadder::knownStripePriceIds()))
                ->count()
        );
    }

    private function summarize(ClaudeClient $claude, array $stats): ?string
    {
        if (! $claude->isConfigured()) {
            return null;
        }

        $system = <<<'SYSTEM'
            Egy társkereső app üzemeltetőinek írsz egy rövid (2-3 mondatos),
            magyar nyelvű napi összefoglalót a mutatók alapján. Ha minden
            szám 0 vagy alacsony, egyszerűen nyugtázd, hogy nincs teendő -
            ne generálj mesterséges aggodalmat. Ha valamelyik szám magas
            vagy szokatlan, emeld ki, mire érdemes először ránézni. Csak a
            szöveget add vissza, felsorolás/cím nélkül.
            SYSTEM;

        $prompt = sprintf(
            "Nyitott hibák: %d\nNyitott queue/parancs hibák: %d\nElbírálásra váró moderációs jelentés: %d\nElbírálásra váró fellebbezés: %d\nSzámla-egyeztetési eltérés: %d\nFüggő elállási kérelem (14 napos törvényi határidő): %d, a legrégebbi %s napja vár\nIsmeretlen price ID-n futó aktív előfizetés (fizet, de Free csomagot kap): %d\nAudit S3-puffer hossza (Redis, a flush után is ennyi vár): %d",
            $stats['open_errors'],
            $stats['open_job_errors'],
            $stats['pending_reports'],
            $stats['pending_appeals'],
            $stats['reconciliation_issues'],
            $stats['pending_withdrawals'],
            $stats['oldest_pending_withdrawal_days'] ?? '-',
            $stats['subscriptions_with_unknown_price'],
            $stats['audit_s3_buffer_length'],
        );

        try {
            $summary = trim($claude->complete($system, $prompt, 300, AiUsageFeature::OpsDigest));

            return $summary !== '' ? $summary : null;
        } catch (Throwable $e) {
            Log::warning('Napi digest AI-összefoglaló sikertelen', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
