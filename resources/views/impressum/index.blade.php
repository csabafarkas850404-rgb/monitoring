@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('impressum.page_title')])

    <div class="alert alert-warning small">{{ __('impressum.disclaimer') }}</div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <div class="card admin-dash-card h-100">
                <i class="bi bi-building admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.provider_heading') }}</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('impressum.provider_name_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.provider_name_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.seat_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.seat_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.company_registration_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.company_registration_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.registration_court_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.registration_court_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.tax_number_label') }}</dt>
                        <dd class="col-sm-8 mb-0">{{ __('impressum.tax_number_value') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card admin-dash-card mb-3">
                <i class="bi bi-person-badge admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.representative_heading') }}</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('impressum.representative_name_label') }}</dt>
                        <dd class="col-sm-8 mb-0">{{ __('impressum.representative_name_value') }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card admin-dash-card ">
                <i class="bi bi-envelope admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.contact_heading') }}</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('impressum.contact_email_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.contact_email_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.contact_phone_label') }}</dt>
                        <dd class="col-sm-8 mb-0">{{ __('impressum.contact_phone_value') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-4">
            <div class="card admin-dash-card h-100">
                <i class="bi bi-hdd-network admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.hosting_heading') }}</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('impressum.hosting_name_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.hosting_name_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.hosting_address_label') }}</dt>
                        <dd class="col-sm-8 mb-0">{{ __('impressum.hosting_address_value') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card admin-dash-card h-100">
                <i class="bi bi-bank admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.authority_heading') }}</div>
                <div class="card-body">
                    <p>{{ __('impressum.authority_intro') }}</p>
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('impressum.provider_name_label') }}</dt>
                        <dd class="col-sm-8">{{ __('impressum.authority_name_value') }}</dd>
                        <dt class="col-sm-4">{{ __('impressum.seat_label') }}</dt>
                        <dd class="col-sm-8 mb-0">{{ __('impressum.authority_address_value') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card admin-dash-card h-100">
                <i class="bi bi-shield-check admin-dash-card-icon"></i>
                <div class="card-header">{{ __('impressum.dispute_heading') }}</div>
                <div class="card-body">
                    <p>
                        {{ __('impressum.dispute_intro') }}
                        <a href="{{ route('support.report.index') }}">{{ __('impressum.dispute_support_link') }}</a>
                    </p>
                    <p class="mb-0">{{ __('impressum.dispute_escalation') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
