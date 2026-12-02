@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.logged_events.what')" :how="__('admin.help.logged_events.how')" :when="__('admin.help.logged_events.when')" />

        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h3>
                    <span class="badge {{ in_array($event->level, ['critical', 'alert', 'emergency', 'error'], true) ? 'bg-danger' : 'bg-warning text-dark' }}">
                        {{ strtoupper($event->level) }}
                    </span>
                    <code>{{ $event->channel }}</code>
                    <span class="badge bg-info text-dark">{{ $event->source }}</span>
                </h3>
                <p class="text-muted">
                    {{ $event->file ?? trans('error-reporter.not_available') }}
                    @if($event->line) ({{ trans('error-reporter.line_label') }} {{ $event->line }}) @endif
                </p>
                <p class="text-muted">
                    {{ trans('error-reporter.table_occurrences') }}: <strong>{{ $event->occurrences }}</strong>
                    | {{ trans('error-reporter.table_last_seen') }}: <strong>{{ $event->last_seen_at?->format('Y-m-d H:i:s') }}</strong>
                </p>
                <blockquote class="blockquote bg-body-secondary p-3 border-start border-danger border-4">{{ $event->message }}</blockquote>

                @if(!empty($event->context))
                    <h5 class="mt-4">{{ trans('error-reporter.context_label') }}</h5>
                    <pre class="bg-body-secondary p-3 rounded"><code>{{ json_encode($event->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre>
                @endif
            </div>
        </div>

        @if($event->status === \App\Enums\ErrorStatus::Open)
            <form action="{{ route('admin.logged-events.resolve', $event->id) }}" method="POST" class="mb-3">
                @csrf
                <button type="submit" class="btn btn-secondary">{{ trans('error-reporter.resolve_only') }}</button>
            </form>
        @endif

        <a href="{{ route('admin.logged-events.index') }}" class="btn btn-link">
            {{ trans('error-reporter.back_to_list') }}
        </a>
    </div>
@endsection
