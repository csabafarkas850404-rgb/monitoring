<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @include('partials.analytics')
    @include('partials.ga-events')

    <script>
        (function () {
            try {
                // Alapból MINDIG világos téma (az OS/böngésző
                // prefers-color-scheme-jétől függetlenül) - sötét módot csak a
                // user kifejezett választása (navbar téma-váltó gomb, lásd
                // app.js initThemeToggle(), localStorage 'theme') ad.
                var stored = localStorage.getItem('theme');
                var theme = stored === 'dark' ? 'dark' : 'light';
                document.documentElement.setAttribute('data-bs-theme', theme);
            } catch (e) {}
        })();
    </script>

    {{-- Márkajel: SVG favicon (modern böngészők), ICO tartalék, iOS ikon; a téma-szín a böngészősávot is a háttérhez
         igazítja. Megosztási kép (og:image): a márkajel lágy háttéren. A leírást (og:description) a valódi
         bemutatkozó szöveg után érdemes felvenni. --}}
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#f8fafc" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f172a" media="(prefers-color-scheme: dark)">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta name="twitter:card" content="summary_large_image">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Turbo Drive (lásd resources/js/app.js) alapból "prefetch on hover"-t is
         csinál: kb. 100mp hover után már lekéri a link célját, hogy a kattintás
         azonnalinak tűnjön - ez viszont pont azzal ellentétes, amit a
         heartbeat/badge-poll optimalizálással el akartunk érni (ne fusson
         felesleges kérés/middleware-lánc, amíg a user ténylegesen nem navigál),
         ezért ezt globálisan kikapcsoljuk. --}}
    <meta name="turbo-prefetch" content="false">

    {{-- Nincs Turbo-előnézet (sem vendégként, sem bejelentkezve): a
         gyorsítótárból mutatott előnézet ÉS az utána érkező friss render is
         lejátszaná az oldal belépő animációit (lásd app.scss .page-title,
         content-fade-in-down és a kártyák/lista animációi), amitől a tartalom
         a második látogatástól "duplán ugrálva" jelent meg (belépés/
         regisztráció, majd a bejelentkezett oldalak - pl. QR-meghívó, fiók,
         GYIK - is). Egy navigáció így egyetlen, egyszer animált renderrel jár. --}}
    <meta name="turbo-cache-control" content="no-preview">

    @php
        // Ha az oldal nem adott át kifejezetten $title-t, admin oldalon
        // essünk vissza az admin-nav.php-ból (App\Support\AdminNav) jövő,
        // a breadcrumb/h1-nél is használt item-labelre - így a böngésző-tab
        // automatikusan szinkronban marad a bal admin menü és a h1 szövegével,
        // anélkül hogy minden admin blade-nek külön $title-t kellene adnia.
        $pageTitle = $title ?? \App\Support\AdminNav::currentPageTitleKey();
        $pageTitle = $pageTitle && ! isset($title) ? __($pageTitle) : $pageTitle;
    @endphp
    <title>
    @if($pageTitle)
        {{ $pageTitle }} |
    @endif
    {{ config('app.name', 'Laravel') }}
    </title>

    <!-- Fonts -->
    {{-- display=swap: a szöveg a betűtípus megérkezéig a tartalék betűvel látszik (alapból a Bunny CSS-e
         nem ad font-display-t, és lassú kapcsolaton a szöveg másodpercekig láthatatlan maradna).
         preconnect: a betűfájlok a fonts.bunny.net-ről jönnek, a kapcsolat felépítése így a CSS letöltésével párhuzamos. --}}
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    <!-- Scripts -->
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    @include('partials.analytics', ['region' => 'noscript'])
    <a class="visually-hidden-focusable skip-link" href="#main-content">{{ __('common.skip_to_content') }}</a>
    <div id="app" class="d-flex flex-column min-vh-100" data-i18n-close="{{ __('common.close') }}" data-i18n-open="{{ __('common.open_link') }}">
        <nav class="navbar app-navbar" aria-label="{{ __('common.main_navigation') }}">
            <div class="container app-navbar-inner">
                <ul class="navbar-nav app-navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link app-nav-link @if(request()->routeIs('home')) active @endif" @if(request()->routeIs('home')) aria-current="page" @endif href="{{ auth()->check() ? route('home') : url('/') }}">
                            <x-brand-mark />
                            <span class="app-nav-link-text">{{ __('common.home_link') }}</span>
                        </a>
                    </li>
                    @auth
                        <li class="nav-item">
                            <a class="nav-link app-nav-link @if(request()->routeIs('discover.*')) active @endif" @if(request()->routeIs('discover.*')) aria-current="page" @endif href="{{ route('discover.index') }}">
                                <i class="bi bi-compass"></i>
                                <span class="app-nav-link-text">{{ __('discover.nav_label') }}</span>
                            </a>
                        </li>
                        {{-- id + data-turbo-permanent: Turbo Drive (lásd resources/js/app.js
                             turbo importja) alapból a teljes <body>-t (benne a navbart is)
                             lecseréli minden navigáción - ez a #chat-nav-unread-badge élő,
                             JS-vezérelt állapotát (lásd resources/js/unread-badges.js
                             initChatUnreadBadge(), csak EGYSZER, DOMContentLoaded-kor kötve be)
                             minden navigáción lenullázná. A data-turbo-permanent elemet Turbo
                             a régi (élő) DOM-csomópontként hagyja a helyén az új oldalban, ÍGY
                             viszont a szerver oldali `routeIs('chat.*') ? active` sem frissül
                             rajta többé - ezt pótolja kliens oldalon resources/js/app.js
                             syncChatNavActiveState()-je, minden turbo:load-on. --}}
                        <li class="nav-item" id="chat-nav-item" data-turbo-permanent>
                            <a class="nav-link app-nav-link @if(request()->routeIs('chat.*')) active @endif" @if(request()->routeIs('chat.*')) aria-current="page" @endif href="{{ route('chat.index') }}">
                                <span class="app-nav-icon position-relative">
                                    <i class="bi bi-chat-dots"></i>
                                    <span id="chat-nav-unread-badge" class="badge rounded-pill bg-danger position-absolute d-none app-nav-badge"></span>
                                </span>
                                <span class="app-nav-link-text">{{ __('chat.title') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link app-nav-link @if(request()->routeIs('matches.*')) active @endif" @if(request()->routeIs('matches.*')) aria-current="page" @endif href="{{ route('matches.index') }}">
                                <i class="bi bi-heart"></i>
                                <span class="app-nav-link-text">{{ __('matches.nav_label') }}</span>
                            </a>
                        </li>
                    @endauth
                </ul>

                <ul class="navbar-nav app-navbar-nav ms-auto">
                    <!-- Authentication Links -->
                    @guest
                        @if (Route::has('login'))
                            <li class="nav-item">
                                <a class="nav-link app-nav-link @if(request()->routeIs('login', 'password.request', 'password.reset', 'login.link.*', 'login.phone.*')) active @endif" @if(request()->routeIs('login', 'password.request', 'password.reset', 'login.link.*', 'login.phone.*')) aria-current="page" @endif href="{{ route('login') }}">
                                    <i class="bi bi-box-arrow-in-right"></i>
                                    <span class="app-nav-link-text">{{ __('auth.Login') }}</span>
                                </a>
                            </li>
                        @endif

                        @if (Route::has('register'))
                            <li class="nav-item">
                                <a class="nav-link app-nav-link @if(request()->routeIs('register')) active @endif" @if(request()->routeIs('register')) aria-current="page" @endif href="{{ route('register') }}">
                                    <i class="bi bi-person-plus"></i>
                                    <span class="app-nav-link-text">{{ __('auth.Register') }}</span>
                                </a>
                            </li>
                        @endif
                    @else
                        {{-- data-turbo-permanent: lásd a fenti #chat-nav-item kommentjét -
                             ugyanaz az ok (a #notifications-unread-badge és a dropdown saját,
                             csak EGYSZER bekötött JS-állapota, lásd resources/js/unread-badges.js
                             initNotificationsBadge() és app.js initNotificationsDropdown()). Ennek a
                             linknek nincs szerver oldali `routeIs()`-alapú active-osztálya,
                             tehát itt nem kell hozzá kliens oldali pótlás. --}}
                        <li class="nav-item dropdown" id="notifications-nav-item" data-turbo-permanent>
                            <a id="notificationsDropdown" class="nav-link dropdown-toggle notifications-bell-toggle app-nav-pill" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('notifications.bell_label') }}" title="{{ __('notifications.bell_label') }}" data-empty-text="{{ __('notifications.empty_recent') }}">
                                <span class="app-nav-icon position-relative">
                                    <i class="bi bi-bell"></i>
                                    <span id="notifications-unread-badge" class="badge rounded-pill bg-danger position-absolute d-none app-nav-badge" data-user-id="{{ Auth::id() }}"></span>
                                </span>
                            </a>

                            {{-- data-turbo="false": ez a menü olyan oldalakra (egyedi
                                 notification-URL-ek) navigál, amik NINCSENEK Turbo-ra
                                 átalakítva (lásd resources/js/app.js turbo importja,
                                 illetve resources/js/realtime.js docblockja a 4 "fő" oldalról) -
                                 a Turbo alapból MINDEN same-origin linket elfogna, ezt korlátozzuk
                                 vissza a jóváhagyott körre.

                                 Nincs "összes megtekintése" link a /notifications oldalra - az
                                 immár a push/helyzet-megosztás BEÁLLÍTÁSAIT mutatja, nem az
                                 értesítések listáját. Ebben a legördülőben (lásd App\Http\
                                 Controllers\NotificationController::recent()) csak a legutóbbi,
                                 OLVASATLAN értesítések látszanak - egy már elolvasott értesítés
                                 ezután sehol nem tekinthető vissza a felületen. --}}
                            <div class="dropdown-menu dropdown-menu-end notifications-dropdown-menu" aria-labelledby="notificationsDropdown" data-turbo="false">
                                <div class="d-flex justify-content-between align-items-center px-3 py-1" data-notifications-header style="display: none !important;">
                                    <h6 class="dropdown-header p-0 m-0">{{ __('notifications.bell_label') }}</h6>
                                    <button type="button" class="btn btn-link btn-sm p-0" data-notifications-mark-all>{{ __('notifications.mark_all_read') }}</button>
                                </div>
                                <div data-notifications-list>
                                    <span class="dropdown-item-text text-muted small">{{ __('notifications.empty_recent') }}</span>
                                </div>
                            </div>
                        </li>
                        <li class="nav-item dropdown">
                            <a id="navbarDropdown" class="nav-link dropdown-toggle app-nav-link app-nav-pill d-flex align-items-center @if(request()->routeIs('profile.edit', 'account.edit', 'notifications.index', 'billing.edit', 'billing.invoices', 'payment.history', 'subscription.index', 'qr.*', 'support.tickets.*', 'error-reporter.subscriptions.*')) active @endif" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                {{-- A cache-elt profil (mint az EnsureProfileIsComplete-ben): az Auth::user()->profile reláció minden oldalbetöltésen egy SQL lenne. --}}
                                <x-nav-avatar :profile="\App\Models\Profile::cachedByUserId(Auth::id())" :name="Auth::user()->name" />
                                <span class="app-nav-link-text">{{ Auth::user()->name }}</span>
                            </a>

                            {{-- data-turbo="false": lásd a fenti notifications-dropdown-menu
                                 kommentjét - ez a menü kizárólag a Turbo-körön KÍVÜLI oldalakra
                                 (profil, fiók, számlázás, előfizetés stb.) navigál. --}}
                            <div class="dropdown-menu dropdown-menu-end user-dropdown-menu" aria-labelledby="navbarDropdown" data-turbo="false">
                                <a class="dropdown-item @if(request()->routeIs('profile.edit')) active @endif" href="{{ route('profile.edit') }}">
                                    <i class="bi bi-image"></i> {{ __('profile.nav_label') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('account.edit')) active @endif" href="{{ route('account.edit') }}">
                                    <i class="bi bi-person"></i> {{ __('account.title') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('notifications.index')) active @endif" href="{{ route('notifications.index') }}">
                                    <i class="bi bi-broadcast"></i> {{ __('notifications.nav_label') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('billing.edit')) active @endif" href="{{ route('billing.edit') }}">
                                    <i class="bi bi-receipt"></i> {{ __('billing.title') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('billing.invoices')) active @endif" href="{{ route('billing.invoices') }}">
                                    <i class="bi bi-file-earmark-text"></i> {{ __('billing.my_invoices') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('payment.history')) active @endif" href="{{ route('payment.history') }}">
                                    <i class="bi bi-clock-history"></i> {{ __('payment.history_title') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('subscription.index')) active @endif" href="{{ route('subscription.index') }}">
                                    <i class="bi bi-arrow-repeat"></i> {{ __('subscription.title') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('qr.*')) active @endif" href="{{ route('qr.confirm') }}">
                                    <i class="bi bi-qr-code"></i> {{ __('common.invite_qr') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('support.tickets.*')) active @endif" href="{{ route('support.tickets.index') }}">
                                    <i class="bi bi-life-preserver"></i> {{ __('support.my_tickets_nav_label') }}
                                </a>
                                <a class="dropdown-item @if(request()->routeIs('error-reporter.subscriptions.*')) active @endif" href="{{ route('error-reporter.subscriptions.index') }}">
                                    <i class="bi bi-bug"></i> {{ trans('error-reporter.user_dashboard_title') }}
                                </a>
                                <div class="dropdown-divider"></div>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                    @csrf
                                </form>
                                <button type="submit" form="logout-form" class="dropdown-item">
                                    <i class="bi bi-box-arrow-right"></i> {{ __('auth.logout') }}
                                </button>
                            </div>
                        </li>
                    @endguest
                </ul>
            </div>
        </nav>

        {{-- A CSRF-token heartbeatet vezérli (lásd resources/js/app.js
             initCsrfHeartbeat()) - SZÁNDÉKOSAN a @auth blokkon KÍVÜL, minden
             oldalon (vendégként is), mert pont a bejelentkezés/regisztráció
             a legkritikusabb eset: ha valaki sokáig nyitva hagyja a formot,
             a session (és vele a CSRF token) lejárhat üresjáratban - eddig
             ezt csak UTÓLAG, egy redirect+újratöltéssel kezeltük (lásd
             bootstrap/app.php 419-es kezelése), ez a heartbeat pedig
             MEGELŐZI, hogy egyáltalán bekövetkezzen. --}}
        <div id="csrf-heartbeat" data-endpoint="{{ route('csrf-heartbeat') }}"></div>

        @auth
            {{-- A geolocation-heartbeatet vezérli (lásd resources/js/app.js
                 initLocationHeartbeat()) - csak bejelentkezett userre
                 renderelődik, a DOM-elem létezése jelzi a JS-nek, hogy van
                 dolga (ugyanaz a minta, mint a #notifications-unread-badge-nál).
                 SZÁNDÉKOSAN nincs itt data-enabled attribútum: a csendes
                 háttér-intervallum indítását a JS a böngészőnkénti
                 `locationSharingEnabled` localStorage-flagből dönti el
                 (lásd initLocationHeartbeat() docblockja arról, miért nem
                 szerver-oldali/DB-flag ez). --}}
            <div id="location-heartbeat" data-endpoint="{{ route('location.update') }}" data-interval-ms="{{ config('location.min_update_interval_minutes') * 60000 }}"></div>

            {{-- A sitewide presence-heartbeatet vezérli (lásd
                 resources/js/app.js initPresenceHeartbeat(), App\Services\
                 PresenceService) - ugyanaz a minta, mint a fenti
                 #location-heartbeat-nél, de nincs data-enabled/opt-in: az
                 online-státusz eddig is engedély nélkül, a /chat oldal
                 websocket-kapcsolatának puszta létezéséből adódott, ez a
                 heartbeat csak minden oldalra kiterjeszti ugyanezt. --}}
            <div id="presence-heartbeat" data-endpoint="{{ route('presence.heartbeat') }}"></div>

            {{-- A megosztott booker-node websocket-kapcsolatot vezérli (lásd
                 resources/js/realtime.js, resources/js/app.js syncRealtimeConnection()) -
                 a DOM-elem létezése + a rajta lévő token-végpont/user id adja meg, mivel
                 lehet kapcsolódni; magát a kapcsolódás/bontás döntését (az aktuális oldal
                 a főoldal/felfedezés/chat/matchek egyike-e) már a JS hozza meg, minden
                 turbo:load-on újra. --}}
            <div id="realtime-connection" data-realtime-token-url="{{ route('chat.realtime-token') }}" data-user-id="{{ Auth::id() }}"></div>

            @if(session(\App\Support\AuditContext::IMPERSONATOR_SESSION_KEY))
                <div class="alert alert-warning mb-0 rounded-0 text-center py-2 d-flex flex-wrap justify-content-center align-items-center gap-2">
                    <span>{{ __('admin.users.impersonation_banner', ['name' => Auth::user()->name]) }}</span>
                    <form action="{{ route('impersonate.stop') }}" method="POST" class="d-inline m-0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-dark">{{ __('admin.users.impersonation_stop_button') }}</button>
                    </form>
                </div>
            @endif
            @if(Auth::user()?->role !== \App\Enums\Role::Regular)
                {{-- data-turbo="false": lásd a navbar dropdown-menük kommentjét - az admin
                     menü teljes egésze a Turbo-körön (főoldal/felfedezés/chat/matchek)
                     kívül eső admin/* oldalakra navigál, saját (nem Turbo-ra átalakított)
                     JS-sel (pl. resources/js/admin-transactions.js). --}}
                <div class="offcanvas offcanvas-start" tabindex="-1" id="adminSidebar" aria-labelledby="adminSidebarLabel" style="--bs-offcanvas-width: 280px;" data-turbo="false">
                    <div class="offcanvas-header">
                        <h5 class="offcanvas-title" id="adminSidebarLabel">{{ __('admin.nav.menu_link') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('common.close') }}"></button>
                    </div>
                    <nav class="offcanvas-body p-0 d-flex flex-column" aria-label="{{ __('admin.nav.menu_link') }}">
                        @include('partials.admin-nav')
                    </nav>
                </div>

                {{-- Korábban a footerben volt egy szöveges "Adminisztráció" link -
                     most egy fix, bal szélen, függőlegesen középre igazított
                     gomb nyitja meg ugyanezt az offcanvas menüt, mindig
                     látható (nem kell legörgetni a footerig). --}}
                <button class="admin-sidebar-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="{{ __('admin.nav.menu_link') }}">
                    <i class="bi bi-list"></i>
                </button>
            @endif
        @endauth

        <main id="main-content" class="@if(request()->is('admin/*')) flex-shrink-0 @else py-4 flex-shrink-0 @endif" tabindex="-1">
            <div class="container">
                <x-flash-message />
            </div>
            <x-admin-breadcrumb />
            <x-admin-guide />
            @yield('content')
        </main>

        {{-- data-turbo="false": lásd a navbar dropdown-menük kommentjét - a footer
             linkjei (jogi dokumentumok, impresszum, GYIK, support) is a Turbo-körön
             KÍVÜLI oldalakra visznek. --}}
        <footer class="app-footer mt-auto" data-turbo="false">
            <div class="container app-footer__inner">
                <nav class="app-footer__nav" aria-label="{{ __('common.footer_navigation') }}">
                    {{-- Két csoport: jogi információk és segítség. A csoportok között vékony elválasztó, mobilon külön sorba törnek. --}}
                    <ul class="app-footer__group" aria-label="{{ __('common.footer_legal') }}">
                        <li>
                            <button id="show-cookie-consent-modal" type="button" class="btn btn-link p-0 text-decoration-none app-footer-link d-inline-flex align-items-center gap-1">
                                <i class="bi bi-cookie" aria-hidden="true"></i> {{ trans('cookie-consent.title') }}
                            </button>
                        </li>
                        <li>
                            <a href="{{ route('legal-compliance::documents') }}" class="text-decoration-none app-footer-link d-inline-flex align-items-center gap-1 @if(request()->routeIs('legal-compliance::*')) active @endif" @if(request()->routeIs('legal-compliance::*')) aria-current="page" @endif>
                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i> {{ __('legal-compliance.footer_link') }}
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('impressum.index') }}" class="text-decoration-none app-footer-link d-inline-flex align-items-center gap-1 @if(request()->routeIs('impressum.index')) active @endif" @if(request()->routeIs('impressum.index')) aria-current="page" @endif>
                                <i class="bi bi-building" aria-hidden="true"></i> {{ __('impressum.nav_label') }}
                            </a>
                        </li>
                    </ul>

                    <ul class="app-footer__group" aria-label="{{ __('common.footer_help') }}">
                        <li>
                            <a href="{{ route('faq.index') }}" class="text-decoration-none app-footer-link d-inline-flex align-items-center gap-1 @if(request()->routeIs('faq.index')) active @endif" @if(request()->routeIs('faq.index')) aria-current="page" @endif>
                                <i class="bi bi-question-circle" aria-hidden="true"></i> {{ __('faq.nav_label') }}
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('support.report.index') }}" class="text-decoration-none app-footer-link d-inline-flex align-items-center gap-1 @if(request()->routeIs('support.report.*')) active @endif" @if(request()->routeIs('support.report.*')) aria-current="page" @endif>
                                <i class="bi bi-life-preserver" aria-hidden="true"></i> {{ __('support.nav_label') }}
                            </a>
                        </li>
                    </ul>
                </nav>

                {{-- Nyelvválasztó mindenkinek (vendégként is) - bejelentkezve a
                     Fiókom oldalon is megvan, ezért ez egyedi select-id-t kap. --}}
                <div class="app-footer__lang">
                    <x-language-selector compact select-id="footer-language-selector" />
                </div>
            </div>
        </footer>
    </div>
    <x-cookie-consent-modal />
    @stack('scripts')
</body>
</html>
