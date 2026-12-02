<?php

namespace App\View\Components;

use App\Services\CookieConsent\CookieConsentViewDataFactory;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * A süti-hozzájárulás modal (<x-cookie-consent-modal />) - a sütikategóriák
 * és a megjelenítés adatait a CookieConsentViewDataFactory adja, a
 * beküldést a CookieConsentController dolgozza fel.
 */
class CookieConsentModal extends Component
{
    public function render(): View
    {
        return view('components.cookie-consent-modal', app(CookieConsentViewDataFactory::class)->make());
    }
}
