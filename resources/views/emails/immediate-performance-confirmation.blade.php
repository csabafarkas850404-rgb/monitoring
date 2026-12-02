<x-mail::message>
# {{ __('mail-notifications.immediate_performance_confirmation.heading') }}

{{ __('mail-notifications.immediate_performance_confirmation.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.immediate_performance_confirmation.intro', ['plan' => $plan, 'date' => $acknowledgedAt]) }}

**{{ __('mail-notifications.immediate_performance_confirmation.statement_label') }}**

> {{ $statement }}

{{ __('mail-notifications.immediate_performance_confirmation.withdrawal', ['days' => $days, 'deadline' => $deadline]) }}

<x-mail::button :url="$subscriptionUrl">
{{ __('mail-notifications.immediate_performance_confirmation.button') }}
</x-mail::button>

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
