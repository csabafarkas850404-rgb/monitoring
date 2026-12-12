@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header class="page-header--spacious" :title="__('monitoring.dashboard.title')" :description="__('monitoring.dashboard.description')">
        <x-slot:actions>
            <span class="small text-body-secondary align-self-center">{{ __('monitoring.plan.usage', ['count' => $monitorCount, 'limit' => $plan->monitorLimit(), 'plan' => $plan->label()]) }}</span>
            <a href="{{ route('maintenance.index') }}" class="btn btn-outline-secondary"><i class="bi bi-tools" aria-hidden="true"></i> {{ __('monitoring.maintenance.title') }}</a>
            <a href="{{ route('referrals.index') }}" class="btn btn-outline-secondary"><i class="bi bi-gift" aria-hidden="true"></i> {{ __('monitoring.referrals.title') }}</a>
            @if ($plan->hasAgencyFeatures())
                <a href="{{ route('groups.index') }}" class="btn btn-outline-secondary"><i class="bi bi-collection" aria-hidden="true"></i> {{ __('monitoring.groups.title') }}</a>
            @endif
            @if ($canCreate)
                <a href="{{ route('monitors.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('monitoring.dashboard.add_button') }}
                </a>
            @else
                <a href="{{ route('payment.choose') }}" class="btn btn-outline-primary" title="{{ __('monitoring.plan.limit_hint') }}">
                    <i class="bi bi-arrow-up-circle" aria-hidden="true"></i> {{ __('monitoring.plan.upgrade') }}
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($summary['total'] === 0)
        <div class="card">
            <div class="card-body">
                <x-empty-state icon="activity" :title="__('monitoring.dashboard.empty_title')" :text="__('monitoring.dashboard.empty_text')">
                    @if ($canCreate)
                        <a href="{{ route('monitors.create') }}" class="btn btn-primary">{{ __('monitoring.dashboard.add_button') }}</a>
                    @endif
                </x-empty-state>
            </div>
        </div>
    @else
        {{-- Összesítő: egyetlen pillantásra, hány monitor milyen állapotú (ez az ügynökségi nézet alapja). --}}
        <section class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4" aria-label="{{ __('monitoring.dashboard.summary_label') }}">
            @foreach ([
                ['up', 'check-circle-fill', 'text-success', 'up'],
                ['degraded', 'exclamation-triangle-fill', 'text-warning', 'problems'],
                ['down', 'x-octagon-fill', 'text-danger', 'problems'],
                ['paused', 'pause-circle-fill', 'text-secondary', 'paused'],
            ] as [$key, $icon, $color, $linkFilter])
                <div class="col">
                    <a href="{{ route('monitors.index', ['filter' => $linkFilter]) }}" class="card stat-card h-100 text-decoration-none">
                        <div class="card-body py-3">
                            <div>
                                <div class="stat-card__label">{{ __('monitoring.status.'.$key) }}</div>
                                <div class="stat-card__value">{{ $summary[$key] }}</div>
                            </div>
                            <span class="stat-card__icon {{ $color }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        </div>
                    </a>
                </div>
            @endforeach
            <div class="col">
                <div class="card stat-card h-100">
                    <div class="card-body py-3">
                        <div>
                            <div class="stat-card__label">{{ __('monitoring.dashboard.open_incidents') }}</div>
                            <div class="stat-card__value">{{ $summary['open_incidents'] }}</div>
                        </div>
                        <span class="stat-card__icon text-danger"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i></span>
                    </div>
                </div>
            </div>
        </section>

        @if ($summary['healthy'] + $summary['warning'] + $summary['critical'] > 0)
            <p class="d-flex flex-wrap align-items-center gap-3 small mb-4" aria-label="{{ __('monitoring.health.summary_label') }}">
                <span class="text-body-secondary">{{ __('monitoring.health.summary_label') }}:</span>
                @foreach (['healthy' => 'success', 'warning' => 'warning', 'critical' => 'danger'] as $band => $color)
                    <span class="d-inline-flex align-items-center gap-1"><span class="badge text-bg-{{ $color }}">{{ $summary[$band] }}</span> {{ __('monitoring.health.'.$band) }}</span>
                @endforeach
            </p>
        @endif

        <form method="GET" action="{{ route('monitors.index') }}" class="row g-2 align-items-end mb-3" role="search">
            <div class="col-12 col-md">
                <label for="monitor-search" class="visually-hidden">{{ __('monitoring.dashboard.search_label') }}</label>
                <input type="search" id="monitor-search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('monitoring.dashboard.search_placeholder') }}">
            </div>
            <div class="col-6 col-md-auto">
                <label for="monitor-filter" class="form-label small mb-1">{{ __('monitoring.dashboard.filter_label') }}</label>
                <select id="monitor-filter" name="filter" class="form-select" onchange="this.form.requestSubmit()">
                    @foreach (\App\Services\MonitorDashboardQuery::FILTERS as $option)
                        <option value="{{ $option }}" @selected($filter === $option)>{{ __('monitoring.dashboard.filters.'.$option) }}</option>
                    @endforeach
                </select>
            </div>
            @if ($groups->isNotEmpty())
                <div class="col-6 col-md-auto">
                    <label for="monitor-group" class="form-label small mb-1">{{ __('monitoring.groups.filter_label') }}</label>
                    <select id="monitor-group" name="group" class="form-select" onchange="this.form.requestSubmit()">
                        <option value="">{{ __('monitoring.dashboard.filters.all') }}</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" @selected($groupFilter === (string) $group->id)>{{ $group->name }}</option>
                        @endforeach
                        <option value="none" @selected($groupFilter === 'none')>{{ __('monitoring.groups.none') }}</option>
                    </select>
                </div>
            @endif
            <div class="col-6 col-md-auto">
                <label for="monitor-sort" class="form-label small mb-1">{{ __('monitoring.dashboard.sort_label') }}</label>
                <select id="monitor-sort" name="sort" class="form-select" onchange="this.form.requestSubmit()">
                    @foreach (\App\Services\MonitorDashboardQuery::SORTS as $option)
                        <option value="{{ $option }}" @selected($sort === $option)>{{ __('monitoring.dashboard.sorts.'.$option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search" aria-hidden="true"></i> {{ __('monitoring.dashboard.search_button') }}</button>
            </div>
        </form>

        <div class="card">
            @if ($monitors->isEmpty())
                <div class="card-body">
                    <x-empty-state icon="funnel" :text="__('monitoring.dashboard.empty_filtered')" />
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">{{ __('monitoring.dashboard.col_monitor') }}</th>
                                <th scope="col">{{ __('monitoring.dashboard.col_status') }}</th>
                                <th scope="col" class="text-center">{{ __('monitoring.dashboard.col_health') }}</th>
                                <th scope="col" class="d-none d-lg-table-cell" style="min-width: 8rem">{{ __('monitoring.dashboard.col_response') }}</th>
                                <th scope="col" class="d-none d-md-table-cell text-end">{{ __('monitoring.dashboard.col_uptime') }}</th>
                                <th scope="col" class="d-none d-xl-table-cell">{{ __('monitoring.dashboard.col_ssl') }}</th>
                                <th scope="col" class="d-none d-xl-table-cell">{{ __('monitoring.dashboard.col_checked') }}</th>
                                <th scope="col"><span class="visually-hidden">{{ __('monitoring.dashboard.col_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($monitors as $monitor)
                                @php
                                    $sslDays = $monitor->ssl_expires_at ? (int) now()->diffInDays($monitor->ssl_expires_at, false) : null;
                                    $sparkStatus = match ($monitor->displayStatus()) { 'down' => 'critical', 'degraded' => 'warning', 'up' => 'ok', default => 'info' };
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('monitors.show', $monitor) }}" class="fw-semibold text-decoration-none">{{ $monitor->name }}</a>
                                        <div class="small text-body-secondary text-break">{{ $monitor->targetLabel() }}@if ($monitor->group) &middot; <span class="badge text-bg-light border">{{ $monitor->group->name }}</span>@endif</div>
                                    </td>
                                    <td><x-monitoring.status-badge :monitor="$monitor" /></td>
                                    <td class="text-center">
                                        @if ($monitor->health_score !== null)
                                            @php($band = \App\Enums\HealthBand::fromScore($monitor->health_score))
                                            <span class="badge text-bg-{{ $band->color() }}" title="{{ $band->label() }}">{{ $monitor->health_score }}</span>
                                            <span class="visually-hidden">{{ $band->label() }}</span>
                                        @else
                                            <span class="text-body-secondary">—</span>
                                        @endif
                                    </td>
                                    <td class="d-none d-lg-table-cell">
                                        @if (! empty($sparklines[$monitor->id]))
                                            <x-sparkline :values="$sparklines[$monitor->id]" :status="$sparkStatus" />
                                        @else
                                            <span class="text-body-secondary">—</span>
                                        @endif
                                    </td>
                                    <td class="d-none d-md-table-cell text-end">{{ isset($uptime[$monitor->id]) ? rtrim(rtrim(number_format($uptime[$monitor->id], 2, '.', ''), '0'), '.').' %' : '—' }}</td>
                                    <td class="d-none d-xl-table-cell">
                                        @if ($sslDays === null)
                                            <span class="text-body-secondary">—</span>
                                        @else
                                            <span class="@if ($sslDays <= 7) text-danger fw-semibold @elseif ($sslDays <= 30) text-warning-emphasis @endif">{{ __('monitoring.dashboard.ssl_days', ['days' => max(0, $sslDays)]) }}</span>
                                        @endif
                                    </td>
                                    <td class="d-none d-xl-table-cell text-body-secondary small">{{ $monitor->last_checked_at ? $monitor->last_checked_at->diffForHumans() : __('monitoring.dashboard.never') }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('monitors.edit', $monitor) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('monitoring.detail.edit') }}">
                                            <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.detail.edit') }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($monitors->hasPages())
                    <div class="card-footer bg-body pt-3">
                        {{ $monitors->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            @endif
        </div>
    @endif
</div>
@endsection
