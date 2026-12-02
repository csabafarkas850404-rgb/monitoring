{{--
    Egy lenyitható admin-menü csoport - lásd resources/views/partials/
    admin-nav.blade.php, ami minden csoporthoz egy $items tömböt épít fel
    (role-szűrve), majd ezt az include-ot hívja meg vele. Üres $items esetén
    (a hívó usernek egyetlen jogosultsága sincs a csoporthoz) a teljes
    csoport (fejléccel együtt) nem jelenik meg - ugyanaz a viselkedés, mint
    korábban a kézzel írt feltételes fejléceknél volt.

    A fejléc alatti kis betűs összefoglaló (lásd .admin-nav-group-toggle__preview)
    UGYANEBBŐL az $items tömbből épül, amiből a lenti tényleges linkek is -
    ez garantálja, hogy sosem futhat szét a kettő. Több sorba törik (NEM
    egysoros "..."-tal levágva), hogy csukott állapotban is az összes
    menüpont neve látszódjon.

    Alapállapotban minden csoport CSUKVA van (nincs "show" osztály/
    aria-expanded="true") - lásd resources/js/app.js initAdminNavGroups(),
    ami localStorage-ban megjegyzi, ha a user kifejezetten kinyitott egy
    csoportot, és a következő oldalbetöltésen/navigáción visszaállítja azt
    az állapotot.
--}}
@if(count($items ?? []))
    <div class="dropdown-divider"></div>
    <div class="admin-nav-group admin-nav-group--{{ $key }}">
        <button type="button"
                class="dropdown-header admin-nav-group-toggle d-flex align-items-start justify-content-between gap-2 w-100 border-0 bg-transparent text-start"
                data-bs-toggle="collapse"
                data-bs-target="#adminNavGroup-{{ $key }}"
                aria-expanded="false"
                aria-controls="adminNavGroup-{{ $key }}">
            <span class="admin-nav-group-toggle__text">
                <span class="admin-nav-group-toggle__title">{{ $title }}</span>
                <span class="admin-nav-group-toggle__preview" title="{{ collect($items)->pluck('label')->implode(', ') }}">
                    {{ collect($items)->pluck('label')->implode(', ') }}
                </span>
            </span>
            <i class="bi bi-chevron-down admin-nav-group-toggle__chevron flex-shrink-0" aria-hidden="true"></i>
        </button>
        <div class="collapse" id="adminNavGroup-{{ $key }}">
            @foreach($items as $item)
                <a class="dropdown-item d-flex align-items-center gap-2 ps-4 @if(request()->routeIs($item['pattern'])) active @endif"
                   href="{{ route($item['route']) }}">
                    <i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    </div>
@endif
