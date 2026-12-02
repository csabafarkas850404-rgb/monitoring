{{--
    Üres állapot: ikon egy lágy körben, (opcionális) cím, magyarázó szöveg és (opcionális) fő művelet a slotban.
    A JS-ben rajzolt rácsok (discover/matches) ugyanezt a markupot építik (resources/js/grid-empty-state.js).
    Stílus: resources/sass/_empty-state.scss.

    :icon  - Bootstrap Icons név (pl. 'inbox')
    :title - rövid cím (opcionális)
    :text  - magyarázó szöveg
--}}
@props(['icon' => 'inbox', 'title' => null, 'text' => null])

<div {{ $attributes->class(['empty-state']) }}>
    <span class="empty-state__icon" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>

    @if ($title)
        <h2 class="empty-state__title">{{ $title }}</h2>
    @endif

    @if ($text)
        <p class="empty-state__text">{{ $text }}</p>
    @endif

    @if (! $slot->isEmpty())
        <div class="empty-state__actions">{{ $slot }}</div>
    @endif
</div>
