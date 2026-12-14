import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AgentToolsProps {
    tools: Record<string, string>;
    everyone: Record<string, boolean | null>;
    defaults: Record<string, boolean>;
    team: {
        id: number;
        name: string;
        role: string | null;
        overrides: Record<string, boolean>;
        effective: Record<string, boolean>;
        switched_off: string | null;
        overview: {
            open_deals: number;
            on_plans: number;
            bookings_week: number;
            ad_spend: number;
            listings: number;
            sales: number;
            appraisals: number;
            calls: number;
        };
    }[];
    controls: {
        ad_budget_per_agent: number | null;
        texts_per_agent: number | null;
        spend_without_approval: number[];
        newsletter_approval: boolean;
        sending_paused: string | null;
    };
    locks: { website: string; website_approval: boolean; contact_sharing: string };
    waiting: { ads: number; newsletters: number; plans: number; websites: number };
    exports: { id: number; name: string; at: string }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const lockLabel: Record<string, string> = {
    content: 'they change the words and photos only',
    layout: 'they can also move sections',
    full: 'they can change everything',
};

/** One "Agent tools" page for the principal (Sprint 33.9). */
export default function AgentTools({ tools, everyone, defaults, team, controls, locks, waiting, exports }: AgentToolsProps) {
    const [limits, setLimits] = useState({
        ad_budget_per_agent: controls.ad_budget_per_agent === null ? '' : String(controls.ad_budget_per_agent),
        texts_per_agent: controls.texts_per_agent === null ? '' : String(controls.texts_per_agent),
        spend_without_approval: controls.spend_without_approval,
        newsletter_approval: controls.newsletter_approval,
    });
    const [leaving, setLeaving] = useState<number | ''>('');
    const [to, setTo] = useState<number | ''>('');
    const set = (tool: string, user: number | null, value: string) =>
        router.put('/agency/agent-tools/switch', { tool, user_id: user, value }, { preserveScroll: true });
    const leaderboard = [...team].sort(
        (a, b) => b.overview.sales - a.overview.sales || b.overview.listings - a.overview.listings || b.overview.appraisals - a.overview.appraisals,
    );
    const pending: [string, number, string][] = [
        ['ads', waiting.ads, '/agency/ads'],
        ['newsletters', waiting.newsletters, '/agency/newsletters'],
        ['follow-up plans', waiting.plans, '/agency/plans'],
        ['website pages', waiting.websites, '/agency/agent-websites'],
    ];

    return (
        <BackOfficeShell area="agency" title="Agent tools">
            <PageHeader
                title="Agent tools"
                description="Every agent gets a website, booking, contacts, plans, newsletters, mailbox, number, goals, lead briefs and ads. Switch them, set limits, approve and see how the team is going."
                actions={
                    <Link href="/agency/team" className={ghost}>
                        Team
                    </Link>
                }
            />
            <FlashStatus />
            {controls.sending_paused && (
                <p className="bg-tone-red-bg text-tone-red-fg mb-4 rounded-xl p-3 text-sm">
                    Email marketing is paused by Soldly: {controls.sending_paused}
                </p>
            )}
            {pending.some(([, n]) => n > 0) && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    Waiting for you:{' '}
                    {pending
                        .filter(([, n]) => n > 0)
                        .map(([label, n, href], i) => (
                            <span key={label}>
                                {i > 0 && ', '}
                                <Link href={href} className="underline">
                                    {n} {label}
                                </Link>
                            </span>
                        ))}
                </p>
            )}

            <SectionCard title="Which tools are on" className="mb-5">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted">
                                <th className="py-2 pr-3">Tool</th>
                                <th className="py-2 pr-3">Everyone</th>
                                {team.map((m) => (
                                    <th key={m.id} className="py-2 pr-3 whitespace-nowrap">
                                        {m.name}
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
                                    {!defaults[tool] ? (
                                        <td colSpan={team.length + 1} className="text-brand-muted py-2 pr-3">
                                            Not on your plan.{' '}
                                            <Link href="/agency/billing" className="text-brand-green font-semibold underline">
                                                Change plan
                                            </Link>
                                        </td>
                                    ) : (
                                        <>
                                            <td className="py-2 pr-3">
                                                <label className="sr-only" htmlFor={`all-${tool}`}>
                                                    {label} for everyone
                                                </label>
                                                <select
                                                    id={`all-${tool}`}
                                                    className="border-brand-line rounded-lg border bg-white px-2 py-1"
                                                    value={everyone[tool] === null ? 'default' : everyone[tool] ? 'on' : 'off'}
                                                    onChange={(e) => set(tool, null, e.target.value)}
                                                >
                                                    <option value="default">On (plan)</option>
                                                    <option value="on">On</option>
                                                    <option value="off">Off</option>
                                                </select>
                                            </td>
                                            {team.map((m) => (
                                                <td key={m.id} className="py-2 pr-3">
                                                    <label className="sr-only" htmlFor={`t-${tool}-${m.id}`}>
                                                        {label} for {m.name}
                                                    </label>
                                                    <select
                                                        id={`t-${tool}-${m.id}`}
                                                        className="border-brand-line rounded-lg border bg-white px-2 py-1"
                                                        value={tool in m.overrides ? (m.overrides[tool] ? 'on' : 'off') : 'default'}
                                                        onChange={(e) => set(tool, m.id, e.target.value)}
                                                    >
                                                        <option value="default">As everyone ({m.effective[tool] ? 'on' : 'off'})</option>
                                                        <option value="on">On</option>
                                                        <option value="off">Off</option>
                                                    </select>
                                                </td>
                                            ))}
                                        </>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {team.some((m) => m.switched_off) && (
                    <p className="mt-3 text-sm text-red-700">
                        Switched off by Soldly:{' '}
                        {team
                            .filter((m) => m.switched_off)
                            .map((m) => `${m.name} (${m.switched_off})`)
                            .join('; ')}
                    </p>
                )}
            </SectionCard>

            <div className="grid gap-5 xl:grid-cols-2">
                <SectionCard title="Limits and approvals">
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.put(
                                '/agency/agent-tools/controls',
                                {
                                    ...limits,
                                    ad_budget_per_agent: limits.ad_budget_per_agent === '' ? null : Number(limits.ad_budget_per_agent),
                                    texts_per_agent: limits.texts_per_agent === '' ? null : Number(limits.texts_per_agent),
                                },
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <div className="grid grid-cols-2 gap-3">
                            <label className="text-sm font-medium">
                                Ad budget per agent a month ($, blank for no limit)
                                <input
                                    type="number"
                                    min={0}
                                    className={field}
                                    value={limits.ad_budget_per_agent}
                                    onChange={(e) => setLimits({ ...limits, ad_budget_per_agent: e.target.value })}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Texts per agent a month (blank for no limit)
                                <input
                                    type="number"
                                    min={0}
                                    className={field}
                                    value={limits.texts_per_agent}
                                    onChange={(e) => setLimits({ ...limits, texts_per_agent: e.target.value })}
                                />
                            </label>
                        </div>
                        <fieldset className="text-sm">
                            <legend className="font-medium">Can run ads within their limit without asking</legend>
                            {team
                                .filter((m) => m.role === 'agent' || m.role === 'assistant')
                                .map((m) => (
                                    <label key={m.id} className="mt-1 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={limits.spend_without_approval.includes(m.id)}
                                            onChange={(e) =>
                                                setLimits({
                                                    ...limits,
                                                    spend_without_approval: e.target.checked
                                                        ? [...limits.spend_without_approval, m.id]
                                                        : limits.spend_without_approval.filter((id) => id !== m.id),
                                                })
                                            }
                                        />
                                        {m.name}
                                    </label>
                                ))}
                        </fieldset>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={limits.newsletter_approval}
                                onChange={(e) => setLimits({ ...limits, newsletter_approval: e.target.checked })}
                            />
                            Agents’ newsletters need my approval before they go
                        </label>
                        <div>
                            <button type="submit" className={button}>
                                Save limits
                            </button>
                        </div>
                    </form>
                    <ul className="text-brand-muted mt-4 list-disc pl-5 text-sm">
                        <li>
                            Agent websites: {lockLabel[locks.website] ?? locks.website};{' '}
                            {locks.website_approval ? 'you approve the first publish' : 'they publish without approval'}.{' '}
                            <Link href="/agency/agent-websites" className="underline">
                                Change
                            </Link>
                        </li>
                        <li>
                            Follow-up plans: you approve the wording of every plan.{' '}
                            <Link href="/agency/plans" className="underline">
                                Plans
                            </Link>
                        </li>
                        <li>Ads: you approve every ad before anything is spent, except for the agents ticked above.</li>
                        <li>
                            Contacts:{' '}
                            {locks.contact_sharing === 'team' ? 'shared with the team (agents can mark some private)' : 'each agent sees their own'}.
                        </li>
                    </ul>
                </SectionCard>

                <SectionCard title="Team this month">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-2 pr-2">#</th>
                                    <th className="py-2 pr-2">Agent</th>
                                    <th className="py-2 pr-2">Sales</th>
                                    <th className="py-2 pr-2">Listings</th>
                                    <th className="py-2 pr-2">Appraisals</th>
                                    <th className="py-2 pr-2">Calls</th>
                                    <th className="py-2 pr-2">Open deals</th>
                                    <th className="py-2 pr-2">On plans</th>
                                    <th className="py-2 pr-2">Bookings (7 days)</th>
                                    <th className="py-2">Ad spend</th>
                                </tr>
                            </thead>
                            <tbody>
                                {leaderboard.map((m, i) => (
                                    <tr key={m.id} className="border-brand-line border-t">
                                        <td className="py-2 pr-2">{i + 1}</td>
                                        <td className="py-2 pr-2">{m.name}</td>
                                        <td className="py-2 pr-2">{m.overview.sales}</td>
                                        <td className="py-2 pr-2">{m.overview.listings}</td>
                                        <td className="py-2 pr-2">{m.overview.appraisals}</td>
                                        <td className="py-2 pr-2">{m.overview.calls}</td>
                                        <td className="py-2 pr-2">{m.overview.open_deals}</td>
                                        <td className="py-2 pr-2">{m.overview.on_plans}</td>
                                        <td className="py-2 pr-2">{m.overview.bookings_week}</td>
                                        <td className="py-2">${m.overview.ad_spend}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-brand-muted mt-2 text-xs">
                        <Link href="/agency/goals" className="underline">
                            Goals
                        </Link>{' '}
                        shows each agent against their targets.
                    </p>
                </SectionCard>

                <SectionCard title="When someone leaves">
                    <p className="text-sm">
                        Their contacts, deals, listings, follow-up plans, future bookings and tasks move to the person you choose. Their website stays
                        with you, unpublished, and their own domain is released. Their mailbox is disconnected, their number given back and their ads
                        paused.
                    </p>
                    <div className="mt-3 grid grid-cols-2 gap-3">
                        <label className="text-sm font-medium">
                            Who is leaving
                            <select
                                className={field}
                                value={leaving}
                                onChange={(e) => setLeaving(e.target.value === '' ? '' : Number(e.target.value))}
                            >
                                <option value="">Choose</option>
                                {team.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-sm font-medium">
                            Who takes over
                            <select className={field} value={to} onChange={(e) => setTo(e.target.value === '' ? '' : Number(e.target.value))}>
                                <option value="">Choose</option>
                                {team
                                    .filter((m) => m.id !== leaving)
                                    .map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                            </select>
                        </label>
                    </div>
                    <button
                        type="button"
                        className={`${button} mt-3`}
                        disabled={leaving === '' || to === ''}
                        onClick={() => {
                            const who = team.find((m) => m.id === leaving)?.name ?? 'This agent';
                            if (window.confirm(`${who} will lose access, and their work moves over. Go ahead?`)) {
                                router.post('/agency/agent-tools/leave', { leaving, to }, { preserveScroll: true });
                            }
                        }}
                    >
                        Hand over and remove
                    </button>
                </SectionCard>

                <SectionCard title="Requests to export personal contacts">
                    {exports.length === 0 ? (
                        <p className="text-brand-muted text-sm">None. Agents can ask for a copy of the contacts they marked private; you decide.</p>
                    ) : (
                        <ul className="grid gap-2 text-sm">
                            {exports.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>{r.name}</span>
                                    <span className="flex gap-2">
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() =>
                                                router.post(`/agency/agent-tools/exports/${r.id}`, { approve: true }, { preserveScroll: true })
                                            }
                                        >
                                            Approve
                                        </button>
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() =>
                                                router.post(`/agency/agent-tools/exports/${r.id}`, { approve: false }, { preserveScroll: true })
                                            }
                                        >
                                            Refuse
                                        </button>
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
