// resources/js/push.js
//
// FCM web push feliratkozás - csak akkor aktív, ha a Firebase projekt
// publikus web-konfigurációja be van állítva (VITE_FIREBASE_* env, lásd
// .env.example). Ha nincs, a funkció csendben nem jelenik meg a felületen
// (lásd resources/views/chat/index.blade.php).
//
// Erre a tokenre a Laravel küld push-t (App\Services\OfflinePushDispatcher),
// amikor egy "új üzenet" vagy értesítés eseményét egyetlen booker-node sem
// kapta meg, mert a címzettnek nincs élő websocketje - lásd /admin/docs/chat 3.5.

import axios from 'axios';
import { initializeApp } from 'firebase/app';
import { getMessaging, getToken, onMessage, isSupported } from 'firebase/messaging';

const firebaseConfig = {
    apiKey: import.meta.env.VITE_FIREBASE_API_KEY,
    authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN,
    projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID,
    messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID,
    appId: import.meta.env.VITE_FIREBASE_APP_ID,
};

const vapidKey = import.meta.env.VITE_FIREBASE_VAPID_KEY;

export function isPushConfigured() {
    return Boolean(firebaseConfig.apiKey && firebaseConfig.projectId && vapidKey);
}

// Service Worker (és ezzel az FCM web push) csak "secure context"-ben
// érhető el - https://, vagy http://localhost. Egy egyedi hosztnév (pl.
// http://base-saas.test:70, a projekt dokumentált lokális "egyszerűbb" módja,
// lásd /admin/docs/deploy-local 6. pont) NEM számít biztonságosnak, még akkor sem,
// ha /etc/hosts 127.0.0.1-re mutatja - ilyenkor `navigator.serviceWorker`
// egyáltalán nincs jelen, a Firebase `isSupported()` ezért false-t ad
// vissza. Ez re-exportálva, hogy resources/js/app.js már oldalbetöltéskor
// (nem csak a gombra kattintva) meg tudja jeleníteni a magyarázatot.
export { isSupported };

async function registerServiceWorker() {
    // A service worker statikus fájl (nem megy át Vite-on), ezért a publikus
    // (nem titkos) Firebase konfigurációt query paraméterként adjuk át neki -
    // ez a hivatalosan dokumentált minta a Firebase messaging SW-hez, mivel
    // a SW nem fér hozzá az oldal import.meta.env-jéhez.
    const params = new URLSearchParams(firebaseConfig);
    return navigator.serviceWorker.register(`/firebase-messaging-sw.js?${params.toString()}`);
}

/**
 * Lekéri az FCM tokent. Ha az első próbálkozás elbukik (jellemzően a
 * böngészőben maradt, más VAPID kulccsal létrehozott vagy elavult
 * push-előfizetés miatt: InvalidStateError / AbortError), a meglévő
 * előfizetést és service workert töröljük, és egyszer tiszta lappal
 * újrapróbáljuk. A második hibát már tovább dobjuk, így a hívó naplózza.
 *
 * @returns {Promise<string>}
 */
async function obtainToken(messaging) {
    try {
        const registration = await registerServiceWorker();

        return await getToken(messaging, { vapidKey, serviceWorkerRegistration: registration });
    } catch (firstError) {
        console.warn('Push token kérés sikertelen, tiszta előfizetéssel újrapróbáljuk:', firstError);

        const registrations = await navigator.serviceWorker.getRegistrations();
        for (const existing of registrations) {
            if (existing.active?.scriptURL.includes('/firebase-messaging-sw.js')
                || existing.installing?.scriptURL.includes('/firebase-messaging-sw.js')
                || existing.waiting?.scriptURL.includes('/firebase-messaging-sw.js')) {
                const subscription = await existing.pushManager.getSubscription();
                await subscription?.unsubscribe();
                await existing.unregister();
            }
        }

        const registration = await registerServiceWorker();

        return await getToken(messaging, { vapidKey, serviceWorkerRegistration: registration });
    }
}

/**
 * Engedélyt kér az értesítésekhez, és ha megadták, regisztrálja az FCM
 * tokent a base-saas Laravel POST /push/subscribe végpontján.
 *
 * @returns {Promise<'subscribed'|'unsupported'|'denied'|'error'>}
 */
export async function enablePushNotifications() {
    if (!isPushConfigured() || !(await isSupported())) {
        return 'unsupported';
    }

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        return 'denied';
    }

    try {
        const app = initializeApp(firebaseConfig);
        const messaging = getMessaging(app);

        const token = await obtainToken(messaging);
        if (!token) {
            return 'error';
        }

        await axios.post('/push/subscribe', { token, platform: 'web' });

        // Amíg VAN nyitott/fókuszban lévő tab, a böngésző nem jelenít meg
        // natív rendszer-értesítést a foreground push-okra - ez a Firebase
        // SDK-ban natívan ide (onMessage), NEM a service worker
        // onBackgroundMessage()-jébe (lásd public/firebase-messaging-sw.js)
        // routolja az eseményt, ami ott tényleges OS-popupot mutatna. Ez adja
        // a kért "ha nyitva van egy tabom, csak a badge nőjön, ha nincs,
        // valódi popup jöjjön" viselkedést - itt szándékosan NEM hívunk
        // showNotificationToast-ot/böngésző-popupot, csak a badge-et
        // növeljük (window.bumpChatUnreadBadge, lásd resources/js/unread-badges.js
        // initUnreadBadges()) - ha épp a /chat oldalon van a user, a
        // websocket (vagy annak hiányában a chat.js fallback-pollja) amúgy
        // is frissíti a beszélgetést, nincs szükség duplikált UI-ra.
        onMessage(messaging, (payload) => {
            if (payload.data?.type === 'new_message' && typeof window.bumpChatUnreadBadge === 'function') {
                window.bumpChatUnreadBadge();
            }
        });

        return 'subscribed';
    } catch (e) {
        console.error('Push feliratkozás sikertelen:', e);
        return 'error';
    }
}

/**
 * A böngésző natív értesítési engedélyét (Notification.permission) nem
 * lehet programból visszavonni - ez csak a saját FCM tokenünket törli a
 * szerverről (lásd PushSubscriptionController::destroy()), így a
 * PushNotificationService többé nem küld rá üzenetet. Ha a user újra
 * bekapcsolja, enablePushNotifications() ugyanezt a tokent (vagy egy újat)
 * regisztrálja vissza.
 *
 * @returns {Promise<'unsubscribed'|'unsupported'|'error'>}
 */
export async function disablePushNotifications() {
    if (!isPushConfigured() || !(await isSupported())) {
        return 'unsupported';
    }

    try {
        const registration = await navigator.serviceWorker.getRegistration('/firebase-messaging-sw.js');
        if (!registration) {
            return 'unsubscribed';
        }

        const app = initializeApp(firebaseConfig);
        const messaging = getMessaging(app);
        const token = await getToken(messaging, { vapidKey, serviceWorkerRegistration: registration });

        if (token) {
            await axios.post('/push/unsubscribe', { token });
        }

        return 'unsubscribed';
    } catch (e) {
        console.error('Push leiratkozás sikertelen:', e);
        return 'error';
    }
}
