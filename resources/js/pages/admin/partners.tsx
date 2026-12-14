import { Link, router, useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';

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
    /** Sprint 40.4: partners, funnel and leaderboard. */
    children?: ReactNode;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';
const STATUSES = ['ready', 'approved', 'paid', 'failed', 'cancelled'];

/** HQ: the referral programme's settings and payouts (Sprint 40.3). */
export default function AdminPartners({ settings, bank, payouts, filter, totals, children }: AdminPartnersProps) {
    return (
        <BackOfficeShell area="admin" title="Referral partners">
            <PageHeader
                title="Referral partners"
                description="Every agency and agent is a partner. Set the rates and payouts, and approve payouts here."
            />
            <FlashStatus />
            {children}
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
