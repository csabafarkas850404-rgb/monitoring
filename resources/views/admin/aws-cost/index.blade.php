@extends('layouts.app')

@php
    $money = fn (float $amount): string => \Illuminate\Support\Number::currency($amount, $cost['unit'] ?? 'USD', app()->getLocale());
    $monthLabel = fn (\Carbon\CarbonImmutable $value): string => $value->translatedFormat('Y. F');

    // A beállítás-kártya akkor kell, ha a lekérdezés ki van kapcsolva, vagy az
    // előbbi gombnyomásra indított lekérdezés hibázott (a hiba flash üzenet).
    $showSetup = ! $enabled || session()->has('error');
@endphp

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.aws_cost.what')" :how="__('admin.help.aws_cost.how')" :when="__('admin.help.aws_cost.when')" />

        @if (! $enabled)
            <div class="alert alert-warning">
                <i class="bi bi-plug"></i> {{ __('aws-cost.setup.disabled') }}
                <a href="#aws-cost-setup" class="alert-link">{{ __('aws-cost.setup.title') }} ↓</a>
            </div>
        @endif

        <div class="card mb-4">
            <div class="card-header">{{ __('aws-cost.month_title') }}</div>
            <div class="card-body">
                <form method="GET" action="{{ route('admin.aws-cost.index') }}" class="row g-3 align-items-end">
                    <div class="col-sm-6 col-md-4">
                        <x-input-label for="month" class="form-label">{{ __('aws-cost.month_label') }}</x-input-label>
                        <select name="month" id="month" class="form-select">
                            @foreach ($months as $option)
                                <option value="{{ $option->format('Y-m') }}" @selected($option->isSameMonth($month))>{{ $monthLabel($option) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">{{ __('aws-cost.show') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-12 col-xl-7">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2">
                        <span><i class="bi bi-cloud"></i> {{ __('aws-cost.cost_title') }} · {{ $monthLabel($month) }}</span>
                        @if ($cost !== null && $cost['estimated'])
                            <span class="badge text-bg-warning" title="{{ __('aws-cost.estimated_hint') }}">{{ __('aws-cost.estimated') }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if (! $enabled)
                            <p class="text-muted mb-0">{{ __('aws-cost.not_available') }}</p>
                        @else
                            @if ($cost === null)
                                <p class="text-muted">{{ __('aws-cost.not_fetched') }}</p>
                            @else
                                @php
                                    $fetchedAt = \Carbon\CarbonImmutable::parse($cost['fetched_at'])->timezone(config('app.timezone'));
                                @endphp
                                <p class="display-6 mb-1">{{ $money($cost['total']) }}</p>
                                <p class="text-muted small mb-3">
                                    {{ __('aws-cost.fetched_at', ['time' => $fetchedAt->format('Y.m.d. H:i:s'), 'ago' => $fetchedAt->diffForHumans()]) }}
                                </p>

                                @if (count($cost['services']) === 0)
                                    <p class="text-muted">{{ __('aws-cost.no_services') }}</p>
                                @else
                                    <div class="table-responsive mb-2">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th scope="col">{{ __('aws-cost.service') }}</th>
                                                    <th scope="col" class="text-end">{{ __('aws-cost.amount') }}</th>
                                                    <th scope="col" class="text-end">{{ __('aws-cost.share') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($cost['services'] as $service)
                                                    <tr>
                                                        <td class="text-break">{{ $service['service'] }}</td>
                                                        <td class="text-end text-nowrap">{{ $money($service['amount']) }}</td>
                                                        <td class="text-end text-nowrap" style="min-width: 8rem;">
                                                            <div class="d-flex align-items-center justify-content-end gap-2">
                                                                <div class="progress flex-grow-1" style="height: .5rem;" role="progressbar" aria-label="{{ $service['service'] }}" aria-valuenow="{{ $service['share'] }}" aria-valuemin="0" aria-valuemax="100">
                                                                    <div class="progress-bar" style="width: {{ $service['share'] }}%"></div>
                                                                </div>
                                                                <span class="small text-muted">{{ \Illuminate\Support\Number::format($service['share'], precision: 1) }}%</span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if ($cost['hidden_services'] > 0)
                                        <p class="text-muted small mb-2">{{ __('aws-cost.hidden_services', ['count' => $cost['hidden_services']]) }}</p>
                                    @endif
                                @endif
                            @endif

                            <form method="POST" action="{{ route('admin.aws-cost.refresh') }}" class="mt-3" onsubmit="return confirm(@js(__('aws-cost.confirm')))">
                                @csrf
                                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                                <button type="submit" class="btn btn-outline-primary">
                                    <i class="bi bi-cloud-arrow-down"></i> {{ $cost === null ? __('aws-cost.fetch_button') : __('aws-cost.refresh_button') }}
                                </button>
                                <p class="text-muted small mt-2 mb-0">{{ __('aws-cost.paid_note') }}</p>
                            </form>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="card h-100">
                    <div class="card-header">
                        <i class="bi bi-cash-coin"></i> {{ __('aws-cost.revenue_title') }} · {{ $monthLabel($month) }}
                    </div>
                    <div class="card-body">
                        @forelse ($revenue as $row)
                            <div class="d-flex justify-content-between align-items-baseline gap-2 border-bottom py-2">
                                <span class="fs-4">{{ $row['formatted'] }}</span>
                                <span class="text-muted small">{{ __('aws-cost.revenue_payments', ['count' => $row['count']]) }}</span>
                            </div>
                        @empty
                            <p class="text-muted mb-0">{{ __('aws-cost.revenue_none') }}</p>
                        @endforelse

                        <p class="text-muted small mt-3 mb-2">{{ __('aws-cost.revenue_note') }}</p>
                        <a href="{{ route('admin.transactions.index') }}" class="small">
                            <i class="bi bi-graph-up"></i> {{ __('aws-cost.revenue_transactions_link') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        @if ($showSetup)
            <div class="card mb-4" id="aws-cost-setup">
                <div class="card-header py-3">
                    <h5 class="mb-0 text-primary-emphasis"><i class="bi bi-gear"></i> {{ __('aws-cost.setup.title') }}</h5>
                </div>
                <div class="card-body">
                    <p>{{ __('aws-cost.setup.steps_intro') }}</p>
<pre class="bg-body-tertiary p-3 rounded small"><code>AWS_COST_EXPLORER_ENABLED=true
AWS_COST_EXPLORER_REGION=us-east-1
# Lokálisan (élesben hagyd üresen: ECS task role):
AWS_COST_EXPLORER_KEY=
AWS_COST_EXPLORER_SECRET=
# Opcionális, ha a fiókban más projekt is fut (aktivált cost allocation tag):
# AWS_COST_EXPLORER_TAG_KEY=Project
# AWS_COST_EXPLORER_TAG_VALUE={{ config('app.slug') }}</code></pre>

                    <p>{{ __('aws-cost.setup.iam_intro') }}</p>
<pre class="bg-body-tertiary p-3 rounded small"><code>{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Action": ["ce:GetCostAndUsage", "ce:GetDimensionValues"], "Resource": "*" }
  ]
}</code></pre>

                    <p class="text-muted small mb-0">
                        {{ __('aws-cost.setup.credentials_note') }}
                        @if (\App\Support\AdminNav::userCanAccessGate(auth()->user(), 'superadmin'))
                            <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('aws-cost.setup.docs_link') }}</a>
                        @endif
                    </p>
                </div>
            </div>
        @endif
    </div>
@endsection
