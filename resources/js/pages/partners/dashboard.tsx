import { Link, router, useForm, usePage } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TestAbnHint } from '@/components/soldly/test-abn-hint';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';
import { type AreaKey } from '@/lib/navigation';

export interface PartnerFunnel {
    clicks: number;
    leads: number;
    trials: number;
    converted: number;
    active: number;
}

export interface PartnerPageProps {
    area: AreaKey;
    enabled: boolean;
    partner: { code: string; link: string; kind: 'agency' | 'agent' | 'partner'; name: string; status: string };
    rate: number;
    term: number | null;
    funnel: PartnerFunnel;
    /** Commission in cents (Sprint 40.2). */
    wallet?: { pending: number; available: number; paid: number; earned: number; this_month: number };
    /** How they're paid (Sprint 40.3). */
    payout?: {
        abn: string | null;
        gst_registered: boolean;
        method: 'stripe' | 'bank';
        account_ready: boolean;
        has_account: boolean;
        bank: { bsb: string; account_end: string; name: string } | null;
        min_cents: number;
        hold_days: number;
        frequency: 'monthly' | 'weekly';
        day: number;
    };
    payouts?: {
        id: number;
        period: string;
        amount_cents: number;
        status: string;
        statement: string | null;
        paid_at: string | null;
        error: string | null;
    }[];
    canManage?: boolean;
    /** This month's agents at the agency (Sprint 40.4): for the principal, and agents if HQ allows. */
    leaderboard?: { name: string; clicks: number; leads: number; converted: number; earned_cents: number }[];
    referrals: { id: number; name: string; stage: 'lead' | 'trial' | 'active' | 'cancelled'; source: string; rate: number; since: string }[];
    children?: React.ReactNode;
}

const STAGES: Record<string, string> = { lead: 'Lead', trial: 'On free trial', active: 'Paying', cancelled: 'Stopped paying' };

