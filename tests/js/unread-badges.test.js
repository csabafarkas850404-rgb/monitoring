import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('axios', () => ({ default: { get: vi.fn() } }));

const COUNTS_URL = '/unread-counts';
const USER_ID = '7';
const CACHE_KEY = `notifications:unread-count:${USER_ID}`;

/** Az axios-válasz és a rá épülő .then() mikrotaszkjainak lefutása. */
const flushPromises = async () => {
    for (let i = 0; i < 5; i++) {
        await Promise.resolve();
    }
};

let axios;
let badges;
let visibility;
let documentListeners;

function mountBadge(id) {
    const badge = document.createElement('span');
    badge.id = id;
    badge.className = 'd-none';
    badge.dataset.userId = USER_ID;
    document.body.appendChild(badge);

    return badge;
}

function cacheCount(count, ageMs) {
    localStorage.setItem(CACHE_KEY, JSON.stringify({ count, fetchedAt: Date.now() - ageMs }));
}

function cachedCount() {
    return JSON.parse(localStorage.getItem(CACHE_KEY))?.count;
}

function setVisibility(state) {
    visibility = state;
    document.dispatchEvent(new Event('visibilitychange'));
}

beforeEach(async () => {
    vi.useFakeTimers();
    vi.resetModules();
    axios = (await import('axios')).default;
    badges = await import('../../resources/js/unread-badges.js');

    visibility = 'visible';
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => visibility });

    // A modul a document-re köt eseményfigyelőt - a teszt végén levesszük,
    // hogy egy korábbi teszt badge-e ne kérdezzen a következőben.
    documentListeners = [];
    const addEventListener = document.addEventListener.bind(document);
    vi.spyOn(document, 'addEventListener').mockImplementation((type, listener, options) => {
        documentListeners.push([type, listener, options]);
        addEventListener(type, listener, options);
    });

    localStorage.clear();
    document.body.innerHTML = '';
});

afterEach(() => {
    for (const [type, listener, options] of documentListeners) {
        document.removeEventListener(type, listener, options);
    }
    vi.clearAllTimers();
    vi.useRealTimers();
});

describe('renderUnreadBadge', () => {
    it('shows the count and hides the badge at zero', () => {
        const badge = mountBadge('notifications-unread-badge');

        badges.renderUnreadBadge(badge, 3);
        expect(badge.textContent).toBe('3');
        expect(badge.classList.contains('d-none')).toBe(false);

        badges.renderUnreadBadge(badge, 0);
        expect(badge.textContent).toBe('');
        expect(badge.classList.contains('d-none')).toBe(true);
    });

    it('caps the displayed count at 99+', () => {
        const badge = mountBadge('notifications-unread-badge');

        badges.renderUnreadBadge(badge, 120);

        expect(badge.textContent).toBe('99+');
    });
});

describe('initUnreadBadges', () => {
    it('does nothing for a guest without badges', () => {
        badges.initUnreadBadges();

        expect(axios.get).not.toHaveBeenCalled();
    });

    it('shows the cached notification count at once, then both counts from one request', async () => {
        const notificationsBadge = mountBadge('notifications-unread-badge');
        const chatBadge = mountBadge('chat-nav-unread-badge');
        cacheCount(4, 1000);
        axios.get.mockResolvedValue({ data: { chat: 2, notifications: 6 } });

        badges.initUnreadBadges();
        expect(notificationsBadge.textContent).toBe('4');
        await flushPromises();

        expect(axios.get).toHaveBeenCalledTimes(1);
        expect(axios.get).toHaveBeenCalledWith(COUNTS_URL);
        expect(notificationsBadge.textContent).toBe('6');
        expect(chatBadge.textContent).toBe('2');
        expect(cachedCount()).toBe(6);
    });

    it('keeps the shown counts when the request fails', async () => {
        const notificationsBadge = mountBadge('notifications-unread-badge');
        cacheCount(4, 1000);
        axios.get.mockRejectedValue(new Error('network'));

        badges.initUnreadBadges();
        await flushPromises();

        expect(notificationsBadge.textContent).toBe('4');
    });

    it('polls while there is no live websocket, pauses while it is connected and refreshes at once when it drops', async () => {
        mountBadge('notifications-unread-badge');
        mountBadge('chat-nav-unread-badge');
        axios.get.mockResolvedValue({ data: { chat: 0, notifications: 1 } });
        badges.initUnreadBadges();
        await flushPromises();
        expect(axios.get).toHaveBeenCalledTimes(1);

        vi.advanceTimersByTime(badges.UNREAD_BADGES_POLL_INTERVAL_MS);
        expect(axios.get).toHaveBeenCalledTimes(2);

        window.setUnreadBadgesPollActive(false);
        vi.advanceTimersByTime(badges.UNREAD_BADGES_POLL_INTERVAL_MS * 3);
        expect(axios.get).toHaveBeenCalledTimes(2);

        window.setUnreadBadgesPollActive(true);
        expect(axios.get).toHaveBeenCalledTimes(3);
    });

    it('does not poll from a hidden tab and refreshes a stale count on returning to it', async () => {
        const chatBadge = mountBadge('chat-nav-unread-badge');
        axios.get.mockResolvedValue({ data: { chat: 1, notifications: 0 } });
        badges.initUnreadBadges();
        await flushPromises();
        setVisibility('hidden');

        vi.advanceTimersByTime(badges.UNREAD_BADGES_POLL_INTERVAL_MS + 1);
        expect(axios.get).toHaveBeenCalledTimes(1);

        axios.get.mockResolvedValue({ data: { chat: 3, notifications: 0 } });
        setVisibility('visible');
        await flushPromises();

        expect(axios.get).toHaveBeenCalledTimes(2);
        expect(chatBadge.textContent).toBe('3');
    });

    it('does not ask again when the tab becomes visible right after a fetch', async () => {
        mountBadge('chat-nav-unread-badge');
        axios.get.mockResolvedValue({ data: { chat: 1, notifications: 0 } });
        badges.initUnreadBadges();
        await flushPromises();

        setVisibility('hidden');
        setVisibility('visible');

        expect(axios.get).toHaveBeenCalledTimes(1);
    });

    it('bumps the chat count live and never shows a negative number', () => {
        const chatBadge = mountBadge('chat-nav-unread-badge');
        axios.get.mockReturnValue(new Promise(() => {}));
        badges.initUnreadBadges();

        window.bumpChatUnreadBadge();
        window.bumpChatUnreadBadge();
        expect(chatBadge.textContent).toBe('2');

        window.bumpChatUnreadBadge(-5);
        expect(chatBadge.textContent).toBe('');
        expect(chatBadge.classList.contains('d-none')).toBe(true);
    });
});

describe('local updates of the notifications badge', () => {
    it('decrements the count and the cache, but not below zero', () => {
        const badge = mountBadge('notifications-unread-badge');
        badges.renderUnreadBadge(badge, 1);

        badges.decrementUnreadBadge();
        expect(badge.textContent).toBe('');
        expect(cachedCount()).toBe(0);

        badges.decrementUnreadBadge();
        expect(cachedCount()).toBe(0);
    });

    it('syncs the count computed by the page into the badge and the cache', () => {
        const badge = mountBadge('notifications-unread-badge');

        badges.syncUnreadNotificationsBadge(8);

        expect(badge.textContent).toBe('8');
        expect(cachedCount()).toBe(8);
    });
});
