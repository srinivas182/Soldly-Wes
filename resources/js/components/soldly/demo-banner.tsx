import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** The demo site's settings, shared with every page (Sprint 14.6). Null on the live site. */
export interface DemoInfo {
    roles: Record<string, { label: string; name: string }>;
    ai_samples: boolean;
    /** Null when the nightly reset is paused (Sprint 29.2). */
    resets_at: string | null;
}

/** A thin bar on every page of the demo site, so nobody mistakes it for the real thing. */
export function DemoBanner({ demo }: { demo: DemoInfo | null | undefined }) {
    const ref = useBannerHeight(Boolean(demo));
    if (!demo) return null;
    const time = demo.resets_at
        ? new Date(demo.resets_at).toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit', timeZone: 'Australia/Sydney' })
        : null;
    return (
        <div ref={ref} role="region" aria-label="Demo site" className="bg-amber-100 px-4 py-2 text-center text-sm text-amber-950">
            <strong>Demo site.</strong> <span className="sm:hidden">Nothing is really sent: </span>
            <span className="hidden sm:inline">The people and homes here are made up, and nothing is really sent: </span>
            <a href="/demo/messages" className="font-semibold underline">
                Messages sent
            </a>
            .
            <span className="hidden sm:inline">
                {demo.ai_samples ? ' AI answers are samples written from the demo data.' : ''}
                {time ? ` Everything resets at ${time} Sydney time.` : ''}
            </span>
        </div>
    );
}

/**
 * Shares the banner's height as --demo-banner, so the back-office sidebar can leave room for it
 * and its bottom (your name and Sign out) is never pushed off the screen (tester report, 18 Dec 2026).
 */
function useBannerHeight(shown: boolean) {
    const ref = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const root = document.documentElement;
        const el = ref.current;
        if (!el) {
            root.style.removeProperty('--demo-banner');
            return;
        }
        const update = () => root.style.setProperty('--demo-banner', `${el.offsetHeight}px`);
        update();
        const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(update);
        observer?.observe(el);
        return () => {
            observer?.disconnect();
            root.style.removeProperty('--demo-banner');
        };
    }, [shown]);
    return ref;
}

/** One-click sign-in for each role, on the sign-in page of the demo site. */
export function DemoSignIn({ demo }: { demo: DemoInfo | null | undefined }) {
    const [busy, setBusy] = useState<string | null>(null);
    if (!demo) return null;
    return (
        <section aria-labelledby="demo-sign-in" className="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4">
            <h2 id="demo-sign-in" className="font-semibold">
                Try SoldSolo
            </h2>
            <p className="mt-1 text-sm">Choose who you want to be. No password needed.</p>
            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                {Object.entries(demo.roles).map(([key, role]) => (
                    <button
                        key={key}
                        type="button"
                        disabled={busy !== null}
                        onClick={() => {
                            setBusy(key);
                            router.post('/demo/sign-in', { role: key }, { onFinish: () => setBusy(null) });
                        }}
                        className="flex min-h-14 flex-col items-start rounded-xl border border-amber-300 bg-white px-4 py-2 text-left hover:bg-amber-100 disabled:opacity-60"
                    >
                        <span className="font-semibold">{busy === key ? 'Signing in…' : role.label}</span>
                        <span className="text-xs text-amber-900">as {role.name}</span>
                    </button>
                ))}
            </div>
        </section>
    );
}
