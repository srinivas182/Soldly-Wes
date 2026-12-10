import { router } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';

import { formatCentsExact } from '@/lib/money';

export type LotRow = {
    id: number;
    lot_number: string;
    stage: string | null;
    bedrooms: number | null;
    bathrooms: number | null;
    car_spaces: number | null;
    internal_m2: number | null;
    external_m2: number | null;
    land_m2: number | null;
    level: string | null;
    aspect: string | null;
    price_cents: number;
    status: string;
    status_label: string;
    held_until: string | null;
    mine: boolean;
    held_by: string | null;
    currency?: string;
    country?: string;
};

/** Money in the project's currency: AUD as $, others with their code (Sprint 18.5). */
export function formatMoney(cents: number, currency = 'AUD'): string {
    return currency === 'AUD'
        ? formatCentsExact(cents)
        : new Intl.NumberFormat('en-AU', { style: 'currency', currency, maximumFractionDigits: 0 }).format(cents / 100);
}

/** Areas are kept in square metres; US projects show square feet. */
function area(m2: number, country?: string): string {
    return country === 'US' ? `${Math.round(m2 * 10.7639).toLocaleString('en-US')} sq ft` : `${m2} m²`;
}

export type ReservationRow = {
    id: number;
    lot: string;
    agent: string;
    buyer: string;
    buyer_email: string;
    buyer_phone: string | null;
    solicitor: string | null;
    foreign_buyer: boolean;
    notes: string | null;
    price_cents: number;
    commission_cents: number;
    status: string;
    decline_reason: string | null;
    at: string;
    exchanged_at: string | null;
    settled_at: string | null;
};

export type Progress = { lots: number; by_status: Record<string, number>; sold_value_cents: number; available_value_cents: number };

const tone: Record<string, string> = {
    available: 'bg-tone-green-bg text-tone-green-fg',
    held: 'bg-tone-amber-bg',
    reserved: 'bg-tone-blue-bg text-tone-blue-fg',
    exchanged: 'bg-tone-purple-bg',
    settled: 'bg-tone-gray-bg',
    withdrawn: 'bg-tone-gray-bg',
};

