@php
    $types = [
        'success' => 'alert-success',
        'error'   => 'alert-danger',
        'warning' => 'alert-warning',
        'info'    => 'alert-info',
        'status'  => 'alert-primary'
    ];

    // A flash-sel szemben a köztes átirányításokat is túléli: az első
    // kirajzolt oldal mutatja meg és törli (lásd
    // App\Services\UnverifiedAccountClaimService::NOTICE_SESSION_KEY).
    $persistentWarning = session()->pull(\App\Services\UnverifiedAccountClaimService::NOTICE_SESSION_KEY);
@endphp

<div class="flash-messages">
    @foreach ($types as $key => $class)
        @if (session()->has($key))
            <div class="alert {{ $class }} alert-dismissible fade show" role="alert">
                {{ session($key) }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('common.close') }}"></button>
            </div>
        @endif
    @endforeach
    @if ($persistentWarning)
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            {{ $persistentWarning }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('common.close') }}"></button>
        </div>
    @endif
</div>
