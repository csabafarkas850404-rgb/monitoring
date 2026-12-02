<?php

namespace App\Http\Requests;

use App\Services\LegalComplianceService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A jogi dokumentumok elfogadása a mobil API-n (POST /api/v1/legal/accept) - a
 * webes AcceptDocumentRequest szabályai logikai mezőkkel (a webes checkbox
 * értéke a verzió, itt az app azt a verziót küldi el, amit a pending végpontból
 * kapott: a verzió-egyezést a 'version' mezők ellenőrzik).
 *
 * - terms (boolean, kötelező és igaz): az ÁSZF explicit elfogadása, ha esedékes és
 *   a mód nem 'implicit'; a terms_version a megjelenített verzió;
 * - marketing_consent (boolean, nem kötelező): önálló GDPR-hozzájárulás.
 *
 * A publishedDocuments / userCompliance / required a validáció során töltődik,
 * a controller ezeket adja tovább a LegalComplianceService-nek.
 */
class ApiAcceptLegalRequest extends FormRequest
{
    /**
     * @var array<string, mixed>
     */
    public array $publishedDocuments = [];

    /**
     * @var array<string, mixed>
     */
    public array $userCompliance = [];

    /**
     * @var array<string, int|false>
     */
    public array $required = [];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        ['published' => $published, 'userCompliance' => $userCompliance, 'required' => $required] = app(LegalComplianceService::class)->getComplianceCheckpointState($this->user());

        $rules = [];
        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        if (in_array($mode, ['checkboxes', 'single_checkbox'], true) && $required['terms']) {
            $rules['terms'] = ['required', 'accepted'];
            $rules['terms_version'] = ['required', 'integer', 'in:'.$required['terms']];
        }

        if ($required['marketing_consent']) {
            $rules['marketing_consent'] = ['nullable', 'boolean'];
            $rules['marketing_consent_version'] = ['required_if_accepted:marketing_consent', 'nullable', 'integer', 'in:'.$required['marketing_consent']];
        }

        $this->publishedDocuments = $published;
        $this->userCompliance = $userCompliance;
        $this->required = $required;

        return $rules;
    }

    public function acceptsTerms(): bool
    {
        return $this->boolean('terms');
    }

    public function acceptsMarketingConsent(): bool
    {
        return $this->boolean('marketing_consent');
    }
}
