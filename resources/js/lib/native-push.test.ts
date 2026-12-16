import { beforeEach, describe, expect, it, vi } from 'vitest';

import { pushPlugin, resetAppLinks, resetNativePush, safePath, startAppLinks, startNativePush } from './native-push';

function fakeWindow(permission: string, platform = 'ios') {
    const listeners: Record<string, (arg: unknown) => void> = {};
    const plugin = {
        checkPermissions: vi.fn(async () => ({ receive: permission })),
        requestPermissions: vi.fn(async () => ({ receive: 'granted' })),
        register: vi.fn(async () => listeners.registration?.({ value: 'phone-token' })),
        addListener: vi.fn((event: string, fn: (arg: unknown) => void) => (listeners[event] = fn)),
    };
    const win = {
        Capacitor: { isNativePlatform: () => true, getPlatform: () => platform, Plugins: { PushNotifications: plugin } },
    } as unknown as Window;
    return { win, plugin, listeners };
}

describe('Phone push inside the app (Sprint 15B.2)', () => {
    beforeEach(() => resetNativePush());

    it('does nothing on the website', async () => {
        expect(pushPlugin({} as Window)).toBeNull();
        expect(await startNativePush(vi.fn(), vi.fn(), {} as Window)).toBe('off');
    });

    it('asks once, sends the token and opens the page a tapped notification points to', async () => {
        const { win, plugin, listeners } = fakeWindow('prompt');
        const post = vi.fn(async () => ({}));
        const visit = vi.fn();
        expect(await startNativePush(post, visit, win)).toBe('registered');
        expect(plugin.requestPermissions).toHaveBeenCalledOnce();
        expect(post).toHaveBeenCalledWith('phone-token', 'ios');

        listeners.pushNotificationActionPerformed({ notification: { data: { url: '/agent/offers' } } });
        listeners.pushNotificationActionPerformed({ notification: { data: { url: 'https://evil.example/x' } } });
        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('/agent/offers');

        expect(await startNativePush(post, visit, win)).toBe('off'); // only once per app start
    });

    it('stops when the person said no', async () => {
        const { win, plugin } = fakeWindow('denied', 'android');
        expect(await startNativePush(vi.fn(), vi.fn(), win)).toBe('denied');
        expect(plugin.register).not.toHaveBeenCalled();
    });

    it('only opens paths on this site', () => {
        expect(safePath('/seller')).toBe('/seller');
        expect(safePath('//evil.example')).toBeNull();
        expect(safePath(undefined)).toBeNull();
    });
});

describe('Site links open in the app (Sprint 15B.3)', () => {
    it('opens links to this site and its agency sub-domains, and ignores others', () => {
        resetAppLinks();
        let open: (d: { url: string }) => void = () => undefined;
        const win = {
            Capacitor: {
                isNativePlatform: () => true,
                Plugins: { App: { addListener: (_e: string, fn: (d: { url: string }) => void) => (open = fn) } },
            },
        } as unknown as Window;
        const visit = vi.fn();
        expect(startAppLinks(visit, 'soldly.com.au', win)).toBe(true);
        open({ url: 'https://soldly.com.au/agent/offers?listing=4#latest' });
        open({ url: 'https://geelong.soldly.com.au/listings/7' });
        open({ url: 'https://evil.example/agent' });
        open({ url: 'not a url' });
        expect(visit.mock.calls).toEqual([['/agent/offers?listing=4#latest'], ['/listings/7']]);
        expect(startAppLinks(visit, 'soldly.com.au', win)).toBe(false);
    });

    it('does nothing on the website', () => {
        resetAppLinks();
        expect(startAppLinks(vi.fn(), 'soldly.com.au', {} as Window)).toBe(false);
    });
});
