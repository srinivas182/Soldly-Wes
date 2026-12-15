import { router } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

export type TourKey = 'seller' | 'buyer' | 'agent' | 'agency';

interface Step {
    /** Elements to point at, first visible one wins. None: a centred welcome. */
    targets: string[];
    title: string;
    body: string;
}

export const TOURS: Record<TourKey, Step[]> = {
    agent: [
        {
            targets: ['[data-tour="page"]'],
            title: 'This is My day',
            body: 'Your appointments, tasks, buyers waiting and what matters most today, all on one screen. It works on your phone too.',
        },
        {
            targets: ['[data-tour="nav"]', '[data-tour="menu"]'],
            title: 'Everything else is here',
            body: 'Your inbox, listings, inspections, offers and prospects.',
        },
        {
            targets: ['[data-tour="search"]'],
            title: 'Find anything',
            body: 'Search for an address, a buyer’s name, email or phone. Press Ctrl+K (⌘K on a Mac) from any page.',
        },
        {
            targets: ['[data-tour="bell"]'],
            title: 'What’s new',
            body: 'New offers, buyers waiting and sale updates show here as well as in your email.',
        },
        {
            targets: ['[data-tour="copilot"]'],
            title: 'Ask, your AI assistant',
            body: 'Drafts replies and follow-ups, tidies your notes and answers questions about your buyers. You check everything and send it yourself.',
        },
    ],
    agency: [
        {
            targets: ['[data-tour="page"]'],
            title: 'Your agency at a glance',
            body: 'Listings, enquiries, the team’s response times and what needs your attention today.',
        },
        {
            targets: ['[data-tour="nav"]', '[data-tour="menu"]'],
            title: 'Run the agency from here',
            body: 'Team and earnings, your website and brand, portals and your CRM, billing and settings.',
        },
        {
            targets: ['[data-tour="search"]'],
            title: 'Find anything',
            body: 'Search listings, contacts, prospects, conversations and offers. Press Ctrl+K (⌘K on a Mac) from any page.',
        },
        { targets: ['[data-tour="bell"]'], title: 'What’s new', body: 'Offers, CRM alerts and other updates show here as well as in your email.' },
        {
            targets: ['[data-tour="copilot"]'],
            title: 'Ask, your AI assistant',
            body: 'Ask about any page or search your records in plain words. Your team sends everything themselves.',
        },
    ],
    seller: [
        {
            targets: ['[data-tour="page"]'],
            title: 'Welcome to your sale',
            body: 'Your listing, enquiries, inspections and offers in one place, with the next step always at the top.',
        },
        {
            targets: ['[data-tour="nav"]', '[data-tour="menu"]'],
            title: 'Everything for your sale',
            body: 'Edit your listing, answer buyers, run open homes, compare offers and follow the sale to settlement.',
        },
        {
            targets: ['[data-tour="search"]'],
            title: 'Find anything',
            body: 'Search your buyers and offers by name, email or phone. Press Ctrl+K (⌘K on a Mac).',
        },
        { targets: ['[data-tour="bell"]'], title: 'What’s new', body: 'New enquiries, offers and sale updates show here as well as in your email.' },
    ],
    buyer: [
        {
            targets: ['[data-tour="page"]'],
            title: 'Your home search',
            body: 'Homes you’ve saved, homes that match what you want, and any offers you’ve made.',
        },
        {
            targets: ['[data-tour="nav"]', '[data-tour="menu"]'],
            title: 'Alerts, saved homes and offers',
            body: 'Set up alerts, keep notes on homes you like, and follow your offers.',
        },
        {
            targets: ['[data-tour="bell"]'],
            title: 'What’s new',
            body: 'Price changes, new matches and offer updates show here as well as in your email.',
        },
    ],
};

function visible(el: Element | null): el is HTMLElement {
    if (!(el instanceof HTMLElement)) return false;
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden';
}

