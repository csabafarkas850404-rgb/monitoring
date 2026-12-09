<?php

namespace App\Services;

use App\Contracts\VatNumberVerifier;
use App\Enums\VatVerification;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Az EU Bizottság VIES REST szolgáltatása. Hálózati hiba, időtúllépés vagy tagállami szünet esetén
 * Unavailable-t ad (nem Invalid-et), hogy egy átmeneti kiesés ne utasítsa el a valódi adószámot.
 */
class ViesVatNumberVerifier implements VatNumberVerifier
{
    /** A VIES userError értékei, amelyek átmeneti hibát jelentenek (nem az adószámról szólnak). */
    private const array TRANSIENT_ERRORS = ['MS_UNAVAILABLE', 'SERVICE_UNAVAILABLE', 'TIMEOUT', 'MS_MAX_CONCURRENT_REQ', 'GLOBAL_MAX_CONCURRENT_REQ', 'VAT_BLOCKED', 'IP_BLOCKED'];

    public function verify(string $country, string $number): VatVerification
    {
        try {
            $response = Http::timeout((int) config('services.vies.timeout', 8))
                ->acceptJson()
                ->get(rtrim((string) config('services.vies.url'), '/').'/ms/'.rawurlencode($country).'/vat/'.rawurlencode($number));
        } catch (Throwable) {
            return VatVerification::Unavailable;
        }

        if (! $response->successful()) {
            return VatVerification::Unavailable;
        }

        $userError = strtoupper((string) $response->json('userError', ''));

        if (in_array($userError, self::TRANSIENT_ERRORS, true)) {
            return VatVerification::Unavailable;
        }

        return $response->json('isValid') === true ? VatVerification::Valid : VatVerification::Invalid;
    }
}
