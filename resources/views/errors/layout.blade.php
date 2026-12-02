{{--
    Egységes hibaoldal (403, 404, 419, 429, 500, 503): önálló, a fő layouttól függetlenül renderel (egy 500-as hibánál
    se függjön az adatbázistól, a session-től vagy a user-től). A kód-specifikus nézetek (errors/404.blade.php...)
    csak a $code, $title és $text értékeket adják. Szöveg: lang/*/errors.php. Stílus: resources/sass/_error-page.scss.
--}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | {{ config('app.name', 'Laravel') }}</title>

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#f8fafc" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f172a" media="(prefers-color-scheme: dark)">

    <script>
        (function () {
            try {
                document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('theme') === 'dark' ? 'dark' : 'light');
            } catch (e) {}
        })();
    </script>

    {{-- Hiányzó Vite-manifestnél (pl. fejlesztés közben, build nélkül) a vite nem dobhat újabb hibát a hibaoldalon. --}}
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/sass/app.scss'])
    @endif
</head>
<body class="error-page">
    <main class="error-page__card">
        <x-brand-mark class="error-page__mark" />

        <p class="error-page__code">{{ $code }}</p>
        <h1 class="error-page__title">{{ $title }}</h1>
        <p class="error-page__text">{{ $text }}</p>

        <div class="error-page__actions">
            <a href="{{ url('/') }}" class="btn btn-primary">{{ __('errors.home') }}</a>
            @if ($reload ?? false)
                <button type="button" class="btn btn-outline-secondary" onclick="window.location.reload()">{{ __('errors.reload') }}</button>
            @else
                <button type="button" class="btn btn-outline-secondary" onclick="window.history.length > 1 ? window.history.back() : window.location.assign('{{ url('/') }}')">{{ __('errors.back') }}</button>
            @endif
        </div>
    </main>
</body>
</html>
