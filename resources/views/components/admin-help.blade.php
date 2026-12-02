@props(['what', 'how', 'when'])

<div class="alert alert-info small mb-4 content-fade-in-down">
    <div class="mb-1"><i class="bi bi-info-circle"></i> <strong>{{ __('admin.help.what_label') }}:</strong> {{ $what }}</div>
    <div class="mb-1"><strong>{{ __('admin.help.how_label') }}:</strong> {{ $how }}</div>
    <div class="mb-0"><strong>{{ __('admin.help.when_label') }}:</strong> {{ $when }}</div>
</div>
