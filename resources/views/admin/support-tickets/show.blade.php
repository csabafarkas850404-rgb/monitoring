@extends('layouts.app')

@section('content')
@php
    $senderEmail = $ticket->user?->email ?? $ticket->guest_email;
    $categoryTitle = $ticket->category?->translated('title') ?? __('support.admin.tickets.category_other');
    $isClosed = $ticket->status === \App\Enums\SupportTicketStatus::Closed;
@endphp
<div class="container">
    {{-- h2, nem h1 - a breadcrumb (resources/views/components/admin-breadcrumb.blade.php)
         már renderel egy oldal-szintű h1-et (admin.nav.support_tickets szöveggel). --}}
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-4">
        <h2 class="h4 mb-0 text-break">{{ $ticket->subject ?: $categoryTitle }}</h2>
        <span class="badge fs-6 {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span>
    </div>

    <div class="row g-4">
        {{-- Bal oszlop: a beszélgetés időrendben (bejelentés, fordítás, chatbot, válaszok), alatta a válaszűrlap. --}}
        <div class="col-lg-8 order-2 order-lg-1">
            <div class="card mb-3">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="fw-semibold">{{ __('support.admin.tickets.original_label', ['locale' => strtoupper($ticket->original_locale)]) }}</span>
                    <span class="small text-muted">{{ $ticket->created_at->format('Y.m.d. H:i') }}</span>
                </div>
                <div class="card-body">
                    <p class="mb-0 text-break" style="white-space: pre-line;">{{ $ticket->original_body }}</p>
                </div>

                @if($ticket->translated_body)
                    <div class="card-body border-top bg-body-tertiary">
                        <div class="small fw-semibold text-muted mb-2">🌐 {{ __('support.admin.tickets.translated_label') }}</div>
                        <p class="mb-0 text-break" style="white-space: pre-line;">{{ $ticket->translated_body }}</p>
                    </div>
                @elseif($ticket->original_locale !== 'hu')
                    <div class="card-body border-top bg-body-tertiary d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span class="text-muted small">{{ __('support.admin.tickets.translate_pending') }}</span>
                        <form action="{{ route('admin.support-tickets.translate', $ticket->id) }}" method="POST" class="mb-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                🌐 {{ __('support.admin.tickets.translate_button') }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            @if($ticket->chat_transcript)
                <details class="card mb-3">
                    <summary class="card-header fw-semibold" style="cursor: pointer;">
                        {{ __('support.admin.tickets.transcript_label') }}
                        <span class="badge text-bg-light border ms-1">{{ count($ticket->chat_transcript) }}</span>
                    </summary>
                    <div class="card-body">
                        @foreach($ticket->chat_transcript as $turn)
                            @php($fromUser = $turn['role'] === 'user')
                            <div class="d-flex mb-2 @if($fromUser) justify-content-start @else justify-content-end @endif">
                                <div class="rounded-3 px-3 py-2 small text-break @if($fromUser) bg-body-tertiary @else text-bg-primary @endif" style="max-width: 85%; white-space: pre-line;">
                                    <div class="fw-semibold opacity-75 mb-1">{{ $fromUser ? __('support.admin.tickets.transcript_user') : __('support.admin.tickets.transcript_assistant') }}</div>
                                    {{ $turn['content'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif

            @if($ticket->replies->isNotEmpty())
                <h3 class="h6 text-muted text-uppercase mt-4 mb-2">{{ __('support.admin.tickets.previous_replies_label') }}</h3>
                @foreach($ticket->replies as $reply)
                    <div class="card mb-2 border-start border-primary border-3">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between gap-2 small text-muted mb-2">
                                <span class="fw-semibold">{{ $reply->author?->name ?? '-' }}</span>
                                <span>{{ $reply->created_at->format('Y.m.d. H:i') }}</span>
                            </div>
                            <p class="mb-0 text-break" style="white-space: pre-line;">{{ $reply->body }}</p>
                        </div>
                    </div>
                @endforeach
            @endif

            @unless($isClosed)
                <div class="card mt-4">
                    <div class="card-body">
                        <form action="{{ route('admin.support-tickets.reply', $ticket->id) }}" method="POST" id="ticket-reply-form">
                            @csrf
                            <div class="mb-3">
                                <x-input-label for="body" class="form-label" required>{{ __('support.admin.tickets.reply_label') }}</x-input-label>
                                <textarea name="body" id="body" class="form-control" rows="5" maxlength="4000" required placeholder="{{ __('support.admin.tickets.reply_placeholder') }}">{{ old('body') }}</textarea>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="submit" class="btn btn-primary">{{ __('support.admin.tickets.reply_button') }}</button>
                                <button type="submit" name="close" value="1" class="btn btn-success">{{ __('support.admin.tickets.reply_and_close') }}</button>
                                {{-- A lezárás külön űrlap (egymásba ágyazott <form> nem lehet), a gomb a form attribútummal ide kerül. --}}
                                <button type="submit" form="ticket-close-form" class="btn btn-link text-secondary ms-md-auto">{{ __('support.admin.tickets.close_button') }}</button>
                            </div>
                        </form>
                        <form action="{{ route('admin.support-tickets.close', $ticket->id) }}" method="POST" id="ticket-close-form" class="d-none">
                            @csrf
                        </form>
                    </div>
                </div>
            @endunless
        </div>

        {{-- Jobb oszlop: a ticket adatai (mobilon a beszélgetés fölött). --}}
        <div class="col-lg-4 order-1 order-lg-2">
            <div class="card">
                <div class="card-body">
                    <dl class="mb-0">
                        <dt class="small text-muted fw-normal">{{ __('common.email') }}</dt>
                        <dd class="text-break">
                            {{ $senderEmail }}
                            @unless($ticket->user)
                                <span class="badge text-bg-secondary ms-1">{{ __('support.admin.tickets.from_guest_label') }}</span>
                            @endunless
                        </dd>

                        <dt class="small text-muted fw-normal">{{ __('support.admin.tickets.category_label') }}</dt>
                        <dd>{{ $categoryTitle }}</dd>

                        <dt class="small text-muted fw-normal">{{ __('support.admin.tickets.submitted_at_label') }}</dt>
                        <dd class="mb-0">{{ $ticket->created_at->format('Y.m.d. H:i') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
