@props(['series' => []])

{{--
    Szerver-oldalon rajzolt, JS nélküli válaszidő-grafikon az elmúlt 24 órából
    (15 perces kosarak átlaga). A kimaradást tartalmazó kosarak piros jelölést
    kapnak. A $series elemei: at (Carbon), avg_ms (?int), had_failure (bool).
    A szöveges összefoglaló (átlag/min/max) a grafikon alatt, képernyőolvasónak is.
--}}
@php
    $width = 600;
    $height = 160;
    $padLeft = 8;
    $padRight = 8;
    $padTop = 10;
    $padBottom = 14;

    $values = collect($series)->pluck('avg_ms')->filter(fn ($value) => $value !== null);
    $count = count($series);
    $max = max(1, (int) $values->max());
    $stepX = $count > 1 ? ($width - $padLeft - $padRight) / ($count - 1) : 0;
    $y = fn (int $ms): float => round($padTop + (1 - $ms / $max) * ($height - $padTop - $padBottom), 1);

    $segments = [];
    $current = [];
    foreach ($series as $index => $bucket) {
        if ($bucket['avg_ms'] === null) {
            if ($current !== []) {
                $segments[] = $current;
                $current = [];
            }

            continue;
        }

        $current[] = round($padLeft + $index * $stepX, 1).','.$y($bucket['avg_ms']);
    }
    if ($current !== []) {
        $segments[] = $current;
    }
@endphp

@if ($values->isEmpty() && ! collect($series)->contains('had_failure', true))
    <x-empty-state icon="graph-up" :text="__('monitoring.detail.response_none')" />
@else
    <figure class="mb-0">
        <svg viewBox="0 0 {{ $width }} {{ $height }}" class="w-100" style="height: 160px" role="img" aria-label="{{ __('monitoring.detail.response_chart_label') }}" preserveAspectRatio="none">
            <line x1="{{ $padLeft }}" y1="{{ $height - $padBottom }}" x2="{{ $width - $padRight }}" y2="{{ $height - $padBottom }}" stroke="currentColor" stroke-opacity=".25" />
            @foreach ($segments as $segment)
                @if (count($segment) === 1)
                    <circle cx="{{ explode(',', $segment[0])[0] }}" cy="{{ explode(',', $segment[0])[1] }}" r="2.5" class="text-primary" fill="currentColor" />
                @else
                    <polyline points="{{ implode(' ', $segment) }}" fill="none" class="text-primary" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                @endif
            @endforeach
            @foreach ($series as $index => $bucket)
                @if ($bucket['had_failure'])
                    <rect x="{{ round($padLeft + $index * $stepX - 2, 1) }}" y="{{ $padTop }}" width="4" height="{{ $height - $padTop - $padBottom }}" class="text-danger" fill="currentColor" fill-opacity=".35" />
                @endif
            @endforeach
        </svg>
        <figcaption class="small text-body-secondary d-flex flex-wrap gap-3 mt-2">
            @if ($values->isNotEmpty())
                <span>{{ __('monitoring.detail.response_avg') }}: <strong>{{ (int) round($values->avg()) }} ms</strong></span>
                <span>{{ __('monitoring.detail.response_min') }}: <strong>{{ $values->min() }} ms</strong></span>
                <span>{{ __('monitoring.detail.response_max') }}: <strong>{{ $values->max() }} ms</strong></span>
            @endif
            @if (collect($series)->contains('had_failure', true))
                <span class="text-danger"><i class="bi bi-square-fill" aria-hidden="true"></i> {{ __('monitoring.detail.chart_failures') }}</span>
            @endif
        </figcaption>
    </figure>
@endif
