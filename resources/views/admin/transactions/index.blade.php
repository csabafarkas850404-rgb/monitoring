@extends('layouts.app')

@section('content')
@php
    $statusLabels = __('admin.transactions.status_labels');
    $statusBadgeClasses = [
        'pending' => 'bg-warning text-dark',
        'succeeded' => 'bg-success',
        'failed' => 'bg-danger',
        'canceled' => 'bg-secondary',
        'refunded' => 'bg-info text-dark',
        'disputed' => 'bg-danger',
    ];
    $chartData = [
        'labels' => $result['chart']['labels'],
        'succeeded' => $result['chart']['succeeded'],
        'failed' => $result['chart']['failed'],
        'other' => $result['chart']['other'],
    ];
    $chartI18n = [
        'succeeded' => __('admin.transactions.chart_succeeded'),
        'failed' => __('admin.transactions.chart_failed'),
        'other' => __('admin.transactions.chart_other'),
    ];
@endphp
<div class="container">
    <x-admin-help :what="__('admin.help.transactions.what')" :how="__('admin.help.transactions.how')" :when="__('admin.help.transactions.when')" />

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.transactions.filter_title') }}</div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.transactions.index') }}" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <x-input-label for="amount" class="form-label">{{ __('admin.transactions.amount_field_label') }}</x-input-label>
                    <input type="number" name="amount" id="amount" class="form-control" min="1" value="{{ $amount }}">
                </div>
                <div class="col-md-2">
                    <x-input-label for="unit" class="form-label">{{ __('admin.transactions.unit_label') }}</x-input-label>
                    <select name="unit" id="unit" class="form-select">
                        @foreach (\App\Services\TransactionAnalyticsService::UNITS as $unitOption)
                            <option value="{{ $unitOption }}" @selected($unitOption === $unit)>
                                {{ __('admin.transactions.unit_options.'.$unitOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <x-input-label for="email" class="form-label">{{ __('admin.transactions.email_label') }}</x-input-label>
                    <input type="text" name="email" id="email" class="form-control" value="{{ $email }}"
                           placeholder="{{ __('admin.transactions.email_placeholder') }}">
                </div>
                <div class="col-md-2">
                    <x-input-label for="currency" class="form-label">{{ __('admin.transactions.currency_label') }}</x-input-label>
                    <select name="currency" id="currency" class="form-select">
                        <option value="">{{ __('admin.transactions.currency_all') }}</option>
                        @foreach ($currencies as $currencyOption)
                            <option value="{{ $currencyOption }}" @selected(strtoupper($currency ?? '') === $currencyOption)>
                                {{ $currencyOption }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.transactions.filter_button') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if($result['user_not_found'])
        <div class="alert alert-warning">{{ __('admin.transactions.user_not_found') }}</div>
    @endif

    @if($result['window_clamped'])
        <div class="alert alert-info">{{ __('admin.transactions.window_clamped', ['days' => \App\Services\TransactionAnalyticsService::MAX_WINDOW_DAYS]) }}</div>
    @endif

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.transactions.chart_title') }}</div>
        <div class="card-body">
            @if($result['total_scanned'] === 0)
                <p class="mb-0 text-muted">{{ __('admin.transactions.no_data') }}</p>
            @else
                <canvas id="transactions-chart"
                        data-chart="{{ json_encode($chartData) }}"
                        data-i18n="{{ json_encode($chartI18n) }}"
                        height="90"></canvas>
            @endif
        </div>
    </div>

    @if($result['total_scanned'] > 0)
        {{-- A fenti (Chart.js) vonaldiagram melletti 2. és 3. chart -
             ugyanazokat az adatokat (státusz-eloszlás, pénznemenkénti
             összérték) mutatják, mint korábban a két táblázat mutatta,
             csak a projekt már meglévő, JS-mentes chart-komponenseivel
             (lásd /admin dashboard 3 chart-os mintáját) - a táblázatok
             ezért el is tűntek, nem duplikálják ugyanazt az adatot. --}}
        <div class="row">
            <div class="col-lg-6 mb-4">
                <x-admin-bar-chart :title="__('admin.transactions.volume_chart_title')" :chart="$volumeChart" :display-values="$volumeDisplayValues" />
            </div>
            <div class="col-lg-6 mb-4">
                <x-admin-breakdown-chart :title="__('admin.transactions.status_breakdown_title')" :rows="$statusBreakdown" />
            </div>
        </div>

        <div class="card">
            <div class="card-header">{{ __('admin.transactions.recent_title') }}</div>
            <div class="card-body">
                @if($result['truncated'])
                    <div class="alert alert-info small">
                        {{ __('admin.transactions.recent_truncated', ['total' => $result['total_scanned'], 'limit' => count($result['items'])]) }}
                    </div>
                @endif
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.transactions.date') }}</th>
                                <th scope="col">{{ __('admin.transactions.user_id_label') }}</th>
                                <th scope="col">{{ __('admin.transactions.type_label') }}</th>
                                <th scope="col">{{ __('admin.transactions.amount_label') }}</th>
                                <th scope="col">{{ __('admin.transactions.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['items'] as $item)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($item['created_at'])->format('Y.m.d. H:i:s') }}</td>
                                    <td>{{ $item['user_id'] }}</td>
                                    <td>{{ $item['type'] ?? '-' }}</td>
                                    <td>{{ $item['amount'] !== null ? number_format($item['amount'], 0, ',', ' ') : '-' }} {{ $item['currency'] ? strtoupper($item['currency']) : '' }}</td>
                                    <td>
                                        <span class="badge {{ $statusBadgeClasses[$item['status']] ?? 'bg-secondary' }}">
                                            {{ $statusLabels[$item['status']] ?? $item['status'] }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>

@vite(['resources/js/admin-transactions.js'])
@endsection
