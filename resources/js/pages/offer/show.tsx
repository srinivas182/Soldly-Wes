import { router, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft, ShieldCheck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';

import { field, OfferTermsFields, type PresentedTerms, termsFrom, TermsSummary } from '@/components/soldly/offer-terms';
import { SaleTracker, type TrackerSale } from '@/components/soldly/sale-tracker';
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
    held?: boolean;
}

export interface BuyerIdentityOptions {
    verified: { name: string; label: string } | null;
    banks: { id: string; name: string; logo: string | null }[];
    document: boolean;
}

export interface BuyerFinance {
    id: number;
    kind: string;
    status: string;
    badge: string | null;
    name_matches: boolean | null;
    file: boolean;
}

const who: Record<string, string> = { buyer: 'You', seller: 'The seller', agent: 'The agent', vendor: 'The seller' };

/** The buyer's private page for their offer: where it stands, its history, and changing it. */
interface OfferShowProps {
    token: string;
    offer: BuyerOffer;
    conditions: Record<string, string>;
    identity?: BuyerIdentityOptions;
    id_required?: 'offer' | 'accept' | null;
    finance?: BuyerFinance[];
    documents_url?: string | null;
    sale?: TrackerSale | null;
}

export default function OfferShow({
    token,
    offer,
    conditions,
    identity,
    id_required = null,
    finance = [],
    documents_url = null,
    sale = null,
}: OfferShowProps) {
    const { flash, auth } = usePage<SharedData>().props;
    const [editing, setEditing] = useState(false);
    const form = useForm(termsFrom(offer.current));

    const update: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/offers/${token}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    return (
        <SimplePage title="Your offer">
            {auth?.user && (
                // Parul, 31 Dec set 3 (Sprint 71.9): a way back to the list for a signed-in buyer.
                <a href="/buyer/offers" className="text-brand-green mb-3 inline-flex min-h-11 items-center gap-1 text-sm font-semibold underline">
                    <ChevronLeft className="size-4" aria-hidden="true" /> Back to My offers
                </a>
            )}
            <h1 className="text-2xl font-bold">Your offer</h1>
            <p className="mt-1 font-semibold">{offer.address}</p>
            {sale && <SaleTracker sale={sale} />}
            {documents_url && (
                <p className="mt-3">
                    <a href={documents_url} className="text-brand-green-dark font-semibold underline">
                        Contract and disclosure documents
                    </a>
                </p>
            )}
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

            {identity && <IdentitySection token={token} identity={identity} required={id_required} held={offer.held ?? false} />}
            {offer.open && <FinanceSection token={token} finance={finance} />}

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

function IdentitySection({
    token,
    identity,
    required,
    held,
}: {
    token: string;
    identity: BuyerIdentityOptions;
    required: 'offer' | 'accept' | null;
    held: boolean;
}) {
    const form = useForm({ bank: identity.banks[0]?.id ?? '' });
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <section aria-labelledby="id-title" className="mt-5 grid gap-3 rounded-2xl bg-white p-5 text-sm">
            <h2 id="id-title" className="flex items-center gap-2 text-lg font-semibold">
                <ShieldCheck className="size-5" aria-hidden /> Your ID
            </h2>
            {identity.verified ? (
                <p className="bg-tone-green-bg text-tone-green-fg rounded-xl p-3">
                    {identity.verified.label}: {identity.verified.name}. The seller sees that your ID is verified, never your details.
                </p>
            ) : (
                <>
                    {held && (
                        <p className="bg-tone-orange-bg text-tone-orange-fg rounded-xl p-3">
                            Your offer goes to the seller as soon as your ID is verified.
                        </p>
                    )}
                    {!held && required === 'accept' && <p>The seller asks for verified ID before accepting an offer.</p>}
                    {!held && required === null && <p>Verified buyers stand out to sellers. It takes about a minute with your bank.</p>}
                    {identity.banks.length > 0 && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(`/offers/${token}/verify/bank`);
                            }}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <label className="font-medium">
                                Your bank
                                <select className={field} value={form.data.bank} onChange={(e) => form.setData('bank', e.target.value)}>
                                    {identity.banks.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink rounded-full px-4 py-2.5 font-semibold text-white"
                            >
                                Verify with my bank
                            </button>
                        </form>
                    )}
                    {identity.document && (
                        <button
                            type="button"
                            className="justify-self-start underline"
                            onClick={() => router.post(`/offers/${token}/verify/document`)}
                        >
                            {identity.banks.length > 0
                                ? 'My bank is not listed: use my driver licence or passport'
                                : 'Verify with my driver licence or passport'}
                        </button>
                    )}
                    {identity.banks.length === 0 && !identity.document && <p className="text-brand-muted">ID verification is not available yet.</p>}
                    {(errors.bank || errors.document || errors.verification) && (
                        <p role="alert" className="text-tone-red-fg">
                            {errors.bank ?? errors.document ?? errors.verification}
                        </p>
                    )}
                    <p className="text-brand-muted text-xs">
                        SoldSolo keeps only the result and the name your bank confirms, never your ID numbers or photos.
                    </p>
                </>
            )}
        </section>
    );
}

