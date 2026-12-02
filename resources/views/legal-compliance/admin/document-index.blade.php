@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="card">
            <div class="card-header">{{ __('admin.nav.compliance') }}</div>
            <div class="list-group list-group-flush">
                @foreach(config('legal-compliance.document_types') as $documentType)
                    <a href="{{ route('legal-compliance.admin::documents.index.types', ['type' => $documentType]) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-text"></i> {{ trans("legal-compliance.type_{$documentType}") }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endsection
