import { Link, router, useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';

interface Settings {
    enabled: boolean;
    rates: { agency: number; agent: number; partner: number };
    term_months: number | null;
    cookie_days: number;
    hold_days: number;
    min_payout_cents: number;
    frequency: 'monthly' | 'weekly';
    payout_day: number;
    method: 'stripe' | 'bank';
    auto_approve: boolean;
    agent_leaderboard: boolean;
}

interface Payout {
    id: number;
    partner: string;
    kind: string;
    period: string;
    amount_cents: number;
    method: string;
    status: string;
    statement: string | null;
    error: string | null;
    abn: string | null;
    ready_to_pay: boolean;
}

export interface AdminPartnersProps {
    settings: Settings;
    bank: Record<string, string>;
    payouts: Payout[];
    filter: string | null;
    totals: { ready: number; approved_bank: number; paid: number };
    /** Sprint 43.2: socialrealestate.ai members, created through SRE's API. */
    sreMembers?: { total: number; active: number };
    /** Sprint 40.4: partners, funnel and leaderboard. */
    list?: Row[];
    funnel?: {
        clicks: number;
        leads: number;
        trials: number;
        converted: number;
        active: number;
        earned_cents: number;
        paid_cents: number;
        partners_with_referrals: number;
    };
    leaderboard?: Row[];
    filters?: { period: string; agency: number | null; kind: string | null; q: string | null };
    agencies?: { id: number; name: string }[];
    children?: ReactNode;
}

interface Row {
    id: number;
    name: string;
    kind: 'agency' | 'agent' | 'partner' | 'sre';
    agency: string | null;
    code: string;
    status: string;
    rate: number | null;
    clicks: number;
    leads: number;
    trials: number;
    converted: number;
    active: number;
    earned_cents: number;
    paid_cents: number;
}

const KIND: Record<string, string> = { agency: 'Agency', agent: 'Agent', partner: 'Outside partner', sre: 'socialrealestate.ai member' };
const PERIODS: [string, string][] = [
    ['month', 'This month'],
    ['90', 'Last 90 days'],
    ['all', 'All time'],
];

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';
const STATUSES = ['ready', 'approved', 'paid', 'failed', 'cancelled'];

/** HQ: the referral programme's settings and payouts (Sprint 40.3). */
export default function AdminPartners({
    settings,
    bank,
    payouts,
    filter,
    totals,
    list = [],
    funnel,
    leaderboard = [],
    filters,
    agencies = [],
    sreMembers,
    children,
}: AdminPartnersProps) {
    return (
        <BackOfficeShell area="admin" title="Referral partners">
            <PageHeader
                title="Referral partners"
                description="Every agency and agent is a partner. Set the rates and payouts, and approve payouts here."
            />
            <AdminMoneyTabs current="Referral partners" />
            <FlashStatus />
            {funnel && filters && (
                <Overview funnel={funnel} leaderboard={leaderboard} list={list} filters={filters} agencies={agencies} defaults={settings.rates} />
            )}
            {children}
            {sreMembers && sreMembers.total > 0 && (
                <SectionCard title="socialrealestate.ai members" className="mb-5">
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p>
                            {sreMembers.total} socialrealestate.ai {sreMembers.total === 1 ? 'member refers' : 'members refer'} through
                            socialrealestate.ai’s dashboard ({sreMembers.active} active). They earn the outside-partner rate and are paid to their own
                            bank through Stripe.
                        </p>
                        <button
                            type="button"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                            onClick={() => router.put('/admin/partners/sre-members', { active: sreMembers.active === 0 }, { preserveScroll: true })}
                        >
                            {sreMembers.active === 0 ? 'Turn their links back on' : 'Pause all their links'}
                        </button>
                    </div>
                </SectionCard>
            )}
            <SectionCard title="Programme settings" className="mb-5">
                <SettingsForm settings={settings} />
            </SectionCard>
            <SectionCard title="Payouts" className="mb-5">
                <p className="mb-3 text-sm">
                    Waiting for approval: <strong>{formatPrice(totals.ready)}</strong> · Approved, to pay by bank file:{' '}
                    <strong>{formatPrice(totals.approved_bank)}</strong> · Paid in all: <strong>{formatPrice(totals.paid)}</strong>
                </p>
                <div className="mb-3 flex flex-wrap gap-2 text-sm">
                    <button
                        type="button"
                        className="border-brand-ink min-h-9 rounded-full border px-4 font-semibold"
                        onClick={() => router.post('/admin/partners/payouts/generate', {}, { preserveScroll: true })}
                    >
                        Make payouts now
                    </button>
                    {totals.ready > 0 && (
                        <button
                            type="button"
                            className="bg-brand-ink min-h-9 rounded-full px-4 font-semibold text-white"
                            onClick={() => router.post('/admin/partners/payouts/approve-all', {}, { preserveScroll: true })}
                        >
                            Approve all waiting
                        </button>
                    )}
                    {totals.approved_bank > 0 && (
                        <a
                            href="/admin/partners/payouts/bank-file"
                            className="border-brand-line inline-flex min-h-9 items-center rounded-full border px-4 font-medium"
                        >
                            Download bank file
                        </a>
                    )}
                </div>
                <nav aria-label="Filter payouts" className="mb-3 flex flex-wrap gap-2 text-sm">
                    <Link href="/admin/partners" className={`rounded-full border px-3 py-1 ${filter === null ? 'bg-brand-ink text-white' : ''}`}>
                        All
                    </Link>
                    {STATUSES.map((s) => (
                        <Link
                            key={s}
                            href={`/admin/partners?status=${s}`}
                            className={`rounded-full border px-3 py-1 capitalize ${filter === s ? 'bg-brand-ink text-white' : ''}`}
                        >
                            {s}
                        </Link>
                    ))}
                </nav>
                {payouts.length === 0 ? (
                    <p className="text-sm">No payouts yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-brand-muted">
                                <tr>
                                    <th className="py-2 pr-3">Partner</th>
                                    <th className="py-2 pr-3">Period</th>
                                    <th className="py-2 pr-3">Amount</th>
                                    <th className="py-2 pr-3">Status</th>
                                    <th className="py-2">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {payouts.map((p) => (
                                    <tr key={p.id} className="border-brand-line border-t">
                                        <td className="py-2 pr-3">
                                            {p.partner}
                                            <span className="text-brand-muted block text-xs">
                                                {p.statement} · {p.method === 'bank' ? 'bank file' : 'Stripe'} ·{' '}
                                                {p.abn ? `ABN ${p.abn}` : 'no ABN yet'}
                                                {!p.ready_to_pay && ' · payout details missing'}
                                            </span>
                                        </td>
                                        <td className="py-2 pr-3">{p.period}</td>
                                        <td className="py-2 pr-3 font-semibold">{formatPrice(p.amount_cents)}</td>
                                        <td className="py-2 pr-3 capitalize">
                                            {p.status}
                                            {p.error && <span className="block text-xs text-red-700 normal-case">{p.error}</span>}
                                        </td>
                                        <td className="space-x-2 py-2 whitespace-nowrap">
                                            {(p.status === 'ready' || p.status === 'failed') && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        router.post(`/admin/partners/payouts/${p.id}/approve`, {}, { preserveScroll: true })
                                                    }
                                                >
                                                    {p.status === 'failed' ? 'Try again' : 'Approve'}
                                                </button>
                                            )}
                                            {p.status === 'approved' && p.method === 'bank' && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() => router.post(`/admin/partners/payouts/${p.id}/paid`, {}, { preserveScroll: true })}
                                                >
                                                    Mark paid
                                                </button>
                                            )}
                                            {['ready', 'approved', 'failed'].includes(p.status) && (
                                                <button
                                                    type="button"
                                                    className="text-red-700 underline"
                                                    onClick={() =>
                                                        router.post(`/admin/partners/payouts/${p.id}/cancel`, {}, { preserveScroll: true })
                                                    }
                                                >
                                                    Cancel
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
            {settings.method === 'bank' && (
                <SectionCard title="HQ’s bank file details">
                    <BankForm bank={bank} />
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}

function SettingsForm({ settings }: { settings: Settings }) {
    const form = useForm({
        enabled: settings.enabled,
        rates: { agency: String(settings.rates.agency), agent: String(settings.rates.agent), partner: String(settings.rates.partner) },
        term_months: settings.term_months === null ? '' : String(settings.term_months),
        cookie_days: String(settings.cookie_days),
        hold_days: String(settings.hold_days),
        min_payout: String(settings.min_payout_cents / 100),
        frequency: settings.frequency,
        payout_day: String(settings.payout_day),
        method: settings.method,
        auto_approve: settings.auto_approve,
        agent_leaderboard: settings.agent_leaderboard,
    });
    const err = Object.values(form.errors)[0];

    return (
        <form
            className="space-y-4 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, term_months: d.term_months === '' ? null : Number(d.term_months) }));
                form.put('/admin/partners/settings', { preserveScroll: true });
            }}
        >
            <label className="flex items-center gap-2 font-medium">
                <input type="checkbox" className="size-4" checked={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked)} />
                Referral programme on
            </label>
            <fieldset>
                <legend className="font-medium">Commission, % of each monthly fee before GST</legend>
                <div className="mt-1 grid gap-3 sm:grid-cols-3">
                    {(['agency', 'agent', 'partner'] as const).map((k) => (
                        <label key={k} className="capitalize">
                            {k === 'partner' ? 'Outside partners' : `${k}s`}
                            <input
                                className={field}
                                inputMode="decimal"
                                value={form.data.rates[k]}
                                onChange={(e) => form.setData('rates', { ...form.data.rates, [k]: e.target.value })}
                            />
                        </label>
                    ))}
                </div>
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-4">
                <label>
                    Term in months (empty: for life)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.term_months}
                        onChange={(e) => form.setData('term_months', e.target.value)}
                    />
                </label>
                <label>
                    Link remembered for (days)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.cookie_days}
                        onChange={(e) => form.setData('cookie_days', e.target.value)}
                    />
                </label>
                <label>
                    Hold commission for (days)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.hold_days}
                        onChange={(e) => form.setData('hold_days', e.target.value)}
                    />
                </label>
                <label>
                    Minimum payout ($)
                    <input
                        className={field}
                        inputMode="decimal"
                        value={form.data.min_payout}
                        onChange={(e) => form.setData('min_payout', e.target.value)}
                    />
                </label>
            </div>
            <div className="grid gap-3 sm:grid-cols-4">
                <label>
                    Pay
                    <select
                        className={field}
                        value={form.data.frequency}
                        onChange={(e) => form.setData('frequency', e.target.value as 'monthly' | 'weekly')}
                    >
                        <option value="monthly">Monthly</option>
                        <option value="weekly">Weekly</option>
                    </select>
                </label>
                <label>
                    {form.data.frequency === 'weekly' ? 'Day (1 Monday to 7 Sunday)' : 'Day of the month (1 to 28)'}
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.payout_day}
                        onChange={(e) => form.setData('payout_day', e.target.value)}
                    />
                </label>
                <label>
                    Pay by
                    <select className={field} value={form.data.method} onChange={(e) => form.setData('method', e.target.value as 'stripe' | 'bank')}>
                        <option value="stripe">Stripe (to the partner’s bank)</option>
                        <option value="bank">Bank file from HQ’s bank</option>
                    </select>
                </label>
                <div className="space-y-1 pt-5">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.auto_approve}
                            onChange={(e) => form.setData('auto_approve', e.target.checked)}
                        />
                        Approve payouts automatically
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.agent_leaderboard}
                            onChange={(e) => form.setData('agent_leaderboard', e.target.checked)}
                        />
                        Agents see their agency’s leaderboard
                    </label>
                </div>
            </div>
            <p className="text-brand-muted text-xs">
                New rates and terms apply to new referrals. Existing referrals keep the rate and term they started with.
            </p>
            {err && <p className="text-red-700">{err}</p>}
            <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-5 font-semibold text-white">
                Save programme
            </button>
        </form>
    );
}

