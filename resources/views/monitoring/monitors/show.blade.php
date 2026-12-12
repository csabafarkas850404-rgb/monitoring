@extends('layouts.app')

@section('content')
@php
    $displayTimezone = auth()->user()->displayTimezone();
    $errors_presenter = app(\App\Support\MonitorErrorPresenter::class);
    $expiry = function (?\Carbon\CarbonInterface $at): ?array {
        return $at === null ? null : ['date' => $at->format('Y-m-d'), 'days' => (int) now()->diffInDays($at, false), 'past' => $at->isPast()];
    };
    $ssl = $expiry($monitor->ssl_expires_at);
    $domain = $expiry($monitor->domain_expires_at);
@endphp
<div class="container">
    <x-page-header :title="$monitor->name" :description="$monitor->targetLabel()">
        <x-slot:actions>
            <x-monitoring.status-badge :monitor="$monitor" class="fs-6" />
            <a href="{{ route('monitors.edit', $monitor) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil" aria-hidden="true"></i> {{ __('monitoring.detail.edit') }}
            </a>
            @if ($monitor->is_paused)
                <form method="POST" action="{{ route('monitors.resume', $monitor) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-play-fill" aria-hidden="true"></i> {{ __('monitoring.detail.resume') }}</button>
                </form>
            @else
                <form method="POST" action="{{ route('monitors.pause', $monitor) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-pause-fill" aria-hidden="true"></i> {{ __('monitoring.detail.pause') }}</button>
                </form>
            @endif
            <form method="POST" action="{{ route('monitors.destroy', $monitor) }}" class="d-inline" data-confirm="{{ __('monitoring.detail.delete_confirm') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('monitoring.detail.delete') }}</button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <p class="small text-body-secondary">
        <a href="{{ route('monitors.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ __('monitoring.detail.back') }}</a>
        &middot; {{ __('monitoring.detail.checked') }}: {{ $monitor->last_checked_at ? $monitor->last_checked_at->diffForHumans() : __('monitoring.dashboard.never') }}
        &middot; {{ __('monitoring.detail.interval') }}: {{ __('monitoring.form.interval.'.$monitor->check_interval_seconds) }}
    </p>

    @if ($monitor->isUnderMaintenance())
        <div class="alert alert-info" role="status"><i class="bi bi-tools" aria-hidden="true"></i> {{ __('monitoring.maintenance.active_notice') }} <a href="{{ route('maintenance.index') }}">{{ __('monitoring.maintenance.title') }}</a></div>
    @endif

    @if ($monitor->type === \App\Enums\MonitorType::Heartbeat)
        @include('monitoring.monitors._heartbeat')
    @endif

    <section class="card mb-4" aria-labelledby="health-title">
        <div class="card-body">
            <h2 id="health-title" class="h5 text-primary">{{ __('monitoring.health.title') }}</h2>
            <div class="row g-4 align-items-center">
                <div class="col-12 col-md-3 text-center">
                    <div class="display-4 fw-semibold text-{{ $health->band()->color() }}-emphasis">{{ $health->total }}</div>
                    <span class="badge text-bg-{{ $health->band()->color() }}">{{ $health->band()->label() }}</span>
                </div>
                <div class="col-12 col-md-9">
                    @foreach ($health->components as $component => $score)
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <span class="small text-body-secondary" style="width: 9rem">{{ __('monitoring.health.components.'.$component) }}</span>
                            @if ($score === null)
                                <span class="small text-body-secondary">{{ __('monitoring.health.not_rated') }}</span>
                            @else
                                <div class="progress flex-grow-1" role="progressbar" aria-label="{{ __('monitoring.health.components.'.$component) }}" aria-valuenow="{{ $score }}" aria-valuemin="0" aria-valuemax="100" style="height: .6rem">
                                    <div class="progress-bar bg-{{ \App\Enums\HealthBand::fromScore($score)->color() }}" style="width: {{ $score }}%"></div>
                                </div>
                                <span class="small fw-semibold" style="width: 2.5rem">{{ $score }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="uptime-title">
        <div class="card-body">
            <h2 id="uptime-title" class="h5 text-primary">{{ __('monitoring.detail.uptime_title') }}</h2>
            <div class="row row-cols-2 row-cols-md-4 g-3">
                @foreach (['24h', '7d', '30d', '90d'] as $period)
                    <div class="col">
                        <div class="text-body-secondary small">{{ __('monitoring.detail.uptime_'.$period) }}</div>
                        <div class="fs-3 fw-semibold text-body-emphasis">
                            {{ $uptime[$period] === null ? __('monitoring.detail.no_data') : rtrim(rtrim(number_format($uptime[$period], 2, '.', ''), '0'), '.').' %' }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if ($monitor->type !== \App\Enums\MonitorType::Heartbeat)
        <section class="card mb-4" aria-labelledby="response-title">
            <div class="card-body">
                <h2 id="response-title" class="h5 text-primary">{{ __('monitoring.detail.response_title') }}</h2>
                <x-monitoring.response-chart :series="$series" />
            </div>
        </section>
    @endif

    <div class="row g-4 mb-4">
        @foreach ([['ssl', $ssl, 'shield-lock', $monitor->usesHttps()], ['domain', $domain, 'globe2', $monitor->targetHost() !== null && filter_var($monitor->targetHost(), FILTER_VALIDATE_IP) === false]] as [$key, $info, $icon, $applies])
            @if ($applies)
                <div class="col-12 col-md-6">
                    <section class="card h-100" aria-labelledby="{{ $key }}-title">
                        <div class="card-body">
                            <h2 id="{{ $key }}-title" class="h5 text-primary"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i> {{ __('monitoring.detail.'.$key.'_title') }}</h2>
                            @if ($info === null)
                                <p class="mb-0 text-body-secondary">{{ __('monitoring.detail.expiry_unknown') }}</p>
                            @elseif ($info['past'])
                                <p class="mb-0 text-danger fw-semibold">{{ __('monitoring.detail.expired', ['date' => $info['date']]) }}</p>
                            @else
                                <p class="mb-0 @if ($info['days'] <= 7) text-danger fw-semibold @elseif ($info['days'] <= 30) text-warning-emphasis @endif">
                                    {{ __('monitoring.detail.expires_on', ['date' => $info['date'], 'days' => $info['days']]) }}
                                </p>
                            @endif
                        </div>
                    </section>
                </div>
            @endif
        @endforeach
    </div>

    <section class="card mb-4" aria-labelledby="channels-title">
        <div class="card-body">
            <h2 id="channels-title" class="h5 text-primary"><i class="bi bi-envelope-at" aria-hidden="true"></i> {{ __('monitoring.detail.channels_title') }}</h2>
            <ul class="mb-2">
                <li>{{ __('monitoring.detail.channels_account') }}</li>
                @foreach ($channels as $channel)
                    <li>{{ $channel->name }} <span class="text-body-secondary small">({{ $channel->config['address'] ?? '' }})</span>
                        @unless ($channel->is_verified) <span class="badge text-bg-warning">{{ __('monitoring.channels.pending') }}</span> @endunless
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('monitors.edit', $monitor) }}" class="small">{{ __('monitoring.detail.channels_change') }}</a>
        </div>
    </section>

    @if ($monitor->type->usesUrl())
        @include('monitoring.monitors._checks')
    @endif

    <section class="card mb-4" aria-labelledby="incidents-title">
        <div class="card-body pb-0">
            <h2 id="incidents-title" class="h5 text-primary">{{ __('monitoring.detail.incidents_title') }}</h2>
        </div>
        @if ($incidents->isEmpty())
            <div class="card-body pt-0"><p class="mb-0 text-body-secondary">{{ __('monitoring.detail.incidents_none') }}</p></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('monitoring.detail.incident_started') }}</th>
                            <th scope="col">{{ __('monitoring.detail.incident_duration') }}</th>
                            <th scope="col">{{ __('monitoring.detail.incident_cause') }}</th>
                            <th scope="col">{{ __('monitoring.dashboard.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($incidents as $incident)
                            <tr>
                                <td class="text-nowrap">{{ \App\Support\LocalTime::of($incident->started_at, $displayTimezone)->format('Y-m-d H:i') }}</td>
                                <td>{{ $incident->started_at->diffForHumans($incident->resolved_at ?? now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => true]) }}</td>
                                <td>{{ $errors_presenter->describe($incident->last_error) }}</td>
                                <td>
                                    @if ($incident->isOpen())
                                        <span class="badge text-bg-danger">{{ __('monitoring.detail.incident_open') }}</span>
                                    @else
                                        <span class="badge text-bg-success">{{ __('monitoring.detail.incident_resolved') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($monitor->type->usesUrl())
        <section class="card mb-4" aria-labelledby="audit-title">
            <div class="card-body">
                <h2 id="audit-title" class="h5 text-primary">{{ __('monitoring.detail.audit_title') }}</h2>
                @if ($audit === null)
                    <p class="mb-0 text-body-secondary">{{ __('monitoring.detail.audit_none') }}</p>
                @else
                    <p class="text-body-secondary small mb-3">
                        {{ __('monitoring.detail.audit_date', ['date' => \App\Support\LocalTime::of($audit->ran_at, $displayTimezone)->format('Y-m-d H:i')]) }}
                        @if (($audit->summary['links_checked'] ?? 0) > 0)
                            &middot; {{ __('monitoring.detail.audit_links', ['checked' => $audit->summary['links_checked'], 'broken' => $audit->summary['broken_links'] ?? 0]) }}
                        @endif
                    </p>
                    @if ($audit->issues->isEmpty())
                        <p class="mb-0 text-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('monitoring.detail.audit_clean') }}</p>
                    @else
                        @foreach ($audit->issues->groupBy(fn ($issue) => $issue->category->value) as $category => $issues)
                            <h3 class="h6 mt-3">{{ \App\Enums\AuditIssueCategory::from($category)->label() }}</h3>
                            <ul class="list-unstyled mb-0">
                                @foreach ($issues->sortByDesc(fn ($issue) => ['critical' => 2, 'warning' => 1, 'info' => 0][$issue->severity->value]) as $issue)
                                    <li class="mb-2">
                                        <div class="d-flex gap-2 align-items-start">
                                            <span class="badge @if ($issue->severity->value === 'critical') text-bg-danger @elseif ($issue->severity->value === 'warning') text-bg-warning @else text-bg-secondary @endif">{{ $issue->severity->label() }}</span>
                                            <div>
                                                <div>{{ \Illuminate\Support\Facades\Lang::has('monitoring.audit.issues.'.$issue->code) ? __('monitoring.audit.issues.'.$issue->code, $issue->message_params ?? []) : $issue->code }}</div>
                                                @if ($issue->url)
                                                    <div class="small text-break"><code>{{ $issue->url }}</code></div>
                                                @endif
                                                @if (\Illuminate\Support\Facades\Lang::has('monitoring.audit.tips.'.$issue->code))
                                                    <div class="small text-body-secondary"><i class="bi bi-lightbulb" aria-hidden="true"></i> {{ __('monitoring.detail.audit_tip') }}: {{ __('monitoring.audit.tips.'.$issue->code) }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                    @endif
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
