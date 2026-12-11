@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header class="page-header--spacious" :title="__('monitoring.status_page.title')" :description="__('monitoring.status_page.description')">
        <x-slot:actions>
            <span class="small text-body-secondary align-self-center">{{ __('monitoring.plan.status_page_usage', ['count' => $pages->count(), 'limit' => $plan->statusPageLimit() ?? '∞', 'plan' => $plan->label()]) }}</span>
            @if ($canCreate)
                <a href="{{ route('status-pages.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('monitoring.status_page.add_button') }}
                </a>
            @else
                <a href="{{ route('payment.choose') }}" class="btn btn-outline-primary">
                    <i class="bi bi-arrow-up-circle" aria-hidden="true"></i> {{ __('monitoring.plan.upgrade') }}
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        @if ($pages->isEmpty())
            <div class="card-body">
                <x-empty-state icon="broadcast" :title="__('monitoring.status_page.empty_title')" :text="__('monitoring.status_page.empty_text')">
                    <a href="{{ route('status-pages.create') }}" class="btn btn-primary">{{ __('monitoring.status_page.add_button') }}</a>
                </x-empty-state>
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('monitoring.status_page.col_page') }}</th>
                            <th scope="col">{{ __('monitoring.status_page.col_visibility') }}</th>
                            <th scope="col" class="d-none d-md-table-cell text-center">{{ __('monitoring.status_page.col_monitors') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('monitoring.dashboard.col_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pages as $page)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $page->title }}</div>
                                    <a href="{{ route('status-page.show', $page->slug) }}" class="small text-break" target="_blank" rel="noopener">{{ route('status-page.show', $page->slug) }}</a>
                                </td>
                                <td>
                                    @if (! $page->is_public)
                                        <span class="badge text-bg-secondary"><i class="bi bi-eye-slash" aria-hidden="true"></i> {{ __('monitoring.status_page.visibility_draft') }}</span>
                                    @elseif ($page->isPasswordProtected())
                                        <span class="badge text-bg-warning"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ __('monitoring.status_page.visibility_password') }}</span>
                                    @else
                                        <span class="badge text-bg-success"><i class="bi bi-globe2" aria-hidden="true"></i> {{ __('monitoring.status_page.visibility_public') }}</span>
                                    @endif
                                </td>
                                <td class="d-none d-md-table-cell text-center">{{ $page->monitors_count }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('status-pages.edit', $page) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('monitoring.detail.edit') }}">
                                            <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.detail.edit') }}</span>
                                        </a>
                                        <form method="POST" action="{{ route('status-pages.destroy', $page) }}" data-confirm="{{ __('monitoring.status_page.delete_confirm') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('monitoring.detail.delete') }}">
                                                <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">{{ __('monitoring.detail.delete') }}</span>
                                            </button>
                                        </form>
                                    </div>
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
