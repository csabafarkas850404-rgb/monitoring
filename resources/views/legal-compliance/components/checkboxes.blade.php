@php
    // Ugyanaz a link-összeállítás, mint a checkpoint.blade.php-ban (lásd ott)
    // - a marketing_consent GDPR-consent, sosem vonható be ide.
    $mandatoryDocumentLinks = [];
    if (isset($published['privacy_policy'])) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['privacy_policy']['route'].'" target="_blank">'.trans('legal-compliance.headings.privacy_policy').'</a> (v'.$published['privacy_policy']['version'].')';
    }
    if (isset($published['terms'][$region])) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['terms'][$region]['route'].'" target="_blank">'.trans('legal-compliance.headings.terms').'</a> (v'.$published['terms'][$region]['version'].')';
    }
    $mandatoryDocumentsList = implode(' '.trans('legal-compliance.and').' ', $mandatoryDocumentLinks);

    // Regisztrációkor az adatkezelési tájékoztató nem elfogadandó
    // dokumentum (GDPR 13. cikk: tájékoztatni kell, nem hozzájárulást kérni),
    // ezért 'checkboxes' és 'single_checkbox' módban csak az ÁSZF-nek van
    // checkbox-a, a tájékoztatóra pedig egy szöveges, linkes tudnivaló mutat.
    $privacyPolicyLink = isset($published['privacy_policy'])
        ? '<a href="'.$published['privacy_policy']['route'].'" target="_blank">'.trans('legal-compliance.headings.privacy_policy').'</a> (v'.$published['privacy_policy']['version'].')'
        : null;
@endphp

@if($mode === 'checkboxes' || $mode === 'single_checkbox')
    @isset($published['terms'][$region])
        <div class="form-check p-3 mb-3 border rounded">
            <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" value="{{$published['terms'][$region]['version']}}" id="terms" required style="transform: scale(1.3);" @error('terms') aria-invalid="true" aria-describedby="terms-error" @enderror>
            <label class="form-check-label fw-bold" for="terms">
                <span class="text-danger-emphasis" aria-hidden="true">* </span>{!! trans('legal-compliance.accept.terms', ['route' => $published['terms'][$region]['route'], 'version' => $published['terms'][$region]['version'], 'type' => 'terms']) !!}
            </label>
            <x-field-error field="terms" />
        </div>
    @endisset

    @if($privacyPolicyLink)
        <p class="text-muted small mb-3">
            <i class="bi bi-shield-lock" aria-hidden="true"></i>
            {!! trans('legal-compliance.register_privacy_notice', ['privacy_policy' => $privacyPolicyLink, 'footer' => trans('legal-compliance.footer_link')]) !!}
        </p>
    @endif
@elseif(! $hideImplicitNotice)
    {{-- 'implicit': nincs checkbox, csak tájékoztató szöveg - a hívó form
         beküldése (regisztrációs/közösségi gomb) maga jelenti az elfogadást. --}}
    @if(isset($published['privacy_policy']) || isset($published['terms'][$region]))
        <p class="text-muted">{!! trans('legal-compliance.register_implicit_notice', ['documents' => $mandatoryDocumentsList]) !!}</p>
    @endif
@endif

@isset($published['marketing_consent'])
    <div class="form-check p-3 mb-3 border rounded">
        <input class="form-check-input @error('marketing_consent') is-invalid @enderror" type="checkbox" name="marketing_consent" value="{{$published['marketing_consent']['version']}}" id="marketing_consent" style="transform: scale(1.3);" @error('marketing_consent') aria-invalid="true" aria-describedby="marketing_consent-error" @enderror>
        <label class="form-check-label" for="marketing_consent">
            {!! trans('legal-compliance.accept.marketing_consent', ['route' => $published['marketing_consent']['route'], 'version' => $published['marketing_consent']['version'], 'type' => 'marketing_consent'])  !!}
        </label>
        <x-field-error field="marketing_consent" />
    </div>
@endisset
