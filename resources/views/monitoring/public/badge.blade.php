{{-- Beágyazható állapot-jelvény (SVG). Szándékosan nem a layoutot használja: önálló kép. --}}
@php
    $total = $labelWidth + $valueWidth;
    $text = $label.': '.$value;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="{{ $total }}" height="20" role="img" aria-label="{{ $text }}">
    <title>{{ $text }}</title>
    <linearGradient id="s" x2="0" y2="100%"><stop offset="0" stop-color="#bbb" stop-opacity=".1"/><stop offset="1" stop-opacity=".1"/></linearGradient>
    <clipPath id="r"><rect width="{{ $total }}" height="20" rx="3" fill="#fff"/></clipPath>
    <g clip-path="url(#r)">
        <rect width="{{ $labelWidth }}" height="20" fill="#555"/>
        <rect x="{{ $labelWidth }}" width="{{ $valueWidth }}" height="20" fill="{{ $color }}"/>
        <rect width="{{ $total }}" height="20" fill="url(#s)"/>
    </g>
    <g fill="#fff" text-anchor="middle" font-family="Verdana,Geneva,DejaVu Sans,sans-serif" font-size="11">
        <text x="{{ $labelWidth / 2 }}" y="14">{{ $label }}</text>
        <text x="{{ $labelWidth + $valueWidth / 2 }}" y="14">{{ $value }}</text>
    </g>
</svg>
