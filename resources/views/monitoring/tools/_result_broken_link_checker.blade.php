@if (! $result['reachable'])
    <div class="alert alert-danger" role="alert"><i class="bi bi-x-octagon-fill" aria-hidden="true"></i> {{ __('monitoring.audit.issues.homepage_unreachable') }}</div>
@else
    @php($broken = collect($result['issues'])->where('code', 'broken_link'))
    <div class="card">
        <div class="card-body">
            <p class="text-body-secondary">{{ __('monitoring.detail.audit_links', ['checked' => $result['links_checked'], 'broken' => $result['broken_links']]) }}</p>
            @if ($broken->isEmpty())
                <p class="mb-0 text-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('monitoring.tools.links_none_broken') }}</p>
            @else
                <ul class="list-unstyled mb-0">
                    @foreach ($broken as $issue)
                        <li class="mb-2">
                            <span class="badge text-bg-warning">HTTP {{ $issue['params']['status'] ?? '-' }}</span>
                            <code class="text-break">{{ $issue['url'] }}</code>
                        </li>
                    @endforeach
                </ul>
                <p class="small text-body-secondary mt-3 mb-0"><i class="bi bi-lightbulb" aria-hidden="true"></i> {{ __('monitoring.audit.tips.broken_link') }}</p>
            @endif
        </div>
    </div>
@endif
