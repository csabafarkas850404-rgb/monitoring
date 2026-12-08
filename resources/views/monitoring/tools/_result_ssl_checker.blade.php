<div class="card">
    <div class="card-body">
        @if ($result['passed'])
            <p class="fs-5 text-success mb-2"><i class="bi bi-shield-check" aria-hidden="true"></i> {{ __('monitoring.tools.ssl_valid') }}</p>
        @else
            <p class="fs-5 text-danger mb-2"><i class="bi bi-shield-x" aria-hidden="true"></i> {{ \Illuminate\Support\Facades\Lang::has('monitoring.tools.ssl_problems.'.explode(':', (string) $result['error'])[0]) ? __('monitoring.tools.ssl_problems.'.explode(':', (string) $result['error'])[0]) : __('monitoring.tools.ssl_problems.ssl_connection_failed') }}</p>
        @endif
        <dl class="row mb-0">
            @if ($result['expires_at'])
                <dt class="col-sm-3">{{ __('monitoring.tools.ssl_expires_label') }}</dt>
                <dd class="col-sm-9">{{ __('monitoring.detail.expires_on', ['date' => \Carbon\CarbonImmutable::parse($result['expires_at'])->format('Y-m-d'), 'days' => max(0, $result['days_left'])]) }}</dd>
            @endif
            @if ($result['issuer'])
                <dt class="col-sm-3">{{ __('monitoring.tools.ssl_issuer_label') }}</dt>
                <dd class="col-sm-9">{{ $result['issuer'] }}</dd>
            @endif
            @if ($result['subject'])
                <dt class="col-sm-3">{{ __('monitoring.tools.ssl_subject_label') }}</dt>
                <dd class="col-sm-9">{{ $result['subject'] }}</dd>
            @endif
        </dl>
    </div>
</div>
