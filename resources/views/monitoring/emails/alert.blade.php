<x-mail::message>
# {{ $heading }}

{{ $greeting }}

{{ $intro }}

@foreach ($lines as $line)
- {{ $line }}
@endforeach

<x-mail::button :url="$url">
{{ $action }}
</x-mail::button>

@if ($outro)
{{ $outro }}

@endif
{{ __('mail-notifications.common.salutation') }},<br>
{{ config('app.name') }}
</x-mail::message>
