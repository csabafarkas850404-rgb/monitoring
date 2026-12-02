{{--
    A nem kiválasztása (kötelező) - a social és a telefonos regisztrációs
    űrlapon, valamint a jelszavas regisztráció utáni onboarding első
    lépésén (onboarding/details.blade.php) kérjük be a születési dátum
    mellett, a profil ezzel együtt jön létre. A nem később nem módosítható (lásd
    ProfileController::update()). A profil-oldal (profile/edit.blade.php) a
    saját, ugyanilyen jelölésű változatát használja.
--}}
<x-input-label id="gender-label" class="form-label" required>{{ __('profile.gender_label') }}</x-input-label>
<div role="group" aria-labelledby="gender-label" @error('gender') aria-describedby="gender-error" @enderror>
    @foreach (\App\Enums\Gender::cases() as $gender)
        <div class="form-check form-check-inline">
            <input type="radio" name="gender" id="gender_{{ $gender->value }}"
                   class="form-check-input @error('gender') is-invalid @enderror"
                   value="{{ $gender->value }}"
                   @checked(old('gender') === $gender->value) required>
            <label class="form-check-label" for="gender_{{ $gender->value }}">
                {{ $gender->label() }}
            </label>
        </div>
    @endforeach
    <x-field-error field="gender" class="d-block" />
</div>
