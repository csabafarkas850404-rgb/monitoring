@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.error_reporter.what')" :how="__('admin.help.error_reporter.how')" :when="__('admin.help.error_reporter.when')" />
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h3><code>{{ $error->exception_class }}</code> <span class="badge bg-info text-dark">{{ $error->source }}</span></h3>
                <p class="text-muted">{{ trans('error-reporter.route_name_label') }} <strong>{{ $error->route_name ?? trans('error-reporter.not_available') }}</strong> | {{ $error->file }} ({{ trans('error-reporter.line_label') }} {{ $error->line }})</p>
                <p class="text-muted">{{ trans('error-reporter.trace_id_label') }} <code>{{ $error->trace_id ?? trans('error-reporter.not_available') }}</code></p>
                <p class="text-muted">{{ trans('error-reporter.table_occurrences') }}: <strong>{{ $error->occurrences }}</strong> | {{ trans('error-reporter.table_last_seen') }}: <strong>{{ $error->last_seen_at?->diffForHumans() ?? trans('error-reporter.not_available') }}</strong></p>
                <blockquote class="blockquote bg-body-secondary p-3 border-start border-danger border-4">{{ $error->message }}</blockquote>
                @if($error->stack_trace)
                    <h4 class="h6 mt-3">{{ trans('error-reporter.stack_trace_label') }}</h4>
                    <pre class="bg-body-secondary p-3 small mb-0" style="white-space: pre-wrap;">{{ $error->stack_trace }}</pre>
                @endif
            </div>
        </div>

        @if($error->status === \App\Enums\ErrorStatus::Open)
            <form action="{{ route('admin.error-reporter.resolve', $error->id) }}" method="POST">
                @csrf
                <h4 class="mb-3">{{ trans('error-reporter.subscriptions_by_locale') }}</h4>

                @error('translations')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

                @foreach($locales as $locale)
                    <div class="mb-3">
                        <label for="translation-{{ $locale }}" class="form-label font-monospace fw-bold text-uppercase">{{ trans('error-reporter.locale_label') }} {{ $locale }}</label>
                        <textarea id="translation-{{ $locale }}" name="translations[{{ $locale }}]" class="form-control" rows="3" placeholder="{{ trans('error-reporter.translation_placeholder') }}">{{ old('translations.'.$locale) }}</textarea>
                    </div>
                @endforeach

                <div class="mt-4 gap-2 d-flex">
                    <button type="submit" name="resolve_only" value="1" class="btn btn-secondary">
                        {{ trans('error-reporter.resolve_only') }}
                    </button>
                    <button type="submit" name="resolve_and_notify" value="1" class="btn btn-success">
                        {{ trans('error-reporter.resolve_and_notify') }}
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
