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
        <x-admin-help :what="__('admin.help.compliance_documents.what')" :how="__('admin.help.compliance_documents.how')" :when="__('admin.help.compliance_documents.when')" />

        <ul class="nav nav-pills flex-wrap gap-1 mb-3">
            @foreach(config('legal-compliance.document_types') as $documentType)
                <li class="nav-item">
                    <a href="{{ route('legal-compliance.admin::documents.index.types', ['type' => $documentType]) }}" @class(['nav-link', 'active' => $documentType === $type]) @if($documentType === $type) aria-current="page" @endif>
                        <i class="bi bi-file-earmark-text"></i> {{ trans("legal-compliance.type_{$documentType}") }}
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                {{ trans('legal-compliance.headings.add_document', ['type' => $type]) }}
                <a href="{{ route('legal-compliance.admin::regions.index') }}" class="btn btn-sm btn-outline-secondary">{{ trans('legal-compliance.Regions') }}</a>
            </div>
            <div class="card-body">
                <h6 class="text-muted">{{ trans('legal-compliance.new_version') }}</h6>
                <form action="{{ route('legal-compliance.admin::documents.store', ['type' => $type]) }}" method="POST">
                    @csrf

                    <x-required-note class="mb-3" />

                    @if($type === 'terms')
                        <div class="col-md-4 mb-3">
                            <x-input-label class="form-label" required>{{ __('legal-compliance.target_region') }}</x-input-label>
                            <select name="legal_region_id" class="form-select" required onChange="window.document.location.href=this.options[this.selectedIndex].value;">
                                @foreach($regions as $region)
                                    <option value="{{ route('legal-compliance.admin::documents.index.types', ['type' => 'terms', 'legalRegionId' => $region->id]) }}" @if ($region->id === $legalRegionId) selected="selected" @endif>{{ $region->name }} ({{ $region->code }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="col-md-4 mb-3">
                        <x-input-label class="form-label" required>{{ trans('legal-compliance.version') }}</x-input-label>
                        <input type="number" name="version" class="form-control" required placeholder="{{ __('legal-compliance.version_placeholder') }}">
                    </div>

                    <h6 class="text-muted mt-4">{{ trans('legal-compliance.languages_must_fill') }}</h6>
                    @foreach($countries->groupBy('default_locale') as $countriesWithSameLocale)
                        @php($country = $countriesWithSameLocale->first())
                        <div class="border rounded p-3 mb-3">
                            <h6 class="mb-3">{{ trans('legal-compliance.country_code') }} @foreach($countriesWithSameLocale as $countryWithSameLocale)<span class="badge bg-dark me-1">{{ $countryWithSameLocale->code }}</span>@endforeach<span class="text-muted small">({{ $country->default_locale }})</span></h6>
                            <div class="mb-2">
                                <x-input-label class="form-label" required>{{ trans('legal-compliance.title') }}</x-input-label>
                                <input type="text" name="countries[{{ $country->id }}][title]" class="form-control" required>
                            </div>
                            <div>
                                <x-input-label class="form-label" required>{{ trans('legal-compliance.content') }}</x-input-label>
                                <input type="hidden" id="content_{{ $country->id }}" name="countries[{{ $country->id }}][content]">
                                <trix-editor input="content_{{ $country->id }}" required></trix-editor>
                            </div>
                        </div>
                    @endforeach

                    <button type="submit" class="btn btn-primary mt-2">{{ trans('legal-compliance.save') }}</button>
                </form>
            </div>
        </div>

        @if($coverageDocument && $missingCountries->isNotEmpty())
            <div class="card mb-4 border-warning">
                <div class="card-header">{{ trans('legal-compliance.add_country_texts_title', ['version' => $coverageDocument->version]) }}</div>
                <div class="card-body">
                    <p class="text-muted">{{ trans('legal-compliance.add_country_texts_hint', ['version' => $coverageDocument->version]) }}</p>
                    <form action="{{ route('legal-compliance.admin::documents.country-texts.store', $coverageDocument->id) }}" method="POST">
                        @csrf

                        <x-required-note class="mb-3" />

                        @foreach($missingCountries->groupBy('default_locale') as $missingWithSameLocale)
                            @php($missingCountry = $missingWithSameLocale->first())
                            <div class="border rounded p-3 mb-3">
                                <h6 class="mb-3">{{ trans('legal-compliance.country_code') }} @foreach($missingWithSameLocale as $missingWithLocale)<span class="badge bg-dark me-1">{{ $missingWithLocale->code }}</span>@endforeach<span class="text-muted small">({{ $missingCountry->default_locale }})</span></h6>
                                <div class="mb-2">
                                    <x-input-label class="form-label" required>{{ trans('legal-compliance.title') }}</x-input-label>
                                    <input type="text" name="countries[{{ $missingCountry->id }}][title]" class="form-control" required>
                                </div>
                                <div>
                                    <x-input-label class="form-label" required>{{ trans('legal-compliance.content') }}</x-input-label>
                                    <input type="hidden" id="missing_content_{{ $missingCountry->id }}" name="countries[{{ $missingCountry->id }}][content]">
                                    <trix-editor input="missing_content_{{ $missingCountry->id }}" required></trix-editor>
                                </div>
                            </div>
                        @endforeach

                        <button type="submit" class="btn btn-warning mt-2">{{ trans('legal-compliance.add_country_texts_submit') }}</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="card mt-4">
            <div class="card-header">{{ trans('legal-compliance.version_history_and_publish') }}</div>
            @if($documents->isEmpty())
                <div class="card-body">
                    <p class="mb-0 text-muted">{{ __('common.no_data_to_display') }}</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0 table-documents-history">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('legal-compliance.version') }}</th>
                                <th scope="col">{{ trans('legal-compliance.region') }}</th>
                                <th scope="col">{{ trans('legal-compliance.status') }}</th>
                                <th scope="col">{{ trans('legal-compliance.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($documents as $doc)
                                <tr>
                                    <td>v{{ $doc->version }}</td>
                                    <td>{{ $doc->region ? $doc->region->name : trans('legal-compliance.global_region') }}</td>
                                    <td>
                                        @if($doc->is_published)
                                            <span class="badge bg-success">{{ trans('legal-compliance.published') }}</span>
                                        @else
                                            <span class="badge bg-warning text-dark">{{ trans('legal-compliance.unpublished') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!$doc->is_published)
                                            <form action="{{ route('legal-compliance.admin::documents.publish', $doc->id) }}"
                                                  method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm">{{ trans('legal-compliance.publish') }}</button>
                                            </form>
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

    <style>
        /* Nincs feltöltési backend a Trix fájl-csatolás gombjához - lásd
           resources/js/legal-editor.js trix-file-accept figyelőjét is,
           ami drag&drop/beillesztés esetére is letiltja. */
        .trix-button-group--file-tools {
            display: none;
        }

        /* Ez a táblázat (verziótörténet) dupla akkora cella-paddingot kapjon,
           mint a projekt globális .table stílusa (resources/sass/_tables.scss,
           1.25rem mind fejlécben, mind törzsben) - SZÁNDÉKOSAN csak ezen az
           oldalon, nem globálisan, ezért a .table-documents-history osztály
           (a <table>-en, lásd feljebb) van a szelektor elején, hogy a
           specificitása felülüsse a globális .table thead th / .table
           tbody td, .table tbody th szabályokat. */
        .table-documents-history.table thead th,
        .table-documents-history.table tbody td,
        .table-documents-history.table tbody th {
            padding: 2.5rem;
        }
    </style>
    @vite(['resources/js/legal-editor.js'])
@endsection
