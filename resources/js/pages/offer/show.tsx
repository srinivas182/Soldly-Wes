import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import { OfferTermsFields, type PresentedTerms, termsFrom, TermsSummary } from '@/components/soldly/offer-terms';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

export interface BuyerOffer {
    status: string;
    label: string;
    awaiting: string;
    open: boolean;
    needs_confirming: boolean;
    address: string;
    listing_url: string | null;
    state_notice: string | null;
    current: PresentedTerms;
    versions: PresentedTerms[];
    counter?: boolean;
    standing?: string | null;
    round?: { deadline: string; confirmed: boolean; message: string | null } | null;
    backup?: boolean;
}

const who: Record<string, string> = { buyer: 'You', seller: 'The seller', agent: 'The agent', vendor: 'The seller' };

/** The buyer's private page for their offer: where it stands, its history, and changing it. */
export default function OfferShow({ token, offer, conditions }: { token: string; offer: BuyerOffer; conditions: Record<string, string> }) {
    const { flash } = usePage<SharedData>().props;
    const [editing, setEditing] = useState(false);
    const form = useForm(termsFrom(offer.current));

    const update: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/offers/${token}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    return (
        <SimplePage title="Your offer">
            <h1 className="text-2xl font-bold">Your offer</h1>
            <p className="mt-1 font-semibold">{offer.address}</p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}

            <section aria-label="Where your offer stands" className="mt-5 rounded-2xl bg-white p-5">
                <p className="text-sm">
                    Status: <b>{offer.label}</b>
                </p>
                <div className="mt-3">
                    <TermsSummary terms={offer.current} />
                </div>
                {offer.standing && (
                    <p className="bg-tone-blue-bg text-tone-blue-fg mt-4 rounded-xl p-3 text-sm" aria-live="polite">
                        {offer.standing}
                    </p>
                )}
                {offer.backup && (
                    <p className="bg-brand-cream mt-4 rounded-xl p-3 text-sm">
                        The seller has accepted another offer, subject to a signed contract. Yours stays with them as a backup unless you withdraw it.
                    </p>
                )}
                {offer.counter && (
                    <div className="bg-tone-orange-bg text-tone-orange-fg mt-4 grid gap-2 rounded-xl p-3 text-sm">
                        <p className="font-semibold">The seller has countered with the terms above.</p>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                className="bg-brand-green rounded-full px-4 py-2 font-semibold text-white"
                                onClick={() =>
                                    window.confirm("Accept the seller's terms? Nothing is binding until the contract is signed.") &&
                                    router.post(`/offers/${token}/accept`, {}, { preserveScroll: true })
                                }
                            >
                                Accept these terms
                            </button>
                            <button
                                type="button"
                                className="border-brand-line rounded-full border bg-white px-4 py-2 font-semibold"
                                onClick={() => setEditing(true)}
                            >
                                Offer different terms
                            </button>
                            <button
                                type="button"
                                className="rounded-full px-4 py-2 font-semibold underline"
                                onClick={() =>
                                    window.confirm("Decline the seller's counter-offer?") &&
                                    router.post(`/offers/${token}/decline`, {}, { preserveScroll: true })
                                }
                            >
                                Decline
                            </button>
                        </div>
                    </div>
                )}
                {offer.round && (
                    <div className="bg-tone-blue-bg text-tone-blue-fg mt-4 grid gap-2 rounded-xl p-3 text-sm">
                        <p className="font-semibold">
                            Best and final by{' '}
                            {new Date(offer.round.deadline).toLocaleString('en-AU', {
                                weekday: 'long',
                                day: 'numeric',
                                month: 'short',
                                hour: 'numeric',
                                minute: '2-digit',
                            })}
                        </p>
                        {offer.round.message && <p>{offer.round.message}</p>}
                        {offer.round.confirmed ? (
                            <p>Your offer is in as your best and final. You can still improve it until the deadline.</p>
                        ) : (
                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    className="bg-brand-ink rounded-full px-4 py-2 font-semibold text-white"
                                    onClick={() => router.post(`/offers/${token}/final`, {}, { preserveScroll: true })}
                                >
                                    My offer stands
                                </button>
                                <button
                                    type="button"
                                    className="border-brand-line rounded-full border bg-white px-4 py-2 font-semibold"
                                    onClick={() => setEditing(true)}
                                >
                                    Improve my offer
                                </button>
                            </div>
                        )}
                    </div>
                )}
                {offer.needs_confirming && offer.open && (
                    <div className="bg-tone-orange-bg text-tone-orange-fg mt-4 rounded-xl p-3 text-sm">
                        <p>This offer was written down from your call or message. Please check it is right.</p>
                        <button
                            type="button"
                            className="bg-brand-ink mt-2 rounded-full px-4 py-2 font-semibold text-white"
                            onClick={() => router.post(`/offers/${token}/confirm`, {}, { preserveScroll: true })}
                        >
                            Yes, this is my offer
                        </button>
                    </div>
                )}
                {offer.open && !editing && !offer.counter && (
                    <div className="mt-4 flex flex-wrap gap-3">
                        <button
                            type="button"
                            className="bg-brand-ink rounded-full px-5 py-2.5 font-semibold text-white"
                            onClick={() => setEditing(true)}
                        >
                            Change my offer
                        </button>
                        <button
                            type="button"
                            className="border-brand-line rounded-full border px-5 py-2.5 font-semibold"
                            onClick={() =>
                                window.confirm('Withdraw your offer?') && router.post(`/offers/${token}/withdraw`, {}, { preserveScroll: true })
                            }
                        >
                            Withdraw my offer
                        </button>
                    </div>
                )}
            </section>

            {editing && (
                <form onSubmit={update} className="mt-5 grid gap-4 rounded-2xl bg-white p-5">
                    <h2 className="text-lg font-semibold">Change your offer</h2>
                    <OfferTermsFields data={form.data} setData={form.setData} errors={form.errors} conditions={conditions} />
                    <div className="flex gap-3">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink rounded-full px-5 py-2.5 font-semibold text-white disabled:opacity-60"
                        >
                            Send the new offer
                        </button>
                        <button type="button" className="rounded-full px-5 py-2.5 font-semibold" onClick={() => setEditing(false)}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}

            <section aria-labelledby="history-title" className="mt-5 rounded-2xl bg-white p-5">
                <h2 id="history-title" className="text-lg font-semibold">
                    History
                </h2>
                <ol className="mt-2 grid gap-3">
                    {offer.versions.map((v) => (
                        <li key={v.number} className="border-brand-line border-t pt-3 text-sm first:border-t-0 first:pt-0">
                            <p className="text-brand-muted">
                                {who[v.made_by] ?? 'Someone'},{' '}
                                {new Date(v.at).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}
                            </p>
                            <p>
                                {v.price_text} · {v.conditions_text}
                            </p>
                        </li>
                    ))}
                </ol>
            </section>

            {offer.state_notice && <p className="text-brand-muted mt-5 text-sm">{offer.state_notice}</p>}
            {offer.listing_url && (
                <p className="mt-3 text-sm">
                    <a href={offer.listing_url} className="underline">
                        See the listing
                    </a>
                </p>
            )}
        </SimplePage>
    );
}
