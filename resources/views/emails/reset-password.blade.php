<x-mail::message>
# {{ __('mail-notifications.reset_password.heading') }}

{{ __('mail-notifications.reset_password.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.reset_password.intro') }}

<x-mail::button :url="$url">
{{ __('mail-notifications.reset_password.action') }}
</x-mail::button>

{{ __('mail-notifications.reset_password.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
