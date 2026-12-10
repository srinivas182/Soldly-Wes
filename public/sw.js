/*
 * Soldly service worker.
 * - Sprint 9.2: shows instant home alerts sent by web push, and opens the home when tapped.
 * - Sprint 14.4: keeps the last copy of the agent's "My day" so it can be read without a signal.
 *   Only /agent is kept, always fetched fresh first; nothing else is cached.
 */
const MY_DAY = 'soldly-my-day-v1';

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin || url.pathname !== '/agent') {
        return;
    }
    const key = request.headers.get('X-Inertia') ? '/agent?inertia' : '/agent';
    event.respondWith(
        fetch(request)
            .then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(MY_DAY).then((cache) => cache.put(key, copy));
                }
                return response;
            })
            .catch(() => caches.open(MY_DAY).then((cache) => cache.match(key)).then((cached) => cached || Response.error())),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('soldly-my-day-') && k !== MY_DAY).map((k) => caches.delete(k)))));
});
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: 'Soldly', body: event.data ? event.data.text() : '' };
    }
    event.waitUntil(
        self.registration.showNotification(data.title || 'Soldly', {
            body: data.body || '',
            tag: data.tag || undefined,
            icon: '/logo.svg',
            data: { url: data.url || '/buyer' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/buyer';
    event.waitUntil(self.clients.openWindow(url));
});
