@extends('layouts.app')

@section('content')
    <div class="container">
        <h2 class="mb-4">{{ trans('legal-compliance.headings.checkpoint') }}</h2>
        <div class="row">
            @php
                $icons = [
                    'terms' => 'bi-file-earmark-text',
                    'privacy_policy' => 'bi-shield-lock',
                    'marketing_consent' => 'bi-megaphone',
                ];
            @endphp
            @foreach(config('legal-compliance.document_types') as $documentType)
                <div class="col-6 col-lg-4 mb-4">
                    <div class="card h-100 text-center">
                        <div class="card-body d-flex flex-column justify-content-between">
                            <div>
                                <i class="bi {{ $icons[$documentType] ?? 'bi-file-earmark-text' }} fs-1 text-primary mb-3 d-block"></i>
                                <h5 class="card-title">{{ trans("legal-compliance.type_{$documentType}") }}</h5>
                            </div>
                            <a href="{{ route('legal-compliance::documents.list', ['type' => $documentType]) }}" class="btn btn-outline-primary mt-3">
                                {{ __('common.open_link') }}
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach

            {{-- A saját elfogadási napló (legal-compliance::history) - csak
                 bejelentkezve, korábban sehonnan nem volt rá link. --}}
            @auth
                <div class="col-6 col-lg-4 mb-4">
                    <div class="card h-100 text-center" data-acceptance-history-card>
                        <div class="card-body d-flex flex-column justify-content-between">
                            <div>
                                <i class="bi bi-clock-history fs-1 text-primary mb-3 d-block"></i>
                                <h5 class="card-title">{{ trans('legal-compliance.my_acceptances_title') }}</h5>
                                <p class="small text-muted mb-0">{{ trans('legal-compliance.my_acceptances_text') }}</p>
                            </div>
                            <a href="{{ route('legal-compliance::history') }}" class="btn btn-outline-primary mt-3">
                                {{ __('common.open_link') }}
                            </a>
                        </div>
                    </div>
                </div>
            @endauth
        </div>
    </div>
@endsection
