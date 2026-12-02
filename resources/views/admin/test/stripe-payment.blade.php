@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.test_stripe_payment.what')" :how="__('admin.help.test_stripe_payment.how')" :when="__('admin.help.test_stripe_payment.when')" />

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.test_stripe_payment.redirect_title') }}</div>
        <div class="card-body">
            <p class="text-muted small">{{ __('admin.test_stripe_payment.redirect_intro') }}</p>

            <form method="POST" action="{{ route('admin.test.stripe-payment.own-pending') }}" class="mb-3">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    {{ __('admin.test_stripe_payment.create_own_pending_button') }}
                </button>
                @if($ownPendingRecordId)
                    <span class="text-muted small ms-2">{{ __('admin.test_stripe_payment.own_pending_id_label') }}: <code>{{ $ownPendingRecordId }}</code></span>
                @endif
            </form>

            <div class="d-flex gap-2">
                <a href="{{ route('payment.success') }}" class="btn btn-success">
                    {{ __('admin.test_stripe_payment.open_success_button') }}
                </a>
                <a href="{{ route('payment.cancel', array_filter(['payment_record_id' => $ownPendingRecordId])) }}" class="btn btn-danger">
                    {{ __('admin.test_stripe_payment.open_cancel_button') }}
                </a>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.test_stripe_payment.webhook_title') }}</div>
        <div class="card-body">
            <div class="alert alert-warning small">{{ __('admin.test_stripe_payment.webhook_warning') }}</div>

            <form method="GET" action="{{ route('admin.test.stripe-payment.index') }}" class="row g-3 align-items-end mb-4">
                <div class="col-md-10">
                    <x-input-label for="user_query" class="form-label">{{ __('admin.test_stripe_payment.user_search_title') }}</x-input-label>
                    <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}"
                           placeholder="{{ __('admin.test_stripe_payment.user_search_placeholder') }}">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.test_stripe_payment.search') }}</button>
                </div>
            </form>

            @if($userQuery)
                @if(! $foundUser)
                    <div class="alert alert-warning">{{ __('admin.test_stripe_payment.user_not_found') }}</div>
                @else
                    <div class="card mb-3">
                        <div class="card-body">
                            <strong>{{ __('admin.test_stripe_payment.user_tile_id') }}:</strong> {{ $foundUser->id }}
                            &nbsp; <strong>{{ __('admin.test_stripe_payment.user_tile_email') }}:</strong> {{ $foundUser->email }}
                            &nbsp; <strong>{{ __('admin.test_stripe_payment.user_tile_stripe_id') }}:</strong>
                            {{ $foundUser->stripe_id ?? __('admin.test_stripe_payment.user_tile_no_stripe_id') }}

                            @if(! $foundUser->stripe_id)
                                <div class="alert alert-info small mt-2 mb-0">{{ __('admin.test_stripe_payment.no_stripe_id_warning') }}</div>
                            @endif

                            <hr>

                            <div class="d-flex align-items-end gap-2 flex-wrap">
                                <form method="POST" action="{{ route('admin.test.stripe-payment.user-pending') }}" class="d-flex align-items-end gap-2 flex-wrap">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $foundUser->id }}">
                                    <div>
                                        <label class="form-label small mb-0">{{ __('admin.test_stripe_payment.create_pending_type_label') }}</label>
                                        <select name="type" class="form-select form-select-sm">
                                            <option value="one_time">{{ __('admin.test_stripe_payment.type_one_time') }}</option>
                                            <option value="subscription">{{ __('admin.test_stripe_payment.type_subscription') }}</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                                        {{ __('admin.test_stripe_payment.create_pending_button') }}
                                    </button>
                                </form>
                            </div>

                            @if($pendingRecords->isNotEmpty())
                                <div class="table-responsive mt-3">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th scope="col">{{ __('admin.test_stripe_payment.pending_id') }}</th>
                                                <th scope="col">{{ __('admin.test_stripe_payment.pending_type') }}</th>
                                                <th scope="col">{{ __('admin.test_stripe_payment.pending_created_at') }}</th>
                                                <th scope="col"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($pendingRecords as $record)
                                                <tr>
                                                    <td><code class="small">{{ $record->id }}</code></td>
                                                    <td>{{ $record->type }}</td>
                                                    <td>{{ $record->created_at }}</td>
                                                    <td>
                                                        <button type="button" class="btn btn-outline-primary btn-sm"
                                                                onclick="document.getElementById('payment_record_id').value='{{ $record->id }}'; document.getElementById('user_id_field').value='{{ $foundUser->id }}';">
                                                            {{ __('admin.test_stripe_payment.use_this_button') }}
                                                        </button>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            @endif

            <form method="POST" action="{{ route('admin.test.stripe-payment.webhook') }}">
                @csrf
                <input type="hidden" name="user_id" id="user_id_field" value="{{ $foundUser->id ?? '' }}">

                @if($ownPendingRecords->isNotEmpty())
                    <div class="mb-3">
                        <label for="own_pending_shortcut" class="form-label">{{ __('admin.test_stripe_payment.own_pending_shortcut_label') }}</label>
                        <select id="own_pending_shortcut" class="form-select"
                                onchange="if(this.value){ const [userId,recordId]=this.value.split('|'); document.getElementById('user_id_field').value=userId; document.getElementById('payment_record_id').value=recordId; document.getElementById('event_type').value='checkout.session.completed'; }">
                            <option value="">{{ __('admin.test_stripe_payment.own_pending_shortcut_placeholder') }}</option>
                            @foreach($ownPendingRecords as $record)
                                <option value="{{ Auth::id() }}|{{ $record->id }}">
                                    {{ $record->type }} - {{ $record->created_at }} ({{ $record->id }})
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('admin.test_stripe_payment.own_pending_shortcut_help') }}</div>
                    </div>
                @endif

                <div class="mb-3">
                    <x-input-label for="event_type" class="form-label" required>{{ __('admin.test_stripe_payment.event_type_label') }}</x-input-label>
                    <select name="event_type" id="event_type" class="form-select" required>
                        @foreach($eventTypes as $eventType)
                            <option value="{{ $eventType }}" @selected(old('event_type') === $eventType)>{{ $eventType }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">{{ __('admin.test_stripe_payment.event_type_help') }}</div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="payment_record_id" class="form-label">{{ __('admin.test_stripe_payment.payment_record_id_label') }}</label>
                        <input type="text" name="payment_record_id" id="payment_record_id" class="form-control" value="{{ old('payment_record_id') }}">
                        <div class="form-text">{{ __('admin.test_stripe_payment.payment_record_id_help') }}</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="stripe_customer_id" class="form-label">{{ __('admin.test_stripe_payment.stripe_customer_id_label') }}</label>
                        <input type="text" name="stripe_customer_id" id="stripe_customer_id" class="form-control" value="{{ old('stripe_customer_id', $foundUser->stripe_id ?? '') }}">
                        <div class="form-text">{{ __('admin.test_stripe_payment.stripe_customer_id_help') }}</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="stripe_subscription_id" class="form-label">{{ __('admin.test_stripe_payment.stripe_subscription_id_label') }}</label>
                        <input type="text" name="stripe_subscription_id" id="stripe_subscription_id" class="form-control" value="{{ old('stripe_subscription_id') }}">
                        <div class="form-text">{{ __('admin.test_stripe_payment.stripe_subscription_id_help') }}</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="stripe_payment_intent_id" class="form-label">{{ __('admin.test_stripe_payment.stripe_payment_intent_id_label') }}</label>
                        <input type="text" name="stripe_payment_intent_id" id="stripe_payment_intent_id" class="form-control" value="{{ old('stripe_payment_intent_id') }}" placeholder="pi_test_...">
                        <div class="form-text">{{ __('admin.test_stripe_payment.stripe_payment_intent_id_help') }}</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="stripe_charge_id" class="form-label">{{ __('admin.test_stripe_payment.stripe_charge_id_label') }}</label>
                        <input type="text" name="stripe_charge_id" id="stripe_charge_id" class="form-control" value="{{ old('stripe_charge_id') }}" placeholder="ch_...">
                        <div class="form-text">{{ __('admin.test_stripe_payment.stripe_charge_id_help') }}</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="stripe_dispute_id" class="form-label">{{ __('admin.test_stripe_payment.stripe_dispute_id_label') }}</label>
                        <input type="text" name="stripe_dispute_id" id="stripe_dispute_id" class="form-control" value="{{ old('stripe_dispute_id') }}">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="amount" class="form-label">{{ __('admin.test_stripe_payment.amount_label') }}</label>
                        <input type="number" name="amount" id="amount" class="form-control" value="{{ old('amount', 2000) }}" min="0">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="currency" class="form-label">{{ __('admin.test_stripe_payment.currency_label') }}</label>
                        <input type="text" name="currency" id="currency" class="form-control" value="{{ old('currency', $defaultCurrency) }}">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="billing_reason" class="form-label">{{ __('admin.test_stripe_payment.billing_reason_label') }}</label>
                        <select name="billing_reason" id="billing_reason" class="form-select">
                            <option value="subscription_cycle">{{ __('admin.test_stripe_payment.billing_reason_renewal') }}</option>
                            <option value="manual">{{ __('admin.test_stripe_payment.billing_reason_manual') }}</option>
                        </select>
                        <div class="form-text">{{ __('admin.test_stripe_payment.billing_reason_help') }}</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="dispute_outcome" class="form-label">{{ __('admin.test_stripe_payment.dispute_outcome_label') }}</label>
                    <select name="dispute_outcome" id="dispute_outcome" class="form-select" style="max-width: 300px;">
                        <option value="won">{{ __('admin.test_stripe_payment.dispute_outcome_won') }}</option>
                        <option value="lost">{{ __('admin.test_stripe_payment.dispute_outcome_lost') }}</option>
                    </select>
                    <div class="form-text">{{ __('admin.test_stripe_payment.dispute_outcome_help') }}</div>
                </div>

                <div class="mb-3">
                    <label for="card_fingerprint" class="form-label">{{ __('admin.test_stripe_payment.card_fingerprint_label') }}</label>
                    <input type="text" name="card_fingerprint" id="card_fingerprint" class="form-control" style="max-width: 300px;" maxlength="64" value="{{ old('card_fingerprint') }}">
                    <div class="form-text">{{ __('admin.test_stripe_payment.card_fingerprint_help') }}</div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('admin.test_stripe_payment.send_webhook_button') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
