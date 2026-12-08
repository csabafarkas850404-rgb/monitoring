@extends('layouts.app')

@php
    $title = __('monitoring.bot.title');
    $description = __('monitoring.bot.intro');
@endphp

@push('styles')
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ route('bot.show') }}">
@endpush

@section('content')
<div class="container">
    <x-page-header :title="$title" :description="$description" />

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.bot.ua_title') }}</h2>
            <p>{{ __('monitoring.bot.ua_text') }}</p>
            <p><code class="user-select-all text-break">{{ $userAgent }}</code></p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.bot.ips_title') }}</h2>
            <p>{{ __('monitoring.bot.ips_text') }}</p>
            @if ($ips === [])
                <p class="text-body-secondary mb-0">{{ __('monitoring.bot.ips_empty') }}</p>
            @else
                <ul class="mb-2">
                    @foreach ($ips as $ip)
                        <li><code>{{ $ip }}</code></li>
                    @endforeach
                </ul>
                <a href="{{ route('bot.ips') }}">{{ __('monitoring.bot.ips_plain') }}</a>
            @endif
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.bot.what_title') }}</h2>
            <p class="mb-0">{{ __('monitoring.bot.what_text') }}</p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h5">{{ __('monitoring.bot.stop_title') }}</h2>
            <p class="mb-2">{{ __('monitoring.bot.stop_text') }}</p>
            @if ($contact)
                <p class="mb-0"><a href="mailto:{{ $contact }}">{{ $contact }}</a></p>
            @endif
        </div>
    </div>
</div>
@endsection
