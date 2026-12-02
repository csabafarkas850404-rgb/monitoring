import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('axios', () => ({ default: { get: vi.fn() } }));

/**
 * A böngésző WebSocket-jének dublőre: a teszt maga "nyitja meg", küld rajta
 * üzenetet a szerver nevében, és zárja le.
 */
class FakeWebSocket {
    static CONNECTING = 0;

    static OPEN = 1;

    static CLOSED = 3;

    static instances = [];

    constructor(url) {
        this.url = url;
        this.readyState = FakeWebSocket.CONNECTING;
        this.sent = [];
        this.listeners = {};
        FakeWebSocket.instances.push(this);
    }

    addEventListener(type, listener) {
        (this.listeners[type] ??= []).push(listener);
    }

    emit(type, event = {}) {
        for (const listener of this.listeners[type] ?? []) {
            listener(event);
        }
    }

    send(data) {
        this.sent.push(JSON.parse(data));
    }

    close() {
        this.readyState = FakeWebSocket.CLOSED;
        this.emit('close');
    }

    serverOpens() {
        this.readyState = FakeWebSocket.OPEN;
        this.emit('open');
    }

    serverSends(message) {
        this.emit('message', { data: JSON.stringify(message) });
    }
}

const TOKEN_URL = '/chat/realtime-token';

/** A token-kérés (axios) és a következő mikrotaszkok lefutásának megvárása. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

let realtime;
let axios;

/**
 * A realtime.js modul-szintű szingleton - minden teszt friss példányt kap.
 */
async function loadRealtime() {
    vi.resetModules();
    axios = (await import('axios')).default;
    realtime = await import('../../resources/js/realtime.js');
}

/** Kapcsolódás egy fő oldalon, a token-kéréssel együtt. */
async function connectOn(path, { userId = 5 } = {}) {
    window.history.pushState({}, '', path);
    axios.get.mockResolvedValue({ data: { ws_url: 'wss://node.test/ws', token: 'signed-token' } });
    realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId });
    await flush();

    return FakeWebSocket.instances.at(-1);
}

/** A booker-node a kapcsolódás után presence-pillanatképet küld - ettől él a kapcsolat. */
async function connectedSocket() {
    const socket = await connectOn('/chat');
    socket.serverOpens();
    socket.serverSends({ type: 'presence_snapshot', statuses: {} });

    return socket;
}

beforeEach(async () => {
    FakeWebSocket.instances = [];
    vi.stubGlobal('WebSocket', FakeWebSocket);
    window.setPresenceHeartbeatActive = vi.fn();
    window.setUnreadBadgesPollActive = vi.fn();
    window.bumpChatUnreadBadge = vi.fn();
    window.showNotificationToast = vi.fn();
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    // A jitter középértéke: az újracsatlakozás pontosan az alap-várakozás
    // (5 mp) után, a pollozásra váltás 7,5 mp után indul - a jittert külön
    // tesztek ellenőrzik más értékekkel.
    vi.spyOn(Math, 'random').mockReturnValue(0.5);
    await loadRealtime();
});

afterEach(() => {
    realtime.disconnect();
    vi.useRealTimers();
});

describe('connecting', () => {
    it('opens the websocket with the user id and the signed token on a main page', async () => {
        const socket = await connectOn('/chat', { userId: 42 });

        expect(axios.get).toHaveBeenCalledWith(TOKEN_URL);
        const url = new URL(socket.url);
        expect(url.origin + url.pathname).toBe('wss://node.test/ws');
        expect(url.searchParams.get('user_id')).toBe('42');
        expect(url.searchParams.get('token')).toBe('signed-token');
    });

    it.each(['/home', '/discover', '/matches', '/chat/'])('connects on %s', async (path) => {
        await connectOn(path);

        expect(FakeWebSocket.instances).toHaveLength(1);
    });

    it('does not connect outside the main pages', async () => {
        await connectOn('/account');

        expect(axios.get).not.toHaveBeenCalled();
        expect(FakeWebSocket.instances).toHaveLength(0);
    });

    it('disconnects when navigating to a page outside the main ones', async () => {
        const socket = await connectedSocket();
        window.history.pushState({}, '', '/account');

        realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId: 5 });

        expect(socket.readyState).toBe(FakeWebSocket.CLOSED);
    });

    it('keeps the existing connection when moving between main pages', async () => {
        await connectedSocket();
        window.history.pushState({}, '', '/matches');

        realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId: 5 });

        expect(FakeWebSocket.instances).toHaveLength(1);
        expect(axios.get).toHaveBeenCalledTimes(1);
    });
});

