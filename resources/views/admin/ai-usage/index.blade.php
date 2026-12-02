@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.ai_usage.what')" :how="__('admin.help.ai_usage.how')" :when="__('admin.help.ai_usage.when')" />

        <div class="card mb-4">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.ai_usage.current_month_title', ['month' => \Carbon\CarbonImmutable::now()->format('Y. m.')]) }}</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                    <span>{{ __('admin.ai_usage.used_of_budget', ['used' => number_format($usedTokens), 'budget' => number_format($budget)]) }}</span>
                    <span class="fw-semibold">{{ $usedPercent }}%</span>
                </div>
                <div class="progress" style="height: 1.25rem;" role="progressbar" aria-valuenow="{{ $usedPercent }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar {{ $usedPercent >= $thresholdPercent ? 'bg-danger' : 'bg-primary' }}" style="width: {{ $usedPercent }}%">
                        {{ $usedPercent }}%
                    </div>
                </div>
                @if($usedPercent >= $thresholdPercent)
                    <div class="alert alert-danger mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle"></i>
                        {{ __('admin.ai_usage.threshold_reached', ['threshold' => $thresholdPercent]) }}
                    </div>
                @endif
                <p class="text-muted small mt-3 mb-0">
                    {{ __('admin.ai_usage.threshold_note', ['threshold' => $thresholdPercent]) }}
                </p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.ai_usage.by_feature_title') }}</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.ai_usage.feature') }}</th>
                        <th scope="col">{{ __('admin.ai_usage.input_tokens') }}</th>
                        <th scope="col">{{ __('admin.ai_usage.output_tokens') }}</th>
                        <th scope="col">{{ __('admin.ai_usage.total_tokens') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($byFeature as $row)
                        <tr>
                            <td>{{ $row['feature']->label() }}</td>
                            <td>{{ number_format($row['input_tokens']) }}</td>
                            <td>{{ number_format($row['output_tokens']) }}</td>
                            <td class="fw-semibold">{{ number_format($row['total_tokens']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center py-4 text-muted">{{ __('admin.ai_usage.empty') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header py-3">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.ai_usage.monthly_trend_title') }}</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.ai_usage.month') }}</th>
                        <th scope="col">{{ __('admin.ai_usage.total_tokens') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($recentMonths as $row)
                        <tr>
                            <td>{{ $row['month']->format('Y. m.') }}</td>
                            <td>{{ number_format($row['total_tokens']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
