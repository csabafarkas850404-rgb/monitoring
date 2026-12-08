<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('monitoring.reports.heading', ['month' => $monthLabel]) }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #212529; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .sub { color: #6c757d; margin-bottom: 14px; }
        .cards { width: 100%; margin-bottom: 14px; border-collapse: separate; border-spacing: 6px 0; }
        .cards td { border: 1px solid #dee2e6; padding: 8px 10px; width: 25%; }
        .cards .label { color: #6c757d; font-size: 9px; }
        .cards .value { font-size: 16px; font-weight: bold; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th { background: #f1f3f5; text-align: right; padding: 5px 6px; border-bottom: 1px solid #ced4da; }
        table.rows td { text-align: right; padding: 5px 6px; border-bottom: 1px solid #e9ecef; }
        table.rows th:first-child, table.rows td:first-child { text-align: left; }
        .target { color: #6c757d; font-size: 8px; }
        .note { margin-top: 12px; color: #6c757d; font-size: 8px; }
    </style>
</head>
<body>
@php
    use App\Domain\Monitoring\Support\ReportFormat;
    $summary = $report['summary'];
@endphp
    <h1>{{ __('monitoring.reports.heading', ['month' => $monthLabel]) }}</h1>
    <div class="sub">{{ $group ? __('monitoring.reports.for_group', ['group' => $group->name]) : config('app.name') }}</div>

    <table class="cards">
        <tr>
            <td><div class="label">{{ __('monitoring.reports.uptime') }}</div><div class="value">{{ ReportFormat::percent($summary['uptime']) }}</div></td>
            <td><div class="label">{{ __('monitoring.reports.incidents') }}</div><div class="value">{{ $summary['incidents'] }}</div></td>
            <td><div class="label">{{ __('monitoring.reports.downtime') }}</div><div class="value">{{ ReportFormat::minutes($summary['downtime_minutes']) }}</div></td>
            <td><div class="label">{{ __('monitoring.reports.monitors') }}</div><div class="value">{{ $summary['monitors'] }}</div></td>
        </tr>
    </table>

    <table class="rows">
        <thead>
            <tr>
                <th>{{ __('monitoring.dashboard.col_monitor') }}</th>
                <th>{{ __('monitoring.reports.uptime') }}</th>
                <th>{{ __('monitoring.reports.avg_response') }}</th>
                <th>{{ __('monitoring.reports.incidents') }}</th>
                <th>{{ __('monitoring.reports.downtime') }}</th>
                <th>{{ __('monitoring.reports.health') }}</th>
                <th>{{ __('monitoring.reports.ssl_days') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['rows'] as $row)
                <tr>
                    <td>{{ $row['monitor']->name }}<div class="target">{{ $row['monitor']->targetLabel() }}</div></td>
                    <td>{{ ReportFormat::percent($row['uptime']) }}</td>
                    <td>{{ $row['avg_response_ms'] === null ? '–' : $row['avg_response_ms'].' ms' }}</td>
                    <td>{{ $row['incidents'] }}</td>
                    <td>{{ ReportFormat::minutes($row['downtime_minutes']) }}</td>
                    <td>{{ $row['health_score'] ?? '–' }}</td>
                    <td>{{ $row['ssl_days'] ?? '–' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="note">{{ __('monitoring.reports.note') }}</div>
</body>
</html>
