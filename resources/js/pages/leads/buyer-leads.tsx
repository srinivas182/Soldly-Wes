import { router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import { BuyerBoard } from '@/components/soldly/buyer-board';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type Area = 'seller' | 'agent' | 'agency';

export interface BuyerLeadRow {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    listing: { id: string | null; address: string | null };
    agent: string | null;
    source: string;
    stage: string | null;
    score: number | null;
    band: string | null;
    reasons: { key: string; label: string; points: number }[];
    visits: number;
    enquiries: number;
    tags: string[];
    received_at: string | null;
    answered: boolean;
    next: string;
    buyer_stage?: string;
}

interface BuyerLeadsProps {
    area: Area;
    filters: Record<string, string>;
    results: { rows: BuyerLeadRow[]; total: number; page: number; pages: number };
    listings: { id: string; address: string }[];
    agents: { id: number; name: string }[];
    sources: Record<string, string>;
    tags: Record<string, string>;
    chosen: { id: string; address: string; agency: boolean; seller_names: boolean } | null;
    buyerStages?: Record<string, string>;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const BANDS: Record<string, string> = { hot: 'Hot', warm: 'Warm', cold: 'Cold' };
const BAND_STYLE: Record<string, string> = {
    hot: 'bg-tone-red-bg text-tone-red-fg',
    warm: 'bg-tone-orange-bg text-tone-orange-fg',
    cold: 'bg-tone-blue-bg text-tone-blue-fg',
};

/** Buyer leads (Sprint 47.4): every buyer across your listings, scored, searchable and filterable. */
/** Whether anything other than the default sort is set (the board view and page don't count). */
export const filtersSet = (f: Record<string, string>) =>
    Object.entries(f).some(([k, v]) => v !== '' && v !== undefined && !['view', 'page'].includes(k) && !(k === 'sort' && v === 'score'));

export default function BuyerLeads({ area, filters, results, listings, agents, sources, tags, chosen, buyerStages = {} }: BuyerLeadsProps) {
    const { flash } = usePage<SharedData>().props;
    const [f, setF] = useState<Record<string, string>>({ sort: 'score', ...filters });
    const base = `/${area}/buyer-leads`;
    const board = area !== 'seller' && filters.view === 'board';
    const toggle = () => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, view: board ? '' : 'board', page: '' }).filter(([, v]) => v !== '' && v !== undefined),
        );
        router.get(base, query, { preserveScroll: true });
    };
    const set = (k: string, v: string) => setF((d) => ({ ...d, [k]: v }));
    const apply = (e?: FormEvent, page?: number) => {
        e?.preventDefault();
        const query = Object.fromEntries(Object.entries({ ...f, page: page ? String(page) : '' }).filter(([, v]) => v !== '' && v !== undefined));
        router.get(base, query, { preserveScroll: true, preserveState: true });
    };

    return (
        <BackOfficeShell area={area} title="Buyer leads" wide={board}>
            <PageHeader
                title="Buyer leads"
                description="Everyone who enquired, booked or came through, one row per buyer and home, with how likely they are to buy and why."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <form
                onSubmit={apply}
                className="border-brand-line mb-5 grid gap-3 rounded-2xl border bg-white p-4 sm:grid-cols-2 lg:grid-cols-4"
                aria-label="Search and filter"
            >
                <label className="text-sm font-medium sm:col-span-2">
                    Search name, email or mobile
                    <input type="search" className={field} value={f.q ?? ''} onChange={(e) => set('q', e.target.value)} />
                </label>
                <label className="text-sm font-medium">
                    Home
                    <select className={field} value={f.listing ?? ''} onChange={(e) => set('listing', e.target.value)}>
                        <option value="">All homes</option>
                        {listings.map((l) => (
                            <option key={l.id} value={l.id}>
                                {l.address}
                            </option>
                        ))}
                    </select>
                </label>
                {agents.length > 0 && (
                    <label className="text-sm font-medium">
                        Agent
                        <select className={field} value={f.agent ?? ''} onChange={(e) => set('agent', e.target.value)}>
                            <option value="">All agents</option>
                            {agents.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label className="text-sm font-medium">
                    Came from
                    <select className={field} value={f.source ?? ''} onChange={(e) => set('source', e.target.value)}>
                        <option value="">Anywhere</option>
                        {Object.entries(sources).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    How keen
                    <select className={field} value={f.band ?? ''} onChange={(e) => set('band', e.target.value)}>
                        <option value="">All</option>
                        <option value="hot">Hot (70+)</option>
                        <option value="warm">Warm (40–69)</option>
                        <option value="cold">Cold (under 40)</option>
                    </select>
                </label>
                <div className="grid grid-cols-2 gap-2">
                    <label className="text-sm font-medium">
                        Score from
                        <input inputMode="numeric" className={field} value={f.min ?? ''} onChange={(e) => set('min', e.target.value)} />
                    </label>
                    <label className="text-sm font-medium">
                        to
                        <input inputMode="numeric" className={field} value={f.max ?? ''} onChange={(e) => set('max', e.target.value)} />
                    </label>
                </div>
                <div className="grid grid-cols-2 gap-2">
                    <label className="text-sm font-medium">
                        From
                        <input type="date" className={field} value={f.from ?? ''} onChange={(e) => set('from', e.target.value)} />
                    </label>
                    <label className="text-sm font-medium">
                        To
                        <input type="date" className={field} value={f.to ?? ''} onChange={(e) => set('to', e.target.value)} />
                    </label>
                </div>
                <label className="text-sm font-medium">
                    Followed up
                    <select className={field} value={f.followed ?? ''} onChange={(e) => set('followed', e.target.value)}>
                        <option value="">Either</option>
                        <option value="no">Not yet</option>
                        <option value="yes">Yes</option>
                    </select>
                </label>
                <label className="text-sm font-medium">
                    Tag
                    <select className={field} value={f.tag ?? ''} onChange={(e) => set('tag', e.target.value)}>
                        <option value="">Any</option>
                        {Object.entries(tags).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    Sort by
                    <select className={field} value={f.sort ?? 'score'} onChange={(e) => set('sort', e.target.value)}>
                        <option value="score">Most likely first</option>
                        <option value="recent">Most recent first</option>
                    </select>
                </label>
                <div className="flex items-end gap-2">
                    <button
                        type="submit"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Show buyers
                    </button>
                    {/* Sprint 61.1 (QA v13): only once a search or filter is set. */}
                    {filtersSet(f) && (
                        <button
                            type="button"
                            className="text-sm underline"
                            onClick={() => {
                                setF({ sort: 'score' });
                                router.get(base, {}, { preserveScroll: true });
                            }}
                        >
                            Clear
                        </button>
                    )}
                </div>
            </form>

            {chosen && (
                <SectionCard title={`Report for ${chosen.address}`} className="mb-5">
                    <div className="flex flex-wrap items-center gap-4 text-sm">
                        <a href={`${base}/listings/${chosen.id}/report.pdf`} className="inline-flex items-center gap-1 font-medium underline">
                            <Download className="size-4" aria-hidden="true" /> Vendor report (PDF, no contact details)
                        </a>
                        {area !== 'seller' && (
                            <a href={`${base}/listings/${chosen.id}/buyers.csv`} className="inline-flex items-center gap-1 font-medium underline">
                                <Download className="size-4" aria-hidden="true" /> All buyers (CSV, for your team)
                            </a>
                        )}
                        {area !== 'seller' && chosen.agency && (
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={chosen.seller_names}
                                    onChange={(e) =>
                                        router.put(`${base}/listings/${chosen.id}/seller-names`, { show: e.target.checked }, { preserveScroll: true })
                                    }
                                />
                                The seller sees buyers’ names (never email or phone)
                            </label>
                        )}
                    </div>
                </SectionCard>
            )}

            {area !== 'seller' && (
                <p className="mb-3 text-sm">
                    <button type="button" className="underline" onClick={toggle}>
                        {board ? 'Show as a list' : 'Show as a board'}
                    </button>
                </p>
            )}
            {board ? (
                <BuyerBoard base={base} rows={results.rows} stages={buyerStages} showAgent />
            ) : (
                <SectionCard title={`${results.total} ${results.total === 1 ? 'buyer' : 'buyers'}`}>
                    {results.rows.length === 0 ? (
                        <p className="text-brand-muted text-sm">No buyers match. Try clearing a filter.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {results.rows.map((r) => (
                                <LeadRow key={r.id} row={r} showAgent={area !== 'seller'} />
                            ))}
                        </ul>
                    )}
                    {results.pages > 1 && (
                        <nav aria-label="Pages" className="mt-4 flex items-center gap-3 text-sm">
                            <button
                                type="button"
                                disabled={results.page <= 1}
                                className="underline disabled:opacity-40"
                                onClick={() => apply(undefined, results.page - 1)}
                            >
                                Previous
                            </button>
                            <span>
                                Page {results.page} of {results.pages}
                            </span>
                            <button
                                type="button"
                                disabled={results.page >= results.pages}
                                className="underline disabled:opacity-40"
                                onClick={() => apply(undefined, results.page + 1)}
                            >
                                Next
                            </button>
                        </nav>
                    )}
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}

function LeadRow({ row, showAgent }: { row: BuyerLeadRow; showAgent: boolean }) {
    return (
        <li className="grid gap-2 py-3 text-sm md:grid-cols-[1.4fr_1fr_auto]">
            <div>
                <p className="font-semibold">{row.name}</p>
                {(row.email || row.phone) && <p className="text-brand-muted">{[row.phone, row.email].filter(Boolean).join(' · ')}</p>}
                <p className="text-brand-muted">
                    {row.listing.address} · {row.source}
                    {row.visits > 0 ? ` · ${row.visits} ${row.visits === 1 ? 'visit' : 'visits'}` : ''}
                    {showAgent && row.agent ? ` · ${row.agent}` : ''}
                </p>
            </div>
            <div>
                {row.score !== null ? (
                    <details>
                        <summary className="cursor-pointer">
                            <span className={`mr-2 rounded-full px-2 py-0.5 text-xs font-semibold ${BAND_STYLE[row.band ?? ''] ?? ''}`}>
                                {BANDS[row.band ?? ''] ?? ''}
                            </span>
                            {row.score}/100
                        </summary>
                        <ul className="text-brand-muted mt-1 space-y-0.5 text-xs">
                            {row.reasons.map((x) => (
                                <li key={x.key}>
                                    {x.label} ({x.points > 0 ? `+${x.points}` : x.points})
                                </li>
                            ))}
                        </ul>
                    </details>
                ) : (
                    <span className="text-brand-muted">Not scored yet</span>
                )}
            </div>
            <p className="font-medium md:text-right">
                {row.next}
                {!row.answered && <span className="text-tone-red-fg block text-xs">Not answered yet</span>}
            </p>
        </li>
    );
}
