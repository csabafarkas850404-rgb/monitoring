/**
 * A navbar két olvasatlan-jelvénye: a harang (értesítések,
 * #notifications-unread-badge) és az "Üzenetek" link (chat,
 * #chat-nav-unread-badge). Mindkettő a navbar data-turbo-permanent elemében
 * van, ezért Turbo-navigációnál nem töltődik újra - a frissítést az élő
 * websocket-esemény, a pollozás (csak amíg a websocket nem él, a realtime.js
 * kapcsolja) és a lapra visszatérés adja. Az app.js köti be (DOMContentLoaded).
 *
 * A két szám EGY kéréssel jön (GET /unread-counts, lásd
 * App\Http\Controllers\UnreadCountsController): korábban mindkét jelvény
 * külön végpontot pollozott, és minden kérés a session olvasásával és
 * írásával, valamint a user cache-olvasásával járt.
 */
import axios from 'axios';

export const UNREAD_COUNTS_URL = '/unread-counts';

// A harang számának localStorage-cache-e: a teljes oldalbetöltés így az
// utolsó ismert számot azonnal mutatja, a kérés válaszáig sem villan.
export const UNREAD_BADGE_CACHE_TTL_MS = 30 * 1000;

/**
 * A pollozás (csak amíg a websocket nem él, és csak látható lapon) - a
 * chat.js saját, csak /chat-en futó, üzenet-TARTALMAT is frissítő
 * fallbackjénél ritkább, mert ez minden oldalon fut.
 */
export const UNREAD_BADGES_POLL_INTERVAL_MS = 30 * 1000;

export function renderUnreadBadge(badge, count) {
    if (count > 0) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.classList.remove('d-none');
    } else {
        badge.textContent = '';
        badge.classList.add('d-none');
    }
}

function unreadBadgeCacheKey(badge) {
    return `notifications:unread-count:${badge.dataset.userId || 'anon'}`;
}

export function readUnreadCountCache(badge) {
    try {
        const raw = localStorage.getItem(unreadBadgeCacheKey(badge));
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw);
        if (typeof parsed.count !== 'number' || typeof parsed.fetchedAt !== 'number') {
            return null;
        }
        return parsed;
    } catch (e) {
        return null;
    }
}

export function cacheUnreadCount(badge, count) {
    try {
        localStorage.setItem(unreadBadgeCacheKey(badge), JSON.stringify({ count, fetchedAt: Date.now() }));
    } catch (e) {
        // Privát böngészés / letiltott storage - a badge ettől még működik,
        // csak nem cache-elve.
    }
}

/**
 * A notifications/index.blade.php (mark-as-read/mark-all-as-read után mindig
 * ide redirectel vissza) és a matches.js hívja a window-ra kitett
 * változatát, a MÁR amúgy is lekért adatból számolt friss olvasatlan-számmal -
 * hogy a badge cache-e olvasás után ne maradjon a TTL lejártáig elavult (túl
 * magas) értéken, extra szerverhívás nélkül.
 */
export function syncUnreadNotificationsBadge(count) {
    const badge = document.getElementById('notifications-unread-badge');
    if (!badge) {
        return;
    }
    renderUnreadBadge(badge, count);
    cacheUnreadCount(badge, count);
}

/**
 * A harang jelvényének egyes csökkentése (egy értesítés olvasottra jelölése
 * a lenyíló listában).
 */
export function decrementUnreadBadge() {
    const badge = document.getElementById('notifications-unread-badge');
    if (!badge) {
        return;
    }
    const current = parseInt(badge.textContent, 10) || 0;
    const next = Math.max(0, current - 1);
    renderUnreadBadge(badge, next);
    cacheUnreadCount(badge, next);
}

/**
 * A két jelvény frissítése egy kéréssel. A harang számát a localStorage-ban
 * userenként cache-eljük (lásd fent), a chatét nem: egy csevegő üzenet
 * időérzékenyebb, és a kérés úgyis mindkettőt hozza. A friss értéket három
 * forrás adja: az élő websocket-esemény, a pollozás (csak amíg a websocket
 * nem él - window.setUnreadBadgesPollActive(), lásd realtime.js - és csak
 * látható lapon), valamint a lapra való visszatérés (visibilitychange), ha a
 * legutóbbi lekérés óta letelt a cache TTL-je.
 *
 * window.bumpChatUnreadBadge(delta)-t is kiteszi: alapból +1 (a push.js
 * foreground onMessage() handlere és a chat.js/realtime.js élő "new_message"
 * ága hívja), negatív delta-val a chat.js (beszélgetés olvasottra jelölve), 0-ra
 * clampelve.
 */
export function initUnreadBadges() {
    const notificationsBadge = document.getElementById('notifications-unread-badge');
    const chatBadge = document.getElementById('chat-nav-unread-badge');

    if (!notificationsBadge && !chatBadge) {
        // A jelvények csak bejelentkezett usernél renderelődnek (lásd
        // layouts/app.blade.php) - vendégnél nincs mit lekérdezni.
        return;
    }

    let pollActive = true;
    let lastFetchedAt = 0;

    if (chatBadge) {
        window.bumpChatUnreadBadge = function bumpChatUnreadBadge(delta = 1) {
            const current = parseInt(chatBadge.textContent, 10) || 0;
            renderUnreadBadge(chatBadge, Math.max(0, current + delta));
        };
    }

    const refresh = () => {
        lastFetchedAt = Date.now();

        axios.get(UNREAD_COUNTS_URL)
            .then(({ data }) => {
                if (notificationsBadge && typeof data.notifications === 'number') {
                    renderUnreadBadge(notificationsBadge, data.notifications);
                    cacheUnreadCount(notificationsBadge, data.notifications);
                }
                if (chatBadge && typeof data.chat === 'number') {
                    renderUnreadBadge(chatBadge, data.chat);
                }
            })
            .catch(() => {
                // Csendben kihagyjuk - a harang és a chat nav-link enélkül is működik.
            });
    };

    const cached = notificationsBadge ? readUnreadCountCache(notificationsBadge) : null;
    if (cached) {
        renderUnreadBadge(notificationsBadge, cached.count);
    }
    refresh();

    window.setUnreadBadgesPollActive = function setUnreadBadgesPollActive(nextActive) {
        const wasActive = pollActive;
        pollActive = nextActive;
        if (pollActive && !wasActive) {
            // A kapcsolat megszakadása alatt elveszett élő eseményeket azonnal pótoljuk.
            refresh();
        }
    };

    setInterval(() => {
        if (pollActive && document.visibilityState === 'visible') {
            refresh();
        }
    }, UNREAD_BADGES_POLL_INTERVAL_MS);

    // Háttérből visszatérve (pl. egy másik tabról) a szám a TTL-en túl már elavult lehet.
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && Date.now() - lastFetchedAt >= UNREAD_BADGE_CACHE_TTL_MS) {
            refresh();
        }
    });
}
