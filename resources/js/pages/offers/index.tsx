import { Link, router, useForm, usePage } from '@inertiajs/react';
import { HandCoins, Lock, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { emptyTerms, field, type OfferTermsData, OfferTermsFields, type PresentedTerms, TermsSummary } from '@/components/soldly/offer-terms';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { buttonPrimary, Pill, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export type OffersArea = 'seller' | 'agent' | 'agency';

export interface ListedOffer {
    id: number;
    buyer: string;
    status: string;
    label: string;
    source: string;
    confirmed: boolean;
    mobile_verified: boolean;
    terms: PresentedTerms | null;
    at: string;
}

export interface OffersListing {
    id: string;
    address: string;
    status: string;
    room: boolean;
    closed: string | null;
    legal?: { done: number; total: number; blocking_live: number; blocking_signing: number };
    sealed_until: string | null;
    count: number;
    open_count: number;
    settings: { accepting: boolean; pre_auction: boolean; closes_at: string | null; auction: boolean };
    offers: ListedOffer[];
}

interface OffersPageProps {
    area: OffersArea;
    listings: OffersListing[];
    prefill: { listing: string; name: string; email: string; phone: string } | null;
    conditions: Record<string, string>;
}

const when = (iso: string) => new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** Every listing's offers, offers entered from a call or email, and how each listing takes offers. */
export default function OffersPage({ area, listings, prefill, conditions }: OffersPageProps) {
    const { flash } = usePage<SharedData>().props;
    const [adding, setAdding] = useState(prefill !== null);

    return (
        <BackOfficeShell area={area} title="Offers">
            <PageHeader
                title="Offers"
                description="Every written offer, with its terms and history. Nothing is binding until a contract is signed."
                actions={
                    listings.length > 0 &&
                    !adding && (
                        <button type="button" onClick={() => setAdding(true)} className={buttonPrimary}>
                            <Plus className="size-4" aria-hidden /> Record an offer made by phone or email
                        </button>
                    )
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {listings.length > 0 && area !== 'seller' && (
                <StatStrip
                    stats={[
                        { label: 'Listings with offers open', value: listings.filter((l) => l.settings.accepting).length },
                        { label: 'Offers so far', value: listings.reduce((n, l) => n + l.count, 0) },
                        {
                            label: 'To answer or waiting',
                            value: listings.reduce((n, l) => n + l.open_count, 0),
                            tone: listings.some((l) => l.open_count > 0) ? 'alert' : 'normal',
                        },
                        { label: 'Sealed until a date', value: listings.filter((l) => l.sealed_until).length },
                    ]}
                />
            )}
            {listings.length > 0 && adding && (
                <div className="mb-5">
                    <EnterOffer area={area} listings={listings} prefill={prefill} conditions={conditions} onDone={() => setAdding(false)} />
                </div>
            )}
            {listings.length === 0 ? (
                <EmptyState icon={HandCoins} title="No listings taking offers">
                    Offers on your live listings will show here.
                </EmptyState>
            ) : (
                <div className="grid gap-5">
                    {listings.map((l) => (
                        <ListingOffers key={l.id} area={area} listing={l} />
                    ))}
                </div>
            )}
        </BackOfficeShell>
    );
}

function ListingOffers({ area, listing }: { area: OffersArea; listing: OffersListing }) {
    const save = (patch: Partial<OffersListing['settings']>) =>
        router.put(
            `/${area}/listings/${listing.id}/offer-settings`,
            {
                accepting: listing.settings.accepting,
                pre_auction: listing.settings.pre_auction,
                closes_at: listing.settings.closes_at ?? '',
                ...patch,
            },
            { preserveScroll: true },
        );

    return (
        <SectionCard title={`${listing.address} · ${listing.count === 1 ? '1 offer' : `${listing.count} offers`}`}>
            {listing.legal && (
                <p className="mb-3 text-sm">
                    <a href={`/${area}/listings/${listing.id}/legal`} className="text-brand-green-dark font-medium underline">
                        Legal and documents: {listing.legal.done} of {listing.legal.total} done
                    </a>
                    {listing.legal.blocking_live > 0 && (
                        <span className="text-tone-red-fg"> · {listing.legal.blocking_live} required before advertising</span>
                    )}
                    {listing.legal.blocking_live === 0 && listing.legal.blocking_signing > 0 && (
                        <span className="text-tone-orange-fg"> · {listing.legal.blocking_signing} needed before a buyer signs</span>
                    )}
                </p>
            )}
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <Pill tone={listing.settings.accepting ? 'green' : 'grey'}>
                    {listing.settings.accepting ? 'Taking online offers' : 'Not taking online offers'}
                </Pill>
                {listing.settings.closes_at && <Pill tone="amber">Closes {when(listing.settings.closes_at)}</Pill>}
                <span className="flex-1" />
                {listing.room && (
                    <Link href={`/${area}/offers/${listing.id}`} className={buttonPrimary}>
                        Open the offers room{listing.open_count > 0 ? ` (${listing.open_count} to answer or waiting)` : ''}
                    </Link>
                )}
            </div>
            {listing.closed && <p className="text-brand-muted mb-3 text-sm">{listing.closed}</p>}
            {listing.sealed_until && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-3 flex items-center gap-2 rounded-xl p-3 text-sm">
                    <Lock className="size-4" aria-hidden /> Offers are sealed until {when(listing.sealed_until)}. You will see their terms then.
                </p>
            )}
            {!listing.room ? (
                <div className="bg-brand-cream rounded-xl p-4 text-sm">
                    <p>
                        {listing.count === 0 ? 'No offers yet.' : `${listing.count} ${listing.count === 1 ? 'offer' : 'offers'} so far.`} Offers
                        arrive in your inbox as messages with their full terms.
                    </p>
                    <p className="mt-1">
                        {area === 'seller'
                            ? 'Upgrade to Plus to compare offers side by side, counter, ask for best and final, and see verified buyers.'
                            : 'The Pro plan adds the offers room: compare, counter, best and final, vendor access and verified buyers.'}
                    </p>
                </div>
            ) : listing.offers.length === 0 ? (
                <p className="text-brand-muted text-sm">No offers yet.</p>
            ) : (
                <ul className="divide-brand-line divide-y">
                    {listing.offers.map((o) => (
                        <li key={o.id} className="py-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-semibold">
                                    {o.buyer} <span className="text-brand-muted text-sm font-normal">· {when(o.at)}</span>
                                </p>
                                <span className="text-sm">{o.label}</span>
                            </div>
                            <p className="text-brand-muted text-xs">
                                {[
                                    o.mobile_verified ? 'Mobile verified' : null,
                                    o.source === 'entered'
                                        ? o.confirmed
                                            ? 'Entered, confirmed by the buyer'
                                            : 'Entered, waiting for the buyer to confirm'
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            {o.terms && (
                                <div className="mt-2">
                                    <TermsSummary terms={o.terms} />
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {/* Sprint 57.2: how the listing takes offers, folded away under the offers. */}
            <details className="border-brand-line mt-4 border-t pt-3 text-sm">
                <summary className="text-brand-green cursor-pointer font-semibold">How this listing takes offers</summary>
                <div className="mt-3 flex flex-wrap gap-4 text-sm">
                    <label className="flex items-center gap-2">
                        <input type="checkbox" checked={listing.settings.accepting} onChange={(e) => save({ accepting: e.target.checked })} />
                        Take online offers
                    </label>
                    {listing.settings.auction && (
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={listing.settings.pre_auction} onChange={(e) => save({ pre_auction: e.target.checked })} />
                            Take offers before the auction
                        </label>
                    )}
                    <label className="flex items-center gap-2">
                        Closing date (tender or EOI)
                        <input
                            type="datetime-local"
                            className="border-brand-line rounded-lg border px-2 py-1"
                            defaultValue={listing.settings.closes_at ? listing.settings.closes_at.slice(0, 16) : ''}
                            onBlur={(e) => save({ closes_at: e.target.value })}
                        />
                    </label>
                </div>
            </details>
        </SectionCard>
    );
}

type EnterForm = OfferTermsData & { listing: string; name: string; email: string; phone: string };

function EnterOffer({
    area,
    listings,
    prefill,
    conditions,
    onDone,
}: {
    area: OffersArea;
    listings: OffersListing[];
    prefill: OffersPageProps['prefill'];
    conditions: Record<string, string>;
    onDone: () => void;
}) {
    const form = useForm<EnterForm>({
        ...emptyTerms,
        listing: prefill?.listing ?? listings[0]?.id ?? '',
        name: prefill?.name ?? '',
        email: prefill?.email ?? '',
        phone: prefill?.phone ?? '',
        buyer_names: [prefill?.name ?? ''],
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/${area}/offers`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="border-brand-line grid gap-4 rounded-2xl border bg-white p-5" aria-label="Record an offer">
            <h2 className="text-base font-semibold">Record an offer made by phone or email</h2>
            <p className="text-brand-muted text-sm">We send the buyer a link to check and confirm it, so the record is theirs too.</p>
            <label className="block text-sm font-medium">
                Listing
                <select className={field} value={form.data.listing} onChange={(e) => form.setData('listing', e.target.value)}>
                    {listings.map((l) => (
                        <option key={l.id} value={l.id}>
                            {l.address}
                        </option>
                    ))}
                </select>
            </label>
            <div className="grid gap-3 sm:grid-cols-3">
                <label className="block text-sm font-medium">
                    Buyer's name
                    <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={form.errors.name} />
                </label>
                <label className="block text-sm font-medium">
                    Email
                    <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    <InputError message={form.errors.email} />
                </label>
                <label className="block text-sm font-medium">
                    Mobile
                    <input type="tel" className={field} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                    <InputError message={form.errors.phone} />
                </label>
            </div>
            <OfferTermsFields data={form.data} setData={form.setData} errors={form.errors} conditions={conditions} />
            <div className="flex gap-3">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink rounded-full px-5 py-2.5 font-semibold text-white disabled:opacity-60"
                >
                    Record the offer
                </button>
                <button type="button" onClick={onDone} className="rounded-full px-5 py-2.5 font-semibold">
                    Cancel
                </button>
            </div>
        </form>
    );
}