function BankForm({ bank }: { bank: Record<string, string> }) {
    const form = useForm({
        bank: bank.bank ?? '',
        user_name: bank.user_name ?? '',
        user_id: bank.user_id ?? '',
        bsb: bank.bsb ?? '',
        account: bank.account ?? '',
        account_name: bank.account_name ?? '',
    });
    const labels: [keyof typeof form.data, string][] = [
        ['bank', 'Bank code (3 letters, e.g. CBA)'],
        ['user_name', 'User name (as your bank set it)'],
        ['user_id', 'User ID (6 digits)'],
        ['bsb', 'BSB'],
        ['account', 'Account number'],
        ['account_name', 'Account name'],
    ];

    return (
        <form
            className="grid gap-3 text-sm sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/admin/partners/bank', { preserveScroll: true });
            }}
        >
            {labels.map(([k, label]) => (
                <label key={k}>
                    {label}
                    <input className={field} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                    {form.errors[k] && <span className="text-xs text-red-700">{form.errors[k]}</span>}
                </label>
            ))}
            <div className="sm:col-span-3">
                <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-5 font-semibold text-white">
                    Save bank details
                </button>
            </div>
        </form>
    );
}

/** HQ's view (Sprint 40.4): the funnel, the leaderboard, and every partner with filters. */
function Overview({
    funnel,
    leaderboard,
    list,
    filters,
    agencies,
    defaults,
}: {
    funnel: NonNullable<AdminPartnersProps['funnel']>;
    leaderboard: Row[];
    list: Row[];
    filters: NonNullable<AdminPartnersProps['filters']>;
    agencies: { id: number; name: string }[];
    defaults: Settings['rates'];
}) {
    const go = (next: Partial<NonNullable<AdminPartnersProps['filters']>>) => {
        const f = { ...filters, ...next };
        router.get('/admin/partners', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== '')), {
            preserveScroll: true,
            preserveState: true,
        });
    };
    const steps: [string, number][] = [
        ['Clicks', funnel.clicks],
        ['Leads', funnel.leads],
        ['Free trials', funnel.trials],
        ['Converted', funnel.converted],
        ['Active', funnel.active],
    ];

    return (
        <>
            <nav aria-label="Period" className="mb-3 flex flex-wrap gap-2 text-sm">
                {PERIODS.map(([k, label]) => (
                    <button
                        key={k}
                        type="button"
                        onClick={() => go({ period: k })}
                        className={`rounded-full border px-3 py-1 ${filters.period === k ? 'bg-brand-ink text-white' : 'bg-white'}`}
                    >
                        {label}
                    </button>
                ))}
            </nav>
            <dl className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                {steps.map(([label, n], i) => (
                    <div key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                        <dt className="text-brand-muted text-sm">{label}</dt>
                        <dd className="mt-1 text-2xl font-bold">{n.toLocaleString('en-AU')}</dd>
                        {i > 0 && steps[i - 1][1] > 0 && (
                            <dd className="text-brand-muted text-xs">{Math.round((n / steps[i - 1][1]) * 100)}% of the step before</dd>
                        )}
                    </div>
                ))}
                <div className="border-brand-line rounded-2xl border bg-white p-4">
                    <dt className="text-brand-muted text-sm">Commission earned</dt>
                    <dd className="mt-1 text-2xl font-bold">{formatPrice(funnel.earned_cents)}</dd>
                </div>
                <div className="border-brand-line rounded-2xl border bg-white p-4">
                    <dt className="text-brand-muted text-sm">Paid out</dt>
                    <dd className="mt-1 text-2xl font-bold">{formatPrice(funnel.paid_cents)}</dd>
                    <dd className="text-brand-muted text-xs">{funnel.partners_with_referrals} partners with referrals</dd>
                </div>
            </dl>
            <SectionCard title="Leaderboard" className="mb-5">
                {leaderboard.length === 0 ? (
                    <p className="text-sm">No referrals in this period yet.</p>
                ) : (
                    <ol className="divide-brand-line divide-y text-sm">
                        {leaderboard.map((r, i) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <strong>{i + 1}.</strong> {r.name} <span className="text-brand-muted">({KIND[r.kind]})</span>
                                </span>
                                <span className="text-brand-muted">
                                    {r.clicks} clicks · {r.leads} leads · {r.converted} converted · {r.active} active ·{' '}
                                    <strong className="text-brand-ink">{formatPrice(r.earned_cents)}</strong>
                                </span>
                            </li>
                        ))}
                    </ol>
                )}
            </SectionCard>
            <SectionCard title="Partners" className="mb-5">
                <div className="mb-3 grid gap-2 text-sm sm:grid-cols-3">
                    <select
                        aria-label="Agency"
                        className={field}
                        value={filters.agency ?? ''}
                        onChange={(e) => go({ agency: e.target.value === '' ? null : Number(e.target.value) })}
                    >
                        <option value="">All agencies</option>
                        {agencies.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Kind" className={field} value={filters.kind ?? ''} onChange={(e) => go({ kind: e.target.value || null })}>
                        <option value="">Agencies, agents and outside partners</option>
                        <option value="agency">Agencies</option>
                        <option value="agent">Agents</option>
                        <option value="partner">Outside partners</option>
                        <option value="sre">socialrealestate.ai members</option>
                    </select>
                    <input
                        aria-label="Search by name, email or code"
                        placeholder="Search by name, email or code"
                        className={field}
                        defaultValue={filters.q ?? ''}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                go({ q: (e.target as HTMLInputElement).value });
                            }
                        }}
                    />
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="text-brand-muted">
                            <tr>
                                <th className="py-2 pr-3">Partner</th>
                                <th className="py-2 pr-3 text-right">Clicks</th>
                                <th className="py-2 pr-3 text-right">Leads</th>
                                <th className="py-2 pr-3 text-right">Trials</th>
                                <th className="py-2 pr-3 text-right">Converted</th>
                                <th className="py-2 pr-3 text-right">Active</th>
                                <th className="py-2 pr-3 text-right">Earned</th>
                                <th className="py-2">Rate and status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {list.map((r) => (
                                <PartnerRow key={r.id} row={r} fallback={r.kind === 'sre' ? defaults.partner : defaults[r.kind]} />
                            ))}
                        </tbody>
                    </table>
                    {list.length === 0 && <p className="py-3 text-sm">No partners match.</p>}
                </div>
            </SectionCard>
        </>
    );
}

