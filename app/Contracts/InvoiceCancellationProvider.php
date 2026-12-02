<?php

namespace App\Contracts;

use App\DTOs\ProviderInvoiceResult;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;

/**
 * Capability interface - csak azok a providerek implementálják, amelyek
 * ténylegesen tudnak számlát sztornózni (credit note-ot generálni).
 */
interface InvoiceCancellationProvider
{
    /**
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function cancelInvoice(string $providerInvoiceId, ?string $reason = null): ProviderInvoiceResult;
}
