{{-- Az egyedi ellenőrzés mezői (létrehozás a monitor oldalán, szerkesztés a részletoldalon). $check: MonitorCheck (üres is lehet), $prefix: az id-k előtagja. --}}
@php
    $prefix = $prefix ?? 'check';
@endphp
<div class="row g-3">
    <div class="col-12 col-md-4">
        <x-input-label for="{{ $prefix }}_name" class="form-label" required>{{ __('monitoring.checks.name_label') }}</x-input-label>
        <input type="text" name="name" id="{{ $prefix }}_name" maxlength="100" class="form-control @error('name') is-invalid @enderror"
               value="{{ old('name', $check->name) }}" required aria-describedby="{{ $prefix }}_name-help @error('name') name-error @enderror" @error('name') aria-invalid="true" @enderror>
        <div id="{{ $prefix }}_name-help" class="form-text">{{ __('monitoring.checks.name_help') }}</div>
        <x-field-error field="name" />
    </div>
    <div class="col-12 col-md-8">
        <x-input-label for="{{ $prefix }}_path" class="form-label" required>{{ __('monitoring.checks.path_label') }}</x-input-label>
        <input type="text" name="path" id="{{ $prefix }}_path" maxlength="1024" class="form-control font-monospace @error('path') is-invalid @enderror" placeholder="/health/db"
               value="{{ old('path', $check->path) }}" required aria-describedby="{{ $prefix }}_path-help @error('path') path-error @enderror" @error('path') aria-invalid="true" @enderror>
        <div id="{{ $prefix }}_path-help" class="form-text">{{ __('monitoring.checks.path_help') }}</div>
        <x-field-error field="path" />
    </div>
</div>

<details class="mt-3" @if ($errors->hasAny(['expected_status_min', 'expected_status_max', 'keyword', 'timeout_seconds'])) open @endif>
    <summary class="small text-primary">{{ __('monitoring.checks.advanced') }}</summary>
    <div class="row g-3 mt-0">
        <div class="col-6 col-md-3">
            <label for="{{ $prefix }}_status_min" class="form-label">{{ __('monitoring.checks.status_min_label') }}</label>
            <input type="number" name="expected_status_min" id="{{ $prefix }}_status_min" min="100" max="599" class="form-control @error('expected_status_min') is-invalid @enderror"
                   value="{{ old('expected_status_min', $check->expected_status_min ?? 200) }}" @error('expected_status_min') aria-invalid="true" aria-describedby="expected_status_min-error" @enderror>
            <x-field-error field="expected_status_min" />
        </div>
        <div class="col-6 col-md-3">
            <label for="{{ $prefix }}_status_max" class="form-label">{{ __('monitoring.checks.status_max_label') }}</label>
            <input type="number" name="expected_status_max" id="{{ $prefix }}_status_max" min="100" max="599" class="form-control @error('expected_status_max') is-invalid @enderror"
                   value="{{ old('expected_status_max', $check->expected_status_max ?? 299) }}" @error('expected_status_max') aria-invalid="true" aria-describedby="expected_status_max-error" @enderror>
            <x-field-error field="expected_status_max" />
        </div>
        <div class="col-6 col-md-3">
            <label for="{{ $prefix }}_timeout" class="form-label">{{ __('monitoring.checks.timeout_label') }}</label>
            <input type="number" name="timeout_seconds" id="{{ $prefix }}_timeout" min="3" max="15" class="form-control @error('timeout_seconds') is-invalid @enderror"
                   value="{{ old('timeout_seconds', $check->timeout_seconds ?? 10) }}" @error('timeout_seconds') aria-invalid="true" aria-describedby="timeout_seconds-error" @enderror>
            <x-field-error field="timeout_seconds" />
        </div>
        <div class="col-12 col-md-9">
            <label for="{{ $prefix }}_keyword" class="form-label">{{ __('monitoring.checks.keyword_label') }}</label>
            <input type="text" name="keyword" id="{{ $prefix }}_keyword" maxlength="255" class="form-control @error('keyword') is-invalid @enderror"
                   value="{{ old('keyword', $check->keyword) }}" aria-describedby="{{ $prefix }}_keyword-help @error('keyword') keyword-error @enderror" @error('keyword') aria-invalid="true" @enderror>
            <div id="{{ $prefix }}_keyword-help" class="form-text">{{ __('monitoring.checks.keyword_help') }}</div>
            <x-field-error field="keyword" />
        </div>
    </div>
</details>
