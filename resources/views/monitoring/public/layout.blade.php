<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->title }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/sass/app.scss'])
</head>
<body class="bg-body-tertiary">
    <main id="main-content" class="container py-5" style="max-width: 52rem">
        @yield('content')

        <footer class="text-center small text-body-secondary mt-5">
            {{ __('monitoring.status_page.powered_by') }} <a href="{{ url('/') }}" class="text-body-secondary">{{ config('app.name') }}</a>
        </footer>
    </main>
</body>
</html>
