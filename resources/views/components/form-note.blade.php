{{--
    Áttetsző hátterű, rövid megjegyzés az <x-form-section> bal oldalán:
    nem egyértelmű mezők magyarázata (tone="info") vagy megnyugtató,
    adatvédelmi üzenet (tone="safe").
--}}
@props(['title' => null, 'icon' => 'info-circle', 'tone' => 'info'])

<div {{ $attributes->merge(['class' => 'form-note form-note-'.$tone]) }}>
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <div>
        @if ($title)
            <strong>{{ $title }}</strong>
        @endif
        {{ $slot }}
    </div>
</div>
