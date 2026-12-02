@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.external_api_log.what')" :how="__('admin.help.external_api_log.how')" :when="__('admin.help.external_api_log.when')" />
        <div class="card">
            <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.nav.external_api_log') }}</h5>
                @if(count($summaries) > 0)
                    <form method="POST" action="{{ route('admin.external-api-log.clear') }}" data-confirm="{{ __('admin.external_api_log.clear_all_confirm') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash3"></i> {{ __('admin.external_api_log.clear_all') }}
                        </button>
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.external_api_log.timestamp') }}</th>
                        <th scope="col">{{ __('admin.external_api_log.method') }}</th>
                        <th scope="col">{{ __('admin.external_api_log.uri') }}</th>
                        <th scope="col">{{ __('admin.external_api_log.services') }}</th>
                        <th scope="col">{{ __('admin.external_api_log.duration') }}</th>
                        <th scope="col">{{ __('admin.external_api_log.calls_count') }}</th>
                        <th scope="col"></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($summaries as $item)
                        <tr>
                            <td class="text-muted">{{ date('Y-m-d H:i:s', (int) $item->startTime) }}</td>
                            <td><span class="badge bg-secondary">{{ $item->method }}</span></td>
                            <td class="text-break"><code>{{ $item->uri }}</code></td>
                            <td>
                                @foreach($item->services as $service)
                                    <span class="badge {{ $service === 'stripe' ? 'bg-primary' : 'bg-success' }}">{{ ucfirst($service) }}</span>
                                @endforeach
                                @if($item->hasError)
                                    <span class="badge bg-danger">{{ __('admin.external_api_log.has_error') }}</span>
                                @endif
                            </td>
                            <td>{{ number_format($item->durationMs, 2) }} ms</td>
                            <td><span class="badge bg-info text-dark">{{ $item->callCount }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.external-api-log.show', $item->traceId) }}" class="btn btn-sm btn-outline-primary">
                                    {{ __('admin.external_api_log.view_logs') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">{{ __('admin.external_api_log.empty') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-body pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="text-muted small">{{ __('admin.external_api_log.retention_note', ['days' => $retentionDays]) }}</span>
                <span class="d-flex gap-2">
                    @unless($isFirstPage)
                        <a href="{{ route('admin.external-api-log.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('admin.external_api_log.first_page') }}</a>
                    @endunless
                    @if($nextCursor)
                        <a href="{{ route('admin.external-api-log.index', ['cursor' => $nextCursor]) }}" class="btn btn-sm btn-outline-primary">{{ __('admin.external_api_log.older') }}</a>
                    @endif
                </span>
            </div>
        </div>
    </div>
@endsection
