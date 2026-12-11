<?php

namespace Tests\Feature;

use App\Mail\ExpirationReminder;
use App\Mail\InvoiceReconciliationAlert;
use App\Mail\InvoiceSummary;
use App\Mail\OpsDailyDigest;
use Tests\TestCase;

/**
 * Az üzemeltetési levelek tárgyának előtagja a márkanévből (APP_NAME) jön,
 * nem beégetett "[Monitoring]".
 */
class OpsMailSubjectBrandTest extends TestCase
{
    public function test_ops_mail_subjects_use_the_configured_app_name(): void
    {
        config(['app.name' => 'Acme']);

        $subjects = [
            (new OpsDailyDigest([], null))->build()->subject,
            (new InvoiceReconciliationAlert([]))->build()->subject,
            (new ExpirationReminder([]))->build()->subject,
            (new InvoiceSummary(['frequency_label' => 'Napi', 'period_label' => 'ma']))->build()->subject,
        ];

        foreach ($subjects as $subject) {
            $this->assertStringStartsWith('[Acme] ', $subject);
        }
    }
}