export function lotSummary(l: LotRow): string {
    return [
        l.bedrooms !== null ? `${l.bedrooms} bed` : null,
        l.bathrooms !== null ? `${l.bathrooms} bath` : null,
        l.car_spaces !== null ? `${l.car_spaces} car` : null,
        l.internal_m2 !== null ? `${area(l.internal_m2, l.country)} inside` : null,
        l.external_m2 ? `${area(l.external_m2, l.country)} outside` : null,
        l.land_m2 !== null ? `${area(l.land_m2, l.country)} land` : null,
        l.level ? `level ${l.level}` : null,
        l.aspect,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** Counts by status and the value sold, for networks and developers. */
export function ProgressSummary({ progress }: { progress: Progress }) {
    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {(['available', 'held', 'reserved', 'exchanged'] as const).map((s) => (
                <div key={s} className="border-brand-line rounded-xl border bg-white p-3">
                    <dt className="text-brand-muted text-sm capitalize">{s === 'exchanged' ? 'Sold' : s === 'held' ? 'On hold' : s}</dt>
                    <dd className="text-2xl font-bold">{progress.by_status[s] ?? 0}</dd>
                </div>
            ))}
            <div className="col-span-2 text-sm sm:col-span-4">
                {progress.lots} lots · sold {formatCentsExact(progress.sold_value_cents)} · still available{' '}
                {formatCentsExact(progress.available_value_cents)}
            </div>
        </dl>
    );
}

/** The lots, with a filter by status and whatever actions the viewer can take on each. */
export function LotTable({ lots, actions }: { lots: LotRow[]; actions?: (lot: LotRow) => ReactNode }) {
    const [status, setStatus] = useState('all');
    const [beds, setBeds] = useState('any');
    const shown = lots.filter((l) => (status === 'all' || l.status === status) && (beds === 'any' || (l.bedrooms ?? 0) >= Number(beds)));

    return (
        <div>
            <div className="mb-3 flex flex-wrap gap-3 text-sm">
                <label>
                    Show{' '}
                    <select
                        className="border-brand-line rounded-xl border bg-white px-3 py-2"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        <option value="all">All lots</option>
                        <option value="available">Available</option>
                        <option value="held">On hold</option>
                        <option value="reserved">Reserved</option>
                        <option value="exchanged">Sold</option>
                    </select>
                </label>
                <label>
                    Bedrooms{' '}
                    <select className="border-brand-line rounded-xl border bg-white px-3 py-2" value={beds} onChange={(e) => setBeds(e.target.value)}>
                        <option value="any">Any</option>
                        {[1, 2, 3, 4].map((b) => (
                            <option key={b} value={b}>
                                {b}+
                            </option>
                        ))}
                    </select>
                </label>
                <span className="self-center">{shown.length} shown</span>
            </div>
            <ul className="divide-brand-line divide-y text-sm">
                {shown.map((l) => (
                    <li key={l.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                        <span>
                            <span className="font-semibold">Lot {l.lot_number}</span>
                            {l.stage ? ` · ${l.stage}` : ''} · {formatMoney(l.price_cents, l.currency)}
                            <span className="text-brand-muted block">{lotSummary(l)}</span>
                        </span>
                        <span className="flex flex-wrap items-center gap-2">
                            <span className={`rounded-full px-3 py-1 text-xs font-semibold ${tone[l.status] ?? ''}`}>
                                {l.mine ? `${l.status_label} (you)` : l.status_label}
                                {l.held_by && !l.mine ? `: ${l.held_by}` : ''}
                            </span>
                            {actions?.(l)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** Reservations with the decisions the viewer can make. */
export function ReservationList({ reservations, base }: { reservations: ReservationRow[]; base?: string }) {
    const [reason, setReason] = useState('');
    const act = (id: number, action: string) => base && router.post(`${base}/${id}/${action}`, { reason }, { preserveScroll: true });

    if (reservations.length === 0) {
        return <p className="text-brand-muted text-sm">No reservations yet.</p>;
    }

    return (
        <ul className="divide-brand-line divide-y text-sm">
            {reservations.map((r) => (
                <li key={r.id} className="grid gap-2 py-3">
                    <p>
                        <span className="font-semibold">Lot {r.lot}</span> · {r.buyer} ({r.buyer_email}
                        {r.buyer_phone ? `, ${r.buyer_phone}` : ''}) · by {r.agent} · {formatCentsExact(r.price_cents)} ·{' '}
                        <span className="font-semibold">{r.status}</span>
                    </p>
                    {r.foreign_buyer && (
                        <p className="bg-tone-amber-bg rounded-xl p-2">Foreign buyer: foreign investment approval applies (new dwellings only).</p>
                    )}
                    {r.solicitor && <p className="text-brand-muted">Solicitor: {r.solicitor}</p>}
                    {r.notes && <p className="text-brand-muted">“{r.notes}”</p>}
                    {r.decline_reason && <p className="text-brand-muted">Declined: {r.decline_reason}</p>}
                    {base && (
                        <div className="flex flex-wrap gap-2">
                            {r.status === 'requested' && (
                                <>
                                    <button
                                        type="button"
                                        className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                                        onClick={() => act(r.id, 'accept')}
                                    >
                                        Accept
                                    </button>
                                    <input
                                        aria-label={`Reason for declining lot ${r.lot}`}
                                        placeholder="Reason, if declining"
                                        className="border-brand-line rounded-xl border bg-white px-3"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <button
                                        type="button"
                                        className="border-brand-ink min-h-11 rounded-full border px-4 font-semibold"
                                        onClick={() => act(r.id, 'decline')}
                                    >
                                        Decline
                                    </button>
                                </>
                            )}
                            {r.status === 'accepted' && (
                                <button
                                    type="button"
                                    className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                                    onClick={() => act(r.id, 'exchange')}
                                >
                                    Contracts exchanged
                                </button>
                            )}
                            {r.status === 'exchanged' && (
                                <button
                                    type="button"
                                    className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                                    onClick={() => act(r.id, 'settle')}
                                >
                                    Settled
                                </button>
                            )}
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
