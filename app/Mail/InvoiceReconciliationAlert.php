<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

/**
 * Napi egyeztetési riasztás (lásd App\Console\Commands\ReconcileInvoicesCommand /
 * App\Services\InvoiceReconciliationService) - üzemeltetési email, nem egy
 * konkrét User-nek szól, ezért sima Mailable (nem Notification, aminek
 * mindig egy notifiable modell kellene).
 */
class InvoiceReconciliationAlert extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{failed_invoices: Collection, stuck_pending: Collection, unarchived: Collection, unsent: Collection, failed_cancellations: Collection, undocumented_refunds: Collection, amount_mismatches: Collection, location_evidence_mismatches: Collection, orphaned_payments: array}  $reconcileResult
     */
    public function __construct(public readonly array $reconcileResult) {}

    public function build(): self
    {
        return $this
            ->subject(__('mail-notifications.invoice_reconciliation_alert.subject', ['app' => config('app.name')]))
            ->markdown('emails.invoice-reconciliation-alert', ['result' => $this->reconcileResult]);
    }
}
