/**
 * Phone push inside the app (Sprint 15B.2). The app (mobile/) is a Capacitor shell around the site,
 * so its native plugins are on window.Capacitor. Once a person is signed in, the app asks once to
 * allow notifications, sends the phone's token to the site, and opens the right page when a
 * notification is tapped. On the website none of this runs.
 */
interface PushToken {
    value: string;
}
interface PushAction {
    notification?: { data?: { url?: string } };
}
interface PushPlugin {
    checkPermissions(): Promise<{ receive: string }>;
    requestPermissions(): Promise<{ receive: string }>;
    register(): Promise<void>;
    addListener(event: 'registration', fn: (token: PushToken) => void): unknown;
    addListener(event: 'pushNotificationActionPerformed', fn: (action: PushAction) => void): unknown;
}
interface CapacitorGlobal {
    isNativePlatform?: () => boolean;
    getPlatform?: () => string;
    Plugins?: { PushNotifications?: PushPlugin };
}

export function pushPlugin(win: Window = window): PushPlugin | null {
    const cap = (win as unknown as { Capacitor?: CapacitorGlobal }).Capacitor;
    return cap?.isNativePlatform?.() ? (cap.Plugins?.PushNotifications ?? null) : null;
}

/** Only paths on this site are opened from a notification. */
export function safePath(url: string | undefined): string | null {
    return url !== undefined && url.startsWith('/') && !url.startsWith('//') ? url : null;
}

let started = false;

/**
 * Sets up push for the signed-in person. `post` sends the token (CSRF-protected); `visit` opens a page.
 * Asking happens once: if the person said no, the phone's settings are where they change it.
 */
export async function startNativePush(
    post: (token: string, platform: 'ios' | 'android') => Promise<unknown>,
    visit: (path: string) => void,
    win: Window = window,
): Promise<'off' | 'denied' | 'registered'> {
    const push = pushPlugin(win);
    if (push === null || started) {
        return 'off';
    }
    started = true;
    const cap = (win as unknown as { Capacitor?: CapacitorGlobal }).Capacitor;
    const platform = cap?.getPlatform?.() === 'ios' ? 'ios' : 'android';

    push.addListener('registration', (token) => void post(token.value, platform));
    push.addListener('pushNotificationActionPerformed', (action) => {
        const path = safePath(action.notification?.data?.url);
        if (path !== null) {
            visit(path);
        }
    });

    let status = (await push.checkPermissions()).receive;
    if (status === 'prompt' || status === 'prompt-with-rationale') {
        status = (await push.requestPermissions()).receive;
    }
    if (status !== 'granted') {
        return 'denied';
    }
    await push.register();
    return 'registered';
}

/** For tests. */
export function resetNativePush(): void {
    started = false;
}
