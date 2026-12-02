/**
 * A navbar olvasatlan-jelvénye: a harang (értesítések,
 * #notifications-unread-badge). A navbar data-turbo-permanent elemében van,
 * ezért Turbo-navigációnál nem töltődik újra - a frissítést a pollozás és a
 * lapra visszatérés adja. Az app.js köti be (DOMContentLoaded).
 *
 * A szám egy kéréssel jön (GET /unread-counts, lásd
 * App\Http\Controllers\UnreadCountsController).
 */
import axios from 'axios';

export const UNREAD_COUNTS_URL = '/unread-counts';

// A harang számának localStorage-cache-e: a teljes oldalbetöltés így az
// utolsó ismert számot azonnal mutatja, a kérés válaszáig sem villan.
export const UNREAD_BADGE_CACHE_TTL_MS = 30 * 1000;

/** A pollozás gyakorisága (csak látható lapon). */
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
 * ide redirectel vissza) hívja a window-ra kitett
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
 * A jelvény frissítése egy kéréssel. A harang számát a localStorage-ban
 * userenként cache-eljük (lásd fent). A friss értéket két forrás adja: a
 * pollozás (csak látható lapon), valamint a lapra való visszatérés
 * (visibilitychange), ha a legutóbbi lekérés óta letelt a cache TTL-je.
 */
export function initUnreadBadges() {
    const notificationsBadge = document.getElementById('notifications-unread-badge');

    if (!notificationsBadge) {
        // A jelvény csak bejelentkezett usernél renderelődik (lásd
        // layouts/app.blade.php) - vendégnél nincs mit lekérdezni.
        return;
    }

    let lastFetchedAt = 0;

    // Élő +1 (alapból) / delta a jelvényen - pl. a push.js foreground onMessage() handlere hívja; 0-ra clampelve.
    window.bumpNotificationsUnreadBadge = function bumpNotificationsUnreadBadge(delta = 1) {
        const current = parseInt(notificationsBadge.textContent, 10) || 0;
        renderUnreadBadge(notificationsBadge, Math.max(0, current + delta));
    };

    const refresh = () => {
        lastFetchedAt = Date.now();

        axios.get(UNREAD_COUNTS_URL)
            .then(({ data }) => {
                if (typeof data.notifications === 'number') {
                    renderUnreadBadge(notificationsBadge, data.notifications);
                    cacheUnreadCount(notificationsBadge, data.notifications);
                }
            })
            .catch(() => {
                // Csendben kihagyjuk - a harang enélkül is működik.
            });
    };

    const cached = readUnreadCountCache(notificationsBadge);
    if (cached) {
        renderUnreadBadge(notificationsBadge, cached.count);
    }
    refresh();

    setInterval(() => {
        if (document.visibilityState === 'visible') {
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
