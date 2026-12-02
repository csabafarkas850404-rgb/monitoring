@extends('layouts.app')

@section('content')
    <div class="container-xxl">
        <div class="row g-4">
            <aside class="col-lg-3">
                <button class="btn btn-outline-secondary w-100 d-lg-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#docNav" aria-expanded="false" aria-controls="docNav">
                    <i class="bi bi-list"></i> {{ __('admin-docs.ui.menu') }}
                </button>

                <nav id="docNav" class="doc-nav collapse d-lg-block" aria-label="{{ __('admin-docs.ui.menu') }}">
                    @foreach ($sections as $sectionKey => $slugs)
                        <div class="doc-nav-section">
                            <div class="doc-nav-title">{{ __('admin-docs.sections.'.$sectionKey) }}</div>

                            @foreach ($slugs as $navSlug)
                                <a href="{{ route('admin.docs.'.$navSlug) }}" class="doc-nav-link{{ $navSlug === $slug ? ' active' : '' }}" @if ($navSlug === $slug) aria-current="page" @endif>
                                    <i class="bi {{ config('admin-docs.pages.'.$navSlug.'.icon') }}"></i>
                                    <span>{{ __('admin-docs.pages.'.$navSlug.'.title') }}</span>
                                </a>

                                @foreach ($children[$navSlug] ?? [] as $childSlug)
                                    <a href="{{ route('admin.docs.'.$childSlug) }}" class="doc-nav-link doc-nav-child{{ $childSlug === $slug ? ' active' : '' }}" @if ($childSlug === $slug) aria-current="page" @endif>
                                        <i class="bi {{ config('admin-docs.pages.'.$childSlug.'.icon') }}"></i>
                                        <span>{{ __('admin-docs.pages.'.$childSlug.'.title') }}</span>
                                    </a>
                                @endforeach
                            @endforeach
                        </div>
                    @endforeach
                </nav>
            </aside>

            <div class="col-lg-9">
                <p class="lead">{{ __('admin-docs.pages.'.$slug.'.summary') }}</p>

                @if (config('admin-docs.pages.'.$slug.'.admin_route'))
                    <p><a href="{{ route(config('admin-docs.pages.'.$slug.'.admin_route')) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-arrow-up-right"></i> {{ __('admin-docs.ui.open_admin_page') }}</a></p>
                @endif

                @if (! empty($children[$slug]))
                    {{-- Szülő oldal: az al-oldalak csempéi (pl. Telepítés/Frissítés: lokális, development, production). --}}
                    <div class="row">
                        <x-admin-tile-grid :items="array_map(fn (string $child): array => [
                            'route' => 'admin.docs.'.$child,
                            'label' => 'admin-docs.pages.'.$child.'.title',
                            'desc' => 'admin-docs.pages.'.$child.'.summary',
                            'icon' => config('admin-docs.pages.'.$child.'.icon'),
                            'color' => config('admin-docs.pages.'.$child.'.color'),
                        ], $children[$slug])" />
                    </div>
                @endif

                @if ($toc !== [])
                    @include('admin.docs.partials.toc', ['toc' => $toc])

                    {{--
                        "Ugrás a tetejére" gomb - csak akkor van értelme, ha
                        van tartalomjegyzék (tehát az oldal elég hosszú hozzá).
                        Fixen jobbra lent, lejjebb görgetve jelenik meg
                        (resources/js/app.js initDocScrollTop(), _admin-docs.scss
                        .doc-scroll-top) - a #main-content részeként minden
                        turbo:load-on frissen jön létre, nem kell kézzel
                        eltávolítani navigáláskor.
                    --}}
                    <button type="button" class="doc-scroll-top" aria-label="{{ __('admin-docs.ui.scroll_top') }}" title="{{ __('admin-docs.ui.scroll_top') }}">
                        <i class="bi bi-arrow-up"></i>
                    </button>
                @endif

                <article class="doc-content" lang="hu">
                    {!! $content !!}
                </article>

                <nav class="d-flex justify-content-between mt-5 pt-3 border-top" aria-label="{{ __('admin-docs.ui.pager') }}">
                    @if ($previous)
                        <a href="{{ route('admin.docs.'.$previous) }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> {{ __('admin-docs.pages.'.$previous.'.title') }}
                        </a>
                    @else
                        <span></span>
                    @endif

                    @if ($next)
                        <a href="{{ route('admin.docs.'.$next) }}" class="btn btn-outline-secondary">
                            {{ __('admin-docs.pages.'.$next.'.title') }} <i class="bi bi-arrow-right"></i>
                        </a>
                    @endif
                </nav>
            </div>
        </div>
    </div>
@endsection
