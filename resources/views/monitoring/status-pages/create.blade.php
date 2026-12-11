@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section class="form-section--spacious" :title="__('monitoring.status_page.create_title')" :description="__('monitoring.status_page.create_description')">
        <x-slot:aside>
            <x-form-note icon="shield-check" tone="safe" :title="__('monitoring.status_page.public_note_title')">{{ __('monitoring.status_page.public_note') }}</x-form-note>
        </x-slot:aside>

        <form method="POST" action="{{ route('status-pages.store') }}">
            @csrf
            @include('monitoring.status-pages._form')
        </form>
    </x-form-section>
</div>
@endsection
