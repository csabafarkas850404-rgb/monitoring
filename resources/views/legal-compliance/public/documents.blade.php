@extends('layouts.app')

@section('content')
    <div class="container">
        <h2>{{ trans('legal-compliance.headings.'.$type.'') }}</h2>

        {{-- .isEmpty() helyett empty() függvényt használunk --}}
        @if(empty($groupedDocuments))
            <div class="alert alert-info" role="alert">
                {{ trans('legal-compliance.no_documents_for_type') }}
            </div>
        @else
            {{-- 1. Régióhoz kötött dokumentumok megjelenítése --}}
            @foreach($groupedDocuments as $regionName => $docCountries)
                @if(!empty($regionName))
                    <div class="card mb-4 compliance-documents-card">
                        <div class="card-header bg-light">
                            <h5 class="mb-0 text-secondary">
                                <i class="bi bi-globe me-2"></i>{{ $regionName }}
                            </h5>
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach($docCountries as $docCountry)
                                @php
                                    // Objektum nyíl (->) helyer tömb kulcsokat használunk
                                    $countryCode = $docCountry['country']['code'] ?? '';
                                @endphp
                                <a href="{{ $docCountry['url'] }}"
                                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                                   target="_blank"
                                   rel="noopener noreferrer">
                                        <span>
                                            <span class="badge bg-secondary me-2">{{ $countryCode }}</span>
                                            {{ \App\Support\Localization::countryName($countryCode) }}
                                        </span>
                                    <i class="bi bi-box-arrow-up-right text-muted small"></i>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            {{-- ->has('') helyett isset() ellenőrzés a tömb üres kulcsára --}}
            @if(isset($groupedDocuments['']))
                <div class="card mb-4 compliance-documents-card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0 text-secondary">
                            <i class="bi bi-flag me-2"></i>{{ trans('legal-compliance.other_countries_global') }}
                        </h5>
                    </div>
                    <div class="list-group list-group-flush">
                        {{-- ->get('') helyett közvetlenül a tömb kulcsát kérjük le --}}
                        @foreach($groupedDocuments[''] as $docCountry)
                            @php
                                $countryCode = $docCountry['country']['code'] ?? '';
                            @endphp
                            <a href="{{ $docCountry['url'] }}"
                               class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                               target="_blank"
                               rel="noopener noreferrer">
                                    <span>
                                        <span class="badge bg-secondary me-2">{{ $countryCode }}</span>
                                        {{ \App\Support\Localization::countryName($countryCode) }}
                                    </span>
                                <i class="bi bi-box-arrow-up-right text-muted small"></i>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

        @endif
        <a href="{{ route('legal-compliance::documents') }}" class="btn btn-primary">{{ trans('legal-compliance.back') }}</a>
    </div>

    <style>
        /* A card-header (Bootstrap alapból ~.75rem függőleges) és a
           list-group-item sorok (Bootstrap alapból ~.5rem függőleges) itt
           legalább 1rem paddingot kapjanak minden irányban - csak ezen az
           oldalon, nem globálisan (lásd legal-compliance/admin/documents.blade.php
           .table-documents-history-jét ugyanerről a helyi felülírás-mintáról). */
        .compliance-documents-card > .card-header {
            padding: 1rem 1.25rem;
        }

        .compliance-documents-card .list-group-item {
            padding: 1rem 1.25rem;
        }
    </style>
@endsection
