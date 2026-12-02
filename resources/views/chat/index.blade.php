@extends('layouts.app')

@section('content')
{{-- A "chat-page-container" osztály horgony a chat.scss mobil
     @media-blokkjának (body:has(#chat-app)) - azon keresztül tölti ki a
     #chat-app a teljes elérhető magasságot mobil nézetben, lásd ott a
     kommentet. --}}
<div class="container chat-page-container">
    <x-page-header :title="__('chat.title')" class="mb-3 chat-header">
        <x-slot:actions>
            <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="chat-enable-push">
                🔔 {{ __('chat.enable_notifications') }}
            </button>
        </x-slot:actions>
    </x-page-header>

    {{-- Ha az enablePushNotifications() (resources/js/push.js) nem tud
         feliratkozni (pl. nem biztonságos kapcsolat) vagy hibázik, ide írjuk
         ki - SZÁNDÉKOSAN nem window.showNotificationToast()-tal, mert az a
         harang-badge-et is növeli (valódi, kézbesített értesítéshez való),
         itt viszont nem történt tényleges esemény, amit jelezni kéne. --}}
    <div id="chat-push-unsupported" class="alert alert-warning small d-none mb-3">{{ __('notifications.push_unsupported') }}</div>
    <div id="chat-push-error" class="alert alert-danger small d-none mb-3">{{ __('notifications.push_error') }}</div>

    <div
        id="chat-app"
        class="chat-app content-fade-in-down"
        data-current-user-id="{{ Auth::user()->id }}"
        data-overview-url="{{ route('chat.overview') }}"
        data-realtime-token-url="{{ route('chat.realtime-token') }}"
        data-messages-url-template="{{ route('chat.messages', ['otherUserId' => '__ID__']) }}"
        data-send-url-template="{{ route('chat.send', ['otherUserId' => '__ID__']) }}"
        data-read-url-template="{{ route('chat.read', ['otherUserId' => '__ID__']) }}"
        data-block-url-template="{{ route('users.block', ['user' => '__ID__']) }}"
        data-report-url-template="{{ route('users.report', ['user' => '__ID__']) }}"
        data-i18n-no-new-matches="{{ __('chat.no_new_matches') }}"
        data-i18n-sender-you-prefix="{{ __('chat.sender_you_prefix') }}"
        data-i18n-messages-expired-preview="{{ __('chat.messages_expired_preview') }}"
        data-i18n-start-conversation-hint="{{ __('chat.start_conversation_hint') }}"
        data-i18n-online="{{ __('chat.online') }}"
        data-i18n-offline="{{ __('chat.offline') }}"
        data-i18n-send-message-failed="{{ __('chat.send_message_failed') }}"
        data-i18n-load-conversation-failed="{{ __('chat.messages_load_failed') }}"
        data-i18n-block-confirm="{{ __('chat.block_confirm') }}"
        data-i18n-block-failed="{{ __('chat.block_failed') }}"
        data-i18n-report-success="{{ __('chat.report_success') }}"
        data-i18n-report-failed="{{ __('chat.report_failed') }}"
        data-i18n-push-denied="{{ __('chat.push_denied') }}"
    >
        <div class="chat-topbar" id="chat-topbar">
            {{-- Betöltési váz: a chat.js renderTopbar()/renderSidebar() kiüríti, amikor a lista megérkezik. --}}
            <span class="visually-hidden" role="status" data-empty-label>{{ __('chat.loading') }}</span>
            <div class="skeleton-chat-topbar" aria-hidden="true">
                @for ($i = 0; $i < 5; $i++)
                    <div class="skeleton-chat-topbar__item">
                        <div class="skeleton skeleton--circle" style="width: 2.75rem; height: 2.75rem;"></div>
                        <div class="skeleton skeleton--line" style="width: 2.5rem;"></div>
                    </div>
                @endfor
            </div>
        </div>

        <aside class="chat-sidebar" id="chat-sidebar">
            <div aria-hidden="true">
                @for ($i = 0; $i < 5; $i++)
                    <div class="skeleton-chat-row">
                        <div class="skeleton skeleton--circle" style="width: 2.75rem; height: 2.75rem;"></div>
                        <div class="skeleton-chat-row__text">
                            <div class="skeleton skeleton--line" style="width: 55%;"></div>
                            <div class="skeleton skeleton--line" style="width: 80%;"></div>
                        </div>
                    </div>
                @endfor
            </div>
        </aside>

        <section class="chat-main">
            <div class="chat-main__header d-none" id="chat-main-header">
                <button type="button" class="chat-back-btn" id="chat-back-btn" aria-label="{{ __('chat.back') }}">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                </button>
                <div class="chat-avatar chat-avatar--sm" id="chat-main-avatar"></div>
                <div>
                    <div class="fw-semibold" id="chat-main-name"></div>
                    <div class="small text-muted" id="chat-main-status">&nbsp;</div>
                </div>

                <div class="chat-main__actions dropdown">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        id="chat-main-menu-btn"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="{{ __('chat.conversation_menu') }}"
                    >⋯</button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#chat-report-modal" id="chat-report-btn">
                            {{ __('chat.report') }}
                        </button>
                        <button type="button" class="dropdown-item text-danger" id="chat-block-btn">
                            {{ __('chat.block') }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="chat-main__placeholder" id="chat-main-placeholder">
                <x-empty-state icon="chat-dots" :text="__('chat.no_conversation_selected')" />
            </div>

            <div class="chat-history d-none" id="chat-history" role="log" aria-live="polite" aria-relevant="additions" aria-label="{{ __('chat.title') }}"></div>

            <form class="chat-composer d-none" id="chat-composer" autocomplete="off">
                <button type="button" class="chat-emoji-toggle" id="chat-emoji-toggle" aria-label="{{ __('chat.emoji') }}">🙂</button>
                <div class="chat-emoji-picker d-none" id="chat-emoji-picker"></div>
                <input
                    type="text"
                    class="form-control"
                    id="chat-input"
                    maxlength="2000"
                    placeholder="{{ __('chat.message_placeholder') }}"
                >
                <button type="submit" class="btn btn-primary" id="chat-send-btn">{{ __('chat.send') }}</button>
            </form>
        </section>
    </div>

    <div class="modal fade" id="chat-report-modal" tabindex="-1" role="dialog" aria-labelledby="chat-report-modal-title" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="chat-report-form">
                    <div class="modal-header">
                        <h5 class="modal-title" id="chat-report-modal-title">{{ __('chat.report_user_title') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('chat.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <x-required-note />
                        <div class="mb-3">
                            <x-input-label for="chat-report-reason" class="form-label" required>{{ __('chat.report_reason') }}</x-input-label>
                            <select class="form-select" id="chat-report-reason" required>
                                @foreach (\App\Enums\ReportReason::cases() as $reason)
                                    <option value="{{ $reason->value }}">{{ $reason->localizedLabel() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="chat-report-description" class="form-label">{{ __('chat.report_description') }}</label>
                            <textarea class="form-control" id="chat-report-description" rows="3" maxlength="2000"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('chat.cancel') }}</button>
                        <button type="submit" class="btn btn-primary" id="chat-report-submit-btn">{{ __('chat.send_report') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
    @vite(['resources/sass/chat.scss'])
@endpush

@push('scripts')
    @vite(['resources/js/chat.js'])
@endpush
