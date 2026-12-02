<x-mail::message>
# {{ __('mail-notifications.payment_failed.heading') }}

{{ __('mail-notifications.payment_failed.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.payment_failed.intro', ['amount' => $amount]) }}

<x-mail::button :url="$portalUrl">
{{ __('mail-notifications.payment_failed.action') }}
</x-mail::button>

{{ __('mail-notifications.payment_failed.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
