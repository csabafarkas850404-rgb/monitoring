<?php

namespace App\Http\Controllers;

use App\Support\AuditContext;
use App\Support\LocaleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A nyelvválasztó (<x-language-selector />) beküldése: a választott nyelvet
 * a sütibe írja, bejelentkezett usernél a mentett nyelvét (users.locale, ezen
 * megy az e-mail) is - ez az EGYETLEN hely, ahol a web a users.locale-t írja
 * (a böngészőből kitalált nyelv sosem), majd visszairányít. Admin
 * átjelentkezése alatt a megszemélyesített user nyelve érintetlen marad.
 * Belépéskor a mentett nyelv kerül a sütibe: ApplySavedLocaleOnLogin.
 */
class SwitchLanguageController extends Controller
{
    public function __invoke(Request $request, LocaleManager $localeManager): RedirectResponse
    {
        $locale = $localeManager->resolveSubmittedLocale(
            $request->string('locale')->toString()
        );

        if ($locale === null) {
            throw ValidationException::withMessages([
                'locale' => __('language-selector.validation.invalid_locale'),
            ]);
        }

        $localeManager->queueCookie($locale);

        $user = $request->user();

        if ($user !== null && $user->locale !== $locale && ! $request->session()->has(AuditContext::IMPERSONATOR_SESSION_KEY)) {
            $user->update(['locale' => $locale]);
        }

        return back();
    }
}
