@php
    $shareUrl = route('tools.show', ['tool' => $tool, 'utm_source' => 'share', 'utm_medium' => 'tool-result', 'utm_campaign' => $tool]);
@endphp
<section class="card mb-4" aria-labelledby="share-title">
    <div class="card-body p-4">
        <h2 id="share-title" class="h5 mb-1">{{ __('monitoring.share.title') }}</h2>
        <p class="text-body-secondary">{{ __('monitoring.share.text') }}</p>
        <label for="share-link" class="form-label fw-semibold">{{ __('monitoring.share.link_label') }}</label>
        <div class="input-group mb-3">
            <input type="text" id="share-link" class="form-control user-select-all" value="{{ $shareUrl }}" readonly>
            <button type="button" class="btn btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('share-link').value)"><i class="bi bi-clipboard" aria-hidden="true"></i> {{ __('monitoring.referrals.copy') }}</button>
        </div>
        <div class="d-flex flex-wrap gap-3">
            <a class="btn btn-outline-secondary" href="mailto:?subject={{ rawurlencode(__('monitoring.share.mail_subject')) }}&body={{ rawurlencode(__('monitoring.share.mail_body', ['url' => $shareUrl])) }}"><i class="bi bi-envelope" aria-hidden="true"></i> {{ __('monitoring.share.mail') }}</a>
            <a class="btn btn-link" href="{{ route('partners.show') }}">{{ __('monitoring.share.partners') }}</a>
        </div>
    </div>
</section>
