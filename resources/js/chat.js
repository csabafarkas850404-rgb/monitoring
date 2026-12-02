// resources/js/chat.js
//
// A chat aloldal (resources/views/chat/index.blade.php) kliens oldali
// logikája: matchek betöltése (GET /chat/overview), üzenetek küldése/
// olvasása a meglévő JSON API-n (/admin/docs/chat 1.3), valamint kapcsolódás a
// booker-node real-time réteghez ("új üzenet" push + online-státusz) egy a
// GET /chat/realtime-token végponton kapott, aláírt tokennel.
//
// A matchek/üzenetek betöltése és az üzenetküldés a fenti JSON API-n mindig
// működik, függetlenül attól, hogy a booker-node fut-e. Ha a real-time réteg
// nem elérhető (vagy megszakad), csak az online-státusz (presence) esik ki,
// az új üzenetekről pedig egy pollozásos fallback értesít (lásd
// startFallbackPolling()) - a real-time push kizárólag ennek a felgyorsítására
// szolgál, amikor elérhető.

import axios from 'axios';
import './axios-requested-with.js';
import { Modal } from 'bootstrap';
import { isPushConfigured, enablePushNotifications } from './push.js';
import { paintAvatarContent } from './avatar-utils.js';
import { buildUrl } from './url-utils.js';
import { errorMessage } from './http-errors.js';
import { wireReportForm } from './report-form.js';
import * as realtime from './realtime.js';
import { onPageLoad } from './turbo-page-init.js';


const EMOJIS = ['😀', '😂', '😍', '😊', '😉', '😘', '😎', '🤔', '😅', '😢', '😡', '😴', '👍', '👎', '🙏', '👏', '🔥', '❤️', '💔', '🎉', '✨', '💯', '🤝', '😴'];

function initEl(root, id) {
    return root.querySelector(`#${id}`);
}

/**
 * Álló tájolású mobilon (lásd resources/sass/chat.scss @media
 * (orientation: portrait) blokkja) a #chat-app alapból pontosan a képernyő
 * aljáig ér (flex:1-gyel kitöltve a navbar+cím utáni maradék helyet, a
 * #app-on lévő fix height: 100dvh-nak köszönhetően). Ez a függvény a
 * #chat-app-ot EZEN FELÜL a .navbar.app-navbar (felső navigációs sáv)
 * magasságával is megnöveli.
 *
 * FONTOS: NEM közvetlenül a #chat-app-on állítjuk be a nagyobb magasságot -
 * az a #main-content Bootstrap .flex-shrink-0-jal felülírt, de MÉGIS
 * flex-shrink:1-es lánc miatt (lásd a fenti @media (orientation: portrait)
 * blokk kommentjét) azonnal vissza is zsugorodna a #app fix 100dvh-jába,
 * mert a #chat-app-ot körülvevő #main-content/.chat-page-container maga is
 * csak addig nő, ameddig a #app engedi. Ehelyett magán a #app-on növeljük
 * meg a "height: 100dvh"-t "calc(100dvh + navbar-magasság)"-ra - ez
 * VALÓDI, extra helyet ad a teljes flex-láncnak, amit a #chat-app (az
 * egyetlen flex:1-es elem ebben a láncban) automatikusan felvesz, negatív
 * szabad hely (és ezzel zsugorodás) nélkül.
 */
function growChatAppByHeaderHeight() {
    const appRoot = document.getElementById('app');
    const navbar = document.querySelector('.navbar.app-navbar');

    if (!appRoot || !navbar) {
        return;
    }

    const isPortraitMobile = () => window.matchMedia('(max-width: 767px)').matches
        && window.matchMedia('(orientation: portrait)').matches;

    appRoot.style.height = '';

    if (!isPortraitMobile()) {
        return;
    }

    const navbarHeight = Math.round(navbar.getBoundingClientRect().height);
    appRoot.style.height = `calc(100dvh + ${navbarHeight}px)`;
}

