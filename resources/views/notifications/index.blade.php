@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('notifications.title')])
    <p class="text-muted">{{ __('notifications.settings_intro') }}</p>
    <div class="row g-4">
        {{-- Korábban a fiókom-oldalon (resources/views/account/edit.blade.php)
             élt, ide lett áthelyezve - lásd initLocationSharingSettings()
             docblockja (resources/js/app.js) a kapcsoló viselkedéséről. --}}
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-geo-alt admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.location_sharing_title') }}</h5>
                    <p class="text-muted small mb-3">{{ __('account.location_sharing_intro') }}</p>

                    <div id="location-sharing-unsupported" class="alert alert-warning small mb-0 d-none">
                        {{ __('account.location_sharing_unsupported') }}
                    </div>
                    <div id="location-sharing-blocked" class="alert alert-warning small mb-3 d-none">
                        {{ __('account.location_sharing_blocked') }}
                    </div>
                    <div id="location-sharing-error" class="alert alert-danger small mb-3 d-none"
                         data-message-unavailable="{{ __('common.location_sharing.position_unavailable') }}"
                         data-message-timeout="{{ __('common.location_sharing.timeout') }}"
                         data-message-not-saved="{{ __('common.location_sharing.not_saved') }}">
                        {{ __('common.location_sharing.error') }}
                    </div>

                    {{-- SZÁNDÉKOSAN nincs itt data-enabled attribútum: a kapcsoló
                         kezdőállapotát a JS a böngészőnkénti
                         `locationSharingEnabled` localStorage-flagből olvassa
                         (lásd resources/js/app.js initLocationSharingSettings()
                         docblockja). --}}
                    <div class="form-check form-switch fs-5 d-none">
                        <input type="checkbox" role="switch" id="location-sharing-toggle-button" class="form-check-input"
                               data-update-url="{{ route('account.location-sharing.update') }}">
                        <label class="form-check-label" for="location-sharing-toggle-button">{{ __('account.location_sharing_switch_label') }}</label>
                    </div>
                    <p class="text-muted small mt-2 mb-0">{{ __('account.location_sharing_browser_hint') }}</p>
                </div>
            </div>
        </div>

        {{-- Platinum kézi helyzet (App\Http\Controllers\LocationController::setManual()):
             a városok listáját országváltáskor a resources/js/manual-location.js
             tölti be, az első ország városait a szerver rendereli. --}}
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-airplane admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('account.manual_location_title') }}</h5>

                    @if ($manualCity)
                        <p class="mb-2">{{ __('account.manual_location_current', ['city' => $manualCity['name'].', '.($countries[$manualCity['country']] ?? $manualCity['country'])]) }}</p>
                        <form method="POST" action="{{ route('location.manual.destroy') }}" class="mb-3">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('account.manual_location_reset') }}</button>
                        </form>
                    @endif

                    @if ($canChangeLocation)
                        <p class="text-muted small mb-3">{{ __('account.manual_location_intro') }}</p>
                        <form method="POST" action="{{ route('location.manual.store') }}" id="manual-location-form"
                              data-cities-url="{{ route('location.cities') }}">
                            @csrf
                            <div class="mb-2">
                                <label for="manual-location-country" class="form-label small">{{ __('account.manual_location_country') }}</label>
                                <select id="manual-location-country" name="country" class="form-select form-select-sm">
                                    @foreach ($countries as $code => $name)
                                        <option value="{{ $code }}" @selected($code === $selectedCountry)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <label for="manual-location-filter" class="form-label small">{{ __('account.manual_location_filter') }}</label>
                                <input type="search" id="manual-location-filter" class="form-control form-control-sm" data-city-filter autocomplete="off">
                            </div>
                            <div class="mb-3">
                                <label for="manual-location-city" class="form-label small">{{ __('account.manual_location_city') }}</label>
                                <select id="manual-location-city" name="city_id" class="form-select form-select-sm @error('city_id') is-invalid @enderror" size="6" required @error('city_id') aria-invalid="true" aria-describedby="city_id-error" @enderror>
                                    @foreach ($cities as $city)
                                        <option value="{{ $city['id'] }}" @selected($city['id'] === ($manualCity['id'] ?? null))>{{ $city['name'] }}</option>
                                    @endforeach
                                </select>
                                <x-field-error field="city_id" />
                            </div>
                            <button type="submit" class="btn btn-outline-primary">{{ __('account.manual_location_save') }}</button>
                        </form>
                        <p class="text-muted small mt-3 mb-0">
                            {{ __('account.manual_location_attribution') }}
                            <a href="https://www.geonames.org/" target="_blank" rel="noopener">GeoNames</a>
                            (<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>)
                        </p>
                    @else
                        <p class="text-muted small mb-3">{{ __('account.manual_location_upsell') }}</p>
                        <a href="{{ route('subscription.index') }}" class="btn btn-outline-primary">{{ __('account.manual_location_upsell_button') }}</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Korábban a fiókom-oldalon is duplikálva volt - lásd fenti komment. --}}
        <div class="col-12 col-md-6">
            <div class="card h-100 d-none admin-dash-card" id="push-settings-card">
                <i class="bi bi-phone admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('notifications.push_title') }}</h5>
                    <p class="text-muted small mb-3">{{ __('notifications.push_intro') }}</p>

                    <div id="push-settings-not-configured" class="alert alert-warning small mb-0 d-none">
                        {{ __('notifications.push_not_configured') }}
                    </div>

                    <div id="push-settings-denied" class="alert alert-warning small mb-0 d-none">
                        {{ __('notifications.push_denied') }}
                    </div>

                    <div id="push-settings-unsupported" class="alert alert-warning small mb-0 d-none">
                        {{ __('notifications.push_unsupported') }}
                    </div>

                    <div id="push-settings-error" class="alert alert-danger small mb-3 d-none">
                        {{ __('notifications.push_error') }}
                    </div>

                    <div class="form-check form-switch fs-5 d-none">
                        <input type="checkbox" role="switch" id="push-toggle-button" class="form-check-input">
                        <label class="form-check-label" for="push-toggle-button">{{ __('notifications.push_switch_label') }}</label>
                    </div>
                    <p class="text-muted small mt-2 mb-0">{{ __('notifications.push_browser_hint') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
