@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('qr.accept_title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-qr-code admin-dash-card-icon"></i>

                <div class="card-body text-center">
                    @if ($inviterProfile?->avatarUrl())
                        <img src="{{ $inviterProfile->avatarUrl() }}" alt="" class="rounded-circle mb-3" width="96" height="96" style="object-fit: cover;">
                    @endif

                    <p class="mb-4">
                        @if ($isOwnCode)
                            {{ __('qr.accept_own_code') }}
                        @else
                            {{ __('qr.accept_question', ['name' => $inviter->name]) }}
                        @endif
                    </p>

                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('home') }}" class="btn btn-outline-secondary">{{ __('qr.confirm_back') }}</a>
                        @unless ($isOwnCode)
                            <form method="POST" action="{{ route('qr.accept.store', ['qrCode' => $qrCode]) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary">{{ __('qr.accept_button') }}</button>
                            </form>
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
