import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import { postJson } from '@/lib/post-json';
import { type SharedData } from '@/types';

export interface McsCardData {
    id: number | null;
    profile_id?: number | null;
    angle?: string | null;
    headline: string;
    body: string;
    cta: string;
    promise: string;
    website: string;
    logo: string | null;
    logo_dark: string | null;
}

/**
 * The MCS partner card (Sprint 35.3): a slide-in, never a blocking pop-up. It appears a few seconds
 * after the page settles, closes with Esc ("Not now"), and "Don't show me MCS again" is final.
 */
export function McsCardSlot({ area }: { area: 'agency' | 'agent' }) {
    const auth = usePage<SharedData>().props.auth as { mcsCard?: McsCardData | null };
    const card = auth.mcsCard ?? null;
    const [open, setOpen] = useState(false);
    const [share, setShare] = useState(false);
    const shown = useRef<number | null>(null);
    const heading = useRef<HTMLParagraphElement>(null);

    const key = card ? (card.id ?? -(card.profile_id ?? 0)) : null;

    // Timing (Sprint 35.4): never in the first minute of a visit, and only once they've been idle for 15 seconds.
    useEffect(() => {
        if (!card || key === null || shown.current === key) return;
        let started = Number(window.sessionStorage?.getItem('soldly.visitStart') ?? 0);
        if (!started) {
            started = Date.now();
            try {
                window.sessionStorage.setItem('soldly.visitStart', String(started));
            } catch {
                /* private mode: count from now */
            }
        }
        let timer = 0;
        const arm = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(
                () => {
                    setOpen(true);
                    shown.current = key;
                    void postJson(`/${area}/mcs/events`, { event: 'shown', card_id: card.id, profile_id: card.profile_id ?? null }).catch(
                        () => undefined,
                    );
                },
                Math.max(15_000, started + 60_000 - Date.now()),
            );
        };
        const events = ['keydown', 'pointerdown', 'scroll', 'input'] as const;
        events.forEach((e) => window.addEventListener(e, arm, { passive: true }));
        arm();
        return () => {
            window.clearTimeout(timer);
            events.forEach((e) => window.removeEventListener(e, arm));
        };
    }, [area, card, key]);

    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') close('later');
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    if (!card || !open) return null;

    function close(event: 'later' | 'never') {
        setOpen(false);
        void postJson(`/${area}/mcs/events`, { event, card_id: card?.id ?? null, profile_id: card?.profile_id ?? null }).catch(() => undefined);
    }

    async function book() {
        const res = await postJson<{ url: string | null }>(`/${area}/mcs/events`, { event: 'book_clicked', card_id: card?.id, share }).catch(() => ({
            url: null,
        }));
        window.open(res.url ?? `/${area}/mcs`, '_blank', 'noopener');
        setOpen(false);
    }

    return (
        <aside
            aria-labelledby="mcs-card-title"
            className="border-brand-line fixed right-4 bottom-4 z-40 w-[min(22rem,calc(100vw-2rem))] rounded-2xl border bg-white p-4 text-sm shadow-lg"
        >
            <div className="flex items-start justify-between gap-2">
                <div className="flex items-center gap-2">
                    {card.logo ? (
                        <img src={card.logo} alt="Mayura Consultancy Services" className="h-8 w-auto" />
                    ) : (
                        <span className="rounded-lg bg-[#0C447C] px-2 py-1 text-xs font-semibold text-white">MCS</span>
                    )}
                    <span className="text-brand-muted text-xs">The team that built SoldSolo</span>
                </div>
                <button
                    type="button"
                    aria-label="Not now"
                    className="text-brand-muted inline-flex size-8 items-center justify-center rounded-lg hover:bg-black/5"
                    onClick={() => close('later')}
                >
                    ×
                </button>
            </div>
            <p id="mcs-card-title" ref={heading} className="mt-3 text-base font-semibold">
                {card.headline}
            </p>
            <p className="text-brand-muted mt-1">{card.body}</p>
            <p className="mt-2 text-xs">{card.promise}</p>
            <label className="mt-3 flex items-start gap-2 text-xs">
                <input type="checkbox" checked={share} onChange={(e) => setShare(e.target.checked)} />
                Share my name and email with MCS to fill in the booking
            </label>
            <div className="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    className="inline-flex min-h-10 items-center rounded-full bg-[#0C447C] px-4 font-semibold text-white"
                    onClick={() => void book()}
                >
                    {card.cta}
                </button>
                <button
                    type="button"
                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4"
                    onClick={() => close('later')}
                >
                    Not now
                </button>
            </div>
            <div className="text-brand-muted mt-3 flex flex-wrap justify-between gap-2 text-xs">
                <a href={`/${area}/mcs`} className="underline">
                    More about MCS
                </a>
                <button type="button" className="underline" onClick={() => close('never')}>
                    Don’t show me MCS again
                </button>
            </div>
        </aside>
    );
}
