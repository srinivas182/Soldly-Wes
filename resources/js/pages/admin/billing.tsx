import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CreditCard } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { EmptyState } from '@/components/soldly/empty-state';
import { KpiTile } from '@/components/soldly/kpi-tile';
import { PageHeader } from '@/components/soldly/page-header';
import { StatusBadge, type Tone } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents, formatCentsExact } from '@/lib/money';
import { type SharedData } from '@/types';

import { type BillingSummary, percent } from './dashboard';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface SubscriptionRow {
    id: number;
    agency: string;
    agency_id: number;
    plan: string;
    interval: string;
    status: string;
    status_label: string;
    monthly_cents: number;
    has_card: boolean;
    trial_ends_at: string | null;
    current_period_ends_at: string | null;
    grace_ends_at: string | null;
    cancel_at_period_end: boolean;
}

interface PaymentRow {
    id: string;
    kind: string;
    status: string;
    buyer: string;
    buyer_email: string;
    paid_to: string;
    /** Paid into the agency's own Stripe account: the agency refunds it. */
    to_agency?: boolean;
    listing: string | null;
    total_cents: number;
    refunded_cents: number;
    refundable_cents: number;
    within_policy: boolean;
    paid_at: string | null;
}

interface RefundRow {
    id: number;
    order: string;
    buyer: string;
    amount_cents: number;
    reason: string;
    status: string;
    by: string;
    created_at: string | null;
}

interface BillingProps {
    view: 'subscriptions' | 'payments' | 'refunds';
    filter: string | null;
    q: string;
    rows: Paginated<SubscriptionRow | PaymentRow | RefundRow>;
    metrics: BillingSummary;
}

const statusTone: Record<string, Tone> = { trialing: 'blue', active: 'green', past_due: 'orange', paused: 'red', cancelled: 'gray' };
const pill = (on: boolean) =>
    `inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${on ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`;
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

const filters: Record<BillingProps['view'], [string | null, string][]> = {
    subscriptions: [
        [null, 'All'],
        ['trialing', 'On trial'],
        ['active', 'Active'],
        ['past_due', 'Payment overdue'],
        ['paused', 'Paused'],
        ['cancelled', 'Cancelled'],
    ],
    payments: [
        [null, 'All'],
        ['soldly', 'Paid to SoldSolo'],
        ['agencies', 'Paid to agencies'],
        ['private', 'Private sellers'],
        ['subscriptions', 'Agency plans'],
        ['refunded', 'Refunded'],
    ],
    refunds: [[null, 'All']],
};

