<x-mail::message>
# {{ __('mail-notifications.withdrawal_received.heading') }}

{{ __('mail-notifications.withdrawal_received.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.withdrawal_received.intro', ['plan' => $plan, 'date' => $requestedAt]) }}

- {{ __('mail-notifications.withdrawal_received.detail_plan', ['plan' => $plan]) }}
- {{ __('mail-notifications.withdrawal_received.detail_started', ['date' => $contractStartedAt]) }}
- {{ __('mail-notifications.withdrawal_received.detail_requested', ['date' => $requestedAt]) }}

{{ __($refunded ? 'mail-notifications.withdrawal_received.outro_refunded' : 'mail-notifications.withdrawal_received.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
