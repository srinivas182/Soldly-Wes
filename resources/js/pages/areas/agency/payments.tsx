import { router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge, type Tone } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

interface PaymentsProps {
    account: {
        status: string;
        label: string;
        charges_enabled: boolean;
        payouts_enabled: boolean;
        requirements: string[];
        connected_at: string | null;
    } | null;
    returned: string | null;
    /** Sprint 15C.4: success fees raised when private-sale homes sold. */
    successFees?: { id: string; address: string | null; seller: string; total_cents: number; status: string; date: string | null }[];
}

const FEE_STATUS: Record<string, [string, Tone]> = {
    pending: ['Due', 'orange'],
    paid: ['Paid', 'green'],
    cancelled: ['Waived', 'gray'],
    refunded: ['Refunded', 'gray'],
    partly_refunded: ['Part refunded', 'gray'],
};

const tone: Record<string, Tone> = { active: 'green', restricted: 'orange', pending: 'orange', disconnected: 'red' };

/** Connecting the agency's own Stripe account (Stripe Connect). */
export default function Payments({ account, returned, successFees = [] }: PaymentsProps) {
    const [busy, setBusy] = useState(false);
    const connect = () => router.post('/agency/payments/connect', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const active = account?.status === 'active';

    return (
        <BackOfficeShell area="agency" title="Payments">
            <PageHeader
                title="Payments"
                description="Connect your own Stripe account if you take payments on your website. SoldSolo takes no fee on them."
                actions={
                    <a href="/agency/payments/pay-later" className="text-brand-green font-medium underline">
                        Pay at settlement
                    </a>
                }
            />
            {returned === 'returned' && !active && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Thanks. Stripe is checking your details; this page updates when they are done.
                </p>
            )}
            <SectionCard title="Your Stripe account">
                {account && (
                    <div className="mb-4 flex flex-wrap items-center gap-3">
                        <StatusBadge tone={tone[account.status] ?? 'gray'}>{account.label}</StatusBadge>
                        {active && (
                            <span className="flex items-center gap-1 text-sm">
                                <CheckCircle2 className="text-brand-green size-4" aria-hidden="true" /> Taking payments
                                {account.payouts_enabled ? ' and paying out to your bank' : ', payouts not set up yet'}
                            </span>
                        )}
                    </div>
                )}
                {!active && (
                    <ul className="mb-5 list-disc space-y-1 pl-5">
                        <li>You are the merchant: sellers see your agency name on their card statement and receipt.</li>
                        <li>Money goes to your bank account on Stripe's normal payout schedule.</li>
                        <li>You see payments and refunds in your own Stripe dashboard. Card and Afterpay are both accepted.</li>
                        <li>Already use Stripe? Sign in with your existing account during setup.</li>
                    </ul>
                )}
                {account && account.requirements.length > 0 && (
                    <p className="text-tone-orange-fg mb-4 text-sm">Stripe still needs {account.requirements.length} details from you.</p>
                )}
                {active ? (
                    <a
                        href="https://dashboard.stripe.com/"
                        target="_blank"
                        rel="noreferrer"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-5 text-sm font-semibold"
                    >
                        Open my Stripe dashboard
                    </a>
                ) : (
                    <button
                        type="button"
                        onClick={connect}
                        disabled={busy}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                    >
                        {account ? 'Finish Stripe setup' : 'Connect Stripe'}
                    </button>
                )}
            </SectionCard>

            <SectionCard title="How the money works" className="mt-5">
                <ul className="grid gap-4 text-sm sm:grid-cols-3">
                    <li>
                        <p className="font-semibold">What sellers buy</p>
                        <p className="text-brand-muted mt-1">Your packages and add-ons, with your prices. Sellers pay you at checkout.</p>
                        <a href="/agency/packages" className="text-brand-green mt-2 inline-block font-medium underline">
                            Packages and pricing
                        </a>
                    </li>
                    <li>
                        <p className="font-semibold">Pay at settlement</p>
                        <p className="text-brand-muted mt-1">Let a seller pay from the sale proceeds instead of up front.</p>
                        <a href="/agency/payments/pay-later" className="text-brand-green mt-2 inline-block font-medium underline">
                            Set up pay at settlement
                        </a>
                    </li>
                    <li>
                        <p className="font-semibold">Your own plan</p>
                        <p className="text-brand-muted mt-1">What your agency pays for the platform is separate, on your card.</p>
                        <a href="/agency/billing" className="text-brand-green mt-2 inline-block font-medium underline">
                            Billing
                        </a>
                    </li>
                </ul>
                {successFees.length === 0 && (
                    <p className="text-brand-muted border-brand-line mt-4 border-t pt-4 text-sm">
                        No success fees yet. They show here when a home on a package with a success fee is marked sold.
                    </p>
                )}
            </SectionCard>

            {successFees.length > 0 && (
                <SectionCard title="Success fees" className="mt-5">
                    <p className="text-brand-muted mb-3 text-sm">
                        Raised when a home on a package with a success fee is marked sold. Sellers pay to your Stripe account.
                    </p>
                    <ul className="divide-brand-line divide-y">
                        {successFees.map((f) => {
                            const [label, t] = FEE_STATUS[f.status] ?? [f.status, 'gray' as Tone];
                            return (
                                <li key={f.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                    <span>
                                        <span className="font-medium">{f.address ?? 'Listing'}</span> · {f.seller} · {formatCentsExact(f.total_cents)}
                                        {f.date ? <span className="text-brand-muted"> · {f.date}</span> : null}
                                    </span>
                                    <span className="flex items-center gap-3">
                                        <StatusBadge tone={t}>{label}</StatusBadge>
                                        {f.status === 'pending' && (
                                            <button
                                                type="button"
                                                className="text-brand-green font-medium underline"
                                                onClick={() =>
                                                    router.post(`/agency/payments/success-fees/${f.id}/waive`, {}, { preserveScroll: true })
                                                }
                                            >
                                                Waive
                                            </button>
                                        )}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
