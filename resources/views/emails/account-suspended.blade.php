<x-mail::message>
# {{ __('mail-notifications.account_suspended.heading') }}

{{ __('mail-notifications.account_suspended.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.account_suspended.intro', ['reason' => $reason]) }}

@if($hasSubscription)
{{ __('mail-notifications.account_suspended.billing_note', ['days' => $cancelAfterDays]) }}

@endif
<x-mail::button :url="$appealUrl">
{{ __('mail-notifications.account_suspended.action') }}
</x-mail::button>

{{ __('mail-notifications.account_suspended.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
