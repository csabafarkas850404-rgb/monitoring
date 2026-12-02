<?php

namespace App\Contracts;

use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;

/**
 * Capability interface - csak azok a providerek implementálják, amelyek
 * ténylegesen tudnak RÉSZLEGES helyesbítő (módosító) számlát kiállítani az
 * eredeti dokumentum mellett, anélkül, hogy azt teljesen sztornóznák - lásd
 * InvoiceCancellationProvider a teljes sztornóhoz.
 */
interface InvoicePartialCreditNoteProvider
{
    /**
     * @param  InvoiceItemData[]  $items  a helyesbítés tétel(ei) - egy csökkentést
     *                                    negatív unitPrice-ú tétellel kell jelezni
     * @param  string|null  $reference  a hívó hivatkozási kulcsa (lásd InvoiceRecoveryProvider)
     *
     * @throws InvoiceNotFoundException
     * @throws InvoiceProviderException
     */
    public function createPartialCreditNote(string $providerInvoiceId, array $items, ?string $reference = null): ProviderInvoiceResult;
}
