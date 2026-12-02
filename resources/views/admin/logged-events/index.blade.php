@extends('layouts.app')

{{--
    Nincs saját <h1> - a breadcrumb (resources/views/components/admin-breadcrumb.blade.php)
    már ugyanezzel a szöveggel (admin.nav.logged_events, "Exceptions")
    renderel egyet, a layout <title> blokkja pedig ugyanebből a breadcrumb-
    labelből adja a böngésző-tab címét is (lásd resources/views/layouts/
    app.blade.php), tehát itt külön $title-t sem kell átadni.
--}}

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.logged_events.what')" :how="__('admin.help.logged_events.how')" :when="__('admin.help.logged_events.when')" />
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" aria-label="{{ trans('error-reporter.logs_admin_title') }}">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ trans('error-reporter.table_id') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_level') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_channel') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_message') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_occurrences') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_last_seen') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_status') }}</th>
                        <th scope="col">{{ trans('error-reporter.table_actions') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td>{{ $event->id }}</td>
                            <td>
                                <span class="badge {{ in_array($event->level, ['critical', 'alert', 'emergency', 'error'], true) ? 'bg-danger' : 'bg-warning text-dark' }}">
                                    {{ strtoupper($event->level) }}
                                </span>
                            </td>
                            <td><code>{{ $event->channel }}</code></td>
                            <td>{{ \Illuminate\Support\Str::limit($event->message, 80) }}</td>
                            <td><span class="badge bg-secondary">{{ $event->occurrences }}</span></td>
                            <td>{{ $event->last_seen_at?->diffForHumans() }}</td>
                            <td>
                                <span class="badge {{ $event->status->value === \App\Enums\ErrorStatus::Open->value ? 'bg-danger' : 'bg-success' }}">
                                    {{ $event->status->value === \App\Enums\ErrorStatus::Open->value ? trans('error-reporter.status_open') : trans('error-reporter.status_resolved') }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('admin.logged-events.show', $event->id) }}" class="btn btn-sm btn-outline-primary">
                                    {{ trans('error-reporter.view_details') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">{{ __('common.no_data_to_display') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($events->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $events->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
@endsection
