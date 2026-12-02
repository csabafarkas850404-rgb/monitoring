import './bootstrap';
// import {initDeviceWithRetry} from "./device-handler.js";
// Az import önmagában elindítja a Turbo Drive-ot (nincs külön init-hívás) -
// lásd resources/js/realtime.js és a lenti turbo:load-ra kötött init-ek
// docblockjait arról, miért kellett ehhez a projekthez igazítani a
// korábban DOMContentLoaded-re épülő oldal-specifikus modulokat.
import '@hotwired/turbo';
import axios from 'axios';
import { Alert, Modal, Toast } from 'bootstrap';
import initCookieConsent from "./cookie-consent.js";
import initAvatarCropper from "./avatar-cropper.js";
import { initBusySubmit } from './busy-submit.js';
import initManualLocation from "./manual-location.js";
import { initToggleButton } from './toggle-button.js';
import * as realtime from './realtime.js';
import {
    cacheUnreadCount,
    decrementUnreadBadge,
    initUnreadBadges,
    renderUnreadBadge,
    syncUnreadNotificationsBadge,
} from './unread-badges.js';

/**
 * Élő (booker-node websocketen érkező) admin/rendszer-értesítés megjelenítése
 * toast formájában - lásd resources/js/chat.js handleRealtimeMessage()
 * "notification" ága. Csak akkor fut le ténylegesen élő módon, ha a user
 * épp a /chat oldalon van (jelenleg ott van aktív websocket-kapcsolat, lásd
 * /admin/docs/chat) - máshol a "Értesítéseim" harang ikon (lásd
 * initUnreadBadges()) és a webes push a kézbesítés útja.
 */
window.showNotificationToast = function showNotificationToast(title, body, url) {
    let container = document.getElementById('notification-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'notification-toast-container';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = 1080;
        document.body.appendChild(container);
    }

    const i18n = document.getElementById('app')?.dataset ?? {};
    const closeLabel = i18n.i18nClose || 'Close';
    const openLabel = i18n.i18nOpen || 'Open';

    const toastEl = document.createElement('div');
    toastEl.className = 'toast';
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');
    toastEl.innerHTML = `
        <div class="toast-header">
            <i class="bi bi-bell-fill text-primary me-2" aria-hidden="true"></i>
            <strong class="me-auto">${escapeHtml(title)}</strong>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="${escapeHtml(closeLabel)}"></button>
        </div>
        <div class="toast-body"></div>
    `;
    const bodyEl = toastEl.querySelector('.toast-body');
    bodyEl.textContent = body;
    if (url) {
        const link = document.createElement('a');
        link.href = url;
        link.className = 'd-block small mt-2';
        link.textContent = '→';
        link.setAttribute('aria-label', `${openLabel}: ${title}`);
        bodyEl.appendChild(link);
    }

    container.appendChild(toastEl);

    const toast = new Toast(toastEl, { delay: 8000 });
    toast.show();
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());

    const badge = document.getElementById('notifications-unread-badge');
    if (badge) {
        const current = parseInt(badge.textContent, 10) || 0;
        const next = current + 1;
        renderUnreadBadge(badge, next);
        // A live push már friss adatot hozott - ezt írjuk a cache-be is,
        // különben egy rákövetkező oldalbetöltés a TTL lejártáig a régi
        // (eggyel kisebb) számot mutatná vissza a cache-ből.
        cacheUnreadCount(badge, next);
    }
};

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value;
    return div.innerHTML;
}

// A harang és a chat olvasatlan-jelvénye - lásd resources/js/unread-badges.js.
window.syncUnreadNotificationsBadge = syncUnreadNotificationsBadge;

function renderNotificationsDropdownItem(notification) {
    const item = document.createElement('button');
    item.type = 'button';
    item.className = 'dropdown-item notifications-dropdown-item' + (notification.is_read ? '' : ' notifications-dropdown-item--unread');

    const title = document.createElement('div');
    title.className = 'fw-semibold small';
    title.textContent = notification.title;

    const body = document.createElement('div');
    body.className = 'small text-muted';
    body.textContent = notification.body;

    item.appendChild(title);
    item.appendChild(body);

    item.addEventListener('click', () => {
        // A "new_match" típusú értesítéseket szándékosan NEM itt jelöljük
        // olvasottá: a link a "Matches" aloldalra visz, ami megnyitáskor
        // MINDEN akkor még olvasatlan új-match értesítést egy köteg
        // POST /matches/mark-seen hívással jelöl olvasottá (lásd
        // resources/js/matches.js) - ez adja vissza, MELYIK matchekhez
        // tartozott olvasatlan értesítés, hogy a UI "Új"-nak jelölhesse
        // őket. Ha itt előre olvasottá jelölnénk, a matches oldal már nem
        // tudná megkülönböztetni ezt a matchet a régiektől.
        if (!notification.is_read && notification.type !== 'new_match') {
            axios.post(`/notifications/${encodeURIComponent(notification.sort_key)}/read`).catch(() => {});
            decrementUnreadBadge();
        }
        if (notification.url) {
            window.location.href = notification.url;
        }
    });

    return item;
}

/**
 * A harang most már legördülő menü (nem külön oldal, lásd
 * layouts/app.blade.php) - a teljes előzményt továbbra is a /notifications
 * oldal adja ("összes megtekintése" link a menü alján), ez csak az
 * `/notifications/recent` (legfeljebb 8 elem, lásd
 * NotificationController::recent()) gyors előnézete.
 */
// Bootstrap a navbaron belüli dropdown-oknál szándékosan letiltja a Popper
// által számított inline pozicionálást (lásd a bootstrap forrásban
// Dropdown.prototype._getPopperConfig() "Disable Popper if... Dropdown is
// in Navbar" ága) - a menü helyét emiatt kizárólag a sima CSS
// (.dropdown-menu-end => right: 0, a harang <li>-jéhez képest) határozza
// meg. Mivel a harang <li>-je nincs a navbar jobbszélén (utána még ott a
// felhasználói menü is), keskeny nézetben ez a menüt a viewport bal szélén
// kívülre tolná - lásd _notifications.scss, ami ilyenkor a viewporthoz
// rögzíti fixen. A "top"-ot (a navbar tényleges, futásidőben mért
// magassága) itt állítjuk be, hogy ne kelljen kitalált pixelértéket
// hardkódolni a CSS-ben.
const NOTIFICATIONS_MOBILE_BREAKPOINT = 576;

function positionNotificationsDropdownForMobile(menu) {
    if (window.innerWidth > NOTIFICATIONS_MOBILE_BREAKPOINT) {
        menu.style.top = '';
        return;
    }

    const navbar = document.querySelector('.app-navbar');
    menu.style.top = navbar ? `${navbar.getBoundingClientRect().bottom}px` : '';
}

