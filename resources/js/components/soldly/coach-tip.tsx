/** The daily coach's tip of the day in the back office (Sprint 42.6): a modal on the first visit, or a card. */
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Link } from '@inertiajs/react';
import { Lightbulb, X } from 'lucide-react';
import { useEffect, useState } from 'react';

export type CoachArea = 'agent' | 'agency';

interface Tip {
    id: number;
    text: string;
}

// Fetched once per page load of the app, not on every Inertia visit.
let cached: { tip: Tip | null; show: 'modal' | 'card' } | null = null;

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

async function markSeen(area: CoachArea, id: number, show?: 'modal' | 'card' | 'off'): Promise<void> {
    try {
        await fetch(`/${area}/coach/seen`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
            credentials: 'same-origin',
            body: JSON.stringify(show ? { id, show } : { id }),
        });
    } catch {
        // not important enough to bother anyone
    }
}

/** For tests. */
export function resetCoachCache(): void {
    cached = null;
}

export function CoachTip({ area, tourPending = false }: { area: CoachArea; tourPending?: boolean }) {
    const [state, setState] = useState(cached);

    useEffect(() => {
        if (cached !== null) return;
        let live = true;
        fetch(`/${area}/coach/today`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((data: { tip: Tip | null; show?: 'modal' | 'card' } | null) => {
                cached = { tip: data?.tip ?? null, show: data?.show ?? 'modal' };
                if (live) setState(cached);
            })
            .catch(() => undefined);
        return () => {
            live = false;
        };
    }, [area]);

    if (state === null || state.tip === null) return null;
    const tip = state.tip;
    const close = (show?: 'modal' | 'card' | 'off') => {
        cached = { ...state, tip: null };
        setState(cached);
        void markSeen(area, tip.id, show);
    };

    // A first-time guided tour wins: the tip waits quietly as a card.
    if (state.show === 'card' || tourPending) {
        return (
            <aside
                aria-label="Tip of the day"
                className="mb-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-950"
            >
                <Lightbulb aria-hidden className="mt-0.5 size-5 shrink-0 text-amber-600" />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold">Tip of the day</p>
                    <p className="mt-1 text-sm">{tip.text}</p>
                </div>
                <button
                    type="button"
                    onClick={() => close()}
                    className="rounded p-1 text-amber-800 hover:bg-amber-100"
                    aria-label="Dismiss today's tip"
                >
                    <X aria-hidden className="size-4" />
                </button>
            </aside>
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <div className="mx-auto mb-2 flex size-12 items-center justify-center rounded-full bg-amber-100 sm:mx-0">
                        <Lightbulb aria-hidden className="size-6 text-amber-600" />
                    </div>
                    <DialogTitle>Your tip for today</DialogTitle>
                    <DialogDescription className="text-foreground text-base">{tip.text}</DialogDescription>
                </DialogHeader>
                {/* Jan 2 observation: the two links and the button sit on one line, centred on each other. */}
                <DialogFooter className="gap-3 sm:items-center sm:justify-between">
                    <div className="flex items-center justify-center gap-4 text-sm leading-5 sm:justify-start">
                        <button
                            type="button"
                            className="text-muted-foreground inline-flex min-h-11 items-center underline"
                            onClick={() => close('card')}
                        >
                            Show as a card instead
                        </button>
                        <Link
                            href={`/${area}/coach`}
                            className="text-muted-foreground inline-flex min-h-11 items-center underline"
                            onClick={() => close()}
                        >
                            Settings
                        </Link>
                    </div>
                    <Button onClick={() => close()} autoFocus>
                        Thanks, let's go
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
