@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('matches.page_title'), 'description' => __('matches.page_description')])

    <div
        id="matches-app"
        class="content-fade-in-down"
        data-list-url="{{ route('matches.list') }}"
        data-mark-seen-url="{{ route('matches.mark-seen') }}"
        data-chat-url-template="{{ route('chat.index') }}?user=__ID__"
        data-unmatch-url-template="{{ route('match.unmatch', ['matchedUser' => '__ID__']) }}"
        data-block-url-template="{{ route('users.block', ['user' => '__ID__']) }}"
        data-report-url-template="{{ route('users.report', ['user' => '__ID__']) }}"
        data-i18n-empty="{{ __('matches.empty_state') }}"
        data-i18n-empty-title="{{ __('matches.empty_title') }}"
        data-i18n-empty-action="{{ __('matches.empty_action') }}"
        data-discover-url="{{ route('discover.index') }}"
        data-i18n-profiles-loaded="{{ __('discover.profiles_loaded') }}"
        data-i18n-load-failed-title="{{ __('common.load_failed_title') }}"
        data-i18n-load-failed="{{ __('common.load_failed') }}"
        data-i18n-retry="{{ __('common.retry') }}"
        data-i18n-new-badge="{{ __('matches.new_badge') }}"
        data-i18n-menu-unmatch="{{ __('matches.menu_unmatch') }}"
        data-i18n-menu-block="{{ __('matches.menu_block') }}"
        data-i18n-menu-report="{{ __('matches.menu_report') }}"
        data-i18n-menu-toggle="{{ __('matches.menu_toggle') }}"
        data-i18n-unmatch-confirm="{{ __('matches.unmatch_confirm') }}"
        data-i18n-unmatch-failed="{{ __('matches.unmatch_failed') }}"
        data-i18n-block-confirm="{{ __('chat.block_confirm') }}"
        data-i18n-block-failed="{{ __('chat.block_failed') }}"
        data-i18n-report-success="{{ __('chat.report_success') }}"
        data-i18n-report-failed="{{ __('chat.report_failed') }}"
    >
        <div class="visually-hidden" id="matches-status" role="status" aria-live="polite"></div>
        <div class="matches-grid" id="matches-grid">
            {{-- Nincs látható betöltési váz (az üres kártyák villanása zavaró volt): csak a képernyőolvasónak szóló állapot. --}}
            <span class="visually-hidden" role="status">{{ __('chat.loading') }}</span>
        </div>
    </div>

    <div class="modal fade" id="matches-confirm-modal" tabindex="-1" role="dialog" aria-labelledby="matches-confirm-title" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="matches-confirm-title"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('chat.close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0" id="matches-confirm-body"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('chat.cancel') }}</button>
                    <button type="button" class="btn btn-danger" id="matches-confirm-submit-btn"></button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="matches-report-modal" tabindex="-1" role="dialog" aria-labelledby="matches-report-modal-title" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="matches-report-form">
                    <div class="modal-header">
                        <h5 class="modal-title" id="matches-report-modal-title">{{ __('chat.report_user_title') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('chat.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <x-required-note />
                        <div class="mb-3">
                            <x-input-label for="matches-report-reason" class="form-label" required>{{ __('chat.report_reason') }}</x-input-label>
                            <select class="form-select" id="matches-report-reason" required>
                                @foreach (\App\Enums\ReportReason::cases() as $reason)
                                    <option value="{{ $reason->value }}">{{ $reason->localizedLabel() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="matches-report-description" class="form-label">{{ __('chat.report_description') }}</label>
                            <textarea class="form-control" id="matches-report-description" rows="3" maxlength="2000"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('chat.cancel') }}</button>
                        <button type="submit" class="btn btn-primary" id="matches-report-submit-btn">{{ __('chat.send_report') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
    @vite(['resources/sass/matches.scss'])
@endpush

@push('scripts')
    @vite(['resources/js/matches.js'])
@endpush
