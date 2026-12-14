import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface FunnelRow {
    group: string;
    shown: number;
    opened: number;
    book_clicked: number;
    booked: number;
    later: number;
    never: number;
    referral_click: number;
    referral_booked: number;
    book_rate: number | null;
    booked_rate: number | null;
    later_rate: number | null;
    never_rate: number | null;
}

export interface McsResultsProps {
    filters: { from: string; to: string; by: string };
    groupings: Record<string, string>;
    funnel: FunnelRow[];
    reach: { month: string; accounts: number; seen: number; engaged: number; seen_pct: number | null; engaged_pct: number | null }[];
    revenue: { group: string; projects: number; value_cents: number }[];
    projects: { id: number; title: string; value_cents: number; won_on: string; source: string; angle: string | null; client: string | null }[];
    tests: { id: number; group: string; headline: string; active: boolean; retired: boolean; shown: number; book_clicked: number }[];
    cards: { id: number; headline: string; angle: string }[];
    angles: Record<string, string>;
    abMinShown: number;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';

const money = (cents: number) => '$' + Math.round(cents / 100).toLocaleString('en-AU');
const pct = (v: number | null) => (v === null ? '–' : `${v}%`);
const SOURCES = { card: 'A general card', tailored: 'A tailored card', referral: 'A recommendation', other: 'Something else' } as const;

/** Admin → MCS partner → Results (Sprint 35.5). */
export default function McsResults({ filters, groupings, funnel, reach, revenue, projects, tests, cards, angles, abMinShown }: McsResultsProps) {
    const { auth, flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const isSuper = auth.isSuperAdmin === true;
    const [range, setRange] = useState(filters);
    const project = useForm({
        title: '',
        value: '',
        won_on: '',
        source: 'card',
        card_id: '',
        angle: '',
        client_email: '',
        referrer_email: '',
        note: '',
    });
    const query = new URLSearchParams(range).toString();
    const latest = reach[reach.length - 1];

    return (
        <BackOfficeShell area="admin" title="MCS results">
            <PageHeader
                title="MCS results"
                description="What the MCS card achieves: who saw it, who booked, and what it led to. The goal is that every agency and agent knows MCS within a year."
                actions={
                    <>
                        <a href="/admin/mcs" className={ghost}>
                            Back to MCS partner
                        </a>
                        <a href={`/admin/mcs/results.csv?${query}`} className={ghost}>
                            Download CSV
                        </a>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            <SectionCard title="Reach" className="mb-5">
                {latest && (
                    <p className="text-sm">
                        <span className="text-2xl font-semibold">{pct(latest.seen_pct)}</span> of {latest.accounts} accounts have seen MCS.{' '}
                        <span className="font-semibold">{pct(latest.engaged_pct)}</span> have booked or recommended it.
                    </p>
                )}
                <div className="mt-3 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Reach by month</caption>
                        <thead className="text-brand-muted">
                            <tr>
                                <th scope="col" className="py-1 pr-3 font-medium">
                                    Month
                                </th>
                                <th scope="col" className="py-1 pr-3 font-medium">
                                    Accounts
                                </th>
                                <th scope="col" className="py-1 pr-3 font-medium">
                                    Seen MCS
                                </th>
                                <th scope="col" className="py-1 font-medium">
                                    Booked or recommended
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {reach.map((r) => (
                                <tr key={r.month} className="border-brand-line border-t">
                                    <td className="py-1 pr-3">{r.month}</td>
                                    <td className="py-1 pr-3">{r.accounts}</td>
                                    <td className="py-1 pr-3">
                                        {r.seen} ({pct(r.seen_pct)})
                                    </td>
                                    <td className="py-1">
                                        {r.engaged} ({pct(r.engaged_pct)})
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <SectionCard title="What people did with the card" className="mb-5">
                <form
                    className="mb-4 flex flex-wrap items-end gap-3 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/mcs/results', range, { preserveScroll: true, preserveState: true });
                    }}
                >
                    <label>
                        <span className="font-medium">From</span>
                        <input type="date" className={field} value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    </label>
                    <label>
                        <span className="font-medium">To</span>
                        <input type="date" className={field} value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                    </label>
                    <label>
                        <span className="font-medium">Group by</span>
                        <select className={field} value={range.by} onChange={(e) => setRange({ ...range, by: e.target.value })}>
                            {Object.entries(groupings).map(([k, label]) => (
                                <option key={k} value={k}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button type="submit" className={button}>
                        Show
                    </button>
                </form>
                {funnel.length === 0 ? (
                    <p className="text-brand-muted text-sm">No cards shown in these dates.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Card results by {groupings[filters.by]}</caption>
                            <thead className="text-brand-muted">
                                <tr>
                                    {[
                                        groupings[filters.by],
                                        'Shown',
                                        'Opened',
                                        'Clicked Book',
                                        'Booked',
                                        'Not now',
                                        'Don’t show again',
                                        'Referrals (booked)',
                                    ].map((h) => (
                                        <th key={h} scope="col" className="py-1 pr-3 font-medium">
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {funnel.map((r) => (
                                    <tr key={r.group} className="border-brand-line border-t">
                                        <th scope="row" className="py-1 pr-3 font-medium">
                                            {r.group}
                                        </th>
                                        <td className="py-1 pr-3">{r.shown}</td>
                                        <td className="py-1 pr-3">{r.opened}</td>
                                        <td className="py-1 pr-3">
                                            {r.book_clicked} ({pct(r.book_rate)})
                                        </td>
                                        <td className="py-1 pr-3">
                                            {r.booked} ({pct(r.booked_rate)})
                                        </td>
                                        <td className="py-1 pr-3">
                                            {r.later} ({pct(r.later_rate)})
                                        </td>
                                        <td className="py-1 pr-3">
                                            {r.never} ({pct(r.never_rate)})
                                        </td>
                                        <td className="py-1">
                                            {r.referral_click} ({r.referral_booked})
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>

            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="A/B tests">
                    <p className="text-brand-muted text-sm">
                        Once every version has been shown {abMinShown} times, the one with the best Book rate stays on.
                    </p>
                    {tests.length === 0 ? (
                        <p className="text-brand-muted mt-2 text-sm">No tests yet. Add a card and choose “Test against another card”.</p>
                    ) : (
                        <ul className="mt-3 space-y-2 text-sm">
                            {tests.map((t) => (
                                <li key={t.id}>
                                    <span className="font-medium">{t.headline}</span>{' '}
                                    <span className="text-brand-muted">
                                        · shown {t.shown}, Book {t.book_clicked}
                                        {t.shown > 0 ? ` (${Math.round((t.book_clicked / t.shown) * 1000) / 10}%)` : ''} ·{' '}
                                        {t.retired ? 'lost' : t.active ? 'running' : 'off'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Projects MCS won">
                    {revenue.length > 0 && (
                        <ul className="mb-3 space-y-1 text-sm">
                            {revenue.map((r) => (
                                <li key={r.group}>
                                    <span className="font-medium">{angles[r.group] ?? r.group}</span>: {r.projects}{' '}
                                    {r.projects === 1 ? 'project' : 'projects'}, {money(r.value_cents)}
                                </li>
                            ))}
                        </ul>
                    )}
                    <ul className="space-y-1 text-sm">
                        {projects.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    {p.title} · {money(p.value_cents)} · {new Date(p.won_on).toLocaleDateString('en-AU')}
                                    {p.client && <span className="text-brand-muted"> · {p.client}</span>}
                                </span>
                                {isSuper && (
                                    <button
                                        type="button"
                                        className="text-brand-muted underline"
                                        onClick={() => router.delete(`/admin/mcs/projects/${p.id}`, { preserveScroll: true })}
                                    >
                                        Remove<span className="sr-only"> {p.title}</span>
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {isSuper && (
                        <form
                            className="mt-4 space-y-3 text-sm"
                            onSubmit={(e) => {
                                e.preventDefault();
                                project.post('/admin/mcs/projects', { preserveScroll: true, onSuccess: () => project.reset() });
                            }}
                        >
                            <p className="font-semibold">Record a project</p>
                            <label className="block">
                                <span className="font-medium">What MCS is building</span>
                                <input className={field} value={project.data.title} onChange={(e) => project.setData('title', e.target.value)} />
                                <InputError message={project.errors.title} />
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="block">
                                    <span className="font-medium">Value (AUD)</span>
                                    <input
                                        inputMode="decimal"
                                        className={field}
                                        value={project.data.value}
                                        onChange={(e) => project.setData('value', e.target.value)}
                                    />
                                    <InputError message={project.errors.value} />
                                </label>
                                <label className="block">
                                    <span className="font-medium">Won on</span>
                                    <input
                                        type="date"
                                        className={field}
                                        value={project.data.won_on}
                                        onChange={(e) => project.setData('won_on', e.target.value)}
                                    />
                                    <InputError message={project.errors.won_on} />
                                </label>
                            </div>
                            <label className="block">
                                <span className="font-medium">It came from</span>
                                <select className={field} value={project.data.source} onChange={(e) => project.setData('source', e.target.value)}>
                                    {Object.entries(SOURCES).map(([k, label]) => (
                                        <option key={k} value={k}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {project.data.source === 'card' && (
                                <label className="block">
                                    <span className="font-medium">Which card</span>
                                    <select
                                        className={field}
                                        value={project.data.card_id}
                                        onChange={(e) => project.setData('card_id', e.target.value)}
                                    >
                                        <option value="">Not sure</option>
                                        {cards.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.headline}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            {project.data.source === 'tailored' && (
                                <label className="block">
                                    <span className="font-medium">Theme</span>
                                    <select className={field} value={project.data.angle} onChange={(e) => project.setData('angle', e.target.value)}>
                                        <option value="">Not sure</option>
                                        {Object.entries(angles).map(([k, name]) => (
                                            <option key={k} value={k}>
                                                {name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="block">
                                <span className="font-medium">Client’s SoldSolo email (optional)</span>
                                <input
                                    type="email"
                                    className={field}
                                    value={project.data.client_email}
                                    onChange={(e) => project.setData('client_email', e.target.value)}
                                />
                            </label>
                            {project.data.source === 'referral' && (
                                <label className="block">
                                    <span className="font-medium">Who recommended MCS (their SoldSolo email)</span>
                                    <input
                                        type="email"
                                        className={field}
                                        value={project.data.referrer_email}
                                        onChange={(e) => project.setData('referrer_email', e.target.value)}
                                    />
                                </label>
                            )}
                            <button type="submit" className={button} disabled={project.processing}>
                                Record project
                            </button>
                        </form>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
