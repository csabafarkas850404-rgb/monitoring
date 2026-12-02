<x-mail::message>
# {{ __('mail-notifications.support_ticket_reply.heading') }}

{{ __('mail-notifications.support_ticket_reply.greeting') }}

{{ __('mail-notifications.support_ticket_reply.intro') }}

> {{ $reply->body }}

{{ __('mail-notifications.support_ticket_reply.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
