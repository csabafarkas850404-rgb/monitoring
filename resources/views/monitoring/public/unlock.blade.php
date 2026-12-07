@extends('monitoring.public.layout')

@section('content')
<div class="card mx-auto" style="max-width: 26rem">
    <div class="card-body p-4">
        <h1 class="h4 mb-3"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ $page->title }}</h1>
        <p class="text-body-secondary">{{ __('monitoring.status_page.password_required') }}</p>

        <form method="POST" action="{{ route('status-page.unlock', $page->slug) }}">
            @csrf
            <div class="mb-3">
                <label for="password" class="form-label">{{ __('monitoring.status_page.password_label') }}</label>
                <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" required autofocus
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <x-field-error field="password" />
            </div>
            <button type="submit" class="btn btn-primary w-100">{{ __('monitoring.status_page.unlock_button') }}</button>
        </form>
    </div>
</div>
@endsection
