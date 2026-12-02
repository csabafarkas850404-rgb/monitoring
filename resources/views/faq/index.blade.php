@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => __('faq.page_title')])

            <div class="card admin-dash-card">
                <i class="bi bi-question-circle admin-dash-card-icon"></i>
                <div class="card-body">
                    <p class="text-muted">{{ __('faq.intro') }}</p>

                    @if(empty($data))
                        <p class="text-muted mb-0">{{ __('faq.empty') }}</p>
                    @else
                        <div id="faq-app" data-i18n-results="{{ __('faq.search_results') }}" data-i18n-no-results="{{ __('faq.search_no_results') }}">
                            <div class="mb-3">
                                <label for="faq-search" class="visually-hidden">{{ __('faq.search_label') }}</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                                    <input type="search" id="faq-search" class="form-control" placeholder="{{ __('faq.search_placeholder') }}" autocomplete="off" data-faq-search>
                                </div>
                                <p class="small text-muted mt-1 mb-0" role="status" aria-live="polite" data-faq-status></p>
                            </div>

                            {{-- Kategória-navigáció: a gomb kinyitja és odagörget a kategóriához. --}}
                            <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ __('faq.categories_label') }}" data-faq-nav>
                                @foreach($data as $group => $groupData)
                                    <a href="#faq-{{ $group }}" class="btn btn-sm btn-outline-secondary" data-faq-jump="{{ $group }}">{{ $groupData['title'] }}</a>
                                @endforeach
                            </nav>

                            <p class="text-muted d-none" data-faq-no-results>{{ __('faq.search_no_results') }}
                                <a href="{{ route('support.report.index') }}">{{ __('support.nav_label') }}</a>
                            </p>

                            <div id="faq-data">
                                @include('partials.accordion-table', ['data' => $data, 'sectionClasses' => 'mb-0'])
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/faq.js'])
@endpush
