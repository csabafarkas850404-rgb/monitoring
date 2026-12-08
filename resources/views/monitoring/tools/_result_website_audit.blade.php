@if (! $result['reachable'])
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-x-octagon-fill" aria-hidden="true"></i> {{ __('monitoring.audit.issues.homepage_unreachable') }}
        <div class="small mt-1">{{ __('monitoring.audit.tips.homepage_unreachable') }}</div>
    </div>
@else
    @php($band = \App\Domain\Monitoring\Enums\HealthBand::fromScore($result['score']))
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-4 align-items-center">
                <div class="col-12 col-md-3 text-center">
                    <div class="display-4 fw-semibold text-{{ $band->color() }}-emphasis">{{ $result['score'] }}</div>
                    <span class="badge text-bg-{{ $band->color() }}">{{ $band->label() }}</span>
                </div>
                <div class="col-12 col-md-9">
                    @foreach ($result['components'] as $component => $score)
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <span class="small text-body-secondary" style="width: 9rem">{{ __('monitoring.health.components.'.$component) }}</span>
                            <div class="progress flex-grow-1" role="progressbar" aria-label="{{ __('monitoring.health.components.'.$component) }}" aria-valuenow="{{ $score }}" aria-valuemin="0" aria-valuemax="100" style="height: .6rem">
                                <div class="progress-bar bg-{{ \App\Domain\Monitoring\Enums\HealthBand::fromScore($score)->color() }}" style="width: {{ $score }}%"></div>
                            </div>
                            <span class="small fw-semibold" style="width: 2.5rem">{{ $score }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body">
            @if ($result['links_checked'] > 0)
                <p class="text-body-secondary small">{{ __('monitoring.detail.audit_links', ['checked' => $result['links_checked'], 'broken' => $result['broken_links']]) }}</p>
            @endif
            @include('monitoring.tools._issues', ['issues' => $result['issues']])
        </div>
    </div>
@endif
