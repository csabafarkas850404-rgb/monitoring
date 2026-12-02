{{--
    Kétoszlopos űrlap-elrendezés: bal oldalt a doboz címe, alatta rövid
    leírás és opcionális <x-form-note> megjegyzések (aside slot), jobb oldalt
    maga az űrlap egy .card-on. lg alatt a két oszlop egymás alá kerül, és a
    megjegyzések egy "Tudnivalók" kapcsoló mögé csukódnak (Bootstrap
    Collapse), hogy az űrlap legyen előtérben - lg-től mindig látszanak
    (d-lg-block felülírja a .collapse display: none-ját).
--}}
@props(['title', 'description' => null, 'headingLevel' => 1])

<div {{ $attributes->merge(['class' => 'row g-4 g-lg-5 form-section']) }}>
    <div class="col-12 col-lg-5 form-section-aside">
        <h{{ $headingLevel }} class="{{ $headingLevel === 1 ? 'page-title' : 'h5' }} mb-4">{{ $title }}</h{{ $headingLevel }}>

        @if ($description)
            <p class="text-body-secondary mb-4">{{ $description }}</p>
        @endif

        @if (isset($aside) && $aside->isNotEmpty())
            @php($asideId = 'form-section-aside-'.Str::random(6))

            <button type="button" class="btn btn-link form-section-aside-toggle d-lg-none collapsed" data-bs-toggle="collapse" data-bs-target="#{{ $asideId }}" aria-expanded="false" aria-controls="{{ $asideId }}">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                {{ __('common.form_info_toggle') }}
                <i class="bi bi-chevron-down form-section-aside-chevron" aria-hidden="true"></i>
            </button>

            <div id="{{ $asideId }}" class="collapse d-lg-block">
                <div class="pt-2 pt-lg-0">
                    {{ $aside }}
                </div>
            </div>
        @endif
    </div>

    <div class="col-12 col-lg-7">
        <div class="card">
            <div class="card-body p-4 p-lg-5">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
