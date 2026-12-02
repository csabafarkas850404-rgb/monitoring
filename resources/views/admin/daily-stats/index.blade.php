@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.daily_stats.what')" :how="__('admin.help.daily_stats.how')" :when="__('admin.help.daily_stats.when')" />

        @if($invalidDateFilter)
            <div class="alert alert-warning" role="alert">{{ __('admin.daily_stats.invalid_date') }}</div>
        @endif

        <div class="card mb-4">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($mode === 'relative') active @endif" id="relative-tab" data-bs-toggle="tab" data-bs-target="#relative-pane" type="button" role="tab">
                            {{ __('admin.daily_stats.tab_relative') }}
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($mode === 'range') active @endif" id="range-tab" data-bs-toggle="tab" data-bs-target="#range-pane" type="button" role="tab">
                            {{ __('admin.daily_stats.tab_range') }}
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($mode === 'day') active @endif" id="day-tab" data-bs-toggle="tab" data-bs-target="#day-pane" type="button" role="tab">
                            {{ __('admin.daily_stats.tab_day') }}
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane fade @if($mode === 'relative') show active @endif" id="relative-pane" role="tabpanel">
                        <form method="GET" action="{{ route('admin.daily-stats.index') }}" class="row g-3 align-items-end">
                            <input type="hidden" name="mode" value="relative">
                            <div class="col-md-3">
                                <x-input-label for="amount" class="form-label">{{ __('admin.daily_stats.amount_label') }}</x-input-label>
                                <input type="number" name="amount" id="amount" class="form-control" min="1" value="{{ $amount }}">
                            </div>
                            <div class="col-md-3">
                                <x-input-label for="unit" class="form-label">{{ __('admin.daily_stats.unit_label') }}</x-input-label>
                                <select name="unit" id="unit" class="form-select">
                                    @foreach (\App\Services\TransactionAnalyticsService::UNITS as $unitOption)
                                        <option value="{{ $unitOption }}" @selected($unitOption === $unit && $mode === 'relative')>
                                            {{ __('admin.transactions.unit_options.'.$unitOption) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">{{ __('admin.daily_stats.filter_button') }}</button>
                            </div>
                        </form>
                        <p class="text-muted small mt-2 mb-0">{{ __('admin.daily_stats.tab_relative_note') }}</p>
                    </div>

                    <div class="tab-pane fade @if($mode === 'range') show active @endif" id="range-pane" role="tabpanel">
                        <form method="GET" action="{{ route('admin.daily-stats.index') }}" class="row g-3 align-items-end">
                            <input type="hidden" name="mode" value="range">
                            <div class="col-md-3">
                                <x-input-label for="from" class="form-label">{{ __('admin.daily_stats.from_label') }}</x-input-label>
                                <input type="date" name="from" id="from" class="form-control" value="{{ $rangeFrom }}" max="{{ now()->toDateString() }}">
                            </div>
                            <div class="col-md-3">
                                <x-input-label for="to" class="form-label">{{ __('admin.daily_stats.to_label') }}</x-input-label>
                                <input type="date" name="to" id="to" class="form-control" value="{{ $rangeTo }}" max="{{ now()->toDateString() }}">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">{{ __('admin.daily_stats.filter_button') }}</button>
                            </div>
                        </form>
                        <p class="text-muted small mt-2 mb-0">{{ __('admin.daily_stats.tab_range_note') }}</p>
                    </div>

                    <div class="tab-pane fade @if($mode === 'day') show active @endif" id="day-pane" role="tabpanel">
                        <form method="GET" action="{{ route('admin.daily-stats.index') }}" class="row g-3 align-items-end">
                            <input type="hidden" name="mode" value="day">
                            <div class="col-md-3">
                                <x-input-label for="date" class="form-label">{{ __('admin.daily_digest.date_label') }}</x-input-label>
                                <input type="date" name="date" id="date" class="form-control" value="{{ $day }}" max="{{ now()->toDateString() }}">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">{{ __('admin.daily_stats.filter_button') }}</button>
                            </div>
                        </form>
                        <p class="text-muted small mt-2 mb-0">{{ __('admin.daily_stats.tab_day_note') }}</p>
                        @if($mode === 'day' && $dayIsOlderThanTtl)
                            <div class="alert alert-warning small mt-2 mb-0">{{ __('admin.daily_digest.ttl_warning') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">{{ __('admin.daily_stats.summary_title') }}</div>
            <div class="card-body">
                <div class="row text-center g-3">
                    <div class="col-6 col-md-3">
                        <div class="fs-4">{{ number_format($summary['new_registrations'], 0, ',', ' ') }}</div>
                        <div class="text-muted small">{{ __('admin.daily_stats.new_registrations') }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="fs-4">{{ number_format($summary['login_count'], 0, ',', ' ') }}</div>
                        <div class="text-muted small">
                            {{ __('admin.daily_stats.logins') }}
                            ({{ __('admin.daily_stats.unique_users', ['count' => number_format($summary['unique_login_users'], 0, ',', ' ')]) }})
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="fs-4">{{ number_format($summary['matches_count'], 0, ',', ' ') }}</div>
                        <div class="text-muted small">{{ __('admin.daily_stats.matches_count') }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="fs-4">{{ number_format($summary['account_deletions'], 0, ',', ' ') }}</div>
                        <div class="text-muted small">{{ __('admin.daily_stats.account_deletions') }}</div>
                    </div>
                </div>

                <hr>

                <p class="text-muted small mb-1">{{ __('admin.daily_stats.payments') }}</p>
                <x-admin-payments-by-currency :data="$summary['payments_by_currency']" />

                <p class="text-muted small mt-3 mb-0">
                    @if($touchesToday)
                        {{ __('admin.daily_stats.live_note') }}
                    @endif
                    {{ __('admin.daily_stats.dedup_note') }}
                </p>
            </div>
        </div>

        @if($mode === 'day')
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
            @endphp

            {{-- Ezek a mezők (fizetés-státusz bontás, előfizetések,
                 visszatérítések) KIZÁRÓLAG az "Adott nap" fülnél léteznek -
                 lásd App\Services\DailyDigestService::forDate() docblockja,
                 miért nincsenek benne a relatív/tartomány összesítőben. --}}
            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header">{{ __('admin.daily_digest.payments_title') }}</div>
                        <div class="card-body">
                            @if(empty($summary['payment_status_counts']))
                                <p class="mb-0 text-muted">{{ __('admin.transactions.no_data') }}</p>
                            @else
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                        @foreach ($summary['payment_status_counts'] as $status => $count)
                                            <tr>
                                                <td>
                                                    <span class="badge {{ $statusBadgeClasses[$status] ?? 'bg-secondary' }}">
                                                        {{ $statusLabels[$status] ?? $statusLabels['unknown'] }}
                                                    </span>
                                                </td>
                                                <td class="text-end">{{ number_format($count, 0, ',', ' ') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header">{{ __('admin.daily_digest.activity_title') }}</div>
                        <div class="card-body">
                            <table class="table table-sm align-middle mb-0">
                                <tbody>
                                    <tr>
                                        <td>{{ __('admin.daily_digest.new_subscriptions') }}</td>
                                        <td class="text-end">{{ number_format($summary['new_subscriptions'], 0, ',', ' ') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">{{ __('admin.daily_digest.refunds_title') }}</div>
                <div class="card-body">
                    @if($summary['refund_count'] === 0)
                        <p class="mb-0 text-muted">{{ __('admin.daily_digest.no_refunds') }}</p>
                    @else
                        <div class="row">
                            <div class="col-md-4">
                                <p class="text-muted small mb-1">{{ __('admin.daily_digest.refund_count') }}</p>
                                <p class="fs-4">{{ number_format($summary['refund_count'], 0, ',', ' ') }}</p>
                            </div>
                            <div class="col-md-4">
                                <p class="text-muted small mb-1">{{ __('admin.daily_digest.refunds_by_rule_code_title') }}</p>
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                        @foreach ($summary['refunds_by_rule_code'] as $ruleCode => $count)
                                            <tr>
                                                <td><code class="small">{{ $ruleCode }}</code></td>
                                                <td class="text-end">{{ number_format($count, 0, ',', ' ') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="col-md-4">
                                <p class="text-muted small mb-1">{{ __('admin.daily_digest.refund_volume_title') }}</p>
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                        @foreach ($summary['refund_volume_by_currency'] as $currency => $volume)
                                            <tr>
                                                <td>{{ $currency }}</td>
                                                <td class="text-end">{{ number_format($volume, 0, ',', ' ') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.nav.daily_stats') }}</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.daily_stats.date') }}</th>
                        <th scope="col">{{ __('admin.daily_stats.new_registrations') }}</th>
                        <th scope="col">{{ __('admin.daily_stats.logins') }}</th>
                        <th scope="col">{{ __('admin.daily_stats.matches_count') }}</th>
                        <th scope="col">{{ __('admin.daily_stats.account_deletions') }}</th>
                        <th scope="col">{{ __('admin.daily_stats.payments') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($stats as $stat)
                        <tr>
                            <td>{{ $stat->date }}</td>
                            <td class="text-end">{{ number_format($stat->new_registrations, 0, ',', ' ') }}</td>
                            <td class="text-end">
                                {{ number_format($stat->login_count, 0, ',', ' ') }}
                                <span class="text-muted small">({{ __('admin.daily_stats.unique_users', ['count' => number_format($stat->unique_login_users, 0, ',', ' ')]) }})</span>
                            </td>
                            <td class="text-end">{{ number_format($stat->matches_count, 0, ',', ' ') }}</td>
                            <td class="text-end">{{ number_format($stat->account_deletions, 0, ',', ' ') }}</td>
                            <td>
                                <x-admin-payments-by-currency :data="$stat->payments_by_currency ?? []" badge-class="bg-success d-block d-md-inline-block mb-1" />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">{{ __('admin.daily_stats.empty') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($stats->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $stats->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
@endsection
