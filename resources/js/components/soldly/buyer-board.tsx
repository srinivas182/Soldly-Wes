import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ScrollBoard } from '@/components/soldly/scroll-board';

export interface BoardBuyer {
    id: number;
    name: string;
    phone: string | null;
    listing: { id: string | null; address: string | null };
    agent: string | null;
    band: string | null;
    next: string;
    buyer_stage?: string;
}

const BAND_STYLE: Record<string, string> = {
    hot: 'bg-tone-red-bg text-tone-red-fg',
    warm: 'bg-tone-orange-bg text-tone-orange-fg',
    cold: 'bg-tone-blue-bg text-tone-blue-fg',
};
const BANDS: Record<string, string> = { hot: 'Hot', warm: 'Warm', cold: 'Cold' };

/**
 * The buyer board (Sprint 50.5): New, Contacted, Inspected, Offer made and Bought. Buyers move themselves from what
 * happens (a reply, an inspection, an offer); agents can drag a card or press Move. Lost buyers are counted below.
 */
export function BuyerBoard({
    base,
    rows,
    stages,
    showAgent,
}: {
    base: string;
    rows: BoardBuyer[];
    stages: Record<string, string>;
    showAgent: boolean;
}) {
    const open = Object.keys(stages).filter((s) => s !== 'lost');
    const [dragging, setDragging] = useState<number | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const move = (id: number, stage: string) => router.post(`${base}/${id}/stage`, { stage }, { preserveScroll: true, preserveState: true });
    const stageOf = (r: BoardBuyer) => r.buyer_stage ?? 'new';
    const lost = rows.filter((r) => stageOf(r) === 'lost').length;

    return (
        <>
            <p className="text-brand-muted mb-2 text-sm">
                Buyers move on their own when they reply, inspect or make an offer. Drag a card, or press Move.
            </p>
            <ScrollBoard label="Buyer board">
                {open.map((s) => {
                    const here = rows.filter((r) => stageOf(r) === s);
                    return (
                        <section
                            key={s}
                            aria-label={stages[s]}
                            className={`min-w-64 flex-1 shrink-0 basis-64 rounded-2xl p-3 ${over === s ? 'bg-brand-mint ring-brand-green ring-2' : 'bg-brand-mint/40'}`}
                            onDragOver={(e) => {
                                if (dragging === null) return;
                                e.preventDefault();
                                if (over !== s) setOver(s);
                            }}
                            onDragLeave={(e) => !e.currentTarget.contains(e.relatedTarget as Node | null) && setOver(null)}
                            onDrop={(e) => {
                                e.preventDefault();
                                setOver(null);
                                const id = Number(e.dataTransfer.getData('text/plain')) || dragging;
                                setDragging(null);
                                const row = rows.find((r) => r.id === id);
                                if (row && stageOf(row) !== s) move(row.id, s);
                            }}
                        >
                            <h2 className="mb-2 flex items-baseline justify-between text-sm font-semibold">
                                <span>{stages[s]}</span>
                                <span className="text-brand-muted text-xs">{here.length}</span>
                            </h2>
                            <ul className="grid min-h-16 grid-cols-[minmax(0,1fr)] gap-2">
                                {here.map((r) => (
                                    <BuyerCard
                                        key={r.id}
                                        r={r}
                                        open={open}
                                        stages={stages}
                                        showAgent={showAgent}
                                        onMove={move}
                                        onDrag={setDragging}
                                    />
                                ))}
                            </ul>
                        </section>
                    );
                })}
            </ScrollBoard>
            {lost > 0 && <p className="text-brand-muted text-sm">{lost === 1 ? '1 buyer' : `${lost} buyers`} marked lost (shown in the list).</p>}
        </>
    );
}

function BuyerCard({
    r,
    open,
    stages,
    showAgent,
    onMove,
    onDrag,
}: {
    r: BoardBuyer;
    open: string[];
    stages: Record<string, string>;
    showAgent: boolean;
    onMove: (id: number, stage: string) => void;
    onDrag: (id: number | null) => void;
}) {
    const [menu, setMenu] = useState<{ top: number; left: number } | null>(null);
    useEffect(() => {
        if (!menu) return;
        const close = () => setMenu(null);
        window.addEventListener('scroll', close, true);
        return () => window.removeEventListener('scroll', close, true);
    }, [menu]);
    const current = r.buyer_stage ?? 'new';

    return (
        <li
            className="border-brand-line min-w-0 cursor-grab rounded-xl border bg-white p-3 text-sm shadow-xs active:cursor-grabbing"
            draggable
            onDragStart={(e) => {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(r.id));
                onDrag(r.id);
            }}
            onDragEnd={() => onDrag(null)}
        >
            <div className="flex items-start justify-between gap-2">
                <p className="min-w-0 font-semibold">{r.name}</p>
                {r.band && (
                    <span className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold ${BAND_STYLE[r.band] ?? ''}`}>
                        {BANDS[r.band] ?? r.band}
                    </span>
                )}
            </div>
            <p className="text-brand-muted truncate">{r.listing.address}</p>
            {showAgent && r.agent && <p className="text-xs">{r.agent}</p>}
            <div className="mt-2 flex items-end justify-between gap-2">
                <span className="bg-brand-mint text-brand-green min-w-0 rounded-lg px-2 py-0.5 text-xs font-medium">{r.next}</span>
                <div className="flex shrink-0 gap-1">
                    {r.phone && (
                        <a href={`tel:${r.phone.replace(/\s/g, '')}`} className="border-brand-line rounded-lg border px-2 py-0.5 text-xs font-medium">
                            Call
                        </a>
                    )}
                    <button
                        type="button"
                        className="border-brand-line rounded-lg border px-2 py-0.5 text-xs font-medium"
                        aria-haspopup="menu"
                        aria-expanded={menu !== null}
                        aria-label={`Move ${r.name}`}
                        onClick={(e) => {
                            const b = e.currentTarget.getBoundingClientRect();
                            setMenu((m) => (m ? null : { top: b.bottom + 4, left: Math.max(8, b.right - 208) }));
                        }}
                    >
                        Move
                    </button>
                </div>
            </div>
            {menu && (
                <ul
                    role="menu"
                    aria-label={`Move ${r.name} to`}
                    className="border-brand-line fixed z-40 w-52 rounded-xl border bg-white p-1 shadow-lg"
                    style={{ top: menu.top, left: menu.left }}
                >
                    {[...open, 'lost']
                        .filter((k) => k !== current)
                        .map((k) => (
                            <li key={k} role="none">
                                <button
                                    type="button"
                                    role="menuitem"
                                    className={`w-full rounded-lg px-3 py-1.5 text-left ${k === 'lost' ? 'text-red-700 hover:bg-red-50' : 'hover:bg-brand-mint'}`}
                                    onClick={() => {
                                        setMenu(null);
                                        onMove(r.id, k);
                                    }}
                                >
                                    {stages[k]}
                                </button>
                            </li>
                        ))}
                </ul>
            )}
        </li>
    );
}
