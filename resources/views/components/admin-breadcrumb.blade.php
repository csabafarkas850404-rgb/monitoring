{{--
    Automatikus h1 + breadcrumb MINDEN admin oldalon - lásd
    resources/views/layouts/app.blade.php (@yield('content') előtt hívja),
    App\Support\AdminNav és config/admin-nav.php.

    Két eset:
    1. A jelenlegi route egy konkrét item-hez tartozik (pl. admin.refunds.*)
       -> 3 szintű breadcrumb: Vezérlőpult > Csoport > Oldal, h1 = az oldal
       neve.
    2. A jelenlegi route maga egy csoport-oldal (admin.group.show) -> 2
       szintű: Vezérlőpult > Csoport (aktív, nem link), h1 = a csoport neve.

    Minden más oldalon (pl. maga a /admin dashboard, vagy bármi nem-admin
    oldal) NEM renderel semmit - a $breadcrumb/$groupOnPage null marad.
--}}
@php
    $breadcrumb = \App\Support\AdminNav::currentBreadcrumb();
    $groupOnPage = null;

    if (! $breadcrumb && request()->routeIs('admin.group.show')) {
        $groupKey = request()->route('group');
        $group = \App\Support\AdminNav::groups()[$groupKey] ?? null;

        if ($group) {
            $groupOnPage = ['group_key' => $groupKey, 'group' => $group];
        }
    }
@endphp
@if($breadcrumb || $groupOnPage)
    <div class="container py-2">
        <nav aria-label="{{ __('common.breadcrumb_navigation') }}">
            <ol class="breadcrumb mb-3">
                <li class="breadcrumb-item">
                    {{-- A vezérlőpult (admin.dashboard) csak Superadminnak érhető el - a szűkebb jogkörű adminnak a link 403-ra vezetne. --}}
                    @if(auth()->user()?->role === \App\Enums\Role::Superadmin)
                        <a href="{{ route('admin.dashboard') }}">{{ __('admin.nav.dashboard') }}</a>
                    @else
                        {{ __('admin.nav.dashboard') }}
                    @endif
                </li>
                @if($breadcrumb)
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.group.show', $breadcrumb['group_key']) }}">{{ __($breadcrumb['group']['label']) }}</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">{{ __($breadcrumb['item']['label']) }}</li>
                @else
                    <li class="breadcrumb-item active" aria-current="page">{{ __($groupOnPage['group']['label']) }}</li>
                @endif
            </ol>
        </nav>
        <x-page-header compact :title="__($breadcrumb ? $breadcrumb['item']['label'] : $groupOnPage['group']['label'])" />
    </div>
@endif