describe('without the realtime layer', () => {
    it('switches to heartbeat and badge polling and retries when the token cannot be fetched', async () => {
        vi.useFakeTimers();
        window.history.pushState({}, '', '/chat');
        axios.get.mockRejectedValue(new Error('503'));

        realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId: 5 });
        await vi.advanceTimersByTimeAsync(5000);

        expect(axios.get).toHaveBeenCalledTimes(2);

        // A pollozásra váltás 0-45 mp között szórva indul (Math.random 0.5 -> 22,5 mp).
        await vi.advanceTimersByTimeAsync(17500);

        expect(window.setPresenceHeartbeatActive).toHaveBeenCalledWith(true);
        expect(window.setUnreadBadgesPollActive).toHaveBeenCalledWith(true);
    });

    /**
     * Regresszió: a markDisconnected() csak egy MEGLÉVŐ kapcsolat
     * megszakadásakor szól - egy eleve kapcsolat nélküli oldalon a chat
     * pollozásos fallbackje így sosem indult el.
     */
    it('tells a listener registered without a live connection that the layer is disconnected', () => {
        const listener = vi.fn();

        realtime.setMessageListener(listener);

        expect(listener).toHaveBeenCalledWith({ type: '__realtime_disconnected' });
    });

    it('tells a listener registered while still connecting that the layer is disconnected', async () => {
        await connectOn('/chat');
        const listener = vi.fn();

        realtime.setMessageListener(listener);

        expect(listener).toHaveBeenCalledWith({ type: '__realtime_disconnected' });
    });
});

describe('with a live connection', () => {
    it('pauses the heartbeat and badge polling once the node reports presence', async () => {
        await connectedSocket();

        expect(window.setPresenceHeartbeatActive).toHaveBeenLastCalledWith(false);
        expect(window.setUnreadBadgesPollActive).toHaveBeenLastCalledWith(false);
    });

    it('calls the open handler of a listener registered on an already open connection', async () => {
        const socket = await connectedSocket();
        const listener = vi.fn();
        const onOpen = vi.fn();

        realtime.setMessageListener(listener, onOpen);

        expect(onOpen).toHaveBeenCalledWith(socket);
        expect(listener).not.toHaveBeenCalled();
    });

    it('passes the messages to the registered listener', async () => {
        const socket = await connectedSocket();
        const listener = vi.fn();
        realtime.setMessageListener(listener);

        socket.serverSends({ type: 'new_message', match_id: 'm1' });

        expect(listener).toHaveBeenCalledWith({ type: 'new_message', match_id: 'm1' });
        expect(window.bumpChatUnreadBadge).not.toHaveBeenCalled();
    });

    it('bumps the navbar badge for a new message when no chat page is listening', async () => {
        const socket = await connectedSocket();

        socket.serverSends({ type: 'new_message', match_id: 'm1' });

        expect(window.bumpChatUnreadBadge).toHaveBeenCalledTimes(1);
    });

    it('stops passing messages after the listener is cleared', async () => {
        const socket = await connectedSocket();
        const listener = vi.fn();
        realtime.setMessageListener(listener);
        realtime.clearMessageListener();

        socket.serverSends({ type: 'new_message', match_id: 'm1' });

        expect(listener).not.toHaveBeenCalled();
        expect(window.bumpChatUnreadBadge).toHaveBeenCalledTimes(1);
    });

    it('shows a toast for a realtime notification', async () => {
        const socket = await connectedSocket();

        socket.serverSends({ type: 'notification', title: 'Új match', body: 'Anna is kedvel', url: '/matches' });

        expect(window.showNotificationToast).toHaveBeenCalledWith('Új match', 'Anna is kedvel', '/matches');
    });

    it('ignores a message that is not valid JSON', async () => {
        const socket = await connectedSocket();
        const listener = vi.fn();
        realtime.setMessageListener(listener);

        socket.emit('message', { data: 'nem json' });

        expect(listener).not.toHaveBeenCalled();
    });

    it('sends only through an open connection', async () => {
        const socket = await connectOn('/chat');

        realtime.send({ type: 'subscribe_presence', user_ids: [1] });
        socket.serverOpens();
        realtime.send({ type: 'subscribe_presence', user_ids: [2] });

        expect(socket.sent).toEqual([{ type: 'subscribe_presence', user_ids: [2] }]);
    });

    it('tells the listener when the connection drops and reconnects', async () => {
        const socket = await connectedSocket();
        const listener = vi.fn();
        realtime.setMessageListener(listener);
        vi.useFakeTimers();

        socket.close();

        expect(listener).toHaveBeenCalledWith({ type: '__realtime_disconnected' });

        await vi.advanceTimersByTimeAsync(5000);

        expect(axios.get).toHaveBeenCalledTimes(2);
        expect(FakeWebSocket.instances).toHaveLength(2);

        await vi.advanceTimersByTimeAsync(17500);

        expect(window.setPresenceHeartbeatActive).toHaveBeenLastCalledWith(true);
    });
});

