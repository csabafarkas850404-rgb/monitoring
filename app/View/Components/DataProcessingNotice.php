<?php

namespace App\View\Components;

use App\Services\LegalComplianceService;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Rövid (első rétegű) adatkezelési tájékoztató a jelszó nélküli belépési/
 * regisztrációs oldalak aljára - arról, mi történik a még NEM regisztrált
 * látogató adataival (GDPR 13. cikk: tájékoztatás az adatgyűjtés
 * pillanatában). A részletek az adatkezelési tájékoztatóban (link).
 *
 * A határidők a tényleges konfigurációból jönnek (session élettartam,
 * kód-érvényesség), így a szöveg nem csúszhat el a működéstől.
 */
class DataProcessingNotice extends Component
{
    /**
     * @param  'sms'|'email_link'|'social'  $method
     * @param  bool  $compact  egyetlen mondatos változat a belépési/regisztrációs
     *                         oldal social gombjai alatt (még azelőtt, hogy a
     *                         user rájuk kattintana és az adatai megérkeznének)
     */
    public function __construct(public string $method, private readonly LegalComplianceService $legalCompliance, public bool $compact = false) {}

    public function render(): View
    {
        $published = $this->legalCompliance->getPublishedDocuments($this->legalCompliance->getRequestCountry());

        return view('components.data-processing-notice', [
            'privacyPolicyUrl' => $published['privacy_policy']['route'] ?? null,
            'sessionMinutes' => (int) config('session.lifetime'),
            'codeMinutes' => (int) config($this->method === 'sms' ? 'login.sms.ttl_minutes' : 'login.email_link.ttl_minutes'),
        ]);
    }
}
