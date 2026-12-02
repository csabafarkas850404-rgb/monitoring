@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.support_tickets.what')" :how="__('admin.help.support_tickets.how')" :when="__('admin.help.support_tickets.when')" />

    {{-- Nincs itt saját <h1> - a breadcrumb (resources/views/components/admin-breadcrumb.blade.php)
         már ugyanezzel a szöveggel (admin.nav.support_tickets) renderel egyet. --}}
    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-3">
        <div class="btn-group btn-group-sm" role="group">
            <a href="{{ route('admin.support-tickets.index') }}" class="btn btn-outline-secondary @if(! $status) active @endif">
                {{ __('support.admin.tickets.filter_all') }}
            </a>
            @foreach(\App\Enums\SupportTicketStatus::cases() as $case)
                <a href="{{ route('admin.support-tickets.index', ['status' => $case->value]) }}" class="btn btn-outline-secondary @if($status === $case) active @endif">
                    {{ $case->label() }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('support.admin.tickets.submitted_at_label') }}</th>
                        <th scope="col">{{ __('support.admin.tickets.category_label') }}</th>
                        <th scope="col">{{ __('common.email') }}</th>
                        <th scope="col">{{ __('support.admin.tickets.status_label') }}</th>
                        <th scope="col"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td class="text-muted">{{ $ticket->created_at->format('Y.m.d. H:i') }}</td>
                            <td>{{ $ticket->category?->translated('title') ?? __('support.admin.tickets.category_other') }}</td>
                            <td>
                                {{ $ticket->user?->email ?? $ticket->guest_email }}
                                @unless($ticket->user)
                                    <span class="badge bg-secondary">{{ __('support.admin.tickets.from_guest_label') }}</span>
                                @endunless
                            </td>
                            <td><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.support-tickets.show', $ticket->id) }}" class="btn btn-sm btn-outline-primary">
                                    {{ __('admin.reports.view') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">{{ __('support.admin.tickets.no_tickets') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tickets->hasPages())
            <div class="card-footer bg-body pt-3">
                {{ $tickets->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
