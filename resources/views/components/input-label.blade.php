@props(['required' => false])

<label {{ $attributes }}>{{ $slot }}@if ($required)<span class="text-danger-emphasis" aria-hidden="true"> *</span>@endif</label>
