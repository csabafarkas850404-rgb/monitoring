@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => __('support.my_tickets.page_title')])

            <div class="card admin-dash-card">
                <i class="bi bi-life-preserver admin-dash-card-icon"></i>
                @if($tickets->isEmpty())
                    <div class="card-body">
                        <x-empty-state icon="life-preserver" :text="__('support.my_tickets.empty')" />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">{{ __('support.my_tickets.submitted_at_label') }}</th>
                                    <th scope="col">{{ __('support.my_tickets.category_label') }}</th>
                                    <th scope="col">{{ __('support.my_tickets.status_label') }}</th>
                                    <th scope="col"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tickets as $ticket)
                                    <tr>
                                        <td class="text-muted">{{ $ticket->created_at->format('Y.m.d. H:i') }}</td>
                                        <td>{{ $ticket->category?->translated('title') ?? __('support.admin.tickets.category_other') }}</td>
                                        <td><span class="badge bg-secondary">{{ $ticket->status->label() }}</span></td>
                                        <td class="text-end">
                                            <a href="{{ route('support.tickets.show', $ticket->id) }}" class="btn btn-sm btn-outline-primary">
                                                {{ __('support.my_tickets.view_link') }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($tickets->hasPages())
                        <div class="card-footer bg-body pt-3">
                            {{ $tickets->links('pagination::bootstrap-5') }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