function initNotificationsDropdown() {
    const toggle = document.getElementById('notificationsDropdown');
    const dropdown = toggle?.closest('.dropdown');
    const list = dropdown?.querySelector('[data-notifications-list]');
    const menu = dropdown?.querySelector('.notifications-dropdown-menu');
    const header = dropdown?.querySelector('[data-notifications-header]');
    const markAllButton = dropdown?.querySelector('[data-notifications-mark-all]');

    if (!toggle || !dropdown || !list || !menu) {
        return;
    }

    let loaded = false;

    function loadRecent() {
        axios.get('/notifications/recent')
            .then(({ data }) => {
                list.innerHTML = '';
                if (header) {
                    // A header .d-flex osztálya display:flex-et állít
                    // !important-tal, ami a natív [hidden] attribútumot
                    // (display:none, important nélkül) felülírná - ezért
                    // itt is !important-tal állítjuk az inline display-t.
                    if (data.notifications.length) {
                        header.style.removeProperty('display');
                    } else {
                        header.style.setProperty('display', 'none', 'important');
                    }
                }
                if (!data.notifications.length) {
                    const empty = document.createElement('span');
                    empty.className = 'dropdown-item-text text-muted small';
                    empty.textContent = toggle.dataset.emptyText || '';
                    list.appendChild(empty);
                    return;
                }
                data.notifications.forEach((notification) => {
                    list.appendChild(renderNotificationsDropdownItem(notification));
                });
            })
            .catch(() => {
                // Csendben kihagyjuk - a dropdown enélkül is működik, csak üresen marad.
            });
    }

    dropdown.addEventListener('show.bs.dropdown', () => {
        loaded = true;
        loadRecent();
        positionNotificationsDropdownForMobile(menu);
    });

    window.addEventListener('resize', () => {
        if (dropdown.classList.contains('show')) {
            positionNotificationsDropdownForMobile(menu);
        }
    });

    markAllButton?.addEventListener('click', () => {
        axios.post('/notifications/read-all')
            .then(() => {
                window.syncUnreadNotificationsBadge(0);
                if (loaded) {
                    loadRecent();
                }
            })
            .catch(() => {});
    });
}

/**
 * A resources/views/notifications/index.blade.php "Push értesítések"
 * kártyája - dinamikus import()-tal töltjük be a push.js-t (ami a Firebase
 * SDK-t importálja), hogy ez a viszonylag nehéz függőség ne kerüljön bele a
 * minden oldalon betöltődő fő app.js bundle-be, csak arra az oldalra, ahol
 * ténylegesen szükség van rá (ugyanígy van elkülönítve a chat.js saját Vite
 * entry pointként, lásd resources/js/chat.js).
 */
const PUSH_OPT_OUT_STORAGE_KEY = 'pushOptedOut';

function isPushOptedOut() {
    try {
        return localStorage.getItem(PUSH_OPT_OUT_STORAGE_KEY) === '1';
    } catch (e) {
        return false;
    }
}

function setPushOptedOut(optedOut) {
    try {
        localStorage.setItem(PUSH_OPT_OUT_STORAGE_KEY, optedOut ? '1' : '0');
    } catch (e) {
        // Csendben kihagyjuk - lásd setLocationSharingEnabled().
    }
}

async function initPushSettings() {
    const card = document.getElementById('push-settings-card');
    if (!card) {
        return;
    }

    if (!('Notification' in window)) {
        return;
    }

    const { isPushConfigured, isSupported, enablePushNotifications, disablePushNotifications } = await import('./push.js');

    const notConfiguredBox = document.getElementById('push-settings-not-configured');
    const deniedBox = document.getElementById('push-settings-denied');
    const unsupportedBox = document.getElementById('push-settings-unsupported');
    const errorBox = document.getElementById('push-settings-error');
    const button = document.getElementById('push-toggle-button');

    if (!isPushConfigured()) {
        notConfiguredBox.classList.remove('d-none');
    }

    if (Notification.permission === 'denied') {
        deniedBox.classList.remove('d-none');
    }

    // Service Worker (és ezzel az FCM push) hiánya oldalbetöltéskor
    // kideríthető - jellemzően "secure context" hiánya miatt (pl.
    // http://base-saas.test:70, lásd resources/js/push.js docblockja) - ezt
    // eleve jelezzük, ahelyett hogy a user hiába próbálná a gombot.
    let supported = true;
    if (isPushConfigured()) {
        supported = await isSupported();
        if (!supported) {
            unsupportedBox.classList.remove('d-none');
        }
    }

    // A kapcsolót tartalmazó .form-check burok jelenik meg/tűnik el, nem
    // maga a checkbox.
    const switchWrapper = button.closest('.form-check') ?? button;

    if (supported && Notification.permission !== 'denied') {
        switchWrapper.classList.remove('d-none');
    }
    card.classList.remove('d-none');

    // Egyetlen, a user számára érthető állapot: a push akkor "be van
    // kapcsolva", ha a böngésző engedélye megvan ÉS nem kapcsolta ki nálunk
    // (a böngészőengedélyt programból nem lehet visszavonni, ezért a
    // kikapcsolást külön jelöljük - lásd isPushOptedOut()).
    const toggle = initToggleButton({
        button,
        enabled: Notification.permission === 'granted' && !isPushOptedOut(),
        errorBox,
        onToggle: async (subscribed) => {
            const result = subscribed ? await disablePushNotifications() : await enablePushNotifications();

            if (result === 'subscribed' || result === 'unsubscribed') {
                setPushOptedOut(result === 'unsubscribed');
                return !subscribed;
            }
            if (result === 'denied') {
                deniedBox.classList.remove('d-none');
                switchWrapper.classList.add('d-none');
                return;
            }
            if (result === 'unsupported') {
                unsupportedBox.classList.remove('d-none');
                switchWrapper.classList.add('d-none');
                return;
            }

            throw new Error(`Ismeretlen push eredmény: ${result}`);
        },
    });

    // A böngésző engedélyének élő követése (ugyanúgy, mint a helyzet-
    // megosztásnál, lásd initLocationSharingSettings()): ha a user a lap
    // nyitva tartása közben a címsor melletti lakat ikonnál letiltja vagy
    // újra engedélyezi az értesítéseket, a kapcsoló és a figyelmeztetés
    // azonnal követi. Ahol a Permissions API nem küld változás-eseményt az
    // értesítésekre, a lapra visszatéréskor (visibilitychange) olvassuk újra.
    let lastPermission = Notification.permission;
    const syncWithBrowserPermission = () => {
        const permission = Notification.permission;
        if (permission === lastPermission) {
            return;
        }
        lastPermission = permission;

        const denied = permission === 'denied';
        deniedBox.classList.toggle('d-none', !denied);
        switchWrapper.classList.toggle('d-none', denied || !supported);
        toggle.setEnabled(permission === 'granted' && !isPushOptedOut());
    };

    if (navigator.permissions && navigator.permissions.query) {
        navigator.permissions.query({ name: 'notifications' }).then((status) => {
            status.onchange = syncWithBrowserPermission;
        }).catch(() => {
            // Nincs Permissions API támogatás az értesítésekre - a lenti
            // visibilitychange marad az egyetlen szinkronizálás.
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            syncWithBrowserPermission();
        }
    });
}

