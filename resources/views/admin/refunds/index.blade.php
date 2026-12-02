@extends('layouts.app')

@section('content')
@php
    $statusLabels = __('billing.status_labels');
    $statusBadgeClasses = [
        'pending' => 'bg-warning text-dark',
        'issued' => 'bg-success',
        'sent' => 'bg-primary',
        'cancelled' => 'bg-secondary',
        'failed' => 'bg-danger',
    ];
@endphp
<div class="container">
    <x-admin-help :what="__('admin.help.refunds.what')" :how="__('admin.help.refunds.how')" :when="__('admin.help.refunds.when')" />

    @if($pendingWithdrawals->isNotEmpty())
        <div class="card mb-4 border-warning">
            <div class="card-header bg-warning-subtle">{{ __('admin.withdrawals.pending_title', ['count' => $pendingWithdrawals->count()]) }}</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.withdrawals.requested_at') }}</th>
                            <th scope="col">{{ __('admin.withdrawals.user') }}</th>
                            <th scope="col">{{ __('admin.withdrawals.plan') }}</th>
                            <th scope="col">{{ __('admin.withdrawals.contract_started_at') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingWithdrawals as $withdrawal)
                            <tr>
                                <td class="text-muted">{{ $withdrawal->requested_at->format('Y.m.d. H:i') }}</td>
                                <td>{{ $withdrawal->user?->name }} <span class="text-muted small">{{ $withdrawal->user?->email }}</span>
                                    @if($withdrawal->note)<div class="small text-danger">{{ $withdrawal->note }}</div>@endif
                                </td>
                                <td>{{ $withdrawal->plan_label }}</td>
                                <td class="text-muted">{{ $withdrawal->contract_started_at->format('Y.m.d.') }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('admin.refunds.withdrawals.close', $withdrawal) }}" class="d-inline-flex gap-1 align-items-center">
                                        @csrf
                                        <input type="text" name="note" class="form-control form-control-sm" style="width: 12rem" required maxlength="2000" placeholder="{{ __('admin.withdrawals.close_note_placeholder') }}" aria-label="{{ __('admin.withdrawals.close_note_placeholder') }}">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('admin.withdrawals.close_button') }}</button>
                                    </form>
                                    <a href="{{ route('admin.refunds.index', ['user_query' => $withdrawal->user_id]) }}" class="btn btn-sm btn-primary">{{ __('admin.withdrawals.open_button') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header">{{ __('admin.refunds.search_title') }}</div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.refunds.index') }}" class="row g-3 align-items-end">
                <div class="col-12">
                    <x-required-note class="mb-2" />
                </div>
                <div class="col-md-10">
                    <x-input-label for="user_query" class="form-label" required>{{ __('admin.refunds.search_title') }}</x-input-label>
                    <input type="text" name="user_query" id="user_query" class="form-control" value="{{ $userQuery }}"
                           placeholder="{{ __('admin.refunds.search_placeholder') }}" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ __('admin.refunds.search') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if($userQuery)
        @if(! $foundUser)
            <div class="alert alert-warning">{{ __('admin.refunds.user_not_found') }}</div>
        @else
            @if($repeatPurchaseSignalKinds !== [])
                <div class="alert alert-warning" role="alert">{{ __('admin.refunds.repeat_purchase_warning', ['signals' => collect($repeatPurchaseSignalKinds)->map(fn ($kind) => __('admin.refunds.signal_kinds.'.$kind->value))->implode(', ')]) }}</div>
            @endif

            @if($foundUser->trashed())
                <div class="alert alert-info" role="alert">{{ __('admin.refunds.deleted_account_notice') }}</div>
            @endif

            <div class="card mb-4">
                <div class="card-body">
                    <strong>{{ __('admin.refunds.user_tile_name') }}:</strong> {{ $foundUser->name }}
                    &nbsp; <strong>{{ __('admin.refunds.user_tile_email') }}:</strong> {{ $foundUser->email }}
                </div>
            </div>

            <div class="card">
                <div class="card-header">{{ __('admin.refunds.invoices_title') }}</div>
                <div class="card-body">
                    @if($invoices->isEmpty())
                        <p class="mb-0 text-muted">{{ __('admin.refunds.no_invoices') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('admin.refunds.date') }}</th>
                                        <th scope="col">{{ __('admin.refunds.invoice_number') }}</th>
                                        <th scope="col">{{ __('admin.refunds.amount') }}</th>
                                        <th scope="col">{{ __('admin.refunds.status') }}</th>
                                        <th scope="col">{{ __('admin.refunds.refundable') }}</th>
                                        <th scope="col"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($invoices as $invoice)
                                        <tr>
                                            <td>{{ ($invoice->issued_at ?? $invoice->created_at)->format('Y.m.d. H:i') }}</td>
                                            <td>{{ $invoice->invoice_number ?? '-' }}</td>
                                            <td>{{ app(\App\Services\LocalizedPriceService::class)->formatAmount($invoice->total, $invoice->currency) }}</td>
                                            <td>
                                                <span class="badge {{ $statusBadgeClasses[$invoice->status->value] ?? 'bg-secondary' }}">
                                                    {{ $statusLabels[$invoice->status->value] ?? $invoice->status->value }}
                                                </span>
                                                @if($invoice->has_refund)
                                                    <i class="bi bi-arrow-counterclockwise text-muted ms-1" title="{{ __('admin.refunds.has_refund_hint') }}"></i>
                                                @endif
                                            </td>
                                            <td>{{ app(\App\Services\LocalizedPriceService::class)->formatAmount($invoice->refundable_amount, $invoice->currency) }}</td>
                                            <td>
                                                {{-- A tényleges form egy modalban van, a táblán KÍVÜL (lásd lent) -
                                                     ha az űrlap ide, a cellába kerülne, kinyitáskor szétfeszítené a
                                                     sort/táblát. Ez itt csak a trigger. --}}
                                                @if($invoice->refundable_amount > 0 && $invoice->stripe_payment_intent_id)
                                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                                            data-bs-toggle="modal" data-bs-target="#refund-modal-{{ $invoice->id }}">
                                                        {{ __('admin.refunds.refund_button') }}
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @foreach($invoices as $invoice)
                            @if($invoice->refundable_amount > 0 && $invoice->stripe_payment_intent_id)
                                <div class="modal fade" id="refund-modal-{{ $invoice->id }}" tabindex="-1"
                                     aria-labelledby="refund-modal-{{ $invoice->id }}-title" aria-hidden="true">
                                    <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                        <div class="modal-content">
                                            {{-- A modal-dialog-scrollable a header/body/footert flex-elemként
                                                 kezelné, hogy a body-t korlátozott magasságra vágja és
                                                 scrollozhatóvá tegye - de mivel mindhármat egy <form> fogja
                                                 közre (kell a POST-hoz), a formnak KELL átvennie ugyanezt a
                                                 flex-column + min-height:0 viselkedést, különben a form
                                                 (alapból sima block elem) csak "megnő" a tartalom méretére, és
                                                 a modal simán levágja alul (nem scrollozható) - lásd a Bootstrap
                                                 modal-dialog-scrollable + form kombó ismert korlátját. --}}
                                            <form action="{{ route('admin.refunds.store', ['invoice' => $invoice->id, 'user_query' => $userQuery]) }}" method="POST"
                                                  class="d-flex flex-column" style="flex: 1 1 auto; min-height: 0; overflow: hidden;">
                                                @csrf
                                                <input type="hidden" name="refund_token" value="{{ \Illuminate\Support\Str::uuid() }}">

                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="refund-modal-{{ $invoice->id }}-title">
                                                        {{ __('admin.refunds.refund_button') }} - {{ $invoice->invoice_number ?? '#'.$invoice->id }}
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.close') }}"></button>
                                                </div>

                                                <div class="modal-body">
                                                    <x-required-note class="mb-2" />

                                                    <div class="mb-2">
                                                        <x-input-label class="form-label" required>{{ __('admin.refunds.reason_code_label') }}</x-input-label>
                                                        <select name="refund_reason" class="form-select js-refund-reason" required>
                                                            <option value="" disabled @selected(! $foundWithdrawal)>{{ __('admin.refunds.reason_code_placeholder') }}</option>
                                                            @foreach ($refundReasonOptions as $value => $label)
                                                                <option value="{{ $value }}" @selected($foundWithdrawal && $value === 'statutory_withdrawal')>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>

                                                    {{-- "Statutory" segéd-mezők - csak a jogszabályi okoknál jelennek meg
                                                         (JS, lásd @push('scripts')). Ez CSAK a RefundPolicyResolver
                                                         számára ad bemenetet a "Számítás" gombhoz - az így kapott
                                                         összeg az amount mezőbe kerül JAVASLATKÉNT, kézzel felülírható
                                                         marad, lásd /admin/docs/refund-policy és
                                                         AdminRefundController::calculate() docblockja. --}}
                                                    <div class="statutory-fields border rounded p-2 mb-2 bg-body-tertiary" data-reasons="statutory_withdrawal,digital_service_non_conformity,unauthorized_renewal,undisclosed_price_increase" hidden>
                                                        <div class="row g-2">
                                                            <div class="col-6">
                                                                <label class="form-label small mb-0">{{ __('admin.refunds.jurisdiction_country_label') }}</label>
                                                                <input type="text" name="jurisdiction_country" class="form-control form-control-sm" maxlength="2"
                                                                       value="{{ $defaultJurisdiction[0] }}">
                                                            </div>
                                                            <div class="col-6">
                                                                <label class="form-label small mb-0">{{ __('admin.refunds.jurisdiction_state_label') }}</label>
                                                                <input type="text" name="jurisdiction_state" class="form-control form-control-sm" maxlength="2"
                                                                       value="{{ $defaultJurisdiction[1] }}">
                                                            </div>
                                                            <div class="col-6">
                                                                <label class="form-label small mb-0">{{ __('admin.refunds.period_start_label') }}</label>
                                                                <input type="date" name="period_start" class="form-control form-control-sm"
                                                                       value="{{ $currentPeriod && $invoice->stripe_subscription_id === $currentPeriod['stripe_id'] ? $currentPeriod['start'] : '' }}">
                                                            </div>
                                                            <div class="col-6">
                                                                <label class="form-label small mb-0">{{ __('admin.refunds.period_end_label') }}</label>
                                                                <input type="date" name="period_end" class="form-control form-control-sm"
                                                                       value="{{ $currentPeriod && $invoice->stripe_subscription_id === $currentPeriod['stripe_id'] ? $currentPeriod['end'] : '' }}">
                                                            </div>
                                                        </div>

                                                        <div class="reason-field mt-2" data-reason="statutory_withdrawal" hidden>
                                                            <div class="row g-2">
                                                                <div class="col-6">
                                                                    <label class="form-label small mb-0">{{ __('admin.refunds.contract_started_at_label') }}</label>
                                                                    <input type="date" name="contract_started_at" class="form-control form-control-sm" value="{{ $foundWithdrawal?->contract_started_at->toDateString() }}">
                                                                </div>
                                                                <div class="col-6">
                                                                    <label class="form-label small mb-0">{{ __('admin.refunds.withdrawal_requested_at_label') }}</label>
                                                                    <input type="date" name="withdrawal_requested_at" class="form-control form-control-sm" value="{{ $foundWithdrawal?->requested_at->toDateString() }}">
                                                                </div>
                                                                <div class="col-12 form-check mt-1">
                                                                    <input type="checkbox" name="immediate_performance_acknowledged" value="1" class="form-check-input" id="ipa-{{ $invoice->id }}" @checked($acknowledgedSubscriptionIds->contains($invoice->stripe_subscription_id))>
                                                                    <label class="form-check-label small" for="ipa-{{ $invoice->id }}">{{ __('admin.refunds.immediate_performance_acknowledged_label') }}</label>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="reason-field mt-2" data-reason="digital_service_non_conformity" hidden>
                                                            <label class="form-label small mb-0">{{ __('admin.refunds.non_conforming_since_at_label') }}</label>
                                                            <input type="date" name="non_conforming_since_at" class="form-control form-control-sm">
                                                        </div>

                                                        <div class="reason-field mt-2" data-reason="unauthorized_renewal" hidden>
                                                            <label class="form-label small mb-0">{{ __('admin.refunds.unauthorized_amount_minor_label') }}</label>
                                                            <input type="number" name="unauthorized_amount_minor" class="form-control form-control-sm js-minor-amount"
                                                                   data-currency="{{ $invoice->currency }}" min="1">
                                                            <div class="form-text js-minor-amount-preview"></div>
                                                        </div>

                                                        <div class="reason-field mt-2" data-reason="undisclosed_price_increase" hidden>
                                                            <label class="form-label small mb-0">{{ __('admin.refunds.price_increase_charged_at_label') }}</label>
                                                            <input type="date" name="price_increase_charged_at" class="form-control form-control-sm">
                                                        </div>

                                                        <button type="button" class="btn btn-sm btn-outline-primary mt-2 js-calculate-refund" data-invoice-id="{{ $invoice->id }}">
                                                            {{ __('admin.refunds.calculate_button') }}
                                                        </button>
                                                        <div class="js-calculate-result small mt-2"></div>
                                                    </div>
                                                    <input type="hidden" name="computed_rule_code" class="js-computed-rule-code" value="">

                                                    <div class="mb-2">
                                                        <x-input-label class="form-label" required>{{ __('admin.refunds.amount_label') }}</x-input-label>
                                                        <input type="number" name="amount" class="form-control js-amount js-minor-amount"
                                                               data-currency="{{ $invoice->currency }}" min="1"
                                                               max="{{ $invoice->refundable_amount }}" value="{{ $invoice->refundable_amount }}" required>
                                                        <div class="form-text js-minor-amount-preview"></div>
                                                    </div>
                                                    <div class="mb-2">
                                                        <x-input-label class="form-label" required>{{ __('admin.refunds.reason_label') }}</x-input-label>
                                                        <textarea name="reason" class="form-control" rows="2" required></textarea>
                                                    </div>

                                                    <div class="alert alert-info small mb-0">
                                                        <strong>{{ __('admin.refunds.reason_help_title') }}</strong>
                                                        <dl class="row mb-0 mt-2">
                                                            @foreach ($refundReasonOptions as $value => $label)
                                                                <dt class="col-sm-4">{{ $label }}</dt>
                                                                <dd class="col-sm-8">{{ __('admin.refunds.reason_option_descriptions.'.$value) }}</dd>
                                                            @endforeach
                                                        </dl>
                                                    </div>
                                                </div>

                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('common.close') }}</button>
                                                    <button type="submit" class="btn btn-danger"
                                                            onclick="return confirm(@js(__('admin.refunds.confirm')))">
                                                        {{ __('admin.refunds.confirm_button') }}
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">{{ __('admin.refunds.refunds_history_title') }}</div>
                <div class="card-body">
                    @if($refunds->isEmpty())
                        <p class="mb-0 text-muted">{{ __('admin.refunds.no_refunds_yet') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('admin.refunds.date') }}</th>
                                        <th scope="col">{{ __('admin.refunds.invoice_number') }}</th>
                                        <th scope="col">{{ __('admin.refunds.amount') }}</th>
                                        <th scope="col">{{ __('admin.refunds.reason_code_label') }}</th>
                                        <th scope="col">{{ __('admin.refunds.rule_code_label') }}</th>
                                        <th scope="col">{{ __('admin.refunds.refund_status_label') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($refunds as $refund)
                                        <tr>
                                            <td>{{ $refund->requested_at->format('Y.m.d. H:i') }}</td>
                                            <td>{{ $refund->invoice?->invoice_number ?? ($refund->invoice_id ? '#'.$refund->invoice_id : '-') }}</td>
                                            <td>{{ app(\App\Services\LocalizedPriceService::class)->formatAmount($refund->amount, $refund->currency) }}</td>
                                            <td>{{ $refundReasonOptions[$refund->reason->value] ?? $refund->reason->value }}</td>
                                            <td><code class="small">{{ $refund->rule_code->value }}</code></td>
                                            <td>
                                                <span class="badge {{ $refund->status === 'processed' ? 'bg-success' : 'bg-secondary' }}">
                                                    {{ $refund->status }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="text-muted small mb-0">{{ __('admin.refunds.refunds_history_note') }}</p>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        function toggleStatutoryFields(select) {
            var form = select.closest('form');
            var box = form.querySelector('.statutory-fields');

            if (! box) {
                return;
            }

            var isStatutory = box.dataset.reasons.split(',').indexOf(select.value) !== -1;
            box.hidden = ! isStatutory;

            form.querySelectorAll('.reason-field').forEach(function (field) {
                field.hidden = field.dataset.reason !== select.value;
            });
        }

        // Az összeg-javaslat csak addig marad érvényes/kategorizálható
        // (computed_rule_code), amíg az admin nem nyúl hozzá kézzel az
        // ok/dátumok/összeghez utána - különben egy elavult rule_code
        // kerülne az audit-naplóba egy közben megváltoztatott összeghez.
        function invalidateComputedRuleCode(form) {
            var ruleCodeInput = form.querySelector('.js-computed-rule-code');
            var resultBox = form.querySelector('.js-calculate-result');

            if (ruleCodeInput) {
                ruleCodeInput.value = '';
            }
            if (resultBox && resultBox.textContent) {
                resultBox.textContent = '{{ __('admin.refunds.calculate_stale') }}';
                resultBox.className = 'js-calculate-result small mt-2 text-muted';
            }
        }

        // A backend (Stripe API, RefundPolicyResolver, audit-napló) SZÁNDÉKOSAN
        // a legkisebb pénznemegységben (fillér/cent) dolgozik végig - ezt NEM
        // változtatjuk meg (valós pénzmozgás, felesleges kockázat lenne egy
        // ilyen átalakítás). Ehelyett csak egy élő, emberi-olvasható előnézetet
        // mutatunk az input mellett, hogy az admin lássa, ténylegesen mennyi
        // pénzről van szó - maga a beküldött érték (input.value) változatlanul
        // legkisebb pénznemegység marad.
        function formatMinorAmount(minorAmount, currency) {
            if (isNaN(minorAmount)) {
                return '';
            }

            var major = minorAmount / 100;
            var formatted = new Intl.NumberFormat('hu-HU', {maximumFractionDigits: 0}).format(major);

            return '≈ ' + formatted + ' ' + (currency || '').toUpperCase();
        }

        function updateMinorAmountPreview(input) {
            var wrapper = input.closest('.mb-2, .reason-field');
            var preview = wrapper ? wrapper.querySelector('.js-minor-amount-preview') : null;

            if (! preview) {
                return;
            }

            preview.textContent = formatMinorAmount(parseInt(input.value, 10), input.dataset.currency);
        }

        document.querySelectorAll('.js-minor-amount').forEach(function (input) {
            updateMinorAmountPreview(input);
            input.addEventListener('input', function () {
                updateMinorAmountPreview(input);
            });
        });

        document.querySelectorAll('.js-refund-reason').forEach(function (select) {
            toggleStatutoryFields(select);
            select.addEventListener('change', function () {
                toggleStatutoryFields(select);
                invalidateComputedRuleCode(select.closest('form'));
            });
        });

        document.querySelectorAll('.statutory-fields input, .js-amount').forEach(function (input) {
            input.addEventListener('input', function () {
                invalidateComputedRuleCode(input.closest('form'));
            });
        });

        document.querySelectorAll('.js-calculate-refund').forEach(function (button) {
            button.addEventListener('click', function () {
                var form = button.closest('form');
                var invoiceId = button.dataset.invoiceId;
                var resultBox = form.querySelector('.js-calculate-result');
                var ruleCodeInput = form.querySelector('.js-computed-rule-code');
                var amountInput = form.querySelector('.js-amount');

                resultBox.className = 'js-calculate-result small mt-2 text-muted';
                resultBox.textContent = '{{ __('admin.refunds.calculating') }}';

                fetch('{{ url('/admin/refunds') }}/' + invoiceId + '/calculate', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                    body: new FormData(form),
                })
                    .then(function (response) {
                        return response.json().then(function (data) {
                            return {ok: response.ok, data: data};
                        });
                    })
                    .then(function (result) {
                        if (! result.ok) {
                            resultBox.className = 'js-calculate-result small mt-2 text-danger';
                            resultBox.textContent = result.data.message || '{{ __('admin.refunds.calculate_failed') }}';

                            return;
                        }

                        var data = result.data;
                        ruleCodeInput.value = data.rule_code;

                        var text = (data.eligible
                            ? '{{ __('admin.refunds.calculate_eligible') }}'
                            : '{{ __('admin.refunds.calculate_not_eligible') }}')
                            + ' [' + data.rule_code + '] '
                            + formatMinorAmount(data.amount_minor, data.currency)
                            + (data.explanation ? ' - ' + data.explanation : '');

                        if (data.eligible) {
                            amountInput.value = Math.min(data.amount_minor, parseInt(amountInput.max, 10));
                            updateMinorAmountPreview(amountInput);
                        }

                        if (data.amount_minor > data.refundable_amount) {
                            text += ' {{ __('admin.refunds.calculate_exceeds_refundable') }}';
                        }

                        resultBox.className = 'js-calculate-result small mt-2 ' + (data.eligible ? 'text-success' : 'text-warning');
                        resultBox.textContent = text;
                    })
                    .catch(function () {
                        resultBox.className = 'js-calculate-result small mt-2 text-danger';
                        resultBox.textContent = '{{ __('admin.refunds.calculate_failed') }}';
                    });
            });
        });
    })();
</script>
@endpush
