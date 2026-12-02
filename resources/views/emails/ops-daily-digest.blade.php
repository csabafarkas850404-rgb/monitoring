<x-mail::message>
# {{ __('mail-notifications.ops_daily_digest.heading') }}

@if($aiSummary)
{{ $aiSummary }}

---
@endif

- {{ __('mail-notifications.ops_daily_digest.open_errors_label') }} {{ $stats['open_errors'] }}
- {{ __('mail-notifications.ops_daily_digest.open_job_errors_label') }} {{ $stats['open_job_errors'] }}
- {{ __('mail-notifications.ops_daily_digest.pending_reports_label') }} {{ $stats['pending_reports'] }}
- {{ __('mail-notifications.ops_daily_digest.pending_appeals_label') }} {{ $stats['pending_appeals'] }}
- {{ __('mail-notifications.ops_daily_digest.reconciliation_issues_label') }} {{ $stats['reconciliation_issues'] }}
- {{ __('mail-notifications.ops_daily_digest.pending_withdrawals_label') }} {{ $stats['pending_withdrawals'] }}@if($stats['oldest_pending_withdrawal_days'] !== null) ({{ __('mail-notifications.ops_daily_digest.oldest_pending_withdrawal', ['days' => $stats['oldest_pending_withdrawal_days']]) }})@endif
@if($stats['audit_s3_buffer_length'] >= 0)
- {{ __('mail-notifications.ops_daily_digest.audit_s3_buffer_label') }} {{ $stats['audit_s3_buffer_length'] }}
@endif
@if($stats['subscriptions_with_unknown_price'] > 0)
- {{ __('mail-notifications.ops_daily_digest.unknown_price_subscriptions_label') }} {{ $stats['subscriptions_with_unknown_price'] }}
@endif

@if($stats['pending_reports'] > 0)
<x-mail::button :url="url('/admin/reports')">
{{ __('mail-notifications.ops_daily_digest.open_reports_button') }}
</x-mail::button>
@endif

@if($stats['pending_withdrawals'] > 0)
<x-mail::button :url="url('/admin/refunds')">
{{ __('mail-notifications.ops_daily_digest.open_refunds_button') }}
</x-mail::button>
@endif

@if($stats['reconciliation_issues'] > 0)
<x-mail::button :url="url('/admin/reconciliation')">
{{ __('mail-notifications.ops_daily_digest.open_reconciliation_button') }}
</x-mail::button>
@endif

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
