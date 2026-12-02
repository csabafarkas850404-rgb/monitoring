<x-mail::message>
# {{ __('mail-notifications.expiration_reminder.heading') }}

{{ __('mail-notifications.expiration_reminder.intro') }}

@foreach ($items as $item)
- **{{ $item['name'] }}** ({{ \App\Enums\ExpirationCategory::from($item['category'])->label() }}): {{ $item['expires_on'] }} - {{ $item['days_left'] < 0 ? __('mail-notifications.expiration_reminder.expired') : trans_choice('mail-notifications.expiration_reminder.days_left', $item['days_left'], ['days' => $item['days_left']]) }}
@endforeach

<x-mail::button :url="route('admin.expirations.index')">
{{ __('mail-notifications.expiration_reminder.button') }}
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