function FinanceSection({ token, finance }: { token: string; finance: BuyerFinance[] }) {
    const form = useForm<{ file: File | null; kind: string; share_amount: boolean }>({ file: null, kind: 'preapproval', share_amount: false });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/offers/${token}/finance`, { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() });
    };

    return (
        <section aria-labelledby="finance-title" className="mt-5 grid gap-3 rounded-2xl bg-white p-5 text-sm">
            <h2 id="finance-title" className="text-lg font-semibold">
                Show you can buy (optional)
            </h2>
            <p>
                Add your lender's pre-approval letter or proof of funds. The seller sees a badge saying what was checked, never the document. It is
                deleted after 90 days.
            </p>
            {finance.length > 0 && (
                <ul className="grid gap-2">
                    {finance.map((f) => (
                        <li key={f.id} className="border-brand-line flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3">
                            <span>
                                {f.status === 'reading' && 'Reading your document…'}
                                {f.status === 'unreadable' && 'We could not read this document. Try a clearer copy or a PDF.'}
                                {f.status === 'read' &&
                                    f.name_matches === false &&
                                    'The name on the document does not match yours, so no badge is shown.'}
                                {f.status === 'read' && f.name_matches !== false && (f.badge ?? 'This document has expired.')}
                            </span>
                            <button
                                type="button"
                                className="underline"
                                onClick={() => router.delete(`/offers/${token}/finance/${f.id}`, { preserveScroll: true })}
                            >
                                Delete
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} className="grid gap-2">
                <fieldset className="flex flex-wrap gap-4">
                    <legend className="sr-only">What it is</legend>
                    <label className="flex items-center gap-2">
                        <input type="radio" checked={form.data.kind === 'preapproval'} onChange={() => form.setData('kind', 'preapproval')} />{' '}
                        Pre-approval letter
                    </label>
                    <label className="flex items-center gap-2">
                        <input type="radio" checked={form.data.kind === 'funds'} onChange={() => form.setData('kind', 'funds')} /> Proof of funds
                    </label>
                </fieldset>
                <label className="font-medium">
                    Document (PDF or photo)
                    <input
                        type="file"
                        accept="application/pdf,image/jpeg,image/png"
                        className="mt-1 block"
                        onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                    />
                    <InputError message={form.errors.file} />
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.share_amount} onChange={(e) => form.setData('share_amount', e.target.checked)} />
                    Show the seller the amount (otherwise they only see whether it covers your offer)
                </label>
                <button
                    type="submit"
                    disabled={form.processing || form.data.file === null}
                    className="bg-brand-ink justify-self-start rounded-full px-4 py-2.5 font-semibold text-white disabled:opacity-60"
                >
                    Add document
                </button>
            </form>
        </section>
    );
}