/** "Refer and earn" (Sprint 40): the partner's link and code, and how their referrals are going. */
export default function PartnerDashboard({
    area,
    enabled,
    partner,
    rate,
    term,
    funnel,
    wallet,
    payout,
    payouts = [],
    canManage = true,
    leaderboard,
    referrals,
    children,
}: PartnerPageProps) {
    const brand = usePage<{ brand?: { name: string } }>().props.brand?.name ?? 'Soldly';
    const [copied, setCopied] = useState(false);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(partner.link);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };
    const kpis: [string, number][] = [
        ['Clicks', funnel.clicks],
        ['Leads', funnel.leads],
        ['Free trials', funnel.trials],
        ['Converted', funnel.converted],
        ['Active now', funnel.active],
    ];

    return (
        <BackOfficeShell area={area} title="Refer and earn">
            <PageHeader
                title="Refer and earn"
                description={`Share your link. When an agency joins through it, you earn ${rate}% of every monthly fee they pay${term ? ` for ${term} months` : ', for as long as they pay'}.`}
            />
            {!enabled && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">The referral programme is paused. Your link still works and is counted.</p>
            )}
            {partner.status !== 'active' && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">Your partner account is paused. Contact us to start it again.</p>
            )}
            <SectionCard title="Your link" className="mb-5">
                <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <div className="rounded-xl border bg-white p-3" aria-hidden="true">
                        <QRCodeSVG value={partner.link} size={120} />
                    </div>
                    <div className="min-w-0 flex-1 space-y-2 text-sm">
                        <p className="font-mono text-base break-all">{partner.link}</p>
                        <p>
                            Code: <strong className="font-mono">{partner.code}</strong> (agencies can type it when they sign up)
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <button type="button" onClick={copy} className="bg-brand-ink min-h-10 rounded-full px-4 font-semibold text-white">
                                {copied ? 'Copied' : 'Copy link'}
                            </button>
                            <a
                                href={`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(partner.link)}`}
                                target="_blank"
                                rel="noreferrer"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border px-4 font-medium"
                            >
                                Share on LinkedIn
                            </a>
                            <a
                                href={`mailto:?subject=${encodeURIComponent(`Have a look at ${brand}`)}&body=${encodeURIComponent(`I use ${brand} for private sale and the agency back office. Have a look: ${partner.link}`)}`}
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border px-4 font-medium"
                            >
                                Email it
                            </a>
                        </div>
                    </div>
                </div>
            </SectionCard>
            <dl className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
                {kpis.map(([label, value]) => (
                    <div key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                        <dt className="text-brand-muted text-sm">{label}</dt>
                        <dd className="mt-1 text-2xl font-bold">{value.toLocaleString('en-AU')}</dd>
                    </div>
                ))}
            </dl>
            {wallet && (
                <SectionCard title="Earnings" className="mb-5">
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                        {(
                            [
                                ['Wallet balance', wallet.available, 'Ready for your next payout'],
                                ['Pending', wallet.pending, 'Held for refunds, then added to your wallet'],
                                ['Paid to you', wallet.paid, null],
                                ['Earned this month', wallet.this_month, null],
                                ['Earned in all', wallet.earned, null],
                            ] as [string, number, string | null][]
                        ).map(([label, cents, note]) => (
                            <div key={label}>
                                <dt className="text-brand-muted text-sm">{label}</dt>
                                <dd className="mt-1 text-xl font-bold">{formatPrice(cents)}</dd>
                                {note && <dd className="text-brand-muted text-xs">{note}</dd>}
                            </div>
                        ))}
                    </dl>
                </SectionCard>
            )}
            {leaderboard && leaderboard.length > 0 && (
                <SectionCard title="This month’s leaderboard" className="mb-5">
                    <ol className="divide-brand-line divide-y text-sm">
                        {leaderboard.map((r, i) => (
                            <li key={r.name} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <strong>{i + 1}.</strong> {r.name}
                                </span>
                                <span className="text-brand-muted">
                                    {r.clicks} clicks · {r.leads} leads · {r.converted} converted · {formatPrice(r.earned_cents)}
                                </span>
                            </li>
                        ))}
                    </ol>
                </SectionCard>
            )}
            <SectionCard title="socialrealestate.ai" className="mb-5">
                <p className="text-sm">
                    {brand} and <strong>socialrealestate.ai</strong> feed each other. Share your link with socialrealestate.ai members who run an
                    agency or sell property, and every agency that joins earns you commission.{' '}
                    {area === 'agency' ? (
                        <Link href="/agency/socialrealestate/join" className="underline">
                            Not on socialrealestate.ai yet? Join the network
                        </Link>
                    ) : (
                        <a href="https://socialrealestate.ai" target="_blank" rel="noreferrer" className="underline">
                            Not on socialrealestate.ai yet? Join the network
                        </a>
                    )}
                </p>
            </SectionCard>
            {payout && <PayoutSection area={area} payout={payout} payouts={payouts} canManage={canManage} />}
            {children}
            <SectionCard title="Your referrals">
                {referrals.length === 0 ? (
                    <p className="text-sm">No referrals yet. Share your link with agencies and agents you know.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {referrals.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span className="font-medium">{r.name}</span>
                                <span className="text-brand-muted">
                                    {STAGES[r.stage]} · {r.rate}% · since {new Date(r.since).toLocaleDateString('en-AU')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

/** Where the partner pages live: /partner for outside partners, /{area}/partner otherwise. */
const base = (area: AreaKey) => (area === 'partner' ? '/partner' : `/${area}/partner`);

const PAYOUT_STATUS: Record<string, string> = {
    ready: 'Waiting for approval',
    approved: 'Approved',
    paid: 'Paid',
    failed: 'Couldn’t be sent',
    cancelled: 'Cancelled',
};
const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

/** ABN, how they're paid, and their payouts with statements (Sprint 40.3). */
function PayoutSection({
    area,
    payout,
    payouts,
    canManage,
}: {
    area: AreaKey;
    payout: NonNullable<PartnerPageProps['payout']>;
    payouts: NonNullable<PartnerPageProps['payouts']>;
    canManage: boolean;
}) {
    const form = useForm({
        abn: payout.abn ?? '',
        gst_registered: payout.gst_registered,
        bsb: '',
        account: '',
        account_name: payout.bank?.name ?? '',
    });
    const when =
        payout.frequency === 'weekly'
            ? `every ${WEEKDAYS[Math.min(7, payout.day) - 1]}`
            : `on the ${payout.day}${payout.day === 1 || payout.day === 21 ? 'st' : payout.day === 2 || payout.day === 22 ? 'nd' : payout.day === 3 || payout.day === 23 ? 'rd' : 'th'} of each month`;
    const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

    return (
        <SectionCard title="Payouts" className="mb-5">
            <p className="text-sm">
                We pay {when} once your wallet reaches {formatPrice(payout.min_cents)}. Commission is held for {payout.hold_days} days first, in case
                a payment is refunded.
            </p>
            {canManage ? (
                <form
                    className="mt-4 grid gap-3 text-sm sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`${base(area)}/payout-details`, { preserveScroll: true });
                    }}
                >
                    <label className="font-medium">
                        ABN
                        <input className={field} inputMode="numeric" value={form.data.abn} onChange={(e) => form.setData('abn', e.target.value)} />
                        <InputError message={form.errors.abn} />
                        <TestAbnHint onUse={(v) => form.setData('abn', v)} />
                    </label>
                    <label className="flex items-center gap-2 font-medium sm:mt-6">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.gst_registered}
                            onChange={(e) => form.setData('gst_registered', e.target.checked)}
                        />
                        Registered for GST
                    </label>
                    {payout.method === 'bank' && (
                        <>
                            <label className="font-medium">
                                BSB
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={form.data.bsb}
                                    placeholder={payout.bank?.bsb ?? ''}
                                    onChange={(e) => form.setData('bsb', e.target.value)}
                                />
                                <InputError message={form.errors.bsb} />
                            </label>
                            <label className="font-medium">
                                Account number
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={form.data.account}
                                    placeholder={payout.bank ? `ending ${payout.bank.account_end}` : ''}
                                    onChange={(e) => form.setData('account', e.target.value)}
                                />
                                <InputError message={form.errors.account} />
                            </label>
                            <label className="font-medium sm:col-span-2">
                                Account name
                                <input
                                    className={field}
                                    maxLength={32}
                                    value={form.data.account_name}
                                    onChange={(e) => form.setData('account_name', e.target.value)}
                                />
                            </label>
                        </>
                    )}
                    <div className="sm:col-span-2">
                        <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-4 font-semibold text-white">
                            Save payout details
                        </button>
                    </div>
                </form>
            ) : (
                <p className="text-brand-muted mt-2 text-sm">Your principal manages the agency’s payout details.</p>
            )}
            {canManage && payout.method === 'stripe' && (
                <div className="mt-4 text-sm">
                    {payout.account_ready ? (
                        <p className="text-brand-green font-semibold">Your bank account is set up with Stripe.</p>
                    ) : (
                        <button
                            type="button"
                            onClick={() => router.post(`${base(area)}/payout-account`)}
                            className="border-brand-ink min-h-10 rounded-full border px-4 font-semibold"
                        >
                            {payout.has_account ? 'Finish setting up payouts with Stripe' : 'Set up payouts with Stripe'}
                        </button>
                    )}
                </div>
            )}
            {payouts.length > 0 && (
                <ul className="divide-brand-line mt-4 divide-y text-sm">
                    {payouts.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>
                                {p.period} · <strong>{formatPrice(p.amount_cents)}</strong> · {PAYOUT_STATUS[p.status] ?? p.status}
                                {p.error ? ` (${p.error})` : ''}
                            </span>
                            <Link href={`${base(area)}/statements/${p.id}`} className="underline">
                                Statement {p.statement}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}
