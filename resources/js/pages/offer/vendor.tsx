import { router, useForm, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { field, OfferTermsFields, type PresentedTerms, termsFrom, TermsSummary } from '@/components/soldly/offer-terms';
import { SaleTracker, type TrackerSale } from '@/components/soldly/sale-tracker';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface VendorOffer {
    id: number;
    buyer: string;
    label: string;
    awaiting_seller: boolean;
    terms: PresentedTerms | null;
    at: string;
}

interface VendorProps {
    sale?: TrackerSale | null;
    token: string;
    address: string;
    responds: boolean;
    sealed_until: string | null;
    summary: string | null;
    instructions: string[] | null;
    offers: VendorOffer[];
    conditions: Record<string, string>;
}

const when = (iso: string) => new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** The vendor's view of every offer on their home, from the secure link their agent sent. */
export default function VendorOffers({
    token,
    address,
    responds,
    sealed_until,
    summary,
    instructions,
    offers,
    conditions,
    sale = null,
}: VendorProps) {
    const { flash } = usePage<SharedData>().props;
    const message = useForm({ message: '' });
    const send: FormEventHandler = (e) => {
        e.preventDefault();
        message.post(`/vendor-offers/${token}/message`, { preserveScroll: true, onSuccess: () => message.reset() });
    };

    return (
        <SimplePage title={`Offers on ${address}`}>
            <h1 className="text-2xl font-bold">Offers on {address}</h1>
            <p className="text-brand-muted mt-1 text-sm">Every offer, as it arrives. Nothing is binding until a contract is signed.</p>
            {sale && <SaleTracker sale={sale} />}
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-3">
                    {flash.status}
                </p>
            )}
            {instructions && instructions.length > 0 && (
                <ul className="mt-4 grid gap-1 rounded-xl bg-white p-3 text-sm">
                    {instructions.map((i) => (
                        <li key={i}>{i}</li>
                    ))}
                </ul>
            )}
            {sealed_until && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mt-4 flex items-center gap-2 rounded-xl p-3 text-sm">
                    <Lock className="size-4" aria-hidden /> Offers are sealed until {when(sealed_until)}.
                </p>
            )}
            {summary && <p className="mt-4 rounded-xl bg-white p-4">{summary}</p>}
            {offers.length === 0 ? (
                <p className="mt-4 rounded-xl bg-white p-4">No offers yet. You will get an email as each one arrives.</p>
            ) : (
                <ul className="mt-4 grid gap-3">
                    {offers.map((o) => (
                        <VendorOfferCard key={o.id} offer={o} token={token} responds={responds} conditions={conditions} />
                    ))}
                </ul>
            )}
            <form onSubmit={send} className="mt-6 grid gap-2 rounded-2xl bg-white p-5">
                <label className="text-sm font-medium">
                    {responds ? 'A message to your agent' : 'Tell your agent what you would like to do'}
                    <textarea rows={3} className={field} value={message.data.message} onChange={(e) => message.setData('message', e.target.value)} />
                </label>
                <button
                    type="submit"
                    disabled={message.processing || message.data.message.trim() === ''}
                    className="bg-brand-ink justify-self-start rounded-full px-5 py-2.5 font-semibold text-white disabled:opacity-60"
                >
                    Send to my agent
                </button>
            </form>
        </SimplePage>
    );
}

function VendorOfferCard({
    offer,
    token,
    responds,
    conditions,
}: {
    offer: VendorOffer;
    token: string;
    responds: boolean;
    conditions: Record<string, string>;
}) {
    const [countering, setCountering] = useState(false);
    const counter = useForm({ ...termsFrom(offer.terms), action: 'counter' });
    const act = (action: string) => router.post(`/vendor-offers/${token}/offers/${offer.id}`, { action }, { preserveScroll: true });

    return (
        <li className="rounded-2xl bg-white p-4">
            <div className="flex justify-between gap-2">
                <p className="font-semibold">
                    {offer.buyer} <span className="text-brand-muted text-sm font-normal">· {when(offer.at)}</span>
                </p>
                <span className="text-sm">{offer.label}</span>
            </div>
            <div className="mt-2">{offer.terms ? <TermsSummary terms={offer.terms} /> : <p className="text-brand-muted text-sm">Sealed</p>}</div>
            {responds && offer.awaiting_seller && offer.terms && (
                <div className="mt-3 flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="bg-brand-green rounded-full px-4 py-2 text-sm font-semibold text-white"
                        onClick={() => window.confirm('Accept this offer, subject to contract?') && act('accept')}
                    >
                        Accept
                    </button>
                    <button
                        type="button"
                        className="border-brand-line rounded-full border px-4 py-2 text-sm font-semibold"
                        onClick={() => setCountering(true)}
                    >
                        Counter
                    </button>
                    <button
                        type="button"
                        className="border-brand-line rounded-full border px-4 py-2 text-sm font-semibold"
                        onClick={() => window.confirm('Decline this offer?') && act('decline')}
                    >
                        Decline
                    </button>
                </div>
            )}
            {countering && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        counter.post(`/vendor-offers/${token}/offers/${offer.id}`, { preserveScroll: true, onSuccess: () => setCountering(false) });
                    }}
                    className="mt-3 grid gap-3"
                >
                    <OfferTermsFields
                        data={counter.data}
                        setData={counter.setData}
                        errors={counter.errors}
                        conditions={conditions}
                        buyerDetails={false}
                    />
                    <button type="submit" className="bg-brand-ink justify-self-start rounded-full px-4 py-2 text-sm font-semibold text-white">
                        Send counter-offer
                    </button>
                </form>
            )}
        </li>
    );
}
