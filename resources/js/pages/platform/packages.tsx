import { router, usePage } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { type Tone, StatusBadge } from '@/components/soldly/status-badge';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents, formatCentsExact } from '@/lib/money';
import { type SharedData } from '@/types';

interface CreditRow {
    id: string;
    address: string;
    suburb: string;
    package: string;
    price_cents: number;
    paid_cents?: number | null;
    includes_sre: boolean;
    status: 'available' | 'offered' | 'used' | 'refunded' | 'expired';
    agent_bought: boolean;
    rental?: boolean;
    offered_to: string | null;
    offered_agency: string | null;
    answer_by: string | null;
    expires_at: string | null;
    listing_url: string | null;
    seller?: string;
    agency?: string | null;
}

interface AgentOption {
    id: number;
    name: string;
    agency: string | null;
    areas: string[];
    sold: number;
}

interface PackagesProps {
    mine: CreditRow[];
    offered: CreditRow[];
    bought: boolean;
    canBuy: boolean;
}

const statusLabel: Record<CreditRow['status'], [string, Tone]> = {
    available: ['Ready to use', 'green'],
    offered: ['Waiting for the agent', 'blue'],
    used: ['Used', 'gray'],
    refunded: ['Refunded', 'gray'],
    expired: ['Expired', 'gray'],
};
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' }) : '');
const primary = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const secondary = 'border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-5 text-sm font-semibold';

const statusText: Record<string, string> = {
    'package-given': "Sent. We've emailed the agent; they have 7 days to accept.",
    'package-taken-back': 'The package is back with you.',
    'package-declined': 'Declined. The package is back with the seller.',
};

/** Give a package to an agent: search the directory by name, or see agents who cover the suburb. */
function GiveToAgent({ credit, onClose }: { credit: CreditRow; onClose: () => void }) {
    const [name, setName] = useState('');
    const [agents, setAgents] = useState<AgentOption[]>([]);
    const [loading, setLoading] = useState(true);
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    useEffect(() => {
        let live = true;
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const response = await fetch(`/packages/${credit.id}/agents?name=${encodeURIComponent(name)}`, {
                    headers: { Accept: 'application/json' },
                });
                const data = response.ok ? ((await response.json()) as { data: AgentOption[] }).data : [];
                if (live) setAgents(data);
            } finally {
                if (live) setLoading(false);
            }
        }, 250);
        return () => {
            live = false;
            window.clearTimeout(timer);
        };
    }, [credit.id, name]);

    return (
        <div className="bg-brand-cream mt-4 rounded-2xl p-4">
            <label className="block text-sm font-medium">
                Find an agent by name
                <input
                    className="border-brand-line mt-1 block min-h-11 w-full rounded-xl border bg-white px-4"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder={`Or see agents who cover ${credit.suburb}`}
                />
            </label>
            <InputError message={errors.agent ?? errors.credit} className="mt-1" />
            <p className="text-brand-muted mt-3 text-sm" aria-live="polite">
                {loading
                    ? 'Looking…'
                    : agents.length === 0
                      ? 'No agents found. Try another name.'
                      : name === ''
                        ? `Agents who cover ${credit.suburb}:`
                        : 'Agents found:'}
            </p>
            <ul className="mt-2 space-y-2">
                {agents.map((a) => (
                    <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white p-3">
                        <span>
                            <span className="block font-semibold">{a.name}</span>
                            <span className="text-brand-muted text-sm">
                                {a.agency}
                                {a.sold > 0 ? ` · ${a.sold} sold this year` : ''}
                            </span>
                        </span>
                        <button
                            type="button"
                            className={secondary}
                            onClick={() => router.post(`/packages/${credit.id}/give`, { agent: a.id }, { preserveScroll: true, onSuccess: onClose })}
                        >
                            Give to {a.name}
                        </button>
                    </li>
                ))}
            </ul>
            <button type="button" className="text-brand-muted mt-3 min-h-10 text-sm underline" onClick={onClose}>
                Cancel
            </button>
        </div>
    );
}

