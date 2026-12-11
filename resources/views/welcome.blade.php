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
    <script type="application/ld+json">{!! \App\Support\StructuredData::landing(config('app.name'), $landingDescription, url('/'), $faqItems) !!}</script>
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
            {{-- Díszítő "élő állapot" mock-kártya (CSS-only, aria-hidden, nyelvfüggetlen: csak domainek és számok). --}}
            @php
                $mockRows = [
                    ['example.com', 'up', '99.98%', [5, 6, 5, 7, 6, 6, 8, 7, 6, 7, 6, 7, 8, 7]],
                    ['api.example.com', 'up', '99.95%', [4, 5, 6, 5, 7, 8, 6, 5, 6, 7, 6, 5, 6, 6]],
                    ['shop.example.com', 'down', '97.40%', [6, 7, 6, 8, 2, 2, 7, 6, 7, 6, 6, 5, 7, 6]],
                ];
            @endphp
            <div class="welcome-visual">
                <div class="welcome-mock">
                    <div class="welcome-mock__bar"><span></span><span></span><span></span></div>
                    @foreach ($mockRows as [$host, $state, $percent, $heights])
                        <div class="welcome-mock__row">
                            <span class="welcome-mock__dot welcome-mock__dot--{{ $state }}"></span>
                            <span class="welcome-mock__host">{{ $host }}</span>
                            <span class="welcome-mock__spark">
                                @foreach ($heights as $height)
                                    <i class="@if($height <= 2) is-bad @endif" style="height: {{ $height * 11 }}%"></i>
                                @endforeach
                            </span>
                            <span class="welcome-mock__pct">{{ $percent }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="welcome-chip"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> 99.9%</div>
            </div>
        </div>
    </section>

    {{-- Vendégeknek: képernyőkép-carousel egy Platinum csomagos, több ügyfelet kezelő fiók főbb oldalairól, asztali és
         mobil nézetben (a képeket a tests/Browser/ShowcaseScreenshotsTest + tests/Browser/showcase/optimize.py állítja
         elő, lásd public/images/showcase/<nyelv>/). Az automatikus léptetést a resources/js/app.js initShowcaseCarousel()
         vezérli (csökkentett mozgás beállításnál kikapcsolva). --}}
    @guest
        @php
            $showcaseLocale = in_array(app()->getLocale(), ['en', 'hu', 'de', 'fr', 'es'], true) ? app()->getLocale() : 'en';
            $showcaseSlides = ['monitors', 'monitor', 'monitor_audit', 'alerts', 'status_pages', 'status'];
            $showcaseImage = fn (string $slide, string $view): string => asset('images/showcase/'.$showcaseLocale.'/'.str_replace('_', '-', $slide).'-'.$view.'.webp');
        @endphp
        <section class="welcome-showcase" aria-labelledby="showcase-title">
            <div class="text-center mb-4">
                <h2 id="showcase-title" class="welcome-section-title">{{ __('pages.welcome.showcase_title') }}</h2>
                <p class="welcome-lead mx-auto">{{ __('pages.welcome.showcase_lead') }}</p>
            </div>

            <div id="showcase-carousel" class="carousel slide carousel-fade showcase-carousel" data-showcase-carousel role="region" aria-roledescription="carousel" aria-label="{{ __('pages.welcome.showcase_label') }}">
                <div class="carousel-inner">
                    @foreach ($showcaseSlides as $index => $slide)
                        <div class="carousel-item @if ($loop->first) active @endif" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} / {{ $loop->count }}">
                            <div class="showcase-slide">
                                <div class="showcase-shots">
                                    <div class="showcase-browser">
                                        <div class="showcase-browser__bar" aria-hidden="true"><span></span><span></span><span></span></div>
                                        <img src="{{ $showcaseImage($slide, 'desktop') }}" width="1280" height="806" alt="{{ __('pages.welcome.showcase_'.$slide.'_title') }}: {{ __('pages.welcome.showcase_'.$slide.'_text') }}" decoding="async">
                                    </div>
                                    <div class="showcase-phone" aria-hidden="true">
                                        <img src="{{ $showcaseImage($slide, 'mobile') }}" width="390" height="844" alt="" decoding="async">
                                    </div>
                                </div>
                                <div class="showcase-caption">
                                    <h3 class="showcase-caption__title">{{ __('pages.welcome.showcase_'.$slide.'_title') }}</h3>
                                    <p class="showcase-caption__text">{{ __('pages.welcome.showcase_'.$slide.'_text') }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <button class="showcase-nav showcase-nav--prev" type="button" data-bs-target="#showcase-carousel" data-bs-slide="prev" aria-label="{{ __('pages.welcome.showcase_prev') }}">
                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                </button>
                <button class="showcase-nav showcase-nav--next" type="button" data-bs-target="#showcase-carousel" data-bs-slide="next" aria-label="{{ __('pages.welcome.showcase_next') }}">
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>

                <div class="carousel-indicators showcase-dots">
                    @foreach ($showcaseSlides as $index => $slide)
                        <button type="button" data-bs-target="#showcase-carousel" data-bs-slide-to="{{ $index }}" @if ($loop->first) class="active" aria-current="true" @endif aria-label="{{ __('pages.welcome.showcase_go', ['n' => $loop->iteration]) }}"></button>
                    @endforeach
                </div>
            </div>
        </section>
    @endguest

    <section class="welcome-about">
        <h2 class="welcome-section-title">{{ __('pages.welcome.about_title') }}</h2>
        <div class="row g-4">
            <div class="col-12 col-md-6"><p>{{ __('pages.welcome.about_text_1') }}</p></div>
            <div class="col-12 col-md-6"><p>{{ __('pages.welcome.about_text_2') }}</p></div>
        </div>
    </section>

    <section class="row row-cols-1 row-cols-md-3 g-4 welcome-features">
        @foreach ([1 => 'speedometer2', 2 => 'broadcast', 3 => 'shield-check'] as $number => $icon)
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
