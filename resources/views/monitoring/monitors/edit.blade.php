@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section class="form-section--spacious" :title="__('monitoring.form.edit_title')" :description="$monitor->name">
        <form method="POST" action="{{ route('monitors.update', $monitor) }}">
            @csrf
            @method('PATCH')
            @include('monitoring.monitors._form')
        </form>
    </x-form-section>
</div>
@endsection
