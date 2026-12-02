<x-mail::message>
# {{ __('mail-notifications.ai_token_usage_alert.heading') }}

{{ __('mail-notifications.ai_token_usage_alert.intro', ['threshold' => $thresholdPercent]) }}

- {{ __('mail-notifications.ai_token_usage_alert.used_label') }}: {{ number_format($usedTokens) }}
- {{ __('mail-notifications.ai_token_usage_alert.budget_label') }}: {{ number_format($budget) }}
- {{ __('mail-notifications.ai_token_usage_alert.percent_label') }}: {{ $usedPercent }}%

{{ __('mail-notifications.ai_token_usage_alert.outro') }}

{{ config('app.name') }}
</x-mail::message>
