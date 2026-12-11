@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header class="page-header--spacious" :title="__('profile.title')" :description="__('profile.page_description')" />
    <div class="row g-4">
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-person-vcard admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('profile.title') }}</h5>

                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PATCH')

                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="name" class="form-label" required>{{ __('profile.name_label') }}</x-input-label>
                            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name', auth()->user()->name) }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            <x-field-error field="name" />
                        </div>

                        @php
                            $selectedAccountType = old('account_type', $profile?->account_type?->value ?? 'individual');
                            $selectedTimezone = old('timezone', $profile?->timezone ?? $defaultTimezone);
                            $isCompany = $selectedAccountType === 'company';
                        @endphp

                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-normal">{{ __('profile.account_type_label') }} <span class="text-danger" aria-hidden="true">*</span></legend>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="account_type" id="account_type_individual" value="individual" @checked(! $isCompany)>
                                <label class="form-check-label" for="account_type_individual">{{ __('profile.account_type_individual') }}</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="account_type" id="account_type_company" value="company" @checked($isCompany) @error('account_type') aria-invalid="true" aria-describedby="account_type-error" @enderror>
                                <label class="form-check-label" for="account_type_company">{{ __('profile.account_type_company') }}</label>
                            </div>
                            <x-field-error field="account_type" />
                        </fieldset>

                        <div id="company-fields" @if (! $isCompany) hidden @endif>
                            <div class="mb-3">
                                <x-input-label for="company_name" class="form-label" required>{{ __('profile.company_name_label') }}</x-input-label>
                                <input type="text" name="company_name" id="company_name" class="form-control @error('company_name') is-invalid @enderror"
                                       value="{{ old('company_name', $profile?->company_name) }}" maxlength="255" autocomplete="organization" @required($isCompany) @error('company_name') aria-invalid="true" aria-describedby="company_name-error" @enderror>
                                <x-field-error field="company_name" />
                            </div>

                            <div class="mb-3">
                                <label for="company_size" class="form-label">{{ __('profile.company_size_label') }}</label>
                                <select name="company_size" id="company_size" class="form-select @error('company_size') is-invalid @enderror" @error('company_size') aria-invalid="true" aria-describedby="company_size-error" @enderror>
                                    <option value="">{{ __('profile.not_specified') }}</option>
                                    @foreach (\App\Enums\CompanySize::cases() as $size)
                                        <option value="{{ $size->value }}" @selected(old('company_size', $profile?->company_size?->value) === $size->value)>{{ $size->label() }}</option>
                                    @endforeach
                                </select>
                                <x-field-error field="company_size" />
                            </div>

                            <div class="mb-3">
                                <label for="job_title" class="form-label">{{ __('profile.job_title_label') }}</label>
                                <input type="text" name="job_title" id="job_title" class="form-control @error('job_title') is-invalid @enderror"
                                       value="{{ old('job_title', $profile?->job_title) }}" maxlength="100" autocomplete="organization-title" @error('job_title') aria-invalid="true" aria-describedby="job_title-error" @enderror>
                                <x-field-error field="job_title" />
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="website" class="form-label"><span id="website-label" data-individual="{{ __('profile.website_label') }}" data-company="{{ __('profile.website_company_label') }}">{{ $isCompany ? __('profile.website_company_label') : __('profile.website_label') }}</span></label>
                            <input type="url" name="website" id="website" class="form-control @error('website') is-invalid @enderror"
                                   value="{{ old('website', $profile?->website) }}" maxlength="255" autocomplete="url" aria-describedby="website-hint @error('website') website-error @enderror" @error('website') aria-invalid="true" @enderror>
                            <div id="website-hint" class="form-text">{{ __('profile.website_hint') }}</div>
                            <x-field-error field="website" />
                        </div>

                        <div class="mb-3">
                            <label for="use_case" class="form-label">{{ __('profile.use_case_label') }}</label>
                            <select name="use_case" id="use_case" class="form-select @error('use_case') is-invalid @enderror" @error('use_case') aria-invalid="true" aria-describedby="use_case-error" @enderror>
                                <option value="">{{ __('profile.not_specified') }}</option>
                                @foreach (\App\Enums\ProfileUseCase::cases() as $useCase)
                                    <option value="{{ $useCase->value }}" @selected(old('use_case', $profile?->use_case?->value) === $useCase->value)>{{ $useCase->label() }}</option>
                                @endforeach
                            </select>
                            <x-field-error field="use_case" />
                        </div>

                        <div class="mb-3">
                            <label for="timezone" class="form-label">{{ __('profile.timezone_label') }}</label>
                            <select name="timezone" id="timezone" class="form-select @error('timezone') is-invalid @enderror" aria-describedby="timezone-hint @error('timezone') timezone-error @enderror" @error('timezone') aria-invalid="true" @enderror>
                                @foreach ($timezones as $timezone)
                                    <option value="{{ $timezone }}" @selected($timezone === $selectedTimezone)>{{ $timezone }}</option>
                                @endforeach
                            </select>
                            <div id="timezone-hint" class="form-text">{{ __('profile.timezone_hint', ['default' => $defaultTimezone]) }}</div>
                            <x-field-error field="timezone" />
                        </div>

                        <div class="form-check mb-3">
                            <input type="hidden" name="monthly_report_enabled" value="0">
                            <input type="checkbox" class="form-check-input" name="monthly_report_enabled" id="monthly_report_enabled" value="1" @checked(old('monthly_report_enabled', auth()->user()->monthly_report_enabled))>
                            <label class="form-check-label" for="monthly_report_enabled">{{ __('profile.monthly_report_label') }}</label>
                            <div class="form-text">{{ __('profile.monthly_report_hint') }}</div>
                        </div>

                        <button type="submit" class="btn btn-primary">{{ __('profile.save_button') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-image admin-dash-card-icon"></i>
                <div class="card-body">
                    <x-avatar-manager :profile="$profile" />
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        // Magánszemély / cég: a cég-blokk megjelenítése, a cégnév kötelezősége és a weboldal címkéje.
        var companyRadio = document.getElementById('account_type_company');
        var typeRadios = document.querySelectorAll('input[name="account_type"]');
        var companyFields = document.getElementById('company-fields');
        var companyName = document.getElementById('company_name');
        var websiteLabel = document.getElementById('website-label');

        function updateCompanyFields() {
            var isCompany = companyRadio.checked;

            companyFields.hidden = ! isCompany;
            companyName.required = isCompany;
            websiteLabel.textContent = websiteLabel.getAttribute(isCompany ? 'data-company' : 'data-individual');
        }

        typeRadios.forEach(function (radio) { radio.addEventListener('change', updateCompanyFields); });
        updateCompanyFields();
    })();
</script>
@endpush
