@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.faq.what')" :how="__('admin.help.faq.how')" :when="__('admin.help.faq.when')" />

    {{-- Nincs itt saját <h1> - a breadcrumb (resources/views/components/admin-breadcrumb.blade.php)
         már ugyanezzel a szöveggel (admin.nav.faq) renderel egyet. --}}
    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-3">
        <div class="d-flex gap-2">
            <a href="{{ route('admin.faq.categories.create') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-plus-lg"></i> {{ __('support.admin.faq.add_category') }}
            </a>
        </div>
    </div>
    <div class="card mb-3">
        <div class="card-body py-2">
            <p class="text-muted small mb-0">{{ __('support.admin.faq.intro') }}</p>
        </div>
    </div>

    @forelse($categories as $category)
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <strong>{{ $category->translated('title') }}</strong>
                    <span class="text-muted small">({{ $category->key }})</span>
                    @if(! $category->is_active)
                        <span class="badge bg-secondary">{{ __('common.status') }}: {{ __('support.admin.faq.status_off') }}</span>
                    @endif
                    @if($category->guest_reportable)
                        <span class="badge bg-info text-dark">{{ __('support.admin.faq.guest_reportable_label') }}</span>
                    @endif
                </div>
                <div class="d-flex gap-1">
                    <a href="{{ route('admin.faq.items.create', $category->id) }}" class="btn btn-sm btn-outline-primary">
                        {{ __('support.admin.faq.add_item') }}
                    </a>
                    <a href="{{ route('admin.faq.categories.edit', $category->id) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-pencil"></i>
                    </a>
                    <form action="{{ route('admin.faq.categories.destroy', $category->id) }}" method="POST" onsubmit="return confirm(@js(__('support.admin.faq.delete_confirm')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                </div>
            </div>
            <div class="card-body">
                @forelse($category->items as $item)
                    <div class="d-flex align-items-start justify-content-between gap-2 py-2 border-bottom">
                        <div>
                            <div class="fw-bold">{{ $item->translated('question') }}</div>
                            <div class="text-muted small">{!! $item->translated('answer') !!}</div>
                            @unless($item->is_active)
                                <span class="badge bg-secondary">{{ __('support.admin.faq.status_off') }}</span>
                            @endunless
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <a href="{{ route('admin.faq.items.edit', $item->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <form action="{{ route('admin.faq.items.destroy', $item->id) }}" method="POST" onsubmit="return confirm(@js(__('support.admin.faq.delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">{{ __('support.admin.faq.no_items') }}</p>
                @endforelse
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-0">{{ __('support.admin.faq.no_items') }}</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
