{{-- A monitor létrehozó és szerkesztő űrlap közös része. A típushoz nem tartozó mezőket a resources/js/monitoring-form.js rejti. --}}
@php
    $current = old('type', $monitor->type?->value ?? 'http');
@endphp

<div id="monitor-form">
    <x-required-note />

    <div class="mb-3">
        <x-input-label for="name" class="form-label" required>{{ __('monitoring.form.name_label') }}</x-input-label>
        <input type="text" name="name" id="name" maxlength="100" class="form-control @error('name') is-invalid @enderror"
               value="{{ old('name', $monitor->name) }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        <x-field-error field="name" />
    </div>

    <div class="mb-3">
        <x-input-label for="type" class="form-label" required>{{ __('monitoring.form.type_label') }}</x-input-label>
        <select name="type" id="type" data-monitor-type class="form-select @error('type') is-invalid @enderror" required @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
            @foreach ($types as $type)
                <option value="{{ $type->value }}" @selected($current === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <x-field-error field="type" />
    </div>

    <div class="mb-3" data-for-types="http keyword">
        <x-input-label for="url" class="form-label" required>{{ __('monitoring.form.url_label') }}</x-input-label>
        <input type="url" name="url" id="url" maxlength="2048" class="form-control @error('url') is-invalid @enderror" placeholder="https://example.com"
               value="{{ old('url', $monitor->url) }}" @error('url') aria-invalid="true" aria-describedby="url-error" @enderror>
        <x-field-error field="url" />
    </div>

    <div class="mb-3" data-for-types="keyword">
        <x-input-label for="keyword" class="form-label" required>{{ __('monitoring.form.keyword_label') }}</x-input-label>
        <input type="text" name="keyword" id="keyword" maxlength="255" class="form-control @error('keyword') is-invalid @enderror"
               value="{{ old('keyword', $monitor->keyword) }}" aria-describedby="keyword-help @error('keyword') keyword-error @enderror" @error('keyword') aria-invalid="true" @enderror>
        <div id="keyword-help" class="form-text">{{ __('monitoring.form.keyword_help') }}</div>
        <x-field-error field="keyword" />
    </div>

    <div class="row g-3 mb-3" data-for-types="tcp_port">
        <div class="col-12 col-md-8">
            <x-input-label for="host" class="form-label" required>{{ __('monitoring.form.host_label') }}</x-input-label>
            <input type="text" name="host" id="host" maxlength="253" class="form-control @error('host') is-invalid @enderror" placeholder="db.example.com"
                   value="{{ old('host', $monitor->host) }}" @error('host') aria-invalid="true" aria-describedby="host-error" @enderror>
            <x-field-error field="host" />
        </div>
        <div class="col-12 col-md-4">
            <x-input-label for="port" class="form-label" required>{{ __('monitoring.form.port_label') }}</x-input-label>
            <input type="number" name="port" id="port" min="1" max="65535" class="form-control @error('port') is-invalid @enderror"
                   value="{{ old('port', $monitor->port) }}" @error('port') aria-invalid="true" aria-describedby="port-error" @enderror>
            <x-field-error field="port" />
        </div>
    </div>

    <div class="row g-3 mb-3" data-for-types="heartbeat">
        <div class="col-12 col-md-6">
            <x-input-label for="heartbeat_period_minutes" class="form-label" required>{{ __('monitoring.heartbeat.period_label') }}</x-input-label>
            <input type="number" name="heartbeat_period_minutes" id="heartbeat_period_minutes" min="1" max="{{ \App\Http\Requests\MonitorRequest::MAX_HEARTBEAT_MINUTES }}" class="form-control @error('heartbeat_period_minutes') is-invalid @enderror"
                   value="{{ old('heartbeat_period_minutes', $monitor->heartbeat_period_minutes) }}" aria-describedby="heartbeat-period-help @error('heartbeat_period_minutes') heartbeat_period_minutes-error @enderror" @error('heartbeat_period_minutes') aria-invalid="true" @enderror>
            <div id="heartbeat-period-help" class="form-text">{{ __('monitoring.heartbeat.period_help') }}</div>
            <x-field-error field="heartbeat_period_minutes" />
        </div>
        <div class="col-12 col-md-6">
            <x-input-label for="heartbeat_grace_minutes" class="form-label">{{ __('monitoring.heartbeat.grace_label') }}</x-input-label>
            <input type="number" name="heartbeat_grace_minutes" id="heartbeat_grace_minutes" min="0" max="{{ \App\Http\Requests\MonitorRequest::MAX_HEARTBEAT_MINUTES }}" class="form-control @error('heartbeat_grace_minutes') is-invalid @enderror"
                   value="{{ old('heartbeat_grace_minutes', $monitor->heartbeat_grace_minutes) }}" aria-describedby="heartbeat-grace-help @error('heartbeat_grace_minutes') heartbeat_grace_minutes-error @enderror" @error('heartbeat_grace_minutes') aria-invalid="true" @enderror>
            <div id="heartbeat-grace-help" class="form-text">{{ __('monitoring.heartbeat.grace_help') }}</div>
            <x-field-error field="heartbeat_grace_minutes" />
        </div>
        <p class="form-text mt-0 mb-0">{{ __('monitoring.heartbeat.form_note') }}</p>
    </div>

    <div class="mb-3">
        <x-input-label for="check_interval_seconds" class="form-label" required>{{ __('monitoring.form.interval_label') }}</x-input-label>
        <select name="check_interval_seconds" id="check_interval_seconds" class="form-select @error('check_interval_seconds') is-invalid @enderror" required
                @error('check_interval_seconds') aria-invalid="true" aria-describedby="check_interval_seconds-error" @enderror>
            @foreach ($intervals as $seconds)
                <option value="{{ $seconds }}" @selected((int) old('check_interval_seconds', $monitor->check_interval_seconds) === $seconds)>{{ __('monitoring.form.interval.'.$seconds) }}</option>
            @endforeach
        </select>
        <div class="form-text">{{ __('monitoring.plan.interval_note', ['plan' => app(\App\Services\MonitorPlanLimits::class)->plan(auth()->user())->label()]) }}</div>
        <x-field-error field="check_interval_seconds" />
    </div>

    <div class="mb-3">
        <x-input-label for="group_name" class="form-label">{{ __('monitoring.groups.field_label') }}</x-input-label>
        @if ($agency)
            <input type="text" name="group_name" id="group_name" maxlength="100" list="group-names" class="form-control @error('group_name') is-invalid @enderror"
                   value="{{ old('group_name', $monitor->group?->name) }}" aria-describedby="group-help @error('group_name') group_name-error @enderror" @error('group_name') aria-invalid="true" @enderror>
            <datalist id="group-names">
                @foreach ($groupNames as $groupName)
                    <option value="{{ $groupName }}"></option>
                @endforeach
            </datalist>
            <div id="group-help" class="form-text">{{ __('monitoring.groups.field_help') }}</div>
            <x-field-error field="group_name" id="group_name-error" />
        @else
            <input type="text" id="group_name" class="form-control" disabled placeholder="{{ __('monitoring.groups.upgrade_required') }}" aria-describedby="group-help">
            <div id="group-help" class="form-text"><a href="{{ route('payment.choose') }}">{{ __('monitoring.plan.upgrade') }}</a></div>
        @endif
    </div>

    <fieldset class="mb-4">
        <legend class="form-label fs-6 fw-normal">{{ __('monitoring.form.channels_label') }}</legend>
        <p class="form-text mt-0">{{ __('monitoring.form.channels_help') }}</p>
        @forelse ($channels as $channel)
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="alert_channel_ids[]" id="alert-channel-{{ $channel->id }}" value="{{ $channel->id }}"
                       @checked(in_array($channel->id, $selectedChannelIds, true)) @disabled(! $channel->is_verified && ! in_array($channel->id, $selectedChannelIds, true))>
                <label class="form-check-label" for="alert-channel-{{ $channel->id }}">
                    {{ $channel->name }} <span class="text-body-secondary small">({{ $channel->config['address'] ?? '' }})</span>
                    @unless ($channel->is_verified)
                        <span class="badge text-bg-warning">{{ __('monitoring.channels.pending') }}</span>
                    @endunless
                </label>
            </div>
        @empty
            <p class="mb-1 text-body-secondary">{{ __('monitoring.form.channels_none') }}</p>
        @endforelse
        <a href="{{ route('alert-channels.index') }}" class="small">{{ __('monitoring.form.channels_manage') }}</a>
        <x-field-error field="alert_channel_ids.*" id="alert_channel_ids-error" />
    </fieldset>

    <details class="mb-4" data-for-types="http keyword tcp_port" @if ($errors->hasAny(['method', 'timeout_seconds', 'expected_status_min', 'expected_status_max'])) open @endif>
        <summary class="fw-semibold mb-3">{{ __('monitoring.form.advanced') }}</summary>

        <div class="mb-3" data-for-types="http keyword">
            <x-input-label for="method" class="form-label">{{ __('monitoring.form.method_label') }}</x-input-label>
            <select name="method" id="method" class="form-select @error('method') is-invalid @enderror" @error('method') aria-invalid="true" aria-describedby="method-error" @enderror>
                @foreach (['GET', 'HEAD'] as $method)
                    <option value="{{ $method }}" @selected(old('method', $monitor->method) === $method)>{{ $method }}</option>
                @endforeach
            </select>
            <x-field-error field="method" />
        </div>

        <div class="mb-3">
            <x-input-label for="timeout_seconds" class="form-label">{{ __('monitoring.form.timeout_label') }}</x-input-label>
            <input type="number" name="timeout_seconds" id="timeout_seconds" min="3" max="30" class="form-control @error('timeout_seconds') is-invalid @enderror"
                   value="{{ old('timeout_seconds', $monitor->timeout_seconds) }}" @error('timeout_seconds') aria-invalid="true" aria-describedby="timeout_seconds-error" @enderror>
            <x-field-error field="timeout_seconds" />
        </div>

        <div class="row g-3" data-for-types="http keyword">
            <div class="col-6">
                <x-input-label for="expected_status_min" class="form-label">{{ __('monitoring.form.expected_min_label') }}</x-input-label>
                <input type="number" name="expected_status_min" id="expected_status_min" min="100" max="599" class="form-control @error('expected_status_min') is-invalid @enderror"
                       value="{{ old('expected_status_min', $monitor->expected_status_min) }}" @error('expected_status_min') aria-invalid="true" aria-describedby="expected_status_min-error" @enderror>
                <x-field-error field="expected_status_min" />
            </div>
            <div class="col-6">
                <x-input-label for="expected_status_max" class="form-label">{{ __('monitoring.form.expected_max_label') }}</x-input-label>
                <input type="number" name="expected_status_max" id="expected_status_max" min="100" max="599" class="form-control @error('expected_status_max') is-invalid @enderror"
                       value="{{ old('expected_status_max', $monitor->expected_status_max) }}" @error('expected_status_max') aria-invalid="true" aria-describedby="expected_status_max-error" @enderror>
                <x-field-error field="expected_status_max" />
            </div>
        </div>
    </details>

    <div class="d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary">{{ $monitor->exists ? __('monitoring.form.save_update') : __('monitoring.form.save_create') }}</button>
        <a href="{{ $monitor->exists ? route('monitors.show', $monitor) : route('monitors.index') }}" class="btn btn-outline-secondary">{{ __('monitoring.form.cancel') }}</a>
    </div>
</div>

@push('scripts')
    @vite(['resources/js/monitoring-form.js'])
@endpush
