<x-mail::message>
# {{ __('mail-notifications.verify_email.heading') }}

{{ __('mail-notifications.verify_email.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.verify_email.intro') }}

<x-mail::button :url="$url">
{{ __('mail-notifications.verify_email.action') }}
</x-mail::button>

{{ __('mail-notifications.verify_email.deletion', ['days' => config('auth.verification.delete_unverified_after_days')]) }}

{{ __('mail-notifications.verify_email.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
