@extends('layouts.app')

@php
    $title = __('monitoring.partners.title');
    $description = __('monitoring.partners.description');
@endphp

@push('styles')
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ route('partners.show') }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ route('partners.show') }}">
@endpush

@section('content')
<div class="container">
    <x-page-header :title="$title" :description="$description" />

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card h-100"><div class="card-body">
                <h2 class="h5">{{ __('monitoring.partners.hosting_title') }}</h2>
                <p class="mb-0">{{ __('monitoring.partners.hosting_text') }}</p>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card h-100"><div class="card-body">
                <h2 class="h5">{{ __('monitoring.partners.agency_title') }}</h2>
                <p class="mb-0">{{ __('monitoring.partners.agency_text') }}</p>
            </div></div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.partners.how_title') }}</h2>
            <ol class="mb-0">
                <li>{{ __('monitoring.partners.how_1') }}</li>
                <li>{{ __('monitoring.partners.how_2') }}</li>
                <li>{{ __('monitoring.partners.how_3') }}</li>
            </ol>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.partners.individual_title') }}</h2>
            <p class="mb-2">{{ __('monitoring.partners.individual_text') }}</p>
            <a href="{{ route('referrals.index') }}">{{ __('monitoring.partners.individual_link') }}</a>
        </div>
    </div>

    <div class="card border-primary mb-5">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="h5 mb-1">{{ __('monitoring.partners.contact_title') }}</h2>
                <p class="mb-0 text-body-secondary">{{ __('monitoring.partners.contact_text', ['email' => $contact]) }}</p>
            </div>
            <a class="btn btn-primary btn-lg" href="mailto:{{ $contact }}?subject={{ rawurlencode(__('monitoring.partners.mail_subject')) }}">{{ __('monitoring.partners.contact_button') }}</a>
        </div>
    </div>
</div>
@endsection
