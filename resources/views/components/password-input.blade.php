@props(['id'])

{{--
    Jelszó mező + jelszó megjelenítése/elrejtése ikon-gomb.

    Szándékosan NEM Bootstrap .input-group-ot használ (ahhoz a hívó oldalakon
    lévő <x-field-error> validációs üzenetet is be kellene költöztetni az
    input-group belsejébe, .has-validation osztállyal - lásd a Bootstrap
    input-group + validation dokumentációját), hanem egy position: relative
    wrapperben abszolút pozícióval ül a gomb az input jobb szélén (lásd
    resources/sass/app.scss .password-input-wrapper) - ez a meglévő
    hívó-oldali markup-ot (input, utána <x-field-error>) változatlanul hagyja.

    A gomb kizárólag a mező type="password"/"text" váltását végzi (lásd
    resources/js/app.js initPasswordToggles()) - a beírt jelszó sosem kerül
    máshova (nincs hálózati kérés, nincs másolás), csak láthatóvá válik.
--}}
<div class="password-input-wrapper">
    <input type="password" {{ $attributes->merge(['id' => $id, 'class' => 'form-control']) }}>
    <button type="button" class="password-toggle-btn" data-password-toggle
            data-show-label="{{ __('common.show_password') }}"
            data-hide-label="{{ __('common.hide_password') }}"
            aria-controls="{{ $id }}" aria-pressed="false"
            aria-label="{{ __('common.show_password') }}">
        <i class="bi bi-eye" aria-hidden="true"></i>
    </button>
</div>
