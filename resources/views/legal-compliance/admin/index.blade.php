@extends('layouts.app')

@section('content')
    <div class="container">
        <x-admin-help :what="__('admin.help.compliance_index.what')" :how="__('admin.help.compliance_index.how')" :when="__('admin.help.compliance_index.when')" />

        <div class="card">
            <div class="card-header">{{ __('admin.nav.compliance') }}</div>
            <div class="list-group list-group-flush">
                <a href="{{ route('legal-compliance.admin::regions.index') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                    <i class="bi bi-globe"></i> {{ trans('legal-compliance.Regions') }}
                </a>
                <a href="{{ route('legal-compliance.admin::countries.index') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                    <i class="bi bi-flag"></i> {{ trans('legal-compliance.Countries') }}
                </a>
                <a href="{{ route('legal-compliance.admin::documents.index') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-text"></i> {{ trans('legal-compliance.Documents') }}
                </a>
            </div>
        </div>
    </div>
@endsection
