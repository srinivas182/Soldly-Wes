import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, CalendarClock, Download, Lock, ShieldAlert, UserCheck } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { field, OfferTermsFields, type PresentedTerms, termsFrom, TermsSummary } from '@/components/soldly/offer-terms';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

import { OfferSummary } from '@/components/soldly/copilot';
import { type OffersArea } from './index';

export interface RoomOffer {
    id: number;
    buyer: string;
    status: string;
    label: string;
    awaiting: string;
    open: boolean;
    deferred: boolean;
    source: string;
    confirmed: boolean;
    mobile_verified: boolean;
    visits: number;
    final_confirmed: boolean;
    in_round: boolean;
    conditions_count: number;
    terms: PresentedTerms | null;
    history: { at: string; text: string }[];
    at: string;
    identity?: { verified: boolean; method: string | null; record?: string | null } | null;
    finance?: { kind: string; text: string } | null;
    net_cents?: number | null;
    risk?: { level: 'low' | 'medium' | 'high' | null; reasons: string[] };
}

export interface RoomProps {
    area: OffersArea;
    listing: {
        id: string;
        address: string;
        state: string;
        status: string;
        price_display: string | null;
        price_min: number | null;
        price_max: number | null;
        agency: boolean;
        auction: boolean;
    };
    sealed_until: string | null;
    summary: string | null;
    offers: RoomOffer[];
    round: { deadline: string; sealed: boolean; running: boolean } | null;
    settings: {
        transparency: string;
        notify_earlier: boolean;
        notify_required: boolean;
        require_id?: string;
        agency_default?: string | null;
        vendor: { name: string | null; email: string | null; mode: string; instructions: Record<string, unknown> | null } | null;
        price_update: { price: number; due_at: string; required: boolean } | null;
    };
    transparency_options: Record<string, string>;
    conditions: Record<string, string>;
}

const when = (iso: string) =>
    new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
type Sort = 'price' | 'conditions' | 'newest';

/** "Open for 5 more hours", "Open for 2 more days" or "Expired". */
export function timeLeft(iso: string, now: number = Date.now()): string {
    const minutes = Math.floor((new Date(iso).getTime() - now) / 60000);
    if (minutes <= 0) return 'Expired';
    if (minutes < 60) return `Open for ${minutes} more minute${minutes === 1 ? '' : 's'}`;
    if (minutes < 48 * 60) return `Open for ${Math.floor(minutes / 60)} more hour${Math.floor(minutes / 60) === 1 ? '' : 's'}`;
    return `Open for ${Math.floor(minutes / 1440)} more days`;
}

