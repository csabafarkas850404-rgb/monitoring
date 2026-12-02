@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('profile.title'), 'description' => __('profile.page_description')])
    <div class="row g-4">
        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-person-vcard admin-dash-card-icon"></i>
                <div class="card-body">
                    <h5 class="card-title text-primary">{{ __('profile.title') }}</h5>

                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PATCH')

                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="name" class="form-label" required>{{ __('profile.name_label') }}</x-input-label>
                            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name', auth()->user()->name) }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            <x-field-error field="name" />
                        </div>

                        {{-- A születési dátum egyszer, a regisztrációkor adható meg - csak
                             akkor szerkeszthető itt, ha sem a profilban, sem a session-ben
                             nincs meg (lásd ProfileController::edit()). --}}
                        <div class="mb-3">
                            @if ($birthdate)
                                <x-input-label for="birthdate-readonly" class="form-label">{{ __('profile.birthdate_label') }}</x-input-label>
                                <input id="birthdate-readonly" type="text" class="form-control" disabled value="{{ $birthdate->format('Y.m.d.') }}">
                            @else
                                <x-input-label for="birthdate" class="form-label" required>{{ __('profile.birthdate_label') }}</x-input-label>
                                <input id="birthdate" type="date" name="birthdate" class="form-control @error('birthdate') is-invalid @enderror"
                                       value="{{ old('birthdate') }}" max="{{ $maxBirthdate }}" required
                                       @error('birthdate') aria-invalid="true" aria-describedby="birthdate-error" @enderror>
                                <x-field-error field="birthdate" />
                            @endif
                        </div>

                        <button type="submit" class="btn btn-primary">{{ __('profile.save_button') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-image admin-dash-card-icon"></i>
                <div class="card-body">
                    <x-avatar-manager :profile="$profile" />
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
