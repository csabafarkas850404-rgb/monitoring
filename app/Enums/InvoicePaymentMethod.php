<?php

namespace App\Enums;

/**
 * Provider-független fizetési mód. A konkrét provider adapter (pl.
 * BillingoInvoiceProvider) felelőssége ezt a saját, provider-specifikus
 * enumjára/string értékére leképezni - a domain sosem lát pl. Billingo
 * "online_bankcard" stringet.
 */
enum InvoicePaymentMethod: string
{
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Other = 'other';
}