/** One listing's offers side by side, with every answer one tap away. */
export default function OfferRoom(props: RoomProps) {
    const { area, listing, sealed_until, summary, offers, round, settings } = props;
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [sort, setSort] = useState<Sort>('price');
    const base = `/${area}`;

    const sorted = useMemo(() => {
        const list = [...offers];
        if (sort === 'price') list.sort((a, b) => (b.terms?.price ?? 0) - (a.terms?.price ?? 0));
        if (sort === 'conditions') list.sort((a, b) => a.conditions_count - b.conditions_count || (b.terms?.price ?? 0) - (a.terms?.price ?? 0));
        if (sort === 'newest') list.sort((a, b) => b.at.localeCompare(a.at));
        return list.sort((a, b) => Number(b.open) - Number(a.open));
    }, [offers, sort]);

    return (
        <BackOfficeShell area={area} title={`Offers: ${listing.address}`}>
            <p className="mb-2 text-sm">
                <Link href={`${base}/offers`} className="underline">
                    All offers
                </Link>
            </p>
            <PageHeader title={listing.address} description={`${listing.status}${listing.price_display ? ` · ${listing.price_display}` : ''}`} />
            <div className="mb-4 flex flex-wrap gap-2">
                <Link
                    href={`${base}/listings/${listing.id}/legal`}
                    className="border-brand-line inline-flex min-h-10 items-center gap-1 rounded-full border bg-white px-4 text-sm font-semibold"
                >
                    Legal and documents
                </Link>
                <a
                    href={`${base}/offers/${listing.id}/register.pdf`}
                    className="border-brand-line inline-flex min-h-10 items-center gap-1 rounded-full border bg-white px-4 text-sm font-semibold"
                >
                    <Download className="size-4" aria-hidden /> Offers register (PDF)
                </a>
            </div>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {errors.offer && (
                <p role="alert" className="bg-tone-red-bg text-tone-red-fg mb-4 rounded-xl p-3 text-sm">
                    {errors.offer}
                </p>
            )}
            {settings.price_update && <PriceUpdate area={area} listing={listing} update={settings.price_update} />}
            {sealed_until && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-4 flex items-center gap-2 rounded-xl p-3 text-sm">
                    <Lock className="size-4" aria-hidden /> Offers are sealed until {when(sealed_until)}. You will see their terms then.
                </p>
            )}
            {summary && (
                <p className="border-brand-line mb-4 rounded-xl border bg-white p-4" aria-label="Summary">
                    {summary}
                </p>
            )}

            {offers.length === 0 ? (
                <EmptyState icon={UserCheck} title="No offers yet">
                    Offers from the listing page, and offers you record from calls and emails, will show here side by side.
                </EmptyState>
            ) : (
                <>
                    <div className="mb-3 flex items-center gap-2 text-sm">
                        <label htmlFor="offer-sort">Sort by</label>
                        <select
                            id="offer-sort"
                            className="border-brand-line rounded-lg border bg-white px-2 py-1"
                            value={sort}
                            onChange={(e) => setSort(e.target.value as Sort)}
                        >
                            <option value="price">Highest price</option>
                            <option value="conditions">Fewest conditions</option>
                            <option value="newest">Newest</option>
                        </select>
                    </div>
                    <ul className="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Offers">
                        {sorted.map((o) => (
                            <OfferCard key={o.id} offer={o} base={base} conditions={props.conditions} sealed={sealed_until !== null} />
                        ))}
                    </ul>
                </>
            )}

            {(area === 'agent' || area === 'agency') && offers.length > 0 && (
                <div className="mb-5">
                    <OfferSummary area={area} listingId={listing.id} />
                </div>
            )}

            <div className="grid gap-5 xl:grid-cols-2">
                <BestAndFinal area={area} listing={listing.id} round={round} openCount={offers.filter((o) => o.open).length} />
                <RoomSettings area={area} listing={listing.id} settings={settings} options={props.transparency_options} />
                {listing.agency && area !== 'seller' && (
                    <VendorAccess area={area} listing={listing.id} vendor={settings.vendor} auction={listing.auction} />
                )}
            </div>
        </BackOfficeShell>
    );
}

