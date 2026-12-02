@php
    // Ugyanaz a link-összeállítás, mint a checkpoint.blade.php-ban/
    // checkboxes.blade.php-ban (lásd ott) - csak a kötelező (privacy_policy/
    // terms) dokumentumokra, a marketing_consent GDPR-consent, sosem
    // vonható be ide.
    $mandatoryDocumentLinks = [];
    if (isset($published['privacy_policy'])) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['privacy_policy']['route'].'" target="_blank">'.trans('legal-compliance.headings.privacy_policy').'</a> (v'.$published['privacy_policy']['version'].')';
    }
    if (isset($published['terms'][$region])) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['terms'][$region]['route'].'" target="_blank">'.trans('legal-compliance.headings.terms').'</a> (v'.$published['terms'][$region]['version'].')';
    }
    $mandatoryDocumentsList = implode(' '.trans('legal-compliance.and').' ', $mandatoryDocumentLinks);
@endphp

<div class="country-picker">
    <label for="country_code_selector" class="country-picker__label">
        {{ __('legal-compliance.register_country_label') }}
    </label>

    <div class="input-group">
        <span class="input-group-text" aria-hidden="true"><i class="bi bi-globe2"></i></span>
        <select id="country_code_selector" name="country_code" onChange="window.document.location.href=this.options[this.selectedIndex].value;" class="form-select">
            @foreach ($countryCodes as $countryCode)
                <option value="{{ route('register') }}?country_code={{ $countryCode }}" @if($countryCode === $selectedCountryCode) selected="selected"  @endif>
                    {{ \App\Support\Localization::countryName($countryCode) }}
                </option>
            @endforeach
        </select>
    </div>

    @if($mode === 'implicit' && (isset($published['privacy_policy']) || isset($published['terms'][$region])))
        {{-- 'implicit' módban (lásd config('legal-compliance.acceptance_mode'))
             nincs checkbox sehol az űrlapon - itt, jobban kiemelve, mint a
             sima form-text hint, tájékoztatjuk a usert, hogy az űrlap
             (bármelyik gombjának) beküldése elfogadásnak számít. --}}
        <div class="alert alert-primary fw-semibold mt-2 mb-0 py-2">
            {!! trans('legal-compliance.register_implicit_notice', ['documents' => $mandatoryDocumentsList]) !!}
        </div>
    @else
        <div class="country-picker__hint">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>{{ __('legal-compliance.register_country_hint') }}</span>
        </div>
    @endif
</div>
