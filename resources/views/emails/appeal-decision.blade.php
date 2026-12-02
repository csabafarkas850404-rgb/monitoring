<x-mail::message>
@if($approved)
# {{ __('mail-notifications.appeal_decision.heading_approved') }}

{{ __('mail-notifications.appeal_decision.greeting', ['name' => $user->name]) }}

{{ $stillSuspended ? __('mail-notifications.appeal_decision.intro_approved_still_suspended') : __('mail-notifications.appeal_decision.intro_approved') }}
@else
# {{ __('mail-notifications.appeal_decision.heading_denied') }}

{{ __('mail-notifications.appeal_decision.greeting', ['name' => $user->name]) }}

{{ __('mail-notifications.appeal_decision.intro_denied') }}
@endif

@if(! $approved && $subscriptionCancelled)
{{ __('mail-notifications.appeal_decision.subscription_cancelled') }}

@endif
@if($adminResponse)
{{ __('mail-notifications.appeal_decision.admin_response_label') }}:

{{ $adminResponse }}
@endif

{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
