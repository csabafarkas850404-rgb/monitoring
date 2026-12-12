@extends('monitoring.public.layout')

@section('content')
@php
    $overall = $status['overall'];
    [$bannerClass, $bannerIcon] = match ($overall) {
        'operational' => ['text-bg-success', 'check-circle-fill'],
        'degraded' => ['text-bg-warning', 'exclamation-triangle-fill'],
        'outage' => ['text-bg-danger', 'x-octagon-fill'],
        'maintenance' => ['text-bg-info', 'tools'],
        default => ['text-bg-secondary', 'question-circle-fill'],
    };
    $dayClass = fn (?float $uptime): string => match (true) {
        $uptime === null => 'bg-secondary-subtle',
        $uptime >= 99.9 => 'bg-success',
        $uptime >= 95 => 'bg-warning',
        default => 'bg-danger',
    };
@endphp

<h1 class="h3 mb-3">{{ $page->title }}</h1>

@unless ($page->is_public)
    <div class="alert alert-info" role="status"><i class="bi bi-eye-slash" aria-hidden="true"></i> {{ __('monitoring.status_page.draft_notice') }}</div>
@endunless

<div class="card {{ $bannerClass }} mb-4" role="status">
    <div class="card-body d-flex align-items-center gap-3">
        <i class="bi bi-{{ $bannerIcon }} fs-3" aria-hidden="true"></i>
        <div class="fs-5 fw-semibold">{{ __('monitoring.status_page.overall.'.$overall) }}</div>
    </div>
</div>

<section class="card mb-4" aria-label="{{ __('monitoring.status_page.services') }}">
    @if ($status['monitors'] === [])
        <div class="card-body text-body-secondary">{{ __('monitoring.status_page.no_monitors') }}</div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($status['monitors'] as $row)
                <li class="list-group-item p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                        <span class="fw-semibold">{{ $row['name'] }}</span>
                        <span class="small d-inline-flex align-items-center gap-1 @if ($row['status'] === 'down') text-danger @elseif ($row['status'] === 'degraded') text-warning-emphasis @elseif ($row['status'] === 'up') text-success @elseif ($row['status'] === 'maintenance') text-info-emphasis @else text-body-secondary @endif">
                            <i class="bi bi-{{ ['up' => 'check-circle-fill', 'down' => 'x-octagon-fill', 'degraded' => 'exclamation-triangle-fill', 'paused' => 'pause-circle-fill', 'maintenance' => 'tools'][$row['status']] ?? 'hourglass-split' }}" aria-hidden="true"></i>
                            {{ __('monitoring.status_page.service.'.$row['status']) }}
                        </span>
                    </div>
                    <div class="d-flex gap-1" role="img" aria-label="{{ __('monitoring.status_page.bar_label', ['days' => \App\Services\StatusPageData::DAYS, 'uptime' => $row['uptime'] === null ? __('monitoring.detail.no_data') : rtrim(rtrim(number_format($row['uptime'], 2, '.', ''), '0'), '.').' %']) }}">
                        @foreach ($row['days'] as $day)
                            <span class="flex-fill rounded-1 {{ $dayClass($day['uptime']) }}" style="height: 1.6rem; min-width: 2px"
                                  title="{{ $day['date'] }}: {{ $day['uptime'] === null ? __('monitoring.detail.no_data') : rtrim(rtrim(number_format($day['uptime'], 2, '.', ''), '0'), '.').' %' }}"></span>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-between small text-body-secondary mt-1">
                        <span>{{ __('monitoring.status_page.days_ago', ['days' => \App\Services\StatusPageData::DAYS]) }}</span>
                        <span>{{ $row['uptime'] === null ? __('monitoring.detail.no_data') : __('monitoring.status_page.uptime', ['uptime' => rtrim(rtrim(number_format($row['uptime'], 2, '.', ''), '0'), '.')]) }}</span>
                        <span>{{ __('monitoring.status_page.today') }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<section class="card" aria-labelledby="incidents-heading">
    <div class="card-body pb-0"><h2 id="incidents-heading" class="h5">{{ __('monitoring.status_page.incidents_title') }}</h2></div>
    @if ($status['incidents'] === [])
        <div class="card-body pt-0 text-body-secondary">{{ __('monitoring.status_page.incidents_none') }}</div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($status['incidents'] as $incident)
                @php
                    $started = \Carbon\CarbonImmutable::parse($incident['started_at']);
                    $resolved = $incident['resolved_at'] ? \Carbon\CarbonImmutable::parse($incident['resolved_at']) : null;
                @endphp
                <li class="list-group-item">
                    <div class="d-flex justify-content-between gap-2">
                        <span class="fw-semibold">{{ $incident['monitor'] }}</span>
                        @if ($resolved === null)
                            <span class="badge text-bg-danger">{{ __('monitoring.detail.incident_open') }}</span>
                        @else
                            <span class="badge text-bg-success">{{ __('monitoring.detail.incident_resolved') }}</span>
                        @endif
                    </div>
                    <div class="small text-body-secondary">
                        {{ \App\Support\LocalTime::of($started, $ownerTimezone)->format('Y-m-d H:i') }}
                        &middot; {{ $started->diffForHumans($resolved ?? now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => true]) }}
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<p class="small text-body-secondary text-center mt-3 mb-0">{{ __('monitoring.status_page.updated', ['time' => \App\Support\LocalTime::of(\Carbon\CarbonImmutable::parse($status['generated_at']), $ownerTimezone)->format('Y-m-d H:i')]) }}</p>
@endsection
