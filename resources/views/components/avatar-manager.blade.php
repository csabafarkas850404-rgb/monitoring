@props(['profile', 'heading' => null, 'removable' => true])

{{--
    Megosztott profilkép-kezelő widget - a /profile és a /account oldal
    Profil card-ja is ezt rendereli, hogy egy helyen legyen karbantartva a
    feltöltés+vágás (resources/js/avatar-cropper.js). Mindkét oldalon csak EGY
    példány renderelődik egyszerre, így a JS-oldali
    `getElementById('avatar-cropper')` (lásd avatar-cropper.js
    initAvatarCropper()) változtatás nélkül működik.

    A `removable` prop (alapból igaz) az eltávolítás gombját kapcsolja.

    A `heading` prop opcionális - alapból a "Profilkép" fordítási kulcsot
    mutatja, de a hívó felülírhatja (pl. account/edit.blade.php a
    felhasználó nevét adja át helyette).
--}}
<h5 class="card-title text-primary">{{ $heading ?? __('profile.avatar_title') }}</h5>
<div id="avatar-cropper" data-upload-url="{{ route('profile.avatar.update') }}"
     data-error-upload="{{ __('profile.avatar_upload_error') }}"
     data-error-throttled="{{ __('profile.avatar_throttled') }}"
     data-saved-label="{{ __('profile.avatar_saved') }}"
     data-error-invalid-type="{{ __('profile.avatar_upload_error') }}">
    <div class="avatar-cropper-current mb-3">
        @if ($profile?->avatarUrl())
            <img src="{{ $profile->avatarUrl() }}" alt="" class="avatar-cropper-avatar-img" data-avatar-preview>
        @else
            <div class="avatar-cropper-placeholder" data-avatar-placeholder>
                {{ mb_substr(auth()->user()->name, 0, 1) }}
            </div>
        @endif
    </div>

    {{-- Az eltávolítás gomb kép nélkül is renderelődik (d-none): egy feltöltés után a JS (applyAvatarUrl())
         oldalújratöltés nélkül jeleníti meg. --}}
    <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
        @if ($removable)
            <form method="POST" action="{{ route('profile.avatar.destroy') }}" class="{{ $profile?->avatarUrl() ? '' : 'd-none' }}" data-remove-avatar
                  onsubmit="return confirm(@js(__('profile.avatar_remove_confirm')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash" aria-hidden="true"></i> {{ __('profile.avatar_remove_button') }}
                </button>
            </form>
        @endif
    </div>

    <div class="avatar-cropper-dropzone" data-dropzone tabindex="0" role="button">
        <span>{{ __('profile.avatar_dropzone_hint') }}</span>
        <input type="file" accept="image/*" class="d-none" data-file-input>
    </div>

    <div class="avatar-cropper-editor d-none" data-editor>
        <div class="avatar-cropper-circle" data-circle>
            <img data-cropper-image alt="">
        </div>

        <label class="form-label mt-3 d-block">
            {{ __('profile.avatar_zoom_label') }}
            <input type="range" class="form-range" min="1" max="3" step="0.01" value="1" data-zoom-range>
        </label>

        <div class="d-flex gap-2 justify-content-center">
            <button type="button" class="btn btn-primary" data-save-avatar>
                {{ __('profile.avatar_save_button') }}
            </button>
            <button type="button" class="btn btn-outline-secondary" data-cancel-avatar>
                {{ __('profile.avatar_cancel_button') }}
            </button>
        </div>
    </div>

    <div class="alert alert-danger mt-3 d-none" data-avatar-error></div>
</div>
