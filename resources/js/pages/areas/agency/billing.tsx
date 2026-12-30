import { router, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Tone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCents, formatCentsExact, formatPrice } from '@/lib/money';
import { type Quote, type TierPricing, plusGst, priceUnit, quote } from '@/lib/plan-pricing';
import { type SharedData } from '@/types';

interface Plan extends TierPricing {
    slug: string;
    name: string;
    summary: string;
    monthly_price_cents: number;
    yearly_price_cents: number;
    max_offices: number | null;
    max_members: number | null;
}

interface Subscription {
    plan: string;
    plan_name: string;
    interval: 'month' | 'year';
    price_cents: number;
    old_prices?: boolean;
    status: string;
    status_label: string;
    trial_ends_at: string | null;
    trial_days_left: number | null;
    trial_extensions?: { days: number; reason: string; at: string }[];
    current_period_ends_at: string | null;
    cancel_at_period_end: boolean;
    grace_ends_at: string | null;
    has_card: boolean;
    quote?: Quote;
}

interface BillingProps {
    subscription: Subscription | null;
    plans: Plan[];
    usage: { members: number; offices: number };
    agents?: number;
    /** Sprint 51.5: agents who pay for their own plan, not on this bill. */
    agentsPayingThemselves?: number;
    sre_feed?: boolean;
    /** Sprint 31.4: the feed and its price stop at the next billing date. */
    sre_feed_off_at?: string | null;
    invoices: { id: string; number: string; title: string; total_cents: number; issued_at: string }[];
    id_checks?: { period: string; allowance: number; used: number; over: number; price_cents: number };
    messages?: { period: string; allowance: number; used: number; sms: number; whatsapp: number; over: number; prices: Record<string, number> };
    returned: string | null;
}

const statusTone: Record<string, Tone> = { trialing: 'blue', active: 'green', past_due: 'orange', paused: 'red', cancelled: 'gray' };
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' }) : '');
const primary = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const secondary = 'border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-5 text-sm font-semibold';

