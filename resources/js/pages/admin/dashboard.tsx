import { Link, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleAlert } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { button, buttonPrimary, Pill } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { plural } from '@/lib/plural';
import { cn } from '@/lib/utils';
import type { SharedData } from '@/types';

import { dueLabel, dueTone, type QueueItem } from './queue';

export interface BillingSummary {
    mrr_cents: number;
    paying: number;
    trial_mrr_cents: number;
    trialing: number;
    trial_conversion: number | null;
    trials_ended: number;
    churn: number | null;
    churned: number;
    seller_revenue_cents: number;
    subscription_revenue_cents: number;
    refunds_cents: number;
}

interface Centre {
    trend: { months: string[]; mrr: (number | null)[]; paying: (number | null)[] };
    trials: {
        ending_7_days: number;
        no_card: number;
        list: {
            agency_id: number;
            name: string;
            plan: string | null;
            days_left: number | null;
            has_card: boolean;
            people: number;
            listings: number;
        }[];
    };
    health: { label: string; ok: boolean; text: string; href: string }[];
    funnel: { label: string; value: number }[];
}

interface AdminDashboardProps {
    stats: {
        agencies: number;
        users: number;
        new_enquiries: number;
        licences_to_check: number;
        approvals_waiting: number;
        payment_problems?: number;
    };
    billing: BillingSummary;
    name?: string;
    queue?: { total: number; overdue: number; groups: Record<string, string>; top: QueueItem[] };
    centre?: Centre;
}

export const percent = (value: number | null) => (value === null ? 'No data yet' : `${Math.round(value * 1000) / 10}%`);

