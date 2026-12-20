import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ExternalLink, FileText, HandCoins, Heart, MapPin } from 'lucide-react';
import { type FormEventHandler, type KeyboardEvent, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { InspectionBooking, type PublicInspection } from '@/components/soldly/inspection-booking';
import { ListingChat } from '@/components/soldly/listing-chat';
import { ListingMediaExtras, type ListingReel, type TourEmbed, type VideoPlayer } from '@/components/soldly/listing-media-extras';
import { ListingPreviewBar, type ListingPreviewInfo } from '@/components/soldly/listing-preview-bar';
import { CurrencyPrice, LanguageLinks, type Money } from '@/components/soldly/overseas-buyer';
import { KeyFacts, type PropertyCardData } from '@/components/soldly/property-card';
import { ReportButton } from '@/components/soldly/report-button';
import { Stars } from '@/components/soldly/results-figures';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

interface Photo {
    id: number;
    src: string;
    srcset: string;
    alt: string;
    altered: boolean;
}

export interface PropertyPageData extends PropertyCardData {
    description: string | null;
    listing_type: string;
    sale_method: string | null;
    auction_at: string | null;
    available_from: string | null;
    bond: number | null;
    building: string | null;
    ensuites: number | null;
    year_built: number | null;
    energy_rating: number | null;
    features: { key: string; label: string; group: string }[];
    highlights: string[];
    photos: Photo[];
    floor_plans: { id: number; src: string; pdf: boolean }[];
    video: string | null;
    tour: string | null;
    tour_embed?: TourEmbed | null;
    video_player?: VideoPlayer | null;
    reel?: ListingReel | null;
    track_record?: { name: string; median_days: number | null; count: number; rating: number | null; reviews: number; ready: boolean } | null;
    documents: string[];
    map: string | null;
    can_enquire: boolean;
    inspections?: PublicInspection[];
    private_seller?: boolean;
    offers_open?: boolean;
    assistant?: boolean;
    seller_phone: string | null;
    phone_line?: { number: string; tel: string; code: string | null } | null;
    suburb_id: number | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

/** Photos one at a time, with buttons, arrow keys and swipe. */
function Gallery({ photos }: { photos: Photo[] }) {
    const [index, setIndex] = useState(0);
    const startX = useRef<number | null>(null);
    if (photos.length === 0) {
        return null;
    }
    const go = (step: number) => setIndex((i) => (i + step + photos.length) % photos.length);
    const photo = photos[index];
    const onKey = (e: KeyboardEvent) => {
        if (e.key === 'ArrowRight') go(1);
        if (e.key === 'ArrowLeft') go(-1);
    };

    return (
        <section aria-roledescription="carousel" aria-label="Photos" className="relative" onKeyDown={onKey}>
            <div
                className="relative overflow-hidden bg-gray-100 sm:rounded-2xl"
                onTouchStart={(e) => (startX.current = e.touches[0].clientX)}
                onTouchEnd={(e) => {
                    if (startX.current !== null) {
                        const dx = e.changedTouches[0].clientX - startX.current;
                        if (Math.abs(dx) > 40) go(dx < 0 ? 1 : -1);
                        startX.current = null;
                    }
                }}
            >
                <img
                    src={photo.src}
                    srcSet={photo.srcset}
                    sizes="(min-width: 1024px) 66vw, 100vw"
                    alt={photo.alt}
                    className="aspect-[4/3] w-full object-cover"
                    fetchPriority={index === 0 ? 'high' : undefined}
                />
                {photo.altered && (
                    <span className="absolute right-3 bottom-3 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold">Digitally altered</span>
                )}
            </div>
            {photos.length > 1 && (
                <>
                    <button
                        type="button"
                        onClick={() => go(-1)}
                        aria-label="Previous photo"
                        className="absolute top-1/2 left-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 shadow"
                    >
                        <ChevronLeft className="size-5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        onClick={() => go(1)}
                        aria-label="Next photo"
                        className="absolute top-1/2 right-3 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 shadow"
                    >
                        <ChevronRight className="size-5" aria-hidden="true" />
                    </button>
                    <p aria-live="polite" className="absolute top-3 right-3 rounded-full bg-black/60 px-2.5 py-0.5 text-xs font-semibold text-white">
                        {index + 1} of {photos.length}
                    </p>
                </>
            )}
        </section>
    );
}

function Enquiry({ listing }: { listing: PropertyPageData }) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        message: '',
        documents: false as boolean,
        website: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(`${listing.url}/enquiries`, { preserveScroll: true });
    };

    if (typeof flash.status === 'string' && flash.status.startsWith('Thanks')) {
        return (
            <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-2xl p-5">
                {flash.status}
            </p>
        );
    }

    return (
        <form onSubmit={submit} className="border-brand-line space-y-4 rounded-2xl border bg-white p-5" noValidate aria-labelledby="enquire-title">
            <h2 id="enquire-title" className="text-xl font-bold">
                Ask about this property
            </h2>
            <label className="block text-sm font-medium">
                Your name
                <input className={field} value={data.name} onChange={(e) => setData('name', e.target.value)} autoComplete="name" required />
                <InputError message={errors.name} />
            </label>
            <label className="block text-sm font-medium">
                Email
                <input
                    type="email"
                    className={field}
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    autoComplete="email"
                    required
                />
                <InputError message={errors.email} />
            </label>
            <label className="block text-sm font-medium">
                Phone (optional)
                <input type="tel" className={field} value={data.phone} onChange={(e) => setData('phone', e.target.value)} autoComplete="tel" />
                <InputError message={errors.phone} />
            </label>
            <label className="block text-sm font-medium">
                Message (optional)
                <textarea className={field} rows={3} value={data.message} onChange={(e) => setData('message', e.target.value)} maxLength={2000} />
                <InputError message={errors.message} />
            </label>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" className="size-4" checked={data.documents} onChange={(e) => setData('documents', e.target.checked)} />
                Send me the contract or disclosure documents
            </label>
            <div className="sr-only" aria-hidden="true">
                <label>
                    Website
                    <input tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                </label>
            </div>
            <InputError message={errors.website} />
            <button
                type="submit"
                disabled={processing}
                className="sf-bg inline-flex min-h-11 w-full items-center justify-center rounded-full px-6 font-semibold"
            >
                Send enquiry
            </button>
            <p className="text-brand-muted text-xs">
                {listing.private_seller
                    ? 'Your details go only to the seller of this property, who will reply by email.'
                    : 'Your details go only to the agent for this property, who will reply by email.'}
            </p>
        </form>
    );
}

