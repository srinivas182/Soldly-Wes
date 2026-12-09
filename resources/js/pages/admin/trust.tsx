import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface BriefRow {
    id: number;
    summary: string;
    note: string | null;
    status: string;
    reports: number;
    poster: string;
    licence: string | null;
}

interface ReplyRow {
    id: number;
    kind: string;
    text: string | null;
    reason: string | null;
    sender: string;
    brief: string;
}

interface DisputeRow {
    id: number;
    label: string;
    address: string;
    seller: string;
    agency: string | null;
    price: string;
    price_cents: number;
    paid_by_soldly: boolean;
    reason: string | null;
    done_note: string | null;
    proof: Record<string, unknown> | null;
    messages: number;
}

function Dispute({ d }: { d: DisputeRow }) {
    const [outcome, setOutcome] = useState('charge');
    const [amount, setAmount] = useState('');
    const [note, setNote] = useState('');

    return (
        <li className="grid gap-2 py-3">
            <p className="font-semibold">
                {d.label} · {d.address} · {d.price}
                {d.paid_by_soldly ? ' (paid by Soldly)' : ''}
            </p>
            <p>
                Seller {d.seller} · Agency {d.agency} · {d.messages} messages
            </p>
            <p>Seller says: “{d.reason}”</p>
            {d.done_note && <p className="text-brand-muted">Agency's note: {d.done_note}</p>}
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post(`/admin/trust/help/${d.id}`, { outcome, amount: outcome === 'part' ? amount : null, note }, { preserveScroll: true });
                }}
            >
                <label>
                    Outcome
                    <select
                        className="border-brand-line ml-1 rounded-lg border px-2 py-1"
                        value={outcome}
                        onChange={(e) => setOutcome(e.target.value)}
                    >
                        <option value="charge">Charge in full</option>
                        <option value="part">Charge part</option>
                        <option value="cancel">Cancel, no charge</option>
                    </select>
                </label>
                {outcome === 'part' && (
                    <label>
                        Amount ($)
                        <input
                            className="border-brand-line ml-1 w-24 rounded-lg border px-2 py-1"
                            inputMode="decimal"
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            required
                        />
                    </label>
                )}
                <label className="grow">
                    Note to both
                    <input
                        className="border-brand-line ml-1 w-full rounded-lg border px-2 py-1"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        required
                    />
                </label>
                <button type="submit" className={button}>
                    Settle
                </button>
            </form>
        </li>
    );
}

const button = 'min-h-11 rounded-full border border-brand-ink px-4 text-sm font-semibold';

/** Trust and safety: licence checks for buyer's agents, reported briefs and reported replies. */
export default function Trust({
    licences,
    briefs,
    replies,
    disputes = [],
}: {
    licences: BriefRow[];
    briefs: BriefRow[];
    replies: ReplyRow[];
    disputes?: DisputeRow[];
}) {
    const post = (url: string, data: Record<string, string> = {}) => router.post(url, data, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Trust & safety">
            <PageHeader
                title="Trust & safety"
                description="Get Help problems to settle, buyer's agent licences to check, and briefs and replies people reported."
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title={`Get Help problems (${disputes.length})`}>
                    {disputes.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {disputes.map((d) => (
                                <Dispute key={d.id} d={d} />
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Licences to check (${licences.length})`}>
                    {licences.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {licences.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {b.licence} · {b.poster}
                                        </p>
                                        <p>{b.summary}</p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button type="button" className={button} onClick={() => post(`/admin/trust/briefs/${b.id}/licence`)}>
                                            Licence checked
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Reported briefs (${briefs.length})`}>
                    {briefs.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing reported.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {briefs.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {b.reports} {b.reports === 1 ? 'report' : 'reports'} · {b.status} · {b.poster}
                                        </p>
                                        <p>{b.summary}</p>
                                        {b.note && <p className="text-brand-muted">“{b.note}”</p>}
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'restore' })}
                                        >
                                            Restore
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Reported replies (${replies.length})`}>
                    {replies.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing reported.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {replies.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {r.sender} · {r.kind}
                                        </p>
                                        <p>Brief: {r.brief}</p>
                                        {r.text && <p>Reply: “{r.text}”</p>}
                                        <p className="text-brand-muted">Reason: {r.reason}</p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/replies/${r.id}`, { action: 'dismiss' })}
                                        >
                                            Dismiss
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/replies/${r.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
