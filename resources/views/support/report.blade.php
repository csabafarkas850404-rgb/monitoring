@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => __('support.report.page_title')])

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div
                id="support-report-app"
                class="content-fade-in-down"
                data-categories="{{ json_encode($categories, JSON_UNESCAPED_UNICODE) }}"
                data-is-guest="{{ $isGuest ? '1' : '0' }}"
                data-ai-enabled="{{ $aiEnabled ? '1' : '0' }}"
                data-chat-url="{{ route('support.chat.message') }}"
                data-store-url="{{ route('support.report.store') }}"
                data-has-errors="{{ $errors->any() ? '1' : '0' }}"
                data-old-category-key="{{ old('category_key') }}"
                data-transcript-max-messages="{{ config('support.ticket.transcript_max_messages') }}"
                data-transcript-max-length="{{ config('support.ticket.transcript_max_total_length') }}"
                data-min-questions-before-email="{{ config('support.min_questions_before_email_option') }}"
                data-i18n-category-placeholder="{{ __('support.report.category_placeholder') }}"
                data-i18n-other-option="{{ __('support.report.other_option_label') }}"
                data-i18n-guest-other-notice="{{ __('support.report.guest_other_notice') }}"
                data-i18n-items-intro="{{ __('support.report.items_intro') }}"
                data-i18n-no-items="{{ __('support.report.no_items') }}"
                data-i18n-try-chat-button="{{ __('support.report.try_chat_button') }}"
                data-i18n-guest-escalate-button="{{ __('support.report.guest_escalate_button') }}"
                data-i18n-chat-thinking="{{ __('support.report.chat_thinking') }}"
                data-i18n-chat-unavailable="{{ __('support.report.chat_unavailable') }}"
                data-i18n-ticket-offer-message="{{ __('support.report.ticket_offer_message') }}"
            >
                <div class="card admin-dash-card mb-3">
                    <i class="bi bi-bug admin-dash-card-icon"></i>
                    <div class="card-body">
                        <p class="text-muted">{{ __('support.report.intro') }}</p>

                        @if($isGuest)
                            <div class="alert alert-info">{{ __('support.report.guest_notice') }}</div>
                        @endif

                        <div class="mb-0">
                            <label for="support-category" class="form-label">{{ __('support.report.category_label') }}</label>
                            <select id="support-category" class="form-select"></select>
                        </div>
                    </div>
                </div>

                <div class="card admin-dash-card mb-3 d-none" id="support-guest-other-notice-card">
                    <i class="bi bi-info-circle admin-dash-card-icon"></i>
                    <div class="card-body">
                        <div id="support-guest-other-notice" class="alert alert-secondary mb-0">
                            {{ __('support.report.guest_other_notice') }}
                        </div>
                    </div>
                </div>

                <div class="card admin-dash-card mb-3 d-none" id="support-items-wrapper">
                    <i class="bi bi-list-ul admin-dash-card-icon"></i>
                    <div class="card-body">
                        <p class="fw-bold mb-2">{{ __('support.report.items_intro') }}</p>
                        <div id="support-items-list" class="accordion mb-3"></div>
                        <button type="button" id="support-try-chat-btn" class="btn btn-outline-primary d-none">
                            {{ __('support.report.try_chat_button') }}
                        </button>
                    </div>
                </div>

                <div class="card admin-dash-card mb-3 d-none" id="support-no-items-card">
                    <i class="bi bi-info-circle admin-dash-card-icon"></i>
                    <div class="card-body">
                        <p id="support-no-items" class="text-muted mb-0">{{ __('support.report.no_items') }}</p>
                    </div>
                </div>

                <div class="card admin-dash-card mb-3 d-none" id="support-chat">
                    <i class="bi bi-chat-dots admin-dash-card-icon"></i>
                    <div class="card-header">{{ __('support.report.chat_title') }}</div>
                    <div class="card-body">
                        <div id="support-chat-messages" class="mb-3 support-chat-messages"></div>
                        <div id="support-chat-unavailable" class="alert alert-warning d-none">
                            {{ __('support.report.chat_unavailable') }}
                        </div>
                        <div id="support-chat-input-group" class="input-group">
                            <input type="text" id="support-chat-input" class="form-control" placeholder="{{ __('support.report.chat_placeholder') }}">
                            <button type="button" id="support-chat-send" class="btn btn-primary">{{ __('support.report.chat_send') }}</button>
                        </div>
                        <button type="button" id="support-write-email-btn" class="btn btn-link mt-2 d-none">
                            {{ __('support.report.write_email_button') }}
                        </button>
                    </div>
                </div>

                <div class="card admin-dash-card d-none" id="support-ticket-form-card">
                    <i class="bi bi-envelope admin-dash-card-icon"></i>
                    <div class="card-header">{{ __('support.report.ticket_form_title') }}</div>
                    <div class="card-body">
                        <form id="support-ticket-form" method="POST" action="{{ route('support.report.store') }}">
                            @csrf
                            <input type="hidden" name="category_key" id="support-ticket-category-key">
                            <input type="hidden" name="chat_transcript" id="support-ticket-transcript">

                            <div class="mb-3" id="support-ticket-email-group">
                                <x-input-label for="support-ticket-email" class="form-label" required>{{ __('support.report.ticket_email_label') }}</x-input-label>
                                <input type="email" name="guest_email" id="support-ticket-email" class="form-control @error('guest_email') is-invalid @enderror" value="{{ old('guest_email') }}" @error('guest_email') aria-invalid="true" aria-describedby="guest_email-error" @enderror>
                                <x-field-error field="guest_email" />
                            </div>

                            <div class="mb-3">
                                <x-input-label for="support-ticket-subject" class="form-label">{{ __('support.report.ticket_subject_label') }}</x-input-label>
                                <input type="text" name="subject" id="support-ticket-subject" class="form-control @error('subject') is-invalid @enderror" value="{{ old('subject') }}" @error('subject') aria-invalid="true" aria-describedby="subject-error" @enderror>
                                <x-field-error field="subject" />
                            </div>

                            <div class="mb-3">
                                <x-input-label for="support-ticket-message" class="form-label" required>{{ __('support.report.ticket_message_label') }}</x-input-label>
                                <textarea name="body" id="support-ticket-message" class="form-control @error('body') is-invalid @enderror" rows="5" required @error('body') aria-invalid="true" aria-describedby="body-error" @enderror>{{ old('body') }}</textarea>
                                <x-field-error field="body" />
                            </div>

                            @guest
                                <x-turnstile />
                            @endguest

                            <button type="submit" class="btn btn-primary">{{ __('support.report.ticket_submit') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
    <style>
        .support-chat-messages {
            max-height: 320px;
            overflow-y: auto;
        }
        .support-chat-bubble {
            max-width: 85%;
            padding: .5rem .75rem;
            border-radius: .75rem;
            margin-bottom: .5rem;
        }
        .support-chat-bubble--user {
            margin-left: auto;
            background: var(--bs-primary-bg-subtle, #cfe2ff);
        }
        .support-chat-bubble--assistant {
            background: var(--bs-secondary-bg, #e9ecef);
        }
    </style>
@endpush

@push('scripts')
    @vite(['resources/js/support.js'])
@endpush
