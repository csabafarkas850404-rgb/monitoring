{{--
    Egységes oldalfejléc minden oldalon: cím (h1), alatta halk leírás (opcionális) és jobbra az elsődleges
    művelet (actions slot, opcionális). A régi partials/h1.blade.php is ezt rendereli, így az összes oldal
    ugyanazt a mintát kapja. A stílus: resources/sass/app.scss .page-header.

    :compact - sűrűbb oldalakhoz (admin), kisebb cím.
--}}
@props(['title', 'description' => null, 'compact' => false])

<header {{ $attributes->class(['page-header', 'page-header--compact' => $compact]) }}>
    <div class="page-header__text">
        <h1 class="page-header__title page-title-in">{{ $title }}</h1>

        @if ($description)
            <p class="page-header__description">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="page-header__actions">{{ $actions }}</div>
    @endisset
</header>
