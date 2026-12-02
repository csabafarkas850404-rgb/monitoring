@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            {{-- h2, nem h1 - a breadcrumb komponens (layouts/app.blade.php,
                 lásd resources/views/components/admin-breadcrumb.blade.php)
                 már renderelt egy h1-et ("GYIK szerkesztése", az
                 admin.faq.* route-mintához tartozó admin-nav.php label) -
                 ez itt csak egy alcím, melyik konkrét almenetről van szó. --}}
            <h2 class="h4 mb-3">{{ $category->exists ? __('support.admin.faq.edit_category') : __('support.admin.faq.add_category') }}</h2>

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <form action="{{ $category->exists ? route('admin.faq.categories.update', $category->id) : route('admin.faq.categories.store') }}" method="POST">
                        @csrf
                        @if($category->exists) @method('PUT') @endif

                        <x-required-note />

                        <div class="mb-3">
                            <x-input-label for="key" class="form-label" required>{{ __('support.admin.faq.category_key_label') }}</x-input-label>
                            <input type="text" name="key" id="key" class="form-control" value="{{ old('key', $category->key) }}" required>
                            <div class="form-text">{{ __('support.admin.faq.category_key_help') }}</div>
                        </div>

                        @foreach(__('support.admin.faq.locale_labels') as $locale => $label)
                            <div class="mb-3">
                                <x-input-label for="title_{{ $locale }}" class="form-label" :required="in_array($locale, ['hu', 'en'], true)">
                                    {{ __('support.admin.faq.title_label') }} ({{ $label }})
                                </x-input-label>
                                <input type="text" name="title[{{ $locale }}]" id="title_{{ $locale }}" class="form-control"
                                       value="{{ old('title.'.$locale, $category->title[$locale] ?? '') }}" @if(in_array($locale, ['hu', 'en'], true)) required @endif>
                            </div>
                        @endforeach

                        <div class="mb-3 form-check">
                            <input type="hidden" name="guest_reportable" value="0">
                            <input type="checkbox" name="guest_reportable" id="guest_reportable" class="form-check-input" value="1"
                                   @checked(old('guest_reportable', $category->guest_reportable))>
                            <label class="form-check-label" for="guest_reportable">{{ __('support.admin.faq.guest_reportable_label') }}</label>
                        </div>

                        <div class="mb-3">
                            <x-input-label for="sort_order" class="form-label">{{ __('support.admin.faq.sort_order_label') }}</x-input-label>
                            <input type="number" name="sort_order" id="sort_order" class="form-control" style="max-width: 150px"
                                   value="{{ old('sort_order', $category->sort_order ?? 0) }}">
                        </div>

                        <div class="mb-3 form-check">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" id="is_active" class="form-check-input" value="1"
                                   @checked(old('is_active', $category->exists ? $category->is_active : true))>
                            <label class="form-check-label" for="is_active">{{ __('support.admin.faq.is_active_label') }}</label>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                            <a href="{{ route('admin.faq.index') }}" class="btn btn-outline-secondary">{{ __('common.card_back_link') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