const ALERT_AUTO_DISMISS_DELAY_MS = 15000;

/**
 * Minden .alert-dismissible (lásd components/flash-message.blade.php) 15
 * másodperc után magától eltűnik, ugyanazzal a fade-out animációval, mint a
 * kézi bezárás (a Bootstrap Alert.close() a `fade` osztály miatt animálva
 * távolítja el az elemet, majd `closed.bs.alert` esemény után). Az
 * `isConnected` ellenőrzés arra az esetre véd, ha a user időközben már
 * kézzel bezárta - ekkor az elem addigra kikerült a DOM-ból.
 */
function initAutoDismissAlerts() {
    document.querySelectorAll('.alert-dismissible').forEach((el) => {
        setTimeout(() => {
            if (el.isConnected) {
                Alert.getOrCreateInstance(el).close();
            }
        }, ALERT_AUTO_DISMISS_DELAY_MS);
    });
}

/**
 * A `data-auto-open-modal` attribútumú modált megnyitja betöltéskor - pl.
 * szerver oldali validációs hiba után (lásd account/edit.blade.php fiók-
 * törlés modál), hogy a hibaüzenet ne a zárt ablakban maradjon láthatatlan.
 */
function initAutoOpenModals() {
    document.querySelectorAll('[data-auto-open-modal]').forEach((element) => {
        Modal.getOrCreateInstance(element).show();
    });
}

/**
 * Jelszó mező látás/elrejtés ikon-gombja (lásd
 * components/password-input.blade.php) - kattintásra az adott mezőn belül
 * (.password-input-wrapper) type="password"/"text"-re vált, az ikont és az
 * akadálymentes aria-pressed/aria-label attribútumokat is szinkronizálva
 * vele. A gomb és a hozzá tartozó input közötti kapcsolatot a közös
 * .password-input-wrapper szülő adja, NEM a mező id-je (egy oldalon a
 * password-input komponens id-je nem feltétlenül egyedi kontextusonként,
 * lásd account/edit.blade.php két jelszó-kártyáját), így ez akárhány
 * jelszómezőnél, egymástól függetlenül működik.
 */
function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = button.closest('.password-input-wrapper')?.querySelector('input');
        const icon = button.querySelector('i');
        if (!input || !icon) return;

        button.addEventListener('click', () => {
            const willShow = input.type === 'password';
            input.type = willShow ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !willShow);
            icon.classList.toggle('bi-eye-slash', willShow);
            button.setAttribute('aria-pressed', willShow ? 'true' : 'false');
            button.setAttribute('aria-label', willShow ? button.dataset.hideLabel : button.dataset.showLabel);
        });
    });
}

/**
 * Sötét/világos mód váltógomb (lásd layouts/app.blade.php #theme-toggle) -
 * a fejlécben lévő inline szkript (lásd ott) oldalbetöltéskor már beállítja
 * a kezdő témát (mentett user-választás, ennek hiányában mindig világos),
 * itt csak a gomb ikonját szinkronizáljuk ehhez, és kezeljük a kattintást.
 */
function initThemeToggle() {
    const button = document.getElementById('theme-toggle');
    if (!button) return;

    const iconDark = button.querySelector('[data-theme-icon="dark"]');
    const iconLight = button.querySelector('[data-theme-icon="light"]');

    function applyTheme(theme) {
        document.documentElement.setAttribute('data-bs-theme', theme);
        iconDark.classList.toggle('d-none', theme === 'dark');
        iconLight.classList.toggle('d-none', theme !== 'dark');
    }

    applyTheme(document.documentElement.getAttribute('data-bs-theme') || 'light');

    button.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem('theme', next);
        } catch (e) {}
        applyTheme(next);
    });
}

/**
 * Sitewide "élet jel" a booker-node presence-rendszerének (lásd
 * App\Services\PresenceService, config/presence.php) - a #location-heartbeat
 * mintáját követi (könnyű setInterval, nem websocket), de ELLENTÉTBEN azzal
 * nincs opt-in kapcsoló/engedélykérés: az online-státusz eddig is engedély
 * nélkül, a /chat oldal websocket-kapcsolatának puszta létezéséből adódott -
 * ez a heartbeat csak minden oldalra kiterjeszti ugyanezt a (már eddig is
 * opt-out nélküli) viselkedést.
 *
 * A PRESENCE_HEARTBEAT_INTERVAL_MS-nek a booker-node PRESENCE_TTL_SECONDS
 * (config/presence.php, alapból 180mp) alatt kell maradnia, különben a
 * Laravel tagunk a Redis sorted setben lejárna két heartbeat között, és a
 * user hamisan offline-nak látszana, majd újra online-nak - lásd
 * PresenceService docblockja. A jelenlegi 90mp/180mp arány (fele a TTL-nek)
 * ugyanaz a biztonsági ráhagyás, mint korábban a 30mp/60mp-nél - a 3 perces
 * online-ablak harmadannyi heartbeat-kérést jelent, cserébe egy távozó user
 * legfeljebb 3 percig még online-nak látszik.
 *
 * Amíg a booker-node websocket-kapcsolat él (lásd resources/js/realtime.js) -
 * akár a /chat oldalon, akár a vele megosztott másik három fő oldalon
 * (főoldal/felfedezés/matchek) -, a booker-node saját, sokkal olcsóbb (nem
 * HTTP-kérésen alapuló, a szerver oldalon batch-elt) refresh-mechanizmusa MÁR
 * biztosítja ugyanezt a user-online jelzést (lásd booker-node/docs/PRESENCE.md),
 * tehát ez a heartbeat ilyenkor felesleges (redundáns) lenne - a realtime.js
 * ezért a window.setPresenceHeartbeatActive(false/true)-t hívja a websocket
 * saját connect/disconnect eseményein, hogy sose fusson a kettő egyszerre
 * ugyanarra a funkcióra.
 */
const PRESENCE_HEARTBEAT_INTERVAL_MS = 90000;

