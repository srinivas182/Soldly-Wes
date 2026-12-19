import { router, usePage } from '@inertiajs/react';

import { AdminMoneyTabs } from '@/components/soldly/admin-money-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';

export interface SrePaymentRow {
    id: number;
    kind: 'package_part' | 'package';
    status: string;
    amount_cents: number;
    payer: string;
    listing: string | null;
    package: string | null;
    error: string | null;
    date: string | null;
}

interface Props {
    stripe: { account: string | null; ready: boolean; on: boolean; details_submitted: boolean };
    payments: SrePaymentRow[];
}

const STATUS: Record<string, string> = {
    pending: 'Waiting',
    needs_action: 'Waiting for the payer',
    paid: 'Paid',
    failed: 'Failed',
    cancelled: 'Cancelled',
    refunded: 'Refunded',
};

/** socialrealestate.ai's Stripe account and every payment to SRE (Sprint 48.1–48.2). */
export default function SrePayments({ stripe, payments }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <BackOfficeShell area="admin" title="SRE payments">
            <PageHeader
                title="Payments to socialrealestate.ai"
                description="With this on, the SRE part of a seller's package goes to SRE with the same card payment, and SRE's own packages are charged in SRE's name to the saved card."
                actions={
                    <a href="/admin/payments-report" className="text-brand-green font-medium underline">
                        Payments report
                    </a>
                }
            />
            <AdminMoneyTabs current="socialrealestate.ai (SRE)" />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {(errors.on || errors.confirm) && (
                <p role="alert" className="bg-tone-red-bg text-tone-red-fg mb-4 rounded-xl p-3 text-sm">
                    {errors.on ?? errors.confirm}
                </p>
            )}
            <SectionCard title="SRE's Stripe account" className="mb-5">
                <dl className="grid gap-2 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-brand-muted">Account</dt>
                        <dd className="font-medium">{stripe.account ?? 'Not set up yet'}</dd>
                    </div>
                    <div>
                        <dt className="text-brand-muted">Can take payments</dt>
                        <dd className="font-medium">{stripe.ready ? 'Yes' : stripe.details_submitted ? 'Stripe is checking' : 'Not yet'}</dd>
                    </div>
                    <div>
                        <dt className="text-brand-muted">Paying SRE through Stripe</dt>
                        <dd className="font-medium">{stripe.on && stripe.ready ? 'On' : 'Off'}</dd>
                    </div>
                </dl>
                <div className="mt-4 flex flex-wrap items-center gap-4 text-sm">
                    <button
                        type="button"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                        onClick={() => router.post('/admin/sre-payments/onboarding')}
                    >
                        {stripe.account ? 'Continue SRE’s Stripe setup' : 'Set up SRE’s Stripe account'}
                    </button>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={stripe.on}
                            disabled={!stripe.ready && !stripe.on}
                            onChange={(e) => router.put('/admin/sre-payments/switch', { on: e.target.checked }, { preserveScroll: true })}
                        />
                        Pay SRE through Stripe
                    </label>
                </div>
                <p className="text-brand-muted mt-2 text-xs">
                    SRE fills in Stripe’s own form; SRE’s bank details never reach us. While this is off, Soldly pays SRE from the monthly statement.
                </p>
            </SectionCard>
            <SectionCard title={`Payments (${payments.length})`}>
                {payments.length === 0 ? (
                    <p className="text-brand-muted text-sm">No payments to SRE through Stripe yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {payments.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <span className="font-medium">
                                        {p.kind === 'package' ? `SRE package: ${p.package ?? ''}` : 'SRE part of a seller package'}
                                    </span>
                                    <span className="text-brand-muted block text-xs">
                                        {[p.listing, p.date, p.payer === 'agency' ? 'agency card' : 'their own card'].filter(Boolean).join(' · ')}
                                        {p.error ? ` · ${p.error}` : ''}
                                    </span>
                                </span>
                                <span className="flex items-center gap-3 font-medium">
                                    {formatCents(p.amount_cents)} · {STATUS[p.status] ?? p.status}
                                    {p.kind === 'package' && p.status === 'paid' && (
                                        <button
                                            type="button"
                                            className="text-sm underline"
                                            onClick={() => {
                                                const confirm = window.prompt(
                                                    'Refund this SRE package in full? The money comes back from SRE’s account. Type REFUND to confirm.',
                                                );
                                                if (confirm !== null)
                                                    router.post(`/admin/sre-payments/${p.id}/refund`, { confirm }, { preserveScroll: true });
                                            }}
                                        >
                                            Refund<span className="sr-only"> {p.package}</span>
                                        </button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
