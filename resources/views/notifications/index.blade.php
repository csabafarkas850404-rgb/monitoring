@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('notifications.title')" :description="__('notifications.settings_intro')">
        <x-slot:aside>
            <x-form-note icon="bell" :title="__('notifications.aside_what_title')">
                {{ __('notifications.aside_what_text') }}
            </x-form-note>

            <x-form-note tone="safe" icon="bell-slash" :title="__('notifications.aside_alerts_title')">
                {{ __('notifications.alert_channels_note') }}
                <a href="{{ route('alert-channels.index') }}">{{ __('notifications.alert_channels_link') }}</a>
            </x-form-note>
        </x-slot:aside>

        {{-- Push-beállítások (resources/js/app.js initPushSettings(), resources/js/push.js): a kártya d-none-nal indul, a JS mutatja meg. --}}
        <div id="push-settings-card" class="d-none">
            <h2 class="h5 text-primary">{{ __('notifications.push_title') }}</h2>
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

        {{-- Csak akkor látszik, ha a böngésző nem támogatja az értesítéseket (a kártya ilyenkor rejtve marad). --}}
        <p id="push-settings-unavailable" class="text-muted mb-0 d-none">{{ __('notifications.push_unavailable') }}</p>
    </x-form-section>
</div>
@endsection