function OfferCard({ offer, base, conditions, sealed }: { offer: RoomOffer; base: string; conditions: Record<string, string>; sealed: boolean }) {
    const [mode, setMode] = useState<'none' | 'counter' | 'decline' | 'fell'>('none');
    const counter = useForm(termsFrom(offer.terms));
    const decline = useForm({ action: 'decline', reason: '' });
    const fell = useForm<{ reason: string; tell_others: boolean }>({ reason: '', tell_others: true });
    const act = (action: string) => router.post(`${base}/offer-responses/${offer.id}`, { action }, { preserveScroll: true });
    const awaitingSeller = offer.status === 'submitted' && offer.awaiting === 'seller';

    const sendCounter: FormEventHandler = (e) => {
        e.preventDefault();
        counter.post(`${base}/offer-counters/${offer.id}`, { preserveScroll: true, onSuccess: () => setMode('none') });
    };
    const sendDecline: FormEventHandler = (e) => {
        e.preventDefault();
        decline.post(`${base}/offer-responses/${offer.id}`, { preserveScroll: true, onSuccess: () => setMode('none') });
    };
    const sendFell: FormEventHandler = (e) => {
        e.preventDefault();
        fell.post(`${base}/offer-fell-through/${offer.id}`, { preserveScroll: true, onSuccess: () => setMode('none') });
    };

    return (
        <li
            className={`border-brand-line rounded-2xl border bg-white p-4 ${offer.open ? '' : 'opacity-75'} ${offer.deferred ? 'border-dashed' : ''}`}
        >
            <div className="flex items-start justify-between gap-2">
                <div>
                    <p className="font-semibold">{offer.buyer}</p>
                    <p className="text-brand-muted text-xs">{when(offer.at)}</p>
                </div>
                <span className="text-sm">{offer.deferred ? `${offer.label} (put aside)` : offer.label}</span>
            </div>
            <ul className="mt-2 flex flex-wrap gap-1.5 text-xs" aria-label="What has been checked">
                {offer.identity?.verified && <Tick>ID verified</Tick>}
                {offer.finance && <Tick>{offer.finance.text}</Tick>}
                {offer.mobile_verified && <Tick>Mobile verified</Tick>}
                {offer.source === 'entered' && (
                    <Tick muted={!offer.confirmed}>{offer.confirmed ? 'Confirmed by the buyer' : 'Not yet confirmed by the buyer'}</Tick>
                )}
                {offer.visits > 0 && <Tick>{offer.visits === 1 ? 'Inspected once' : `Inspected ${offer.visits} times`}</Tick>}
                {offer.in_round && offer.open && (
                    <Tick muted={!offer.final_confirmed}>{offer.final_confirmed ? 'Best and final in' : 'Best and final: not yet'}</Tick>
                )}
            </ul>
            {offer.risk?.level && (
                <div className="mt-2 rounded-xl bg-amber-50 p-2 text-sm" role="note">
                    <p className="font-semibold">Things to check about this buyer</p>
                    <ul className="list-disc pl-5">
                        {offer.risk.reasons.map((r) => (
                            <li key={r}>{r}</li>
                        ))}
                    </ul>
                </div>
            )}
            {offer.open && offer.terms?.open_until && (
                <p className="text-tone-orange-fg mt-2 text-sm font-medium">{timeLeft(offer.terms.open_until)}</p>
            )}
            <div className="mt-3">{offer.terms ? <TermsSummary terms={offer.terms} /> : <p className="text-brand-muted text-sm">Sealed</p>}</div>
            {offer.net_cents !== undefined && offer.net_cents !== null && (
                <p className="mt-2 text-sm">
                    {base.startsWith('/seller') ? 'You’d receive about' : 'The vendor would receive about'}{' '}
                    <b>${Math.round(offer.net_cents / 100).toLocaleString('en-AU')}</b>{' '}
                    <span className="text-brand-muted">(estimate from the selling costs in Legal and documents)</span>
                </p>
            )}
            {offer.identity?.record && <p className="bg-brand-cream mt-3 rounded-xl p-3 text-xs">{offer.identity.record}</p>}

            {!sealed && (
                <div className="mt-3 flex flex-wrap gap-2">
                    {awaitingSeller && (
                        <>
                            <button
                                type="button"
                                className="bg-brand-green rounded-full px-4 py-2 text-sm font-semibold text-white"
                                onClick={() => window.confirm(`Accept the offer from ${offer.buyer}, subject to contract?`) && act('accept')}
                            >
                                Accept
                            </button>
                            <button
                                type="button"
                                className="border-brand-line rounded-full border px-4 py-2 text-sm font-semibold"
                                onClick={() => setMode('counter')}
                            >
                                Counter
                            </button>
                            <button
                                type="button"
                                className="border-brand-line rounded-full border px-4 py-2 text-sm font-semibold"
                                onClick={() => setMode('decline')}
                            >
                                Decline
                            </button>
                        </>
                    )}
                    {offer.open && (
                        <button
                            type="button"
                            className="text-brand-muted rounded-full px-3 py-2 text-sm underline"
                            onClick={() => act(offer.deferred ? 'undefer' : 'defer')}
                        >
                            {offer.deferred ? 'Bring back' : 'Put aside'}
                        </button>
                    )}
                    {offer.status === 'accepted' && (
                        <button type="button" className="text-brand-muted rounded-full px-3 py-2 text-sm underline" onClick={() => setMode('fell')}>
                            The sale fell through
                        </button>
                    )}
                </div>
            )}

            {mode === 'counter' && (
                <form onSubmit={sendCounter} className="mt-4 grid gap-3" aria-label={`Counter the offer from ${offer.buyer}`}>
                    <OfferTermsFields
                        data={counter.data}
                        setData={counter.setData}
                        errors={counter.errors}
                        conditions={conditions}
                        buyerDetails={false}
                    />
                    <div className="flex gap-2">
                        <button
                            type="submit"
                            disabled={counter.processing}
                            className="bg-brand-ink rounded-full px-4 py-2 text-sm font-semibold text-white"
                        >
                            Send counter-offer
                        </button>
                        <button type="button" className="rounded-full px-4 py-2 text-sm" onClick={() => setMode('none')}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
            {mode === 'decline' && (
                <form onSubmit={sendDecline} className="mt-4 grid gap-2">
                    <label className="text-sm font-medium">
                        A short note to the buyer (optional)
                        <textarea
                            rows={2}
                            className={field}
                            value={decline.data.reason}
                            onChange={(e) => decline.setData('reason', e.target.value)}
                        />
                    </label>
                    <div className="flex gap-2">
                        <button type="submit" className="bg-brand-ink rounded-full px-4 py-2 text-sm font-semibold text-white">
                            Decline the offer
                        </button>
                        <button type="button" className="rounded-full px-4 py-2 text-sm" onClick={() => setMode('none')}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
            {mode === 'fell' && (
                <form onSubmit={sendFell} className="mt-4 grid gap-2">
                    <label className="text-sm font-medium">
                        What happened?
                        <input
                            className={field}
                            value={fell.data.reason}
                            onChange={(e) => fell.setData('reason', e.target.value)}
                            placeholder="e.g. Finance not approved"
                        />
                        <InputError message={fell.errors.reason} />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={fell.data.tell_others} onChange={(e) => fell.setData('tell_others', e.target.checked)} />
                        Tell the other buyers it is back on the market
                    </label>
                    <button type="submit" className="bg-brand-ink justify-self-start rounded-full px-4 py-2 text-sm font-semibold text-white">
                        Record and put it back on the market
                    </button>
                </form>
            )}

            {offer.history.length > 1 && (
                <details className="mt-3 text-sm">
                    <summary className="cursor-pointer">History</summary>
                    <ol className="mt-2 grid gap-1">
                        {offer.history.map((h, i) => (
                            <li key={i}>
                                <span className="text-brand-muted">{when(h.at)}</span> {h.text}
                            </li>
                        ))}
                    </ol>
                </details>
            )}
        </li>
    );
}

function Tick({ children, muted = false }: { children: React.ReactNode; muted?: boolean }) {
    return (
        <li
            className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 ${muted ? 'bg-tone-gray-bg text-tone-gray-fg' : 'bg-tone-green-bg text-tone-green-fg'}`}
        >
            <BadgeCheck className="size-3.5" aria-hidden /> {children}
        </li>
    );
}

function BestAndFinal({ area, listing, round, openCount }: { area: string; listing: string; round: RoomProps['round']; openCount: number }) {
    const form = useForm<{ deadline: string; sealed: boolean; message: string }>({ deadline: '', sealed: true, message: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/${area}/offers/${listing}/round`, { preserveScroll: true });
    };

    return (
        <SectionCard title="Best and final">
            {round?.running && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-3 flex items-center gap-2 rounded-xl p-3 text-sm">
                    <CalendarClock className="size-4" aria-hidden /> Best and final closes {when(round.deadline)}
                    {round.sealed ? '. Offers stay sealed until then.' : '.'}
                </p>
            )}
            <form onSubmit={submit} className="grid gap-3 text-sm">
                <p>Ask every buyer with an open offer ({openCount}) to confirm or improve it by a deadline.</p>
                <label className="font-medium">
                    Deadline
                    <input
                        type="datetime-local"
                        className={field}
                        value={form.data.deadline}
                        onChange={(e) => form.setData('deadline', e.target.value)}
                    />
                    <InputError message={form.errors.deadline} />
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.sealed} onChange={(e) => form.setData('sealed', e.target.checked)} />
                    Keep offers sealed from me until the deadline
                </label>
                <label className="font-medium">
                    Message to buyers (optional)
                    <textarea rows={2} className={field} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} />
                </label>
                <button
                    type="submit"
                    disabled={form.processing || openCount === 0}
                    className="bg-brand-ink justify-self-start rounded-full px-4 py-2 font-semibold text-white disabled:opacity-60"
                >
                    Ask for best and final
                </button>
            </form>
        </SectionCard>
    );
}

