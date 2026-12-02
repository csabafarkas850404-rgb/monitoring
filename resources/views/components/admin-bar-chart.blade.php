{{--
    Az /admin dashboard oszlopdiagramjaihoz - eredetileg a "Új regisztrációk"
    grafikonhoz (lásd admin/dashboard.blade.php) készült beégetett
    markup lett ez a komponens, hogy a bevétel/moderáció grafikonok ne
    triplázzák meg ugyanazt a HTML-t. A `variant` prop egy
    .admin-dashboard-chart--{variant} módosító class-t ad hozzá (lásd
    resources/sass/app.scss), ami csak az oszlopok színét cseréli - a magasság
    továbbra is a napi érték és a 14 napos maximum arányából számolt inline
    style.

    displayValues: opcionális, a `chart.counts`-tól eltérő, MÁR FORMÁZOTT
    (pl. ezres tagolt pénzösszeg) kijelzett érték - ha nincs megadva, a nyers
    counts jelenik meg.
--}}
@props(['title', 'chart', 'variant' => null, 'displayValues' => null])

@php
    $counts = $chart['counts'] ?? [];
    $labels = $chart['labels'] ?? [];
    $values = $displayValues ?? $counts;
    $chartMax = ! empty($counts) ? (max($counts) ?: 1) : 1;
@endphp

<div class="card h-100">
    <div class="card-header">{{ $title }}</div>
    <div class="card-body">
        <div class="admin-dashboard-chart @if($variant) admin-dashboard-chart--{{ $variant }} @endif">
            @foreach($labels as $i => $label)
                @php $count = $counts[$i] ?? 0; @endphp
                <div class="admin-dashboard-chart__bar-wrap" title="{{ $label }}: {{ $values[$i] ?? $count }}">
                    <div class="admin-dashboard-chart__bar" style="height: {{ $count > 0 ? max(4, round($count / $chartMax * 100)) : 2 }}%"></div>
                    <div class="admin-dashboard-chart__value">{{ $values[$i] ?? $count }}</div>
                    <div class="admin-dashboard-chart__label">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>
