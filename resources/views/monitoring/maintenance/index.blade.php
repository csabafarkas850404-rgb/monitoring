@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header class="page-header--spacious" :title="__('monitoring.maintenance.title')" :description="__('monitoring.maintenance.description')" />

    <p class="small"><a href="{{ route('monitors.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left" aria-hidden="true"></i> {{ __('monitoring.detail.back') }}</a></p>

    <section class="card mb-4" aria-labelledby="new-window-title">
        <div class="card-body">
            <h2 id="new-window-title" class="h5 text-primary">{{ __('monitoring.maintenance.new_title') }}</h2>
            <p class="small text-body-secondary">{{ __('monitoring.maintenance.new_help', ['timezone' => $timezone]) }}</p>
            <form method="POST" action="{{ route('maintenance.store') }}" class="row g-3">
                @csrf
                <div class="col-12 col-md-6">
                    <x-input-label for="monitor_id" class="form-label">{{ __('monitoring.maintenance.monitor_label') }}</x-input-label>
                    <select name="monitor_id" id="monitor_id" class="form-select @error('monitor_id') is-invalid @enderror">
                        <option value="">{{ __('monitoring.maintenance.all_monitors') }}</option>
                        @foreach ($monitors as $monitor)
                            <option value="{{ $monitor->id }}" @selected((string) old('monitor_id') === (string) $monitor->id)>{{ $monitor->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error field="monitor_id" />
                </div>
                <div class="col-12 col-md-6">
                    <x-input-label for="title" class="form-label">{{ __('monitoring.maintenance.title_label') }}</x-input-label>
                    <input type="text" name="title" id="title" maxlength="120" class="form-control @error('title') is-invalid @enderror" value="{{ old('title') }}">
                    <x-field-error field="title" />
                </div>
                <div class="col-12 col-md-6">
                    <x-input-label for="starts_at" class="form-label" required>{{ __('monitoring.maintenance.starts_label') }}</x-input-label>
                    <input type="datetime-local" name="starts_at" id="starts_at" class="form-control @error('starts_at') is-invalid @enderror" value="{{ old('starts_at') }}" required>
                    <x-field-error field="starts_at" />
                </div>
                <div class="col-12 col-md-6">
                    <x-input-label for="ends_at" class="form-label" required>{{ __('monitoring.maintenance.ends_label') }}</x-input-label>
                    <input type="datetime-local" name="ends_at" id="ends_at" class="form-control @error('ends_at') is-invalid @enderror" value="{{ old('ends_at') }}" required>
                    <x-field-error field="ends_at" />
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">{{ __('monitoring.maintenance.save') }}</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="windows-title">
        <div class="card-body">
            <h2 id="windows-title" class="h5 text-primary">{{ __('monitoring.maintenance.list_title') }}</h2>
            @if ($windows->isEmpty())
                <p class="mb-0 text-body-secondary">{{ __('monitoring.maintenance.none') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">{{ __('monitoring.maintenance.col_scope') }}</th>
                                <th scope="col">{{ __('monitoring.maintenance.col_period') }}</th>
                                <th scope="col">{{ __('monitoring.maintenance.col_state') }}</th>
                                <th scope="col"><span class="visually-hidden">{{ __('monitoring.dashboard.col_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($windows as $window)
                                <tr>
                                    <td>
                                        <span class="fw-semibold">{{ $window->monitor?->name ?? __('monitoring.maintenance.all_monitors') }}</span>
                                        @if ($window->title)
                                            <div class="small text-body-secondary">{{ $window->title }}</div>
                                        @endif
                                    </td>
                                    <td class="small">{{ \App\Support\LocalTime::of($window->starts_at, $timezone)->format('Y-m-d H:i') }} &ndash; {{ \App\Support\LocalTime::of($window->ends_at, $timezone)->format('Y-m-d H:i') }}</td>
                                    <td>
                                        @if ($window->isActive())
                                            <span class="badge text-bg-info"><i class="bi bi-tools" aria-hidden="true"></i> {{ __('monitoring.maintenance.state_active') }}</span>
                                        @elseif ($window->starts_at->isFuture())
                                            <span class="badge text-bg-light border">{{ __('monitoring.maintenance.state_upcoming') }}</span>
                                        @else
                                            <span class="badge text-bg-secondary">{{ __('monitoring.maintenance.state_past') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('maintenance.destroy', $window) }}" data-confirm="{{ __('monitoring.maintenance.delete_confirm') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('monitoring.detail.delete') }}">
                                                <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.detail.delete') }}</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