function RoomSettings({
    area,
    listing,
    settings,
    options,
}: {
    area: string;
    listing: string;
    settings: RoomProps['settings'];
    options: Record<string, string>;
}) {
    const save = (patch: Record<string, unknown>) =>
        router.put(
            `/${area}/offers/${listing}/room-settings`,
            { transparency: settings.transparency, notify_earlier: settings.notify_earlier, ...patch },
            { preserveScroll: true },
        );

    return (
        <SectionCard title="What buyers see">
            <fieldset className="grid gap-2 text-sm">
                <legend className="sr-only">What buyers see of other offers</legend>
                {Object.entries(options).map(([key, text]) => (
                    <label key={key} className="flex items-start gap-2">
                        <input
                            type="radio"
                            name="transparency"
                            className="mt-1"
                            checked={settings.transparency === key}
                            onChange={() => save({ transparency: key })}
                        />
                        {text}
                    </label>
                ))}
                <p className="text-brand-muted">Only offers from buyers who confirmed their mobile count. Buyers are told when you change this.</p>
            </fieldset>
            <label className="mt-3 flex items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    className="mt-1"
                    checked={settings.notify_required || settings.notify_earlier}
                    disabled={settings.notify_required}
                    onChange={(e) => save({ notify_earlier: e.target.checked })}
                />
                <span>
                    Tell earlier buyers when a new offer arrives (never the amount)
                    {settings.notify_required && <span className="text-brand-muted block">Required for agency listings in NSW.</span>}
                </span>
            </label>
        </SectionCard>
    );
}

