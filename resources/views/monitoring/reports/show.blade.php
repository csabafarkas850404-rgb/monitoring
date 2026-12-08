@extends('layouts.app')

@php
    $monthLabel = $report['month']->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    $summary = $report['summary'];
    $format = fn (?float $value): string => \App\Domain\Monitoring\Support\ReportFormat::percent($value);
    $minutes = fn (int $total): string => \App\Domain\Monitoring\Support\ReportFormat::minutes($total);
    $delta = ($summary['uptime'] !== null && $summary['previous_uptime'] !== null) ? round($summary['uptime'] - $summary['previous_uptime'], 2) : null;
@endphp

@if ($shared)
    @push('styles')
        {{-- A megosztott riport nem kerülhet a keresőkbe, és a link nem szivároghat a hivatkozó fejlécén át. --}}
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
    @endpush
@endif

@section('content')
<div class="container report">
    <x-page-header :title="__('monitoring.reports.heading', ['month' => $monthLabel])" :description="$group ? __('monitoring.reports.for_group', ['group' => $group->name]) : __('monitoring.reports.description')">
        <x-slot:actions>
            <a href="{{ $pdfUrl }}" class="btn btn-primary d-print-none"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> {{ __('monitoring.reports.pdf') }}</a>
            <button type="button" class="btn btn-outline-secondary d-print-none" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> {{ __('monitoring.reports.print') }}</button>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" class="row g-2 align-items-end mb-4 d-print-none" action="{{ $monthUrl($report['month']->format('Y-m'), null) }}">
        <div class="col-auto">
            <a href="{{ $monthUrl($previousMonth, $groupFilter ?: null) }}" class="btn btn-outline-secondary"><i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('monitoring.reports.previous') }}</a>
            @if ($nextMonth)
                <a href="{{ $monthUrl($nextMonth, $groupFilter ?: null) }}" class="btn btn-outline-secondary">{{ __('monitoring.reports.next') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            @endif
        </div>
        @if (! $shared && $groups->isNotEmpty())
            <div class="col-auto">
                <label for="report-group" class="form-label small mb-1">{{ __('monitoring.groups.filter_label') }}</label>
                <select id="report-group" name="group" class="form-select" onchange="this.form.requestSubmit()">
                    <option value="">{{ __('monitoring.dashboard.filters.all') }}</option>
                    @foreach ($groups as $option)
                        <option value="{{ $option->id }}" @selected($groupFilter === (string) $option->id)>{{ $option->name }}</option>
                    @endforeach
                    <option value="none" @selected($groupFilter === 'none')>{{ __('monitoring.groups.none') }}</option>
                </select>
            </div>
        @endif
    </form>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.reports.uptime') }}</div><div class="fs-3 fw-semibold">{{ $format($summary['uptime']) }}</div>@if ($delta !== null)<div class="small {{ $delta >= 0 ? 'text-success' : 'text-danger' }}">{{ $delta >= 0 ? '+' : '' }}{{ number_format($delta, 2, '.', '') }} {{ __('monitoring.reports.vs_previous') }}</div>@endif</div></div></div>
        <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.reports.incidents') }}</div><div class="fs-3 fw-semibold">{{ $summary['incidents'] }}</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.reports.downtime') }}</div><div class="fs-3 fw-semibold">{{ $minutes($summary['downtime_minutes']) }}</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.reports.monitors') }}</div><div class="fs-3 fw-semibold">{{ $summary['monitors'] }}</div></div></div></div>
    </div>

    <div class="card">
        @if ($report['rows'] === [])
            <div class="card-body"><x-empty-state icon="file-earmark-bar-graph" :text="__('monitoring.reports.empty')" /></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('monitoring.dashboard.col_monitor') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.uptime') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.avg_response') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.incidents') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.downtime') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.health') }}</th>
                            <th scope="col" class="text-end">{{ __('monitoring.reports.ssl_days') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $row['monitor']->name }}</div>
                                    <div class="small text-body-secondary text-break">{{ $row['monitor']->targetLabel() }}@if ($row['monitor']->group) &middot; {{ $row['monitor']->group->name }}@endif</div>
                                </td>
                                <td class="text-end">{{ $format($row['uptime']) }}</td>
                                <td class="text-end">{{ $row['avg_response_ms'] === null ? '–' : $row['avg_response_ms'].' ms' }}</td>
                                <td class="text-end">{{ $row['incidents'] }}</td>
                                <td class="text-end">{{ $minutes($row['downtime_minutes']) }}</td>
                                <td class="text-end">{{ $row['health_score'] ?? '–' }}</td>
                                <td class="text-end">{{ $row['ssl_days'] ?? '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <p class="small text-body-secondary mt-3">{{ __('monitoring.reports.note') }}</p>

    @unless ($shared)
        <div class="card mt-4 d-print-none">
            <div class="card-body">
                <h2 class="h5">{{ __('monitoring.reports.share_title') }}</h2>
                <p class="text-body-secondary">{{ __('monitoring.reports.share_text') }}</p>

                @if (session('report_share_url'))
                    <div class="alert alert-warning" role="alert">
                        <strong>{{ __('monitoring.reports.share_created') }}</strong>
                        <div><code class="user-select-all text-break">{{ session('report_share_url') }}</code></div>
                    </div>
                @endif

                <form method="POST" action="{{ route('report-shares.store') }}" class="row g-2 align-items-end mb-3">
                    @csrf
                    <input type="hidden" name="group" value="{{ $groupFilter !== 'none' ? $groupFilter : '' }}">
                    <div class="col-auto">
                        <button type="submit" class="btn btn-outline-primary"><i class="bi bi-link-45deg" aria-hidden="true"></i> {{ $group ? __('monitoring.reports.share_create_group', ['group' => $group->name]) : __('monitoring.reports.share_create_all') }}</button>
                    </div>
                </form>

                @forelse ($shares as $share)
                    <div class="d-flex justify-content-between align-items-center border-top py-2">
                        <div>
                            <span class="fw-semibold">{{ $share->group?->name ?? __('monitoring.reports.share_scope_all') }}</span>
                            <span class="small text-body-secondary">&middot; {{ __('monitoring.reports.share_created_at', ['date' => $share->created_at->isoFormat('L')]) }}@if ($share->last_used_at) &middot; {{ __('monitoring.reports.share_last_used', ['date' => $share->last_used_at->isoFormat('L')]) }}@endif</span>
                        </div>
                        <form method="POST" action="{{ route('report-shares.destroy', $share) }}" data-confirm="{{ __('monitoring.reports.share_revoke_confirm') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('monitoring.reports.share_revoke') }}</button>
                        </form>
                    </div>
                @empty
                    <p class="small text-body-secondary mb-0">{{ __('monitoring.reports.share_empty') }}</p>
                @endforelse
            </div>
        </div>
    @endunless
</div>
@endsection
