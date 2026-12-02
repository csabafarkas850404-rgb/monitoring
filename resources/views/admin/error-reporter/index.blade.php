@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.error_reporter.what')" :how="__('admin.help.error_reporter.how')" :when="__('admin.help.error_reporter.when')" />
        {{-- Nincs itt saját <h1> - a breadcrumb (resources/views/components/admin-breadcrumb.blade.php)
             már ugyanezzel a szöveggel (admin.nav.error_reporter) renderel egyet. --}}
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" aria-label="{{ trans('error-reporter.admin_title') }}">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ trans('error-reporter.table_id') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_source') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_route') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_exception') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_occurrences') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_last_seen') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_subs') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_status') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_actions') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($reportedErrors as $error)
                        <tr>
                            <td>{{ $error->id }}</td>
                            <td><span class="badge bg-info text-dark">{{ $error->source }}</span></td>
                            <td><span class="badge bg-secondary">{{ $error->route_name ?? trans('error-reporter.not_available') }}</span></td>
                            <td><code>{{ $error->exception_class }}</code></td>
                            <td><span class="badge bg-secondary">{{ $error->occurrences }}</span></td>
                            <td>{{ $error->last_seen_at?->diffForHumans() ?? trans('error-reporter.not_available') }}</td>
                            <td><span class="badge bg-secondary">{{ $error->subscriptions_count }}</span></td>
                            <td>
                                <span class="badge {{ $error->status->value === \App\Enums\ErrorStatus::Open->value ? 'bg-danger' : 'bg-success' }}">
                                    {{ $error->status->value === \App\Enums\ErrorStatus::Open->value ? trans('error-reporter.status_open') : trans('error-reporter.status_resolved') }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('admin.error-reporter.show', $error->id) }}" class="btn btn-sm btn-outline-primary">
                                    {{ trans('error-reporter.view_details') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">{{ __('common.no_data_to_display') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($reportedErrors->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $reportedErrors->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
@endsection
