{{--
    Egy kategorikus megoszlás (pl. nemek aránya) az /admin dashboardon - egy
    vízszintes, szegmensekre osztott sáv + alatta jelmagyarázat (darabszám és
    százalék soronként). `rows`: list<array{label: string, count: int,
    variant: string}> - a `variant` egy .admin-dashboard-breakdown-bar__
    segment--{variant}/.admin-dashboard-breakdown-legend__dot--{variant}
    módosító class-t választ ki (lásd resources/sass/app.scss), NEM inline
    színt kap, hogy a színpaletta egy helyen (SCSS) maradjon karbantartható.
--}}
@props(['title', 'rows'])

@php
    $total = collect($rows)->sum('count');
@endphp

<div class="card h-100">
    <div class="card-header">{{ $title }}</div>
    <div class="card-body">
        @if($total === 0)
            <p class="mb-0 text-muted">{{ __('admin.dashboard_chart.no_data') }}</p>
        @else
            <div class="admin-dashboard-breakdown-bar">
                @foreach($rows as $row)
                    @continue($row['count'] <= 0)
                    @php $percent = round($row['count'] / $total * 100, 1); @endphp
                    <div class="admin-dashboard-breakdown-bar__segment admin-dashboard-breakdown-bar__segment--{{ $row['variant'] }}"
                         style="width: {{ $percent }}%" title="{{ $row['label'] }}: {{ $percent }}%"></div>
                @endforeach
            </div>
            <ul class="admin-dashboard-breakdown-legend list-unstyled mb-0 mt-3">
                @foreach($rows as $row)
                    @php $percent = round($row['count'] / $total * 100, 1); @endphp
                    <li class="d-flex align-items-center gap-2 mb-1">
                        <span class="admin-dashboard-breakdown-legend__dot admin-dashboard-breakdown-legend__dot--{{ $row['variant'] }}"></span>
                        <span class="flex-grow-1">{{ $row['label'] }}</span>
                        <span class="text-muted small">{{ $row['count'] }} ({{ $percent }}%)</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
