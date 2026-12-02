@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-receipt admin-dash-card-icon"></i>
                <div class="card-header" id="payment-success-title">{{ $fromHistory ? __('payment.details.title') : __('payment.success_title') }}</div>

                <div class="card-body">
                    <div
                        id="payment-success-app"
                        @if($paymentRecordId)
                            data-payment-record-id="{{ $paymentRecordId }}"
                            data-status-url="{{ route('payment.status') }}"
                            data-i18n-processing="{{ __('payment.processing_message') }}"
                            data-i18n-processed="{{ __('payment.processed_message') }}"
                            data-i18n-still-processing="{{ __('payment.still_processing_message') }}"
                            data-i18n-failed-title="{{ __('payment.failed_title') }}"
                            data-track-purchase="{{ $fromHistory ? '0' : '1' }}"
                            data-i18n-details="{{ json_encode([
                                'title' => __('payment.details.title'),
                                'date' => __('common.date'),
                                'type' => __('common.type'),
                                'amount' => __('common.amount'),
                                'status' => __('common.status'),
                                'transactionId' => __('payment.details.transaction_id'),
                                'subscriptionId' => __('payment.details.subscription_id'),
                                'checkoutSessionId' => __('payment.details.checkout_session_id'),
                                'customerId' => __('payment.details.customer_id'),
                            ]) }}"
                        @endif
                    >
                        {{-- Állapot-ikon: a data-state-et a JS állítja (lásd resources/js/
                             payment-success.js setState(), resources/sass/_payment-status.scss).
                             payment_record_id nélkül nincs polling, ilyenkor rögtön a sikeres pipa látszik. --}}
                        <div class="payment-status">
                            <div class="payment-status-icon" id="payment-status-icon" data-state="{{ $paymentRecordId ? 'processing' : 'succeeded' }}" aria-hidden="true">
                                <svg class="payment-status-icon-processing" viewBox="0 0 52 52">
                                    <circle class="payment-status-track" cx="26" cy="26" r="24"/>
                                    <circle class="payment-status-arc" cx="26" cy="26" r="24"/>
                                </svg>
                                <svg class="payment-status-icon-succeeded" viewBox="0 0 52 52">
                                    <circle class="payment-status-ring" cx="26" cy="26" r="24"/>
                                    <path class="payment-status-mark" d="M15 27l7.5 7.5L37.5 19"/>
                                </svg>
                                <svg class="payment-status-icon-failed" viewBox="0 0 52 52">
                                    <circle class="payment-status-ring" cx="26" cy="26" r="24"/>
                                    <path class="payment-status-mark" d="M18 18l16 16"/>
                                    <path class="payment-status-mark" d="M34 18L18 34"/>
                                </svg>
                                <svg class="payment-status-icon-delayed" viewBox="0 0 52 52">
                                    <circle class="payment-status-ring" cx="26" cy="26" r="24"/>
                                    <path class="payment-status-mark" d="M26 14v15"/>
                                    <path class="payment-status-mark" d="M26 36.5v.5"/>
                                </svg>
                            </div>
                            <p id="payment-success-message" role="status" aria-live="polite">{{ __('payment.success_message') }}</p>
                        </div>

                        {{-- Kizárólag a JS tölti fel (lásd resources/js/payment-success.js
                             renderDetails()), amint a rekord elhagyja a 'pending'
                             állapotot - amíg nincs adat, rejtve marad. --}}
                        <dl id="payment-details" class="row mb-0 mt-3 d-none"></dl>
                    </div>
                    @if ($fromHistory)
                        <a href="{{ route('payment.history') }}" class="btn btn-secondary mt-3">{{ __('payment.back_to_history') }}</a>
                    @else
                        <a href="{{ route('payment.choose') }}" class="btn btn-secondary mt-3">{{ __('payment.back') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/payment-success.js'])
@endpush
