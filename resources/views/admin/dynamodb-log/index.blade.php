@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.dynamodb_log.what')" :how="__('admin.help.dynamodb_log.how')" :when="__('admin.help.dynamodb_log.when')" />
        <div class="card">
            <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 text-primary-emphasis">{{ __('admin.nav.dynamodb_log') }}</h5>
                @if($paginator->total() > 0)
                    <form method="POST" action="{{ route('admin.dynamodb-log.clear') }}" data-confirm="{{ __('admin.dynamodb_log.clear_all_confirm') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash3"></i> {{ __('admin.dynamodb_log.clear_all') }}
                        </button>
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.dynamodb_log.timestamp') }}</th>
                        <th scope="col">{{ __('admin.dynamodb_log.method') }}</th>
                        <th scope="col">{{ __('admin.dynamodb_log.uri') }}</th>
                        <th scope="col">{{ __('admin.dynamodb_log.duration') }}</th>
                        <th scope="col">{{ __('admin.dynamodb_log.operations_count') }}</th>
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
                            <td><span class="badge bg-info text-dark">{{ count($item->operations) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.dynamodb-log.show', $item->traceId) }}" class="btn btn-sm btn-outline-primary">
                                    {{ __('admin.dynamodb_log.view_logs') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">{{ __('admin.dynamodb_log.empty') }}</td>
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
