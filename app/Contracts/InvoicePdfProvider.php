<?php

namespace App\Contracts;

use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;

/**
 * Capability interface - számla PDF letöltése / publikus link lekérdezése.
 */
interface InvoicePdfProvider
{
    /**
     * @return string a PDF nyers bájttartalma
     *
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function downloadPdf(string $providerInvoiceId): string;

    /**
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function getPublicUrl(string $providerInvoiceId): ?string;
}