function VendorAccess({
    area,
    listing,
    vendor,
    auction,
}: {
    area: string;
    listing: string;
    vendor: RoomProps['settings']['vendor'];
    auction: boolean;
}) {
    const instructions = (vendor?.instructions ?? {}) as { not_pre_auction?: boolean; below_cents?: number; how?: string };
    const form = useForm<{ name: string; email: string; phone: string; mode: string; not_pre_auction: boolean; below: string; how: string }>({
        name: vendor?.name ?? '',
        email: vendor?.email ?? '',
        phone: '',
        mode: vendor?.mode ?? 'agent_responds',
        not_pre_auction: instructions.not_pre_auction ?? false,
        below: instructions.below_cents ? String(instructions.below_cents / 100) : '',
        how: instructions.how ?? '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`/${area}/offers/${listing}/vendor`, { preserveScroll: true });
    };

    return (
        <SectionCard title="Vendor access">
            <form onSubmit={submit} className="grid gap-3 text-sm">
                <p>
                    Every offer is passed to the vendor with a secure link unless they have told you otherwise in writing. (In Victoria, the law
                    requires this.)
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="font-medium">
                        Vendor's name
                        <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </label>
                    <label className="font-medium">
                        Vendor's email
                        <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        <InputError message={form.errors.email} />
                    </label>
                </div>
                <fieldset className="grid gap-1">
                    <legend className="font-medium">Who answers offers</legend>
                    <label className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="mode"
                            checked={form.data.mode === 'agent_responds'}
                            onChange={() => form.setData('mode', 'agent_responds')}
                        />
                        The vendor sees offers; the agent answers
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="mode"
                            checked={form.data.mode === 'vendor_responds'}
                            onChange={() => form.setData('mode', 'vendor_responds')}
                        />
                        The vendor answers offers themselves
                    </label>
                </fieldset>
                <fieldset className="grid gap-2">
                    <legend className="flex items-center gap-1 font-medium">
                        <ShieldAlert className="size-4" aria-hidden /> Vendor's written instructions (optional)
                    </legend>
                    {auction && (
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.not_pre_auction}
                                onChange={(e) => form.setData('not_pre_auction', e.target.checked)}
                            />
                            Don't pass on offers before the auction (buyers are told)
                        </label>
                    )}
                    <label className="font-medium">
                        Don't pass on offers below ($)
                        <input
                            className={field}
                            inputMode="numeric"
                            value={form.data.below}
                            onChange={(e) => form.setData('below', e.target.value.replace(/[^0-9]/g, ''))}
                        />
                    </label>
                    <label className="font-medium">
                        How the vendor gave this instruction
                        <input
                            className={field}
                            placeholder="e.g. Email, 3 Dec"
                            value={form.data.how}
                            onChange={(e) => form.setData('how', e.target.value)}
                        />
                        <InputError message={form.errors.how} />
                    </label>
                </fieldset>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink justify-self-start rounded-full px-4 py-2 font-semibold text-white"
                >
                    Save and send the vendor their link
                </button>
            </form>
        </SectionCard>
    );
}

