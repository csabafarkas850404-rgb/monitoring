<?php

namespace App\Contracts;

use App\DTOs\CreateInvoiceData;
use App\DTOs\ProviderInvoiceResult;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;

/**
 * Minden invoice providernek ezt kell implementálnia - ez a minimális,
 * univerzálisan elvárható képesség (számla létrehozása és lekérdezése).
 * Minden más (sztornó, PDF, e-mail küldés) külön capability interface,
 * lásd InvoiceCancellationProvider / InvoicePdfProvider / InvoiceSendingProvider.
 */
interface InvoiceProvider
{
    /**
     * @throws InvoiceProviderException
     */
    public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult;

    /**
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult;
}