function initPresenceHeartbeat() {
    const root = document.getElementById('presence-heartbeat');
    if (!root) {
        return;
    }

    const endpoint = root.dataset.endpoint;
    let active = true;

    function sendHeartbeat() {
        if (!active) {
            return;
        }
        axios.post(endpoint).catch(() => {
            // Csendben kihagyjuk - a következő intervallumban úgyis újrapróbálkozik.
        });
    }

    window.setPresenceHeartbeatActive = function setPresenceHeartbeatActive(nextActive) {
        const wasActive = active;
        active = nextActive;
        if (active && !wasActive) {
            // Azonnal küldünk egyet, ne kelljen a legfeljebb
            // PRESENCE_HEARTBEAT_INTERVAL_MS-nyi következő tickre várni -
            // pl. amikor a chat.js websocketje megszakad, a saját
            // (booker-node oldali) presence-tagunk a legrosszabb esetben
            // PRESENCE_TTL_SECONDS múlva járna le, ezt a rést zárja be.
            sendHeartbeat();
        }
    };

    sendHeartbeat();
    setInterval(sendHeartbeat, PRESENCE_HEARTBEAT_INTERVAL_MS);
}

// A háttér-heartbeat setInterval()-jének azonosítója - modul-szintű, hogy az
// account-oldali kapcsoló (lásd initLocationSharingSettings() lent)
// window.setLocationHeartbeatEnabled()-en keresztül élőben, oldalújratöltés
// nélkül tudja el-/indítani, ugyanabban a modulban, ahol silentSendPosition()
// is definiálva van.
let locationHeartbeatIntervalId = null;

/**
 * A user utolsó ismert koordinátájának beküldése (lásd
 * App\Http\Controllers\LocationController, layouts/app.blade.php
 * #location-heartbeat). A `#location-heartbeat` elem csak bejelentkezett
 * userre renderelődik - annak hiánya vendégnél/nem támogatott oldalon
 * egyszerű no-op.
 *
 * A tényleges DB-írás gyakoriságát (min. 5 perc, és csak >=1km
 * elmozdulásnál) a szerver oldal (App\Services\UserLocationService)
 * dönti el - itt szándékosan nincs kliens oldali duplikált throttle-logika,
 * csak annyi, hogy a `data-interval-ms`-nél sűrűbben ne hívjuk feleslegesen
 * a böngésző Geolocation API-ját.
 *
 * SZÁNDÉKOSAN nem hív automatikusan `getCurrentPosition()`-t, amíg a user
 * MÉG NEM adott engedélyt - a natív böngésző-engedélykérő ablak minden
 * oldalbetöltéskor felugorva zavaró lenne. A csendes háttér-frissítés ezért
 * KÉT feltételtől függ: a `locationSharingEnabled` localStorage-flag (lásd
 * isLocationSharingEnabled()/setLocationSharingEnabled() lent) legyen "1",
 * ÉS a böngésző natív Geolocation-engedélye is már "granted" legyen (a
 * Permissions API-val ellenőrizve) - így a kapcsoló bekapcsolása önmagában
 * sosem dobja fel a natív engedélykérő ablakot egy sima oldalbetöltésen,
 * csak a kapcsolóra adott VALÓDI kattintás (lásd initLocationSharingSettings()
 * lent). A /discover oldal üres állapotában megjelenő "oszd meg a
 * helyzeted" gomb (resources/js/discover.js) ugyanígy egy valódi
 * kattintásra válaszul kérheti el kifejezetten.
 *
 * SZÁNDÉKOSAN nem szerveroldali (DB/session) flag, hanem böngészőnkénti
 * localStorage: a böngésző Geolocation-engedélye is eleve böngészőnkénti,
 * tehát a "küldjön-e EZ a böngésző heartbeat-et" döntés természeténél fogva
 * eszközönkénti - nincs értelme ezért a szerverre kérdezni MINDEN egyes
 * oldalbetöltésen (ami egy külön, "locations" Postgres-kapcsolatot igényelt
 * volna). A user Discover-láthatósága (van-e tárolt pozíciója) ettől
 * FÜGGETLENÜL, a szerveren dől el - lásd App\Services\UserLocationService::
 * clearLocation() és App\Http\Controllers\AccountController::
 * updateLocationSharing() docblockja.
 */
const LOCATION_SHARING_STORAGE_KEY = 'locationSharingEnabled';

function isLocationSharingEnabled() {
    try {
        return localStorage.getItem(LOCATION_SHARING_STORAGE_KEY) === '1';
    } catch (e) {
        // localStorage elérhetetlen (pl. blokkolt site-adatok) - biztonságos
        // alapállapot: nem indítjuk el automatikusan a háttér-frissítést.
        return false;
    }
}

function setLocationSharingEnabled(enabled) {
    try {
        localStorage.setItem(LOCATION_SHARING_STORAGE_KEY, enabled ? '1' : '0');
    } catch (e) {
        // Csendben kihagyjuk - a kapcsoló az adott oldalbetöltésen belül
        // (memóriában) akkor is helyesen működik, csak nem marad meg a
        // következő oldalbetöltésre.
    }
}

