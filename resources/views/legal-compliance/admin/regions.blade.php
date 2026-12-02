@extends('layouts.app')

@section('content')
    <div class="container">
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <x-admin-help :what="__('admin.help.compliance_regions.what')" :how="__('admin.help.compliance_regions.how')" :when="__('admin.help.compliance_regions.when')" />

        <div class="card mb-4">
            <div class="card-header">{{ trans('legal-compliance.headings.add_region') }}</div>
            <div class="card-body">
                <form action="{{ route('legal-compliance.admin::regions.store') }}" method="POST" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-12">
                        <x-required-note class="mb-0" />
                    </div>
                    <div class="col-md-4">
                        <x-input-label for="region-name" class="form-label" required>{{ trans('legal-compliance.name') }}</x-input-label>
                        <input type="text" id="region-name" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <x-input-label for="region-code" class="form-label" required>{{ trans('legal-compliance.region_code_placeholder') }}</x-input-label>
                        <input type="text" id="region-code" name="code" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">{{ trans('legal-compliance.save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">{{ trans('legal-compliance.Regions') }}</div>
            @if($regions->isEmpty())
                <div class="card-body">
                    <p class="mb-0 text-muted">{{ __('common.no_data_to_display') }}</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('legal-compliance.name') }}</th>
                                <th scope="col">{{ trans('legal-compliance.code') }}</th>
                                <th scope="col">{{ trans('legal-compliance.Countries') }}</th>
                                <th scope="col">{{ trans('legal-compliance.Documents') }}</th>
                                <th scope="col"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($regions as $r)
                                <tr>
                                    <td>{{ $r->name }}</td>
                                    <td><span class="badge bg-secondary">{{ $r->code }}</span></td>
                                    <td>{{ $r->countries_count }}</td>
                                    <td>{{ $r->documents_count }}</td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                data-bs-toggle="modal" data-bs-target="#region-edit-{{ $r->id }}">
                                            {{ trans('legal-compliance.edit') }}
                                        </button>
                                        <form action="{{ route('legal-compliance.admin::regions.destroy', $r->id) }}" method="POST" class="d-inline-block"
                                              onsubmit="return confirm(@js(__('legal-compliance.confirm_delete_region')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    @if($r->countries_count > 0 || $r->documents_count > 0) disabled title="{{ trans('legal-compliance.region_delete_blocked') }}" @endif>
                                                {{ trans('legal-compliance.delete') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="mt-3">
            <a href="{{ route('legal-compliance.admin::countries.index') }}" class="btn btn-outline-secondary">
                {{ __('legal-compliance.continue_to_countries') }} <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    @foreach($regions as $r)
        <div class="modal fade" id="region-edit-{{ $r->id }}" tabindex="-1" aria-labelledby="region-edit-{{ $r->id }}-title" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('legal-compliance.admin::regions.update', $r->id) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title" id="region-edit-{{ $r->id }}-title">{{ trans('legal-compliance.edit') }} - {{ $r->name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('common.close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <x-required-note class="mb-2" />
                            <div class="mb-2">
                                <x-input-label for="region-edit-name-{{ $r->id }}" class="form-label" required>{{ trans('legal-compliance.name') }}</x-input-label>
                                <input type="text" id="region-edit-name-{{ $r->id }}" name="name" class="form-control" value="{{ $r->name }}" required>
                            </div>
                            <div class="mb-2">
                                <x-input-label for="region-edit-code-{{ $r->id }}" class="form-label" required>{{ trans('legal-compliance.code') }}</x-input-label>
                                <input type="text" id="region-edit-code-{{ $r->id }}" name="code" class="form-control" value="{{ $r->code }}" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('common.close') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('legal-compliance.save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
@endsection
