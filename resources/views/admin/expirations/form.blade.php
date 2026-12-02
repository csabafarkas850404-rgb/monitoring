@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            {{-- h2, nem h1 - a breadcrumb már renderelt egy h1-et (admin.nav.expirations). --}}
            <h2 class="h4 mb-3">{{ $expiration->exists ? __('admin.expirations.edit') : __('admin.expirations.add') }}</h2>

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <form action="{{ $expiration->exists ? route('admin.expirations.update', $expiration) : route('admin.expirations.store') }}" method="POST">
                        @csrf
                        @if($expiration->exists) @method('PUT') @endif

                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="name" class="form-label" required>{{ __('admin.expirations.name') }}</x-input-label>
                            <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $expiration->name) }}" required maxlength="255">
                        </div>

                        <div class="mb-3">
                            <x-input-label for="category" class="form-label" required>{{ __('admin.expirations.category') }}</x-input-label>
                            <select name="category" id="category" class="form-select" required>
                                @foreach($categories as $category)
                                    <option value="{{ $category->value }}" @selected(old('category', $expiration->category?->value) === $category->value)>{{ $category->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <x-input-label for="expires_on" class="form-label" required>{{ __('admin.expirations.expires_on') }}</x-input-label>
                            <input type="date" name="expires_on" id="expires_on" class="form-control" style="max-width: 220px" value="{{ old('expires_on', $expiration->expires_on?->toDateString()) }}" required>
                        </div>

                        <div class="mb-3">
                            <x-input-label for="notes" class="form-label">{{ __('admin.expirations.notes') }}</x-input-label>
                            <textarea name="notes" id="notes" class="form-control" rows="3" maxlength="2000">{{ old('notes', $expiration->notes) }}</textarea>
                            <div class="form-text">{{ __('admin.expirations.notes_help') }}</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                            <a href="{{ route('admin.expirations.index') }}" class="btn btn-outline-secondary">{{ __('admin.expirations.back') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
