@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section class="form-section--spacious" :title="__('monitoring.form.create_title')" :description="__('monitoring.form.create_description')">
        <x-slot:aside>
            <x-form-note :title="__('monitoring.form.first_check_title')">{{ __('monitoring.form.first_check_note') }}</x-form-note>
            <x-form-note icon="shield-check" tone="safe" :title="__('monitoring.form.public_only_title')">{{ __('monitoring.form.public_only_note') }}</x-form-note>
        </x-slot:aside>

        <form method="POST" action="{{ route('monitors.store') }}">
            @csrf
            @include('monitoring.monitors._form')
        </form>
    </x-form-section>
</div>
@endsection
