{{--
    A nyelvválasztó (App\View\Components\LanguageSelector). Két változat: az alap (Fiókom oldal, látható címkével), és a `compact`
    attribútummal kért kicsi, inline változat (lábléc - vendégként is
    elérhető, lásd layouts/app.blade.php). Ha egy oldalon kettő is
    megjelenik, a `select-id` attribútum ad egyedi azonosítót.
--}}
@php
    $compact = $attributes->has('compact');
    $selectId = $attributes->get('select-id', 'language-selector-locale');
@endphp
<form method="POST" action="{{ $action }}" class="mb-0 @if ($compact) d-inline-flex align-items-center gap-1 @endif" data-language-selector>
    @csrf

    @if ($method !== 'POST')
        @method($method)
    @endif

    @if ($compact)
        <i class="bi bi-translate" aria-hidden="true"></i>
    @endif
    <label for="{{ $selectId }}" class="@if ($compact) visually-hidden @else form-label @endif">{{ __('language-selector.language') }}</label>
    <select
        id="{{ $selectId }}"
        name="locale"
        class="form-select @if ($compact) form-select-sm w-auto @endif"
        aria-describedby="{{ $selectId }}-hint"
        onchange="this.form.submit()"
    >
        @foreach ($locales as $locale => $label)
            <option lang="{{ $locale }}" value="{{ $locale }}" @selected($locale === $currentLocale)>{{ $label }}</option>
        @endforeach
    </select>
    <span
        id="{{ $selectId }}-hint"
        class="visually-hidden"
    >{{ __('language-selector.change_hint') }}</span>

    <noscript>
        <button type="submit" class="btn btn-sm btn-outline-secondary @if (! $compact) mt-2 @endif">{{ __('language-selector.apply') }}</button>
    </noscript>
</form>
