@extends('layouts.app')

@php
    $title = __('monitoring.tools.items.'.$tool.'.title');
    $description = __('monitoring.tools.items.'.$tool.'.description');
@endphp

@push('styles')
    {{-- SEO: az eszköz-oldalak a keresőből érkező belépők, ezért saját leírás, canonical és Open Graph jelölés. --}}
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ route('tools.show', $tool) }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ route('tools.show', $tool) }}">
@endpush

@section('content')
<div class="container">
    <x-page-header :title="__('monitoring.tools.items.'.$tool.'.h1')" :description="__('monitoring.tools.items.'.$tool.'.intro')" />

    <div class="card mb-4">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('tools.run', $tool) }}#result-title" class="row g-3 align-items-end" data-turbo="false">
                @csrf
                <div class="col-12 col-md">
                    <label for="tool-url" class="form-label">{{ __('monitoring.tools.form_label') }}</label>
                    <input type="text" name="url" id="tool-url" value="{{ $url }}" maxlength="2048" required autocomplete="url" inputmode="url"
                           class="form-control form-control-lg @error('url') is-invalid @enderror" placeholder="{{ __('monitoring.tools.form_placeholder') }}"
                           @error('url') aria-invalid="true" aria-describedby="url-error" @enderror>
                    <x-field-error field="url" />
                </div>
                <div class="col-12 col-md-auto">
                    <button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-search" aria-hidden="true"></i> {{ __('monitoring.tools.run_button') }}</button>
                </div>
                <div class="col-12"><x-turnstile /></div>
            </form>
            <p class="small text-body-secondary mb-0">{{ __('monitoring.tools.run_note') }}</p>
        </div>
    </div>

    @if ($result)
        <section aria-labelledby="result-title" class="mb-4">
            <h2 id="result-title" class="h4 mb-3">{{ __('monitoring.tools.result_title', ['url' => $result['url']]) }}</h2>
            @include('monitoring.tools._result_'.str_replace('-', '_', $tool), ['result' => $result])
        </section>

        <section class="card border-primary mb-4" aria-labelledby="cta-title">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h2 id="cta-title" class="h5 mb-1">{{ __('monitoring.tools.cta_title') }}</h2>
                    <p class="mb-0 text-body-secondary">{{ __('monitoring.tools.cta_text') }}</p>
                </div>
                @auth
                    <a href="{{ route('monitors.create', ['url' => $result['url']]) }}" class="btn btn-primary btn-lg">{{ __('monitoring.tools.cta_add') }}</a>
                @else
                    <a href="{{ route('register') }}" class="btn btn-primary btn-lg">{{ __('monitoring.tools.cta_register') }}</a>
                @endauth
            </div>
        </section>

        @include('monitoring.tools._share', ['tool' => $tool])
    @endif

    <section aria-labelledby="other-tools" class="mb-5">
        <h2 id="other-tools" class="h5">{{ __('monitoring.tools.other_tools') }}</h2>
        <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
            @foreach (\App\Domain\Monitoring\Services\FreeAuditService::TOOLS as $other)
                @continue($other === $tool)
                <li><a href="{{ route('tools.show', $other) }}">{{ __('monitoring.tools.items.'.$other.'.name') }}</a></li>
            @endforeach
        </ul>
    </section>
</div>
@endsection
