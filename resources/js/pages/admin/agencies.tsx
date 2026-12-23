import { Link, router, useForm } from '@inertiajs/react';
import { Building2, ExternalLink, X } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { button, buttonPrimary, Fact, Initials, Pill, type PillTone, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { plural } from '@/lib/plural';
import { cn } from '@/lib/utils';

interface Health {
    score: number;
    parts: { signed_in: boolean; listings_live: boolean; replies_on_time: boolean; paid_up: boolean };
    agents: number;
    people: number;
    listings: number;
    last_active: string | null;
}

export interface AgencyRow {
    id: number;
    name: string;
    legal_name: string | null;
    abn: string | null;
    abn_checked: boolean;
    gst_registered: boolean;
    email: string | null;
    phone: string | null;
    licence_number: string | null;
    licence_state: string | null;
    licence_verified_at: string | null;
    plan: string | null;
    interval: string | null;
    subscription_status: string | null;
    subscription_label: string | null;
    monthly_cents?: number | null;
    trial_days_left: number | null;
    trial_ends_at?: string | null;
    trial_extensions?: { days: number; reason: string; by: string; at: string }[];
    has_card: boolean;
    storefront_url: string | null;
    created_at: string | null;
    health?: Health | null;
}

export interface Panel {
    id: number;
    name: string;
    legal_name: string | null;
    state: string | null;
    since: string | null;
    licence: string | null;
    licence_verified: boolean;
    abn: string | null;
    plan: string | null;
    status: string | null;
    status_label: string | null;
    monthly_cents: number | null;
    next_invoice: string | null;
    trial_days_left: number | null;
    has_card: boolean;
    health: Health;
    sold_this_month: number;
    waiting_buyers: number;
    ai_credits: { left: number; included: number };
    principal: { name: string; email: string; phone: string | null } | null;
    website: string | null;
    support_grant: { id: number; until: string } | null;
    activity: { what: string; at: string; times?: number }[];
}

interface AgenciesProps {
    agencies: { data: AgencyRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filter: string | null;
    q?: string;
    counts: Record<string, number>;
    panel?: Panel | null;
    call_below?: number;
}

const FILTERS: [string, string][] = [
    ['all', 'All'],
    ['paying', 'Paying'],
    ['trial', 'On trial'],
    ['attention', 'Needs attention'],
    ['licence', 'Licence to check'],
    ['left', 'Left'],
];

export const statusTone: Record<string, PillTone> = { trialing: 'message', active: 'green', past_due: 'amber', paused: 'red', cancelled: 'grey' };

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : '–');

/** "Today", "Yesterday", "3 days ago". */
export function ago(iso: string | null, now = Date.now()): string {
    if (!iso) return 'Never';
    const days = Math.floor((now - new Date(iso).getTime()) / 86_400_000);
    return days <= 0 ? 'Today' : days === 1 ? 'Yesterday' : `${days} days ago`;
}

function HealthBar({ health, callBelow }: { health: Health | null | undefined; callBelow: number }) {
    if (!health) return <span className="text-brand-muted">–</span>;
    const low = health.score < callBelow;
    return (
        <span className="inline-flex items-center gap-2" title={low ? 'Under 50: call them' : undefined}>
            <span className="bg-brand-cream h-1.5 w-12 overflow-hidden rounded-full" aria-hidden>
                <span className={cn('block h-full rounded-full', low ? 'bg-orange-600' : 'bg-brand-green')} style={{ width: `${health.score}%` }} />
            </span>
            <span className={cn('text-sm tabular-nums', low && 'font-semibold text-orange-800')}>{health.score}</span>
        </span>
    );
}

/** HQ's agencies (Sprint 59.4): every agency, its plan and health, and a panel with everything about the one you pick. */
export default function Agencies({ agencies, filter, q = '', counts, panel = null, call_below: callBelow = 50 }: AgenciesProps) {
    const [search, setSearch] = useState(q);
    const current = filter ?? 'all';
    const query = (extra: Record<string, string | number | undefined>) => {
        const params: Record<string, string | number> = {};
        if (current !== 'all') params.filter = current;
        if (search.trim() !== '') params.q = search.trim();
        for (const [k, v] of Object.entries(extra)) if (v !== undefined) params[k] = v;
        return params;
    };
    const open = (id: number) => router.get('/admin/agencies', query({ agency: id }), { preserveState: true, preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Agencies">
            <PageHeader
                title="Agencies"
                description="Every agency, its plan, how it’s going and what it pays. Pick one to see everything about it."
            />
            <StatStrip
                stats={[
                    { label: 'Agencies', value: counts.all ?? agencies.total },
                    { label: 'Paying', value: counts.paying ?? 0 },
                    { label: 'On trial', value: counts.trial ?? 0 },
                    { label: 'Needs attention', value: counts.attention ?? 0, tone: (counts.attention ?? 0) > 0 ? 'alert' : 'normal' },
                ]}
            />
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <nav aria-label="Show" className="flex flex-wrap gap-2">
                    {FILTERS.map(([key, label]) => (
                        <Link
                            key={key}
                            href={key === 'all' ? '/admin/agencies' : `/admin/agencies?filter=${key}`}
                            aria-current={current === key ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm font-semibold',
                                current === key ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line hover:bg-brand-mint bg-white',
                            )}
                        >
                            {label}
                            {counts[key] !== undefined && (
                                <span className={cn('ml-1.5', current === key ? 'text-white/80' : 'text-brand-muted')}>{counts[key]}</span>
                            )}
                        </Link>
                    ))}
                </nav>
                <form
                    role="search"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/agencies', query({}), { preserveState: true });
                    }}
                >
                    <label htmlFor="agency-search" className="sr-only">
                        Search agencies
                    </label>
                    <input
                        id="agency-search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Name, licence or email"
                        className="border-brand-line min-h-10 w-64 rounded-xl border bg-white px-3 text-sm"
                    />
                </form>
            </div>

            {agencies.data.length === 0 ? (
                <EmptyState icon={Building2} title="No agencies here">
                    Agencies that sign up appear here.
                </EmptyState>
            ) : (
                <div className={cn('grid items-start gap-5', panel && 'xl:grid-cols-[minmax(0,1fr)_360px]')}>
                    <div className="border-brand-line relative overflow-x-auto rounded-2xl border bg-white">
                        <table className={cn('w-full text-sm', panel ? 'min-w-[560px]' : 'min-w-[760px]')}>
                            <caption className="sr-only">Agencies</caption>
                            <thead className="bg-brand-cream/60 text-brand-muted text-left text-xs">
                                <tr>
                                    <th className="px-4 py-3 font-semibold">Agency</th>
                                    <th className="px-3 py-3 font-semibold">Plan</th>
                                    <th className="px-3 py-3 font-semibold">Status</th>
                                    {!panel && <th className="px-3 py-3 text-right font-semibold">People</th>}
                                    <th className="px-3 py-3 text-right font-semibold">Live listings</th>
                                    <th className="px-3 py-3 text-right font-semibold">A month</th>
                                    {!panel && <th className="px-3 py-3 font-semibold">Last sign-in</th>}
                                    <th className="px-3 py-3 font-semibold">Health</th>
                                </tr>
                            </thead>
                            <tbody className="divide-brand-line divide-y">
                                {agencies.data.map((a) => (
                                    <tr key={a.id} className={cn('hover:bg-brand-cream/60', panel?.id === a.id && 'bg-brand-mint/50')}>
                                        <td className="px-4 py-3">
                                            <button
                                                type="button"
                                                onClick={() => open(a.id)}
                                                className="flex items-center gap-3 text-left"
                                                aria-current={panel?.id === a.id ? 'true' : undefined}
                                            >
                                                <Initials name={a.name} />
                                                <span>
                                                    <span className="block font-semibold whitespace-nowrap hover:underline">{a.name}</span>
                                                    <span className="text-brand-muted block text-xs">
                                                        {a.licence_state ?? '–'}
                                                        {!a.licence_verified_at && ' · licence to check'}
                                                    </span>
                                                </span>
                                            </button>
                                        </td>
                                        <td className="px-3 py-3 whitespace-nowrap">{a.plan ?? '–'}</td>
                                        <td className="px-3 py-3 whitespace-nowrap">
                                            {a.subscription_status ? (
                                                <Pill tone={statusTone[a.subscription_status] ?? 'grey'}>
                                                    {a.subscription_label}
                                                    {a.subscription_status === 'trialing' && a.trial_days_left !== null
                                                        ? ` · ${plural(a.trial_days_left, 'day')}`
                                                        : ''}
                                                </Pill>
                                            ) : (
                                                <Pill tone="grey">No plan</Pill>
                                            )}
                                        </td>
                                        {!panel && <td className="px-3 py-3 text-right tabular-nums">{a.health?.people ?? '–'}</td>}
                                        <td className="px-3 py-3 text-right tabular-nums">{a.health?.listings ?? '–'}</td>
                                        <td className="px-3 py-3 text-right whitespace-nowrap tabular-nums">
                                            {a.subscription_status === 'active' || a.subscription_status === 'past_due'
                                                ? formatCents(a.monthly_cents ?? 0)
                                                : '–'}
                                        </td>
                                        {!panel && <td className="px-3 py-3 whitespace-nowrap">{ago(a.health?.last_active ?? null)}</td>}
                                        <td className="px-3 py-3">
                                            <HealthBar health={a.health} callBelow={callBelow} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <p className="text-brand-muted border-brand-line border-t px-4 py-3 text-xs">
                            Health is out of 100: someone signed in this week, a listing is live, no buyer waiting over a day, and the plan is paid
                            up. Under {callBelow} means call them.
                        </p>
                    </div>
                    {panel && (
                        <AgencyPanel
                            panel={panel}
                            row={agencies.data.find((r) => r.id === panel.id) ?? null}
                            onClose={() => router.get('/admin/agencies', query({}), { preserveState: true, preserveScroll: true })}
                        />
                    )}
                </div>
            )}
            {agencies.links.length > 3 && (
                <nav aria-label="Pages" className="mt-5 flex flex-wrap gap-2">
                    {agencies.links.map((l, i) =>
                        l.url ? (
                            <Link
                                key={i}
                                href={l.url}
                                className={cn(
                                    'inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm',
                                    l.active ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line bg-white',
                                )}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ) : null,
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}

/** Everything about one agency, with what HQ can do for it. */
export function AgencyPanel({ panel, row, onClose }: { panel: Panel; row: AgencyRow | null; onClose: () => void }) {
    return (
        <section aria-label={panel.name} className="border-brand-line rounded-2xl border bg-white p-5 xl:sticky xl:top-4">
            <div className="flex items-start gap-3">
                <Initials name={panel.name} size="lg" />
                <div className="min-w-0 flex-1">
                    <h2 className="font-display text-xl font-bold">{panel.name}</h2>
                    <p className="text-brand-muted text-sm">
                        {[panel.legal_name, panel.state, panel.since ? `since ${date(panel.since)}` : null].filter(Boolean).join(' · ')}
                    </p>
                </div>
                <button type="button" onClick={onClose} className="hover:bg-brand-cream rounded-lg p-1.5" aria-label="Close">
                    <X className="size-4" aria-hidden />
                </button>
            </div>
            <div className="mt-3 flex flex-wrap gap-1.5">
                {panel.status_label && <Pill tone={statusTone[panel.status ?? ''] ?? 'grey'}>{panel.status_label}</Pill>}
                <Pill tone={panel.licence_verified ? 'green' : 'amber'}>{panel.licence_verified ? 'Licence verified' : 'Licence to check'}</Pill>
                <Pill tone={panel.health.score < 50 ? 'amber' : 'grey'}>Health {panel.health.score}</Pill>
            </div>

            <div className="mt-4 grid grid-cols-2 gap-2">
                <Fact label="Plan">
                    {panel.plan ? `${panel.plan}${panel.monthly_cents ? ` · ${formatCents(panel.monthly_cents)} a month` : ''}` : 'No plan'}
                </Fact>
                <Fact label={panel.status === 'trialing' ? 'Trial ends' : 'Next invoice'}>{date(panel.next_invoice)}</Fact>
                <Fact label="Team">
                    {plural(panel.health.people, 'person', 'people')}, {plural(panel.health.agents, 'agent')}
                </Fact>
                <Fact label="Live listings">
                    {panel.health.listings} · {panel.sold_this_month} sold this month
                </Fact>
                <Fact label="Buyers waiting">{panel.waiting_buyers}</Fact>
                <Fact label="AI credits">
                    {panel.ai_credits.left.toLocaleString('en-AU')} of {panel.ai_credits.included.toLocaleString('en-AU')} left
                </Fact>
            </div>

            <ul className="mt-4 space-y-1 text-sm" aria-label="Health">
                {(
                    [
                        ['signed_in', 'Someone signed in this week'],
                        ['listings_live', 'A listing is live'],
                        ['replies_on_time', 'No buyer waiting over a day'],
                        ['paid_up', 'Plan paid up'],
                    ] as const
                ).map(([key, label]) => (
                    <li key={key} className={panel.health.parts[key] ? '' : 'font-semibold text-orange-800'}>
                        {panel.health.parts[key] ? '✓' : '✗'} {label}
                    </li>
                ))}
            </ul>

            {panel.principal && (
                <div className="mt-4">
                    <h3 className="font-semibold">Principal</h3>
                    <p className="text-brand-muted text-sm [overflow-wrap:anywhere]">
                        {panel.principal.name} · {panel.principal.email}
                        {panel.principal.phone ? ` · ${panel.principal.phone}` : ''}
                    </p>
                </div>
            )}

            {panel.activity.length > 0 && (
                <div className="mt-4">
                    <h3 className="font-semibold">Recent activity</h3>
                    <ul className="text-brand-muted mt-1 space-y-0.5 text-sm">
                        {panel.activity.map((a, i) => (
                            <li key={i}>
                                {date(a.at)} · {a.what}
                                {a.times && a.times > 1 ? ` (${a.times} times)` : ''}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="mt-5 grid gap-2">
                {panel.principal && (
                    <a href={`mailto:${panel.principal.email}`} className={buttonPrimary}>
                        Email the principal
                    </a>
                )}
                <div className="grid grid-cols-2 gap-2">
                    <Link href={`/admin/billing?view=subscriptions&q=${encodeURIComponent(panel.name)}`} className={button}>
                        Plan and invoices
                    </Link>
                    {panel.website ? (
                        <a href={panel.website} target="_blank" rel="noreferrer" className={button}>
                            Website
                            <ExternalLink className="size-3.5" aria-hidden />
                            <span className="sr-only">(opens in a new tab)</span>
                        </a>
                    ) : (
                        <span />
                    )}
                </div>
                {panel.licence_verified ? (
                    <button
                        type="button"
                        className={button}
                        onClick={() => router.delete(`/admin/agencies/${panel.id}/licence`, { preserveScroll: true })}
                    >
                        Undo the licence check
                    </button>
                ) : (
                    <button
                        type="button"
                        className={button}
                        onClick={() => {
                            if (window.confirm(`Have you checked licence ${panel.licence ?? ''} on the state register?`)) {
                                router.post(`/admin/agencies/${panel.id}/licence`, {}, { preserveScroll: true });
                            }
                        }}
                    >
                        Mark licence verified
                    </button>
                )}
                {panel.status === 'trialing' && row && <ExtendTrial agency={row} />}
                {panel.support_grant ? (
                    <Link href="/admin/moves" className={button}>
                        Support access open until {date(panel.support_grant.until)}
                    </Link>
                ) : (
                    <p className="text-brand-muted text-xs">HQ can open this agency’s back office only when the agency turns on support access.</p>
                )}
            </div>
        </section>
    );
}

/** HQ extends one agency's trial, with the reason the agency will see (Sprint 34.4). */
function ExtendTrial({ agency }: { agency: AgencyRow }) {
    const form = useForm({ days: 14, reason: '' });

    return (
        <details className="border-brand-line rounded-xl border px-3 py-2 text-sm">
            <summary className="cursor-pointer font-semibold">Extend the trial</summary>
            {(agency.trial_extensions ?? []).map((e) => (
                <p key={e.at} className="text-brand-muted mt-1">
                    +{e.days} days by {e.by}: {e.reason}
                </p>
            ))}
            <form
                className="mt-2 space-y-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/admin/agencies/${agency.id}/trial`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
                }}
            >
                <label className="block">
                    <span className="font-medium">Days</span>
                    <input
                        type="number"
                        min={1}
                        max={60}
                        className="border-brand-line mt-1 block w-24 rounded-lg border bg-white px-2 py-1.5"
                        value={form.data.days}
                        onChange={(e) => form.setData('days', Number(e.target.value))}
                    />
                    <InputError message={form.errors.days} />
                </label>
                <label className="block">
                    <span className="font-medium">Reason (the agency sees this)</span>
                    <input
                        type="text"
                        className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5"
                        placeholder="Waiting on the export from their old provider"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                    <InputError message={form.errors.reason} />
                </label>
                <button type="submit" className={buttonPrimary} disabled={form.processing}>
                    Extend by {form.data.days} days
                </button>
            </form>
        </details>
    );
}
