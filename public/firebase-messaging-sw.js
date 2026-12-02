// public/firebase-messaging-sw.js
//
// Firebase Cloud Messaging háttér (background) service worker - ez a
// statikus fájl kezeli a push eseményeket, amikor a chat oldal NINCS
// fókuszban/nyitva. A publikus (nem titkos) Firebase web-konfigurációt a
// regisztráló oldal (resources/js/push.js) adja át query paraméterként,
// mert egy service worker nem fér hozzá az oldal build-time env
// változóihoz - ez a Firebase hivatalos ajánlott mintája erre az esetre.

importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');

const params = new URLSearchParams(self.location.search);

firebase.initializeApp({
    apiKey: params.get('apiKey'),
    authDomain: params.get('authDomain'),
    projectId: params.get('projectId'),
    messagingSenderId: params.get('messagingSenderId'),
    appId: params.get('appId'),
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage((payload) => {
    const title = payload.notification?.title ?? 'Új üzenet';
    const body = payload.notification?.body ?? '';
    const url = payload.data?.url ?? '/chat';

    self.registration.showNotification(title, {
        body,
        icon: '/favicon.ico',
        data: { url },
    });
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url ?? '/chat';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientsArr) => {
            const existing = clientsArr.find((c) => c.url.includes(url));
            if (existing) {
                return existing.focus();
            }
            return self.clients.openWindow(url);
        })
    );
});
