/*
 * Soldly service worker (Sprint 9.2): shows instant home alerts sent by web push, and opens the
 * home when the alert is tapped. It caches nothing.
 */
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
