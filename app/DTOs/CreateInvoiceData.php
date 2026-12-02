<?php

namespace App\DTOs;

use App\Enums\InvoicePaymentMethod;
use DateTimeImmutable;

/**
 * Minden adat, ami egy számla providernél történő létrehozásához kell -
 * teljesen provider-független. A BillingoInvoiceProvider (vagy egy jövőbeli
 * SzamlazzInvoiceProvider) ebből építi fel a saját API kérését.
 */
final class CreateInvoiceData
{
    /**
     * @param  InvoiceItemData[]  $items
     */
    public function __construct(
        /**
         * Egyedi, üzleti eseményhez kötött kulcs (pl. "stripe_invoice:in_123"
         * vagy "stripe_checkout_session:cs_123") - a providernek NEM adjuk
         * át, kizárólag a saját idempotencia-védelmünkhöz kell
         * (InvoiceService / invoices.idempotency_key).
         */
        public readonly string $idempotencyKey,
        public readonly BillingCustomerData $customer,
        public readonly array $items,
        public readonly string $currency,
        public readonly InvoicePaymentMethod $paymentMethod,
        public readonly DateTimeImmutable $fulfillmentDate,
        public readonly DateTimeImmutable $dueDate,
        public readonly ?string $comment = null,
        public readonly ?string $language = null,
        /**
         * A számla egy már beszedett fizetésről készül (pl. Stripe kártyás
         * fizetés): a provider kifizetettként állítja ki, nem "fizetendő"
         * állapotban, fizetési határidővel.
         */
        public readonly bool $paid = false,
    ) {}

    public function withCustomer(BillingCustomerData $customer): self
    {
        return new self(
            $this->idempotencyKey,
            $customer,
            $this->items,
            $this->currency,
            $this->paymentMethod,
            $this->fulfillmentDate,
            $this->dueDate,
            $this->comment,
            $this->language,
            $this->paid,
        );
    }
}