/** A small line of the last 12 months; nothing is drawn for months before records began. */
export function Sparkline({ values, tone = 'green', label }: { values: (number | null)[]; tone?: 'green' | 'orange'; label: string }) {
    const points = values.map((v, i) => [i, v] as const).filter((p): p is readonly [number, number] => p[1] !== null);
    if (points.length < 2) return <p className="text-brand-muted mt-3 text-xs">The trend shows after two months of records.</p>;
    const w = 180;
    const h = 36;
    const max = Math.max(...points.map((p) => p[1]));
    const min = Math.min(...points.map((p) => p[1]));
    const x = (i: number) => (i / Math.max(1, values.length - 1)) * w;
    const y = (v: number) => h - 4 - ((v - min) / (max - min || 1)) * (h - 8);
    return (
        <svg role="img" aria-label={label} viewBox={`0 0 ${w} ${h}`} className="mt-3 h-9 w-full max-w-[180px]">
            <polyline
                points={points.map(([i, v]) => `${x(i)},${y(v)}`).join(' ')}
                fill="none"
                stroke={tone === 'green' ? '#1f5c4a' : '#c2410c'}
                strokeWidth={2}
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

function greeting(now = new Date()): string {
    const h = now.getHours();
    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

function Kpi({
    label,
    value,
    badge,
    badgeTone = 'green',
    children,
}: {
    label: string;
    value: string;
    badge?: string;
    badgeTone?: 'green' | 'amber';
    children?: React.ReactNode;
}) {
    return (
        <div className="border-brand-line min-w-0 rounded-2xl border bg-white px-4 py-4 sm:px-5">
            <p className="text-brand-muted text-sm">{label}</p>
            <p className="font-display mt-1 flex flex-wrap items-baseline gap-2 text-2xl font-bold sm:text-3xl">
                {value}
                {badge && <Pill tone={badgeTone}>{badge}</Pill>}
            </p>
            {children}
        </div>
    );
}

/** HQ's command centre (Sprint 59.3): what is waiting, the trends, trials ending, platform health and the funnel. */
export default function AdminDashboard({ stats, billing, name, queue, centre }: AdminDashboardProps) {
    const superAdmin = usePage<SharedData>().props.auth?.isSuperAdmin === true;
    const today = new Date().toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long' });
    const waiting = queue
        ? queue.total === 0
            ? 'Nothing is waiting for you.'
            : `${plural(queue.total, 'thing is', 'things are')} waiting for you${queue.overdue > 0 ? `, ${queue.overdue} overdue` : ''}.`
        : '';
    const mrrNow = centre?.trend.mrr.filter((v): v is number => v !== null) ?? [];
    const mrrChange =
        mrrNow.length >= 2 && mrrNow[mrrNow.length - 2] > 0
            ? (mrrNow[mrrNow.length - 1] - mrrNow[mrrNow.length - 2]) / mrrNow[mrrNow.length - 2]
            : null;

    return (
        <BackOfficeShell area="admin" title="Command centre">
            <PageHeader
                title={`${greeting()}${name ? `, ${name}` : ''}`}
                description={`${today}. ${waiting}`}
                actions={
                    <>
                        {superAdmin && (
                            <Link href="/admin/revenue" className={button}>
                                Revenue and growth
                            </Link>
                        )}
                        <Link href="/admin/queue" className={buttonPrimary}>
                            Open the work queue
                        </Link>
                    </>
                }
            />

            <div className="mb-5 grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <Kpi
                    label="Monthly recurring revenue"
                    value={formatCents(billing.mrr_cents)}
                    badge={mrrChange === null ? undefined : `${mrrChange >= 0 ? '+' : ''}${Math.round(mrrChange * 1000) / 10}%`}
                    badgeTone={mrrChange !== null && mrrChange < 0 ? 'amber' : 'green'}
                >
                    {centre && <Sparkline values={centre.trend.mrr} label="Monthly recurring revenue over the last 12 months" />}
                </Kpi>
                <Kpi label="Paying agencies" value={String(billing.paying)} badge={billing.trialing > 0 ? `${billing.trialing} on trial` : undefined}>
                    {centre && <Sparkline values={centre.trend.paying} label="Paying agencies over the last 12 months" />}
                </Kpi>
                <Kpi
                    label="Trials ending in 7 days"
                    value={String(centre?.trials.ending_7_days ?? 0)}
                    badge={centre && centre.trials.no_card > 0 ? `${centre.trials.no_card} without a card` : undefined}
                    badgeTone="amber"
                >
                    <p className="text-brand-muted mt-3 text-xs">Trial conversion (90 days): {percent(billing.trial_conversion)}</p>
                </Kpi>
                <Kpi
                    label="Churn, last 30 days"
                    value={percent(billing.churn)}
                    badge={billing.churned > 0 ? `${billing.churned} left` : undefined}
                    badgeTone="amber"
                >
                    <p className="text-brand-muted mt-3 text-xs">
                        Collected this month: {formatCents(billing.seller_revenue_cents + billing.subscription_revenue_cents - billing.refunds_cents)}
                    </p>
                </Kpi>
            </div>

            <div className="grid gap-5 xl:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
                <section aria-labelledby="waiting" className="border-brand-line rounded-2xl border bg-white p-5">
                    <div className="mb-2 flex items-center justify-between gap-3">
                        <h2 id="waiting" className="font-semibold">
                            Waiting for you
                        </h2>
                        {queue && queue.total > 0 && (
                            <Link href="/admin/queue" className="text-brand-green text-sm font-semibold">
                                See all {queue.total} in the work queue
                            </Link>
                        )}
                    </div>
                    {!queue || queue.top.length === 0 ? (
                        <EmptyState icon={CheckCircle2} title="Nothing waiting">
                            Licences, enquiries, reports, payments and requests show here when someone needs to act.
                        </EmptyState>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {queue.top.map((i) => (
                                <li key={i.key} className="flex flex-wrap items-center gap-3 py-3">
                                    <div className="min-w-0 flex-1 basis-full sm:basis-auto">
                                        <p className="font-semibold">{i.title}</p>
                                        <p className="text-brand-muted truncate text-sm">{i.detail}</p>
                                    </div>
                                    <Pill tone={dueTone[i.state]}>{dueLabel(i)}</Pill>
                                    <Link href={`/admin/queue`} className={button}>
                                        Open
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <div className="grid content-start gap-5">
                    <section aria-labelledby="trials" className="border-brand-line rounded-2xl border bg-white p-5">
                        <div className="mb-2 flex items-center justify-between gap-3">
                            <h2 id="trials" className="font-semibold">
                                Trials ending soon
                            </h2>
                            <Link href="/admin/agencies?filter=trial" className="text-brand-green text-sm font-semibold">
                                All trials
                            </Link>
                        </div>
                        {!centre || centre.trials.list.length === 0 ? (
                            <p className="text-brand-muted py-2 text-sm">No trials end in the next two weeks.</p>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {centre.trials.list.map((t) => (
                                    <li key={t.agency_id} className="flex items-center gap-3 py-3">
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/admin/agencies?agency=${t.agency_id}`} className="font-semibold hover:underline">
                                                {t.name}
                                            </Link>
                                            <p className="text-brand-muted text-sm">
                                                {[t.plan, plural(t.people, 'person', 'people'), plural(t.listings, 'listing')]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                        <Pill tone={t.has_card ? 'green' : 'amber'}>
                                            {t.has_card ? 'Card on file' : 'No card'}
                                            {t.days_left !== null ? ` · ${plural(t.days_left, 'day')}` : ''}
                                        </Pill>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {centre && (
                        <section aria-labelledby="health" className="border-brand-line rounded-2xl border bg-white p-5">
                            <h2 id="health" className="mb-3 font-semibold">
                                Platform health
                            </h2>
                            <ul className="grid gap-2 sm:grid-cols-2">
                                {centre.health.map((h) => (
                                    <li key={h.label}>
                                        <Link href={h.href} className="bg-brand-cream hover:bg-brand-mint block rounded-xl px-3 py-2.5">
                                            <span className="text-brand-muted flex items-center gap-1.5 text-xs">
                                                {h.ok ? (
                                                    <CheckCircle2 className="text-brand-green size-3.5" aria-hidden />
                                                ) : (
                                                    <CircleAlert className="size-3.5 text-orange-700" aria-hidden />
                                                )}
                                                {h.label}
                                                <span className="sr-only">{h.ok ? ': working' : ': needs a look'}</span>
                                            </span>
                                            <span className="mt-0.5 block font-semibold">{h.text}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </div>

            {centre && (
                <section aria-labelledby="funnel" className="border-brand-line mt-5 rounded-2xl border bg-white p-5">
                    <div className="mb-3 flex items-center justify-between gap-3">
                        <h2 id="funnel" className="font-semibold">
                            Agencies, last 30 days
                        </h2>
                        <Link href="/admin/funnel" className="text-brand-green text-sm font-semibold">
                            Site funnel
                        </Link>
                    </div>
                    <dl className="grid grid-cols-2 gap-4 md:grid-cols-4">
                        {centre.funnel.map((f, i) => {
                            const top = Math.max(1, centre.funnel[0].value);
                            return (
                                <div key={f.label}>
                                    <dt className="text-brand-muted text-sm">{f.label}</dt>
                                    <dd className="font-display mt-1 text-2xl font-bold">{f.value.toLocaleString('en-AU')}</dd>
                                    <div className="bg-brand-cream mt-2 h-1.5 overflow-hidden rounded-full" aria-hidden>
                                        <div
                                            className={cn('bg-brand-green h-full rounded-full')}
                                            style={{ width: `${i === 0 ? 100 : Math.min(100, (f.value / top) * 100)}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </dl>
                </section>
            )}

            <p className="text-brand-muted mt-6 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <span>
                    {plural(stats.agencies, 'agency', 'agencies')} · {plural(stats.users, 'account')}
                </span>
                <Link href="/admin/ideas" className="underline">
                    Ideas and problems
                </Link>
                <Link href="/admin/releases" className="underline">
                    What’s new
                </Link>
                {superAdmin && (
                    <Link href="/admin/cells" className="underline">
                        Cells
                    </Link>
                )}
            </p>
        </BackOfficeShell>
    );
}
