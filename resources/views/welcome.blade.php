@extends('layouts.app')

@php
    // SEO: a nyitóoldal a fő belépő, saját cím, leírás, canonical, Open Graph és strukturált adat (lásd monitoring.landing.*).
    $title = __('monitoring.landing.meta_title');
    $landingDescription = __('pages.welcome.lead');
    $faqItems = collect(range(1, 5))->map(fn ($n) => ['question' => __('monitoring.landing.faq.q'.$n), 'answer' => __('monitoring.landing.faq.a'.$n)])->all();
@endphp

@push('styles')
    <meta name="description" content="{{ $landingDescription }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $landingDescription }}">
    <meta property="og:url" content="{{ url('/') }}">
    <script type="application/ld+json">{!! \App\Domain\Monitoring\Support\StructuredData::landing(config('app.name'), $landingDescription, url('/'), $faqItems) !!}</script>
@endpush

@section('content')
<div class="container welcome">
    {{-- Hős-szekció: a címet és a bevezetőt (lang/*/pages.php, 'welcome.title'/'welcome.lead')
         később a valódi bemutatkozó szöveg váltja, a felépítés marad. --}}
    <section class="welcome-hero row align-items-center g-4 g-lg-5">
        <div class="col-12 col-lg-7">
            <h1 class="welcome-title page-title-in">{{ __('pages.welcome.title') }}</h1>
            <p class="welcome-lead">{{ __('pages.welcome.lead') }}</p>

            <div class="d-flex flex-wrap gap-2 mt-4">
                @guest
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="btn btn-primary btn-lg px-4">{{ __('auth.Register') }}</a>
                    @endif
                    @if (Route::has('login'))
                        <a href="{{ route('login') }}" class="btn btn-outline-primary btn-lg px-4">{{ __('auth.Login') }}</a>
                    @endif
                    <a href="{{ route('tools.show', 'website-audit') }}" class="btn btn-link btn-lg">{{ __('monitoring.tools.items.website-audit.name') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                @else
                    <a href="{{ route('home') }}" class="btn btn-primary btn-lg px-4">{{ __('pages.welcome.cta_home') }}</a>
                @endguest
            </div>
        </div>

        <div class="col-12 col-lg-5" aria-hidden="true">
            <div class="welcome-visual">
                <div class="welcome-visual__card welcome-visual__card--back"><i class="bi bi-stars"></i></div>
                <div class="welcome-visual__card welcome-visual__card--front">
                    <i class="bi bi-rocket-takeoff-fill"></i>
                    <span class="welcome-visual__line"></span>
                    <span class="welcome-visual__line welcome-visual__line--short"></span>
                </div>
            </div>
        </div>
    </section>

    <section class="welcome-about">
        <h2 class="welcome-section-title">{{ __('pages.welcome.about_title') }}</h2>
        <div class="row g-4">
            <div class="col-12 col-md-6"><p>{{ __('pages.welcome.about_text_1') }}</p></div>
            <div class="col-12 col-md-6"><p>{{ __('pages.welcome.about_text_2') }}</p></div>
        </div>
    </section>

    <section class="row row-cols-1 row-cols-md-3 g-4 welcome-features">
        @foreach ([1 => 'compass', 2 => 'people', 3 => 'shield-check'] as $number => $icon)
            <div class="col">
                <div class="card h-100 welcome-feature">
                    <div class="card-body p-4">
                        <span class="welcome-feature__icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <h3 class="h5 mt-3">{{ __('pages.welcome.feature_'.$number.'_title') }}</h3>
                        <p class="text-body-secondary mb-0">{{ __('pages.welcome.feature_'.$number.'_text') }}</p>
                    </div>
                </div>
            </div>
        @endforeach
    </section>

    @include('monitoring.landing._sections')

    @guest
        @if (Route::has('register'))
            <section class="welcome-cta card">
                <div class="card-body p-4 p-lg-5 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <h2 class="h4 mb-0">{{ __('pages.welcome.cta_title') }}</h2>
                    <a href="{{ route('register') }}" class="btn btn-primary btn-lg px-4">{{ __('auth.Register') }}</a>
                </div>
            </section>
        @endif
    @endguest
</div>
@endsection
