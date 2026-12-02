@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.test_error_reporter.what')" :how="__('admin.help.test_error_reporter.how')" :when="__('admin.help.test_error_reporter.when')" />

    @unless ($enabled)
        <div class="alert alert-warning small">{{ __('admin.test_error_reporter.disabled_note') }}</div>
    @endunless

    <div class="card mb-3">
        <div class="card-header">{{ __('admin.test_error_reporter.title') }}</div>
        <div class="card-body">
            <p class="small text-muted">{{ __('admin.test_error_reporter.intro') }}</p>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <a href="{{ route('admin.test.error-reporter.web') }}" class="btn btn-primary">
                    <i class="bi bi-bug"></i> {{ __('admin.test_error_reporter.web_button') }}
                </a>
                <button type="button" class="btn btn-outline-primary" id="error-reporter-json-button" data-url="{{ route('admin.test.error-reporter.json') }}">
                    <i class="bi bi-braces"></i> {{ __('admin.test_error_reporter.json_button') }}
                </button>
            </div>
            <p class="form-text">{{ __('admin.test_error_reporter.buttons_help') }}</p>

            <pre class="small border rounded p-2 mb-0 d-none" id="error-reporter-json-result"></pre>
        </div>
    </div>

    <div class="card">
        <div class="card-header">{{ __('admin.test_error_reporter.recent_title') }}</div>
        @if ($errors->isEmpty())
            <div class="card-body">
                <p class="text-muted mb-0">{{ __('admin.test_error_reporter.recent_empty') }}</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.test_error_reporter.col_message') }}</th>
                            <th scope="col">{{ __('admin.test_error_reporter.col_status') }}</th>
                            <th scope="col">{{ __('admin.test_error_reporter.col_subscribers') }}</th>
                            <th scope="col">{{ __('admin.test_error_reporter.col_updated') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($errors as $error)
                            <tr>
                                <td>{{ $error->message }}</td>
                                <td><span class="badge bg-secondary">{{ $error->status->value }}</span></td>
                                <td>{{ $error->subscriptions_count }}</td>
                                <td class="text-muted">{{ $error->updated_at->format('Y.m.d. H:i') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('admin.error-reporter.show', $error->id) }}" class="btn btn-sm btn-outline-secondary">{{ __('admin.test_error_reporter.open_button') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
    <script>
        document.getElementById('error-reporter-json-button')?.addEventListener('click', async (event) => {
            const result = document.getElementById('error-reporter-json-result');
            result.classList.remove('d-none');
            result.textContent = '...';

            try {
                const response = await fetch(event.currentTarget.dataset.url, { headers: { Accept: 'application/json' } });
                result.textContent = response.status + ' ' + response.statusText + '\n' + (await response.text()).slice(0, 600);
            } catch (error) {
                result.textContent = String(error);
            }
        });
    </script>
@endpush
