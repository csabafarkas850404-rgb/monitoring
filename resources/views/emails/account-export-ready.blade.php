<x-mail::message>
# {{ __('mail-notifications.account_export_ready.heading') }}

{{ __('mail-notifications.account_export_ready.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.account_export_ready.intro', ['date' => $expiresAt]) }}

<x-mail::button :url="$downloadUrl">
{{ __('mail-notifications.account_export_ready.action') }}
</x-mail::button>

{{ __('mail-notifications.account_export_ready.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