/** Opens the tour for the current area again (from the menu). */
export function replayTour(): void {
    window.dispatchEvent(new Event('soldly:tour'));
}

/**
 * A short guided tour for each role (Sprint 14.7). Starts once on the area's home page, can be
 * skipped, and can be replayed. Focus moves into each step; Escape closes it.
 */
export function GuidedTour({ tour, seen, autoStart }: { tour: TourKey; seen: boolean; autoStart: boolean }) {
    const steps = TOURS[tour];
    const [index, setIndex] = useState<number | null>(null);
    const [rect, setRect] = useState<DOMRect | null>(null);
    const box = useRef<HTMLDivElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (autoStart && !seen) {
            const t = setTimeout(() => setIndex(0), 600);
            return () => clearTimeout(t);
        }
    }, [autoStart, seen]);

    useEffect(() => {
        const start = () => setIndex(0);
        window.addEventListener('soldly:tour', start);
        return () => window.removeEventListener('soldly:tour', start);
    }, []);

    const finish = useCallback(() => {
        setIndex(null);
        router.post(`/tours/${tour}/seen`, {}, { preserveScroll: true, preserveState: true });
    }, [tour]);

    useLayoutEffect(() => {
        if (index === null) return;
        const step = steps[index];
        const target = step.targets.map((s) => document.querySelector(s)).find(visible) ?? null;
        target?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        setRect(target ? target.getBoundingClientRect() : null);
        heading.current?.focus();
    }, [index, steps]);

    useEffect(() => {
        if (index === null) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') finish();
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [index, finish]);

    if (index === null) return null;
    const step = steps[index];
    const last = index === steps.length - 1;
    const width = Math.min(340, (typeof window !== 'undefined' ? window.innerWidth : 360) - 24);
    // Large targets (the page itself) get the card in the middle; small ones get it beside them.
    const centred = rect === null || rect.height > window.innerHeight * 0.5;
    const style = centred
        ? { left: `calc(50% - ${width / 2}px)`, top: '30%' }
        : {
              left: Math.max(12, Math.min(rect.left, window.innerWidth - width - 12)),
              top: rect.bottom + 12 + 220 < window.innerHeight ? rect.bottom + 12 : Math.max(12, rect.top - 232),
          };

    return (
        <>
            <div className="fixed inset-0 z-[60] bg-black/30" aria-hidden="true" onClick={finish} />
            {rect && !centred && (
                <div
                    aria-hidden="true"
                    className="pointer-events-none fixed z-[61] rounded-xl ring-4 ring-amber-400"
                    style={{ left: rect.left - 4, top: rect.top - 4, width: rect.width + 8, height: rect.height + 8 }}
                />
            )}
            <div
                ref={box}
                role="dialog"
                aria-modal="true"
                aria-labelledby="tour-title"
                aria-describedby="tour-body"
                className="fixed z-[62] rounded-2xl bg-white p-5 shadow-xl"
                style={{ width, ...style }}
            >
                <p className="text-brand-muted text-xs">
                    Step {index + 1} of {steps.length}
                </p>
                <h2 id="tour-title" ref={heading} tabIndex={-1} className="mt-1 text-lg font-semibold outline-none">
                    {step.title}
                </h2>
                <p id="tour-body" className="mt-1 text-sm">
                    {step.body}
                </p>
                <div className="mt-4 flex items-center justify-between gap-2">
                    <button type="button" className="min-h-10 text-sm underline" onClick={finish}>
                        Skip the tour
                    </button>
                    <div className="flex gap-2">
                        {index > 0 && (
                            <button
                                type="button"
                                className="border-brand-line min-h-10 rounded-full border px-4 text-sm"
                                onClick={() => setIndex(index - 1)}
                            >
                                Back
                            </button>
                        )}
                        <button
                            type="button"
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                            onClick={() => (last ? finish() : setIndex(index + 1))}
                        >
                            {last ? 'Done' : 'Next'}
                        </button>
                    </div>
                </div>
            </div>
        </>
    );
}
