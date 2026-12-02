<x-mail::message>
# {{ __("mail-notifications.{$key}.heading") }}

{{ __("mail-notifications.{$key}.greeting", ['name' => $name]) }}

{{ __("mail-notifications.{$key}.intro", ['app' => config('app.name')]) }}

{{ __("mail-notifications.{$key}.outro") }}

<x-mail::button :url="$resetUrl">
{{ __("mail-notifications.{$key}.action") }}
</x-mail::button>

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
