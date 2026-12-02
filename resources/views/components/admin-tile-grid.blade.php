@props(['items'])

{{--
    Egy csempe-rács - ugyanaz a markup, amit korábban a
    admin/dashboard.blade.php ismételt egyenként minden egyes
    admin-oldalhoz. Most ez az EGYETLEN hely, ahol ez a markup létezik -
    a dashboard (csoport-csempék) és az admin/group/show (egy csoport
    item-csempéi) is ezt hívja, lásd config/admin-nav.php.

    Az $items minden eleme: ['route' => route név, 'label' => teljes
    fordítási kulcs, 'desc' => teljes fordítási kulcs, 'icon' => bi- class,
    'color' => 1-25 (lásd resources/sass/app.scss .admin-dash-card-N /
    .btn-admin-tile-N)].
--}}
@foreach ($items as $item)
    <div class="col-6 col-lg-3 mb-4">
        <div class="card h-100 admin-dash-card admin-dash-card-{{ $item['color'] }}">
            <i class="bi {{ $item['icon'] }} admin-dash-card-icon"></i>
            <div class="card-body d-flex flex-column justify-content-between">
                <div>
                    <h5 class="card-title text-primary">{{ __($item['label']) }}</h5>
                    <p class="card-text text-muted">{{ __($item['desc']) }}</p>
                </div>
                <a href="{{ route($item['route'], $item['route_params'] ?? []) }}" class="btn btn-admin-tile btn-admin-tile-{{ $item['color'] }} mt-3 align-self-center">
                    {{ __('admin.dashboard.open') }}
                </a>
            </div>
        </div>
    </div>
@endforeach
