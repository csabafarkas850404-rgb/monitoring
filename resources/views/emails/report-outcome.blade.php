<x-mail::message>
# {{ __('mail-notifications.report_outcome.heading') }}

{{ __('mail-notifications.report_outcome.greeting', ['name' => $user->name]) }}

@if($dismissed)
{{ __('mail-notifications.report_outcome.dismissed_intro') }}
@else
{{ __('mail-notifications.report_outcome.actioned_intro') }}
@endif

{{ __('mail-notifications.report_outcome.outro') }}

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
