{{--
    Az aktuális admin oldal részletes leírása (üzleti leírás, programozói
    leírás, figyelmeztetések és függőségek) - összecsukható kártya a
    breadcrumb alatt, MINDEN admin oldalon, lásd resources/views/layouts/
    app.blade.php. A tartalom ugyanaz a Blade oldal, ami a /admin/docs alatt is
    megjelenik (resources/views/admin/docs/pages/admin-*.blade.php), a
    megfeleltetést a config/admin-docs.php 'routes' mintái adják
    (App\Support\AdminDocs). Ahol nincs leírás (pl. a dokumentáció maga),
    nem renderel semmit.
--}}
@php
    $guideSlug = \App\Support\AdminDocs::pageForRoute(request()->route()?->getName());
    $guideId = 'admin-guide-'.($guideSlug ?? 'none');
@endphp
@if($guideSlug)
    <div class="container mb-3">
        <div class="card admin-guide">
            <button class="btn text-start d-flex justify-content-between align-items-center admin-guide-toggle" type="button"
                    data-bs-toggle="collapse" data-bs-target="#{{ $guideId }}" aria-expanded="false" aria-controls="{{ $guideId }}">
                <span><i class="bi bi-journal-text"></i> <strong>{{ __('admin-docs.guide.title') }}</strong>
                    <span class="text-muted small">- {{ __('admin-docs.guide.subtitle') }}</span></span>
                <i class="bi bi-chevron-down"></i>
            </button>
            <div class="collapse" id="{{ $guideId }}">
                <div class="card-body border-top">
                    <article class="doc-content" lang="hu">
                        @include('admin.docs.pages.'.$guideSlug)
                    </article>
                    @if(\App\Support\AdminNav::userCanAccessGate(auth()->user(), 'superadmin'))
                        <div class="mt-3 pt-3 border-top small">
                            <a href="{{ route('admin.docs.'.$guideSlug) }}"><i class="bi bi-box-arrow-up-right"></i> {{ __('admin-docs.guide.open_in_docs') }}</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
