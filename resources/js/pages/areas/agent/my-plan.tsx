import { router } from '@inertiajs/react';
import { Check, CreditCard } from 'lucide-react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents } from '@/lib/money';

interface MyPlanProps {
    agency: string;
    plan: { name: string; summary: string; features: string[]; price_cents: number } | null;
    interval: 'month' | 'year';
    paidBy: 'agency' | 'agent';
    status: 'unpaid' | 'active' | 'past_due' | 'cancelled' | null;
    trialEnds: string | null;
    paused: boolean;
}

/** The agent's plan, who pays for it, and their card when they pay (Sprint 51.5). */
export default function MyPlan({ agency, plan, interval, paidBy, status, trialEnds, paused }: MyPlanProps) {
    const per = interval === 'year' ? 'a year' : 'a month';
    const cardOn = status === 'active' || status === 'past_due';

    return (
        <BackOfficeShell area="agent" title="My plan">
            <PageHeader title="My plan" description={`Your plan with ${agency}, and who pays for it.`} />
            <div className="grid max-w-4xl gap-5 lg:grid-cols-[1.2fr_1fr]">
                <SectionCard title={plan ? `${plan.name} plan` : 'Your plan'}>
                    {plan ? (
                        <>
                            <p className="text-brand-muted">{plan.summary}</p>
                            <ul className="mt-4 space-y-1.5 text-sm">
                                {plan.features.map((f) => (
                                    <li key={f} className="flex gap-2">
                                        <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                        {f}
                                    </li>
                                ))}
                            </ul>
                            <p className="text-brand-muted mt-4 text-sm">Your principal chooses your plan. Ask them if you need a different one.</p>
                        </>
                    ) : (
                        <p>Your agency is setting up its plan.</p>
                    )}
                </SectionCard>

                <SectionCard title="Who pays">
                    {paidBy === 'agency' ? (
                        <p>
                            <strong>{agency} pays for your plan.</strong> There is nothing for you to do.
                        </p>
                    ) : (
                        <div className="space-y-4">
                            <p>
                                <strong>You pay for your plan</strong>
                                {plan && (
                                    <>
                                        : {formatCents(plan.price_cents)} {per} + GST
                                    </>
                                )}
                                .
                            </p>
                            {paused && (
                                <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                                    Your plan’s tools are paused until you add your card. Your logins, contacts and listings are safe.
                                </p>
                            )}
                            {status === 'past_due' && (
                                <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                                    Your last payment didn’t go through. Update your card to keep your plan.
                                </p>
                            )}
                            {!cardOn && trialEnds && (
                                <p className="text-brand-muted text-sm">
                                    Free until {trialEnds}, while your agency is on its trial. Add your card now and you won’t be charged until then.
                                </p>
                            )}
                            {cardOn ? (
                                <>
                                    <p className="text-tone-green-fg font-semibold">Your card is on file.</p>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/agent/my-plan/card')}
                                        className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-5 text-sm font-semibold"
                                    >
                                        <CreditCard className="size-4" aria-hidden="true" /> Manage card
                                    </button>
                                </>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => router.post('/agent/my-plan/checkout')}
                                    className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white"
                                >
                                    <CreditCard className="size-4" aria-hidden="true" /> Add your card
                                </button>
                            )}
                        </div>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
