<?php

namespace Tests\Feature;

use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CancelSubscriptionJob;
use App\Jobs\CreateInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Jobs\DocumentExternalRefundsJob;
use App\Jobs\SendInvoiceJob;
use App\Jobs\TranslateSupportTicketJob;
use App\Jobs\TriageUserReportJob;
use App\Models\SupportTicket;
use App\Models\UserReport;
use App\Support\Queues;
use Closure;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A külső, lassú API-t hívó jobok (Billingo, Claude) a saját "external"
 * queue-jukra kerülnek, amit élesben külön worker-konténer dolgoz fel - így
 * egy elhúzódó számla- vagy AI-hívás nem tartja fel a leveleket, a
 * push-értesítéseket és az audit-naplót (lásd App\Support\Queues).
 */
class QueueRoutingTest extends TestCase
{
    /**
     * @return array<string, array{class-string, Closure(): void}>
     */
    public static function externalJobs(): array
    {
        return [
            'invoice creation' => [CreateInvoiceJob::class, fn () => CreateInvoiceJob::dispatch(1, 'mysql')],
            'partial credit note' => [CreatePartialCreditNoteJob::class, fn () => CreatePartialCreditNoteJob::dispatch(1, 'mysql')],
            'invoice cancellation' => [CancelInvoiceJob::class, fn () => CancelInvoiceJob::dispatch(1, 'mysql')],
            'subscription cancellation' => [CancelSubscriptionJob::class, fn () => CancelSubscriptionJob::dispatch(1)],
            'external refund documentation' => [DocumentExternalRefundsJob::class, fn () => DocumentExternalRefundsJob::dispatch('ch_1', 'pi_1')],
            'invoice sending' => [SendInvoiceJob::class, fn () => SendInvoiceJob::dispatch(1, 'mysql')],
            'invoice pdf archiving' => [ArchiveInvoicePdfJob::class, fn () => ArchiveInvoicePdfJob::dispatch(1, 'mysql')],
            'report triage' => [TriageUserReportJob::class, fn () => TriageUserReportJob::dispatch(new UserReport)],
            'ticket translation' => [TranslateSupportTicketJob::class, fn () => TranslateSupportTicketJob::dispatch(new SupportTicket)],
        ];
    }

    /**
     * @param  class-string  $jobClass
     * @param  Closure(): void  $dispatch
     */
    #[DataProvider('externalJobs')]
    public function test_jobs_calling_slow_external_apis_run_on_the_external_queue(string $jobClass, Closure $dispatch): void
    {
        Queue::fake([$jobClass]);

        $dispatch();

        Queue::assertPushedOn(Queues::EXTERNAL, $jobClass);
    }
}
