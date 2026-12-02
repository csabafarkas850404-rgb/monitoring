@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            {{-- h2, nem h1 - lásd category-form.blade.php ugyanerről szóló
                 komment (a breadcrumb komponens már renderelt egy h1-et). --}}
            <h2 class="h4 mb-1">{{ $item->exists ? __('support.admin.faq.edit_item') : __('support.admin.faq.add_item') }}</h2>
            <p class="text-muted small mb-3">{{ $category->translated('title') }}</p>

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
                    <form action="{{ $item->exists ? route('admin.faq.items.update', $item->id) : route('admin.faq.items.store', $category->id) }}" method="POST">
                        @csrf
                        @if($item->exists) @method('PUT') @endif

                        <x-required-note />

                        <input type="hidden" name="faq_category_id" value="{{ $category->id }}">

                        @foreach(__('support.admin.faq.locale_labels') as $locale => $label)
                            <div class="mb-3">
                                <x-input-label for="question_{{ $locale }}" class="form-label" :required="in_array($locale, ['hu', 'en'], true)">
                                    {{ __('support.admin.faq.question_label') }} ({{ $label }})
                                </x-input-label>
                                <input type="text" name="question[{{ $locale }}]" id="question_{{ $locale }}" class="form-control"
                                       value="{{ old('question.'.$locale, $item->question[$locale] ?? '') }}" @if(in_array($locale, ['hu', 'en'], true)) required @endif>
                            </div>

                            <div class="mb-4">
                                <x-input-label class="form-label" :required="in_array($locale, ['hu', 'en'], true)">
                                    {{ __('support.admin.faq.answer_label') }} ({{ $label }})
                                </x-input-label>
                                <input type="hidden" id="answer_{{ $locale }}" name="answer[{{ $locale }}]"
                                       value="{{ old('answer.'.$locale, $item->answer[$locale] ?? '') }}">
                                <trix-editor input="answer_{{ $locale }}"></trix-editor>
                            </div>
                        @endforeach

                        <div class="mb-3">
                            <x-input-label for="sort_order" class="form-label">{{ __('support.admin.faq.sort_order_label') }}</x-input-label>
                            <input type="number" name="sort_order" id="sort_order" class="form-control" style="max-width: 150px"
                                   value="{{ old('sort_order', $item->sort_order ?? 0) }}">
                        </div>

                        <div class="mb-3 form-check">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" id="is_active" class="form-check-input" value="1"
                                   @checked(old('is_active', $item->exists ? $item->is_active : true))>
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

@push('styles')
    <style>
        /* Nincs feltöltési backend a Trix fájl-csatolás gombjához - lásd
           resources/js/legal-editor.js trix-file-accept figyelőjét is,
           ami drag&drop/beillesztés esetére is letiltja. */
        .trix-button-group--file-tools {
            display: none;
        }
    </style>
@endpush

@push('scripts')
    @vite(['resources/js/legal-editor.js'])
@endpush
