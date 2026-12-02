@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.reconciliation.what')" :how="__('admin.help.reconciliation.how')" :when="__('admin.help.reconciliation.when')" />

    <h2 class="mb-4">{{ __('admin.reconciliation.title') }}</h2>
    <p class="text-muted">{{ __('admin.reconciliation.intro') }}</p>

    @php
        $sections = [
            'failed_invoices' => ['label' => __('admin.reconciliation.failed_invoices'), 'desc' => __('admin.reconciliation.failed_invoices_desc'), 'detail' => 'failure_reason'],
            'stuck_pending' => ['label' => __('admin.reconciliation.stuck_pending'), 'desc' => __('admin.reconciliation.stuck_pending_desc'), 'detail' => null],
            'unarchived' => ['label' => __('admin.reconciliation.unarchived'), 'desc' => __('admin.reconciliation.unarchived_desc'), 'detail' => null],
            'unsent' => ['label' => __('admin.reconciliation.unsent'), 'desc' => __('admin.reconciliation.unsent_desc'), 'detail' => null],
            'failed_cancellations' => ['label' => __('admin.reconciliation.failed_cancellations'), 'desc' => __('admin.reconciliation.failed_cancellations_desc'), 'detail' => 'cancellation_failure_reason'],
            'failed_sends' => ['label' => __('admin.reconciliation.failed_sends'), 'desc' => __('admin.reconciliation.failed_sends_desc'), 'detail' => 'send_failure_reason'],
            'failed_partial_credit_notes' => ['label' => __('admin.reconciliation.failed_partial_credit_notes'), 'desc' => __('admin.reconciliation.failed_partial_credit_notes_desc'), 'detail' => 'failure_reason'],
            'stuck_pending_partial_credit_notes' => ['label' => __('admin.reconciliation.stuck_pending_partial_credit_notes'), 'desc' => __('admin.reconciliation.stuck_pending_partial_credit_notes_desc'), 'detail' => null],
            'amount_mismatches' => ['label' => __('admin.reconciliation.amount_mismatches'), 'desc' => __('admin.reconciliation.amount_mismatches_desc'), 'detail' => 'amount_mismatch_detail'],
            'location_evidence_mismatches' => ['label' => __('admin.reconciliation.location_evidence_mismatches'), 'desc' => __('admin.reconciliation.location_evidence_mismatches_desc'), 'detail' => 'location_evidence_detail', 'review_route' => 'admin.reconciliation.location-evidence.review'],
        ];
    @endphp

    @foreach($sections as $key => $section)
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ $section['label'] }}</span>
                <span class="badge {{ $result[$key]->isEmpty() ? 'bg-success' : 'bg-danger' }}">{{ $result[$key]->count() }}</span>
            </div>
            <div class="card-body">
                <p class="text-muted small">{{ $section['desc'] }}</p>
                @if($result[$key]->isEmpty())
                    <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('admin.reconciliation.id') }}</th>
                                    <th scope="col">{{ __('admin.reconciliation.user') }}</th>
                                    <th scope="col">{{ __('admin.reconciliation.date') }}</th>
                                    @if($section['detail'])
                                        <th scope="col">{{ __('admin.reconciliation.reason') }}</th>
                                    @endif
                                    @isset($section['review_route'])
                                        <th scope="col"><span class="visually-hidden">{{ __('admin.reconciliation.actions') }}</span></th>
                                    @endisset
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($result[$key] as $invoice)
                                    <tr>
                                        <td>#{{ $invoice->id }}</td>
                                        <td>{{ $invoice->billingAccount?->user?->email ?? '-' }}</td>
                                        <td>{{ ($invoice->issued_at ?? $invoice->created_at)->format('Y.m.d. H:i') }}</td>
                                        @if($section['detail'])
                                            <td class="text-break">{{ $invoice->{$section['detail']} }}</td>
                                        @endif
                                        @isset($section['review_route'])
                                            <td class="text-end">
                                                <form method="POST" action="{{ route($section['review_route'], $invoice->id) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('admin.reconciliation.mark_location_evidence_reviewed') }}</button>
                                                </form>
                                            </td>
                                        @endisset
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endforeach

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.undocumented_refunds') }}</span>
            <span class="badge {{ $result['undocumented_refunds']->isEmpty() ? 'bg-success' : 'bg-danger' }}">{{ $result['undocumented_refunds']->count() }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.undocumented_refunds_desc') }}</p>
            @if($result['undocumented_refunds']->isEmpty())
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.reconciliation.user') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.payment_intent') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.refund') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['undocumented_refunds'] as $refund)
                                <tr>
                                    <td>{{ $refund->user?->email ?? '#'.$refund->user_id }}</td>
                                    <td><code>{{ $refund->stripe_payment_intent_id }}</code></td>
                                    <td><code>{{ $refund->provider_refund_id }}</code> {{ $refund->amount }} {{ $refund->currency }}</td>
                                    <td>{{ $refund->created_at->format('Y.m.d. H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.failed_refunds') }}</span>
            <span class="badge {{ $result['failed_refunds']->isEmpty() ? 'bg-success' : 'bg-danger' }}">{{ $result['failed_refunds']->count() }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.failed_refunds_desc') }}</p>
            @if($result['failed_refunds']->isEmpty())
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.reconciliation.user') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.payment_intent') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.refund') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.reason') }}</th>
                                <th scope="col"><span class="visually-hidden">{{ __('admin.reconciliation.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['failed_refunds'] as $refund)
                                <tr>
                                    <td>{{ $refund->user?->email ?? '#'.$refund->user_id }}</td>
                                    <td><code>{{ $refund->stripe_payment_intent_id }}</code></td>
                                    <td><code>{{ $refund->provider_refund_id }}</code> {{ $refund->amount }} {{ $refund->currency }}</td>
                                    <td class="text-break">{{ $refund->metadata['failure_reason'] ?? '-' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.reconciliation.failed-refund.review', $refund->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('admin.reconciliation.mark_failed_refund_reviewed') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.orphaned_payments') }}</span>
            <span class="badge {{ count($result['orphaned_payments']) === 0 ? 'bg-success' : 'bg-danger' }}">{{ count($result['orphaned_payments']) }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.orphaned_payments_desc') }}</p>
            @if(count($result['orphaned_payments']) === 0)
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.reconciliation.user') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.payment_intent') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.type') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['orphaned_payments'] as $payment)
                                <tr>
                                    <td>#{{ $payment['user_id'] }}</td>
                                    <td><code>{{ $payment['stripe_payment_intent_id'] }}</code></td>
                                    <td>{{ $payment['type'] }}</td>
                                    <td>{{ $payment['created_at'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
    <h3 class="h5 mt-5 mb-1">{{ __('admin.reconciliation.stripe_heading') }}</h3>
    <p class="text-muted small">{{ __('admin.reconciliation.stripe_intro', ['at' => $result['stripe_checked_at'] ? \Illuminate\Support\Carbon::parse($result['stripe_checked_at'])->timezone(config('app.timezone'))->format('Y.m.d. H:i') : __('admin.reconciliation.stripe_never_ran')]) }}</p>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.stripe_check_errors') }}</span>
            <span class="badge {{ count($result['stripe_check_errors']) === 0 ? 'bg-success' : 'bg-danger' }}">{{ count($result['stripe_check_errors']) }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.stripe_check_errors_desc') }}</p>
            @forelse($result['stripe_check_errors'] as $error)
                <p class="mb-1 text-break"><code>{{ $error }}</code></p>
            @empty
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @endforelse
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.stripe_unrecorded_charges') }}</span>
            <span class="badge {{ count($result['stripe_unrecorded_charges']) === 0 ? 'bg-success' : 'bg-danger' }}">{{ count($result['stripe_unrecorded_charges']) }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.stripe_unrecorded_charges_desc') }}</p>
            @if(count($result['stripe_unrecorded_charges']) === 0)
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.reconciliation.user') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.payment_intent') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.stripe_amount') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['stripe_unrecorded_charges'] as $charge)
                                <tr>
                                    <td>{{ $charge['user_id'] ? '#'.$charge['user_id'] : ($charge['customer'] ?? '-') }}</td>
                                    <td><code>{{ $charge['payment_intent'] }}</code></td>
                                    <td>{{ $charge['amount'] }} {{ $charge['currency'] }}</td>
                                    <td>{{ \Illuminate\Support\Carbon::parse($charge['created_at'])->timezone(config('app.timezone'))->format('Y.m.d. H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('admin.reconciliation.stripe_refund_mismatches') }}</span>
            <span class="badge {{ count($result['stripe_refund_mismatches']) === 0 ? 'bg-success' : 'bg-danger' }}">{{ count($result['stripe_refund_mismatches']) }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.reconciliation.stripe_refund_mismatches_desc') }}</p>
            @if(count($result['stripe_refund_mismatches']) === 0)
                <p class="mb-0 text-success">{{ __('admin.reconciliation.ok') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.reconciliation.id') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.payment_intent') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.stripe_refunded') }}</th>
                                <th scope="col">{{ __('admin.reconciliation.documented') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($result['stripe_refund_mismatches'] as $mismatch)
                                <tr>
                                    <td>#{{ $mismatch['invoice_id'] }}</td>
                                    <td><code>{{ $mismatch['payment_intent'] }}</code></td>
                                    <td>{{ $mismatch['stripe_refunded'] }} {{ $mismatch['currency'] }}</td>
                                    <td>{{ $mismatch['documented'] }} {{ $mismatch['currency'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
