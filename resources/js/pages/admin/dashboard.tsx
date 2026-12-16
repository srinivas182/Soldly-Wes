import { plural } from '@/lib/plural';
import { Link, usePage } from '@inertiajs/react';
import { Sparkles, TrendingDown, TrendingUp, Wallet } from 'lucide-react';

import { KpiTile } from '@/components/soldly/kpi-tile';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import type { SharedData } from '@/types';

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
}

export const percent = (value: number | null) => (value === null ? 'No data yet' : `${Math.round(value * 1000) / 10}%`);

/** Platform overview: revenue, and what needs the team's attention. */
export default function AdminDashboard({ stats, billing }: AdminDashboardProps) {
    const superAdmin = usePage<SharedData>().props.auth?.isSuperAdmin === true; // Revenue and growth is for super admins (Sprint 15A.2)
    return (
        <BackOfficeShell area="admin" title="Platform overview">
            <PageHeader
                title="Platform overview"
                description="All agencies, all states. Amounts include GST."
                actions={
                    <>
                        {superAdmin && (
                            <Link
                                href="/admin/revenue"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            >
                                Revenue and growth
                            </Link>
                        )}
                        {superAdmin && (
                            <Link
                                href="/admin/cells"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            >
                                Cells
                            </Link>
                        )}
                        {superAdmin && (
                            <Link
                                href="/admin/phone-apps"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            >
                                Phone apps
                            </Link>
                        )}
                        <Link
                            href="/admin/ideas"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Ideas and problems
                        </Link>
                        <Link
                            href="/admin/releases"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            What’s new
                        </Link>
                    </>
                }
            />
            <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <KpiTile
                    label="Monthly recurring revenue"
                    icon={TrendingUp}
                    value={formatCents(billing.mrr_cents)}
                    note={`${billing.paying} paying agencies`}
                />
                <KpiTile
                    label="Trial conversion (90 days)"
                    icon={Sparkles}
                    value={percent(billing.trial_conversion)}
                    note={`${billing.trialing} on trial now, ${formatCents(billing.trial_mrr_cents)} a month if they convert`}
                />
                <KpiTile
                    label="Churn (30 days)"
                    icon={TrendingDown}
                    value={percent(billing.churn)}
                    trend={billing.churned > 0 ? 'down' : 'neutral'}
                    note={`${billing.churned} cancelled`}
                />
                <KpiTile
                    label="Collected this month"
                    icon={Wallet}
                    value={formatCents(billing.seller_revenue_cents + billing.subscription_revenue_cents - billing.refunds_cents)}
                    note={`${formatCents(billing.subscription_revenue_cents)} plans · ${formatCents(billing.seller_revenue_cents)} seller packages`}
                />
            </div>

            <SectionCard title="Needs attention" className="mt-5">
                <ul className="divide-brand-line divide-y">
                    {[
                        { label: 'Listings waiting for approval', value: stats.approvals_waiting, href: '/admin/approvals' },
                        { label: 'Agency licences to check', value: stats.licences_to_check, href: '/admin/agencies?filter=licence' },
                        { label: 'New enquiries', value: stats.new_enquiries, href: '/admin/enquiries' },
                        {
                            label: 'Overdue or paused subscriptions',
                            value: stats.payment_problems ?? null,
                            href: '/admin/billing?view=subscriptions&filter=past_due',
                        },
                    ].map((item) => (
                        <li key={item.label} className="flex items-center justify-between gap-3 py-3">
                            <Link href={item.href} className="font-medium underline">
                                {item.label}
                            </Link>
                            {item.value !== null && <span className="text-lg font-bold">{item.value}</span>}
                        </li>
                    ))}
                </ul>
                <p className="text-brand-muted mt-3 text-sm">
                    {plural(stats.agencies, 'agency', 'agencies')} · {plural(stats.users, 'account')}
                </p>
            </SectionCard>
        </BackOfficeShell>
    );
}
