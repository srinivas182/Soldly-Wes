import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Phone } from 'lucide-react';
import { useRef, useState } from 'react';

export interface PhoneCard {
    id: number;
    name: string;
    address: string;
    stage: string;
    phone?: string | null;
    next_action: string | null;
    next_action_at: string | null;
    overdue: boolean;
}

/**
 * The pipeline on a phone (Sprint 50.8): one stage at a time with tabs, cards that swipe left or right to the next
 * or previous stage (with Undo), arrow buttons that do the same for anyone who can't swipe, and tap to call.
 */
export function PhoneBoard({
    area,
    deals,
    stages,
    open,
    onOpen,
}: {
    area: string;
    deals: PhoneCard[];
    stages: Record<string, string>;
    open: string[];
    onOpen: (id: number) => void;
}) {
    const [current, setCurrent] = useState(() => open.find((s) => deals.some((d) => d.stage === s)) ?? open[0]);
    const [undo, setUndo] = useState<{ id: number; from: string; to: string } | null>(null);
    const here = deals.filter((d) => d.stage === current);

    const move = (d: PhoneCard, step: 1 | -1) => {
        const i = open.indexOf(d.stage) + step;
        if (i < 0 || i >= open.length) return;
        const to = open[i];
        router.post(`/${area}/pipeline/${d.id}/stage`, { stage: to }, { preserveScroll: true, preserveState: true });
        setUndo({ id: d.id, from: d.stage, to });
    };

    return (
        <div>
            <div role="tablist" aria-label="Stages" className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-3">
                {open.map((s) => {
                    const n = deals.filter((d) => d.stage === s).length;
                    return (
                        <button
                            key={s}
                            type="button"
                            role="tab"
                            aria-selected={s === current}
                            className={`shrink-0 rounded-full border px-3 py-1.5 text-sm font-medium ${s === current ? 'bg-brand-green border-brand-green text-white' : 'border-brand-line bg-white'}`}
                            onClick={() => setCurrent(s)}
                        >
                            {stages[s]} {n > 0 && <span className="opacity-80">· {n}</span>}
                        </button>
                    );
                })}
            </div>
            <ul role="tabpanel" aria-label={stages[current]} className="grid gap-2">
                {here.length === 0 && <li className="text-brand-muted rounded-xl bg-white p-4 text-sm">No one at {stages[current]} yet.</li>}
                {here.map((d) => (
                    <SwipeCard
                        key={d.id}
                        d={d}
                        onOpen={onOpen}
                        onMove={move}
                        canBack={open.indexOf(d.stage) > 0}
                        canNext={open.indexOf(d.stage) < open.length - 1}
                        stages={stages}
                        open={open}
                    />
                ))}
            </ul>
            {undo && (
                <div
                    role="status"
                    className="bg-brand-ink fixed inset-x-4 bottom-20 z-40 flex items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm text-white shadow-lg"
                >
                    <span>Moved to {stages[undo.to]}</span>
                    <button
                        type="button"
                        className="font-semibold underline"
                        onClick={() => {
                            router.post(`/${area}/pipeline/${undo.id}/stage`, { stage: undo.from }, { preserveScroll: true, preserveState: true });
                            setUndo(null);
                        }}
                    >
                        Undo
                    </button>
                    <button type="button" aria-label="Close" className="opacity-80" onClick={() => setUndo(null)}>
                        ×
                    </button>
                </div>
            )}
        </div>
    );
}

function SwipeCard({
    d,
    onOpen,
    onMove,
    canBack,
    canNext,
    stages,
    open,
}: {
    d: PhoneCard;
    onOpen: (id: number) => void;
    onMove: (d: PhoneCard, step: 1 | -1) => void;
    canBack: boolean;
    canNext: boolean;
    stages: Record<string, string>;
    open: string[];
}) {
    const start = useRef<{ x: number; y: number } | null>(null);
    const [dx, setDx] = useState(0);
    const i = open.indexOf(d.stage);

    return (
        <li
            className="border-brand-line touch-pan-y rounded-xl border bg-white p-3 text-sm shadow-xs transition-transform"
            style={{ transform: dx !== 0 ? `translateX(${dx}px)` : undefined }}
            onTouchStart={(e) => (start.current = { x: e.touches[0].clientX, y: e.touches[0].clientY })}
            onTouchMove={(e) => {
                if (!start.current) return;
                const x = e.touches[0].clientX - start.current.x;
                if (Math.abs(x) > Math.abs(e.touches[0].clientY - start.current.y)) setDx(Math.max(-120, Math.min(120, x)));
            }}
            onTouchEnd={() => {
                if (dx <= -80 && canNext) onMove(d, 1);
                if (dx >= 80 && canBack) onMove(d, -1);
                start.current = null;
                setDx(0);
            }}
        >
            <button type="button" className="block w-full text-left" onClick={() => onOpen(d.id)}>
                <span className="block font-semibold">{d.name}</span>
                <span className="text-brand-muted block">{d.address}</span>
                <span
                    className={`mt-1 inline-block rounded-lg px-2 py-0.5 text-xs font-medium ${d.overdue ? 'bg-red-100 text-red-800' : 'bg-brand-mint text-brand-green'}`}
                >
                    {d.overdue && <span className="sr-only">Overdue: </span>}
                    {d.next_action ? `${d.next_action}${d.next_action_at ? ` · ${d.next_action_at}` : ''}` : 'No next step'}
                </span>
            </button>
            <div className="mt-2 flex items-center justify-between gap-2">
                <button
                    type="button"
                    disabled={!canBack}
                    aria-label={canBack ? `Move ${d.name} back to ${stages[open[i - 1]]}` : undefined}
                    className="border-brand-line inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border disabled:opacity-30"
                    onClick={() => onMove(d, -1)}
                >
                    <ChevronLeft className="size-4" aria-hidden="true" />
                </button>
                {d.phone && (
                    <a
                        href={`tel:${d.phone.replace(/\s/g, '')}`}
                        className="bg-brand-green inline-flex min-h-10 flex-1 items-center justify-center gap-1.5 rounded-lg font-semibold text-white"
                    >
                        <Phone className="size-4" aria-hidden="true" /> Call
                    </a>
                )}
                <button
                    type="button"
                    disabled={!canNext}
                    aria-label={canNext ? `Move ${d.name} on to ${stages[open[i + 1]]}` : undefined}
                    className="border-brand-line inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border disabled:opacity-30"
                    onClick={() => onMove(d, 1)}
                >
                    <ChevronRight className="size-4" aria-hidden="true" />
                </button>
            </div>
        </li>
    );
}
