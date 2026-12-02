@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('discover.page_title'), 'description' => __('discover.page_description')])

    <div
        id="discover-app"
        class="content-fade-in-down"
        data-list-url="{{ route('discover.list') }}"
        data-filter-url="{{ route('discover.filter.update') }}"
        data-filter="{{ json_encode($filter) }}"
        data-match-url-template="{{ route('match.store', ['matchedUser' => '__ID__']) }}"
        data-i18n-empty="{{ __('discover.empty_state') }}"
        data-i18n-empty-title="{{ __('discover.empty_title') }}"
        data-i18n-empty-action="{{ __('discover.empty_action') }}"
        data-i18n-location-title="{{ __('discover.location_title') }}"
        data-i18n-location-required="{{ __('discover.location_required') }}"
        data-i18n-share-location-button="{{ __('common.location_sharing.menu_label') }}"
        data-i18n-location-error="{{ __('common.location_sharing.error') }}"
        data-i18n-location-not-saved="{{ __('common.location_sharing.not_saved') }}"
        data-i18n-profiles-loaded="{{ __('discover.profiles_loaded') }}"
        data-i18n-matched-toast-title="{{ __('discover.matched_toast_title') }}"
        data-i18n-matched-toast-body="{{ __('discover.matched_toast_body') }}"
        data-i18n-liked-toast-title="{{ __('discover.liked_toast_title') }}"
        data-i18n-liked-toast-body="{{ __('discover.liked_toast_body') }}"
        data-i18n-match-failed="{{ __('discover.match_failed') }}"
        data-i18n-load-failed-title="{{ __('common.load_failed_title') }}"
        data-i18n-load-failed="{{ __('common.load_failed') }}"
        data-i18n-retry="{{ __('common.retry') }}"
        data-i18n-filter-first-hint="{{ __('discover.filter_first_hint') }}"
        data-i18n-filter-error="{{ __('discover.filter_saved_error') }}"
        data-i18n-summary-age="{{ __('discover.filter_summary_age') }}"
        data-i18n-summary-distance="{{ __('discover.filter_summary_distance') }}"
        data-i18n-unit-km="{{ __('discover.filter_distance_unit') }}"
        data-i18n-unit-mi="{{ __('discover.filter_distance_unit_mi') }}"
        data-i18n-looking-for="{{ json_encode(collect(\App\Enums\LookingFor::cases())->mapWithKeys(fn ($option) => [$option->value => $option->label()])) }}"
    >
        <div class="visually-hidden" id="discover-status" role="status" aria-live="polite"></div>

        <section class="card discover-filter mb-4 @if($filter['set']) discover-filter--collapsed @endif" id="discover-filter" aria-labelledby="discover-filter-title">
            <div class="card-body">
                <div class="discover-filter__bar">
                    <h2 class="discover-filter__title" id="discover-filter-title">
                        <button type="button" class="discover-filter__toggle" id="discover-filter-toggle" title="{{ __('discover.filter_edit') }}"
                                aria-expanded="{{ $filter['set'] ? 'false' : 'true' }}" aria-controls="discover-filter-form">
                            <i class="bi bi-sliders" aria-hidden="true"></i> {{ __('discover.filter_title') }}
                            <i class="bi bi-chevron-down discover-filter__chevron" aria-hidden="true"></i>
                        </button>
                    </h2>
                    <ul class="discover-filter__chips list-unstyled mb-0" id="discover-filter-chips" @if(! $filter['set']) hidden @endif></ul>
                </div>

                <div class="discover-filter__collapse">
                <div class="discover-filter__collapse-inner">
                <form id="discover-filter-form" class="discover-filter__form" @if($filter['set']) inert @endif novalidate>
                    <p class="text-muted small mb-3">{{ __('discover.filter_intro') }}</p>

                    <div class="discover-filter__fields mb-3">
                    <div class="discover-filter__field">
                        <span class="form-label fw-semibold d-block" id="discover-filter-looking-for-label">{{ __('profile.looking_for_label') }}</span>
                        <div class="btn-group discover-filter__segments" role="group" aria-labelledby="discover-filter-looking-for-label">
                            @foreach (\App\Enums\LookingFor::cases() as $option)
                                <input type="radio" class="btn-check" name="looking_for" id="discover-filter-looking-for-{{ $option->value }}"
                                       value="{{ $option->value }}" autocomplete="off" @checked(($filter['looking_for'] ?? \App\Enums\LookingFor::Both->value) === $option->value)>
                                <label class="btn btn-outline-primary" for="discover-filter-looking-for-{{ $option->value }}">{{ $option->label() }}</label>
                            @endforeach
                        </div>
                    </div>

                        <div class="discover-filter__field">
                            <span class="form-label fw-semibold d-block" id="discover-filter-age-label">{{ __('discover.filter_age') }} ({{ __('discover.filter_age_unit') }})</span>
                            <div class="discover-filter__age" role="group" aria-labelledby="discover-filter-age-label">
                                <input type="number" class="form-control" name="age_min" inputmode="numeric" min="{{ $ageBounds['min'] }}" max="{{ $ageBounds['max'] }}" value="{{ $filter['age_min'] }}" aria-label="{{ __('discover.filter_attribute_age_min') }}">
                                <div class="discover-filter__slider" id="discover-filter-age-slider">
                                    <div class="discover-filter__slider-fill"></div>
                                    <input type="range" data-age-slider="min" min="{{ $ageBounds['min'] }}" max="{{ $ageBounds['max'] }}" step="1" value="{{ $filter['age_min'] }}" aria-label="{{ __('discover.filter_attribute_age_min') }}">
                                    <input type="range" data-age-slider="max" min="{{ $ageBounds['min'] }}" max="{{ $ageBounds['max'] }}" step="1" value="{{ $filter['age_max'] }}" aria-label="{{ __('discover.filter_attribute_age_max') }}">
                                </div>
                                <input type="number" class="form-control" name="age_max" inputmode="numeric" min="{{ $ageBounds['min'] }}" max="{{ $ageBounds['max'] }}" value="{{ $filter['age_max'] }}" aria-label="{{ __('discover.filter_attribute_age_max') }}">
                            </div>
                        </div>
                        <div class="discover-filter__field">
                            <label class="form-label fw-semibold d-block" id="discover-filter-distance-label" for="discover-filter-distance-max"
                                   data-label-km="{{ __('discover.filter_distance_within_km') }}" data-label-mi="{{ __('discover.filter_distance_within_mi') }}">{{ __('discover.filter_distance_within_km') }}</label>
                            <div class="discover-filter__distance">
                                <input type="number" class="form-control" id="discover-filter-distance-max" name="distance_max" inputmode="numeric" min="1" max="{{ $distanceMax }}" value="{{ $filter['distance_max'] }}">
                                <div class="btn-group" role="group" aria-labelledby="discover-filter-distance-label">
                                    @foreach (['km' => __('discover.filter_distance_unit'), 'mi' => __('discover.filter_distance_unit_mi')] as $unit => $unitLabel)
                                        <input type="radio" class="btn-check" name="distance_unit" id="discover-filter-unit-{{ $unit }}" value="{{ $unit }}" autocomplete="off" @checked($unit === 'km')>
                                        <label class="btn btn-outline-primary" for="discover-filter-unit-{{ $unit }}">{{ $unitLabel }}</label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>


                    <div class="alert alert-danger py-2 small d-none" id="discover-filter-error" role="alert"></div>

                    <button type="submit" class="btn btn-primary" id="discover-filter-save">
                        <i class="bi bi-search" aria-hidden="true"></i> {{ __('discover.filter_save') }}
                    </button>
                </form>
                </div>
                </div>
            </div>
        </section>

        <div class="discover-grid" id="discover-grid">
            {{-- Nincs látható betöltési váz (az üres kártyák villanása zavaró volt): csak a képernyőolvasónak szóló állapot. --}}
            <span class="visually-hidden" role="status">{{ __('chat.loading') }}</span>
        </div>
    </div>
</div>
@endsection

@push('styles')
    @vite(['resources/sass/discover.scss'])
@endpush

@push('scripts')
    @vite(['resources/js/discover.js'])
@endpush
