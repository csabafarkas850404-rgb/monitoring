<?php

namespace App\Http\Requests;

use App\Models\LegalDocument;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A verziószám nagyobb kell legyen a típus (ÁSZF-nél a régió) legutóbb
     * publikált verziójánál: a "legfrissebb" dokumentum a legnagyobb
     * verziószámú publikált (lásd LegalDocument::scopeLatestPublished()), így
     * egy kisebb számmal felvitt tervezet publikálva sem lépne érvénybe.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'version' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $type = (string) $this->route('type');
                $latest = LegalDocument::latestPublishedVersion($type, $type === 'terms' ? (int) $this->input('legal_region_id') : null);

                if ($latest !== null && (int) $value <= $latest) {
                    $fail(__('legal-compliance.admin.version_not_newer', ['latest' => $latest]));
                }
            }],
            'countries' => 'required|array',
        ];

        if ($this->route('type') === 'terms') {
            $rules['legal_region_id'] = 'required|exists:legal_regions,id';
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('legal_region_id') && is_string($this->legal_region_id)) {
            // Megkeressük az utolsó perjelet, és a mögötte lévő számot vágjuk ki
            if (preg_match('/\/(\d+)$/', $this->legal_region_id, $matches)) {
                $this->merge([
                    'legal_region_id' => (int) $matches[1],
                ]);
            }
        }
    }
}
