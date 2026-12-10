@extends('layouts.app')

@section('content')
<div class="container welcome">
    <section>
        <h1 class="welcome-title page-title-in">{{ __('pages.home_page.greeting', ['name' => auth()->user()->name]) }}</h1>
        <p class="welcome-lead">{{ __('pages.home_page.lead') }}</p>
    </section>

    <section class="card">
        <div class="card-body p-4 p-lg-5 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <h2 class="welcome-section-title mb-2">{{ __('pages.home_page.first_title') }}</h2>
                <p class="mb-0 text-body-secondary">{{ __('pages.home_page.first_text') }}</p>
            </div>
            <a href="{{ route('monitors.create') }}" class="btn btn-primary btn-lg flex-shrink-0"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('pages.home_page.first_cta') }}</a>
        </div>
    </section>

    <section>
        <h2 class="h5 mb-3">{{ __('pages.home_page.next_title') }}</h2>
        <div class="row row-cols-1 row-cols-lg-3 g-3">
            @foreach ([
                ['channel', 'alert-channels.index', 'envelope-at', $hasChannel],
                ['status', 'status-pages.index', 'broadcast', $hasStatusPage],
                ['billing', 'billing.edit', 'receipt', $hasBilling],
            ] as [$key, $routeName, $icon, $done])
                <div class="col">
                    <div class="card h-100 home-step">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-start">
                                <span class="welcome-feature__icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                                @if ($done)
                                    <span class="badge text-bg-success"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ __('pages.home_page.done') }}</span>
                                @endif
                            </div>
                            <h3 class="h6 mt-3 text-body-emphasis">{{ __('pages.home_page.step_'.$key.'_title') }}</h3>
                            <p class="text-body-secondary small">{{ __('pages.home_page.step_'.$key.'_text') }}</p>
                            <a href="{{ route($routeName) }}" class="btn btn-sm btn-outline-secondary">{{ __('pages.home_page.step_'.$key.'_cta') }}</a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-4">
        @foreach ([
            ['profile.edit', 'person', __('profile.title'), 'tile_profile'],
            ['account.edit', 'gear', __('account.title'), 'tile_account'],
            ['subscription.index', 'arrow-repeat', __('subscription.title'), 'tile_subscription'],
            ['support.report.index', 'life-preserver', __('support.nav_label'), 'tile_support'],
        ] as [$routeName, $icon, $label, $textKey])
            <div class="col">
                <a href="{{ route($routeName) }}" class="card h-100 welcome-feature home-tile text-decoration-none">
                    <div class="card-body p-4">
                        <span class="welcome-feature__icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <h2 class="h5 mt-3 text-body-emphasis">{{ $label }}</h2>
                        <p class="text-body-secondary mb-0">{{ __('pages.home_page.'.$textKey) }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </section>
</div>
@endsection
