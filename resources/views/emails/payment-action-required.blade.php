<x-mail::message>
# {{ __('mail-notifications.payment_action_required.heading') }}

{{ __('mail-notifications.payment_action_required.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.payment_action_required.intro', ['amount' => $amount]) }}

<x-mail::button :url="$url">
{{ __('mail-notifications.payment_action_required.action') }}
</x-mail::button>

{{ __('mail-notifications.payment_action_required.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
