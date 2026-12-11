import './bootstrap';
// import {initDeviceWithRetry} from "./device-handler.js";
// Az import önmagában elindítja a Turbo Drive-ot (nincs külön init-hívás) -
// lásd a lenti turbo:load-ra kötött init-ek docblockjait arról, miért kellett
// ehhez a projekthez igazítani a korábban DOMContentLoaded-re épülő
// oldal-specifikus modulokat.
import '@hotwired/turbo';
import axios from 'axios';
import { Alert, Carousel, Modal, Toast } from 'bootstrap';
import initCookieConsent from "./cookie-consent.js";
import initAvatarCropper from "./avatar-cropper.js";
import { initBusySubmit } from './busy-submit.js';
import { initToggleButton } from './toggle-button.js';
import {
    cacheUnreadCount,
    decrementUnreadBadge,
    initUnreadBadges,
    renderUnreadBadge,
    syncUnreadNotificationsBadge,
} from './unread-badges.js';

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
        if (!notification.is_read) {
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
 * ténylegesen szükség van rá.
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
        // Privát böngészés / letiltott storage - a beállítás ettől még működik, csak nem perzisztens.
    }
}

async function initPushSettings() {
    const card = document.getElementById('push-settings-card');
    if (!card) {
        return;
    }

    // Ha a böngésző nem támogatja az értesítéseket, a kártya rejtve marad: helyette egy rövid magyarázat látszik.
    if (!('Notification' in window)) {
        document.getElementById('push-settings-unavailable')?.classList.remove('d-none');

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
    // http://monitoring.test:70, lásd resources/js/push.js docblockja) - ezt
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

    // A böngésző engedélyének élő követése: ha a user a lap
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
 * A nyitóoldal képernyőkép-carouselje (resources/views/welcome.blade.php, [data-showcase-carousel]): ~5,5 mp-enként
 * léptet, egérrel fölé víve vagy fókuszban megáll, és "csökkentett mozgás" beállításnál (prefers-reduced-motion)
 * NEM lép magától, csak a nyilakkal/pontokkal. Turbo-oldalankénti újrainicializálásnál a Bootstrap a meglévő
 * példányt adja vissza (getOrCreateInstance), a friss DOM-ra pedig újat hoz létre.
 */
function initShowcaseCarousel() {
    const element = document.querySelector('[data-showcase-carousel]');
    if (!element) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    Carousel.getOrCreateInstance(element, {
        interval: 5500,
        ride: reduceMotion ? false : 'carousel',
        pause: 'hover',
        touch: true,
        wrap: true,
    });
}

/**
 * Másolható, csak olvasható mezők (pl. meghívó- és megosztási link): fókuszkor/kattintáskor az egész érték
 * kijelölődik (egy kattintás + Ctrl+C elég), de a szokásos egeres kijelölés (húzás, dupla kattintás) is
 * működik - ezért NEM a CSS `user-select: all`-t használjuk, az ugyanis tiltja a részleges kijelölést.
 * A `[data-copy-target]` gomb a megadott id-jű mező értékét a vágólapra másolja (Clipboard API, nem biztonságos
 * környezetben execCommand tartalékkal), és ~1,5 másodpercre pipára cseréli az ikonját.
 */
function initCopyFields() {
    document.querySelectorAll('[data-select-on-focus]').forEach((input) => {
        input.addEventListener('focus', () => input.select());
        input.addEventListener('click', () => {
            if (input.selectionStart === input.selectionEnd) input.select();
        });
    });

    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        const input = document.getElementById(button.dataset.copyTarget);
        const icon = button.querySelector('i');
        if (!input) return;

        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(input.value);
            } catch (e) {
                input.select();
                document.execCommand('copy');
            }

            if (!icon) return;
            icon.classList.replace('bi-clipboard', 'bi-clipboard-check');
            setTimeout(() => icon.classList.replace('bi-clipboard-check', 'bi-clipboard'), 1500);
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
 * szándékosan minden oldalon fut,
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
 * layoutot), tehát Turbo Drive-val hajtott navigáción (a főoldal és a többi Turbo-oldal között) frissen cserélődik - ezért kell minden turbo:load-on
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
// marker-divet (#csrf-heartbeat) kötnek be - ezek Turbo Drive alatt NEM cserélődnek ki navigációnként
// (data-turbo-permanent, illetve a heartbeat csak egyszer, indításkor
// olvassa ki a dataset-jét, utána már nem nyúlnak a DOM-elemhez), ezért
// elég őket EGYSZER, a documentum tényleges (első és egyetlen) betöltésekor
// bekötni - egy setInterval-t/window.*-globált tartalmazó függvény
// újrafuttatása duplikált intervallumokat/felülírt closure-öket hozna létre.
document.addEventListener('DOMContentLoaded', () => {
    initUnreadBadges();
    initNotificationsDropdown();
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
    initCopyFields();
    initShowcaseCarousel();
    initAutoOpenModals();
    initPushSettings();
    initThemeToggle();
    initTurnstile();
    initAdminNavGroups();
    initConfirmForms();
    initClickableRows();
    initDocScrollTop();
    trackTurboPageView();
});

// Egyszer, modul-szinten (nem turbo:load-onként): a document-szintű figyelők nem halmozódhatnak.
initBusySubmit();

initCookieConsent({Modal});

