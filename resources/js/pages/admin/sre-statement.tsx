import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Line {
    reference: string;
    date: string;
    listing: string;
    description: string;
    cents: number;
}

interface Reconciled {
    reference: string;
    soldly_cents: number | null;
    sre_cents: number | null;
    result: 'matched' | 'only_soldly' | 'only_sre' | 'differs';
    note: string | null;
}

interface Statement {
    period: string;
    status: 'open' | 'closed';
    closed_at: string | null;
    lines: Line[];
    reconciliation: Reconciled[];
    agency_orders: { date: string; agency: string; listing: string; package: string; cents: number }[];
    totals: {
        lines: number;
        owed_cents: number;
        /** Paid to SRE's Stripe account with the charge (Sprint 48.1). */
        auto_cents?: number;
        membership_cents?: number;
        memberships?: number;
        referral_cents: number;
        net_cents: number;
        sre_figures: boolean;
        unexplained: number;
    };
    referral_percent: number;
}

const money = (c: number | null) =>
    c === null ? '—' : `${c < 0 ? '-' : ''}$${(Math.abs(c) / 100).toLocaleString('en-AU', { minimumFractionDigits: 2 })}`;
const results: Record<Reconciled['result'], string> = {
    matched: 'Matched',
    only_soldly: 'Only in Soldly',
    only_sre: 'Only in SRE',
    differs: 'Amounts differ',
};
const monthName = (p: string) => new Date(`${p}-01T00:00:00`).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' });

function NoteField({ period, row }: { period: string; row: Reconciled }) {
    const [note, setNote] = useState(row.note ?? '');
    return (
        <input
            aria-label={`Note for ${row.reference}`}
            className="border-brand-line w-full rounded-lg border px-2 py-1 text-sm"
            value={note}
            placeholder="Why it differs"
            onChange={(e) => setNote(e.target.value)}
            onBlur={() =>
                note !== (row.note ?? '') &&
                router.put(`/admin/sre-statement/${period}/notes`, { reference: row.reference, note }, { preserveScroll: true })
            }
        />
    );
}

