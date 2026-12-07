@props(['monitor'])

{{--
    A monitor állapotjelzője (szín + szöveg + ikon, hogy ne csak a színből derüljön ki).
    A szüneteltetett monitor "paused", egyébként a tényleges állapot.
--}}
@php
    $status = $monitor->displayStatus();
    [$class, $icon] = match ($status) {
        'up' => ['text-bg-success', 'check-circle-fill'],
        'degraded' => ['text-bg-warning', 'exclamation-triangle-fill'],
        'down' => ['text-bg-danger', 'x-octagon-fill'],
        'paused' => ['text-bg-secondary', 'pause-circle-fill'],
        default => ['text-bg-light border', 'hourglass-split'],
    };
@endphp

<span {{ $attributes->class(['badge', 'd-inline-flex', 'align-items-center', 'gap-1', $class]) }}>
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    {{ __('monitoring.status.'.$status) }}
</span>
