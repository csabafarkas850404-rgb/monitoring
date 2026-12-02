@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('account.blocked_users_title')])
    <p class="text-muted">{{ __('account.blocked_users_intro') }}</p>

    <div class="card admin-dash-card">
        <i class="bi bi-person-slash admin-dash-card-icon"></i>
        <div class="card-body">
            @if ($blocks->isEmpty())
                <x-empty-state icon="person-slash" :text="__('account.blocked_users_empty')" data-blocked-users-empty />
            @else
                <ul class="list-unstyled mb-0" data-blocked-users>
                    @foreach ($blocks as $block)
                        <li class="d-flex align-items-center gap-3 py-2 @if (! $loop->last) border-bottom @endif">
                            <x-nav-avatar :profile="$block->blocked->profile" :name="$block->blocked->name" />
                            <span>
                                {{ $block->blocked->name }}
                                <small class="text-muted d-block">{{ __('account.blocked_users_since', ['date' => $block->created_at->format('Y.m.d.')]) }}</small>
                            </span>
                            <form method="POST" action="{{ route('users.unblock', $block->blocked_id) }}" class="ms-auto mb-0"
                                  onsubmit="return confirm(@js(__('account.blocked_users_unblock_confirm', ['name' => $block->blocked->name])))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('account.blocked_users_unblock_button') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-3">
                    {{ $blocks->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>

    <a href="{{ route('account.edit') }}" class="btn btn-link px-0 mt-3">{{ __('account.back_to_account') }}</a>
</div>
@endsection
