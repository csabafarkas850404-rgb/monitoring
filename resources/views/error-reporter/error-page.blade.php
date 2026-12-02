@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-12">
                <div class="card admin-dash-card">
                    <i class="bi bi-exclamation-triangle admin-dash-card-icon"></i>
                    <div class="card-header">{{ trans('error-reporter.error_title') }}</div>
                    <div class="card-body">
                        @php
                            $translatedRoute = \App\Support\ErrorReporting\RouteNameTranslator::translate($error->route_name);
                            $headingText = trans('error-reporter.error_prefix_text', ['route' => $translatedRoute]);
                        @endphp
                        <h1 class="text-danger h4 mb-4">{{ $headingText }}</h1>
                        @if (!session('success') && !$hasSubscribed)
                            <p class="text-muted mb-4">{{ trans('error-reporter.subscribe_text') }}</p>
                        @endif

                        @if(session('success'))
                            {{-- A globális <x-flash-message /> (layouts/app.blade.php)
                                 már megjeleníti a "sikeresen feliratkoztál"
                                 flash-üzenetet - itt nincs saját, duplikált alert. --}}
                        @elseif($hasSubscribed)
                            <div class="alert alert-info" role="alert">
                                {{ trans('error-reporter.already_subscribed') }}
                            </div>
                        @else
                            <form action="{{ route('error-reporter.subscribe') }}" method="POST">
                                @csrf
                                <input type="hidden" name="error_token" value="{{ $subscribeToken }}">

                                <x-required-note />

                                <div class="mb-3">
                                    <x-input-label for="email" class="form-label" required>{{ trans('error-reporter.email_label') }}</x-input-label>
                                    {{-- Bejelentkezettnél a fiók címe a cél (szerveroldalon is), itt csak megjelenik. --}}
                                    <input type="email" name="email" value="{{ $user?->email }}" id="email" class="form-control" autocomplete="email" required aria-required="true" @readonly(filled($user?->email))>
                                    @error('error_token')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                </div>

                                <button type="submit" class="btn btn-primary">
                                    {{ trans('error-reporter.subscribe_btn') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
