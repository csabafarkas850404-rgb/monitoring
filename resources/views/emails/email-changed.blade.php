<x-mail::message>
# {{ __('mail-notifications.email_changed.heading') }}

{{ __('mail-notifications.email_changed.greeting', ['name' => $name]) }}

{{ __('mail-notifications.email_changed.intro', ['app' => config('app.name'), 'email' => $maskedNewEmail]) }}

{{ __('mail-notifications.email_changed.outro') }}

<x-mail::button :url="$supportUrl">
{{ __('mail-notifications.email_changed.action') }}
</x-mail::button>

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
