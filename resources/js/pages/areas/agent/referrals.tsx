import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';
import { type EarningRow, earningLabel } from '@/pages/areas/agency/network-earnings';

type Kind = 'buyer' | 'seller' | 'landlord';
type ReferralRow = {
    id: number;
    kind: Kind;
    client: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
    status: string;
    referrer: string;
    receiver: string | null;
    fee_percent: number;
    respond_by: string | null;
    at: string | null;
};

type Props = {
    received: ReferralRow[];
    sent: ReferralRow[];
    earnings: EarningRow[];
    totals: { pending: number; paid: number };
    agents: { id: number; name: string }[];
    listings: { id: string; address: string }[];
    fees: Record<Kind, number>;
    join_link: string | null;
    disclosure: { members: number; median_cents: number; earning_any: number; levels: number };
    payouts: { stripe_ready: boolean; stripe_started: boolean; bank: { bsb: string; account: string; name: string } | null; gst_registered: boolean };
};

type ReferForm = {
    kind: Kind;
    client_name: string;
    client_email: string;
    client_phone: string;
    address: string;
    notes: string;
    receiver_user_id: string;
    consent: boolean;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const primary = 'bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white';
const button = 'border-brand-ink min-h-11 rounded-full border px-4 text-sm font-semibold';

function Received({ referral, listings }: { referral: ReferralRow; listings: Props['listings'] }) {
    const [note, setNote] = useState('');
    const [listing, setListing] = useState('');
    const post = (action: string, data: Record<string, string> = {}) =>
        router.post(`/agent/referrals/${referral.id}/${action}`, data, { preserveScroll: true });

    return (
        <li className="grid gap-2 py-3 text-sm">
            <p>
                <span className="font-semibold">{referral.client}</span> · {referral.kind} · from {referral.referrer} ·{' '}
                <span className="font-semibold">{referral.status}</span>
            </p>
            <p className="text-brand-muted">
                {[referral.email, referral.phone, referral.address].filter(Boolean).join(' · ')}
                {referral.notes ? ` · “${referral.notes}”` : ''}
            </p>
            {referral.status === 'offered' && (
                <div className="flex flex-wrap items-end gap-2">
                    {referral.respond_by && (
                        <p className="w-full">
                            Answer by {new Date(referral.respond_by).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' })}.
                        </p>
                    )}
                    <button type="button" className={primary} onClick={() => post('accept')}>
                        Accept
                    </button>
                    <label className="grow">
                        Why you’re passing (optional)
                        <input className={field} value={note} onChange={(e) => setNote(e.target.value)} />
                    </label>
                    <button type="button" className={button} onClick={() => post('decline', { note })}>
                        Pass
                    </button>
                </div>
            )}
            {referral.status === 'accepted' && referral.kind === 'buyer' && (
                <div className="flex flex-wrap items-end gap-2">
                    <label className="grow">
                        They bought a home in the network
                        <select className={field} value={listing} onChange={(e) => setListing(e.target.value)}>
                            <option value="">Choose the home…</option>
                            {listings.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.address}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button type="button" className={button} disabled={listing === ''} onClick={() => post('convert', { listing })}>
                        Record it
                    </button>
                </div>
            )}
        </li>
    );
}

/** A network agent's referrals, earnings and payout details (Sprint 18.3). */
export default function AgentReferrals({ received, sent, earnings, totals, agents, listings, fees, join_link, disclosure, payouts }: Props) {
    const refer = useForm<ReferForm>({
        kind: 'seller',
        client_name: '',
        client_email: '',
        client_phone: '',
        address: '',
        notes: '',
        receiver_user_id: '',
        consent: false,
    });
    const bank = useForm<{ bsb: string; account: string; name: string; gst_registered: boolean }>({
        bsb: '',
        account: '',
        name: '',
        gst_registered: payouts.gst_registered,
    });

    return (
        <BackOfficeShell area="agent" title="Referrals and earnings">
            <PageHeader
                title="Referrals and earnings"
                description={`Paid: ${formatCentsExact(totals.paid)} · Owed: ${formatCentsExact(totals.pending)}`}
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title={`Referrals to you (${received.length})`}>
                    {received.length === 0 ? (
                        <p className="text-brand-muted text-sm">None yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {received.map((r) => (
                                <Received key={r.id} referral={r} listings={listings} />
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Refer a client">
                    <form
                        className="grid gap-3 text-sm sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            refer.post('/agent/referrals', { preserveScroll: true, onSuccess: () => refer.reset() });
                        }}
                    >
                        <label className="font-medium">
                            They’re a
                            <select className={field} value={refer.data.kind} onChange={(e) => refer.setData('kind', e.target.value as Kind)}>
                                <option value="seller">Seller ({fees.seller}% referral fee)</option>
                                <option value="buyer">Buyer ({fees.buyer}% referral fee)</option>
                                <option value="landlord">Landlord ({fees.landlord}% referral fee)</option>
                            </select>
                        </label>
                        <label className="font-medium">
                            Refer to
                            <select
                                className={field}
                                value={refer.data.receiver_user_id}
                                onChange={(e) => refer.setData('receiver_user_id', e.target.value)}
                            >
                                <option value="">Let the network choose</option>
                                {agents.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={refer.errors.receiver_user_id} />
                        </label>
                        <label className="font-medium">
                            Their name
                            <input className={field} value={refer.data.client_name} onChange={(e) => refer.setData('client_name', e.target.value)} />
                            <InputError message={refer.errors.client_name} />
                        </label>
                        <label className="font-medium">
                            Their email
                            <input
                                type="email"
                                className={field}
                                value={refer.data.client_email}
                                onChange={(e) => refer.setData('client_email', e.target.value)}
                            />
                            <InputError message={refer.errors.client_email} />
                        </label>
                        <label className="font-medium">
                            Their phone
                            <input
                                type="tel"
                                className={field}
                                value={refer.data.client_phone}
                                onChange={(e) => refer.setData('client_phone', e.target.value)}
                            />
                        </label>
                        {refer.data.kind !== 'buyer' && (
                            <label className="font-medium">
                                Property address
                                <input className={field} value={refer.data.address} onChange={(e) => refer.setData('address', e.target.value)} />
                                <InputError message={refer.errors.address} />
                            </label>
                        )}
                        <label className="font-medium sm:col-span-2">
                            Anything the agent should know
                            <textarea rows={2} className={field} value={refer.data.notes} onChange={(e) => refer.setData('notes', e.target.value)} />
                        </label>
                        <label className="flex items-start gap-2 sm:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={refer.data.consent}
                                onChange={(e) => refer.setData('consent', e.target.checked)}
                            />
                            <span>They’ve agreed to be contacted, and know I may receive a referral fee.</span>
                        </label>
                        <InputError message={refer.errors.consent} />
                        <button type="submit" className={`${primary} w-fit`} disabled={refer.processing}>
                            Send referral
                        </button>
                    </form>
                    {join_link && (
                        <p className="mt-4 text-sm">
                            Know an agent who’d like to join? Share your link: <span className="font-mono break-all">{join_link}</span>
                        </p>
                    )}
                </SectionCard>

                <SectionCard title="Your earnings">
                    {disclosure.levels > 0 && (
                        <p className="bg-brand-cream mb-3 rounded-xl p-3 text-sm">
                            What members really earn from revenue share: in the last 12 months, {disclosure.earning_any} of {disclosure.members}{' '}
                            members who’d been here a year earned any; the typical member earned {formatCentsExact(disclosure.median_cents)}. Most
                            income comes from your own sales.
                        </p>
                    )}
                    {earnings.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing yet. Fees are earned when a referred client’s sale settles.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {earnings.map((e) => (
                                <li key={e.id} className="flex flex-wrap justify-between gap-2 py-2">
                                    <span>
                                        {earningLabel(e)}
                                        {e.from ? ` from ${e.from}’s sale` : ''}
                                    </span>
                                    <span>
                                        {formatCentsExact(e.amount_cents + e.gst_cents)} ·{' '}
                                        {e.status === 'paid' ? `paid ${e.paid_at?.slice(0, 10) ?? ''}` : 'owed'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="How you’re paid">
                    <p className="text-sm">
                        {payouts.stripe_ready
                            ? 'Your Stripe payout account is ready.'
                            : 'Set up a Stripe payout account to be paid straight to your bank.'}
                    </p>
                    {!payouts.stripe_ready && (
                        <button type="button" className={`${primary} mt-2`} onClick={() => router.post('/agent/referral-payouts/stripe')}>
                            {payouts.stripe_started ? 'Finish setting up payouts' : 'Set up payouts'}
                        </button>
                    )}
                    <form
                        className="mt-4 grid gap-2 text-sm sm:grid-cols-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            bank.post('/agent/referral-payouts/bank', { preserveScroll: true });
                        }}
                    >
                        <p className="sm:col-span-3">
                            If your network pays from its bank instead, add your bank account
                            {payouts.bank ? ` (now ${payouts.bank.bsb} ${payouts.bank.account}, ${payouts.bank.name})` : ''}.
                        </p>
                        <label>
                            BSB
                            <input
                                className={field}
                                inputMode="numeric"
                                value={bank.data.bsb}
                                onChange={(e) => bank.setData('bsb', e.target.value)}
                            />
                            <InputError message={bank.errors.bsb} />
                        </label>
                        <label>
                            Account number
                            <input
                                className={field}
                                inputMode="numeric"
                                value={bank.data.account}
                                onChange={(e) => bank.setData('account', e.target.value)}
                            />
                            <InputError message={bank.errors.account} />
                        </label>
                        <label>
                            Account name
                            <input className={field} value={bank.data.name} onChange={(e) => bank.setData('name', e.target.value)} />
                            <InputError message={bank.errors.name} />
                        </label>
                        <label className="flex min-h-11 items-center gap-2 sm:col-span-3">
                            <input
                                type="checkbox"
                                checked={bank.data.gst_registered}
                                onChange={(e) => bank.setData('gst_registered', e.target.checked)}
                            />{' '}
                            I’m registered for GST
                        </label>
                        <button type="submit" className={`${button} w-fit`} disabled={bank.processing}>
                            Save payout details
                        </button>
                    </form>
                </SectionCard>

                <SectionCard title={`Your referrals (${sent.length})`}>
                    <ul className="divide-brand-line divide-y text-sm">
                        {sent.map((r) => (
                            <li key={r.id} className="py-2">
                                {r.client} · {r.kind} · {r.receiver ? `with ${r.receiver}` : 'waiting for an agent'} · {r.status}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