function initLocationHeartbeat() {
    const root = document.getElementById('location-heartbeat');
    if (!root || !('geolocation' in navigator)) {
        return;
    }

    const endpoint = root.dataset.endpoint;
    const intervalMs = parseInt(root.dataset.intervalMs, 10) || (5 * 60 * 1000);

    function postPosition(position, explicit = false) {
        return axios.post(endpoint, {
            latitude: position.coords.latitude,
            longitude: position.coords.longitude,
            // Kattintásra induló küldésnél a szerver nem hisz a cache-ben
            // tartott "már rögzítettem" állapotnak (lásd
            // UserLocationService::recordLocation()).
            ...(explicit ? { explicit: true } : {}),
        });
    }

    // Rejtett (háttérben lévő) lapon nincs értelme GPS-t kérdezni (mobilon akku, és a hívás 5 percenként
    // újra és újra lefutna): a pozíció friss marad (lásd config/location.php freshness_touch_hours /
    // discover_max_location_age_days), és a lapra visszatéréskor azonnal pótoljuk, ha esedékes.
    let lastSilentSendAt = 0;

    function silentSendPosition() {
        if (document.visibilityState === 'hidden') {
            return;
        }

        lastSilentSendAt = Date.now();
        navigator.geolocation.getCurrentPosition(
            (position) => {
                postPosition(position).catch(() => {
                    // Csendben kihagyjuk - a heartbeat a következő
                    // intervallumban úgyis újrapróbálkozik.
                });
            },
            () => {
                // Nincs engedély / nem elérhető a pozíció - csendben
                // kihagyjuk, nem tolakodunk újra prompttal ennél a hívásnál.
            },
            { maximumAge: intervalMs, timeout: 10000 },
        );
    }

    // Explicit, user-kattintásra induló kérés (account-oldali kapcsoló
    // bekapcsolása / discover üres állapot gombja) - erre MINDIG
    // lefuttatjuk a natív engedélykérést (ha még nem döntött a user), mert
    // ez már egy valódi felhasználói szándékra válaszol, nem automatikus
    // háttérfolyamat.
    //
    // A hibát az eredeti objektumával utasítja el (GeolocationPositionError,
    // illetve a szerver-hívás hibája), hogy a hívó meg tudja különböztetni
    // a letiltott engedélyt, a nem elérhető pozíciót (pl. Linuxon nincs
    // helymeghatározási szolgáltatás), az időtúllépést és a sikertelen mentést.
    // A 30 mp-es időkorlát szándékos: asztali gépen a hálózati
    // helymeghatározás gyakran 10 mp-nél tovább tart.
    window.shareLocationNow = function shareLocationNow() {
        return new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    postPosition(position, true).then(() => resolve()).catch((error) => reject(error));
                },
                (error) => reject(error),
                { timeout: 30000, maximumAge: 60000 },
            );
        });
    };

    // Az Értesítések oldali kapcsoló hívja élőben (be- és kikapcsoláskor is,
    // oldalújratöltés nélkül), de az oldalbetöltéskori induló állapotot is
    // ez a függvény állítja be lent - egyetlen helyen dől el, hogyan
    // indul/áll le az intervallum.
    window.setLocationHeartbeatEnabled = function setLocationHeartbeatEnabled(enabled) {
        if (locationHeartbeatIntervalId !== null) {
            clearInterval(locationHeartbeatIntervalId);
            locationHeartbeatIntervalId = null;
        }

        if (!enabled) {
            return;
        }

        silentSendPosition();
        locationHeartbeatIntervalId = setInterval(silentSendPosition, intervalMs);
    };

    document.addEventListener('visibilitychange', () => {
        if (locationHeartbeatIntervalId !== null && document.visibilityState === 'visible' && Date.now() - lastSilentSendAt >= intervalMs) {
            silentSendPosition();
        }
    });

    if (!isLocationSharingEnabled() || !navigator.permissions || !navigator.permissions.query) {
        // Vagy a kapcsoló ki van kapcsolva, vagy nincs Permissions API (pl.
        // régebbi Safari) - utóbbinál biztonságos alapállapot: nem kérünk
        // automatikusan engedélyt oldalbetöltéskor, a heartbeat csak a
        // kapcsolóra adott explicit kattintással indulhat el.
        return;
    }

    navigator.permissions.query({ name: 'geolocation' }).then((status) => {
        if (status.state === 'granted') {
            window.setLocationHeartbeatEnabled(true);
        }
    }).catch(() => {
        // Permissions API hiba - itt is a biztonságos, nem-tolakodó
        // alapállapot marad.
    });
}

/**
 * Az Értesítések oldal "Helyzet megosztása" kártyájának kapcsolója
 * (resources/views/notifications/index.blade.php) - ugyanazt a mintát követi,
 * mint initPushSettings() lent (a push-kapcsoló is a böngésző saját
 * Notification.permission állapotát tükrözi, nem egy szerver-oldali flaget):
 * a gomb a `locationSharingEnabled` localStorage-flaget (lásd
 * isLocationSharingEnabled()/setLocationSharingEnabled() fent) tükrözi, NEM
 * egy szerver-oldali állapotot - lásd initLocationHeartbeat() docblockja
 * arról, miért böngészőnkénti ez a döntés.
 *
 * Bekapcsoláskor egy explicit window.shareLocationNow() hívással azonnal be
 * is küldjük az aktuális pozíciót (ez adja a natív böngésző-engedélykérést
 * is, ha még nem döntött a user, ÉS ez hozza létre a szerveren a tárolt
 * sort, amitől a user a Discoverben látható lesz) - csak SIKERES pozíció-
 * küldés után írjuk be a localStorage-flaget "1"-re, így nem kerülhet a
 * kapcsoló "bekapcsolva" állapotba anélkül, hogy legalább egyszer tényleg
 * sikerült volna helyzetet küldeni. Kikapcsoláskor a szervernek is jelezzük
 * (App\Http\Controllers\AccountController::updateLocationSharing()) - ez
 * törli a tárolt pozíciót, tehát a user rögtön kiesik a Discover találatok
 * közül, nem csak ez a böngésző hagyja abba a küldést.
 *
 * A localStorage-flag és a böngésző TÉNYLEGES Geolocation-engedélye
 * ETTŐL FÜGGETLENÜL is szétcsúszhat később - pl. a user a böngésző
 * webhely-beállításaiban utólag, ITT a kapcsoló érintése nélkül visszavonja
 * az engedélyt (vagy az OS-szintű helyszolgáltatást tiltja le). Ilyenkor a
 * localStorage-flag "1" marad, a gomb "kikapcsolás"-t mutatna, de a háttér-
 * frissítés valójában nem működik (initLocationHeartbeat() csendben nem
 * indítja el, lásd ott) - ez a userek számára megtévesztő lenne látható
 * jelzés nélkül. Ezért itt a Permissions API-val (ahol elérhető) ELLENŐRIZZÜK
 * ezt az eltérést induláskor, ÉS a `status.onchange`-dzsel élőben is
 * követjük, amíg az oldal nyitva van - NEM töröljük automatikusan a
 * localStorage-flaget (a user szándéka lehet, hogy csak újra kell
 * engedélyeznie a böngészőben, nem hogy tartósan kikapcsolja nálunk is),
 * csak látható figyelmeztetést adunk.
 */
/**
 * A helyzet-megosztás kapcsolójának hibaüzenete a hiba oka szerint: a
 * GeolocationPositionError kódja (1 letiltott engedély, 2 nem elérhető
 * pozíció, 3 időtúllépés) vagy a szerver-hívás hibája. Az üzenetek a hibadoboz
 * data-attribútumaiból jönnek (resources/views/notifications/index.blade.php).
 */
function showLocationSharingError(errorBox, error) {
    if (!errorBox) {
        return;
    }

    const isPositionError = typeof error?.code === 'number' && typeof error?.PERMISSION_DENIED === 'number';
    let key = 'default';
    if (isPositionError && error.code === error.POSITION_UNAVAILABLE) {
        key = 'unavailable';
    } else if (isPositionError && error.code === error.TIMEOUT) {
        key = 'timeout';
    } else if (!isPositionError) {
        key = 'notSaved';
    }

    errorBox.dataset.defaultMessage ??= errorBox.textContent.trim();
    errorBox.textContent = errorBox.dataset[`message${key[0].toUpperCase()}${key.slice(1)}`] || errorBox.dataset.defaultMessage;
}

