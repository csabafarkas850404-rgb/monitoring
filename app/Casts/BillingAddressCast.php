<?php

namespace App\Casts;

use App\DTOs\BillingAddressData;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A BillingAccount::$billing_address JSON oszlopát a BillingAddressData
 * value objectre (le)képezi, hogy a domain végig erősen típusos maradjon,
 * külön "billing_addresses" tábla nélkül.
 *
 * @implements CastsAttributes<BillingAddressData|null, BillingAddressData|null>
 */
class BillingAddressCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?BillingAddressData
    {
        if ($value === null) {
            return null;
        }

        return BillingAddressData::fromArray(json_decode($value, true));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof BillingAddressData) {
            $value = $value->toArray();
        }

        return json_encode($value);
    }
}
