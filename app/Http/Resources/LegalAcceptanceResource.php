<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Egy sor a jogi elfogadási előzményből. A 'type' lehet marketing_consent_withdrawal
 * is (a hozzájárulás visszavonása). A 'url' a dokumentum megnyitható szövege,
 * null, ha nincs publikált szöveg-link.
 *
 * @property array{acceptance: object, url: ?string} $resource
 */
class LegalAcceptanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $acceptance = $this->resource['acceptance'];

        return [
            'type' => $acceptance->type,
            'version' => (int) $acceptance->version,
            'country_code' => $acceptance->country_code,
            'region_code' => $acceptance->region_code ?? null,
            'locale' => $acceptance->locale,
            'accepted_at' => Carbon::parse($acceptance->created_at)->toIso8601String(),
            'url' => $this->resource['url'],
        ];
    }
}