function initLocationSharingSettings() {
    const button = document.getElementById('location-sharing-toggle-button');
    if (!button) {
        return;
    }

    const unsupportedBox = document.getElementById('location-sharing-unsupported');
    const blockedBox = document.getElementById('location-sharing-blocked');
    const errorBox = document.getElementById('location-sharing-error');

    if (!('geolocation' in navigator)) {
        unsupportedBox?.classList.remove('d-none');
        return;
    }

    const switchWrapper = button.closest('.form-check') ?? button;
    switchWrapper.classList.remove('d-none');

    // A kapcsoló a TÉNYLEGES működést mutatja: a mentett beállítás ÉS a
    // böngésző engedélye együtt (lásd lent a Permissions API ellenőrzést) -
    // a user így egyetlen állapotot lát, nem külön "bekapcsolva, de
    // letiltva" helyzetet.
    const toggle = initToggleButton({
        button,
        enabled: isLocationSharingEnabled(),
        errorBox,
        onToggle: async (enabled) => {
            // Bekapcsoláskor a jelenlegi pozíciót is azonnal beküldjük (ez
            // adja a natív böngésző-engedélykérést is, ha még nem döntött a
            // user) - ha ez elhasal, a hiba itt feldobódik, a localStorage-
            // flaget meg sem próbáljuk módosítani.
            try {
                if (!enabled && typeof window.shareLocationNow === 'function') {
                    await window.shareLocationNow();
                }

                await axios.patch(button.dataset.updateUrl, { enabled: !enabled });
            } catch (error) {
                // A toggle-button.js csak a hibadobozt mutatja - itt a valódi
                // okot is naplózzuk, és a pontosabb üzenetet választjuk.
                console.error('Helyzet-megosztás váltása sikertelen:', error);
                showLocationSharingError(errorBox, error);
                throw error;
            }

            setLocationSharingEnabled(!enabled);

            // Sikeres váltás után a lenti eltérés-figyelmeztetés már nem
            // aktuális: bekapcsoláskor a shareLocationNow() csak akkor
            // futott le sikeresen, ha épp VOLT engedély; kikapcsoláskor
            // pedig irreleváns.
            blockedBox?.classList.add('d-none');
            if (typeof window.setLocationHeartbeatEnabled === 'function') {
                window.setLocationHeartbeatEnabled(!enabled);
            }

            return !enabled;
        },
    });

    // Letiltott böngészőengedélynél a kapcsoló nem bekapcsolható (a böngésző
    // nem kérdezne újra), csak a feloldás módját mutatjuk; "prompt"
    // állapotban a mentett beállítás önmagában még nem jelent működést.
    function checkPermissionMismatch(status) {
        const denied = status.state === 'denied';

        blockedBox?.classList.toggle('d-none', !denied);
        button.disabled = denied;

        toggle.setEnabled(isLocationSharingEnabled() && status.state === 'granted');
    }

    if (navigator.permissions && navigator.permissions.query) {
        navigator.permissions.query({ name: 'geolocation' }).then((status) => {
            checkPermissionMismatch(status);
            // Élőben is kövessük, ha a user a lap nyitva tartása közben
            // változtat a böngésző engedélyén (pl. a címsor melletti
            // webhely-infón keresztül) - a heartbeatet is leállítjuk, ha
            // időközben elvész az engedély, hogy ne próbálkozzon feleslegesen.
            status.onchange = () => {
                checkPermissionMismatch(status);
                if (isLocationSharingEnabled() && typeof window.setLocationHeartbeatEnabled === 'function') {
                    window.setLocationHeartbeatEnabled(status.state === 'granted');
                }
            };
        }).catch(() => {
            // Permissions API hiba - nem tudjuk ellenőrizni az eltérést,
            // a figyelmeztetés egyszerűen nem jelenik meg.
        });
    }
}

/**
 * Cloudflare Turnstile - "submit-kori" (execute) mód (lásd
 * components/turnstile.blade.php): a widget NEM fut le automatikusan
 * oldalbetöltéskor, csak akkor, amikor a user ténylegesen elküldi a formot.
 * Oka: a Turnstile token kb. 5 percig érvényes és egyszer használatos - ha a
 * challenge már betöltéskor lefutna, egy hosszan nyitva hagyott/kitöltött
 * formnál (pl. regisztráció) a token addigra lejárna, és a submit
 * "cf-turnstile-response" hibával elhasalna, holott a user semmit nem
 * rontott el - ugyanaz a probléma, mint a CSRF tokennél (lásd
 * bootstrap/app.php 419-es kezelése).
 *
 * A script ?render=explicit módban töltődik be, ezért itt KÉZZEL kell
 * turnstile.render()-t hívni minden .cf-turnstile konténerre (a sitekey/
 * language a div data-attribútumaiból jön) - az explicit mód az egyetlen
 * megbízható módja az "execution: execute" (nincs automatikus lefutás) +
 * "appearance: execute" (a widget rejtve marad, amíg execute() nem hívja)
 * kombinációnak.
 *
 * A form natív 'submit' eseménye csak a böngésző saját (required/stb.)
 * validációja UTÁN fut le - ezt elkapjuk, megelőzzük az alapértelmezett
 * submitot, lefuttatjuk a challenge-et, majd a sikeres callback-ben
 * form.submit()-tel küldjük el ténylegesen. A form.submit() (szemben pl. a
 * requestSubmit()-tel) programozott hívásra NEM dobja el újra a 'submit'
 * eseményt, tehát nincs végtelen ciklus.
 *
 * A `turnstile` globális objektum a saját (async defer) api.js szkriptjéből
 * jön, aminek betöltési sorrendje ehhez a modulhoz képest nem garantált -
 * ezért rövid, néma polling várja meg, amíg elérhetővé válik.
 */
function initTurnstile() {
    const containers = document.querySelectorAll('.cf-turnstile');
    if (containers.length === 0) {
        return;
    }

    const tryRender = () => {
        if (typeof turnstile === 'undefined') {
            setTimeout(tryRender, 50);
            return;
        }

        containers.forEach((container) => {
            const form = container.closest('form');
            if (!form) {
                return;
            }

            const submitButton = form.querySelector('button[type="submit"]');
            let ready = false;

            const widgetId = turnstile.render(container, {
                sitekey: container.dataset.sitekey,
                language: container.dataset.language,
                execution: 'execute',
                appearance: 'execute',
                callback: () => {
                    ready = true;
                    form.submit();
                },
                'error-callback': () => {
                    ready = false;
                    submitButton?.removeAttribute('disabled');
                },
                'expired-callback': () => {
                    ready = false;
                    submitButton?.removeAttribute('disabled');
                },
            });

            form.addEventListener('submit', (event) => {
                if (ready) {
                    return;
                }
                event.preventDefault();
                submitButton?.setAttribute('disabled', 'disabled');
                turnstile.execute(widgetId);
            });
        });
    };

    tryRender();
}

