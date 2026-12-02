@php
    // A LightThrottle (és a standard throttle) Retry-After fejléce: a hátralévő másodpercek. Ha van, kiírjuk, mikor lehet újra próbálni.
    $retryAfter = (int) ($exception->getHeaders()['Retry-After'] ?? 0);
    $text = $retryAfter > 0
        ? __('errors.429.text_with_time', ['time' => \Carbon\CarbonInterval::seconds($retryAfter)->cascade()->locale(app()->getLocale())->forHumans(['parts' => 1, 'short' => false])])
        : __('errors.429.text');
@endphp
@include('errors.layout', ['code' => 429, 'title' => __('errors.429.title'), 'text' => $text])
