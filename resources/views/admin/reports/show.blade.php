@extends('layouts.app')

@section('content')
<div class="container">

    <div class="mb-3">
        <a href="{{ route('admin.reports.index') }}" class="btn btn-sm btn-secondary">{{ __('admin.reports.back_to_list') }}</a>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h4 class="card-title">
                {{ __('admin.reports.report_title') }} #{{ $report->id }}
                @if($report->reason === \App\Enums\ReportReason::Underage)
                    <span class="badge bg-danger">{{ __('admin.reports.urgent_badge') }}</span>
                @endif
            </h4>
            <div class="row mt-3">
                <div class="col-md-4">
                    <strong>{{ __('admin.reports.reporter') }}:</strong>
                    {{ $report->reporter?->name ?? '-' }} ({{ $report->reporter?->email ?? '-' }})
                </div>
                <div class="col-md-4">
                    <strong>{{ __('admin.reports.reported') }}:</strong>
                    {{ $report->reportedUser?->name ?? '-' }} ({{ $report->reportedUser?->email ?? '-' }})
                </div>
                <div class="col-md-4">
                    <strong>{{ __('admin.reports.reason') }}:</strong> {{ $report->reason->label() }}
                    <br>
                    <strong>{{ __('admin.reports.status') }}:</strong> <span class="badge bg-secondary">{{ $report->status->label() }}</span>
                </div>
            </div>
            @if($priorReportsCount > 0)
                <div class="alert alert-warning mt-3 mb-0">
                    {{ __('admin.reports.prior_reports', ['count' => $priorReportsCount]) }}
                </div>
            @endif
        </div>
    </div>

    @if($report->ai_priority)
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                {{ __('admin.reports.ai_summary_title') }}
                <span class="badge {{ $report->ai_priority->badgeClass() }}">{{ $report->ai_priority->label() }}</span>
            </div>
            <div class="card-body">
                <p class="mb-0">{{ $report->ai_summary }}</p>
            </div>
        </div>
    @else
        <div class="card mb-4">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span class="text-muted small">{{ __('admin.reports.ai_pending') }}</span>
                <form action="{{ route('admin.reports.triage', $report->id) }}" method="POST" class="mb-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        {{ __('admin.reports.ai_triage_button') }}
                    </button>
                </form>
            </div>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.reports.description_title') }}</div>
        <div class="card-body">
            <p class="mb-0">{{ $report->description ?: __('admin.reports.no_description') }}</p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.reports.evidence_title') }}</div>
        <div class="card-body">
            @if(empty($report->evidence_snapshot))
                <p class="text-muted mb-0">{{ __('admin.reports.no_evidence') }}</p>
            @else
                <div class="d-flex flex-column gap-2">
                    @foreach($report->evidence_snapshot as $message)
                        <div class="p-2 rounded {{ $message['sender_id'] === $report->reported_user_id ? 'bg-light' : 'bg-body-tertiary border' }}">
                            <div class="small text-muted">
                                {{ \Illuminate\Support\Carbon::parse($message['created_at'])->format('Y.m.d. H:i:s') }}
                                - {{ $message['sender_id'] === $report->reported_user_id ? $report->reportedUser?->name : $report->reporter?->name }}
                            </div>
                            <div>{{ $message['body'] }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    @if(in_array($report->status, [\App\Enums\ReportStatus::Pending, \App\Enums\ReportStatus::Reviewed]))
        <div class="card">
            <div class="card-body">
                <form action="{{ route('admin.reports.action', $report->id) }}" method="POST" class="mb-3">
                    @csrf
                    <x-required-note />
                    <div class="mb-3">
                        <x-input-label for="resolution_note" class="form-label" required>{{ __('admin.reports.resolution_note_label') }}</x-input-label>
                        <textarea name="resolution_note" id="resolution_note" class="form-control @error('resolution_note') is-invalid @enderror" rows="3" required @error('resolution_note') aria-invalid="true" aria-describedby="resolution_note-error" @enderror></textarea>
                        <x-field-error field="resolution_note" class="d-block" />
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-danger">{{ __('admin.reports.action_button') }}</button>
                        <button type="submit" formaction="{{ route('admin.reports.dismiss', $report->id) }}" formnovalidate class="btn btn-outline-secondary">
                            {{ __('admin.reports.dismiss_button') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @elseif($report->resolution_note)
        <div class="card">
            <div class="card-header">{{ __('admin.reports.resolution_note_label') }}</div>
            <div class="card-body">
                <p class="mb-0">{{ $report->resolution_note }}</p>
            </div>
        </div>
    @endif
</div>
@endsection
