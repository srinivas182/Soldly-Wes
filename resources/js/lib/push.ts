/**
 * Turns on web push for this browser (Sprint 9.2): registers the service worker, asks permission
 * and subscribes with the server's VAPID public key. Returns what the server stores.
 */
export interface PushSubscriptionData {
    endpoint: string;
    keys: { p256dh: string; auth: string };
}

export function urlBase64ToBytes(base64: string): Uint8Array {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);

    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
}

export async function enablePush(publicKey: string): Promise<PushSubscriptionData> {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        throw new Error('This browser cannot show notifications. On an iPhone, add SoldSolo to your Home Screen first.');
    }
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        throw new Error('Notifications are blocked. Allow them in your browser settings, then try again.');
    }
    const registration = await navigator.serviceWorker.register('/sw.js');
    await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToBytes(publicKey) as BufferSource,
    });
    const json = subscription.toJSON();

    return { endpoint: json.endpoint ?? '', keys: { p256dh: json.keys?.p256dh ?? '', auth: json.keys?.auth ?? '' } };
}
