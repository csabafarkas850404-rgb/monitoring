<x-mail::message>
# {{ __('mail-notifications.confirm_email_change.heading') }}

{{ __('mail-notifications.confirm_email_change.greeting', ['name' => $name]) }}

{{ __('mail-notifications.confirm_email_change.intro') }}

<x-mail::button :url="$url">
{{ __('mail-notifications.confirm_email_change.action') }}
</x-mail::button>

{{ __('mail-notifications.confirm_email_change.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
