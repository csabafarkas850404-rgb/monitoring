@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.payout_reconciliation.what')" :how="__('admin.help.payout_reconciliation.how')" :when="__('admin.help.payout_reconciliation.when')" />

    <a href="{{ route('admin.payout-reconciliation.index') }}" class="mb-3 d-inline-block">&larr; {{ __('admin.payout_reconciliation.back_to_list') }}</a>

    <h2 class="mb-4"><code>{{ $payout->id }}</code></h2>

    @php
        $priceService = app(\App\Services\LocalizedPriceService::class);
    @endphp

    <div class="card mb-4">
        <div class="card-body">
            <div class="row row-cols-2 row-cols-md-4 g-3">
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.amount') }}</div>
                    <div class="fw-semibold">{{ $priceService->formatAmount($payout->amount, $payout->currency) }}</div>
                </div>
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.status') }}</div>
                    <div class="fw-semibold">{{ __('admin.payout_reconciliation.status_'.$payout->status) }}</div>
                </div>
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.created') }}</div>
                    <div class="fw-semibold">{{ \Illuminate\Support\Carbon::createFromTimestamp($payout->created)->format('Y.m.d. H:i') }}</div>
                </div>
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.arrival_date') }}</div>
                    <div class="fw-semibold">{{ \Illuminate\Support\Carbon::createFromTimestamp($payout->arrival_date)->format('Y.m.d.') }}</div>
                </div>
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.method') }}</div>
                    <div class="fw-semibold">{{ $payout->method }}</div>
                </div>
                <div>
                    <div class="text-muted small">{{ __('admin.payout_reconciliation.automatic') }}</div>
                    <div class="fw-semibold">{{ $payout->automatic ? '✓' : '-' }}</div>
                </div>
                @if($payout->statement_descriptor)
                    <div>
                        <div class="text-muted small">{{ __('admin.payout_reconciliation.statement_descriptor') }}</div>
                        <div class="fw-semibold">{{ $payout->statement_descriptor }}</div>
                    </div>
                @endif
                @if($payout->description)
                    <div>
                        <div class="text-muted small">{{ __('admin.payout_reconciliation.description') }}</div>
                        <div class="fw-semibold">{{ $payout->description }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="alert {{ $net_matches_payout ? 'alert-success' : 'alert-danger' }}">
        {{ $net_matches_payout ? __('admin.payout_reconciliation.discrepancy_ok') : __('admin.payout_reconciliation.discrepancy_mismatch') }}
    </div>

    <div class="alert {{ $unmatched_count === 0 ? 'alert-success' : 'alert-danger' }}">
        {{ $unmatched_count === 0 ? __('admin.payout_reconciliation.unmatched_ok') : __('admin.payout_reconciliation.unmatched_warning', ['count' => $unmatched_count]) }}
    </div>

    <div class="card">
        <div class="card-header">{{ __('admin.payout_reconciliation.transactions_title') }}</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.payout_reconciliation.date') }}</th>
                        <th scope="col">{{ __('admin.payout_reconciliation.type') }}</th>
                        <th scope="col">{{ __('admin.payout_reconciliation.description') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.payout_reconciliation.gross') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.payout_reconciliation.fee') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.payout_reconciliation.net') }}</th>
                        <th scope="col">{{ __('admin.payout_reconciliation.payment_intent') }}</th>
                        <th scope="col">{{ __('admin.payout_reconciliation.invoice') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($row['created_at'])->format('Y.m.d. H:i') }}</td>
                            <td><code>{{ $row['type'] }}</code></td>
                            <td class="text-break">{{ $row['description'] }}</td>
                            <td class="text-end">{{ $priceService->formatAmount($row['amount'], $row['currency']) }}</td>
                            <td class="text-end">{{ $priceService->formatAmount($row['fee'], $row['currency']) }}</td>
                            <td class="text-end">{{ $priceService->formatAmount($row['net'], $row['currency']) }}</td>
                            <td>
                                @if($row['payment_intent_id'])
                                    <code>{{ $row['payment_intent_id'] }}</code>
                                @else
                                    {{ __('admin.payout_reconciliation.no_payment_intent') }}
                                @endif
                            </td>
                            <td>
                                @if(! $row['payment_intent_id'])
                                    {{ __('admin.payout_reconciliation.no_payment_intent') }}
                                @elseif($row['invoice'])
                                    #{{ $row['invoice']->id }} ({{ $row['invoice']->invoice_number ?? $row['invoice']->status->value }})
                                @else
                                    <span class="badge bg-danger">{{ __('admin.payout_reconciliation.invoice_missing') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="3"></td>
                        <td class="text-end">{{ $priceService->formatAmount($totals['gross'], $payout->currency) }}</td>
                        <td class="text-end">{{ $priceService->formatAmount($totals['fee'], $payout->currency) }}</td>
                        <td class="text-end">{{ $priceService->formatAmount($totals['net'], $payout->currency) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
