{{--
    Lásd App\View\Components\DataProcessingNotice. Szándékosan kis, halvány
    szöveg a kártya alján: nem vonja el a figyelmet az űrlapról, de az
    adatok megadása előtt elolvasható.
--}}
@if ($compact)
    <p class="data-processing-notice-compact">
        <i class="bi bi-shield-lock" aria-hidden="true"></i>
        {{ str_replace(':session', $sessionMinutes, __('auth.data_notice.short')) }}
        @if ($privacyPolicyUrl)
            {{ __('auth.data_notice.details') }}
            <a href="{{ $privacyPolicyUrl }}" target="_blank" rel="noopener">{{ __('legal-compliance.headings.privacy_policy') }}</a>
        @endif
    </p>
@else
<section class="data-processing-notice" aria-labelledby="data-processing-notice-title">
    <h2 id="data-processing-notice-title" class="data-processing-notice-title">
        <i class="bi bi-shield-lock" aria-hidden="true"></i> {{ __('auth.data_notice.title') }}
    </h2>

    <ul>
        @foreach (__('auth.data_notice.'.$method) as $item)
            <li>{{ str_replace([':session', ':code'], [$sessionMinutes, $codeMinutes], $item) }}</li>
        @endforeach
        <li>{{ __('auth.data_notice.throttle') }}</li>
        <li>{{ __('auth.data_notice.abandon') }}</li>
    </ul>

    @if ($privacyPolicyUrl)
        <p class="mb-0">
            {{ __('auth.data_notice.details') }}
            <a href="{{ $privacyPolicyUrl }}" target="_blank" rel="noopener">{{ __('legal-compliance.headings.privacy_policy') }}</a>
        </p>
    @endif
</section>
@endif
