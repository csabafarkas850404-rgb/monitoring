{{--
    Központi admin navigáció - a layouts.app-ban lévő, admin usernek
    megjelenő hamburger ikon nyitja meg bal oldali offcanvas menüként (lásd
    ott, #adminSidebar). Minden admin jellegű funkció innen érhető el.

    A csoportok, a menüpontok és a jogosultságaik EGYETLEN forrásból jönnek:
    config/admin-nav.php (App\Support\AdminNav::visibleGroups()) - ugyanez
    adja a vezérlőpult csempéit, a csoport-oldalakat és a breadcrumbot.
    Korábban ez a menü kézzel ismételte ugyanezeket a linkeket és
    feltételeket, így egy új menüpont vagy egy jogosultság-változás könnyen
    csak az egyik helyen jelent meg.

    A .dropdown-item class-t használjuk (nem .nav-link-et), hogy a színek és
    hover-állapot pontosan úgy nézzenek ki, mint a többi navbar-dropdown
    menüpontjainál. MINDEN csoport egy lenyitható/összecsukható blokk (lásd
    partials/admin-nav-group.blade.php és resources/js/app.js
    initAdminNavGroups()), csoportonként eltérő akcentusszínnel (lásd
    resources/sass/app.scss .admin-nav-group--* szabályait).
--}}
@if(auth()->user()?->role === \App\Enums\Role::Superadmin)
    <a class="dropdown-item d-flex align-items-center gap-2 @if(request()->routeIs('admin.dashboard')) active @endif"
       href="{{ route('admin.dashboard') }}">
        <i class="bi bi-speedometer2"></i> {{ __('admin.nav.dashboard') }}
    </a>
@endif

@foreach(\App\Support\AdminNav::visibleGroups(auth()->user()) as $adminNavGroupKey => $adminNavGroup)
    @include('partials.admin-nav-group', [
        'key' => $adminNavGroupKey,
        'title' => __($adminNavGroup['label']),
        'items' => array_map(fn (array $item): array => [
            'route' => $item['route'],
            'pattern' => $item['route_pattern'],
            'icon' => $item['icon'],
            'label' => __($item['label']),
        ], $adminNavGroup['items']),
    ])
@endforeach
