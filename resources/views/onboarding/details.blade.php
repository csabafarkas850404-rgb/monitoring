@extends('layouts.app')

@section('content')
<div class="container">
    {{-- Az onboarding 1. lépése: becenév, születési dátum, nem - lásd
         App\Http\Controllers\OnboardingController. A /profile oldaltól
         különálló aloldal. --}}
    <x-form-section :title="__('onboarding.details_title')" :description="__('onboarding.details_description')">
        <x-slot:aside>
            <x-form-note tone="safe" icon="person" :title="__('profile.name_label')">
                {{ __('auth.form_aside.name_text') }}
            </x-form-note>

            <x-form-note tone="safe" icon="cake2" :title="__('auth.form_aside.birthdate_title')">
                {{ __('auth.form_aside.birthdate_text') }}
            </x-form-note>

            <x-form-note icon="lock" :title="__('onboarding.gender_title')">
                {{ __('onboarding.gender_text') }}
            </x-form-note>
        </x-slot:aside>

        <p class="small text-body-secondary mb-3">{{ __('onboarding.details_step') }}</p>

        <form method="POST" action="{{ route('onboarding.details.store') }}">
            @csrf

            <x-required-note />

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <x-input-label for="name" class="form-label" required>{{ __('profile.name_label') }}</x-input-label>
                    <input id="name" type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required autocomplete="nickname" autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    <x-field-error field="name" />
                </div>

                <div class="col-md-6">
                    <x-input-label for="birthdate" class="form-label" required>{{ __('auth.birthdate') }}</x-input-label>
                    <input id="birthdate" type="date" class="form-control @error('birthdate') is-invalid @enderror" name="birthdate" value="{{ old('birthdate') }}" max="{{ $maxBirthdate }}" required autocomplete="bday" @error('birthdate') aria-invalid="true" aria-describedby="birthdate-error" @enderror>
                    <x-field-error field="birthdate" />
                </div>
            </div>

            <div class="mb-4">
                <x-gender-radios />
            </div>

            <button type="submit" class="btn btn-primary w-100">{{ __('onboarding.details_submit') }}</button>
        </form>
    </x-form-section>
</div>
@endsection