/** The public page for one listing. */
/** Save this home: signed-in buyers toggle it; others sign in first and come back saved. */
function SaveHome({ id, saved }: { id: string; saved: boolean | null }) {
    const label = saved ? 'Saved' : 'Save this home';
    const className = 'border-brand-line flex min-h-12 w-full items-center justify-center gap-2 rounded-full border bg-white px-6 font-semibold';
    if (saved === null) {
        return (
            <a href={`/saved-homes/${id}/save`} className={className}>
                <Heart className="size-5" aria-hidden /> {label}
            </a>
        );
    }

    return (
        <button
            type="button"
            aria-pressed={saved}
            onClick={() => router.post('/saved-homes', { listing: id }, { preserveScroll: true })}
            className={className}
        >
            <Heart className={saved ? 'fill-tone-red-fg text-tone-red-fg size-5' : 'size-5'} aria-hidden /> {label}
        </button>
    );
}

export default function Property({
    listing,
    saved = null,
    translations = {},
    languages = {},
    lang = null,
    money = null,
    preview = null,
}: {
    listing: PropertyPageData;
    saved?: boolean | null;
    translations?: Record<string, { headline: string | null; description: string }>;
    languages?: Record<string, { name: string; native: string }>;
    lang?: string | null;
    money?: Money | null;
    /** Buyer-view preview before going live (Sprint 44.3). */
    preview?: ListingPreviewInfo | null;
}) {
    const translated = lang !== null ? translations[lang] : undefined;
    const headline = translated?.headline ?? listing.headline;
    const description = translated?.description ?? listing.description;
    const facts = [
        listing.building && ['Building', listing.building],
        listing.ensuites ? ['Ensuites', String(listing.ensuites)] : null,
        listing.year_built ? ['Built', String(listing.year_built)] : null,
        listing.energy_rating ? ['Energy rating', `${listing.energy_rating} stars`] : null,
        listing.sale_method && listing.listing_type === 'sale' ? ['Sale method', listing.sale_method] : null,
        listing.auction_at
            ? [
                  'Auction',
                  new Date(listing.auction_at).toLocaleString('en-AU', {
                      weekday: 'long',
                      day: 'numeric',
                      month: 'long',
                      hour: 'numeric',
                      minute: '2-digit',
                  }),
              ]
            : null,
        listing.available_from
            ? ['Available', new Date(listing.available_from).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })]
            : null,
        listing.bond ? ['Bond', `$${listing.bond.toLocaleString('en-AU')}`] : null,
    ].filter(Boolean) as [string, string][];

    return (
        <StorefrontLayout title={listing.address} bot={false}>
            {preview && <ListingPreviewBar preview={preview} />}
            <div className="mx-auto max-w-6xl sm:px-6 sm:py-6">
                <nav aria-label="Breadcrumb" className="text-brand-muted px-4 pt-4 text-sm sm:px-0 sm:pt-0">
                    <a href="/properties" className="underline">
                        Properties
                    </a>{' '}
                    / {listing.suburb}
                </nav>
                <div className="mt-3 grid gap-8 lg:grid-cols-3">
                    <div className="lg:col-span-2">
                        <Gallery photos={listing.photos} />
                        <div className="space-y-6 px-4 pt-6 sm:px-0">
                            <header className="space-y-2">
                                {listing.status !== 'active' && (
                                    <p className="bg-brand-ink inline-flex rounded-full px-3 py-1 text-sm font-semibold text-white">
                                        {listing.status_label}
                                    </p>
                                )}
                                <p className="text-2xl font-bold">{listing.price}</p>
                                {money && <CurrencyPrice money={money} />}
                                <h1 className="text-xl font-semibold">{listing.address}</h1>
                                <p className="text-brand-muted">{listing.type}</p>
                                {listing.private_seller && listing.listing_type === 'rental' && (
                                    <p className="bg-tone-blue-bg text-tone-blue-fg inline-flex rounded-full px-3 py-1 text-sm font-semibold">
                                        Private landlord
                                    </p>
                                )}
                                <KeyFacts beds={listing.beds} baths={listing.baths} cars={listing.cars} land={listing.land} />
                            </header>
                            <LanguageLinks languages={languages} available={Object.keys(translations)} current={translated ? lang : null} />
                            {headline && (
                                <h2 className="text-2xl font-bold tracking-tight" lang={translated ? (lang ?? undefined) : undefined}>
                                    {headline}
                                </h2>
                            )}
                            {description && (
                                <div className="space-y-4 leading-relaxed" lang={translated ? (lang ?? undefined) : undefined}>
                                    {translated && (
                                        <p className="text-brand-muted text-sm" lang="en">
                                            Translated from English and checked by the agent.
                                        </p>
                                    )}
                                    {description.split(/\n\s*\n/).map((paragraph, i) => (
                                        <p key={i}>{paragraph}</p>
                                    ))}
                                </div>
                            )}
                            {facts.length > 0 && (
                                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    {facts.map(([label, value]) => (
                                        <div key={label} className="border-brand-line rounded-xl border bg-white p-3">
                                            <dt className="text-brand-muted text-xs">{label}</dt>
                                            <dd className="font-semibold">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                            {listing.features.length > 0 && (
                                <section aria-labelledby="features-title">
                                    <h2 id="features-title" className="text-xl font-bold">
                                        Features
                                    </h2>
                                    <ul className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                        {[...listing.features.map((f) => f.label), ...listing.highlights].map((label) => (
                                            <li key={label} className="text-sm first-letter:uppercase">
                                                {label}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}
                            {listing.floor_plans.length > 0 && (
                                <section aria-labelledby="plans-title">
                                    <h2 id="plans-title" className="text-xl font-bold">
                                        Floor plan
                                    </h2>
                                    {listing.floor_plans.map((plan, i) =>
                                        plan.pdf ? (
                                            <a key={plan.id} href={plan.src} className="mt-2 inline-flex items-center gap-1.5 underline">
                                                <FileText className="size-4" aria-hidden="true" /> Floor plan {i + 1} (PDF)
                                            </a>
                                        ) : (
                                            <img
                                                key={plan.id}
                                                src={plan.src}
                                                alt={`Floor plan ${i + 1}`}
                                                loading="lazy"
                                                className="mt-3 w-full rounded-xl bg-white"
                                            />
                                        ),
                                    )}
                                </section>
                            )}
                            {listing.video && !listing.video_player && (
                                <section aria-labelledby="video-title">
                                    <h2 id="video-title" className="text-xl font-bold">
                                        Video
                                    </h2>
                                    <iframe
                                        src={listing.video}
                                        title={`Video of ${listing.address}`}
                                        className="mt-3 aspect-video w-full rounded-xl"
                                        loading="lazy"
                                        allow="fullscreen; picture-in-picture"
                                        referrerPolicy="strict-origin-when-cross-origin"
                                    />
                                </section>
                            )}
                            {listing.track_record && (
                                <aside
                                    aria-label={`${listing.track_record.name} results`}
                                    className="border-brand-line rounded-2xl border bg-white p-4 text-sm"
                                >
                                    <p className="font-semibold">
                                        {listing.private_seller ? 'Selling privately with SoldSolo' : `Sold by ${listing.track_record.name}`}
                                    </p>
                                    <p className="mt-1 flex flex-wrap items-center gap-2">
                                        {listing.track_record.rating !== null && (
                                            <>
                                                <Stars rating={listing.track_record.rating} /> {listing.track_record.rating} from{' '}
                                                {listing.track_record.reviews} verified {listing.track_record.reviews === 1 ? 'review' : 'reviews'}
                                            </>
                                        )}
                                        {listing.track_record.median_days !== null && (
                                            <span>
                                                · Median {listing.track_record.median_days} days to sell ({listing.track_record.count} sales)
                                            </span>
                                        )}
                                    </p>
                                    <Link href="/results" className="text-brand-green mt-1 inline-block font-medium underline">
                                        See verified results
                                    </Link>
                                </aside>
                            )}
                            <ListingMediaExtras
                                address={listing.address}
                                reel={listing.reel}
                                video={listing.video_player}
                                tour={listing.tour_embed}
                                fallbackCover={listing.photos[0]?.src ?? null}
                            />
                            <ul className="space-y-2">
                                {listing.tour && !listing.tour_embed && (
                                    <li>
                                        <a
                                            href={listing.tour}
                                            target="_blank"
                                            rel="noreferrer nofollow"
                                            className="inline-flex items-center gap-1.5 underline"
                                        >
                                            <ExternalLink className="size-4" aria-hidden="true" /> Virtual tour{' '}
                                            <span className="sr-only">(opens in a new tab)</span>
                                        </a>
                                    </li>
                                )}
                                {listing.map && (
                                    <li>
                                        <a
                                            href={listing.map}
                                            target="_blank"
                                            rel="noreferrer nofollow"
                                            className="inline-flex items-center gap-1.5 underline"
                                        >
                                            <MapPin className="size-4" aria-hidden="true" /> See it on a map{' '}
                                            <span className="sr-only">(opens in a new tab)</span>
                                        </a>
                                    </li>
                                )}
                            </ul>
                            {listing.documents.length > 0 && (
                                <p className="bg-brand-mint rounded-xl p-4 text-sm">
                                    Available on request: {listing.documents.join(', ')}. Tick "Send me the contract or disclosure documents" when you
                                    enquire.
                                </p>
                            )}
                        </div>
                    </div>
                    <aside className="space-y-4 px-4 pb-10 sm:px-0">
                        {listing.can_enquire && <SaveHome id={listing.id} saved={saved} />}
                        {listing.can_enquire && listing.listing_type === 'rental' && (
                            <Link
                                href={`${listing.url}/apply`}
                                className="bg-brand-ink inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full px-5 font-semibold text-white"
                            >
                                Apply online
                            </Link>
                        )}
                        {listing.can_enquire && listing.offers_open && (
                            <Link
                                href={`${listing.url}/offer`}
                                className="bg-brand-green flex min-h-12 w-full items-center justify-center gap-2 rounded-full px-6 font-semibold text-white"
                            >
                                <HandCoins className="size-5" aria-hidden /> Make an offer
                            </Link>
                        )}
                        {listing.can_enquire && <ListingChat url={listing.url} assistant={listing.assistant ?? false} />}
                        {listing.can_enquire && <InspectionBooking url={listing.url} inspections={listing.inspections ?? []} />}
                        {listing.can_enquire ? (
                            <Enquiry listing={listing} />
                        ) : (
                            <p className="border-brand-line rounded-2xl border bg-white p-5">
                                This property has been {listing.status_label.toLowerCase()}.
                            </p>
                        )}
                        <ReportButton url={`${listing.url}/report`} label="Report this listing" what="listing" />
                        {listing.phone_line && (
                            <p className="border-brand-line rounded-2xl border bg-white p-5">
                                Questions or a booking, any time:{' '}
                                <a href={`tel:${listing.phone_line.tel}`} className="font-semibold underline">
                                    {listing.phone_line.number}
                                </a>
                                {listing.phone_line.code && (
                                    <>
                                        {' '}
                                        and key in code <strong>{listing.phone_line.code}</strong>
                                    </>
                                )}
                                <span className="text-brand-muted block text-xs">
                                    An automated assistant answers from the listing and can pass you on to the seller or agent.
                                </span>
                            </p>
                        )}
                        {!listing.phone_line && listing.seller_phone && (
                            <p className="border-brand-line rounded-2xl border bg-white p-5">
                                Or call the owner:{' '}
                                <a href={`tel:${listing.seller_phone.replace(/\s/g, '')}`} className="font-semibold underline">
                                    {listing.seller_phone}
                                </a>
                            </p>
                        )}
                        <a
                            href={`/buyer-alerts${listing.suburb_id ? `?suburb=${listing.suburb_id}` : ''}`}
                            className="border-brand-line flex min-h-11 items-center justify-center rounded-full border bg-white px-6 font-semibold"
                        >
                            Get alerts for {listing.suburb}
                        </a>
                    </aside>
                </div>
            </div>
        </StorefrontLayout>
    );
}