// turbo:load (NEM DOMContentLoaded) - a Turbo Drive-val hajtott navigáció
// (lásd resources/js/app.js turbo importja) alatt a /chat oldal többször is
// "megnyílhat" újraoldalbetöltés nélkül (pl. matches -> chat -> discover ->
// chat), a turbo:load viszont minden egyes ilyen látogatáson (ÉS a kezdeti
// oldalbetöltésen is) lefut, tehát ez adja vissza a korábbi DOMContentLoaded
// "egyszer fut le" viselkedését az ELSŐ látogatásra, de a későbbiekre is
// helyesen újrainicializál. Az indítást az onPageLoad() végzi (lásd
// resources/js/turbo-page-init.js): az első Turbo-navigációnál is lefut, amikor a
// modul a turbo:load után töltődik be. Az itt létrejövő zárványok (matches, presence,
// conversationState stb.) minden mountoláskor frissek - a websocket-
// kapcsolatot MÁR NEM ez a fájl birtokolja (lásd resources/js/realtime.js),
// csak feliratkozik rá, ezért navigáció közben nem szakad meg.
onPageLoad('chat-app', (root) => {

    const currentUserId = Number(root.dataset.currentUserId);
    const i18n = {
        noNewMatches: root.dataset.i18nNoNewMatches,
        senderYouPrefix: root.dataset.i18nSenderYouPrefix,
        messagesExpiredPreview: root.dataset.i18nMessagesExpiredPreview,
        startConversationHint: root.dataset.i18nStartConversationHint,
        online: root.dataset.i18nOnline,
        offline: root.dataset.i18nOffline,
        sendMessageFailed: root.dataset.i18nSendMessageFailed,
        loadConversationFailed: root.dataset.i18nLoadConversationFailed,
        blockConfirm: root.dataset.i18nBlockConfirm,
        blockFailed: root.dataset.i18nBlockFailed,
        reportSuccess: root.dataset.i18nReportSuccess,
        reportFailed: root.dataset.i18nReportFailed,
        pushDenied: root.dataset.i18nPushDenied,
    };
    const urls = {
        overview: root.dataset.overviewUrl,
        realtimeToken: root.dataset.realtimeTokenUrl,
        messages: root.dataset.messagesUrlTemplate,
        send: root.dataset.sendUrlTemplate,
        read: root.dataset.readUrlTemplate,
        block: root.dataset.blockUrlTemplate,
        report: root.dataset.reportUrlTemplate,
    };

    const els = {
        topbar: initEl(root, 'chat-topbar'),
        sidebar: initEl(root, 'chat-sidebar'),
        mainHeader: initEl(root, 'chat-main-header'),
        mainAvatar: initEl(root, 'chat-main-avatar'),
        mainName: initEl(root, 'chat-main-name'),
        mainStatus: initEl(root, 'chat-main-status'),
        placeholder: initEl(root, 'chat-main-placeholder'),
        history: initEl(root, 'chat-history'),
        composer: initEl(root, 'chat-composer'),
        input: initEl(root, 'chat-input'),
        emojiToggle: initEl(root, 'chat-emoji-toggle'),
        emojiPicker: initEl(root, 'chat-emoji-picker'),
        blockBtn: initEl(root, 'chat-block-btn'),
        backBtn: initEl(root, 'chat-back-btn'),
    };

    // A jelentő modal is a #chat-app-on KÍVÜL van (lásd chat/index.blade.php)
    // - ezt nem a fenti (root-on belüli) initEl()-lel, hanem közvetlenül
    // document-ből olvassuk ki.
    const reportModalEl = document.getElementById('chat-report-modal');
    const reportForm = document.getElementById('chat-report-form');
    const reportReasonSelect = document.getElementById('chat-report-reason');
    const reportDescriptionInput = document.getElementById('chat-report-description');
    const reportModal = reportModalEl ? new Modal(reportModalEl) : null;

    /** @type {Map<number, object>} user_id -> overview entry (+ local UI state) */
    const matches = new Map();
    const presence = new Map();
    let activeUserId = null;

    /**
     * A jelenleg nyitott beszélgetés lapozási állapota - szándékosan NEM a
     * `matches` Map-beli entry `ui` mezőjén tárolva, mert azt a
     * loadOverview()/onIncomingMessage() felülírja (lásd ott) - csak egy
     * beszélgetés lehet nyitva egyszerre, ezért egy önálló, a
     * openConversation()-nél mindig újrainduló állapot elég.
     */
    let conversationState = createEmptyConversationState();

    function createEmptyConversationState() {
        return {
            /** a legrégebbi jelenleg betöltött üzenet id-ja (DynamoMessage sort_key) - ez a "load older" cursor */
            oldestId: null,
            /** a legújabb jelenleg megjelenített üzenet id-ja - ez az új üzenetek "after" cursora (lásd syncActiveConversation()) */
            newestId: null,
            /** van-e még ennél korábbi üzenet (szerver oldali has_more) */
            hasMore: false,
            /** fut-e már egy "load older" kérés - ne induljon el kétszer párhuzamosan */
            loadingOlder: false,
            /** a már megjelenített üzenetek id-jai - a bejövő real-time frissítés ez alapján dönti el, mi az, ami ténylegesen új */
            loadedIds: new Set(),
        };
    }

    // Igaz, amíg a booker-node websocket kapcsolat él és presence-snapshotot
    // is kaptunk rajta - amíg nem (pl. a booker-node leállt), a
    // presenceState() mindig 'unknown'-t ad vissza, hogy se hamis "Online",
    // se hamis "Offline" ne jelenjen meg.
    let realtimeConnected = false;

    // ---------- helpers ----------

    function formatBubbleTime(iso) {
        const d = new Date(iso);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    function formatListTime(iso) {
        const d = new Date(iso);
        const now = new Date();
        if (d.toDateString() === now.toDateString()) {
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
        return d.toLocaleDateString([], { month: '2-digit', day: '2-digit' });
    }

    /** 'online' | 'offline' | 'unknown' - lásd a realtimeConnected megjegyzését. */
    function presenceState(userId) {
        if (!realtimeConnected || !presence.has(userId)) return 'unknown';
        return presence.get(userId) ? 'online' : 'offline';
    }

    function sortedSidebarIds() {
        return [...matches.values()]
            .filter((m) => m.ui.inSidebar)
            .sort((a, b) => {
                const at = a.last_message ? new Date(a.last_message.created_at).getTime() : 0;
                const bt = b.last_message ? new Date(b.last_message.created_at).getTime() : 0;
                return bt - at;
            })
            .map((m) => m.user_id);
    }

    function sortedTopbarIds() {
        return [...matches.values()]
            .filter((m) => !m.ui.inSidebar)
            .sort((a, b) => {
                const aOnline = presenceState(a.user_id) === 'online' ? 1 : 0;
                const bOnline = presenceState(b.user_id) === 'online' ? 1 : 0;
                return bOnline - aOnline;
            })
            .map((m) => m.user_id);
    }

    // ---------- rendering ----------

    function paintAvatar(el, { user_id: userId, name, avatar_url: avatarUrl }, { size = '', state = 'unknown' } = {}) {
        el.className = `chat-avatar ${size ? `chat-avatar--${size}` : ''} ${state === 'online' ? 'chat-avatar--online' : ''}`.trim();
        el.innerHTML = '';

        paintAvatarContent(el, { avatarUrl, userId, name }, { imgClassName: 'chat-avatar__img' });

        const dot = document.createElement('span');
        dot.className = `chat-avatar__dot chat-avatar__dot--${state}`;
        el.appendChild(dot);
        return el;
    }

    function renderAvatar(match, opts) {
        return paintAvatar(document.createElement('div'), match, opts);
    }

    function renderTopbar() {
        const ids = sortedTopbarIds();
        els.topbar.innerHTML = '';

        if (ids.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'chat-topbar__empty';
            empty.textContent = i18n.noNewMatches;
            els.topbar.appendChild(empty);
            return;
        }

        for (const userId of ids) {
            const match = matches.get(userId);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'chat-avatar-btn';
            btn.appendChild(renderAvatar(match, { state: presenceState(userId) }));
            const label = document.createElement('span');
            label.className = 'chat-avatar__name';
            label.textContent = match.name;
            btn.appendChild(label);
            btn.addEventListener('click', () => moveToSidebarAndOpen(userId));
            els.topbar.appendChild(btn);
        }
    }

    function renderSidebar() {
        const ids = sortedSidebarIds();
        els.sidebar.innerHTML = '';

        for (const userId of ids) {
            const match = matches.get(userId);
            const item = document.createElement('button');
            item.type = 'button';
            item.className = `chat-conversation-item ${userId === activeUserId ? 'is-active' : ''}`.trim();

            item.appendChild(renderAvatar(match, { size: 'sm', state: presenceState(userId) }));

            const body = document.createElement('div');
            body.className = 'chat-conversation-item__body';

            const top = document.createElement('div');
            top.className = 'chat-conversation-item__top';
            const name = document.createElement('span');
            name.className = 'chat-conversation-item__name';
            name.textContent = match.name;
            top.appendChild(name);

            if (match.last_message) {
                const time = document.createElement('span');
                time.className = 'chat-conversation-item__time';
                time.textContent = formatListTime(match.last_message.created_at);
                top.appendChild(time);
            }
            body.appendChild(top);

            const preview = document.createElement('div');
            // expired: az utolsó üzenet lejárt (TTL) - a szerver a szövegét már
            // nem küldi le (lásd MatchesService::getMatchesForUserWithDetails()),
            // és olvasatlanként sem jelöljük, hiszen már nem nyitható meg.
            const isExpired = Boolean(match.last_message?.expired);
            const isUnread = match.last_message && !isExpired && !match.last_message.read && match.last_message.sender_id !== currentUserId;
            preview.className = `chat-conversation-item__preview ${isUnread ? 'is-unread' : ''}`.trim();
            if (!match.last_message) {
                preview.textContent = i18n.startConversationHint;
            } else if (isExpired) {
                preview.textContent = i18n.messagesExpiredPreview;
            } else {
                preview.textContent = `${match.last_message.sender_id === currentUserId ? i18n.senderYouPrefix : ''}${match.last_message.body}`;
            }
            body.appendChild(preview);

            item.appendChild(body);

            if (isUnread) {
                const badge = document.createElement('span');
                badge.className = 'chat-unread-badge';
                badge.textContent = '●';
                item.appendChild(badge);
            }

            item.addEventListener('click', () => openConversation(userId));
            els.sidebar.appendChild(item);
        }
    }

    function renderMainHeader() {
        if (!activeUserId) {
            els.mainHeader.classList.add('d-none');
            return;
        }
        const match = matches.get(activeUserId);
        const state = presenceState(activeUserId);
        els.mainHeader.classList.remove('d-none');
        paintAvatar(els.mainAvatar, match, { size: 'sm', state });
        els.mainName.textContent = match.name;
        els.mainStatus.textContent = state === 'online' ? i18n.online : state === 'offline' ? i18n.offline : '';
    }

    function buildBubbleRow(message) {
        const row = document.createElement('div');
        row.className = `chat-bubble-row ${message.sender_id === currentUserId ? 'is-own' : ''}`.trim();
        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble';
        bubble.textContent = message.body;
        const time = document.createElement('span');
        time.className = 'chat-bubble__time';
        time.textContent = formatBubbleTime(message.created_at);
        bubble.appendChild(time);
        row.appendChild(bubble);
        return row;
    }

    function renderMessages(messages) {
        els.history.innerHTML = '';
        for (const message of messages) {
            els.history.appendChild(buildBubbleRow(message));
        }
        els.history.scrollTop = els.history.scrollHeight;
    }

    function prependMessages(messages) {
        const previousScrollHeight = els.history.scrollHeight;
        const previousScrollTop = els.history.scrollTop;

        const fragment = document.createDocumentFragment();
        for (const message of messages) {
            fragment.appendChild(buildBubbleRow(message));
        }
        els.history.insertBefore(fragment, els.history.firstChild);

        // Görgetési pozíció megtartása - enélkül a lista tetejére beillesztett
        // régebbi üzenetek "elrántanák" a nézetet, mintha a user visszaugrott
        // volna a beszélgetés legelejére.
        els.history.scrollTop = els.history.scrollHeight - previousScrollHeight + previousScrollTop;
    }

    function appendMessage(message) {
        els.history.appendChild(buildBubbleRow(message));
        els.history.scrollTop = els.history.scrollHeight;
    }

    function trackLoadedMessages(messages) {
        for (const message of messages) {
            conversationState.loadedIds.add(message.id);
        }
        if (messages.length > 0) {
            conversationState.oldestId = messages[0].id;
            advanceNewestId(messages);
        }
    }

    /**
     * Az id-k (sort_key: zero-padded epoch millisec + '#' + uuid) stringként
     * is időrendben rendezhetők - egy korábbi lap ("load older") betöltése
     * így nem viszi vissza a cursort.
     */
    function advanceNewestId(messages) {
        for (const message of messages) {
            if (conversationState.newestId === null || message.id > conversationState.newestId) {
                conversationState.newestId = message.id;
            }
        }
    }

    // ---------- actions ----------

    /**
     * A navbar sitewide chat-badge (resources/js/unread-badges.js initUnreadBadges())
     * élő csökkentése, amikor EZEN az oldalon (nem egy következő
     * oldalbetöltéskor) jelölünk olvasottá üzenete(ke)t - lásd az
     * ChatController::markRead() válaszában kapott `marked_read` darabszámot
     * a hívási helyeken. A window.bumpChatUnreadBadge negatív delta-val hív
     * (0-ra clampelve, ahol renderUnreadBadge() már el is rejti a badge-et).
     */
    function decrementNavBadge(markedReadCount) {
        if (markedReadCount > 0 && typeof window.bumpChatUnreadBadge === 'function') {
            window.bumpChatUnreadBadge(-markedReadCount);
        }
    }

    function moveToSidebarAndOpen(userId) {
        const match = matches.get(userId);
        match.ui.inSidebar = true;
        openConversation(userId);
    }

    async function openConversation(userId) {
        activeUserId = userId;
        const match = matches.get(userId);
        match.ui.inSidebar = true;

        els.placeholder.classList.add('d-none');
        els.history.classList.remove('d-none');
        els.composer.classList.remove('d-none');
        // Mobil nézetben ettől tűnik el a topbar+sidebar és jelenik meg
        // teljes szélességben a chat-main (lásd chat.scss @media blokkját) -
        // desktopon nincs hatása, ott a grid mindig mindhárom területet mutatja.
        root.classList.add('chat-app--conversation-open');
        renderMainHeader();
        renderTopbar();
        renderSidebar();
        els.input.focus();

        conversationState = createEmptyConversationState();

        try {
            const { data } = await axios.get(buildUrl(urls.messages, userId));
            renderMessages(data.messages);
            conversationState.hasMore = data.has_more;
            trackLoadedMessages(data.messages);

            if (data.messages.some((m) => !m.read && m.sender_id === userId)) {
                const { data: readData } = await axios.post(buildUrl(urls.read, userId));
                decrementNavBadge(readData.marked_read);
                if (match.last_message) {
                    match.last_message.read = true;
                }
                renderSidebar();
            }
        } catch (e) {
            console.error('Nem sikerült betölteni a beszélgetést', e);
            // Hang nélkül egy üres beszélgetés-ablak maradna, és a user azt hinné, hogy nincs még üzenet.
            alert(errorMessage(e, i18n.loadConversationFailed));
        }
    }

    /**
     * Korábbi üzenetek betöltése, amikor a user felfelé görget a nyitott
     * beszélgetésben - lásd a "chat-history" scroll listenert lentebb és
     * ChatService::getConversation() "before" cursor logikáját.
     */
    async function loadOlderMessages() {
        if (!activeUserId || !conversationState.hasMore || conversationState.loadingOlder || !conversationState.oldestId) {
            return;
        }

        conversationState.loadingOlder = true;

        try {
            const { data } = await axios.get(buildUrl(urls.messages, activeUserId), {
                params: { before: conversationState.oldestId },
            });

            if (data.messages.length > 0) {
                prependMessages(data.messages);
                trackLoadedMessages(data.messages);
            }
            conversationState.hasMore = data.has_more;
        } catch (e) {
            console.error('Nem sikerült betölteni a korábbi üzeneteket', e);
        } finally {
            conversationState.loadingOlder = false;
        }
    }

    /**
     * Az új üzenetek (lásd syncActiveConversation()) hozzáfűzése a nyitott
     * beszélgetéshez. Ha a user időközben felfelé görgetve korábbi üzeneteket
     * is betöltött (loadOlderMessages()), ezeket nem szabad elveszíteni -
     * ezért itt NEM renderMessages()-szel teljesen lecseréljük a listát,
     * hanem csak a ténylegesen ÚJ (még nem ismert id-jű) üzeneteket fűzzük a
     * lista végéhez.
     */
    function mergeIncomingMessages(messages) {
        if (conversationState.oldestId === null) {
            // Még nincs semmi betöltve (elvileg nem fordulhat elő, amíg a
            // beszélgetés nyitva van) - essünk vissza a teljes renderelésre.
            renderMessages(messages);
            trackLoadedMessages(messages);
            return;
        }

        const newOnes = messages.filter((message) => !conversationState.loadedIds.has(message.id));
        if (newOnes.length === 0) return;

        for (const message of newOnes) {
            els.history.appendChild(buildBubbleRow(message));
            conversationState.loadedIds.add(message.id);
        }
        advanceNewestId(newOnes);
        els.history.scrollTop = els.history.scrollHeight;
    }

    // Igaz, ha az üzenet elment (vagy nem is volt mit küldeni); hamis, ha a küldés elbukott -
    // ilyenkor a hívó visszaadja a beírt szöveget a mezőbe.
    async function sendMessage(body) {
        if (!activeUserId || !body.trim()) return true;
        const match = matches.get(activeUserId);

        try {
            const { data } = await axios.post(buildUrl(urls.send, activeUserId), { body });
            appendMessage(data.message);
            conversationState.loadedIds.add(data.message.id);
            if (conversationState.oldestId === null) {
                conversationState.oldestId = data.message.id;
            }
            advanceNewestId([data.message]);

            match.has_conversation = true;
            match.ui.inSidebar = true;
            match.last_message = {
                id: data.message.id,
                body: data.message.body,
                sender_id: data.message.sender_id,
                created_at: data.message.created_at,
                read: true,
            };
            renderTopbar();
            renderSidebar();

            return true;
        } catch (e) {
            console.error('Nem sikerült elküldeni az üzenetet', e);
            alert(errorMessage(e, i18n.sendMessageFailed));

            return false;
        }
    }

    // ---------- letiltás / bejelentés ----------

    /**
     * A nyitott beszélgetés partnerének letiltása - a szerver (lásd
     * UserSafetyService::block()) ezzel egyúttal a köztük lévő matchet is
     * törli, ezért itt is eltávolítjuk a usert a matches Map-ből és
     * visszaállunk az "üres" nézetre, mintha a match sosem létezett volna.
     */
    async function blockActiveConversation() {
        if (!activeUserId) return;
        const match = matches.get(activeUserId);
        const name = match ? match.name : '';

        if (!confirm(i18n.blockConfirm.replace(':name', name))) {
            return;
        }

        try {
            await axios.post(buildUrl(urls.block, activeUserId));

            matches.delete(activeUserId);
            activeUserId = null;

            els.mainHeader.classList.add('d-none');
            els.history.classList.add('d-none');
            els.composer.classList.add('d-none');
            els.placeholder.classList.remove('d-none');
            root.classList.remove('chat-app--conversation-open');

            renderTopbar();
            renderSidebar();
        } catch (e) {
            console.error('Nem sikerült letiltani a felhasználót', e);
            alert(errorMessage(e, i18n.blockFailed));
        }
    }

    wireReportForm({
        form: reportForm,
        reasonSelect: reportReasonSelect,
        descriptionInput: reportDescriptionInput,
        reportUrlTemplate: urls.report,
        getTargetUserId: () => activeUserId,
        i18n,
        modal: reportModal,
    });

    els.blockBtn?.addEventListener('click', blockActiveConversation);

    // Mobil nézetben a chat-main-ból vissza a topbar+sidebar nézetre - a
    // nyitott beszélgetést (activeUserId, conversationState) szándékosan nem
    // töröljük, hogy egy újbóli megnyitáskor ne kelljen újra lekérdezni.
    els.backBtn?.addEventListener('click', () => {
        root.classList.remove('chat-app--conversation-open');
    });

    // ---------- emoji picker ----------

    function buildEmojiPicker() {
        els.emojiPicker.innerHTML = '';
        for (const emoji of EMOJIS) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = emoji;
            btn.addEventListener('click', () => {
                insertAtCursor(els.input, emoji);
                els.emojiPicker.classList.add('d-none');
                els.input.focus();
            });
            els.emojiPicker.appendChild(btn);
        }
    }

    function insertAtCursor(input, text) {
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? input.value.length;
        input.value = input.value.slice(0, start) + text + input.value.slice(end);
        const cursor = start + text.length;
        input.setSelectionRange(cursor, cursor);
    }

    els.emojiToggle.addEventListener('click', () => {
        els.emojiPicker.classList.toggle('d-none');
    });

    // document-re (nem a #chat-app-ra) kötött listener - Turbo Drive alatt
    // (lásd a fájl tetejéni turbo:load docblockot) ez a #chat-app-pal
    // ellentétben NEM tűnik el automatikusan oldalváltáskor, ezért a lenti
    // turbo:before-cache cleanup explicit removeEventListener()-rel bontja,
    // különben minden újbóli /chat-mountolás egy újabb, duplikált listenert
    // halmozna fel a document-en.
    function closeEmojiPickerOnOutsideClick(event) {
        if (!els.emojiPicker.contains(event.target) && event.target !== els.emojiToggle) {
            els.emojiPicker.classList.add('d-none');
        }
    }
    document.addEventListener('click', closeEmojiPickerOnOutsideClick);

    els.composer.addEventListener('submit', async (event) => {
        event.preventDefault();
        const body = els.input.value;
        els.input.value = '';

        const sent = await sendMessage(body);

        // Sikertelen küldésnél a beírt üzenet ne vesszen el (a user közben nem kezdett újat írni).
        if (!sent && els.input.value === '') {
            els.input.value = body;
        }
    });

    // A lista tetejéhez közel görgetve korábbi üzeneteket tölt be - lásd
    // loadOlderMessages(). A küszöb (80px) egy kis ráhagyás, hogy ne kelljen
    // pixelpontosan a legtetejére érni a görgetésnek.
    els.history.addEventListener('scroll', () => {
        if (els.history.scrollTop <= 80) {
            loadOlderMessages();
        }
    });

    // ---------- overview betöltése ----------

    /**
     * A matchek (és előnézeteik) teljes újratöltése - induláskor, a
     * pollozásos fallbackben, és ha egy real-time esemény egy még nem ismert
     * matchből jön (pl. az oldal betöltése után jött létre). Egy már
     * oldalsávba került beszélgetés ott marad.
     */
    async function loadOverview() {
        const { data } = await axios.get(urls.overview);

        for (const entry of data.matches) {
            const existing = matches.get(entry.user_id);
            matches.set(entry.user_id, {
                ...entry,
                ui: { inSidebar: existing ? existing.ui.inSidebar || entry.has_conversation : entry.has_conversation },
            });
        }

        renderTopbar();
        renderSidebar();
    }

    // ---------- real-time (booker-node) ----------
    //
    // A tényleges websocket-kapcsolatot MÁR NEM ez a fájl birtokolja, hanem
    // resources/js/realtime.js - a Turbo Drive-val hajtott navigáció alatt
    // (lásd resources/js/app.js) a kapcsolat a főoldal/felfedezés/chat/
    // matchek oldalak KÖZÖTT is életben marad, nem csak /chat-en belül. Ez a
    // szekció csak feliratkozik rá (setMessageListener) és a saját (chat-
    // specifikus) UI-át (beszélgetéslista, presence-pöttyök, pollozásos
    // fallback) frissíti a beérkező üzenetek alapján - a sitewide presence-
    // heartbeat/chat-badge-pollozás szüneteltetését/visszakapcsolását MÁR a
    // realtime.js végzi, központilag, minden mountolt/nem-mountolt oldalra.

    // Amíg nincs (vagy megszakadt) a booker-node kapcsolat, minden korábban
    // ismert presence-adatot eldobunk és újrarajzolunk, hogy a UI ne
    // mutasson tovább egy már nem garantáltan pontos "Online"/"Offline"
    // állapotot - helyette presenceState() 'unknown'-t ad, ami se online-t,
    // se offline-t nem állít. A matchek betöltése, a beszélgetések és az
    // üzenetküldés ettől függetlenül, sima HTTP-n továbbra is működik - csak
    // az új üzenetekről nem értesülnénk push nélkül, ezért itt indítjuk a
    // pollozásos fallbacket (lásd startFallbackPolling()).
    function markLocalDisconnected() {
        startFallbackPolling();
        if (!realtimeConnected && presence.size === 0) return;
        realtimeConnected = false;
        presence.clear();
        renderTopbar();
        renderSidebar();
        renderMainHeader();
    }

    /**
     * A booker-node real-time réteg éppen kapcsolódott/kapcsolatban van (EBBŐL
     * a mountolt chat-UI-ból nézve - lásd a fájl tetejéni docblockot, a
     * sitewide heartbeat/pollozás-kapcsolást már a realtime.js végzi) - a
     * pollozásos fallback ilyenkor felesleges (stopFallbackPolling()).
     */
    function markLocalConnected() {
        stopFallbackPolling();
        realtimeConnected = true;
    }

    /**
     * A websocket "open" eseményén (vagy ha a kapcsolat MÁR nyitva volt egy
     * korábbi oldalról öröklődve - lásd realtime.js setMessageListener())
     * fut le - a booker-node presence ma régiónként külön Redis-t feltételez,
     * egy más régióban lévő matchre sosem jönne presence-válasz, ami hamis,
     * tartós "offline"-t mutatna, ezért ezeket eleve meg sem kérdezzük (a
     * presenceState() emiatt rájuk 'unknown'-t ad).
     */
    function subscribePresenceForMatches() {
        const ids = [...matches.values()]
            .filter((match) => match.same_region !== false)
            .map((match) => match.user_id);
        if (ids.length > 0) {
            realtime.send({ type: 'subscribe_presence', user_ids: ids });
        }
    }

    function handleRealtimeMessage(msg) {
        switch (msg.type) {
            case '__realtime_disconnected':
                markLocalDisconnected();
                break;

            case 'presence_snapshot':
                markLocalConnected();
                for (const [id, online] of Object.entries(msg.statuses)) {
                    presence.set(Number(id), online);
                }
                renderTopbar();
                renderSidebar();
                renderMainHeader();
                break;

            case 'presence':
                markLocalConnected();
                presence.set(msg.user_id, msg.online);
                renderTopbar();
                renderSidebar();
                if (msg.user_id === activeUserId) renderMainHeader();
                break;

            case 'new_message':
                onIncomingMessage(msg);
                break;
        }
    }

    /**
     * Egy beszélgetés `afterId` utáni (annál újabb) üzenetei - lásd
     * ChatService::getConversation() "after" cursorát. `afterId` nélkül a
     * legutóbbi lapot adja.
     */
    async function fetchMessagesAfter(userId, afterId) {
        const { data } = await axios.get(buildUrl(urls.messages, userId), {
            params: afterId ? { after: afterId } : {},
        });
        return data;
    }

    function applyLastMessagePreview(match, message) {
        match.has_conversation = true;
        match.ui.inSidebar = true;
        match.last_message = {
            id: message.id,
            body: message.body,
            sender_id: message.sender_id,
            created_at: message.created_at,
            read: message.read,
            expired: false,
        };
    }

    /**
     * A nyitott beszélgetés frissítése: csak a legújabb megjelenített üzenet
     * UTÁNI üzeneteket kéri le (jellemzően egyetlen elemet), majd olvasottnak
     * jelöli őket. Ha egy lapnyinál több új üzenet jött (has_more), a
     * kapott lap a teljes legutóbbi lap - ilyenkor a hézag helyett azt
     * rajzoljuk újra.
     */
    async function syncActiveConversation() {
        const userId = activeUserId;
        const data = await fetchMessagesAfter(userId, conversationState.newestId);

        if (userId !== activeUserId) return; // közben másik beszélgetést nyitott meg

        if (data.has_more) {
            conversationState = createEmptyConversationState();
            conversationState.hasMore = true;
            renderMessages(data.messages);
            trackLoadedMessages(data.messages);
        } else {
            mergeIncomingMessages(data.messages);
        }

        const match = matches.get(userId);
        const newest = data.messages[data.messages.length - 1];
        if (newest) {
            applyLastMessagePreview(match, newest);
        }

        if (data.messages.some((m) => !m.read && m.sender_id === userId)) {
            const { data: readData } = await axios.post(buildUrl(urls.read, userId));
            decrementNavBadge(readData.marked_read);
            if (match.last_message) {
                match.last_message.read = true;
            }
        }
    }

    /**
     * Új üzenet (websocket "new_message" esemény). Az esemény szándékosan
     * csak azonosítókat hordoz, a szöveget nem (lásd /admin/docs/chat 3.1) - ezért
     * csak az utolsó ismert üzenet UTÁNI üzeneteket kérjük le (nyitott
     * beszélgetésnél a megjelenített, egyébként az előnézet id-ja után), és a
     * beszélgetéslistát helyben frissítjük - nem töltjük újra se a teljes
     * /chat/overview-t, se a beszélgetés teljes lapját. Ismeretlen matchnél
     * (pl. az oldal betöltése után jött létre) az overview-t töltjük újra.
     */
    async function onIncomingMessage(event) {
        const senderId = event.sender_id;

        if (senderId !== activeUserId && typeof window.bumpChatUnreadBadge === 'function') {
            // Nem az épp nyitott beszélgetésből jött az üzenet, tehát
            // ténylegesen olvasatlan marad - a push.js foreground onMessage()
            // mintáját követve itt is élőben növeljük a nav-badge-et, hogy a
            // resources/js/unread-badges.js initUnreadBadges() sitewide pollozása
            // biztonságosan szüneteltethető legyen, amíg a websocket él
            // (lásd resources/js/realtime.js markConnected() docblockja).
            window.bumpChatUnreadBadge();
        }

        const match = matches.get(senderId);

        try {
            if (!match) {
                await loadOverview();
                return;
            }

            if (senderId === activeUserId) {
                await syncActiveConversation();
            } else {
                const data = await fetchMessagesAfter(senderId, match.last_message?.id);
                const newest = data.messages[data.messages.length - 1];
                if (newest) {
                    applyLastMessagePreview(match, newest);
                }
            }
        } catch (e) {
            console.error('Nem sikerült frissíteni a beszélgetést', e);
        }

        renderTopbar();
        renderSidebar();
    }

    // ---------- pollozásos fallback (amíg a booker-node real-time réteg nem elérhető) ----------

    const FALLBACK_POLL_INTERVAL_MS = 20000;
    let pollTimer = null;
    let pollStartTimer = null;

    // Az első pollozás véletlen eltolással (0 és FALLBACK_POLL_INTERVAL_MS
    // között) indul: a booker-node kiesésekor minden nyitott chat-oldal
    // ugyanabban a pillanatban vált pollozásra - eltolás nélkül utána is
    // mind ugyanabban a másodpercben kérdezne (lásd realtime.js jitter).
    function startFallbackPolling() {
        if (pollTimer !== null || pollStartTimer !== null) return;
        pollStartTimer = setTimeout(() => {
            pollStartTimer = null;
            pollFallbackUpdate();
            pollTimer = setInterval(pollFallbackUpdate, FALLBACK_POLL_INTERVAL_MS);
        }, Math.round(Math.random() * FALLBACK_POLL_INTERVAL_MS));
    }

    function stopFallbackPolling() {
        if (pollStartTimer !== null) {
            clearTimeout(pollStartTimer);
            pollStartTimer = null;
        }
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    /**
     * A booker-node websocket push helyett időzítve frissíti a
     * beszélgetéslistát (overview) és a nyitott beszélgetést (ugyanaz az
     * "after" cursoros lekérés, mint a real-time "new_message" eseménynél,
     * lásd syncActiveConversation()) - így amíg a real-time réteg nem
     * elérhető, a beszélgetéslista és a nyitott beszélgetés is legfeljebb
     * FALLBACK_POLL_INTERVAL_MS késéssel, de frissül. A mergeIncomingMessages()
     * id alapú dedupja miatt ez akkor sem okoz duplikációt, ha időközben
     * mégis helyreáll a socket és egy "new_message" push is befut.
     */
    async function pollFallbackUpdate() {
        try {
            await loadOverview();
        } catch (e) {
            console.error('Poll: nem sikerült frissíteni a beszélgetéslistát', e);
        }

        if (!activeUserId) return;

        try {
            await syncActiveConversation();
            renderTopbar();
            renderSidebar();
        } catch (e) {
            console.error('Poll: nem sikerült frissíteni a nyitott beszélgetést', e);
        }
    }

    // ---------- push (FCM) fallback feliratkozás ----------

    const pushBtn = document.getElementById('chat-enable-push');
    const pushUnsupportedBox = document.getElementById('chat-push-unsupported');
    const pushErrorBox = document.getElementById('chat-push-error');
    // Ha a böngésző natív engedélye már "granted" (a user egy korábbi
    // látogatáskor/az account-beállításoknál már bekapcsolta), a gomb NE
    // jelenjen meg itt - ez a fallback gomb csak a BEKAPCSOLÁSRA szolgál,
    // a le-/visszakapcsolást a notifications/index.blade.php push-kártyája
    // (App\Services\PushSubscriptionController) adja, nem duplikáljuk itt.
    const alreadySubscribed = typeof Notification !== 'undefined' && Notification.permission === 'granted';
    if (pushBtn && isPushConfigured() && !alreadySubscribed) {
        pushBtn.classList.remove('d-none');

        pushBtn.addEventListener('click', async () => {
            pushBtn.disabled = true;
            pushUnsupportedBox?.classList.add('d-none');
            pushErrorBox?.classList.add('d-none');
            const result = await enablePushNotifications();
            if (result === 'subscribed') {
                pushBtn.classList.add('d-none');
            } else if (result === 'denied') {
                pushBtn.textContent = i18n.pushDenied;
            } else {
                // 'unsupported' (pl. nem biztonságos kapcsolat, lásd
                // resources/js/push.js docblockja) és 'error' esetén a gomb
                // szövege változatlan marad - enélkül a felhasználó számára
                // úgy tűnne, mintha a kattintás semmit sem csinálna, ezért
                // itt is jelezzük az eredményt. SZÁNDÉKOSAN NEM
                // window.showNotificationToast()-tal (az a harang-badge-et
                // is növelné minden kattintásra, holott nem történt tényleges
                // kézbesített értesítés) - helyette egy statikus doboz, mint
                // a notifications/index.blade.php push-kártyáján.
                (result === 'unsupported' ? pushUnsupportedBox : pushErrorBox)?.classList.remove('d-none');
            }
            pushBtn.disabled = false;
        });
    }

    growChatAppByHeaderHeight();
    window.addEventListener('resize', growChatAppByHeaderHeight);
    // Csak a kezdeti belépéskor görgetünk le automatikusan az aljáig - egy
    // resize/tájolás-váltás közben (pl. a user már épp olvas valamit) ez
    // zavaró lenne, ezért NEM a fenti resize-listenerben van.
    window.scrollTo(0, document.documentElement.scrollHeight);

    // ---------- indulás ----------

    /**
     * A "Matches" aloldalról (resources/js/matches.js) egy kártyára kattintva
     * ide navigálunk a kiválasztott match ?user= query paraméterével - itt
     * nyitjuk meg a beszélgetést automatikusan, ha a paraméter egy tényleges
     * matchre mutat.
     */
    function openConversationFromQueryParam() {
        const userId = Number(new URLSearchParams(window.location.search).get('user'));
        if (userId && matches.has(userId)) {
            moveToSidebarAndOpen(userId);
        }
    }

    // turbo:before-cache - lásd a fájl tetejéni turbo:load docblockot: ez a
    // mountolás akkor ér véget, amikor Turbo elmenti a jelenlegi oldalt a
    // cache-be, mielőtt a userre navigálna. A websocket-kapcsolatot magát
    // (realtime.js) NEM zárjuk itt - az a négy fő oldal között tovább él -,
    // csak ennek a mountolásnak a saját (chat-specifikus) állapotát/
    // listenereit takarítjuk el, hogy egy következő /chat-mountolás ne
    // halmozzon fel duplikált document-listenereket/pollozó intervallumokat.
    document.addEventListener('turbo:before-cache', () => {
        stopFallbackPolling();
        realtime.clearMessageListener();
        document.removeEventListener('click', closeEmojiPickerOnOutsideClick);
    }, { once: true });

    buildEmojiPicker();
    loadOverview().then(() => {
        openConversationFromQueryParam();
        // A listenert csak MOST, a matches Map feltöltése UTÁN regisztráljuk
        // - setMessageListener() egy már nyitva örökölt kapcsolatnál rögtön
        // meghívja subscribePresenceForMatches()-t (lásd realtime.js), aminek
        // üres matches Map mellett (a loadOverview() lefutása előtt) nem
        // lenne mit feliratkoztatnia.
        realtime.setMessageListener(handleRealtimeMessage, subscribePresenceForMatches);
    });
});
