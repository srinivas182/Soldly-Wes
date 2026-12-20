import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { startAppLinks, startNativePush } from './lib/native-push';
import { postJson } from './lib/post-json';

import { watchErrors } from '@/lib/last-error';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn, type Config } from 'ziggy-js';
import { DemoBanner, type DemoInfo } from './components/soldly/demo-banner';
import { failureText, firstError, toast, Toaster, toastFlash, type FlashProps } from './components/soldly/toaster';
import { initializeTheme } from './hooks/use-appearance';
import { pageTitle } from './lib/page-title';
import { handleInvalidResponse } from './lib/too-many-tries';

declare global {
    const route: typeof routeFn;
}

const appName = 'SoldSolo'; // the brand plugin (vite.brand.js) gives each deployment its name

watchErrors(); // for "Report a problem" (Sprint 35.1)

createInertiaApp({
    title: (title) => pageTitle(title, appName),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob(['./pages/**/*.tsx', '!./pages/**/*.test.tsx'])),
    setup({ el, App, props }) {
        // The route list comes with the page (shared by the server), so no inline script is needed.
        const ziggy = props.initialPage.props.ziggy as Config;
        (globalThis as unknown as { route: typeof routeFn }).route = ((name?: string, params?: never, absolute?: boolean) =>
            routeFn(name as string, params, absolute, { ...ziggy, location: new URL(window.location.href) })) as typeof routeFn;

        const root = createRoot(el);
        startPushWhenSignedIn(props.initialPage.props as Record<string, unknown>);
        toastFlash((props.initialPage.props as { flash?: FlashProps }).flash);

        root.render(
            <App {...props}>
                {({ Component, props: pageProps, key }) => (
                    <>
                        <DemoBanner demo={pageProps.demo as DemoInfo | null} />
                        <Component key={key} {...pageProps} />
                        <Toaster />
                    </>
                )}
            </App>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// Inside the phone app, signed in: phone notifications (Sprint 15B.2). Does nothing on the website.
function startPushWhenSignedIn(props: Record<string, unknown>): void {
    const signedIn = (props.auth as { user?: unknown } | undefined)?.user != null;
    if (signedIn && props.nativeApp) {
        void startNativePush(
            (token, platform) => postJson('/app/devices', { token, platform, label: platform === 'ios' ? 'iPhone' : 'Android phone' }),
            (path) => router.visit(path),
        );
    }
}
router.on('navigate', (event) => startPushWhenSignedIn(event.detail.page.props as Record<string, unknown>));
startAppLinks((path) => router.visit(path)); // site links tapped elsewhere open here (Sprint 15B.3)

// A rate limit (429) gets a plain notice, not the full-page error (Sprint 26.3).
// Anything else that isn't a page no longer opens an empty box (QA round 4): a page someone was sent
// to (another address) or an error page for a visit loads in full; a failed action says so in a toast.
router.on('invalid', (event) => {
    if (handleInvalidResponse(event)) return;
    const response = event.detail.response as { status: number; config?: { method?: string; url?: string }; request?: { responseURL?: string } };
    event.preventDefault();
    const url = response.request?.responseURL || response.config?.url;
    if ((response.status < 400 || (response.config?.method ?? 'get').toLowerCase() === 'get') && url) {
        window.location.assign(url);
        return;
    }
    toast('error', failureText(response.status));
});
router.on('exception', () => {
    toast('error', 'We could not reach SoldSolo. Check your connection and try again.');
});

// Success, failure and warning toasts (QA round 4): the flash of each page that arrives, and the first
// error when a form is refused, since the field with the problem may be off screen.
router.on('success', (event) => {
    toastFlash((event.detail.page.props as { flash?: FlashProps }).flash);
});
router.on('error', (event) => {
    const message = firstError(event.detail.errors as Record<string, unknown>);
    if (message) toast('error', message);
});

// This will set light / dark mode on load...
initializeTheme();
