<?php

namespace App\Contracts;

use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;

/**
 * Capability interface - számla e-mailes kiküldése a providernél.
 */
interface InvoiceSendingProvider
{
    /**
     * @param  string[]  $recipientEmails  üres tömb esetén a provider a partner alapértelmezett e-mail címét használja
     *
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void;
}
