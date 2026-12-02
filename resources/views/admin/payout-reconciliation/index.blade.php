@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.payout_reconciliation.what')" :how="__('admin.help.payout_reconciliation.how')" :when="__('admin.help.payout_reconciliation.when')" />

    <h2 class="mb-4">{{ __('admin.payout_reconciliation.title') }}</h2>
    <p class="text-muted">{{ __('admin.payout_reconciliation.intro') }}</p>

    @if($stripeNotConfigured ?? false)
        <div class="alert alert-warning">{{ __('admin.payout_reconciliation.stripe_not_configured') }}</div>
    @elseif($error ?? null)
        <div class="alert alert-danger">{{ __('admin.payout_reconciliation.fetch_failed', ['error' => $error]) }}</div>
    @elseif($payouts->isEmpty())
        <p class="text-muted">{{ __('admin.payout_reconciliation.no_payouts') }}</p>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.payout_reconciliation.id') }}</th>
                            <th scope="col">{{ __('admin.payout_reconciliation.created') }}</th>
                            <th scope="col">{{ __('admin.payout_reconciliation.arrival_date') }}</th>
                            <th scope="col">{{ __('admin.payout_reconciliation.amount') }}</th>
                            <th scope="col">{{ __('admin.payout_reconciliation.status') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payouts as $payout)
                            <tr>
                                <td><code>{{ $payout->id }}</code></td>
                                <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($payout->created)->format('Y.m.d. H:i') }}</td>
                                <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($payout->arrival_date)->format('Y.m.d.') }}</td>
                                <td>{{ app(\App\Services\LocalizedPriceService::class)->formatAmount($payout->amount, $payout->currency) }}</td>
                                <td>
                                    <span class="badge {{ $payout->status === 'paid' ? 'bg-success' : ($payout->status === 'failed' || $payout->status === 'canceled' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                        {{ __('admin.payout_reconciliation.status_'.$payout->status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.payout-reconciliation.show', $payout->id) }}" class="btn btn-sm btn-outline-primary">
                                        {{ __('admin.payout_reconciliation.view') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($hasMore)
            <div class="mt-3">
                <a href="{{ route('admin.payout-reconciliation.index', ['starting_after' => $payouts->last()->id]) }}" class="btn btn-outline-secondary">
                    {{ __('admin.payout_reconciliation.next_page') }}
                </a>
            </div>
        @endif
    @endif
</div>
@endsection
