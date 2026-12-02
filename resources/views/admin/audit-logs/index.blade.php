@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.audit_logs.what')" :how="__('admin.help.audit_logs.how')" :when="__('admin.help.audit_logs.when')" />

    <div class="card">
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link @if($activeTab === 'type-id') active @endif" id="type-id-tab" data-bs-toggle="tab" data-bs-target="#type-id-pane" type="button" role="tab">
                        {{ __('admin.audit_logs.tab_type_id') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link @if($activeTab === 'user-search') active @endif" id="user-search-tab" data-bs-toggle="tab" data-bs-target="#user-search-pane" type="button" role="tab">
                        {{ __('admin.audit_logs.tab_user_search') }}
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body">
    <div class="tab-content">
        <div class="tab-pane fade @if($activeTab === 'type-id') show active @endif" id="type-id-pane" role="tabpanel">
            <div class="border rounded p-3 mb-4">
                <h5 class="card-title text-primary">{{ __('admin.audit_logs.search_title') }}</h5>
                <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="row g-3 align-items-end">
                    <div class="col-12">
                        <x-required-note class="mb-2" />
                    </div>
                    <div class="col-md-5">
                        <x-input-label for="type" class="form-label" required>{{ __('admin.audit_logs.type') }}</x-input-label>
                        <select name="type" id="type" class="form-select" required>
                            <option value="">{{ __('admin.audit_logs.choose') }}</option>
                            @foreach ($types as $class => $label)
                                <option value="{{ $class }}" @selected($selectedType === $class)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <x-input-label for="id" class="form-label" required>{{ __('admin.audit_logs.id') }}</x-input-label>
                        <input type="text" name="id" id="id" class="form-control" value="{{ $selectedId }}" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">{{ __('admin.audit_logs.search') }}</button>
                    </div>
                </form>
            </div>

            @if ($selectedType && $selectedId)
                <div class="border rounded p-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="card-title text-primary mb-0">{{ __('admin.audit_logs.history_title') }} - {{ $types[$selectedType] }} #{{ $selectedId }}</h5>
                        <a href="{{ route('admin.audit-logs.export', ['type' => $selectedType, 'id' => $selectedId]) }}" data-turbo="false" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-download"></i> {{ __('admin.audit_logs.export_csv') }}
                        </a>
                    </div>
                    @include('admin.audit-logs._entries-table', ['entries' => $entries])
                </div>
            @endif
        </div>

        <div class="tab-pane fade @if($activeTab === 'user-search') show active @endif" id="user-search-pane" role="tabpanel">
            <div class="border rounded p-3 mb-4">
                <h5 class="card-title text-primary">{{ __('admin.audit_logs.user_search_title') }}</h5>
                <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="row g-3 align-items-end">
                    <div class="col-12">
                        <x-required-note class="mb-2" />
                    </div>
                    <div class="col-md-10">
                        <x-input-label for="user_query" class="form-label" required>{{ __('admin.audit_logs.user_search_title') }}</x-input-label>
                        <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}" placeholder="{{ __('admin.audit_logs.user_search_placeholder') }}" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">{{ __('admin.audit_logs.search') }}</button>
                    </div>
                </form>
            </div>

            @if ($userQuery)
                @if (! $foundUser)
                    <div class="alert alert-warning">{{ __('admin.audit_logs.user_not_found') }}</div>
                @else
                    <div class="border rounded p-3 mb-4">
                        <div class="row">
                            <div class="col-md-2"><strong>{{ __('admin.audit_logs.user_tile_id') }}:</strong> {{ $foundUser->id }}</div>
                            <div class="col-md-3"><strong>{{ __('admin.audit_logs.user_tile_name') }}:</strong> {{ $foundUser->name }}</div>
                            <div class="col-md-3"><strong>{{ __('admin.audit_logs.user_tile_email') }}:</strong> {{ $foundUser->email }}</div>
                            <div class="col-md-2"><strong>{{ __('admin.audit_logs.user_tile_registered_at') }}:</strong> {{ $foundUser->created_at?->format('Y.m.d.') }}</div>
                            <div class="col-md-2"><strong>{{ __('admin.audit_logs.user_tile_email_verified') }}:</strong> {{ $foundUser->email_verified_at ? __('admin.audit_logs.yes') : __('admin.audit_logs.no') }}</div>
                        </div>
                    </div>

                    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="row g-3 align-items-end mb-4">
                        <input type="hidden" name="user_query" value="{{ $userQuery }}">
                        <div class="col-md-12">
                            <label for="user_type" class="form-label">{{ __('admin.audit_logs.user_type_label') }}</label>
                            <select name="user_type" id="user_type" class="form-select" onchange="this.form.requestSubmit()">
                                <option value="">{{ __('admin.audit_logs.user_type_choose') }}</option>
                                <option value="all" @selected($selectedUserType === 'all')>{{ __('admin.audit_logs.user_type_all') }}</option>
                                @foreach ($userScopedTypes as $class => $label)
                                    <option value="{{ $class }}" @selected($selectedUserType === $class)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </form>

                    @if ($selectedUserType)
                        <div class="border rounded p-3">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="card-title text-primary mb-0">{{ __('admin.audit_logs.history_title') }} - {{ $selectedUserType === 'all' ? __('admin.audit_logs.user_type_all') : $userScopedTypes[$selectedUserType] }}</h5>
                                <a href="{{ route('admin.audit-logs.export', ['user_query' => $userQuery, 'user_type' => $selectedUserType]) }}" data-turbo="false" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-download"></i> {{ __('admin.audit_logs.export_csv') }}
                                </a>
                            </div>
                            @include('admin.audit-logs._entries-table', [
                                'entries' => $userEntries,
                                'showRecordId' => true,
                                'typeLabels' => $selectedUserType === 'all' ? $userScopedTypes : null,
                            ])
                        </div>
                    @endif
                @endif
            @endif
        </div>
    </div>
        </div>
    </div>
</div>
@endsection
