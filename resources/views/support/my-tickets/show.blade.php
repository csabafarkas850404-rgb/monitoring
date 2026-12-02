@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => $ticket->subject ?: ($ticket->category?->translated('title') ?? __('support.admin.tickets.category_other'))])

            <p><span class="badge bg-secondary">{{ $ticket->status->label() }}</span></p>

            <div class="card admin-dash-card mb-3">
                <i class="bi bi-chat-left-text admin-dash-card-icon"></i>
                <div class="card-header">{{ __('support.my_tickets.your_message_label') }}</div>
                <div class="card-body">
                    <p class="text-muted small mb-2">{{ $ticket->created_at->format('Y.m.d. H:i') }}</p>
                    <p class="mb-0 text-break">{{ $ticket->original_body }}</p>
                </div>
            </div>

            @foreach($ticket->replies as $reply)
                <div class="card admin-dash-card mb-3 border-primary">
                    <i class="bi bi-reply admin-dash-card-icon"></i>
                    <div class="card-header">{{ __('support.my_tickets.admin_reply_label') }}</div>
                    <div class="card-body">
                        <p class="text-muted small mb-2">{{ $reply->created_at->format('Y.m.d. H:i') }}</p>
                        <p class="mb-0 text-break">{{ $reply->body }}</p>
                    </div>
                </div>
            @endforeach

            <a href="{{ route('support.tickets.index') }}" class="btn btn-link px-0">{{ __('support.my_tickets.back_to_list') }}</a>
        </div>
    </div>
</div>
@endsection