/**
 * CSRF-token heartbeat (lásd resources/views/layouts/app.blade.php
 * #csrf-heartbeat, App\Http\Controllers\CsrfHeartbeatController) - a
 * #presence-heartbeat mintáját követi, DE szándékosan minden oldalon fut,
 * vendégként is (a #csrf-heartbeat elem a layout @auth blokkján KÍVÜL van).
 *
 * Célja: ha valaki sokáig nyitva hagy egy @csrf-es formot (leggyakrabban a
 * bejelentkezés/regisztráció, ahol nincs másik, folyamatosan futó AJAX-
 * hívás, ami mellékesen életben tartaná a session-t) anélkül, hogy
 * elküldené, a session (és vele a form rejtett _token mezőjének érvényes-
 * sége) a SESSION_LIFETIME lejártával elévülhetne - a submit ekkor a
 * bootstrap/app.php 419-es kezelésébe futna (redirect + form-tartalom
 * visszatöltés). Ez a heartbeat ELŐZI MEG ezt: rendszeresen (a
 * SESSION_LIFETIME-nál jóval ritkábban, de attól jóval sűrűbben) lekéri a
 * friss tokent, és beírja minden a lapon található _token rejtett mezőbe,
 * mielőtt a user egyáltalán submitolna.
 *
 * Az axios (XSRF-TOKEN cookie-alapú, lásd bootstrap.js) AJAX-hívásait ez
 * NEM kell külön kezelnie - a heartbeat sikeres válasza (mint bármely másik
 * kérés) magától frissíti a cookie-t, a session-t pedig a StartSession
 * middleware menti/hosszabbítja minden kérésen, a heartbeaten is.
 */
const CSRF_HEARTBEAT_INTERVAL_MS = 10 * 60 * 1000;

function initCsrfHeartbeat() {
    const root = document.getElementById('csrf-heartbeat');
    if (!root) {
        return;
    }

    const tokenInputs = document.querySelectorAll('input[name="_token"]');
    if (tokenInputs.length === 0) {
        return;
    }

    const endpoint = root.dataset.endpoint;

    function refreshToken() {
        axios.get(endpoint).then((response) => {
            const token = response.data?.token;
            if (!token) {
                return;
            }
            document.querySelectorAll('input[name="_token"]').forEach((input) => {
                input.value = token;
            });
        }).catch(() => {
            // Csendben kihagyjuk - a következő intervallumban úgyis újrapróbálkozik,
            // és a redirect+form-visszatöltéses 419-kezelés (bootstrap/app.php)
            // továbbra is ott van tartalékként, ha mégis lejárna a session.
        });
    }

    setInterval(refreshToken, CSRF_HEARTBEAT_INTERVAL_MS);
}

/**
 * A navbar "Üzenetek" linkjének .active kiemelése (lásd
 * layouts/app.blade.php) - a linket TARTALMAZÓ <li> Turbo Drive alatt
 * data-turbo-permanent (lásd ott a docblockot: a benne lévő
 * #chat-nav-unread-badge élő JS-állapotát, lásd unread-badges.js initUnreadBadges(),
 * enélkül minden oldalváltás lenullázná), ezért a szerver oldali
 * `request()->routeIs('chat.*') ? active` NEM frissül rajta többé Turbo-
 * navigáción - ezt pótolja itt, kliens oldalon, minden turbo:load-on.
 */
function syncChatNavActiveState() {
    const chatLink = document.querySelector('#chat-nav-item .nav-link');
    if (!chatLink) return;
    const isChat = window.location.pathname.startsWith('/chat');
    chatLink.classList.toggle('active', isChat);

    // A képernyőolvasónak is jelezzük az aktuális oldalt (a szerver renderelt aria-current-je a data-turbo-permanent
    // elemen elavulna).
    if (isChat) {
        chatLink.setAttribute('aria-current', 'page');
    } else {
        chatLink.removeAttribute('aria-current');
    }
}

/**
 * Generikus megerősítő dialógus form-submithoz (lásd pl. az admin naplók
 * "Összes törlése" gombjait, resources/views/admin/db-log/index.blade.php
 * és társai) - data-attribútumból olvassa a szöveget (NEM inline
 * onsubmit="confirm('...')"-tel, mert egy fordítási szöveg tartalmazhat
 * aposztrófot, ami egy JS string-literálban idézőjel-törést okozna; egy
 * HTML-attribútumban viszont a Blade {{ }} automatikus escapelése miatt ez
 * biztonságos, a böngésző pedig magától visszadekódolja olvasáskor).
 */
/**
 * Kattintható táblázatsorok: a `tr[data-row-href]` bárhol kattintva a
 * megadott URL-re navigál. A sor első cellájában mindig van egy valódi
 * <a> ugyanerre a címre - billentyűzettel/képernyőolvasóval az érhető el,
 * és a középső kattintás/Ctrl+kattintás (új lap) is azon működik; a sorban
 * lévő linkekre/gombokra kattintást nem írjuk felül.
 */
function initClickableRows() {
    document.querySelectorAll('tr[data-row-href]').forEach((row) => {
        row.addEventListener('click', (event) => {
            if (event.target.closest('a, button, input, select, textarea, label')) {
                return;
            }
            if (event.ctrlKey || event.metaKey || event.shiftKey || window.getSelection()?.toString()) {
                return;
            }
            window.location.href = row.dataset.rowHref;
        });
    });
}

function initConfirmForms() {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
}

/**
 * A ".doc-scroll-top" gomb az admin dokumentáció hosszabb (tartalomjegyzékkel
 * rendelkező) oldalain (lásd resources/views/admin/docs/show.blade.php,
 * resources/sass/_admin-docs.scss) - lejjebb görgetve jelenik meg, kattintásra
 * az oldal tetejére görget.
 *
 * A gomb maga a #main-content része, tehát Turbo Drive minden navigáción
 * frissen rendereli (nem kell kézzel eltávolítani/pótolni) - de a hozzá
 * kötött `window` "scroll" listenert NEM: az a dokumentumon (nem a
 * kicserélődő #main-content-en) él, ezért turbo:load-onként felhalmozódna,
 * ha az előző oldalról itt maradt listenert nem szednénk le előtte (ezt adja
 * a modulszintű `docScrollTopListener` - az előző turbo:load hívás zárványa).
 */
let docScrollTopListener = null;

function initDocScrollTop() {
    if (docScrollTopListener) {
        window.removeEventListener('scroll', docScrollTopListener);
        docScrollTopListener = null;
    }

    const button = document.querySelector('.doc-scroll-top');
    if (!button) {
        return;
    }

    const SHOW_AFTER_PX = 400;
    docScrollTopListener = () => {
        button.classList.toggle('doc-scroll-top-visible', window.scrollY > SHOW_AFTER_PX);
    };
    window.addEventListener('scroll', docScrollTopListener, { passive: true });
    docScrollTopListener();

    button.addEventListener('click', () => {
        const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
    });
}

/**
 * A booker-node websocket-kapcsolatot (lásd resources/js/realtime.js)
 * minden turbo:load-on (a kezdeti oldalbetöltést is beleértve)
 * ráigazítja az aktuális oldalra - a `#realtime-connection` (lásd
 * layouts/app.blade.php, csak bejelentkezett userre renderelődik) adja a
 * kapcsolódáshoz szükséges tokent/user id-t.
 */
