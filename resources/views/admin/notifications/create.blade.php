@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.notifications.what')" :how="__('admin.help.notifications.how')" :when="__('admin.help.notifications.when')" />

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.notifications.user_search_title') }}</div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.notifications.create') }}" class="row g-3 align-items-end">
                <div class="col-12">
                    <x-required-note class="mb-2" />
                </div>
                <div class="col-md-10">
                    <x-input-label for="user_query" class="form-label" required>{{ __('admin.notifications.user_search_title') }}</x-input-label>
                    <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}"
                           placeholder="{{ __('admin.notifications.user_search_placeholder') }}" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.notifications.search') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if($userQuery)
        @if(! $foundUser)
            <div class="alert alert-warning">{{ __('admin.notifications.user_not_found') }}</div>
        @else
            <div class="card mb-4">
                <div class="card-header">{{ __('admin.notifications.send_to_user_title', ['name' => $foundUser->name]) }}</div>
                <div class="card-body">
                    <p class="text-muted small mb-3">{{ $foundUser->name }} &lt;{{ $foundUser->email }}&gt;</p>
                    <form method="POST" action="{{ route('admin.notifications.send-to-user') }}">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $foundUser->id }}">

                        <x-required-note />
                        <div class="mb-3">
                            <x-input-label class="form-label" required>{{ __('admin.notifications.title_label') }}</x-input-label>
                            <input type="text" name="title" class="form-control" maxlength="255" required>
                        </div>
                        <div class="mb-3">
                            <x-input-label class="form-label" required>{{ __('admin.notifications.body_label') }}</x-input-label>
                            <textarea name="body" class="form-control" rows="3" maxlength="2000" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('admin.notifications.url_label') }}</label>
                            <input type="text" name="url" class="form-control" maxlength="2048" placeholder="/chat">
                        </div>
                        <button type="submit" class="btn btn-primary">{{ __('admin.notifications.send_to_user_button') }}</button>
                    </form>
                </div>
            </div>
        @endif
    @endif

    <div class="card border-danger">
        <div class="card-header text-danger-emphasis">{{ __('admin.notifications.send_to_all_title') }}</div>
        <div class="card-body">
            <div class="alert alert-warning">{{ __('admin.notifications.send_to_all_warning') }}</div>
            <form method="POST" action="{{ route('admin.notifications.send-to-all') }}"
                  onsubmit="return confirm(@js(__('admin.notifications.send_to_all_confirm')))">
                @csrf

                <x-required-note />
                <div class="mb-3">
                    <x-input-label class="form-label" required>{{ __('admin.notifications.title_label') }}</x-input-label>
                    <input type="text" name="title" class="form-control" maxlength="255" required>
                </div>
                <div class="mb-3">
                    <x-input-label class="form-label" required>{{ __('admin.notifications.body_label') }}</x-input-label>
                    <textarea name="body" class="form-control" rows="3" maxlength="2000" required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('admin.notifications.url_label') }}</label>
                    <input type="text" name="url" class="form-control" maxlength="2048" placeholder="/chat">
                </div>
                <button type="submit" class="btn btn-danger">{{ __('admin.notifications.send_to_all_button') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
