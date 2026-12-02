@props(['values' => [], 'status' => 'info'])

{{--
    Szerver-oldalon rajzolt, JS nélküli mini trendvonal (pl. az
    /admin/aws-monitoring metrikáihoz) - a $values időrendben (legrégebbi
    elöl), a vonal színét a $status adja (lásd _aws-monitoring.scss).
--}}
@php
    $points = '';
    $count = count($values);

    if ($count > 1) {
        $min = min($values);
        $max = max($values);
        $range = $max - $min ?: 1;

        $points = collect($values)
            ->map(fn ($value, $index) => round($index / ($count - 1) * 100, 2).','.round(22 - (($value - $min) / $range) * 20, 2))
            ->implode(' ');
    }
@endphp

@if ($points !== '')
    <svg {{ $attributes->merge(['class' => 'sparkline sparkline-'.$status]) }} viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true">
        <polyline points="{{ $points }}" />
    </svg>
@endif
