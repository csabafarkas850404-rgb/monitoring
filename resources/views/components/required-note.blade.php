{{--
    Egy űrlap tetején, az első mező előtt helyezendő el (<x-input-label
    required> mellett) - a user MIELŐTT kitölt bármit, lássa, mely mezők
    kötelezőek. Lásd resources/views/components/input-label.blade.php.
--}}
<p {{ $attributes->merge(['class' => 'text-muted small mb-3']) }}>{{ __('common.marked_fields_required') }}</p>
