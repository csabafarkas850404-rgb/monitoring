@extends('layouts.app')

@section('content')
@php
    $typeLabels = __('billing.type_labels');
    $statusLabels = __('billing.status_labels');

    $statusBadgeClasses = [
        'pending' => 'bg-warning text-dark',
        'issued' => 'bg-success',
        'sent' => 'bg-primary',
        'cancelled' => 'bg-secondary',
        'failed' => 'bg-danger',
    ];
@endphp

<div class="container">
    @include('partials.h1', ['title' => __('billing.my_invoices')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-file-earmark-text admin-dash-card-icon"></i>
                <div class="card-header d-flex justify-content-between align-items-center">
                    {{ __('billing.my_invoices') }}
                    <a href="{{ route('billing.edit') }}" class="btn btn-sm btn-outline-secondary">{{ __('billing.title') }}</a>
                </div>

                <div class="card-body">
                    @if ($invoices->isEmpty())
                        <x-empty-state icon="file-earmark-text" :text="__('billing.no_invoices')" />
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('common.date') }}</th>
                                        <th scope="col">{{ __('billing.invoice_number_header') }}</th>
                                        <th scope="col">{{ __('common.type') }}</th>
                                        <th scope="col">{{ __('common.amount') }}</th>
                                        <th scope="col">{{ __('common.status') }}</th>
                                        <th scope="col"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($invoices as $invoice)
                                        <tr>
                                            <td>{{ ($invoice->issued_at ?? $invoice->created_at)->format('Y.m.d. H:i') }}</td>
                                            <td>{{ $invoice->invoice_number ?? '-' }}</td>
                                            <td>{{ $typeLabels[$invoice->type->value] ?? $invoice->type->value }}</td>
                                            <td>{{ app(\App\Services\LocalizedPriceService::class)->formatAmount($invoice->total, $invoice->currency) }}</td>
                                            <td>
                                                <span class="badge {{ $statusBadgeClasses[$invoice->status->value] ?? 'bg-secondary' }}">
                                                    {{ $statusLabels[$invoice->status->value] ?? $invoice->status->value }}
                                                </span>
                                                @if ($invoice->status->value === 'failed' && $invoice->failure_reason)
                                                    <div class="form-text text-danger-emphasis">{{ $invoice->failure_reason }}</div>
                                                @endif
                                            </td>
                                            <td class="d-flex gap-2">
                                                @if ($invoice->public_url)
                                                    <a href="{{ $invoice->public_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">{{ __('billing.view_link') }}</a>
                                                @endif
                                                @if ($invoice->pdf_path)
                                                    {{-- data-turbo="false": fájl-letöltés (streamelt PDF), nem HTML-oldal -
                                                         Turbo enélkül is felismerné a Content-Type-ból és natív navigációra
                                                         esne vissza, de itt explicit is jelezzük. --}}
                                                    <a href="{{ route('billing.invoices.download', $invoice) }}" class="btn btn-sm btn-outline-secondary" data-turbo="false">{{ __('billing.download_link') }}</a>
                                                @endif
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
