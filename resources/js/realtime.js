// resources/js/realtime.js
//
// A booker-node websocket-kapcsolat megosztott tulajdonosa - Turbo Drive
// alatt (lásd resources/js/app.js turbo importja) a JS-futtatókörnyezet a
// főoldal/felfedezés/chat/matchek oldalak közti navigáción túlél (nincs
// valódi reload), ezért a kapcsolatot NEM resources/js/chat.js birtokolja
// kizárólagosan (mint korábban, amikor csak /chat-en élt), hanem ide, egy
// modul-szintű szingletonba van kiemelve - így pl. matches -> discover ->
// chat oldalváltásokon nem kell minden alkalommal újracsatlakozni, és a
// sitewide presence-heartbeat/chat-badge-pollozás (resources/js/app.js
// initPresenceHeartbeat(), resources/js/unread-badges.js) mind a négy oldalon
// szünetelhet, amíg a kapcsolat él, nem csak /chat-en.
//
// resources/js/app.js minden turbo:load-on meghívja syncForCurrentPage()-et
// (kapcsolódik, ha az aktuális oldal a négy közül való, egyébként bontja a
// kapcsolatot). resources/js/chat.js pedig - amikor épp ő az aktív oldal -
// setMessageListener()-rel regisztrál a nyers üzenetekre, hogy a saját
// UI-ját (beszélgetéslista, presence-pöttyök) frissítse; amikor NEM chat.js
// az aktív oldal (nincs regisztrált listener), az új üzenetről érkező
// "new_message" eseményt maga ez a modul jelzi a navbar unread-badge-en.

import axios from 'axios';

const SPA_PAGE_PATTERNS = [/^\/home\/?$/, /^\/discover\/?$/, /^\/chat\/?$/, /^\/matches\/?$/];

function isSpaPage(pathname) {
    return SPA_PAGE_PATTERNS.some((re) => re.test(pathname));
}

// A booker-node újraindulásakor (minden deploynál) MINDEN kliens kapcsolata
// ugyanabban a pillanatban szakad meg. Késleltetés-szórás (jitter) nélkül
// mind ugyanabban a másodpercben kérne új tokent (egy-egy PHP-kérés) és
// indítaná a presence-/badge-pollozást - a web-réteget ez egy pillanat
// alatt telítette. Az újracsatlakozás exponenciális várakozása ezért
// véletlenszerűen 50-150%-ra szóródik, a pollozásra váltás pedig 0 és
// FALLBACK_ACTIVATION_MAX_DELAY_MS között véletlen késleltetéssel indul (és
// elmarad, ha addigra a kapcsolat helyreállt). A 45 mp-es ablak egy deploy
// vagy egy node-példány kiesése alatt legtöbbször elég az újracsatlakozáshoz,
// így a kliensek nagy része egyáltalán nem vált pollozásra - pollozásnál egy
// user kb. tízszer annyi kérést küld a web-rétegnek.
const RECONNECT_BASE_DELAY_MS = 5000;
const RECONNECT_MAX_DELAY_MS = 60000;
const FALLBACK_ACTIVATION_MAX_DELAY_MS = 45000;

// A realtime-token (ChatController::realtimeToken(), alapból 15 perces)
// újrahasználható, amíg legalább ennyi ideje van hátra - egy villogó
// kapcsolat újracsatlakozásai így nem kérnek minden alkalommal új tokent, és
// egy node-újraindulás után a kliensek nagy része a meglévő tokenjével
// csatlakozik vissza (nem kér egyszerre mindenki újat a web-rétegtől).
const TOKEN_REUSE_MARGIN_MS = 30000;

let ws = null;
let reconnectAttempts = 0;
let reconnectTimer = null;
let fallbackActivationTimer = null;
let connected = false;
let currentUserId = null;
let realtimeTokenUrl = null;
let cachedToken = null;
let messageListener = null;
let openHandler = null;

function withJitter(delayMs) {
    return Math.round(delayMs * (0.5 + Math.random()));
}

function scheduleFallbackActivation() {
    if (fallbackActivationTimer !== null) return;
    fallbackActivationTimer = setTimeout(() => {
        fallbackActivationTimer = null;
        if (connected) return;
        // Lásd resources/js/app.js initPresenceHeartbeat() és unread-badges.js
        // docblockja - amíg a websocket nem él, a sitewide heartbeatnek/
        // pollozásnak kell átvennie a user online-jelzését/badge-frissítését.
        if (typeof window.setPresenceHeartbeatActive === 'function') {
            window.setPresenceHeartbeatActive(true);
        }
        if (typeof window.setUnreadBadgesPollActive === 'function') {
            window.setUnreadBadgesPollActive(true);
        }
    }, Math.round(Math.random() * FALLBACK_ACTIVATION_MAX_DELAY_MS));
}

function cancelFallbackActivation() {
    if (fallbackActivationTimer !== null) {
        clearTimeout(fallbackActivationTimer);
        fallbackActivationTimer = null;
    }
}

function markDisconnected() {
    scheduleFallbackActivation();
    if (!connected) return;
    connected = false;
    messageListener?.({ type: '__realtime_disconnected' });
}

function markConnected() {
    cancelFallbackActivation();
    if (typeof window.setPresenceHeartbeatActive === 'function') {
        window.setPresenceHeartbeatActive(false);
    }
    if (typeof window.setUnreadBadgesPollActive === 'function') {
        window.setUnreadBadgesPollActive(false);
    }
    connected = true;
}

