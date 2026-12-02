import 'bootstrap';

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const NEVER_SETTLES = new Promise(() => {});
const RELOAD_GUARD_KEY = 'session-ended-reload-at';
const RELOAD_GUARD_MS = 30000;
let leavingPage = false;

/**
 * Igaz, ha az utolsó 401-es újratöltés óta eltelt legalább RELOAD_GUARD_MS (vagy a
 * böngésző-tárhely nem elérhető) - így egy újratöltés utáni újabb 401 nem okoz végtelen ciklust.
 */
function mayReloadAfterSessionEnd() {
    try {
        const lastReload = Number(window.sessionStorage.getItem(RELOAD_GUARD_KEY)) || 0;
        if (Date.now() - lastReload < RELOAD_GUARD_MS) {
            return false;
        }
        window.sessionStorage.setItem(RELOAD_GUARD_KEY, String(Date.now()));
    } catch (e) {
        // Tárhely nélkül nincs védelem, de a leavePage() oldalbetöltésenként is csak egyszer navigál.
    }

    return true;
}

/**
 * Az oldal elhagyása egy AJAX-hiba miatt (lejárt session, megváltozott fiókállapot): a
 * navigáció elindul, a hívó .catch()-e viszont SOSEM fut le (a függő Promise miatt) - az oldal
 * úgyis lecserélődik, és a hívó általános hibaüzenete (alert) csak megakasztaná a navigációt,
 * és hamis képet adna ("nem sikerült elküldeni"), miközben az ok a lejárt munkamenet.
 */
function leavePage(navigate) {
    if (!leavingPage) {
        leavingPage = true;
        navigate();
    }

    return NEVER_SETTLES;
}

/**
 * Ugyanaz a probléma, mint a sima (nem-JSON, form submit-es) 419-eknél
 * (lásd bootstrap/app.php 419-es render callback-je + resources/js/app.js
 * initCsrfHeartbeat()), csak az AJAX (JSON-t váró) kérésekre: ha egy axios-
 * hívás CSRF token mismatch (419) miatt hasal el - pl. a heartbeat ellenére
 * is lejárt közben a session, vagy több tab közül egy másikban időközben
 * megtörtént egy session-regenerálás (pl. login/logout) -, itt NEM egy
 * nyers, a hívó oldali kódig felbuborékoló hibaként kezeljük, hanem
 * automatikusan lekérünk egy friss tokent (GET /csrf-heartbeat, lásd
 * App\Http\Controllers\CsrfHeartbeatController és routes/web.php), és
 * EGYSZER újrapróbáljuk az eredeti kérést - ez a hívó fél számára teljesen
 * átlátszó, csak akkor jut el a saját .catch()-éhez, ha a retry is elhasal
 * (pl. mert a session valóban, véglegesen lejárt).
 *
 * Ez biztonságos: a VerifyCsrfToken middleware a 419-et MINDIG a controller
 * lefutása ELŐTT dobja, tehát az eredeti kérés sosem futott le ténylegesen -
 * a retry nem duplikál semmilyen műveletet (pl. dupla üzenetküldést).
 *
 * A `_csrfRetried` flag védi az esetleges végtelen ciklustól (ha a retry
 * MAGA is 419-et kapna, nem próbálkozunk tovább).
 *
 * Két további, a felhasználó által nem javítható eset:
 * - 401: a munkamenet közben lejárt (pl. altatásból felébredt gép, napokig nyitva hagyott
 *   lap). Az oldal újratöltése a belépő oldalra visz, és belépés után ide tér vissza. A
 *   sessionStorage-védelem megakadályozza a végtelen újratöltést, ha az újratöltés után is
 *   401 jönne.
 * - 403 + `redirect`: a fiók állapota közben megváltozott (felfüggesztés, új elfogadandó
 *   jogi dokumentum, hiányos profil, régiózár) - az oldalak kapu-middleware-jei XHR-re
 *   JSON-ban adják meg az új célt (lásd App\Support\GateResponse). Átirányítás nélkül a
 *   kérés HTML-t kapna "siker"-ként, pl. egy lájk "elküldve" lenne, pedig nem rögzült.
 */
window.axios.interceptors.response.use(
    (response) => response,
    (error) => {
        const originalRequest = error.config;
        const status = error.response?.status;

        if (status === 401) {
            return mayReloadAfterSessionEnd() ? leavePage(() => window.location.reload()) : Promise.reject(error);
        }

        const redirectUrl = status === 403 ? error.response?.data?.redirect : null;
        if (typeof redirectUrl === 'string' && redirectUrl !== '') {
            // Ha a cél az az oldal, amelyiken a felhasználó már áll (pl. felfüggesztett fiók a
            // fellebbezés oldalán), az újratöltés csak a félig kitöltött űrlapot törölné.
            const target = new URL(redirectUrl, window.location.href);
            if (target.pathname === window.location.pathname && target.search === window.location.search) {
                return Promise.reject(error);
            }

            return leavePage(() => window.location.assign(redirectUrl));
        }

        if (status !== 419 || !originalRequest || originalRequest._csrfRetried) {
            return Promise.reject(error);
        }
        originalRequest._csrfRetried = true;

        return window.axios.get('/csrf-heartbeat')
            .then(() => window.axios(originalRequest))
            .catch(() => Promise.reject(error));
    }
);

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allows your team to easily build robust real-time web applications.
 */

// import Echo from 'laravel-echo';

// import Pusher from 'pusher-js';
// window.Pusher = Pusher;

// window.Echo = new Echo({
//     broadcaster: 'pusher',
//     key: import.meta.env.VITE_PUSHER_APP_KEY,
//     cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1',
//     wsHost: import.meta.env.VITE_PUSHER_HOST ?? `ws-${import.meta.env.VITE_PUSHER_APP_CLUSTER}.pusher.com`,
//     wsPort: import.meta.env.VITE_PUSHER_PORT ?? 80,
//     wssPort: import.meta.env.VITE_PUSHER_PORT ?? 443,
//     forceTLS: (import.meta.env.VITE_PUSHER_SCHEME ?? 'https') === 'https',
//     enabledTransports: ['ws', 'wss'],
// });
