@extends('layouts.app')

@section('content')
    <div class="container">
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <x-admin-help :what="__('admin.help.compliance_countries.what')" :how="__('admin.help.compliance_countries.how')" :when="__('admin.help.compliance_countries.when')" />

        <div class="card mb-4">
            <div class="card-header">{{ trans('legal-compliance.headings.add_country') }}</div>
            <div class="card-body">
                <form action="{{ route('legal-compliance.admin::countries.store') }}" method="POST" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-12">
                        <x-required-note class="mb-0" />
                    </div>
                    <div class="col-md-3">
                        <x-input-label for="country-name" class="form-label" required>{{ trans('legal-compliance.country') }}</x-input-label>
                        <input type="text" id="country-name" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <x-input-label for="country-code" class="form-label" required>{{ trans('legal-compliance.country_code_placeholder') }}</x-input-label>
                        <select id="country-code" name="code" class="form-select" required>
                            <option value="" disabled @selected(! old('code'))></option>
                            @foreach($countryOptions as $countryCode => $countryName)
                                <option value="{{ $countryCode }}" @selected(old('code') === $countryCode)>{{ $countryCode }} - {{ $countryName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <x-input-label for="country-locale" class="form-label" required>{{ trans('legal-compliance.default_locale_placeholder') }}</x-input-label>
                        <select id="country-locale" name="default_locale" class="form-select" required>
                            @foreach($localeOptions as $locale => $localeName)
                                <option value="{{ $locale }}" @selected(old('default_locale') === $locale)>{{ $locale }} - {{ $localeName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <x-input-label for="country-region" class="form-label" required>{{ trans('legal-compliance.region') }}</x-input-label>
                        <select id="country-region" name="legal_region_id" class="form-select" required>
                            @foreach($regions as $region)
                                <option value="{{ $region->id }}">{{ $region->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">{{ trans('legal-compliance.save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">{{ trans('legal-compliance.Countries') }}</div>
            @if($countries->isEmpty())
                <div class="card-body">
                    <p class="mb-0 text-muted">{{ __('common.no_data_to_display') }}</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('legal-compliance.country') }}</th>
                                <th scope="col">{{ trans('legal-compliance.code') }}</th>
                                <th scope="col">{{ trans('legal-compliance.region') }}</th>
                                <th scope="col"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($countries as $country)
                                <tr>
                                    <td>{{ $country->name }}</td>
                                    <td><span class="badge bg-secondary">{{ $country->code }}</span></td>
                                    <td>{{ $country->region->name ?? '-' }}</td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                data-bs-toggle="modal" data-bs-target="#country-edit-{{ $country->id }}">
                                            {{ trans('legal-compliance.edit') }}
                                        </button>
                                        <form action="{{ route('legal-compliance.admin::countries.destroy', $country->id) }}" method="POST" class="d-inline-block"
                                              onsubmit="return confirm(@js(__('legal-compliance.confirm_delete_country')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    @if($country->document_countries_count > 0) disabled title="{{ trans('legal-compliance.country_delete_blocked') }}" @endif>
                                                {{ trans('legal-compliance.delete') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="mt-3">
            <a href="{{ route('legal-compliance.admin::documents.index', ['type' => 'terms']) }}" class="btn btn-outline-secondary">
                {{ __('legal-compliance.continue_to_documents') }} <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    @foreach($countries as $country)
        <div class="modal fade" id="country-edit-{{ $country->id }}" tabindex="-1" aria-labelledby="country-edit-{{ $country->id }}-title" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('legal-compliance.admin::countries.update', $country->id) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title" id="country-edit-{{ $country->id }}-title">{{ trans('legal-compliance.edit') }} - {{ $country->name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <x-required-note class="mb-2" />
                            <div class="mb-2">
                                <x-input-label for="country-edit-name-{{ $country->id }}" class="form-label" required>{{ trans('legal-compliance.country') }}</x-input-label>
                                <input type="text" id="country-edit-name-{{ $country->id }}" name="name" class="form-control" value="{{ $country->name }}" required>
                            </div>
                            <div class="mb-2">
                                <x-input-label for="country-edit-code-{{ $country->id }}" class="form-label" required>{{ trans('legal-compliance.country_code_placeholder') }}</x-input-label>
                                <select id="country-edit-code-{{ $country->id }}" name="code" class="form-select" required>
                                    @unless(isset($countryOptions[$country->code]))
                                        <option value="{{ $country->code }}" selected>{{ $country->code }} - ?</option>
                                    @endunless
                                    @foreach($countryOptions as $countryCode => $countryName)
                                        <option value="{{ $countryCode }}" @selected($country->code === $countryCode)>{{ $countryCode }} - {{ $countryName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <x-input-label for="country-edit-locale-{{ $country->id }}" class="form-label" required>{{ trans('legal-compliance.default_locale_placeholder') }}</x-input-label>
                                <select id="country-edit-locale-{{ $country->id }}" name="default_locale" class="form-select" required>
                                    @foreach($localeOptions as $locale => $localeName)
                                        <option value="{{ $locale }}" @selected($country->default_locale === $locale)>{{ $locale }} - {{ $localeName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <x-input-label for="country-edit-region-{{ $country->id }}" class="form-label" required>{{ trans('legal-compliance.region') }}</x-input-label>
                                <select id="country-edit-region-{{ $country->id }}" name="legal_region_id" class="form-select" required>
                                    @foreach($regions as $region)
                                        <option value="{{ $region->id }}" @selected($region->id === $country->legal_region_id)>{{ $region->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('common.close') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('legal-compliance.save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
@endsection
