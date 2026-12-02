@extends('layouts.app')

@section('content')
@php
    $typeLabels = __('payment.type_labels');
    $statusLabels = __('payment.status_labels');

    $statusBadgeClasses = [
        'pending' => 'bg-warning text-dark',
        'succeeded' => 'bg-success',
        'failed' => 'bg-danger',
        'canceled' => 'bg-secondary',
        'refunded' => 'bg-info text-dark',
        'disputed' => 'bg-danger',
    ];
@endphp

<div class="container">
    @include('partials.h1', ['title' => __('payment.history_title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-clock-history admin-dash-card-icon"></i>
                <div class="card-header d-flex justify-content-between align-items-center">
                    {{ __('payment.history_title') }}
                    <a href="{{ route('payment.choose') }}" class="btn btn-sm btn-outline-secondary">{{ __('payment.back_to_payment') }}</a>
                </div>

                <div class="card-body">
                    @if ($payments->isEmpty())
                        <x-empty-state icon="receipt" :text="__('payment.no_payments')" />
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('common.date') }}</th>
                                        <th scope="col">{{ __('common.type') }}</th>
                                        <th scope="col">{{ __('common.amount') }}</th>
                                        <th scope="col">{{ __('common.status') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($payments as $payment)
                                        @php($detailsUrl = route('payment.history.show', $payment->id))
                                        @php($paymentDate = \Illuminate\Support\Carbon::parse($payment->created_at)->format('Y.m.d. H:i'))
                                        <tr class="clickable-row" data-row-href="{{ $detailsUrl }}">
                                            <td>
                                                <a href="{{ $detailsUrl }}" class="text-reset text-decoration-none" aria-label="{{ __('payment.details.title') }}: {{ $paymentDate }}">{{ $paymentDate }}</a>
                                            </td>
                                            <td>{{ $typeLabels[$payment->type] ?? $payment->type }}</td>
                                            <td>
                                                @if ($payment->amount !== null && $payment->currency !== null)
                                                    {{ app(\App\Services\LocalizedPriceService::class)->formatAmount($payment->amount, $payment->currency) }}
                                                @else
                                                    -
                                                @endif
                                            </td>
                                            <td>
                                                <span class="badge {{ $statusBadgeClasses[$payment->status] ?? 'bg-secondary' }}">
                                                    {{ $statusLabels[$payment->status] ?? $payment->status }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
