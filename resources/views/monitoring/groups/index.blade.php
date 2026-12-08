@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header :title="__('monitoring.groups.title')" :description="__('monitoring.groups.description')">
        <x-slot:actions>
            <a href="{{ route('reports.show', now()->subMonthNoOverflow()->format('Y-m')) }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i> {{ __('monitoring.reports.last_month') }}</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        @if ($groups->isEmpty())
            <div class="card-body"><x-empty-state icon="collection" :text="__('monitoring.groups.empty')" /></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('monitoring.groups.col_name') }}</th>
                            <th scope="col" class="text-center">{{ __('monitoring.dashboard.col_monitor') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('monitoring.dashboard.col_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group)
                            <tr>
                                <td class="fw-semibold">{{ $group->name }}</td>
                                <td class="text-center">{{ $group->monitors_count }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('monitors.index', ['group' => $group->id]) }}" class="btn btn-sm btn-outline-secondary">{{ __('monitoring.groups.show_monitors') }}</a>
                                    <a href="{{ route('reports.show', ['month' => now()->subMonthNoOverflow()->format('Y-m'), 'group' => $group->id]) }}" class="btn btn-sm btn-outline-primary">{{ __('monitoring.reports.title') }}</a>
                                    <form method="POST" action="{{ route('groups.destroy', $group) }}" class="d-inline" data-confirm="{{ __('monitoring.groups.delete_confirm') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('monitoring.detail.delete') }}"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.detail.delete') }}</span></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
