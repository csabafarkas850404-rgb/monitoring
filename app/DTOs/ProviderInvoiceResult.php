<?php

namespace App\DTOs;

/**
 * Egy invoice provider válasza egy létrehozás/lekérdezés/sztornó hívásra -
 * provider-független alakban.
 */
final class ProviderInvoiceResult
{
    public function __construct(
        /** A provider oldali (külső) azonosító - NEM a saját Invoice::$id. */
        public readonly string $providerInvoiceId,
        /** Emberi olvasásra szánt, provider által kiosztott számlaszám, ha van. */
        public readonly ?string $invoiceNumber,
        /** A provider saját (nyers) állapot-string-je - naplózásra/megjelenítésre, nem a domain Invoice::$status. */
        public readonly string $providerStatus,
        public readonly ?string $publicUrl = null,
        /** Ismert ügyfél-referencia a providernél (pl. Billingo partner_id) - lásd BillingCustomerData::$knownProviderCustomerRef. */
        public readonly ?string $providerCustomerRef = null,
        /**
         * A kiállított dokumentum bruttó végösszege a providernél, a
         * legkisebb pénznemegységben (pl. fillér, cent) - null, ha a provider
         * nem adja vissza. Lásd InvoiceReconciliationService::amountMismatches().
         */
        public readonly ?int $grossTotal = null,
    ) {}
}
