@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header :title="__('monitoring.reports.title')" :description="__('monitoring.reports.description')" />

    <div class="card">
        <div class="card-body">
            <x-empty-state icon="file-earmark-bar-graph" :title="__('monitoring.reports.upgrade_title')" :text="__('monitoring.reports.upgrade_text')">
                <a href="{{ route('payment.choose') }}" class="btn btn-primary">{{ __('monitoring.plan.upgrade') }}</a>
            </x-empty-state>
        </div>
    </div>
</div>
@endsection