function syncRealtimeConnection() {
    const root = document.getElementById('realtime-connection');
    realtime.syncForCurrentPage({
        realtimeTokenUrl: root?.dataset.realtimeTokenUrl,
        userId: root ? Number(root.dataset.userId) : null,
    });
}

/**
 * GA4/GTM "virtuális pageview" jelzés minden Turbo-navigáción - Turbo Drive
 * alatt a böngésző natív navigációja (és vele a GTM/gtag alapból erre épülő
 * automatikus pageview-küldése, lásd partials/analytics.blade.php) csak a
 * legelső oldalbetöltésen fut le ténylegesen, a többi navigáció fetch+DOM-
 * csere. A tényleges GTM-trigger (ami erre az eventre figyel) a GTM saját,
 * ebben a repóban NEM tárolt konténer-konfigurációjának a dolga - ez a hívás
 * csak a kódoldali horgot adja hozzá.
 */
function trackTurboPageView() {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ event: 'turbo_page_view', page_path: window.location.pathname });
}

/**
 * Az admin bal oldali (offcanvas) menü lenyitható csoportjai (lásd
 * resources/views/partials/admin-nav-group.blade.php) - Bootstrap
 * .collapse végzi a tényleges nyitást/csukást, ez a függvény csak két
 * dolgot ad hozzá: (1) localStorage-ban megjegyzi csoportonként, nyitva
 * volt-e legutóbb, hogy admin oldalak közti navigáláskor (mindig teljes
 * újratöltés, lásd layouts/app.blade.php data-turbo="false"-ja az admin
 * offcanvas-on) ne csukódjon vissza minden egyes kattintásra; (2) a
 * chevron-ikon forgatásához szükséges aria-expanded attribútumot naprakészen
 * tartja.
 *
 * turbo:load-ra kötve (NEM DOMContentLoaded-re) - az #adminSidebar
 * offcanvas ugyan minden oldalon (nem csak /admin/*-on) jelen van admin
 * role-ú usernél, de NINCS data-turbo-permanent-tel megjelölve (lásd a
 * layoutot), tehát Turbo Drive-val hajtott navigáción (a főoldal/felfedezés/
 * chat/matchek között) frissen cserélődik - ezért kell minden turbo:load-on
 * újra bekötni, nem elég egyszer, a dokumentum tényleges betöltésekor.
 *
 * Alapállapotban (nincs mentett localStorage-preferencia) MINDEN csoport
 * csukva van - lásd nav-group.blade.php, ami eleve `aria-expanded="false"`-
 * szal, "show" osztály nélkül rendereli őket -, ezt itt csak akkor írjuk
 * felül nyitottra, ha a user korábban KIFEJEZETTEN kinyitott egy csoportot
 * (localStorage '0').
 */
function initAdminNavGroups() {
    document.querySelectorAll('.admin-nav-group-toggle').forEach((toggle) => {
        const targetId = toggle.getAttribute('data-bs-target');
        const target = targetId ? document.querySelector(targetId) : null;
        if (!target) return;

        const storageKey = `admin-nav-group-collapsed:${targetId}`;
        let expanded = false;
        try {
            expanded = localStorage.getItem(storageKey) === '0';
        } catch (e) {
            // Privát böngészés / letiltott storage - marad a szerver oldali
            // alapállapot (mindig csukva).
        }

        if (expanded) {
            target.classList.add('show');
            toggle.setAttribute('aria-expanded', 'true');
        }

        target.addEventListener('shown.bs.collapse', () => {
            toggle.setAttribute('aria-expanded', 'true');
            try {
                localStorage.setItem(storageKey, '0');
            } catch (e) {}
        });
        target.addEventListener('hidden.bs.collapse', () => {
            toggle.setAttribute('aria-expanded', 'false');
            try {
                localStorage.setItem(storageKey, '1');
            } catch (e) {}
        });
    });
}

// ---------- "chrome" (navbar/sitewide) inicializálás - EGYSZER, DOMContentLoaded ----------
//
// Ezek mind vagy egy `data-turbo-permanent`-tel megjelölt navbar-elemet
// (lásd layouts/app.blade.php), vagy egy #main-content-en KÍVÜLI, sitewide
// marker-divet (#presence-heartbeat, #location-heartbeat, #csrf-heartbeat)
// kötnek be - ezek Turbo Drive alatt NEM cserélődnek ki navigációnként
// (data-turbo-permanent, illetve a heartbeat-ek csak egyszer, indításkor
// olvassák ki a dataset-jüket, utána már nem nyúlnak a DOM-elemhez), ezért
// elég őket EGYSZER, a documentum tényleges (első és egyetlen) betöltésekor
// bekötni - egy setInterval-t/window.*-globált tartalmazó függvény
// újrafuttatása duplikált intervallumokat/felülírt closure-öket hozna létre.
document.addEventListener('DOMContentLoaded', () => {
    initUnreadBadges();
    initNotificationsDropdown();
    initPresenceHeartbeat();
    initLocationHeartbeat();
    initCsrfHeartbeat();
});

// ---------- oldal-tartalom inicializálás - MINDEN turbo:load-on (a kezdeti oldalbetöltést is beleértve) ----------
//
// Ezek túlnyomórészt a `#main-content`-en (lásd layouts/app.blade.php
// @yield('content')) BELÜLI, oldalanként változó elemeket kötnek be - Turbo
// Drive ezt a tartalmat minden navigáción kicseréli, tehát az itteni
// init-eknek is minden alkalommal újra le kell futniuk. Az
// initAdminNavGroups() kivétel (az #adminSidebar offcanvas nincs
// #main-content-en belül), de UGYANÚGY nincs data-turbo-permanent-tel
// megjelölve (lásd ott a docblockot), tehát ugyanúgy frissen cserélődik.
// Egyik sem hoz létre setIntervalt/window.*-globált, úgyhogy biztonságosan
// újrafuttathatók - a friss (az előző mountolással már nem összefüggő)
// DOM-elemekre kötnek be. Kivétel: initDocScrollTop() EGY window-szintű
// "scroll" listenert ad hozzá, de a saját docblockjában leírt módon előbb
// leszedi az előző turbo:load-ból maradtat, mielőtt újat kötne.
document.addEventListener('turbo:load', () => {
    initAvatarCropper();
    initAutoDismissAlerts();
    initPasswordToggles();
    initAutoOpenModals();
    initPushSettings();
    initThemeToggle();
    initLocationSharingSettings();
    initManualLocation();
    initTurnstile();
    initAdminNavGroups();
    initConfirmForms();
    initClickableRows();
    initDocScrollTop();
    syncChatNavActiveState();
    syncRealtimeConnection();
    trackTurboPageView();
});

// Egyszer, modul-szinten (nem turbo:load-onként): a document-szintű figyelők nem halmozódhatnak.
initBusySubmit();

initCookieConsent({Modal});

