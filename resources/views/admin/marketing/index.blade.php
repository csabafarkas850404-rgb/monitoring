@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.marketing.what')" :how="__('admin.help.marketing.how')" :when="__('admin.help.marketing.when')" />

        <form method="GET" action="{{ route('admin.marketing.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label for="marketing-days" class="form-label mb-1">{{ __('admin.marketing.period') }}</label>
                <select name="days" id="marketing-days" class="form-select" onchange="this.form.submit()">
                    @foreach ($periods as $period)
                        <option value="{{ $period }}" @selected($days === $period)>{{ $period === 0 ? __('admin.marketing.all_time') : __('admin.marketing.last_days', ['days' => $period]) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><noscript><button type="submit" class="btn btn-primary">{{ __('admin.marketing.show') }}</button></noscript></div>
        </form>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('admin.marketing.signups') }}</div><div class="fs-3 fw-semibold">{{ $totalSignups }}</div></div></div></div>
            <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('admin.marketing.paying') }}</div><div class="fs-3 fw-semibold">{{ $totalPaying }}</div></div></div></div>
            <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('admin.marketing.conversion') }}</div><div class="fs-3 fw-semibold">{{ $totalSignups > 0 ? number_format($totalPaying / $totalSignups * 100, 1) : '0.0' }}%</div></div></div></div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.marketing.source') }}</th>
                            <th scope="col">{{ __('admin.marketing.medium') }}</th>
                            <th scope="col">{{ __('admin.marketing.campaign') }}</th>
                            <th scope="col" class="text-end">{{ __('admin.marketing.signups') }}</th>
                            <th scope="col" class="text-end">{{ __('admin.marketing.paying') }}</th>
                            <th scope="col" class="text-end">{{ __('admin.marketing.conversion') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td><code>{{ $row->source }}</code></td>
                                <td>{{ $row->medium ?? '–' }}</td>
                                <td>{{ $row->campaign ?? '–' }}</td>
                                <td class="text-end">{{ $row->signups }}</td>
                                <td class="text-end">{{ $row->paying }}</td>
                                <td class="text-end">{{ number_format($row->paying / $row->signups * 100, 1) }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-body-secondary py-4">{{ __('admin.marketing.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($truncated)
            <div class="alert alert-info mt-3 mb-0" role="status">{{ __('admin.marketing.truncated', ['max' => \App\Domain\Monitoring\Services\MarketingAttributionReport::MAX_ROWS]) }}</div>
        @endif
    </div>
@endsection