function PriceUpdate({
    area,
    listing,
    update,
}: {
    area: string;
    listing: RoomProps['listing'];
    update: { price: number; due_at: string; required: boolean };
}) {
    const form = useForm({ price_min: String(update.price), price_max: '', price_display: `$${update.price.toLocaleString('en-AU')}` });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`/${area}/offers/${listing.id}/price`, { preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="bg-tone-orange-bg text-tone-orange-fg mb-4 grid gap-3 rounded-xl p-4 text-sm"
            aria-label="Update the advertised price"
        >
            <p className="font-semibold">
                {update.required ? 'Price update due' : 'Price update recommended'}: by {when(update.due_at)}
            </p>
            <p>
                In Victoria the advertised price cannot be lower than a written offer the seller has rejected (${update.price.toLocaleString('en-AU')}
                ). The listing and portals update from here.
            </p>
            <div className="grid gap-2 sm:grid-cols-3">
                <label className="font-medium">
                    From ($)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.price_min}
                        onChange={(e) => form.setData('price_min', e.target.value.replace(/[^0-9]/g, ''))}
                    />
                    <InputError message={form.errors.price_min} />
                </label>
                <label className="font-medium">
                    To ($, optional, up to 10% more)
                    <input
                        className={field}
                        inputMode="numeric"
                        value={form.data.price_max}
                        onChange={(e) => form.setData('price_max', e.target.value.replace(/[^0-9]/g, ''))}
                    />
                    <InputError message={form.errors.price_max} />
                </label>
                <label className="font-medium">
                    Shown as
                    <input className={field} value={form.data.price_display} onChange={(e) => form.setData('price_display', e.target.value)} />
                </label>
            </div>
            <button type="submit" className="bg-brand-ink justify-self-start rounded-full px-4 py-2 font-semibold text-white">
                Update the price
            </button>
        </form>
    );
}
