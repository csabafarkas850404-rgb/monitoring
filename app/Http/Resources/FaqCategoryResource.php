<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy GYIK-kategória a tételeivel (App\Services\FaqContentService::
 * getLocalized() egy eleme), a kérés nyelvén. A 'key' ugyanaz, amit a jegy
 * beküldése category_key-ként vár; a 'guest_reportable' a vendég-jegyre utal
 * (az API-n a jegy beküldéséhez belépés kell).
 *
 * @property array{key: string, title: ?string, guest_reportable: bool, items: list<array{question: ?string, answer: ?string}>} $resource
 */
class FaqCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'title' => $this->resource['title'],
            'guest_reportable' => $this->resource['guest_reportable'],
            'items' => $this->resource['items'],
        ];
    }
}