function scheduleReconnect() {
    if (reconnectTimer !== null) return;
    const delay = withJitter(Math.min(RECONNECT_BASE_DELAY_MS * 2 ** reconnectAttempts, RECONNECT_MAX_DELAY_MS));
    reconnectAttempts += 1;
    reconnectTimer = setTimeout(() => {
        reconnectTimer = null;
        connect();
    }, delay);
}

async function fetchToken() {
    if (cachedToken && cachedToken.userId === currentUserId && cachedToken.expiresAtMs - Date.now() > TOKEN_REUSE_MARGIN_MS) {
        return cachedToken;
    }

    const userId = currentUserId;
    const { data } = await axios.get(realtimeTokenUrl);
    // Hiányzó/olvashatatlan lejáratnál 0 - az ilyen token sosem kerül újra
    // felhasználásra.
    cachedToken = { userId, token: data.token, ws_url: data.ws_url, expiresAtMs: Date.parse(data.expires_at) || 0 };

    return cachedToken;
}

async function connect() {
    if (ws || currentUserId === null) return;

    let tokenData;
    try {
        tokenData = await fetchToken();
    } catch (e) {
        console.warn('Real-time réteg jelenleg nem elérhető (nincs online-státusz / push):', e);
        markDisconnected();
        scheduleReconnect();
        return;
    }

    const wsUrl = new URL(tokenData.ws_url);
    wsUrl.searchParams.set('user_id', currentUserId);
    wsUrl.searchParams.set('token', tokenData.token);

    const socket = new WebSocket(wsUrl.toString());
    ws = socket;

    socket.addEventListener('open', () => {
        reconnectAttempts = 0;
        openHandler?.(socket);
    });

    socket.addEventListener('message', (event) => {
        let msg;
        try {
            msg = JSON.parse(event.data);
        } catch (e) {
            console.warn('Érvénytelen real-time üzenet a booker-node-tól:', e);
            return;
        }

        if (msg.type === 'presence_snapshot' || msg.type === 'presence') {
            markConnected();
        }

        if (msg.type === 'new_message' && !messageListener) {
            // Nincs mountolva a chat.js UI-ja (a user nem a /chat oldalon
            // van) - a push.js foreground onMessage()-jéhez hasonlóan itt
            // növeljük élőben a navbar badge-et.
            if (typeof window.bumpChatUnreadBadge === 'function') {
                window.bumpChatUnreadBadge();
            }
            return;
        }

        if (msg.type === 'notification') {
            if (typeof window.showNotificationToast === 'function') {
                window.showNotificationToast(msg.title, msg.body, msg.url);
            }
            return;
        }

        messageListener?.(msg);
    });

    socket.addEventListener('error', (event) => {
        console.warn('booker-node websocket hiba:', event);
    });

    socket.addEventListener('close', () => {
        if (ws === socket) {
            ws = null;
        }
        markDisconnected();
        scheduleReconnect();
    });
}

/**
 * resources/js/app.js hívja minden turbo:load-on (a kezdeti oldalbetöltést
 * is beleértve) - a kapcsolatot csak akkor nyitja/tartja életben, ha az
 * aktuális oldal a négy "fő" oldal egyike, egyébként bontja.
 */
export function syncForCurrentPage({ realtimeTokenUrl: url, userId }) {
    if (!url || !userId) {
        disconnect();
        return;
    }

    if (!isSpaPage(window.location.pathname)) {
        disconnect();
        return;
    }

    currentUserId = userId;
    realtimeTokenUrl = url;

    if (!ws && !reconnectTimer) {
        connect();
    }
}

export function disconnect() {
    reconnectAttempts = 0;
    if (reconnectTimer !== null) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
    }
    if (ws) {
        const socket = ws;
        ws = null;
        socket.close();
    }
    currentUserId = null;
    markDisconnected();
}

export function send(payload) {
    if (ws && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify(payload));
    }
}

/**
 * resources/js/chat.js hívja, amikor a #chat-app az aktuális oldalon
 * mountolva van - `fn` kapja a nyers, feldolgozatlan üzeneteket (a
 * "new_message"/"notification" típusokat is, amiket egyébként ez a modul
 * maga kezelne le, ha nincs regisztrált listener), `onOpen` pedig akkor fut,
 * amikor a kapcsolat (újra)megnyílik - ha a kapcsolat MÁR nyitva van a
 * regisztráció pillanatában (mert egy korábbi oldalról öröklődött), azonnal
 * meghívjuk, hogy a hívó (subscribe_presence) ne maradjon le róla.
 *
 * Ha a regisztráláskor nincs élő kapcsolat (a booker-node nem fut, a
 * realtime-token végpont nem elérhető, vagy a kapcsolódás még tart), a
 * listener azonnal megkapja a "__realtime_disconnected" jelzést. A
 * markDisconnected() ugyanis csak egy MEGLÉVŐ kapcsolat megszakadásakor szól
 * (connected true -> false) - enélkül egy eleve kapcsolat nélküli oldalon a
 * chat pollozásos fallbackje sosem indulna el, és a nyitott beszélgetésbe
 * érkező üzenetek csak újratöltés után jelennének meg. Ha a kapcsolat
 * később mégis létrejön, az első presence-üzenet leállítja a pollozást
 * (lásd chat.js markLocalConnected()).
 */
export function setMessageListener(fn, onOpen) {
    messageListener = fn;
    openHandler = onOpen || null;
    if (onOpen && ws && ws.readyState === WebSocket.OPEN) {
        onOpen(ws);
    }
    if (!connected) {
        fn({ type: '__realtime_disconnected' });
    }
}

export function clearMessageListener() {
    messageListener = null;
    openHandler = null;
}
