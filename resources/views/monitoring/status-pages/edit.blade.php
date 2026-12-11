@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section class="form-section--spacious" :title="__('monitoring.status_page.edit_title')" :description="$page->title">
        <form method="POST" action="{{ route('status-pages.update', $page) }}">
            @csrf
            @method('PATCH')
            @include('monitoring.status-pages._form')
        </form>
    </x-form-section>
</div>
@endsection
