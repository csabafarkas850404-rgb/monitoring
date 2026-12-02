@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.dashboard.what')" :how="__('admin.help.dashboard.how')" :when="__('admin.help.dashboard.when')" />
        <div class="row pt-4">
            <div class="col-12 mb-4">
                <h2>{{ __('admin.nav.dashboard') }}</h2>
            </div>

            @if(! empty($adminDashboardTodos))
                <div class="col-12 mb-4">
                    <div class="card">
                        <div class="card-header d-flex align-items-center gap-2">
                            <i class="bi bi-exclamation-triangle-fill text-danger"></i>
                            {{ __('admin.dashboard_todo.title') }}
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach($adminDashboardTodos as $todo)
                                <a href="{{ $todo['url'] }}" class="list-group-item list-group-item-action list-group-item-{{ $todo['severity'] }}">
                                    <div class="fw-semibold">{{ $todo['label'] }}</div>
                                    <div class="small">{{ $todo['desc'] }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if(! empty($adminDashboardChart['counts']))
                <div class="col-12 mb-4">
                    <x-admin-bar-chart :title="__('admin.dashboard_chart.title')" :chart="$adminDashboardChart" />
                </div>
            @endif

            @if(! empty($adminDashboardRevenueChart['counts']))
                <div class="col-lg-6 mb-4">
                    <x-admin-bar-chart
                        :title="__('admin.dashboard_chart.revenue_title', ['currency' => $adminDashboardCurrency])"
                        :chart="$adminDashboardRevenueChart"
                        variant="revenue"
                        :display-values="array_map(fn ($v) => number_format($v, 0, ',', ' '), $adminDashboardRevenueChart['counts'])"
                    />
                </div>
            @endif

            @if(! empty($adminDashboardReportsChart['counts']))
                <div class="col-lg-6 mb-4">
                    <x-admin-bar-chart :title="__('admin.dashboard_chart.reports_title')" :chart="$adminDashboardReportsChart" variant="reports" />
                </div>
            @endif

            @if(! empty($adminDashboardGenderBreakdown))
                <div class="col-12 mb-4">
                    <x-admin-breakdown-chart :title="__('admin.dashboard_chart.gender_title')" :rows="$adminDashboardGenderBreakdown" />
                </div>
            @endif

            {{--
                A korábbi ~20, egyenként kiírt (egy-egy admin oldalra mutató)
                csempe helyett most CSOPORTONKÉNT egy csempe - a konkrét
                oldalak csempéi a csoport-oldalra kerültek (lásd
                App\Http\Controllers\Admin\AdminGroupController,
                resources/views/admin/group/show.blade.php). Az adatforrás
                (config/admin-nav.php + App\Support\AdminNav) ugyanaz, mint
                amit resources/views/components/admin-breadcrumb.blade.php
                és a csoport-oldal is használ - lásd a config docblockját.
            --}}
            @php
                $adminNavGroups = \App\Support\AdminNav::visibleGroups(auth()->user());
                $groupTiles = collect($adminNavGroups)->map(fn ($group, $key) => [
                    'route' => 'admin.group.show',
                    'route_params' => [$key],
                    'label' => $group['label'],
                    'desc' => $group['desc'],
                    'icon' => $group['icon'],
                    'color' => $group['color'],
                ])->values()->all();
            @endphp
            <div class="col-12">
                <h6 class="admin-dashboard-group-title">{{ __('admin.dashboard.groups_title') }}</h6>
            </div>
            <x-admin-tile-grid :items="$groupTiles" />
        </div>
    </div>

@endsection
