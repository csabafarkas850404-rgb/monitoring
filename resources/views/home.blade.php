@extends('layouts.app')

@section('content')
<div class="container welcome">
    {{-- Üdvözlő szekció: a bevezető szöveg (lang/*/pages.php, 'home_page.lead') helyőrző, a
         valódi szöveg később váltja. A felépítés a nyitóoldaléval (welcome.blade.php) azonos. --}}
    <section>
        <h1 class="welcome-title page-title-in">{{ __('pages.home_page.greeting', ['name' => auth()->user()->name]) }}</h1>
        <p class="welcome-lead">{{ __('pages.home_page.lead') }}</p>
    </section>

    <section class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-4">
        @foreach ([
            ['profile.edit', 'person', __('profile.title'), 1],
            ['account.edit', 'gear', __('account.title'), 2],
            ['subscription.index', 'arrow-repeat', __('subscription.title'), 3],
            ['support.report.index', 'life-preserver', __('support.nav_label'), 4],
        ] as [$routeName, $icon, $label, $number])
            <div class="col">
                <a href="{{ route($routeName) }}" class="card h-100 welcome-feature home-tile text-decoration-none">
                    <div class="card-body p-4">
                        <span class="welcome-feature__icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <h2 class="h5 mt-3 text-body-emphasis">{{ $label }}</h2>
                        <p class="text-body-secondary mb-0">{{ __('pages.home_page.tile_text') }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </section>

    <section class="card">
        <div class="card-body p-4 p-lg-5">
            <h2 class="welcome-section-title">{{ __('pages.home_page.notes_title') }}</h2>
            <div class="row g-4">
                <div class="col-12 col-md-6"><p class="mb-0">{{ __('pages.home_page.notes_text_1') }}</p></div>
                <div class="col-12 col-md-6"><p class="mb-0">{{ __('pages.home_page.notes_text_2') }}</p></div>
            </div>
        </div>
    </section>
</div>
@endsection
