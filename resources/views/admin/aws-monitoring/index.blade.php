@extends('layouts.app')

@php
    $statusBadge = [
        'ok' => 'text-bg-success',
        'warning' => 'text-bg-warning',
        'critical' => 'text-bg-danger',
        'no_data' => 'text-bg-secondary',
        'info' => 'text-bg-secondary',
    ];
    $formatValue = fn ($value) => \Illuminate\Support\Number::format($value, maxPrecision: 2);
@endphp

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.aws_monitoring.what')" :how="__('admin.help.aws_monitoring.how')" :when="__('admin.help.aws_monitoring.when')" />

        @if (! $snapshot['enabled'])
            <div class="alert alert-warning">
                <i class="bi bi-plug"></i> {{ __('aws-monitoring.setup.disabled') }}
                <a href="#aws-setup" class="alert-link">{{ __('aws-monitoring.setup.title') }} ↓</a>
            </div>
        @elseif ($snapshot['error'] !== null)
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle"></i> {{ __('aws-monitoring.setup.error', ['error' => $snapshot['error']]) }}
            </div>
        @endif

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="text-muted small">
                @if ($snapshot['fetched_at'])
                    {{ __('aws-monitoring.fetched_at', ['time' => \Carbon\CarbonImmutable::parse($snapshot['fetched_at'])->timezone(config('app.timezone'))->format('Y.m.d. H:i:s')]) }} ·
                @endif
                {{ __('aws-monitoring.trend_note', ['hours' => config('aws-monitoring.lookback_minutes') / 60, 'minutes' => config('aws-monitoring.period_seconds') / 60]) }} ·
                {{ __('aws-monitoring.cache_note', ['seconds' => config('aws-monitoring.cache_seconds')]) }}
            </div>
            @if ($snapshot['enabled'])
                <form method="POST" action="{{ route('admin.aws-monitoring.refresh') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-arrow-clockwise"></i> {{ __('aws-monitoring.refresh') }}
                    </button>
                </form>
            @endif
        </div>

        <div class="row g-3 mb-4">
            @foreach ($snapshot['components'] as $key => $component)
                @php
                    $status = $component['configured'] ? $component['status'] : 'no_data';
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100 aws-component-card status-{{ $status }}">
                        <div class="card-header d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-semibold text-truncate">
                                <i class="bi {{ $component['icon'] }}"></i>
                                {{ __('aws-monitoring.components.'.$key.'.title') }}
                            </span>
                            <span class="badge {{ $statusBadge[$status] }}">
                                {{ $component['configured'] ? __('aws-monitoring.status.'.$status) : __('aws-monitoring.status.not_configured') }}
                            </span>
                        </div>
                        <div class="card-body py-2">
                            @if ($component['ecs'])
                                <div class="small mb-2">
                                    <span class="badge {{ $statusBadge[$component['ecs']['status']] }}">ECS</span>
                                    {{ __('aws-monitoring.ecs_tasks', ['running' => $component['ecs']['running'], 'desired' => $component['ecs']['desired']]) }}
                                    @if ($component['ecs']['pending'] > 0)
                                        <span class="text-muted">{{ __('aws-monitoring.ecs_pending', ['pending' => $component['ecs']['pending']]) }}</span>
                                    @endif
                                </div>
                            @endif

                            @forelse ($component['metrics'] as $metric)
                                @php
                                    $unit = __('aws-monitoring.units.'.$metric['unit']);
                                @endphp
                                <div class="aws-metric py-2">
                                    <div class="d-flex justify-content-between align-items-baseline gap-2">
                                        <span class="small">
                                            {{ __('aws-monitoring.metrics.'.$metric['key']) }}
                                            @if ($metric['dimension_label'])
                                                <span class="text-muted">· {{ $metric['dimension_label'] }}</span>
                                            @endif
                                        </span>
                                        <span class="aws-metric-value fw-semibold text-nowrap {{ in_array($metric['status'], ['warning', 'critical'], true) ? 'text-'.($metric['status'] === 'critical' ? 'danger' : 'warning-emphasis') : '' }}">
                                            {{ $metric['latest'] === null ? '—' : $formatValue($metric['latest']).' '.$unit }}
                                        </span>
                                    </div>
                                    <x-sparkline :values="$metric['values']" :status="$metric['status']" class="my-1" />
                                    <div class="d-flex justify-content-between text-muted" style="font-size: .75rem;">
                                        <span>
                                            @if ($metric['warning'] !== null)
                                                {{ __($metric['direction'] === 'below' ? 'aws-monitoring.thresholds_below' : 'aws-monitoring.thresholds', ['warning' => $formatValue($metric['warning']), 'critical' => $formatValue($metric['critical'])]) }}
                                            @endif
                                        </span>
                                        @if ($metric['max'] !== null)
                                            <span class="text-nowrap">{{ __('aws-monitoring.peak') }}: {{ $formatValue($metric['max']) }}</span>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="text-muted small mb-0 py-2">
                                    {{ $component['configured'] ? __('aws-monitoring.no_metrics') : __('aws-monitoring.not_configured_component') }}
                                </p>
                            @endforelse
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card mb-4" id="aws-advisor"
             data-ask-url="{{ route('admin.aws-monitoring.ask') }}"
             data-i18n-thinking="{{ __('aws-monitoring.advisor.thinking') }}"
             data-i18n-unavailable="{{ __('aws-monitoring.advisor.unavailable') }}"
             data-i18n-error="{{ __('aws-monitoring.advisor.error') }}">
            <div class="card-header py-3 d-flex justify-content-between align-items-center gap-2">
                <h5 class="mb-0 text-primary-emphasis"><i class="bi bi-stars"></i> {{ __('aws-monitoring.advisor.title') }}</h5>
                <button type="button" class="btn btn-sm btn-link text-decoration-none d-none" data-advisor-clear>
                    {{ __('aws-monitoring.advisor.clear') }}
                </button>
            </div>
            <div class="card-body">
                @if ($advisorEnabled)
                    <p class="text-muted small">{{ __('aws-monitoring.advisor.intro') }}</p>

                    <div class="aws-advisor-messages mb-3" data-advisor-messages aria-live="polite"></div>

                    <div class="d-flex flex-wrap gap-2 mb-3" data-advisor-suggestions>
                        @foreach (__('aws-monitoring.advisor.suggestions') as $suggestion)
                            <button type="button" class="btn btn-sm btn-outline-secondary text-start" data-advisor-suggestion>{{ $suggestion }}</button>
                        @endforeach
                    </div>

                    <form data-advisor-form>
                        <label for="aws-advisor-input" class="visually-hidden">{{ __('aws-monitoring.advisor.title') }}</label>
                        <div class="input-group">
                            <textarea id="aws-advisor-input" class="form-control" rows="2" maxlength="2000" required
                                      placeholder="{{ __('aws-monitoring.advisor.placeholder') }}" data-advisor-input></textarea>
                            <button type="submit" class="btn btn-primary" data-advisor-send>
                                <i class="bi bi-send"></i> {{ __('aws-monitoring.advisor.send') }}
                            </button>
                        </div>
                    </form>
                    <p class="text-muted small mt-2 mb-0"><i class="bi bi-shield-exclamation"></i> {{ __('aws-monitoring.advisor.disclaimer') }}</p>
                @else
                    <p class="text-muted mb-0">{{ __('aws-monitoring.advisor.unavailable') }}</p>
                @endif
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis"><i class="bi bi-journal-medical"></i> {{ __('aws-monitoring.runbook.title') }}</h5>
            </div>
            <div class="card-body">
                <p class="text-muted small">{{ __('aws-monitoring.runbook.intro') }}</p>

                <div class="accordion" id="aws-runbook">
                    @foreach (__('aws-monitoring.components') as $key => $guide)
                        <div class="accordion-item">
                            <h6 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#aws-runbook-{{ $key }}" aria-expanded="false" aria-controls="aws-runbook-{{ $key }}">
                                    <i class="bi {{ config('aws-monitoring.components.'.$key.'.icon') }} me-2"></i> {{ $guide['title'] }}
                                </button>
                            </h6>
                            <div id="aws-runbook-{{ $key }}" class="accordion-collapse collapse" data-bs-parent="#aws-runbook">
                                <div class="accordion-body">
                                    <h6 class="text-primary-emphasis">{{ __('aws-monitoring.runbook.role') }}</h6>
                                    <p>{{ $guide['role'] }}</p>

                                    <h6 class="text-primary-emphasis">{{ __('aws-monitoring.runbook.watch') }}</h6>
                                    <ul>
                                        @foreach ($guide['watch'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>

                                    <h6 class="text-primary-emphasis">{{ __('aws-monitoring.runbook.scenarios') }}</h6>
                                    <dl>
                                        @foreach ($guide['scenarios'] as $scenario)
                                            <dt class="fw-semibold"><i class="bi bi-exclamation-diamond text-warning"></i> {{ $scenario['when'] }}</dt>
                                            <dd class="ms-4">{{ $scenario['do'] }}</dd>
                                        @endforeach
                                    </dl>

                                    <h6 class="text-primary-emphasis">{{ __('aws-monitoring.runbook.capacity') }}</h6>
                                    <p>{{ $guide['capacity'] }}</p>

                                    <h6 class="text-primary-emphasis">{{ __('aws-monitoring.runbook.scaling') }}</h6>
                                    <ul class="mb-0">
                                        @foreach ($guide['scaling'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card" id="aws-setup">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis"><i class="bi bi-gear"></i> {{ __('aws-monitoring.setup.title') }}</h5>
            </div>
            <div class="card-body">
                <p>{{ __('aws-monitoring.setup.steps_intro') }}</p>
<pre class="bg-body-tertiary p-3 rounded small"><code>AWS_MONITORING_ENABLED=true
AWS_MONITORING_REGION=eu-central-1
AWS_MONITORING_ECS_CLUSTER=
AWS_MONITORING_ECS_WEB_SERVICE=
AWS_MONITORING_ECS_QUEUE_SERVICE=
AWS_MONITORING_ECS_SCHEDULER_SERVICE=
AWS_MONITORING_ALB=app/&lt;alb-name&gt;/&lt;id&gt;
AWS_MONITORING_AURORA_CLUSTER=
AWS_MONITORING_LOCATIONS_DB_INSTANCE=
AWS_MONITORING_REDIS_CLUSTER=
AWS_MONITORING_DYNAMODB_TABLES=messages,matches,notifications,audit_logs,payments
AWS_MONITORING_SQS_QUEUE=
AWS_MONITORING_SES=true</code></pre>

                <p>{{ __('aws-monitoring.setup.iam_intro') }}</p>
<pre class="bg-body-tertiary p-3 rounded small"><code>{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Action": ["cloudwatch:GetMetricData"], "Resource": "*" },
    { "Effect": "Allow", "Action": ["ecs:DescribeServices"], "Resource": "arn:aws:ecs:&lt;region&gt;:&lt;account-id&gt;:service/&lt;cluster&gt;/*" }
  ]
}</code></pre>
                <p class="text-muted small mb-0"><i class="bi bi-key"></i> {{ __('aws-monitoring.setup.credentials_note') }}</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/admin-aws-advisor.js'])
@endpush