/** Finance: the monthly statement of what Soldly owes socialrealestate.ai (Sprint 32.1). */
export default function SreStatementPage({ statement, months }: { statement: Statement; months: { period: string; closed: boolean }[] }) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const upload = useForm<{ file: File | null }>({ file: null });
    const s = statement;
    const open = s.status === 'open';
    const base = `/admin/sre-statement/${s.period}`;

    return (
        <BackOfficeShell area="admin" title="SRE statement">
            <PageHeader
                title="socialrealestate.ai statement"
                description="What Soldly owes SRE each month for Soldly packages with SRE included, checked against SRE's own figures."
            />
            <AdminMoneyTabs current="socialrealestate.ai (SRE)" />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <InputError message={errors?.period ?? errors?.sre} />
            <label className="mb-4 block max-w-xs text-sm font-medium">
                Month
                <select
                    className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                    value={s.period}
                    onChange={(e) => router.get('/admin/sre-statement', { period: e.target.value })}
                >
                    {months.map((m) => (
                        <option key={m.period} value={m.period}>
                            {monthName(m.period)}
                            {m.closed ? ' (closed)' : ''}
                        </option>
                    ))}
                </select>
            </label>

            <div className="space-y-6">
                <SectionCard title={`${monthName(s.period)} · ${open ? 'Open' : 'Closed'}`}>
                    <dl className="grid gap-3 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-brand-muted">Owed to socialrealestate.ai</dt>
                            <dd className="text-xl font-bold">{money(s.totals.owed_cents)}</dd>
                        </div>
                        {(s.totals.auto_cents ?? 0) !== 0 && (
                            <div>
                                <dt className="text-brand-muted">Already paid to socialrealestate.ai through Stripe</dt>
                                <dd className="text-xl font-bold">{money(s.totals.auto_cents ?? 0)}</dd>
                            </div>
                        )}
                        {(s.totals.membership_cents ?? 0) !== 0 && (
                            <div>
                                <dt className="text-brand-muted">
                                    socialrealestate.ai memberships from {s.totals.memberships ?? 0} people we referred
                                </dt>
                                <dd className="text-xl font-bold">{money(s.totals.membership_cents ?? 0)}</dd>
                            </div>
                        )}
                        {s.totals.referral_cents > 0 && (
                            <>
                                <div>
                                    <dt className="text-brand-muted">Referral fee to Soldly ({s.referral_percent}%)</dt>
                                    <dd className="text-xl font-bold">{money(-s.totals.referral_cents)}</dd>
                                </div>
                                <div>
                                    <dt className="text-brand-muted">Net</dt>
                                    <dd className="text-xl font-bold">{money(s.totals.net_cents)}</dd>
                                </div>
                            </>
                        )}
                    </dl>
                    <div className="mt-4 flex flex-wrap gap-3 text-sm">
                        <a href="/admin/sre-payments" className="font-semibold underline">
                            SRE payments through Stripe
                        </a>
                        <a href={`${base}.pdf`} className="font-semibold underline">
                            Download PDF
                        </a>
                        <a href={`${base}.csv`} className="font-semibold underline">
                            Download CSV
                        </a>
                    </div>
                    {open && (
                        <button
                            type="button"
                            disabled={s.totals.unexplained > 0}
                            onClick={() => router.post(`${base}/close`, {}, { preserveScroll: true })}
                            className="bg-brand-ink mt-4 inline-flex min-h-10 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Close the month and send to SRE
                        </button>
                    )}
                    {open && s.totals.unexplained > 0 && (
                        <p className="text-tone-orange-fg mt-2 text-sm">
                            {s.totals.unexplained} lines differ from SRE's figures. Add a note to each first.
                        </p>
                    )}
                </SectionCard>

                <SectionCard title="Soldly packages with SRE included">
                    {s.lines.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing this month.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Lines owed to socialrealestate.ai</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-1 font-medium">Date</th>
                                    <th className="py-1 font-medium">Order</th>
                                    <th className="py-1 font-medium">Listing</th>
                                    <th className="py-1 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                {s.lines.map((l, i) => (
                                    <tr key={i} className="border-brand-line border-t">
                                        <td className="py-1">{l.date}</td>
                                        <td className="py-1 font-mono text-xs">{l.reference}</td>
                                        <td className="py-1">
                                            {l.listing}
                                            {l.cents < 0 && <span className="text-brand-muted"> · {l.description}</span>}
                                        </td>
                                        <td className="py-1 text-right">{money(l.cents)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </SectionCard>

                <SectionCard title="Check against SRE's figures">
                    {open && (
                        <div className="mb-4 flex flex-wrap items-end gap-3">
                            <button
                                type="button"
                                onClick={() => router.post(`${base}/fetch`, {}, { preserveScroll: true })}
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            >
                                Get SRE's figures
                            </button>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    upload.post(`${base}/figures`, { preserveScroll: true, forceFormData: true });
                                }}
                                className="flex flex-wrap items-end gap-2"
                            >
                                <label className="text-sm">
                                    Or upload their CSV (order reference, amount)
                                    <input
                                        type="file"
                                        accept=".csv,text/csv"
                                        className="mt-1 block text-sm"
                                        onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                    />
                                </label>
                                <button
                                    type="submit"
                                    disabled={!upload.data.file || upload.processing}
                                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium disabled:opacity-60"
                                >
                                    Upload
                                </button>
                                <InputError message={upload.errors.file} />
                            </form>
                        </div>
                    )}
                    {!s.totals.sre_figures ? (
                        <p className="text-brand-muted text-sm">SRE's figures aren't in yet.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Soldly's lines against SRE's figures</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-1 font-medium">Order</th>
                                    <th className="py-1 text-right font-medium">Soldly</th>
                                    <th className="py-1 text-right font-medium">SRE</th>
                                    <th className="py-1 font-medium">Result</th>
                                    <th className="py-1 font-medium">Note</th>
                                </tr>
                            </thead>
                            <tbody>
                                {s.reconciliation.map((r) => (
                                    <tr key={r.reference} className="border-brand-line border-t align-top">
                                        <td className="py-1 font-mono text-xs">{r.reference}</td>
                                        <td className="py-1 text-right">{money(r.soldly_cents)}</td>
                                        <td className="py-1 text-right">{money(r.sre_cents)}</td>
                                        <td className={`py-1 ${r.result === 'matched' ? 'text-tone-green-fg' : 'text-tone-orange-fg'}`}>
                                            {results[r.result]}
                                        </td>
                                        <td className="py-1">
                                            {r.result === 'matched' ? null : open ? <NoteField period={s.period} row={r} /> : r.note}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </SectionCard>

                <SectionCard title="Agencies' SRE orders (SRE bills them directly)">
                    {s.agency_orders.length === 0 ? (
                        <p className="text-brand-muted text-sm">None this month.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {s.agency_orders.map((o, i) => (
                                <li key={i} className="flex flex-wrap justify-between gap-2 py-2">
                                    <span>
                                        {o.date} · {o.agency} · {o.listing}
                                    </span>
                                    <span className="text-brand-muted">
                                        {o.package} · {money(o.cents)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
