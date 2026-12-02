@extends('layouts.app')

@section('content')
<div class="container">
    {{-- Az onboarding 2. lépése: kötelező profilkép - lásd
         App\Http\Controllers\OnboardingController. A képet ugyanaz az
         avatar-manager komponens menti, mint a /profile oldalon (az
         eltávolítás gombja nélkül). A "Tovább" link a kép elmentéséig
         inaktív (resources/js/avatar-cropper.js applyAvatarUrl()). --}}
    <x-form-section :title="__('onboarding.avatar_title')" :description="__('onboarding.avatar_description')">
        <p class="small text-body-secondary mb-3">{{ __('onboarding.avatar_step') }}</p>

        <div class="card mb-3">
            <div class="card-body">
                <x-avatar-manager :profile="$profile" :removable="false" />
            </div>
        </div>

        <p id="onboarding-avatar-hint" class="form-text mb-2">{{ __('onboarding.avatar_required_hint') }}</p>
        <a href="{{ route('home') }}" class="btn btn-primary w-100 disabled" role="button" aria-disabled="true" tabindex="-1" aria-describedby="onboarding-avatar-hint" data-enable-on-avatar>
            {{ __('onboarding.avatar_continue') }}
        </a>
    </x-form-section>
</div>
@endsection
