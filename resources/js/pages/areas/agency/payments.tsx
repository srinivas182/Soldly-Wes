import { router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge, type Tone } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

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
}

const tone: Record<string, Tone> = { active: 'green', restricted: 'orange', pending: 'orange', disconnected: 'red' };

/** Connecting the agency's own Stripe account (Stripe Connect). */
export default function Payments({ account, returned }: PaymentsProps) {
    const [busy, setBusy] = useState(false);
    const connect = () => router.post('/agency/payments/connect', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const active = account?.status === 'active';

    return (
        <BackOfficeShell area="agency" title="Payments">
            <PageHeader
                title="Payments"
                description="Sellers pay you directly for your packages. SoldSolo takes no fee per seller."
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
        </BackOfficeShell>
    );
}
