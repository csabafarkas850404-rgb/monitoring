<x-mail::message>
# {{ __('mail-notifications.invoice_summary.heading', ['frequency' => $summary['frequency_label'], 'period' => $summary['period_label']]) }}

- {{ __('mail-notifications.invoice_summary.invoice_count_label', ['count' => $summary['invoice_count']]) }}
- {{ __('mail-notifications.invoice_summary.credit_notes_label', ['count' => $summary['credit_note_count']]) }}
- {{ __('mail-notifications.invoice_summary.gross_revenue_label', ['amount' => number_format($summary['gross_revenue'], 0, ',', ' '), 'currency' => $summary['currency']]) }}
- {{ __('mail-notifications.invoice_summary.net_revenue_label', ['amount' => number_format($summary['net_revenue'], 0, ',', ' '), 'currency' => $summary['currency']]) }}
- {{ __('mail-notifications.invoice_summary.vat_total_label', ['amount' => number_format($summary['vat_total'], 0, ',', ' '), 'currency' => $summary['currency']]) }}

{{ __('mail-notifications.invoice_summary.export_note') }}

<x-mail::button :url="'https://app.billingo.hu'">
{{ __('mail-notifications.invoice_summary.open_billingo_button') }}
</x-mail::button>

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