/** Token-válasz a megadott lejárattal (a hamis óra szerinti most + ms). */
function tokenExpiringIn(milliseconds, token = 'signed-token') {
    return { data: { ws_url: 'wss://node.test/ws', token, expires_at: new Date(Date.now() + milliseconds).toISOString() } };
}

describe('when the booker-node restarts', () => {
    it.each([
        [0, 2500],
        [0.99, 7450],
    ])('spreads the reconnect of a dropped connection over 50-150%% of the backoff (random %s)', async (random, delay) => {
        const socket = await connectedSocket();
        vi.useFakeTimers();
        Math.random.mockReturnValue(random);

        socket.close();
        await vi.advanceTimersByTimeAsync(delay - 1);

        expect(FakeWebSocket.instances).toHaveLength(1);

        await vi.advanceTimersByTimeAsync(1);

        expect(FakeWebSocket.instances).toHaveLength(2);
    });

    it('reuses a still valid token instead of asking the server for a new one', async () => {
        vi.useFakeTimers();
        window.history.pushState({}, '', '/chat');
        axios.get.mockResolvedValue(tokenExpiringIn(5 * 60 * 1000));
        realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId: 5 });
        await vi.advanceTimersByTimeAsync(0);
        FakeWebSocket.instances[0].serverOpens();

        FakeWebSocket.instances[0].close();
        await vi.advanceTimersByTimeAsync(5000);

        expect(axios.get).toHaveBeenCalledTimes(1);
        expect(new URL(FakeWebSocket.instances[1].url).searchParams.get('token')).toBe('signed-token');
    });

    it('asks for a new token when the cached one is about to expire', async () => {
        vi.useFakeTimers();
        window.history.pushState({}, '', '/chat');
        axios.get.mockResolvedValue(tokenExpiringIn(20 * 1000));
        realtime.syncForCurrentPage({ realtimeTokenUrl: TOKEN_URL, userId: 5 });
        await vi.advanceTimersByTimeAsync(0);

        FakeWebSocket.instances[0].close();
        await vi.advanceTimersByTimeAsync(5000);

        expect(axios.get).toHaveBeenCalledTimes(2);
    });

    it('does not switch to polling when the connection is back before the fallback delay', async () => {
        const socket = await connectedSocket();
        vi.useFakeTimers();
        window.setPresenceHeartbeatActive.mockClear();

        socket.close();
        await vi.advanceTimersByTimeAsync(5000);
        FakeWebSocket.instances[1].serverOpens();
        FakeWebSocket.instances[1].serverSends({ type: 'presence_snapshot', statuses: {} });
        await vi.advanceTimersByTimeAsync(45000);

        expect(window.setPresenceHeartbeatActive).not.toHaveBeenCalledWith(true);
    });
});
