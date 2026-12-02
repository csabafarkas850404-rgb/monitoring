@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('qr.title')])

    <div class="card admin-dash-card">
        <i class="bi bi-qr-code admin-dash-card-icon"></i>
        <div class="card-body qr-invite-page">
            {!! $qrCode !!}

            <div class="mt-3">
                <a href="{{ route('qr.confirm') }}" class="btn btn-outline-primary">
                    <i class="bi bi-arrow-repeat"></i> {{ __('qr.regenerate_button') }}
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
