<?php

namespace App\Providers;

use App\Contracts\InvoiceProvider;
use App\Contracts\VatNumberVerifier;
use App\Services\BillingoInvoiceProvider;
use App\Services\FakeInvoiceProvider;
use App\Services\ViesVatNumberVerifier;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Ez az EGYETLEN hely, ahol eldől, melyik konkrét InvoiceProvider
 * implementáció van bekötve az InvoiceProvider interfészhez - a
 * config('invoicing.provider') értéke alapján (lásd config/invoicing.php).
 *
 * Új provider hozzáadásakor (pl. Számlázz.hu) csak egy újabb match ágat kell
 * ide felvenni - az alkalmazás többi része (domain, application service,
 * jobok, controllerek) semmilyen módosítást nem igényel, mert mindenhol
 * csak az InvoiceProvider interfészt injektáljuk.
 */
class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(VatNumberVerifier::class, ViesVatNumberVerifier::class);

        $this->app->singleton(InvoiceProvider::class, function () {
            return match ($provider = config('invoicing.provider')) {
                'billingo' => new BillingoInvoiceProvider(config('invoicing.billingo')),
                'null' => new FakeInvoiceProvider,
                default => throw new InvalidArgumentException("Ismeretlen invoice provider: \"{$provider}\". Ellenőrizd az INVOICE_PROVIDER env változót / config/invoicing.php-t."),
            };
        });
    }
}
