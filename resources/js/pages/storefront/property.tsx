import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, FileText, HandCoins, Heart, MapPin } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { bookInspection, InspectionBooking, type PublicInspection } from '@/components/soldly/inspection-booking';
import { ListingChat } from '@/components/soldly/listing-chat';
import {
    AddToCalendar,
    type Geo,
    LocationMap,
    RepaymentsGuide,
    type Snapshot,
    StickyContactBar,
    SuburbSnapshot,
} from '@/components/soldly/listing-extras';
import { ListingMediaExtras, type ListingReel, type TourEmbed, type VideoPlayer } from '@/components/soldly/listing-media-extras';
import {
    ContactCard,
    Description,
    FeatureGroups,
    type ListingContact,
    ListingLook,
    type PageFeature,
    PageSection,
    SectionMenu,
    ShareButton,
} from '@/components/soldly/listing-page';
import { ListingPreviewBar, type ListingPreviewInfo } from '@/components/soldly/listing-preview-bar';
import { ListingTop, listingTop, TOPS_WITH_OVERVIEW } from '@/components/soldly/listing-top';
import { CurrencyPrice, LanguageLinks, type Money } from '@/components/soldly/overseas-buyer';
import { PriceGuide } from '@/components/soldly/price-guide';
import { KeyFacts, PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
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
    /** Sprint 51.9: the map, the suburb at a glance and the repayments guide. */
    geo?: Geo | null;
    snapshot?: Snapshot | null;
    price_guide?: number | null;
    /** Sprint 68.1: the agent can turn the repayments guide off. */
    show_repayments?: boolean;
    /** The full-size photos and floor plans page, opened in a new tab (Sprint 68.1). */
    photos_url?: string;
    state?: string | null;
    /** The agency website's design (Sprint 51.4). */
    design?: { look: string | null; primary: string | null };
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
    features: PageFeature[];
    accessibility_details?: string | null;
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
    /** The agent price guide PDF, shown beside the price (Sprint 67.1). */
    price_guide_pdf?: { url: string; label: string } | null;
    map: string | null;
    can_enquire: boolean;
    inspections?: PublicInspection[];
    private_seller?: boolean;
    offers_open?: boolean;
    assistant?: boolean;
    seller_phone: string | null;
    phone_line?: { number: string; tel: string; code: string | null; private?: boolean; texts?: boolean; sms?: string } | null;
    suburb_id: number | null;
    contact?: ListingContact | null;
    similar?: PropertyCardData[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

/** Photos one at a time, with buttons, arrow keys and swipe. */
function Enquiry({ listing }: { listing: PropertyPageData }) {
    const { flash, auth } = usePage<SharedData>().props;
    // A signed-in buyer's details are filled in for them (story test, 29 Dec 2026).
    const me = auth?.user;
    const { data, setData, post, processing, errors } = useForm({
        name: me?.name ?? '',
        email: me?.email ?? '',
        phone: typeof me?.phone === 'string' ? me.phone : '',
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
function SaveHome({ id, saved, compact = false }: { id: string; saved: boolean | null; compact?: boolean }) {
    const label = saved ? 'Saved' : compact ? 'Save' : 'Save this home';
    const className = compact
        ? 'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold'
        : 'border-brand-line flex min-h-12 w-full items-center justify-center gap-2 rounded-full border bg-white px-6 font-semibold';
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
    const { storefront } = usePage<SharedData>().props;
    const translated = lang !== null ? translations[lang] : undefined;
    const headline = translated?.headline ?? listing.headline;
    const description = translated?.description ?? listing.description;
    const facts = [
        ['Property type', listing.type],
        listing.beds ? ['Bedrooms', String(listing.beds)] : null,
        listing.baths ? ['Bathrooms', String(listing.baths)] : null,
        listing.cars ? ['Car spaces', String(listing.cars)] : null,
        listing.land && ['Land', listing.land],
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

    // The preview shows the page exactly as buyers will see it, with clearly marked gaps (Sprint 51.4).
    const draftPreview = preview !== null && !(preview.mode === 'studio' && preview.live) && !listing.can_enquire;
    const actions = listing.can_enquire || draftPreview;
    const isSale = listing.listing_type === 'sale';
    const showRepayments = isSale && !!listing.price_guide && listing.show_repayments !== false;
    const hasVideo = Boolean(listing.video || listing.video_player || listing.tour_embed || listing.reel);
    const sections = [
        { id: 'overview', label: 'Overview' },
        (listing.inspections ?? []).length > 0 || listing.auction_at ? { id: 'inspections', label: 'Inspections' } : null,
        facts.length > 0 ? { id: 'details', label: 'Property details' } : null,
        listing.features.length + listing.highlights.length > 0 || listing.accessibility_details ? { id: 'features', label: 'Features' } : null,
        listing.floor_plans.length > 0 ? { id: 'floor-plan', label: 'Floor plan' } : null,
        hasVideo ? { id: 'video', label: 'Video and tour' } : null,
        { id: 'location', label: 'Location' },
        listing.snapshot ? { id: 'suburb', label: listing.snapshot.suburb } : null,
        showRepayments ? { id: 'repayments', label: 'Repayments' } : null,
        listing.documents.length > 0 ? { id: 'documents', label: 'Documents' } : null,
        (listing.similar ?? []).length > 0 ? { id: 'similar', label: 'Similar homes' } : null,
    ].filter(Boolean) as { id: string; label: string }[];
    const contact = listing.contact ?? null;

    const look = listing.design?.look ?? storefront?.look ?? null;
    const topVariant = listingTop(look);
    const toolbar = (
        <div className="flex flex-wrap items-center justify-between gap-2">
            <nav aria-label="Breadcrumb" className="text-brand-muted text-sm">
                <a href="/properties" className="underline">
                    Properties
                </a>{' '}
                / {listing.suburb}
            </nav>
            <div className="flex items-center gap-2" inert={draftPreview || undefined}>
                <ShareButton title={listing.address} url={listing.url} />
                {actions && <SaveHome id={listing.id} saved={saved} compact />}
            </div>
        </div>
    );
    const overview = (
        <header id="overview" className="scroll-mt-16 space-y-2">
            <div className="flex flex-wrap items-center gap-2">
                {listing.status !== 'active' && !draftPreview && (
                    <p className="bg-brand-ink inline-flex rounded-full px-3 py-1 text-sm font-semibold text-white">{listing.status_label}</p>
                )}
                {listing.private_seller && (
                    <p className="bg-tone-blue-bg text-tone-blue-fg inline-flex rounded-full px-3 py-1 text-sm font-semibold">
                        {listing.listing_type === 'rental' ? 'Private landlord' : 'Private sale'}
                    </p>
                )}
                {listing.sale_method && isSale && (
                    <p className="border-brand-line inline-flex rounded-full border bg-white px-3 py-1 text-sm font-semibold">
                        {listing.sale_method}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-x-6 gap-y-1">
                <p className="text-3xl font-bold tracking-tight">{listing.price}</p>
                {listing.price_guide_pdf && <PriceGuide guide={listing.price_guide_pdf} address={listing.address} />}
            </div>
            {money && <CurrencyPrice money={money} />}
            <h1 className="text-xl font-semibold">{listing.address}</h1>
            <p className="text-brand-muted">{listing.type}</p>
            <div className="border-brand-line flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border bg-white px-4 py-3">
                <KeyFacts beds={listing.beds} baths={listing.baths} cars={listing.cars} land={listing.land} />
                {listing.building && <span className="text-sm">Building {listing.building}</span>}
            </div>
        </header>
    );

    return (
        <StorefrontLayout title={listing.address} bot={false}>
            {preview && <ListingPreviewBar preview={preview} />}
            <ListingLook look={look} primary={listing.design?.primary ?? (storefront ? (storefront.accent_color ?? storefront.primary_color) : null)}>
                <ListingTop
                    variant={topVariant}
                    photos={listing.photos}
                    hasFloorPlan={listing.floor_plans.length > 0}
                    photosUrl={preview?.mode === 'frame' ? null : (listing.photos_url ?? null)}
                    hasVideo={hasVideo}
                    toolbar={toolbar}
                    overview={overview}
                />
                <div className={`mx-auto max-w-6xl sm:px-6 sm:pb-6 ${listing.can_enquire ? 'pb-24 md:pb-6' : ''}`}>
                    <div className="mt-6 grid gap-8 lg:grid-cols-3">
                        <div className="min-w-0 space-y-8 px-4 sm:px-0 lg:col-span-2">
                            {!TOPS_WITH_OVERVIEW.includes(topVariant) && overview}
                            <SectionMenu sections={sections} />
                            <LanguageLinks languages={languages} available={Object.keys(translations)} current={translated ? lang : null} />
                            <section aria-label="About this home" className="space-y-4">
                                {headline ? (
                                    <h2 className="text-2xl font-bold tracking-tight" lang={translated ? (lang ?? undefined) : undefined}>
                                        {headline}
                                    </h2>
                                ) : null}
                                {translated && (
                                    <p className="text-brand-muted text-sm" lang="en">
                                        Translated from English and checked by the agent.
                                    </p>
                                )}
                                {description ? <Description text={description} lang={translated ? (lang ?? undefined) : undefined} /> : null}
                            </section>
                            {((listing.inspections ?? []).length > 0 || listing.auction_at) && (
                                <PageSection
                                    id="inspections"
                                    title={listing.listing_type === 'rental' ? 'Inspection times' : 'Inspections and auction'}
                                >
                                    <ul className="grid gap-2 sm:grid-cols-2">
                                        {listing.auction_at && (
                                            <li className="border-brand-line rounded-xl border bg-white p-3">
                                                <p className="text-brand-muted text-xs">Auction</p>
                                                <p className="font-semibold">
                                                    {new Date(listing.auction_at).toLocaleString('en-AU', {
                                                        weekday: 'long',
                                                        day: 'numeric',
                                                        month: 'long',
                                                        hour: 'numeric',
                                                        minute: '2-digit',
                                                    })}
                                                </p>
                                            </li>
                                        )}
                                        {(listing.inspections ?? []).slice(0, 6).map((i) => (
                                            <li key={i.id} className="border-brand-line rounded-xl border bg-white p-3">
                                                <p className="text-brand-muted text-xs">{i.private ? 'Private inspection' : 'Open home'}</p>
                                                <p className="font-semibold">{i.label}</p>
                                                {!i.private && (
                                                    <AddToCalendar
                                                        inspection={i}
                                                        title={`Open home: ${listing.address}`}
                                                        address={listing.address}
                                                        url={typeof window !== 'undefined' ? window.location.href.split('?')[0] : listing.url}
                                                    />
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    {actions && (
                                        <a
                                            href="#book"
                                            onClick={(e) => {
                                                e.preventDefault();
                                                bookInspection(); // Parul, 31 Dec set 3: opens the booking form, not just a jump (Sprint 71.9)
                                            }}
                                            className="text-brand-green mt-2 inline-block font-semibold underline underline-offset-4"
                                        >
                                            Book a place
                                        </a>
                                    )}
                                </PageSection>
                            )}
                            {facts.length > 0 && (
                                <PageSection id="details" title="Property details">
                                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                        {facts.map(([label, value]) => (
                                            <div key={label} className="border-brand-line rounded-xl border bg-white p-3">
                                                <dt className="text-brand-muted text-xs">{label}</dt>
                                                <dd className="font-semibold">{value}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                </PageSection>
                            )}
                            {(listing.features.length + listing.highlights.length > 0 || Boolean(listing.accessibility_details)) && (
                                <PageSection id="features" title="Features">
                                    <FeatureGroups
                                        features={listing.features}
                                        highlights={listing.highlights}
                                        accessibility={listing.accessibility_details}
                                    />
                                </PageSection>
                            )}
                            {listing.floor_plans.length > 0 && (
                                <PageSection id="floor-plan" title="Floor plan">
                                    {listing.floor_plans.map((plan, i) =>
                                        plan.pdf ? (
                                            <a
                                                key={plan.id}
                                                href={plan.src}
                                                target="_blank"
                                                rel="noopener"
                                                className="inline-flex items-center gap-1.5 underline"
                                            >
                                                <FileText className="size-4" aria-hidden="true" /> Floor plan {i + 1} (PDF)
                                            </a>
                                        ) : (
                                            <a
                                                key={plan.id}
                                                href={plan.src}
                                                target="_blank"
                                                rel="noopener"
                                                className="block"
                                                aria-label={`Open floor plan ${i + 1} full size in a new tab`}
                                            >
                                                <img
                                                    src={plan.src}
                                                    alt={`Floor plan ${i + 1}`}
                                                    loading="lazy"
                                                    className="border-brand-line w-full rounded-xl border bg-white"
                                                />
                                            </a>
                                        ),
                                    )}
                                </PageSection>
                            )}
                            {hasVideo && (
                                <PageSection id="video" title="Video and tour">
                                    {listing.video && !listing.video_player && (
                                        <iframe
                                            src={listing.video}
                                            title={`Video of ${listing.address}`}
                                            className="aspect-video w-full rounded-xl"
                                            loading="lazy"
                                            allow="fullscreen; picture-in-picture"
                                            referrerPolicy="strict-origin-when-cross-origin"
                                        />
                                    )}
                                    <ListingMediaExtras
                                        address={listing.address}
                                        reel={listing.reel}
                                        video={listing.video_player}
                                        tour={listing.tour_embed}
                                        fallbackCover={listing.photos[0]?.src ?? null}
                                    />
                                </PageSection>
                            )}
                            {listing.tour && !listing.tour_embed && (
                                <a
                                    href={listing.tour}
                                    target="_blank"
                                    rel="noreferrer nofollow"
                                    className="inline-flex items-center gap-1.5 underline"
                                >
                                    <ExternalLink className="size-4" aria-hidden="true" /> Virtual tour{' '}
                                    <span className="sr-only">(opens in a new tab)</span>
                                </a>
                            )}
                            <PageSection id="location" title="Location">
                                {listing.geo ? (
                                    <LocationMap geo={listing.geo} address={listing.address} state={listing.state} />
                                ) : (
                                    <div className="border-brand-line flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-white p-4">
                                        <p className="flex items-start gap-2">
                                            <MapPin className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                            <span>
                                                <span className="block font-semibold">{listing.address}</span>
                                                <span className="text-brand-muted text-sm">
                                                    {listing.map
                                                        ? 'Open the map to see the street, transport and schools nearby.'
                                                        : 'The exact address is shared when you enquire.'}
                                                </span>
                                            </span>
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {listing.map && (
                                                <a
                                                    href={listing.map}
                                                    target="_blank"
                                                    rel="noreferrer nofollow"
                                                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-semibold"
                                                >
                                                    Open the map <span className="sr-only">(opens in a new tab)</span>
                                                </a>
                                            )}
                                            <a
                                                href={`/buyer-alerts${listing.suburb_id ? `?suburb=${listing.suburb_id}` : ''}`}
                                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold"
                                            >
                                                Alerts for {listing.suburb}
                                            </a>
                                        </div>
                                    </div>
                                )}
                            </PageSection>
                            {listing.snapshot && (
                                <PageSection id="suburb" title={`${listing.snapshot.suburb} at a glance`}>
                                    <SuburbSnapshot snapshot={listing.snapshot} forSaleLabel={isSale ? 'Homes for sale' : 'Homes for rent'} />
                                </PageSection>
                            )}
                            {showRepayments && listing.price_guide ? (
                                <PageSection id="repayments" title="Repayments guide">
                                    <RepaymentsGuide price={listing.price_guide} />
                                </PageSection>
                            ) : null}
                            {listing.documents.length > 0 && (
                                <PageSection id="documents" title="Documents">
                                    <ul className="space-y-2">
                                        {listing.documents.map((d) => (
                                            <li key={d} className="border-brand-line flex items-center gap-2 rounded-xl border bg-white p-3 text-sm">
                                                <FileText className="size-4 shrink-0" aria-hidden="true" /> {d}
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-brand-muted mt-2 text-sm">
                                        Available on request. Tick &ldquo;Send me the contract or disclosure documents&rdquo; when you enquire.
                                    </p>
                                </PageSection>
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
                        </div>
                        <aside className="space-y-4 px-4 pb-10 sm:px-0" aria-label="Contact and booking">
                            <div className="space-y-4" inert={draftPreview || undefined}>
                                {draftPreview && (
                                    <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-950">
                                        Buyers will see these buttons once it&rsquo;s live.
                                    </p>
                                )}
                                {contact && (
                                    <ContactCard
                                        contact={contact}
                                        line={contact.kind === 'seller' && listing.phone_line?.private ? listing.phone_line : null}
                                    />
                                )}
                                {actions && listing.listing_type === 'rental' && (
                                    <Link
                                        href={`${listing.url}/apply`}
                                        className="bg-brand-ink inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full px-5 font-semibold text-white"
                                    >
                                        Apply online
                                    </Link>
                                )}
                                {actions && listing.offers_open && (
                                    <Link
                                        href={`${listing.url}/offer`}
                                        className="bg-brand-green flex min-h-12 w-full items-center justify-center gap-2 rounded-full px-6 font-semibold text-white"
                                    >
                                        <HandCoins className="size-5" aria-hidden /> Make an offer
                                    </Link>
                                )}
                                {actions && <ListingChat url={listing.url} assistant={listing.assistant ?? false} />}
                                {actions && (
                                    <div id="book" className="scroll-mt-16">
                                        <InspectionBooking url={listing.url} inspections={listing.inspections ?? []} />
                                    </div>
                                )}
                                {actions ? (
                                    <div id="enquire" className="scroll-mt-16">
                                        <Enquiry listing={listing} />
                                    </div>
                                ) : (
                                    <p className="border-brand-line rounded-2xl border bg-white p-5">
                                        {listing.status === 'sold' || listing.status === 'leased'
                                            ? `This home has been ${listing.status_label.toLowerCase()}.`
                                            : 'This home is no longer for sale.'}
                                    </p>
                                )}
                                {listing.phone_line && !(contact?.kind === 'seller' && listing.phone_line.private) && (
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
                                {!listing.phone_line && listing.seller_phone && !contact && (
                                    <p className="border-brand-line rounded-2xl border bg-white p-5">
                                        Or call the owner:{' '}
                                        <a href={`tel:${listing.seller_phone.replace(/\s/g, '')}`} className="font-semibold underline">
                                            {listing.seller_phone}
                                        </a>
                                    </p>
                                )}
                                <ReportButton url={`${listing.url}/report`} label="Report this listing" what="listing" />
                            </div>
                        </aside>
                    </div>
                    {(listing.similar ?? []).length > 0 && (
                        <section id="similar" aria-labelledby="similar-title" className="scroll-mt-16 px-4 pb-12 sm:px-0">
                            <h2 id="similar-title" className="text-xl font-bold tracking-tight">
                                Similar homes
                            </h2>
                            <ul className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {(listing.similar ?? []).map((p) => (
                                    <li key={p.id}>
                                        <PropertyCard property={p} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </ListingLook>
            {listing.can_enquire && (
                <StickyContactBar
                    phone={contact?.phone ?? listing.seller_phone ?? listing.phone_line?.number ?? null}
                    label={contact?.kind === 'agent' ? `Email ${contact.name.split(' ')[0]}` : 'Enquire'}
                    inert={draftPreview}
                />
            )}
        </StorefrontLayout>
    );
}
