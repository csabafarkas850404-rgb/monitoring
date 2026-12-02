<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A még el nem fogadott jogi dokumentumok a teljes szöveggel (lásd
 * App\Services\LegalComplianceService::pendingDocumentsFor()). Üres 'documents'
 * esetén nincs teendő. A 'consent' mező dönti el az elfogadás módját:
 * required (explicit), implicit, informational (csak tudomásulvétel), optional.
 *
 * @property array{mode: string, region: ?string, documents: list<array<string, mixed>>} $resource
 */
class LegalPendingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'acceptance_mode' => $this->resource['mode'],
            'region' => $this->resource['region'],
            'documents' => $this->resource['documents'],
        ];
    }
}