function PartnerRow({ row, fallback }: { row: Row; fallback: number }) {
    const form = useForm({ rate_percent: row.rate === null ? '' : String(row.rate), status: row.status });

    return (
        <tr className="border-brand-line border-t align-top">
            <td className="py-2 pr-3">
                {row.name}
                <span className="text-brand-muted block text-xs">
                    {KIND[row.kind]} · {row.code}
                </span>
                {/* The partner's link, so HQ can test it (tester report, 19 Dec 2026). */}
                <a href={`/r/${row.code}`} target="_blank" rel="noreferrer" className="text-brand-green block text-xs underline">
                    Partner link: /r/{row.code}
                </a>
            </td>
            <td className="py-2 pr-3 text-right">{row.clicks}</td>
            <td className="py-2 pr-3 text-right">{row.leads}</td>
            <td className="py-2 pr-3 text-right">{row.trials}</td>
            <td className="py-2 pr-3 text-right">{row.converted}</td>
            <td className="py-2 pr-3 text-right">{row.active}</td>
            <td className="py-2 pr-3 text-right font-semibold">{formatPrice(row.earned_cents)}</td>
            <td className="py-2">
                <form
                    className="flex flex-wrap items-center gap-1"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, rate_percent: d.rate_percent === '' ? null : Number(d.rate_percent) }));
                        form.put(`/admin/partners/${row.id}`, { preserveScroll: true });
                    }}
                >
                    <input
                        aria-label={`Rate for ${row.name}`}
                        className="border-brand-line w-16 rounded-lg border px-2 py-1"
                        placeholder={`${fallback}`}
                        value={form.data.rate_percent}
                        onChange={(e) => form.setData('rate_percent', e.target.value)}
                    />
                    %
                    <select
                        aria-label={`Status of ${row.name}`}
                        className="border-brand-line rounded-lg border px-1 py-1"
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                    >
                        <option value="active">Active</option>
                        <option value="paused">Paused</option>
                    </select>
                    <button type="submit" disabled={form.processing} className="underline">
                        Save
                    </button>
                </form>
            </td>
        </tr>
    );
}