/** Packages bought for a property (Sprint 30.3): use one, give it to an agent, or answer one given to you. */
export default function Packages({ mine, offered, bought, canBuy }: PackagesProps) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [giving, setGiving] = useState<string | null>(null);
    const post = (url: string) => router.post(url, {}, { preserveScroll: true });

    return (
        <PlatformLayout title="Your packages">
            <section className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Your packages</h1>
                        <p className="text-brand-muted mt-1">Packages bought for a property, and packages sellers have given you.</p>
                    </div>
                    {canBuy && (
                        <a href="/packages/buy" className={primary}>
                            Buy a package
                        </a>
                    )}
                </div>
                {bought && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-5 rounded-2xl px-5 py-4 font-medium">
                        Thanks, your payment went through. It can take a minute for the package to show here.
                    </p>
                )}
                {flash.status && statusText[flash.status] && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-5 rounded-2xl px-5 py-4 font-medium">
                        {statusText[flash.status]}
                    </p>
                )}
                <InputError message={errors.credit} className="mt-3" />

                {offered.length > 0 && (
                    <section aria-labelledby="offered-title" className="mt-8">
                        <h2 id="offered-title" className="text-xl font-bold">
                            Given to you by sellers
                        </h2>
                        <ul className="mt-3 space-y-3">
                            {offered.map((c) => (
                                <li key={c.id} className="border-brand-line rounded-2xl border bg-white p-5">
                                    <p className="font-semibold">{c.address}</p>
                                    <p className="text-brand-muted text-sm">
                                        {c.seller} has paid for the {c.package} package ({formatCents(c.price_cents)}) and would like you to list it
                                        {c.agency ? ` with ${c.agency}` : ''}. Please answer by {day(c.answer_by)}.
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-3">
                                        <button type="button" className={primary} onClick={() => post(`/packages/${c.id}/accept`)}>
                                            Accept and start the listing
                                        </button>
                                        <button type="button" className={secondary} onClick={() => post(`/packages/${c.id}/decline`)}>
                                            Decline
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="mine-title" className="mt-8">
                    <h2 id="mine-title" className="text-xl font-bold">
                        Bought by you
                    </h2>
                    {mine.length === 0 ? (
                        <EmptyState icon={Package} title="No packages yet">
                            Buy a package for the property you're selling, then list it yourself or give it to an agent.
                        </EmptyState>
                    ) : (
                        <ul className="mt-3 space-y-3">
                            {mine.map((c) => (
                                <li key={c.id} className="border-brand-line rounded-2xl border bg-white p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">{c.address}</p>
                                            <p className="text-brand-muted text-sm">
                                                {c.package} ·{' '}
                                                {c.paid_cents != null ? `${formatCentsExact(c.paid_cents)} paid` : formatCents(c.price_cents)}
                                                {c.includes_sre ? ' · includes SRE FlexSale' : ''}
                                                {c.rental ? ' · to rent out' : ''}
                                                {c.agent_bought ? ' · bought for your agency' : ''}
                                            </p>
                                            {c.status === 'available' && c.expires_at && (
                                                <p className="text-brand-muted text-sm">Use it by {day(c.expires_at)}.</p>
                                            )}
                                            {c.status === 'offered' && (
                                                <p className="text-sm">
                                                    Given to {c.offered_to}
                                                    {c.offered_agency ? ` at ${c.offered_agency}` : ''}. They have until {day(c.answer_by)} to accept.
                                                </p>
                                            )}
                                        </div>
                                        <StatusBadge tone={statusLabel[c.status][1]}>{statusLabel[c.status][0]}</StatusBadge>
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-3">
                                        {c.status === 'available' && (
                                            <>
                                                <button type="button" className={primary} onClick={() => post(`/packages/${c.id}/use`)}>
                                                    {c.agent_bought ? 'Start the listing' : 'List it myself'}
                                                </button>
                                                {!c.agent_bought && !c.rental && giving !== c.id && (
                                                    <button type="button" className={secondary} onClick={() => setGiving(c.id)}>
                                                        Give it to an agent
                                                    </button>
                                                )}
                                            </>
                                        )}
                                        {c.status === 'offered' && (
                                            <button type="button" className={secondary} onClick={() => post(`/packages/${c.id}/take-back`)}>
                                                Take it back
                                            </button>
                                        )}
                                        {c.status === 'used' && c.listing_url && (
                                            <a
                                                href={c.listing_url}
                                                className="text-brand-green inline-flex min-h-11 items-center text-sm font-semibold underline"
                                            >
                                                Open the listing
                                            </a>
                                        )}
                                    </div>
                                    {giving === c.id && <GiveToAgent credit={c} onClose={() => setGiving(null)} />}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </section>
        </PlatformLayout>
    );
}
