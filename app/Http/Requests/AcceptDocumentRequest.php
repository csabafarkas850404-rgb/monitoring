<?php

namespace App\Http\Requests;

use App\Services\LegalComplianceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class AcceptDocumentRequest extends FormRequest
{
    public array $publishedDocuments = [];

    public array $userCompliance = [];

    /**
     * Melyik dokumentumtípus esedékes ehhez a userhez (lásd
     * isLegalDocumentNeedAcceptance()) - a checkpoint.blade.php ez alapján
     * dönti el, mely blokkokat jelenítse meg, az accept() controller pedig
     * (single_checkbox/implicit módban, ahol nincs dokumentumonkénti saját
     * checkbox) ez alapján dönti el, mit tekintsen elfogadottnak.
     */
    public array $required = [];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return string[]
     */
    public function rules(): array
    {
        $user = Auth::user();
        ['published' => $published, 'userCompliance' => $userCompliance, 'required' => $required] = $this->legalCompliance()->getComplianceCheckpointState($user);

        $rules = [];
        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        // A privacy_policy-hoz nincs mező és szabály: az nem elfogadandó
        // dokumentum, csak tájékoztatás (a checkpoint.blade.php szöveges
        // tudnivalóban linkeli, a beküldés naplózza a megjelenített verziót,
        // lásd PublicComplianceController::accept()). Az ÁSZF-hez
        // 'checkboxes' és 'single_checkbox' módban egyaránt egyetlen
        // checkbox tartozik; 'implicit' módban a form beküldése maga az
        // elfogadás.
        if (in_array($mode, ['checkboxes', 'single_checkbox'], true) && $required['terms']) {
            $rules['terms'] = 'required|in:'.$required['terms'];
        }

        // A marketing_consent GDPR-értelemben vett önálló "consent" - ez
        // SOSEM kötelező és minden módban külön, alapból ki nem pipált
        // checkbox marad (lásd config('legal-compliance.acceptance_mode')
        // docblockja). Ha be van pipálva, csak a értékét (verzióját)
        // validáljuk manipuláció ellen - üresen hagyva simán elfogadható.
        if ($required['marketing_consent']) {
            $rules['marketing_consent'] = 'nullable|in:'.$required['marketing_consent'];
        }

        $this->publishedDocuments = $published;
        $this->userCompliance = $userCompliance;
        $this->required = $required;

        return $rules;
    }

    private function legalCompliance(): LegalComplianceService
    {
        return app(LegalComplianceService::class);
    }
}
