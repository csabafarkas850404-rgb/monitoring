{{-- Probléma-lista kategóriánként (üzenet, érintett URL, javítási tipp) az ingyenes audit riportjaihoz. --}}
@php
    $grouped = collect($issues)->groupBy('category');
@endphp

@if ($grouped->isEmpty())
    <p class="mb-0 text-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('monitoring.detail.audit_clean') }}</p>
@else
    @foreach ($grouped as $category => $items)
        <h3 class="h6 mt-3">{{ \App\Domain\Monitoring\Enums\AuditIssueCategory::from($category)->label() }}</h3>
        <ul class="list-unstyled mb-0">
            @foreach ($items as $issue)
                <li class="mb-2">
                    <div class="d-flex gap-2 align-items-start">
                        <span class="badge @if ($issue['severity'] === 'critical') text-bg-danger @elseif ($issue['severity'] === 'warning') text-bg-warning @else text-bg-secondary @endif">{{ \App\Domain\Monitoring\Enums\AuditIssueSeverity::from($issue['severity'])->label() }}</span>
                        <div>
                            <div>{{ \Illuminate\Support\Facades\Lang::has('monitoring.audit.issues.'.$issue['code']) ? __('monitoring.audit.issues.'.$issue['code'], $issue['params'] ?? []) : $issue['code'] }}</div>
                            @if ($issue['url'])
                                <div class="small text-break"><code>{{ $issue['url'] }}</code></div>
                            @endif
                            @if (\Illuminate\Support\Facades\Lang::has('monitoring.audit.tips.'.$issue['code']))
                                <div class="small text-body-secondary"><i class="bi bi-lightbulb" aria-hidden="true"></i> {{ __('monitoring.detail.audit_tip') }}: {{ __('monitoring.audit.tips.'.$issue['code']) }}</div>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endforeach
@endif
