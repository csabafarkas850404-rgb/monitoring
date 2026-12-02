@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.expirations.what')" :how="__('admin.help.expirations.how')" :when="__('admin.help.expirations.when')" />

    {{-- Nincs itt saját <h1> - a breadcrumb (admin.nav.expirations) már renderel egyet. --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <p class="text-muted small mb-0">
            {{ __('admin.expirations.reminder_note', ['days' => implode(', ', $notifyDaysBefore)]) }}
        </p>
        <a href="{{ route('admin.expirations.create') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-plus-lg"></i> {{ __('admin.expirations.add') }}
        </a>
    </div>

    @unless($hasRecipients)
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i> {{ __('admin.expirations.no_recipients') }}
        </div>
    @endunless

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>{{ __('admin.expirations.name') }}</th>
                        <th>{{ __('admin.expirations.category') }}</th>
                        <th>{{ __('admin.expirations.expires_on') }}</th>
                        <th>{{ __('admin.expirations.status') }}</th>
                        <th>{{ __('admin.expirations.notes') }}</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($expirations as $expiration)
                        @php($daysLeft = $expiration->daysLeft())
                        <tr>
                            <td>
                                {{ $expiration->name }}
                                @if($expiration->isAutomatic())
                                    <span class="badge bg-info text-dark">{{ __('admin.expirations.automatic') }}</span>
                                @endif
                            </td>
                            <td>{{ $expiration->category->label() }}</td>
                            <td class="text-nowrap">{{ $expiration->expires_on->toDateString() }}</td>
                            <td class="text-nowrap">
                                @if($daysLeft < 0)
                                    <span class="badge bg-danger">{{ __('admin.expirations.expired') }}</span>
                                @else
                                    <span @class(['badge', 'bg-danger' => $daysLeft <= 7, 'bg-warning text-dark' => $daysLeft > 7 && $daysLeft <= 14, 'bg-success' => $daysLeft > 14])>
                                        {{ trans_choice('admin.expirations.days_left', $daysLeft, ['days' => $daysLeft]) }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted small">{{ $expiration->notes }}</td>
                            <td class="text-end text-nowrap">
                                @unless($expiration->isAutomatic())
                                    <a href="{{ route('admin.expirations.edit', $expiration) }}" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('admin.expirations.edit') }}"><i class="bi bi-pencil"></i></a>
                                    <form action="{{ route('admin.expirations.destroy', $expiration) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('admin.expirations.delete_confirm')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="{{ __('admin.expirations.delete') }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-muted text-center py-4">{{ __('admin.expirations.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
