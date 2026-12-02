<?php

namespace App\DTOs;

/**
 * Provider-független számlázási ügyfél-adat (a domain "BillingAccount"
 * modelljéből épül fel az InvoiceService-ben - lásd App\Models\BillingAccount).
 */
final class BillingCustomerData
{
    /**
     * @param  string[]  $emails
     */
    public function __construct(
        public readonly string $name,
        public readonly BillingAddressData $address,
        public readonly array $emails = [],
        public readonly ?string $taxNumber = null,
        /**
         * Ha a providernél már létezik ismert ügyfél-referencia ehhez a
         * BillingAccounthoz (pl. Billingo partner_id egy korábbi hívásból),
         * ez itt átadható - a provider szabadon eldöntheti, hogy
         * felhasználja-e (elkerülve a duplikált ügyfél-létrehozást), vagy
         * figyelmen kívül hagyja. A domain nem ismeri, mit jelent ez a
         * konkrét providernél, csak egy opak string-referenciát ad tovább.
         */
        public readonly ?string $knownProviderCustomerRef = null,
    ) {}

    public function withKnownProviderCustomerRef(string $knownProviderCustomerRef): self
    {
        return new self($this->name, $this->address, $this->emails, $this->taxNumber, $knownProviderCustomerRef);
    }
}
