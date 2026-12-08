@if (! $result['reachable'])
    <div class="alert alert-danger" role="alert"><i class="bi bi-x-octagon-fill" aria-hidden="true"></i> {{ __('monitoring.audit.issues.homepage_unreachable') }}</div>
@else
    <div class="card">
        <ul class="list-group list-group-flush">
            @foreach (\App\Domain\Monitoring\Services\FreeAuditService::SECURITY_HEADERS as $header)
                @php($missing = in_array($header, $result['missing_headers'], true))
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-semibold">{{ __('monitoring.tools.header_names.'.$header) }}</span>
                        @if ($missing)
                            <span class="badge text-bg-danger"><i class="bi bi-x-circle-fill" aria-hidden="true"></i> {{ __('monitoring.tools.header_missing') }}</span>
                        @else
                            <span class="badge text-bg-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('monitoring.tools.header_present') }}</span>
                        @endif
                    </div>
                    @if ($missing)
                        <div class="small text-body-secondary mt-1"><i class="bi bi-lightbulb" aria-hidden="true"></i> {{ __('monitoring.audit.tips.missing_'.$header) }}</div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
