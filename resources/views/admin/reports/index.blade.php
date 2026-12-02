@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.reports.what')" :how="__('admin.help.reports.how')" :when="__('admin.help.reports.when')" />

    <div class="card">
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link @if($activeTab === 'reports') active @endif" href="{{ route('admin.reports.index') }}">
                        {{ __('admin.reports.tab_reports') }}
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link @if($activeTab === 'appeals') active @endif" href="{{ route('admin.reports.index', ['tab' => 'appeals']) }}">
                        {{ __('admin.reports.tab_appeals') }}
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link @if($activeTab === 'signals') active @endif" href="{{ route('admin.reports.index', ['tab' => 'signals']) }}">
                        {{ __('admin.reports.tab_signals') }}
                    </a>
                </li>
            </ul>
        </div>

    @if($activeTab === 'reports')
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.reports.date') }}</th>
                            <th scope="col">{{ __('admin.reports.ai_priority') }}</th>
                            <th scope="col">{{ __('admin.reports.reason') }}</th>
                            <th scope="col">{{ __('admin.reports.reporter') }}</th>
                            <th scope="col">{{ __('admin.reports.reported') }}</th>
                            <th scope="col">{{ __('admin.reports.status') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reports as $report)
                            <tr>
                                <td class="text-muted">{{ $report->created_at->format('Y.m.d. H:i') }}</td>
                                <td>
                                    @if($report->ai_priority)
                                        <span class="badge {{ $report->ai_priority->badgeClass() }}" title="{{ $report->ai_summary }}">
                                            {{ $report->ai_priority->label() }}
                                        </span>
                                    @else
                                        <span class="text-muted small">{{ __('admin.reports.ai_pending') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($report->reason === \App\Enums\ReportReason::Underage)
                                        <span class="badge bg-danger">{{ __('admin.reports.urgent_badge') }}</span>
                                    @endif
                                    {{ $report->reason->label() }}
                                </td>
                                <td>{{ $report->reporter?->name ?? '-' }}</td>
                                <td>{{ $report->reportedUser?->name ?? '-' }}</td>
                                <td><span class="badge bg-secondary">{{ $report->status->label() }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('admin.reports.show', $report->id) }}" class="btn btn-sm btn-outline-primary">
                                        {{ __('admin.reports.view') }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">{{ __('admin.reports.no_reports') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($reports->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $reports->links('pagination::bootstrap-5') }}
                </div>
            @endif
    @elseif($activeTab === 'signals')
            <div class="card-body border-bottom small text-muted">{{ __('admin.reports.signals_intro') }}</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.reports.signal_user') }}</th>
                            <th scope="col">{{ __('admin.reports.signal_matched') }}</th>
                            <th scope="col">{{ __('admin.reports.signal_registered') }}</th>
                            <th scope="col">{{ __('admin.reports.signal_note') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($signalUsers as $signalUser)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.users.index', ['user_query' => $signalUser->email]) }}">{{ $signalUser->name }}</a>
                                    <div class="small text-muted">{{ $signalUser->email }}</div>
                                </td>
                                <td>
                                    @foreach($signalKindsByUser[$signalUser->id] ?? [] as $kind)
                                        <span class="badge bg-warning text-dark">{{ __('admin.reports.signal_kinds.'.$kind->value) }}</span>
                                    @endforeach
                                </td>
                                <td class="text-muted">{{ $signalUser->created_at->format('Y.m.d. H:i') }}</td>
                                <td>
                                    <form id="signal-form-{{ $signalUser->id }}" action="{{ route('admin.reports.signals.suspend', $signalUser->id) }}" method="POST">
                                        @csrf
                                        <textarea name="resolution_note" form="signal-form-{{ $signalUser->id }}" class="form-control form-control-sm" rows="2"
                                                  placeholder="{{ __('admin.reports.signal_note_placeholder') }}"></textarea>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <button type="submit" form="signal-form-{{ $signalUser->id }}" formaction="{{ route('admin.reports.signals.clear', $signalUser->id) }}"
                                                class="btn btn-sm btn-success">{{ __('admin.reports.signal_clear_button') }}</button>
                                        <button type="submit" form="signal-form-{{ $signalUser->id }}"
                                                onclick="return confirm(@js(__('admin.reports.signal_suspend_button').'?'))"
                                                class="btn btn-sm btn-outline-danger">{{ __('admin.reports.signal_suspend_button') }}</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">{{ __('admin.reports.no_signals') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($signalUsers->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $signalUsers->links('pagination::bootstrap-5') }}
                </div>
            @endif
    @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.reports.date') }}</th>
                            <th scope="col">{{ __('admin.reports.reported') }}</th>
                            <th scope="col">{{ __('admin.reports.appeal_message') }}</th>
                            <th scope="col">{{ __('admin.reports.admin_response_label') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($appeals as $appeal)
                            <tr>
                                <td class="text-muted">{{ $appeal->created_at->format('Y.m.d. H:i') }}</td>
                                <td>{{ $appeal->user?->name ?? '-' }}</td>
                                <td class="text-break">{{ \Illuminate\Support\Str::limit($appeal->message, 120) }}</td>
                                <td>
                                    <form id="appeal-form-{{ $appeal->id }}" action="{{ route('admin.reports.appeals.approve', $appeal->id) }}" method="POST">
                                        @csrf
                                        <textarea name="admin_response" form="appeal-form-{{ $appeal->id }}" class="form-control form-control-sm" rows="2"
                                                  placeholder="{{ __('admin.reports.admin_response_placeholder') }}"
                                        >{{ session('ai_draft_appeal_id') === $appeal->id ? session('ai_draft_text') : '' }}</textarea>
                                    </form>
                                    <div class="mt-1 d-flex gap-1">
                                        <button type="submit" form="appeal-form-{{ $appeal->id }}" formaction="{{ route('admin.reports.appeals.draft', $appeal->id) }}"
                                                name="decision" value="approve" class="btn btn-sm btn-outline-success">
                                            {{ __('admin.reports.ai_draft_button') }} ✓
                                        </button>
                                        <button type="submit" form="appeal-form-{{ $appeal->id }}" formaction="{{ route('admin.reports.appeals.draft', $appeal->id) }}"
                                                name="decision" value="deny" class="btn btn-sm btn-outline-secondary">
                                            {{ __('admin.reports.ai_draft_button') }} ✕
                                        </button>
                                    </div>
                                    <div class="mt-1">
                                        <button type="submit" form="appeal-form-{{ $appeal->id }}" formaction="{{ route('admin.reports.appeals.translate', $appeal->id) }}"
                                                class="btn btn-sm btn-outline-info">
                                            🌐 {{ __('admin.reports.ai_translate_button') }} ({{ strtoupper($appeal->user?->locale ?? config('app.locale')) }})
                                        </button>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <button type="submit" form="appeal-form-{{ $appeal->id }}" class="btn btn-sm btn-success">{{ __('admin.reports.approve_button') }}</button>
                                        <button type="submit" form="appeal-form-{{ $appeal->id }}" formaction="{{ route('admin.reports.appeals.deny', $appeal->id) }}"
                                                onclick="return confirm(@js(__('admin.reports.deny_button').'?'))" class="btn btn-sm btn-outline-danger">
                                            {{ __('admin.reports.deny_button') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">{{ __('admin.reports.no_appeals') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($appeals->hasPages())
                <div class="card-footer bg-body pt-3">
                    {{ $appeals->links('pagination::bootstrap-5') }}
                </div>
            @endif
    @endif
    </div>
</div>
@endsection
