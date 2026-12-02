<?php

namespace App\DTOs;

/**
 * Provider-független számlázási cím. Egyetlen invoice providernek sem
 * ismert ez az osztály közvetlenül - a konkrét adapter alakítja át a saját
 * API kérésének megfelelő formára.
 */
final class BillingAddressData
{
    public function __construct(
        public readonly string $countryCode,
        public readonly string $postCode,
        public readonly string $city,
        public readonly string $addressLine,
        /**
         * US 2 betűs állam-kód (pl. "ME", "NY", "IL") - kizárólag
         * countryCode === 'US' esetén releváns, máskor null. Nem
         * számlázási/provider-célra kell, hanem a
         * App\Services\RefundPolicyResolver joghatóság-feloldásához
         * (lásd /admin/docs/refund-policy) - a Billingo (vagy más EU-s
         * provider) API-hívás nem használja.
         */
        public readonly ?string $state = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            countryCode: $data['country_code'],
            postCode: $data['post_code'],
            city: $data['city'],
            addressLine: $data['address_line'],
            state: $data['state'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'country_code' => $this->countryCode,
            'post_code' => $this->postCode,
            'city' => $this->city,
            'address_line' => $this->addressLine,
            'state' => $this->state,
        ];
    }
}
