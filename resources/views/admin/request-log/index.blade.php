@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.request_log.what')" :how="__('admin.help.request_log.how')" :when="__('admin.help.request_log.when')" />
        <div class="card">
            <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.nav.request_log') }}</h5>
                @if($paginator->total() > 0)
                    <form method="POST" action="{{ route('admin.request-log.clear') }}" data-confirm="{{ __('admin.request_log.clear_all_confirm') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash3"></i> {{ __('admin.request_log.clear_all') }}
                        </button>
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.request_log.timestamp') }}</th>
                        <th scope="col">{{ __('admin.request_log.method') }}</th>
                        <th scope="col">{{ __('admin.request_log.uri') }}</th>
                        <th scope="col">{{ __('admin.request_log.duration') }}</th>
                        <th scope="col">{{ __('admin.request_log.mysql_count') }}</th>
                        <th scope="col">{{ __('admin.request_log.connections') }}</th>
                        <th scope="col">{{ __('admin.request_log.cache_count') }}</th>
                        <th scope="col">{{ __('admin.request_log.dynamodb_count') }}</th>
                        <th scope="col"></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($paginator as $item)
                        <tr>
                            <td class="text-muted">{{ date('Y-m-d H:i:s', (int) $item->startTime) }}</td>
                            <td><span class="badge bg-secondary">{{ $item->method }}</span></td>
                            <td class="text-break"><code>{{ $item->uri }}</code></td>
                            <td>{{ number_format($item->durationMs, 2) }} ms</td>
                            <td><span class="badge bg-info text-dark">{{ count($item->queries) }}</span></td>
                            <td>
                                @foreach($item->distinctConnections() as $connection)
                                    <span class="badge bg-secondary">{{ $connection }}</span>
                                @endforeach
                            </td>
                            <td><span class="badge bg-success">{{ count($item->cacheOperations) }}</span></td>
                            <td>
                                @if($dynamoCounts[$item->traceId] > 0)
                                    <span class="badge bg-warning text-dark">{{ $dynamoCounts[$item->traceId] }}</span>
                                @else
                                    <span class="badge bg-light text-muted border">0</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.request-log.show', $item->traceId) }}" class="btn btn-sm btn-outline-primary">
                                    {{ __('admin.request_log.view_logs') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">{{ __('admin.request_log.empty') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($paginator->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $paginator->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
@endsection
