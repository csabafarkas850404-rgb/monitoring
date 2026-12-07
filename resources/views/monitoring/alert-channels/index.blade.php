@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header :title="__('monitoring.channels.title')" :description="__('monitoring.channels.description')" />

    @if (session('webhook_secret'))
        <div class="alert alert-warning" role="alert">
            <strong>{{ __('monitoring.channels.secret_title') }}</strong>
            <p class="mb-1">{{ __('monitoring.channels.secret_note') }}</p>
            <code class="user-select-all">{{ session('webhook_secret') }}</code>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card">
                @if ($channels->isEmpty())
                    <div class="card-body">
                        <x-empty-state icon="envelope-at" :title="__('monitoring.channels.empty_title')" :text="__('monitoring.channels.empty_text')" />
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">{{ __('monitoring.channels.col_name') }}</th>
                                    <th scope="col">{{ __('monitoring.channels.col_status') }}</th>
                                    <th scope="col" class="d-none d-md-table-cell text-center">{{ __('monitoring.channels.col_monitors') }}</th>
                                    <th scope="col"><span class="visually-hidden">{{ __('monitoring.dashboard.col_actions') }}</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($channels as $channel)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><i class="bi bi-{{ $channel->type->icon() }}" aria-hidden="true"></i> {{ $channel->name }}</div>
                                            <div class="small text-body-secondary text-break">{{ $channel->type->label() }}@if ($channel->targetLabel() !== '') &middot; {{ $channel->targetLabel() }}@endif</div>
                                            @unless (in_array($channel->type, $allowedTypes, true))
                                                <div class="small mt-1"><span class="badge text-bg-secondary"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ __('monitoring.plan.channel_locked') }}</span> <a href="{{ route('payment.choose') }}">{{ __('monitoring.plan.upgrade') }}</a></div>
                                            @endunless
                                            @if ($channel->type === \App\Domain\Monitoring\Enums\AlertChannelType::Telegram && ! $channel->is_verified)
                                                @php($code = $channel->config['link_code'] ?? null)
                                                @if ($code && (int) ($channel->config['link_code_expires_at'] ?? 0) >= now()->timestamp)
                                                    <div class="small mt-1">
                                                        {{ __('monitoring.channels.telegram.instructions', ['bot' => '@'.config('monitoring.telegram.bot_username')]) }}
                                                        <code class="user-select-all">/start {{ $code }}</code>
                                                        @if (config('monitoring.telegram.bot_username'))
                                                            <a href="https://t.me/{{ config('monitoring.telegram.bot_username') }}?start={{ $code }}" target="_blank" rel="noopener">{{ __('monitoring.channels.telegram.open_bot') }}</a>
                                                        @endif
                                                    </div>
                                                @else
                                                    <div class="small mt-1 text-danger">{{ __('monitoring.channels.telegram.code_expired') }}</div>
                                                @endif
                                            @endif
                                        </td>
                                        <td>
                                            @if ($channel->is_verified)
                                                <span class="badge text-bg-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ __('monitoring.channels.verified') }}</span>
                                            @else
                                                <span class="badge text-bg-warning"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('monitoring.channels.pending') }}</span>
                                            @endif
                                        </td>
                                        <td class="d-none d-md-table-cell text-center">{{ $channel->monitors_count }}</td>
                                        <td class="text-end">
                                            <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                @if ($channel->is_verified)
                                                    <form method="POST" action="{{ route('alert-channels.test', $channel) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-send" aria-hidden="true"></i> {{ __('monitoring.channels.send_test') }}</button>
                                                    </form>
                                                @elseif (in_array($channel->type, [\App\Domain\Monitoring\Enums\AlertChannelType::Email, \App\Domain\Monitoring\Enums\AlertChannelType::Telegram], true))
                                                    <form method="POST" action="{{ route('alert-channels.resend', $channel) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-envelope-arrow-up" aria-hidden="true"></i> {{ $channel->type === \App\Domain\Monitoring\Enums\AlertChannelType::Telegram ? __('monitoring.channels.new_code') : __('monitoring.channels.resend') }}</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('alert-channels.destroy', $channel) }}" data-confirm="{{ __('monitoring.channels.delete_confirm') }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('monitoring.channels.delete') }}">
                                                        <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.channels.delete') }}</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card">
                <div class="card-body" id="channel-form">
                    <h2 class="h5 text-primary">{{ __('monitoring.channels.add_title') }}</h2>
                    <p class="small text-body-secondary">{{ __('monitoring.channels.account_note', ['email' => $accountEmail]) }}</p>

                    <form method="POST" action="{{ route('alert-channels.store') }}">
                        @csrf
                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="channel-type" class="form-label" required>{{ __('monitoring.channels.type_label') }}</x-input-label>
                            <select name="type" id="channel-type" data-channel-type class="form-select @error('type') is-invalid @enderror" required @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                                @foreach ($types as $type)
                                    <option value="{{ $type->value }}" @selected(old('type', 'email') === $type->value)>{{ $type->label() }}</option>
                                @endforeach
                            </select>
                            <x-field-error field="type" />
                        </div>

                        <div class="mb-3">
                            <x-input-label for="channel-name" class="form-label" required>{{ __('monitoring.channels.name_label') }}</x-input-label>
                            <input type="text" name="name" id="channel-name" maxlength="100" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name') }}" placeholder="{{ __('monitoring.channels.name_placeholder') }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            <x-field-error field="name" />
                        </div>

                        <div class="mb-3" data-for-types="email">
                            <x-input-label for="channel-address" class="form-label" required>{{ __('monitoring.channels.address_label') }}</x-input-label>
                            <input type="email" name="address" id="channel-address" maxlength="254" class="form-control @error('address') is-invalid @enderror"
                                   value="{{ old('address') }}" @error('address') aria-invalid="true" aria-describedby="address-error" @enderror>
                            <x-field-error field="address" />
                        </div>

                        <div class="mb-3" data-for-types="slack discord webhook">
                            <x-input-label for="channel-url" class="form-label" required>{{ __('monitoring.channels.webhook_url_label') }}</x-input-label>
                            <input type="url" name="webhook_url" id="channel-url" maxlength="2048" class="form-control @error('webhook_url') is-invalid @enderror"
                                   value="{{ old('webhook_url') }}" aria-describedby="channel-url-help @error('webhook_url') webhook_url-error @enderror" @error('webhook_url') aria-invalid="true" @enderror>
                            <div id="channel-url-help" class="form-text">{{ __('monitoring.channels.webhook_url_help') }}</div>
                            <x-field-error field="webhook_url" id="webhook_url-error" />
                        </div>

                        <p class="small text-body-secondary" data-for-types="telegram">{{ __('monitoring.channels.telegram.help') }}</p>

                        <button type="submit" class="btn btn-primary">{{ __('monitoring.channels.add_button') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    @vite(['resources/js/monitoring-form.js'])
@endpush
@endsection
