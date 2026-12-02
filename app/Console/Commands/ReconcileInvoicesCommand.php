<?php

namespace App\Console\Commands;

use App\Mail\InvoiceReconciliationAlert;
use App\Services\InvoiceReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Naponta egyezteti a Stripe-nál sikeresen lezajlott fizetéseket a helyi
 * számla-állapottal - lásd App\Services\InvoiceReconciliationService
 * docblockja a "miért kell ez" indoklásért (a StripeWebhookController
 * minden saját hibáját elnyeli, hogy ne generáljon Stripe-retry-t, ez viszont
 * azt jelenti, hogy egy sikeres fizetéshez tartozó számla kiállítása
 * csendben, véglegesen elmaradhat).
 *
 * Talált eltérés esetén ELŐSZÖR automatikusan megpróbálja javítani (lásd
 * InvoiceReconciliationService::autoFix()), és csak azt jelzi emailben
 * (config('mail.error_addresses'), MAIL_ERROR_ADDRESSES env) az adminnak,
 * ami az automatikus javítás UTÁN is fennáll - a cél, hogy az admin csak
 * azzal találkozzon, ami tényleg emberi beavatkozást igényel.
 */
class ReconcileInvoicesCommand extends Command
{
    protected $signature = 'invoices:reconcile';

    protected $description = 'Egyezteti a sikeres Stripe-fizetéseket a helyi számla-állapottal, megpróbálja automatikusan javítani, és a fennmaradó eltérésekre riaszt.';

    public function handle(InvoiceReconciliationService $reconciliationService): int
    {
        // A Stripe-oldali ellenőrzés lassú (a Stripe-ot olvassa), ezért egyszer
        // fut le - a további reconcile() hívások a cache-elt eredményt olvassák.
        $reconciliationService->refreshStripeChecks();

        $result = $reconciliationService->reconcile();

        if (! $reconciliationService->hasIssues($result)) {
            $this->info('Nincs eltérés.');

            return self::SUCCESS;
        }

        $fixed = $reconciliationService->autoFix($result);
        $this->reportAutoFix($fixed);

        $result = $this->waitForFixesToSettle($reconciliationService);

        $this->reportRemaining($result);

        if (! $reconciliationService->hasIssues($result)) {
            $this->info('Az összes eltérést sikerült automatikusan javítani - nincs szükség admin-beavatkozásra.');

            return self::SUCCESS;
        }

        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->warn('Automatikus javítás után is van eltérés, de nincs beállítva MAIL_ERROR_ADDRESSES - nem küldtem riasztást, csak ez a kimenet jelzi.');

            return self::SUCCESS;
        }

        Mail::to($recipients)->send(new InvoiceReconciliationAlert($result));
        $this->info('Riasztás elküldve (a még fennálló eltérésekről): '.implode(', ', $recipients));

        return self::SUCCESS;
    }

    /**
     * Az autoFix() csak DISPATCH-eli az újrapróbáló jobokat (aszinkron
     * queue) - itt, korlátozott ideig, adunk nekik esélyt lefutni, mielőtt
     * újra megnézzük, mi maradt. Korán kilép, amint nincs több eltérés.
     * config('invoicing.reconciliation.settle_wait_seconds') = 0 esetén
     * (teszteknél) egyáltalán nem vár.
     */
    private function waitForFixesToSettle(InvoiceReconciliationService $reconciliationService): array
    {
        $maxSeconds = (int) config('invoicing.reconciliation.settle_wait_seconds', 120);
        $interval = max(1, (int) config('invoicing.reconciliation.settle_poll_interval_seconds', 15));

        $result = $reconciliationService->reconcile();
        $elapsed = 0;

        while ($elapsed < $maxSeconds && $reconciliationService->hasIssues($result)) {
            sleep($interval);
            $elapsed += $interval;
            $result = $reconciliationService->reconcile();
        }

        return $result;
    }

    private function reportAutoFix(array $fixed): void
    {
        $total = array_sum($fixed);

        if ($total === 0) {
            return;
        }

        $this->info("Automatikus javítás elindítva {$total} bejegyzéshez, várakozás a feldolgozásra...");

        $this->table(
            ['Ellenőrzés', 'Újrapróbálva'],
            [
                ['Sikertelen számla-kiállítás', $fixed['failed_invoices']],
                ['"Pending" állapotban ragadt', $fixed['stuck_pending']],
                ['Nincs archivált PDF', $fixed['unarchived']],
                ['Nincs kiküldve a vevőnek', $fixed['unsent']],
                ['Sikertelen sztornó', $fixed['failed_cancellations']],
                ['Sikertelen kiküldés', $fixed['failed_sends']],
                ['Sikertelen részleges helyesbítés', $fixed['failed_partial_credit_notes']],
                ['"Pending" állapotban ragadt részleges helyesbítés', $fixed['stuck_pending_partial_credit_notes']],
                ['Helyesbítés nélküli visszatérítés', $fixed['undocumented_refunds']],
            ]
        );
    }

    private function reportRemaining(array $result): void
    {
        $this->table(
            ['Ellenőrzés', 'Még fennálló'],
            [
                ['Véglegesen sikertelen számla-kiállítás', $result['failed_invoices']->count()],
                ['"Pending" állapotban ragadt', $result['stuck_pending']->count()],
                ['Nincs archivált PDF', $result['unarchived']->count()],
                ['Nincs kiküldve a vevőnek', $result['unsent']->count()],
                ['Sikertelen sztornó', $result['failed_cancellations']->count()],
                ['Véglegesen sikertelen kiküldés', $result['failed_sends']->count()],
                ['Véglegesen sikertelen részleges helyesbítés', $result['failed_partial_credit_notes']->count()],
                ['"Pending" állapotban ragadt részleges helyesbítés', $result['stuck_pending_partial_credit_notes']->count()],
                ['Helyesbítés nélküli visszatérítés', $result['undocumented_refunds']->count()],
                ['Utólag meghiúsult visszatérítés', $result['failed_refunds']->count()],
                ['Számla összege eltér a beszedettől', $result['amount_mismatches']->count()],
                ['A vevő helyét nem erősíti meg bizonyíték', $result['location_evidence_mismatches']->count()],
                ['Sikeres fizetés, nincs számla', count($result['orphaned_payments'])],
                ['Stripe-terhelés, nincs hozzá számla', count($result['stripe_unrecorded_charges'])],
                ['Stripe-visszatérítés és helyesbítők eltérnek', count($result['stripe_refund_mismatches'])],
                ['A Stripe-egyeztetés nem futott le', count($result['stripe_check_errors'])],
            ]
        );
    }
}
