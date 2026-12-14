import { usePage } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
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
    referrals: { id: number; name: string; stage: 'lead' | 'trial' | 'active' | 'cancelled'; source: string; rate: number; since: string }[];
    children?: React.ReactNode;
}

const STAGES: Record<string, string> = { lead: 'Lead', trial: 'On free trial', active: 'Paying', cancelled: 'Stopped paying' };

/** "Refer and earn" (Sprint 40): the partner's link and code, and how their referrals are going. */
export default function PartnerDashboard({ area, enabled, partner, rate, term, funnel, wallet, referrals, children }: PartnerPageProps) {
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