function RefundForm({ row, onDone }: { row: PaymentRow; onDone: () => void }) {
    const form = useForm({ amount: (row.refundable_cents / 100).toFixed(2), reason: '', override_policy: false as boolean });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/admin/billing/orders/${row.id}/refund`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="bg-brand-mint/40 mt-3 grid gap-3 rounded-xl p-4 sm:grid-cols-[8rem_1fr_auto]" noValidate>
            <div>
                <label htmlFor={`amt-${row.id}`} className="text-sm font-medium">
                    Amount ($)
                </label>
                <input
                    id={`amt-${row.id}`}
                    inputMode="decimal"
                    className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
                <InputError message={form.errors.amount} />
            </div>
            <div>
                <label htmlFor={`why-${row.id}`} className="text-sm font-medium">
                    Reason (shown on the adjustment note)
                </label>
                <input
                    id={`why-${row.id}`}
                    className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
                <InputError message={form.errors.reason} />
                {!row.within_policy && (
                    <label className="mt-2 flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.override_policy}
                            onChange={(e) => form.setData('override_policy', e.target.checked)}
                        />
                        Outside the refund policy: refund anyway
                    </label>
                )}
                <InputError message={form.errors.override_policy} />
            </div>
            <div className="flex items-end gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Refund
                </button>
                <button type="button" className="min-h-10 px-2 text-sm underline" onClick={onDone}>
                    Cancel
                </button>
            </div>
        </form>
    );
}

/** Super admin billing: subscriptions and trials, payments, refunds. */
export default function AdminBilling({ view, filter, q, rows, metrics }: BillingProps) {
    const { flash } = usePage<SharedData>().props;
    const [refunding, setRefunding] = useState<string | null>(null);
    const [search, setSearch] = useState(q);
    const href = (params: Record<string, string | null>) => {
        const query = new URLSearchParams({ view });
        Object.entries(params).forEach(([key, value]) => {
            if (value !== null) {
                query.set(key, value);
            }
        });
        return `/admin/billing?${query.toString()}`;
    };

    return (
        <BackOfficeShell area="admin" title="Billing">
            <PageHeader title="Billing" description="Amounts include GST." />
            <AdminMoneyTabs current="Billing" />
            <div className="mb-5 grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <KpiTile label="Monthly recurring revenue" value={formatCents(metrics.mrr_cents)} note={`${metrics.paying} paying`} />
                <KpiTile label="Trial conversion (90 days)" value={percent(metrics.trial_conversion)} note={`${metrics.trials_ended} trials ended`} />
                <KpiTile label="Churn (30 days)" value={percent(metrics.churn)} note={`${metrics.churned} cancelled`} />
                <KpiTile label="Refunds this month" value={formatCents(metrics.refunds_cents)} />
            </div>
            {flash.status === 'refund-sent' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Refund sent. The buyer gets an adjustment note by email.
                </p>
            )}

            <nav aria-label="Billing views" className="mb-3 flex flex-wrap gap-2">
                {(['subscriptions', 'payments', 'refunds'] as const).map((v) => (
                    <Link key={v} href={`/admin/billing?view=${v}`} className={pill(view === v)} aria-current={view === v ? 'page' : undefined}>
                        {v === 'subscriptions' ? 'Subscriptions and trials' : v === 'payments' ? 'Payments' : 'Refunds'}
                    </Link>
                ))}
            </nav>
            <div className="mb-5 flex flex-wrap items-center gap-2">
                {view === 'payments' && (
                    // PAYM-01 (19 Dec 2026): the monthly download is on its own tab; say so where people look for it.
                    <Link href="/admin/payments-report" className="text-brand-green self-center text-sm font-semibold underline">
                        Download a month’s payments report (CSV)
                    </Link>
                )}
                {filters[view].length > 1 &&
                    filters[view].map(([key, label]) => (
                        <Link key={label} href={href({ filter: key, q: q || null })} className={pill(filter === key)}>
                            {label}
                        </Link>
                    ))}
                {view !== 'refunds' && (
                    <form
                        className="ml-auto"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(href({ filter, q: search || null }));
                        }}
                    >
                        <input
                            aria-label={view === 'subscriptions' ? 'Search agencies' : 'Search buyers'}
                            placeholder={view === 'subscriptions' ? 'Search agencies' : 'Search buyers'}
                            className="border-brand-line min-h-9 rounded-full border bg-white px-4 text-sm"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </form>
                )}
            </div>

            {rows.data.length === 0 ? (
                <EmptyState icon={CreditCard} title="Nothing here yet">
                    Nothing matches these filters.
                </EmptyState>
            ) : (
                <ul className="space-y-2">
                    {view === 'subscriptions' &&
                        (rows.data as SubscriptionRow[]).map((s) => (
                            <li
                                key={s.id}
                                className="border-brand-line flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-white p-4"
                            >
                                <div>
                                    <p className="font-semibold">{s.agency}</p>
                                    <p className="text-brand-muted text-sm">
                                        {s.plan} · {s.interval === 'year' ? 'yearly' : 'monthly'} · {formatCents(s.monthly_cents)} a month ·{' '}
                                        {s.has_card ? 'card on file' : 'no card'}
                                        {s.status === 'trialing' && s.trial_ends_at && ` · trial ends ${date(s.trial_ends_at)}`}
                                        {s.status === 'past_due' && s.grace_ends_at && ` · grace ends ${date(s.grace_ends_at)}`}
                                        {s.cancel_at_period_end && ' · cancelling'}
                                    </p>
                                </div>
                                <StatusBadge tone={statusTone[s.status]}>{s.status_label}</StatusBadge>
                            </li>
                        ))}
                    {view === 'payments' &&
                        (rows.data as PaymentRow[]).map((p) => (
                            <li key={p.id} className="border-brand-line rounded-2xl border bg-white p-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            {p.buyer} · {formatCentsExact(p.total_cents)}
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            {p.kind === 'subscription' ? 'Agency plan' : 'Seller package'} · paid to {p.paid_to} · {date(p.paid_at)}
                                            {p.listing && ` · ${p.listing}`}
                                            {p.refunded_cents > 0 && ` · refunded ${formatCentsExact(p.refunded_cents)}`}
                                        </p>
                                    </div>
                                    {p.refundable_cents === 0 && (
                                        // BILL-02 (19 Dec 2026): say why there is no Refund button.
                                        <p className="text-brand-muted max-w-xs text-right text-xs">
                                            {p.total_cents === 0
                                                ? 'Nothing to refund: this was free.'
                                                : p.refunded_cents >= p.total_cents
                                                  ? 'Refunded in full.'
                                                  : p.to_agency
                                                    ? 'Paid to the agency: the agency refunds it from its own Stripe account.'
                                                    : 'Nothing left to refund.'}
                                        </p>
                                    )}
                                    {p.refundable_cents > 0 && refunding !== p.id && (
                                        <button
                                            type="button"
                                            className="text-brand-green min-h-10 text-sm font-medium underline"
                                            aria-label={`Refund ${p.buyer}, ${formatCentsExact(p.total_cents)}`}
                                            onClick={() => setRefunding(p.id)}
                                        >
                                            Refund
                                        </button>
                                    )}
                                </div>
                                {refunding === p.id && <RefundForm row={p} onDone={() => setRefunding(null)} />}
                            </li>
                        ))}
                    {view === 'refunds' &&
                        (rows.data as RefundRow[]).map((r) => (
                            <li
                                key={r.id}
                                className="border-brand-line flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-white p-4"
                            >
                                <div>
                                    <p className="font-semibold">
                                        {r.buyer} · {formatCentsExact(r.amount_cents)}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {r.reason} · by {r.by} · {date(r.created_at)}
                                    </p>
                                </div>
                                <StatusBadge tone={r.status === 'succeeded' ? 'green' : r.status === 'failed' ? 'red' : 'orange'}>
                                    {r.status}
                                </StatusBadge>
                            </li>
                        ))}
                </ul>
            )}
            {rows.links.length > 3 && (
                <nav aria-label="Pages" className="mt-5 flex flex-wrap gap-2">
                    {rows.links.map((l, i) =>
                        l.url ? <Link key={i} href={l.url} className={pill(l.active)} dangerouslySetInnerHTML={{ __html: l.label }} /> : null,
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}
