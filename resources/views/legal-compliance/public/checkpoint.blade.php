@extends('layouts.app')

@php
    // A privacy_policy/terms dokumentumokra mutató linkeket (kizárólag
    // ezekre - a marketing_consent GDPR-consent, sosem vonható be ide, lásd
    // config('legal-compliance.acceptance_mode') docblockja) itt építjük
    // fel egyszer, mert a 'single_checkbox' és 'implicit' módnak egyaránt
    // szüksége van a kombinált, dokumentum(ok)ra mutató szövegre.
    $mandatoryDocumentLinks = [];
    if ($required['privacy_policy']) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['privacy_policy']['route'].'" target="_blank">'.trans('legal-compliance.headings.privacy_policy').'</a> (v'.$published['privacy_policy']['version'].')';
    }
    if ($required['terms']) {
        $mandatoryDocumentLinks[] = '<a href="'.$published['terms'][$region]['route'].'" target="_blank">'.trans('legal-compliance.headings.terms').'</a> (v'.$published['terms'][$region]['version'].')';
    }
    $mandatoryDocumentsList = implode(' '.trans('legal-compliance.and').' ', $mandatoryDocumentLinks);
    $privacyPolicyLink = $required['privacy_policy'] ? $mandatoryDocumentLinks[0] : null;

    // Ha csak a tájékoztató esedékes (az ÁSZF-et már elfogadta), nincs mit
    // "elfogadni" - a gomb ilyenkor tudomásulvételt jelent.
    $submitLabel = ($mode !== 'implicit' && ! $required['terms'])
        ? trans('legal-compliance.acknowledge_policies')
        : trans('legal-compliance.accept_policies');
@endphp

@section('content')
    <div class="container">
        <x-form-section :title="trans('legal-compliance.headings.checkpoint')" :description="trans('legal-compliance.checkpoint_description')">
            <x-slot:aside>
                <x-form-note icon="file-earmark-text" :title="trans('legal-compliance.checkpoint_aside_why_title')">
                    {{ trans('legal-compliance.checkpoint_aside_why_text') }}
                </x-form-note>

                <x-form-note tone="safe" icon="clock-history" :title="trans('legal-compliance.checkpoint_aside_log_title')">
                    {{ trans('legal-compliance.checkpoint_aside_log_text') }}
                </x-form-note>
            </x-slot:aside>

            <form action="{{ route('legal-compliance::accept') }}" method="POST">
                @csrf

                @unless($mode === 'implicit' && ! $required['marketing_consent'])
                    <x-required-note />
                @endunless

                @if($mode === 'implicit')
                    @if($required['privacy_policy'] || $required['terms'])
                        <p class="text-muted">{!! trans('legal-compliance.implicit_accept_notice', ['button' => trans('legal-compliance.accept_policies'), 'documents' => $mandatoryDocumentsList]) !!}</p>
                    @endif
                @else
                    @if($required['terms'])
                        <div class="form-check p-3 mb-3 border rounded">
                            <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" value="{{$published['terms'][$region]['version']}}" id="terms" required style="transform: scale(1.3);" @error('terms') aria-invalid="true" aria-describedby="terms-error" @enderror>
                            <label class="form-check-label fw-bold" for="terms">
                                <span class="text-danger-emphasis" aria-hidden="true">* </span>{!! trans('legal-compliance.accept.terms', ['route' => $published['terms'][$region]['route'], 'version' => $published['terms'][$region]['version'], 'type' => 'terms']) !!}
                            </label>
                            <x-field-error field="terms" />
                        </div>
                    @endif

                    @if($required['privacy_policy'])
                        {{-- Az adatkezelési tájékoztató nem elfogadandó dokumentum (GDPR
                             13. cikk), csak tájékoztatás - lásd a regisztrációs
                             checkboxes.blade.php-t. --}}
                        <p class="text-muted small mb-3">
                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                            {!! trans('legal-compliance.checkpoint_privacy_notice', ['privacy_policy' => $privacyPolicyLink, 'footer' => trans('legal-compliance.footer_link')]) !!}
                        </p>
                    @endif
                @endif

                @if($required['marketing_consent'])
                    <div class="form-check p-3 mb-3 border rounded">
                        <input class="form-check-input @error('marketing_consent') is-invalid @enderror" type="checkbox" name="marketing_consent" value="{{$published['marketing_consent']['version']}}" id="marketing_consent" style="transform: scale(1.3);" @error('marketing_consent') aria-invalid="true" aria-describedby="marketing_consent-error" @enderror>
                        <label class="form-check-label" for="marketing_consent">
                            {!! trans('legal-compliance.accept.marketing_consent', ['route' => $published['marketing_consent']['route'], 'version' => $published['marketing_consent']['version'], 'type' => 'marketing_consent'])  !!}
                        </label>
                        <div class="form-text mt-2">{{ trans('legal-compliance.checkpoint_marketing_decline_note') }}</div>
                        <x-field-error field="marketing_consent" />
                    </div>
                @endif

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary w-100">{{ $submitLabel }}</button>
                </div>
            </form>

            {{-- Az elfogadástól független jogok (GDPR, fogyasztói jogok): ezek a
                 kapu alól kivett útvonalak (lásd EnsureLegalCompliance). --}}
            <div class="border-top mt-4 pt-3">
                <p class="fw-semibold mb-1">{{ trans('legal-compliance.checkpoint_rights_title') }}</p>
                <p class="text-muted small mb-2">{{ trans('legal-compliance.checkpoint_rights_text') }}</p>
                <ul class="small mb-0">
                    <li><a href="{{ route('account.edit') }}">{{ trans('legal-compliance.checkpoint_rights_account') }}</a></li>
                    <li><a href="{{ route('subscription.index') }}">{{ trans('legal-compliance.checkpoint_rights_subscription') }}</a></li>
                </ul>
            </div>
        </x-form-section>
    </div>
@endsection
