<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Napi üzemeltetési összefoglaló (lásd App\Console\Commands\
 * SendOpsDigestCommand) - üzemeltetési email, nem egy konkrét User-nek
 * szól, ezért sima Mailable, ugyanaz a minta, mint InvoiceReconciliationAlert.
 */
class OpsDailyDigest extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{open_errors: int, open_job_errors: int, pending_reports: int, pending_appeals: int, pending_withdrawals: int, oldest_pending_withdrawal_days: int|null, subscriptions_with_unknown_price: int, reconciliation_issues: int, audit_s3_buffer_length: int}  $stats
     * @param  string|null  $aiSummary  null, ha az ANTHROPIC_API_KEY nincs beállítva, vagy a hívás hibázott -
     *                                  ilyenkor a sablon csak a nyers számokat mutatja.
     */
    public function __construct(public readonly array $stats, public readonly ?string $aiSummary) {}

    public function build(): self
    {
        return $this
            ->subject(__('mail-notifications.ops_daily_digest.subject', ['app' => config('app.name')]))
            ->markdown('emails.ops-daily-digest', ['stats' => $this->stats, 'aiSummary' => $this->aiSummary]);
    }
}
