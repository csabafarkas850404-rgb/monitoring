@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.deleted_data.help_what')" :how="__('admin.deleted_data.help_how')" :when="__('admin.deleted_data.help_when')" />

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.deleted_data.title') }}</div>
        <div class="card-body">
            <p class="text-body-secondary">{{ __('admin.deleted_data.intro') }}</p>

            <form method="GET" action="{{ route('admin.users.deleted-data') }}" class="row g-3 align-items-end">
                <div class="col-12">
                    <x-required-note class="mb-2" />
                </div>
                <div class="col-md-10">
                    <x-input-label for="user_query" class="form-label" required>{{ __('admin.deleted_data.search_label') }}</x-input-label>
                    <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}"
                           placeholder="{{ __('admin.deleted_data.search_placeholder') }}" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.deleted_data.search_button') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if ($userQuery !== '' && ! $foundUser)
        <div class="alert alert-warning" role="alert">{{ __('admin.deleted_data.not_found') }}</div>
    @endif

    @if ($foundUser)
        @if ($problemCount === 0)
            <div class="alert alert-success" role="status">{{ __('admin.deleted_data.summary_ok') }}</div>
        @else
            <div class="alert alert-danger" role="alert">{{ __('admin.deleted_data.summary_problems', ['count' => $problemCount]) }}</div>
        @endif

        <div class="card mb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.deleted_data.col.status') }}</th>
                        <th scope="col">{{ __('admin.deleted_data.col.store') }}</th>
                        <th scope="col">{{ __('admin.deleted_data.col.location') }}</th>
                        <th scope="col">{{ __('admin.deleted_data.col.expectation') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.deleted_data.col.count') }}</th>
                        <th scope="col">{{ __('admin.deleted_data.col.detail') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <span class="badge {{ $row['ok'] ? 'bg-success' : 'bg-danger' }}">{{ __($row['ok'] ? 'admin.deleted_data.status.ok' : 'admin.deleted_data.status.error') }}</span>
                            </td>
                            <td class="fw-semibold">{{ $row['store'] }}</td>
                            <td class="text-muted small font-monospace">{{ $row['location'] }}</td>
                            <td class="small">{{ __('admin.deleted_data.expect.'.$row['kind']) }}</td>
                            <td class="text-end">{{ $row['count'] }}</td>
                            <td class="small">{{ $row['detail'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <p class="text-body-secondary small">{{ __('admin.deleted_data.background_note') }}</p>
    @endif
</div>
@endsection
