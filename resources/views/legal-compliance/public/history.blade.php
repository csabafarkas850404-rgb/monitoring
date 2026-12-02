@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-12">
                @include('partials.h1', ['title' => trans('legal-compliance.headings.history')])

                <div class="card admin-dash-card">
                    <i class="bi bi-file-earmark-check admin-dash-card-icon"></i>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                            <tr>
                                <th scope="col">{{ trans('legal-compliance.date') }}</th>
                                <th scope="col">{{ trans('legal-compliance.document') }}</th>
                                <th scope="col">{{ trans('legal-compliance.version') }}</th>
                                <th scope="col">{{ trans('legal-compliance.country') }}</th>
                                <th scope="col">{{ trans('legal-compliance.locale') }}</th>
                                <th scope="col">{{ trans('legal-compliance.ip') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($acceptances as $acceptance)
                                @php($documentUrl = $documentUrls[$loop->index] ?? null)
                                <tr>
                                    <td class="text-muted text-nowrap">{{ \Illuminate\Support\Carbon::parse($acceptance->created_at)->format('Y.m.d. H:i') }}</td>
                                    {{-- Az elfogadás saját type/version mezőjét használjuk (NEM
                                         $acceptance->document->type/version-t): ez minden sorhoz
                                         megvan (a marketing hozzájárulás visszavonásának - lásd
                                         LegalComplianceService::withdrawMarketingConsent() - nincs is
                                         dokumentuma), és a pontos elfogadáskori verziót adja, ha a
                                         dokumentum azóta frissült. A $acceptance->document (lásd
                                         *LegalAcceptanceRepository::attachDocuments()) emellett null
                                         is lehet - ha a hivatkozott legal_document_id törölve lett
                                         (pl. a dev MySQL-t migrate:fresh-eltük, de a DynamoDB-s
                                         előzmény megmaradt) -, ami a document->type/version
                                         közvetlen elérésénél 500-at adott volna. --}}
                                    <td>
                                        {{ trans('legal-compliance.type_'.$acceptance->type) }}
                                        @if($documentUrl)
                                            {{-- Az elfogadott dokumentum szövege új ablakban. --}}
                                            <a href="{{ $documentUrl }}" target="_blank" rel="noopener noreferrer" class="ms-2 small text-nowrap">
                                                {{ trans('legal-compliance.open_document') }}
                                                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                                <span class="visually-hidden">({{ trans('legal-compliance.opens_in_new_window') }})</span>
                                            </a>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-secondary">v{{ $acceptance->version }}</span></td>
                                    <td class="text-uppercase">{{ $acceptance->country_code }}</td>
                                    <td class="text-uppercase">{{ $acceptance->locale }}</td>
                                    <td class="text-muted small font-monospace">{{ $acceptance->ip_address }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
