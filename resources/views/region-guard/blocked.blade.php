@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card border-0">
                <div class="card-header bg-danger text-white py-3">
                    <h4 class="mb-0">{{ __('region-guard.title') }}</h4>
                </div>
                <div class="card-body">
                    <p>{{ __('region-guard.intro') }}</p>
                    <p>
                        {{ __('region-guard.available_at', ['time' => $availableAt->translatedFormat('Y. m. d. H:i')]) }}
                    </p>

                    <form action="{{ route('logout') }}" method="POST" class="mt-4">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">{{ __('region-guard.logout') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