/** The agency's SoldSolo subscription. Card details stay with Stripe; we never see them. */
export default function Billing({
    subscription: s,
    plans,
    usage,
    agents = 1,
    agentsPayingThemselves = 0,
    sre_feed = false,
    sre_feed_off_at = null,
    invoices,
    messages,
    id_checks,
    returned,
}: BillingProps) {
    const { errors, flash, gstPercent = 0 } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [interval, setInterval] = useState<'month' | 'year'>(s?.interval ?? 'month');
    const [busy, setBusy] = useState(false);
    const post = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    if (!s) {
        return (
            <BackOfficeShell area="agency" title="Billing">
                <PageHeader title="Billing" />
                <p>Your agency was set up by the SoldSolo team and has no subscription to manage here. Contact us with any billing questions.</p>
            </BackOfficeShell>
        );
    }

    const needsCard = !s.has_card || s.status === 'cancelled';

    return (
        <BackOfficeShell area="agency" title="Billing">
            <PageHeader
                title="Billing"
                description="Your SoldSolo plan, card and invoices."
                actions={
                    <a
                        href="/agency/ai-credits"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium"
                    >
                        AI credits
                    </a>
                }
            />
            {returned === 'done' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Thanks, your card is saved. It can take a minute for your plan to update here.
                </p>
            )}
            {flash.status === 'plan-changed' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Plan changed. Any difference is added to or taken off your next invoice.
                </p>
            )}

            <div className="grid gap-5 xl:grid-cols-[1fr_1.2fr]">
                <SectionCard title="Your plan">
                    <div className="flex flex-wrap items-center gap-3">
                        <p className="text-2xl font-bold">{s.plan_name}</p>
                        <StatusBadge tone={statusTone[s.status]}>{s.status_label}</StatusBadge>
                    </div>
                    <p className="mt-1">
                        {s.old_prices || !s.quote || s.quote.gst_cents === 0 ? (
                            <>
                                {formatCents(s.price_cents)} a {s.interval === 'year' ? 'year' : 'month'}
                                {s.old_prices ? ', including GST' : ''}
                            </>
                        ) : (
                            <>
                                {formatPrice(s.quote.subtotal_cents)} + GST {formatPrice(s.quote.gst_cents)} ={' '}
                                <strong>{formatPrice(s.quote.total_cents)}</strong> a {s.interval === 'year' ? 'year' : 'month'}
                            </>
                        )}
                    </p>
                    {s.quote && s.quote.lines.length > 1 && (
                        <ul aria-label="What your price is made of" className="text-brand-muted mt-2 space-y-1 text-sm">
                            {s.quote.lines.map((l) => (
                                <li key={l.component} className="flex justify-between gap-3">
                                    <span>
                                        {l.label}
                                        {l.quantity > 1 ? ` × ${l.quantity}` : ''}
                                    </span>
                                    <span>{formatCents(l.total_cents)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="text-brand-muted mt-3 space-y-1 text-sm">
                        {s.status === 'trialing' && (
                            <p>
                                Free trial ends {date(s.trial_ends_at)} ({s.trial_days_left} days left).{' '}
                                {s.has_card ? 'Your first payment is taken then.' : 'Add a card to keep going; no charge until then.'}
                            </p>
                        )}
                        {(s.trial_extensions ?? []).map((e) => (
                            <p key={e.at}>
                                We extended your trial by {e.days} {e.days === 1 ? 'day' : 'days'} on {date(e.at)}: {e.reason}
                            </p>
                        ))}
                        {s.status === 'active' && s.current_period_ends_at && (
                            <p>
                                {s.cancel_at_period_end ? 'Ends' : 'Renews'} {date(s.current_period_ends_at)}.
                            </p>
                        )}
                        {s.status === 'past_due' && (
                            <p className="text-tone-orange-fg">Payment overdue. Please update your card by {date(s.grace_ends_at)}.</p>
                        )}
                        {s.status === 'paused' && (
                            <p className="text-tone-red-fg">Paused. Live listings stay live; new listings wait until you subscribe.</p>
                        )}
                        {s.cancel_at_period_end && s.status !== 'cancelled' && <p>Your subscription stops at the end of this period.</p>}
                        <p>
                            Using {usage.members} team member{usage.members === 1 ? '' : 's'} and {usage.offices} office
                            {usage.offices === 1 ? '' : 's'}.
                        </p>
                        <p>
                            {agents} agent{agents === 1 ? '' : 's'} with a website switched on. Only these agents count towards a per-agent price;
                            admins and assistants are free.
                        </p>
                        {agentsPayingThemselves > 0 && (
                            <p>
                                {agentsPayingThemselves} agent{agentsPayingThemselves === 1 ? ' pays' : 's pay'} for their own plan, so{' '}
                                {agentsPayingThemselves === 1 ? 'isn’t' : 'aren’t'} on this bill. Choose each agent’s plan and who pays on the{' '}
                                <a href="/agency/team" className="underline">
                                    Team page
                                </a>
                                .
                            </p>
                        )}
                    </div>
                    <InputError message={errors.plan} className="mt-3" />
                    <div className="mt-5 flex flex-wrap gap-3">
                        {needsCard ? (
                            <button type="button" className={primary} disabled={busy} onClick={() => post('/agency/billing/checkout')}>
                                {s.status === 'trialing' ? 'Add a card' : 'Subscribe'}
                            </button>
                        ) : (
                            <button type="button" className={secondary} disabled={busy} onClick={() => post('/agency/billing/portal')}>
                                Manage card
                            </button>
                        )}
                        {s.status !== 'cancelled' &&
                            (s.cancel_at_period_end ? (
                                <button type="button" className={secondary} disabled={busy} onClick={() => post('/agency/billing/resume')}>
                                    Keep my subscription
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="text-brand-muted min-h-11 px-2 text-sm underline"
                                    disabled={busy}
                                    onClick={() => {
                                        if (window.confirm('Cancel at the end of this period? Your storefront keeps working until then.')) {
                                            post('/agency/billing/cancel');
                                        }
                                    }}
                                >
                                    Cancel subscription
                                </button>
                            ))}
                    </div>
                    <p className="text-brand-muted mt-4 text-xs">Payments are handled by Stripe. SoldSolo never sees or stores your card number.</p>
                </SectionCard>

                <SectionCard title="Change plan">
                    <div className="mb-4 inline-flex rounded-full border p-1" role="radiogroup" aria-label="Billing period">
                        {(['month', 'year'] as const).map((i) => (
                            <button
                                key={i}
                                type="button"
                                role="radio"
                                aria-checked={interval === i}
                                onClick={() => setInterval(i)}
                                className={`min-h-10 rounded-full px-4 text-sm font-medium ${interval === i ? 'bg-brand-ink text-white' : ''}`}
                            >
                                {i === 'month' ? 'Monthly' : 'Yearly (2 months free)'}
                            </button>
                        ))}
                    </div>
                    <ul className="space-y-3">
                        {plans.map((p) => {
                            const current = p.slug === s.plan && interval === s.interval;
                            return (
                                <li
                                    key={p.slug}
                                    className="border-brand-line flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4"
                                >
                                    <span>
                                        <span className="block font-semibold">
                                            {p.name} · {formatCents(interval === 'year' ? p.yearly_price_cents : p.monthly_price_cents)}
                                            <span className="text-brand-muted text-sm font-normal">
                                                {plusGst(gstPercent)} {priceUnit(p, interval, formatCents)}
                                            </span>
                                        </span>
                                        {(p.pricing_model ?? 'flat') !== 'flat' && (
                                            <span className="block text-sm">
                                                With your {agents} agent{agents === 1 ? '' : 's'}:{' '}
                                                <strong>{formatPrice(quote(p, interval, agents, sre_feed, gstPercent).total_cents)}</strong> a{' '}
                                                {interval === 'year' ? 'year' : 'month'}
                                                {gstPercent > 0 ? ', including GST' : ''}
                                            </span>
                                        )}
                                        <span className="text-brand-muted text-sm">
                                            {p.max_offices === null
                                                ? 'Unlimited offices'
                                                : `${p.max_offices} office${p.max_offices === 1 ? '' : 's'}`}{' '}
                                            · {p.max_members === null ? 'unlimited team' : `${p.max_members} team members`}
                                        </span>
                                    </span>
                                    {current ? (
                                        <span className="text-brand-green text-sm font-semibold">Current plan</span>
                                    ) : (
                                        <button
                                            type="button"
                                            className={secondary}
                                            disabled={busy}
                                            onClick={() =>
                                                router.put(
                                                    '/agency/billing/plan',
                                                    { plan: p.slug, interval },
                                                    { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                                                )
                                            }
                                        >
                                            Switch to {p.name}
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </SectionCard>
            </div>

            <SreFeedCard on={sre_feed} offAt={sre_feed_off_at} plan={plans.find((p) => p.slug === s.plan)} interval={s.interval} agents={agents} />

            {id_checks && id_checks.allowance + id_checks.used > 0 && (
                <SectionCard title="Buyer ID checks this month" className="mt-5">
                    <p className="text-sm">
                        {id_checks.used} of {id_checks.allowance} ID checks included in your plan.
                        {id_checks.over > 0
                            ? ` ${id_checks.over} beyond your allowance will be added to your next invoice at $${(id_checks.price_cents / 100).toFixed(2)} each.`
                            : ` Checks beyond the allowance are $${(id_checks.price_cents / 100).toFixed(2)} each, including GST. A buyer who is already verified is not charged again.`}
                    </p>
                </SectionCard>
            )}
            {messages && (
                <SectionCard title="SMS and WhatsApp this month" className="mt-5">
                    <p className="text-sm">
                        {messages.used} of {messages.allowance} messages included in your plan ({messages.sms} SMS parts, {messages.whatsapp}{' '}
                        WhatsApp).
                        {messages.over > 0
                            ? ` ${messages.over} beyond your allowance will be added to your next invoice.`
                            : ' Messages beyond the allowance are added to your next invoice'}
                        {messages.over === 0 &&
                            ` at ${messages.prices.sms ?? 8}c per SMS part and ${messages.prices.whatsapp ?? 10}c per WhatsApp message, including GST.`}
                    </p>
                    <div
                        className="bg-brand-cream mt-3 h-2 overflow-hidden rounded-full"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={messages.allowance}
                        aria-valuenow={messages.used}
                        aria-label="Messages used"
                    >
                        <div
                            className="bg-brand-green h-full"
                            style={{ width: `${messages.allowance > 0 ? Math.min(100, (messages.used / messages.allowance) * 100) : 100}%` }}
                        />
                    </div>
                </SectionCard>
            )}
            <SectionCard title="Invoices" className="mt-5">
                {invoices.length === 0 ? (
                    <EmptyState icon={FileText} title="No invoices yet">
                        Your tax invoices appear here after each payment.
                    </EmptyState>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {invoices.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                <span>
                                    {i.title} {i.number} · {date(i.issued_at)}
                                </span>
                                <span className="flex items-center gap-4">
                                    <span className="font-semibold">{formatCentsExact(i.total_cents)}</span>
                                    <a
                                        aria-label={`Download PDF for ${i.number} (opens in a new tab)`}
                                        href={`/invoices/${i.id}/pdf`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="text-brand-green text-sm font-medium underline"
                                    >
                                        Download PDF
                                    </a>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

/** Sending the agency's listings to socialrealestate.ai, and what it adds to the price (Sprint 30.1). */
function SreFeedCard({
    on,
    offAt = null,
    plan,
    interval,
    agents,
}: {
    on: boolean;
    offAt?: string | null;
    plan?: Plan;
    interval: 'month' | 'year';
    agents: number;
}) {
    const ending = on && offAt !== null;
    const [busy, setBusy] = useState(false);
    const { flash } = usePage<SharedData>().props;
    if (!plan) {
        return null;
    }
    const extra = quote(plan, interval, agents, true).total_cents - quote(plan, interval, agents, false).total_cents;
    const toggle = () =>
        router.put(
            '/agency/billing/sre-feed',
            { sre_feed: ending ? true : !on },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <SectionCard title="socialrealestate.ai feed" className="mt-5">
            {(flash.status === 'sre-feed-on' || flash.status === 'sre-feed-off') && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-3 rounded-xl px-4 py-3 text-sm font-medium">
                    {flash.status === 'sre-feed-on'
                        ? 'Your listings will go to socialrealestate.ai.'
                        : 'Your listings keep going to socialrealestate.ai until your next billing date, then stop.'}{' '}
                    The change shows on your next invoice.
                </p>
            )}
            <p className="text-sm">
                {ending
                    ? `Ending: your listings go to socialrealestate.ai until ${new Date(offAt as string).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}. From then your website is at the standard price.`
                    : on
                      ? 'On: your listings are sent to socialrealestate.ai.'
                      : 'Off: your listings are not sent to socialrealestate.ai.'}
                {extra > 0 && ` It adds ${formatCents(extra)} a ${interval === 'year' ? 'year' : 'month'} for your plan.`}
            </p>
            <button type="button" className={`${on ? secondary : primary} mt-4`} disabled={busy} onClick={toggle}>
                {ending ? 'Keep the feed on' : on ? 'Turn the feed off' : 'Turn the feed on'}
            </button>
        </SectionCard>
    );
}
