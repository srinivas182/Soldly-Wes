import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AdminAgentToolsProps {
    tools: Record<string, string>;
    plans: { slug: string; name: string }[];
    off_by_plan: Record<string, string[]>;
    library: { plans: Record<string, string>; plans_off: string[]; templates: Record<string, string>; templates_off: string[] };
    prices: { number_cents: number; unsubscribe_percent: number; complaint_percent: number };
    health: {
        agency_id: number;
        agency: string;
        sent: number;
        unsubscribe_percent: number;
        complaint_percent: number;
        failed_ads: number;
        overspend_ads: number;
        paused: string | null;
        switched_off: string | null;
    }[];
    switched_off: { id: number; agency: string; agent: string | null; reason: string; created_at: string }[];
    period: string;
    usage: { agency_id: number; agency: string; texts: number; numbers: number; ad_spend_cents: number; ad_margin_cents: number }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-9 items-center rounded-full border bg-white px-3 text-sm font-medium';
const dollars = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-AU')}`;
const toggle = (list: string[], key: string, on: boolean) => (on ? [...list.filter((k) => k !== key), key] : list.filter((k) => k !== key));

/** HQ over the agent tools (Sprint 33.9). */
export default function AdminAgentTools({ tools, plans, off_by_plan, library, prices, health, switched_off, period, usage }: AdminAgentToolsProps) {
    const [off, setOff] = useState<Record<string, string[]>>(off_by_plan);
    const [plansOff, setPlansOff] = useState(library.plans_off);
    const [templatesOff, setTemplatesOff] = useState(library.templates_off);
    const [p, setP] = useState({
        number: String(prices.number_cents / 100),
        unsub: String(prices.unsubscribe_percent),
        complaint: String(prices.complaint_percent),
    });
    const [reason, setReason] = useState('');
    const total = usage.reduce(
        (t, u) => ({
            texts: t.texts + u.texts,
            numbers: t.numbers + u.numbers,
            spend: t.spend + u.ad_spend_cents,
            margin: t.margin + u.ad_margin_cents,
        }),
        {
            texts: 0,
            numbers: 0,
            spend: 0,
            margin: 0,
        },
    );

    return (
        <BackOfficeShell area="admin" title="Agent tools">
            <PageHeader
                title="Agent tools"
                description="Defaults for each plan, prices, sending health, switch-offs, and usage and revenue."
                actions={
                    <Link
                        href="/admin/academy"
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                    >
                        Academy
                    </Link>
                }
            />
            <FlashStatus />

            <SectionCard title="Sending health (last 30 days)" className="mb-5">
                <p className="text-brand-muted mb-2 text-sm">
                    Email marketing pauses by itself when unsubscribes pass {prices.unsubscribe_percent}% or spam complaints pass{' '}
                    {prices.complaint_percent}% (from 200 emails).
                </p>
                <label className="mb-3 block text-sm">
                    Reason, for a pause or switch-off
                    <input className={field} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                </label>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted">
                                <th className="py-2 pr-3">Agency</th>
                                <th className="py-2 pr-3">Emails</th>
                                <th className="py-2 pr-3">Unsubscribed</th>
                                <th className="py-2 pr-3">Complaints</th>
                                <th className="py-2 pr-3">Ads failed</th>
                                <th className="py-2 pr-3">Over budget</th>
                                <th className="py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {health.map((h) => (
                                <tr key={h.agency_id} className="border-brand-line border-t">
                                    <td className="py-2 pr-3">
                                        {h.agency}
                                        {h.paused && <span className="block text-xs text-red-700">Sending paused: {h.paused}</span>}
                                        {h.switched_off && <span className="block text-xs text-red-700">Switched off: {h.switched_off}</span>}
                                    </td>
                                    <td className="py-2 pr-3">{h.sent}</td>
                                    <td className="py-2 pr-3">{h.unsubscribe_percent}%</td>
                                    <td className="py-2 pr-3">{h.complaint_percent}%</td>
                                    <td className="py-2 pr-3">{h.failed_ads}</td>
                                    <td className="py-2 pr-3">{h.overspend_ads}</td>
                                    <td className="py-2">
                                        <span className="flex flex-wrap gap-1">
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() =>
                                                    router.post(
                                                        `/admin/agent-tools/sending/${h.agency_id}`,
                                                        { paused: !h.paused, reason: reason || null },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                {h.paused ? 'Resume sending' : 'Pause sending'}
                                            </button>
                                            {!h.switched_off && (
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    disabled={reason.trim() === ''}
                                                    onClick={() =>
                                                        router.post(
                                                            '/admin/agent-tools/switch-off',
                                                            { agency_id: h.agency_id, reason },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Switch tools off
                                                </button>
                                            )}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {switched_off.length > 0 && (
                    <ul className="mt-4 grid gap-2 text-sm">
                        {switched_off.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    {s.agent ? `${s.agent} at ${s.agency}` : s.agency}: {s.reason}
                                </span>
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => router.post(`/admin/agent-tools/switch-on/${s.id}`, {}, { preserveScroll: true })}
                                >
                                    Switch back on
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>

            <div className="grid gap-5 xl:grid-cols-2">
                <SectionCard title="What each plan includes">
                    <p className="text-brand-muted mb-2 text-sm">
                        Untick to leave a tool or feature out of a plan. Agencies can switch tools off for their team, but never turn on what their
                        plan leaves out. The pricing page shows the same list.
                    </p>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-2 pr-3">Tool</th>
                                    {plans.map((pl) => (
                                        <th key={pl.slug} className="py-2 pr-3">
                                            {pl.name}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {Object.entries(tools).map(([tool, label]) => (
                                    <tr key={tool} className="border-brand-line border-t">
                                        <th scope="row" className="py-2 pr-3 font-medium">
                                            {label}
                                        </th>
                                        {plans.map((pl) => (
                                            <td key={pl.slug} className="py-2 pr-3">
                                                <input
                                                    type="checkbox"
                                                    aria-label={`${label} on for ${pl.name}`}
                                                    checked={!(off[pl.slug] ?? []).includes(tool)}
                                                    onChange={(e) =>
                                                        setOff({ ...off, [pl.slug]: toggle(off[pl.slug] ?? [], tool, !e.target.checked) })
                                                    }
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <fieldset className="mt-4 text-sm">
                        <legend className="font-medium">Ready-made follow-up plans for new agencies</legend>
                        {Object.entries(library.plans).map(([k, name]) => (
                            <label key={k} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={!plansOff.includes(k)}
                                    onChange={(e) => setPlansOff(toggle(plansOff, k, !e.target.checked))}
                                />
                                {name}
                            </label>
                        ))}
                    </fieldset>
                    <fieldset className="mt-4 text-sm">
                        <legend className="font-medium">Newsletter templates</legend>
                        {Object.entries(library.templates).map(([k, name]) => (
                            <label key={k} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={!templatesOff.includes(k)}
                                    onChange={(e) => setTemplatesOff(toggle(templatesOff, k, !e.target.checked))}
                                />
                                {name}
                            </label>
                        ))}
                    </fieldset>
                    <button
                        type="button"
                        className={`${button} mt-4`}
                        onClick={() =>
                            router.put(
                                '/admin/agent-tools/defaults',
                                { off_by_plan: off, plans_off: plansOff, templates_off: templatesOff },
                                { preserveScroll: true },
                            )
                        }
                    >
                        Save defaults
                    </button>
                </SectionCard>

                <div className="grid content-start gap-5">
                    <SectionCard title="Prices and limits">
                        <form
                            className="grid gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.put(
                                    '/admin/agent-tools/prices',
                                    {
                                        number_cents: Math.round(Number(p.number) * 100),
                                        unsubscribe_percent: Number(p.unsub),
                                        complaint_percent: Number(p.complaint),
                                    },
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            <label className="text-sm font-medium">
                                Own text number, a month ($, 0 for free)
                                <input
                                    type="number"
                                    min={0}
                                    step="0.5"
                                    className={field}
                                    value={p.number}
                                    onChange={(e) => setP({ ...p, number: e.target.value })}
                                />
                            </label>
                            <div className="grid grid-cols-2 gap-3">
                                <label className="text-sm font-medium">
                                    Pause at unsubscribes (%)
                                    <input
                                        type="number"
                                        min={0.1}
                                        step="0.1"
                                        className={field}
                                        value={p.unsub}
                                        onChange={(e) => setP({ ...p, unsub: e.target.value })}
                                    />
                                </label>
                                <label className="text-sm font-medium">
                                    Pause at complaints (%)
                                    <input
                                        type="number"
                                        min={0.01}
                                        step="0.01"
                                        className={field}
                                        value={p.complaint}
                                        onChange={(e) => setP({ ...p, complaint: e.target.value })}
                                    />
                                </label>
                            </div>
                            <p className="text-brand-muted text-xs">
                                Text prices are on Plans and pricing; the ad margin is on Billing → Ads and margin.
                            </p>
                            <div>
                                <button type="submit" className={button}>
                                    Save
                                </button>
                            </div>
                        </form>
                    </SectionCard>

                    <SectionCard title="Usage and revenue">
                        <label className="text-sm">
                            Month
                            <input
                                type="month"
                                className={field}
                                value={period}
                                onChange={(e) =>
                                    e.target.value && router.get('/admin/agent-tools', { month: e.target.value }, { preserveScroll: true })
                                }
                            />
                        </label>
                        <div className="mt-3 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="text-brand-muted">
                                        <th className="py-2 pr-3">Agency</th>
                                        <th className="py-2 pr-3">Text parts</th>
                                        <th className="py-2 pr-3">Numbers</th>
                                        <th className="py-2 pr-3">Ad spend</th>
                                        <th className="py-2">Margin</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {usage.map((u) => (
                                        <tr key={u.agency_id} className="border-brand-line border-t">
                                            <td className="py-2 pr-3">{u.agency}</td>
                                            <td className="py-2 pr-3">{u.texts}</td>
                                            <td className="py-2 pr-3">{u.numbers}</td>
                                            <td className="py-2 pr-3">{dollars(u.ad_spend_cents)}</td>
                                            <td className="py-2">{dollars(u.ad_margin_cents)}</td>
                                        </tr>
                                    ))}
                                    <tr className="border-brand-line border-t font-semibold">
                                        <td className="py-2 pr-3">All agencies</td>
                                        <td className="py-2 pr-3">{total.texts}</td>
                                        <td className="py-2 pr-3">{total.numbers}</td>
                                        <td className="py-2 pr-3">{dollars(total.spend)}</td>
                                        <td className="py-2">{dollars(total.margin)}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}
