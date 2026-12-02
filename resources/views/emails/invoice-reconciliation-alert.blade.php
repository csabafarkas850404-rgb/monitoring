<x-mail::message>
# {{ __('mail-notifications.invoice_reconciliation_alert.heading') }}

{{ __('mail-notifications.invoice_reconciliation_alert.intro') }}

@if($result['failed_invoices']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.failed_invoices_heading', ['count' => $result['failed_invoices']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.failed_invoices_desc') }}

@foreach($result['failed_invoices'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->failure_reason }}
@endforeach
@endif

@if($result['stuck_pending']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.stuck_pending_heading', ['count' => $result['stuck_pending']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.stuck_pending_desc') }}

@foreach($result['stuck_pending'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ __('mail-notifications.invoice_reconciliation_alert.created_at_label') }}: {{ $invoice->created_at->format('Y.m.d. H:i') }}
@endforeach
@endif

@if($result['unarchived']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.unarchived_heading', ['count' => $result['unarchived']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.unarchived_desc') }}

@foreach($result['unarchived'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ __('mail-notifications.invoice_reconciliation_alert.issued_at_label') }}: {{ $invoice->issued_at?->format('Y.m.d. H:i') }}
@endforeach
@endif

@if($result['unsent']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.unsent_heading', ['count' => $result['unsent']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.unsent_desc') }}

@foreach($result['unsent'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ __('mail-notifications.invoice_reconciliation_alert.issued_at_label') }}: {{ $invoice->issued_at?->format('Y.m.d. H:i') }}
@endforeach
@endif

@if($result['failed_cancellations']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.failed_cancellations_heading', ['count' => $result['failed_cancellations']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.failed_cancellations_desc') }}

@foreach($result['failed_cancellations'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->cancellation_failure_reason }}
@endforeach
@endif

@if($result['failed_sends']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.failed_sends_heading', ['count' => $result['failed_sends']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.failed_sends_desc') }}

@foreach($result['failed_sends'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->send_failure_reason }}
@endforeach
@endif

@if($result['failed_partial_credit_notes']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.failed_partial_credit_notes_heading', ['count' => $result['failed_partial_credit_notes']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.failed_partial_credit_notes_desc') }}

@foreach($result['failed_partial_credit_notes'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->failure_reason }}
@endforeach
@endif

@if($result['stuck_pending_partial_credit_notes']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.stuck_pending_partial_credit_notes_heading', ['count' => $result['stuck_pending_partial_credit_notes']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.stuck_pending_partial_credit_notes_desc') }}

@foreach($result['stuck_pending_partial_credit_notes'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ __('mail-notifications.invoice_reconciliation_alert.created_at_label') }}: {{ $invoice->created_at->format('Y.m.d. H:i') }}
@endforeach
@endif

@if($result['undocumented_refunds']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.undocumented_refunds_heading', ['count' => $result['undocumented_refunds']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.undocumented_refunds_desc') }}

@foreach($result['undocumented_refunds'] as $refund)
- {{ __('mail-notifications.invoice_reconciliation_alert.user_number_prefix') }}{{ $refund->user_id }} - {{ $refund->provider_refund_id }} - {{ $refund->amount }} {{ $refund->currency }} - {{ __('mail-notifications.invoice_reconciliation_alert.payment_intent_label') }} {{ $refund->stripe_payment_intent_id }}
@endforeach
@endif

@if($result['failed_refunds']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.failed_refunds_heading', ['count' => $result['failed_refunds']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.failed_refunds_desc') }}

@foreach($result['failed_refunds'] as $refund)
- {{ __('mail-notifications.invoice_reconciliation_alert.user_number_prefix') }}{{ $refund->user_id }} - {{ $refund->provider_refund_id }} - {{ $refund->amount }} {{ $refund->currency }} - {{ __('mail-notifications.invoice_reconciliation_alert.payment_intent_label') }} {{ $refund->stripe_payment_intent_id }}
@endforeach
@endif

@if($result['amount_mismatches']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.amount_mismatches_heading', ['count' => $result['amount_mismatches']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.amount_mismatches_desc') }}

@foreach($result['amount_mismatches'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->amount_mismatch_detail }}
@endforeach
@endif

@if($result['location_evidence_mismatches']->isNotEmpty())
## {{ __('mail-notifications.invoice_reconciliation_alert.location_evidence_mismatches_heading', ['count' => $result['location_evidence_mismatches']->count()]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.location_evidence_mismatches_desc') }}

@foreach($result['location_evidence_mismatches'] as $invoice)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $invoice->id }} - {{ $invoice->billingAccount?->user?->email ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user') }} - {{ $invoice->location_evidence_detail }}
@endforeach
@endif

@if(count($result['orphaned_payments']) > 0)
## {{ __('mail-notifications.invoice_reconciliation_alert.orphaned_payments_heading', ['count' => count($result['orphaned_payments'])]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.orphaned_payments_desc') }}

@foreach($result['orphaned_payments'] as $payment)
- {{ __('mail-notifications.invoice_reconciliation_alert.user_number_prefix') }}{{ $payment['user_id'] }} - {{ __('mail-notifications.invoice_reconciliation_alert.payment_intent_label') }} {{ $payment['stripe_payment_intent_id'] }} - {{ $payment['type'] }} - {{ $payment['created_at'] }}
@endforeach
@endif

{{ config('app.name') }}
</x-mail::message>

@if(count($result['stripe_unrecorded_charges']) > 0)
## {{ __('mail-notifications.invoice_reconciliation_alert.stripe_unrecorded_charges_heading', ['count' => count($result['stripe_unrecorded_charges'])]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.stripe_unrecorded_charges_desc') }}

@foreach($result['stripe_unrecorded_charges'] as $charge)
- {{ $charge['user_id'] ? __('mail-notifications.invoice_reconciliation_alert.user_number_prefix').$charge['user_id'] : ($charge['customer'] ?? __('mail-notifications.invoice_reconciliation_alert.unknown_user')) }} - {{ __('mail-notifications.invoice_reconciliation_alert.payment_intent_label') }} {{ $charge['payment_intent'] }} - {{ $charge['amount'] }} {{ $charge['currency'] }} - {{ $charge['created_at'] }}
@endforeach
@endif

@if(count($result['stripe_refund_mismatches']) > 0)
## {{ __('mail-notifications.invoice_reconciliation_alert.stripe_refund_mismatches_heading', ['count' => count($result['stripe_refund_mismatches'])]) }}
{{ __('mail-notifications.invoice_reconciliation_alert.stripe_refund_mismatches_desc') }}

@foreach($result['stripe_refund_mismatches'] as $mismatch)
- {{ __('mail-notifications.invoice_reconciliation_alert.invoice_number_prefix') }}{{ $mismatch['invoice_id'] }} - {{ __('mail-notifications.invoice_reconciliation_alert.payment_intent_label') }} {{ $mismatch['payment_intent'] }} - Stripe: {{ $mismatch['stripe_refunded'] }}, {{ __('mail-notifications.invoice_reconciliation_alert.documented_label') }}: {{ $mismatch['documented'] }} {{ $mismatch['currency'] }}
@endforeach
@endif

@if(count($result['stripe_check_errors']) > 0)
## {{ __('mail-notifications.invoice_reconciliation_alert.stripe_check_errors_heading') }}
{{ __('mail-notifications.invoice_reconciliation_alert.stripe_check_errors_desc') }}

@foreach($result['stripe_check_errors'] as $error)
- {{ $error }}
@endforeach
@endif
