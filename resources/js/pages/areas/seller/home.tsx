import { type PackageChoicesData, PackagePanel } from '@/components/soldly/package-panel';
import { type CoachCheck, PriceCoachCard } from '@/components/soldly/price-coach';
import { Link, router } from '@inertiajs/react';
import { CalendarCheck, ExternalLink, Home, Mail, MessageSquareQuote, Sparkles } from 'lucide-react';

import { type DashboardAction, TodayActions, type WeekNumbers, WeekTiles } from '@/components/soldly/action-dashboard';
import { BuyerDemandPanel, type BuyerPanel } from '@/components/soldly/buyer-demand-panel';
import { EmptyState } from '@/components/soldly/empty-state';
import { ListingLive, type LiveNoticeData } from '@/components/soldly/listing-live';
import { ScoreRing } from '@/components/soldly/listing-score';
import { ListingStatusControls } from '@/components/soldly/listing-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type PortalRow } from '@/components/soldly/portal-status';
import { PrivateNumber, type PrivateNumberData } from '@/components/soldly/private-number';
import { SectionCard } from '@/components/soldly/section-card';
import { type Checklist, SetupChecklist } from '@/components/soldly/setup-checklist';
import { SrePanel, type SrePanelData } from '@/components/soldly/sre-panel';
import { listingStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import { YourAgent, type YourAgentData } from '@/components/soldly/your-agent';
import BackOfficeShell from '@/layouts/back-office-shell';

interface SellerListing {
    id: string;
    address: string;
    status: string;
    statusLabel: string;
    rental?: boolean;
    price: string | null;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    package: string | null;
    /** Sprint 75.2: "Your package" with upgrades at the difference only. */
    packages?: PackageChoicesData | null;
    /** QA, 2 Jan 2027: extra portals HQ confirmed, waiting for the seller to pay. */
    portals_due?: { order: string; total_cents: number; portals: string[] } | null;
    review: { status: string; label: string; reason: string | null; due_at: string } | null;
    canSubmit: boolean;
    score?: number;
    nextFix?: { tip: string; gain: number } | null;
    url?: string | null;
    statusOptions?: Record<string, string>;
    enquiryCount?: number;
    enquiries?: SellerEnquiry[];
    portals?: PortalRow[];
    /** Sprint 71.4: "Your listing is live", until the seller closes it. */
    live?: LiveNoticeData | null;
    /** Sprint 71.5: the private number buyers call and text. */
    private_number?: PrivateNumberData | null;
    buyers?: BuyerPanel | null;
    report?: WeeklyReport | null;
    coach?: CoachCheck | null;
}

interface WeeklyReport {
    week: string;
    soldly_views: number;
    soldly_enquiries: number;
    portal_enquiries: number;
    portals: { portal: string; views: number }[];
    inspections: number;
    attendees: number;
    offers: number;
    buyers: number;
    suggestion: string;
}

function WeeklyReportCard({ report }: { report: WeeklyReport }) {
    const rows: [string, string][] = [
        ['Views on SoldSolo', String(report.soldly_views)],
        ...report.portals.map((p): [string, string] => [`Views on ${p.portal}`, String(p.views)]),
        ['Enquiries', `${report.soldly_enquiries + report.portal_enquiries} (${report.portal_enquiries} from portals)`],
        ['Inspections', `${report.inspections}, with ${report.attendees} people through`],
        ['New offers', String(report.offers)],
        ['Buyers looking for a home like yours', String(report.buyers)],
    ];

    return (
        <div className="border-brand-line mt-4 rounded-xl border p-3 text-sm">
            <p className="font-semibold">Your weekly report: {report.week}</p>
            <dl className="mt-2 grid gap-1">
                {rows.map(([k, v]) => (
                    <div key={k} className="flex justify-between gap-3">
                        <dt className="text-brand-muted">{k}</dt>
                        <dd className="font-medium">{v}</dd>
                    </div>
                ))}
            </dl>
            {report.portals.length === 0 && (
                <p className="text-brand-muted mt-1 text-xs">
                    The portals don't share views with us for your listing yet, so these are SoldSolo's figures.
                </p>
            )}
            <p className="mt-2">Our suggestion: {report.suggestion}</p>
        </div>
    );
}

interface SellerEnquiry {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    message: string | null;
    documents: boolean;
    received_at: string;
}

export interface NextInspection {
    id: number;
    when: string;
    address: string;
    booked: number;
    places_left: number | null;
    href: string;
}

export interface BuyerFeedback {
    count: number;
    opinions: { label: string; count: number }[];
    comments: string[];
}

export default function SellerHome({
    listings,
    checklist,
    sre = null,
    actions = [],
    week = null,
    nextInspection = null,
    feedback = null,
    moved = [],
    agent = null,
    helpLinks,
}: {
    listings: SellerListing[];
    checklist: Checklist;
    sre?: SrePanelData | null;
    actions?: DashboardAction[];
    week?: WeekNumbers | null;
    nextInspection?: NextInspection | null;
    feedback?: BuyerFeedback | null;
    moved?: { address: string; agency: string; agent: string | null }[];
    /** Sprint 70.2: the agent helping this seller, if they asked for one. */
    agent?: YourAgentData | null;
    helpLinks?: { appraisal: string; estimate: string | null };
}) {
    return (
        <BackOfficeShell area="seller" title="My sale">
            <PageHeader
                title="My sale"
                description="Everything about selling your home, in one place."
                actions={
                    <Link href="/seller/rentals/new" className="text-brand-green text-sm font-medium underline">
                        Leasing a home instead? Start a rental listing
                    </Link>
                }
            />
            {listings.map((l) => (l.live ? <ListingLive key={`live-${l.id}`} id={l.id} live={l.live} /> : null))}
            <SetupChecklist checklist={checklist} title="Get ready to sell" />
            {moved.length === 0 && <YourAgent agent={agent} helpLinks={helpLinks} />}
            {moved.map((m) => (
                <p key={m.address} className="bg-brand-mint mb-5 rounded-xl p-3 text-sm">
                    {m.address} is now with {m.agency}
                    {m.agent ? `, with ${m.agent} as your agent` : ''}. They look after the sale from here.
                </p>
            ))}
            {listings.length > 0 && <TodayActions actions={actions} />}
            {week && <WeekTiles week={week} />}
            {listings.length > 0 && (
                <div className="mb-5 grid gap-5 xl:grid-cols-2">
                    <SectionCard title="Next inspection" action={{ label: 'All inspections', href: '/seller/inspections' }}>
                        {nextInspection ? (
                            <div className="flex items-start gap-3">
                                <span
                                    className="bg-tone-blue-bg text-tone-blue-fg inline-flex size-9 shrink-0 items-center justify-center rounded-xl"
                                    aria-hidden="true"
                                >
                                    <CalendarCheck className="size-[18px]" />
                                </span>
                                <div className="text-sm">
                                    <Link href={nextInspection.href} className="font-semibold underline-offset-2 hover:underline">
                                        {nextInspection.when}
                                    </Link>
                                    <p className="text-brand-muted">{nextInspection.address}</p>
                                    <p>
                                        {nextInspection.booked === 1 ? '1 person booked' : `${nextInspection.booked} people booked`}
                                        {nextInspection.places_left !== null && ` · ${nextInspection.places_left} places left`}
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <EmptyState icon={CalendarCheck} title="No inspections planned">
                                Add an open home so buyers can book a time.
                            </EmptyState>
                        )}
                    </SectionCard>
                    <SectionCard title="What buyers said">
                        {feedback && feedback.count > 0 ? (
                            <div className="text-sm">
                                <ul className="mb-3 flex flex-wrap gap-2">
                                    {feedback.opinions.map((o) => (
                                        <li key={o.label} className="bg-brand-cream rounded-full px-3 py-1">
                                            {o.label}: <b>{o.count}</b>
                                        </li>
                                    ))}
                                </ul>
                                <ul className="grid gap-2">
                                    {feedback.comments.map((c, i) => (
                                        <li key={i} className="text-brand-muted italic">
                                            “{c}”
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : (
                            <EmptyState icon={MessageSquareQuote} title="No feedback yet">
                                Buyers who inspect are asked what they thought. Their answers show here.
                            </EmptyState>
                        )}
                    </SectionCard>
                </div>
            )}

            <SectionCard title="Your listings">
                {listings.length === 0 ? (
                    // Sprint 70.7: a new seller with no listing yet gets a clear way to start.
                    <EmptyState
                        icon={Sparkles}
                        title="Start your private sale"
                        action={
                            <div className="flex flex-wrap justify-center gap-3">
                                {helpLinks?.estimate && (
                                    <a
                                        href={helpLinks.estimate}
                                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                                    >
                                        Get a free price estimate
                                    </a>
                                )}
                                <Link
                                    href="/packages/buy"
                                    className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-5 font-semibold"
                                >
                                    Choose a package
                                </Link>
                                <Link href="/packages" className="text-brand-green inline-flex min-h-11 items-center font-semibold underline">
                                    Packages you have bought
                                </Link>
                            </div>
                        }
                    >
                        Get a free price estimate to start your listing, or choose a package first and list your home with it.
                    </EmptyState>
                ) : (
                    // QA, 2 Jan 2027: each listing in its own card, so several listings are easy to tell apart
                    <ul className="space-y-4">
                        {listings.map((listing) => (
                            <li key={listing.id} className="border-brand-line rounded-2xl border bg-white p-4 shadow-sm sm:p-5">
                                <div className="flex flex-wrap items-center gap-4">
                                    <span
                                        className="bg-brand-mint text-brand-green inline-flex size-11 items-center justify-center rounded-lg"
                                        aria-hidden="true"
                                    >
                                        <Home className="size-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <Link
                                            href={`/seller/listings/${listing.id}/edit`}
                                            className="font-semibold underline-offset-2 hover:underline"
                                        >
                                            {listing.address}
                                        </Link>
                                        <p className="text-brand-muted text-sm">
                                            {[
                                                listing.beds && `${listing.beds} bed`,
                                                listing.baths && `${listing.baths} bath`,
                                                listing.cars && `${listing.cars} car`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    {listing.price && <p className="font-semibold">{listing.price}</p>}
                                    <StatusBadge tone={listingStatusTone[listing.status]}>{listing.statusLabel}</StatusBadge>
                                    <Link
                                        href={`/seller/listings/${listing.id}/package`}
                                        className={
                                            listing.package
                                                ? 'text-brand-green text-sm font-medium underline'
                                                : 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white'
                                        }
                                        aria-label={
                                            listing.package
                                                ? `${listing.package} package: upgrade or add extras for ${listing.address}`
                                                : `Choose a package for ${listing.address}`
                                        }
                                    >
                                        {listing.package ? `${listing.package} package: upgrade or add extras` : 'Choose a package'}
                                    </Link>
                                    <Link
                                        href={`/seller/listings/${listing.id}/legal`}
                                        className="text-brand-green text-sm font-medium underline"
                                        aria-label={`Legal and documents for ${listing.address}`}
                                    >
                                        Legal and documents
                                    </Link>
                                    {listing.rental ? (
                                        <Link
                                            href={`/seller/listings/${listing.id}/applications`}
                                            className="text-brand-green text-sm font-medium underline"
                                            aria-label={`Rental applications for ${listing.address}`}
                                        >
                                            Applications
                                        </Link>
                                    ) : (
                                        <Link
                                            href={`/seller/listings/${listing.id}/contract`}
                                            className="text-brand-green text-sm font-medium underline"
                                            aria-label={`Contract of sale for ${listing.address}`}
                                        >
                                            Contract of sale
                                        </Link>
                                    )}
                                </div>
                                {listing.portals_due && (
                                    <div
                                        className="bg-tone-blue-bg text-tone-blue-fg mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl p-3"
                                        role="status"
                                    >
                                        <p className="text-sm">
                                            HQ confirmed your extra portals:{' '}
                                            {listing.portals_due.portals.map((name, i) => (
                                                <span key={name}>
                                                    {i > 0 && ', '}
                                                    <strong>{name}</strong>
                                                </span>
                                            ))}
                                            . Your home goes there as soon as you pay.
                                        </p>
                                        <button
                                            type="button"
                                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                            onClick={() => router.post(`/seller/orders/${listing.portals_due?.order}/pay`)}
                                            aria-label={`Pay for the extra portals for ${listing.address}`}
                                        >
                                            Pay ${(listing.portals_due.total_cents / 100).toFixed(2)}
                                        </button>
                                    </div>
                                )}
                                {listing.packages && <PackagePanel listingId={listing.id} address={listing.address} data={listing.packages} />}
                                {listing.score !== undefined && (
                                    <p className="mt-2 flex items-center gap-2 text-sm">
                                        <ScoreRing score={listing.score} size="sm" />
                                        {listing.nextFix ? (
                                            <Link href={`/seller/listings/${listing.id}/edit`} className="underline">
                                                Next: {listing.nextFix.tip} (+{listing.nextFix.gain})
                                            </Link>
                                        ) : (
                                            <span>Listing Score {listing.score} of 100</span>
                                        )}
                                    </p>
                                )}
                                {listing.review?.status === 'pending' && (
                                    <p className="text-brand-muted mt-2 text-sm">
                                        Waiting for approval. We aim to reply within one business day, by{' '}
                                        {new Date(listing.review.due_at).toLocaleString('en-AU', {
                                            weekday: 'long',
                                            hour: 'numeric',
                                            minute: '2-digit',
                                        })}
                                        .
                                    </p>
                                )}
                                {listing.review?.status === 'changes_requested' && (
                                    <div className="bg-tone-orange-bg text-tone-orange-fg mt-2 rounded-xl p-3 text-sm">
                                        <p className="font-semibold">Changes needed before your listing goes live</p>
                                        <p className="mt-1 whitespace-pre-line">{listing.review.reason}</p>
                                    </div>
                                )}
                                {listing.url && (
                                    <p className="mt-2 text-sm">
                                        <a
                                            href={listing.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-brand-green inline-flex items-center gap-1 font-medium underline"
                                        >
                                            View the listing page <ExternalLink className="size-3.5" aria-hidden="true" />
                                            <span className="sr-only">(opens in a new tab)</span>
                                        </a>
                                        {' · '}
                                        <Link
                                            href={`/seller/listings/${listing.id}/edit#marketing`}
                                            className="text-brand-green font-medium underline"
                                        >
                                            Brochure, sign and social images
                                        </Link>
                                    </p>
                                )}
                                {listing.private_number && ['active', 'under_offer'].includes(listing.status) && (
                                    <div className="mt-3">
                                        <PrivateNumber listingId={listing.id} data={listing.private_number} />
                                    </div>
                                )}
                                {listing.statusOptions && (
                                    <ListingStatusControls
                                        base={`/seller/listings/${listing.id}`}
                                        options={listing.statusOptions}
                                        address={listing.address}
                                    />
                                )}
                                {listing.buyers && <BuyerDemandPanel panel={listing.buyers} base={`/seller/listings/${listing.id}`} />}
                                {['active', 'under_offer'].includes(listing.status) && (
                                    <PriceCoachCard coach={listing.coach ?? null} area="seller" listingId={listing.id} />
                                )}
                                {listing.report && <WeeklyReportCard report={listing.report} />}
                                {(listing.enquiryCount ?? 0) > 0 && (
                                    <details className="border-brand-line mt-3 rounded-xl border bg-white p-3">
                                        <summary className="flex cursor-pointer items-center gap-2 text-sm font-semibold">
                                            <Mail className="size-4" aria-hidden="true" /> {listing.enquiryCount}{' '}
                                            {listing.enquiryCount === 1 ? 'enquiry' : 'enquiries'}
                                        </summary>
                                        <Link href="/seller/inbox" className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                                            Answer in your inbox
                                        </Link>
                                        <ul className="divide-brand-line mt-2 divide-y text-sm">
                                            {listing.enquiries?.map((e) => (
                                                <li key={e.id} className="py-2">
                                                    <p className="font-medium">
                                                        {e.name}{' '}
                                                        <span className="text-brand-muted font-normal">
                                                            {new Date(e.received_at).toLocaleString('en-AU', {
                                                                day: 'numeric',
                                                                month: 'short',
                                                                hour: 'numeric',
                                                                minute: '2-digit',
                                                            })}
                                                        </span>
                                                    </p>
                                                    <p>
                                                        <a href={`mailto:${e.email}`} className="underline">
                                                            {e.email}
                                                        </a>
                                                        {e.phone && (
                                                            <>
                                                                {' · '}
                                                                <a href={`tel:${e.phone.replace(/\s/g, '')}`} className="underline">
                                                                    {e.phone}
                                                                </a>
                                                            </>
                                                        )}
                                                    </p>
                                                    {e.documents && (
                                                        <p className="text-brand-muted">Would like the contract or disclosure documents.</p>
                                                    )}
                                                    {e.message && <p className="mt-1 whitespace-pre-line">{e.message}</p>}
                                                </li>
                                            ))}
                                        </ul>
                                    </details>
                                )}
                                {listing.canSubmit && (
                                    <button
                                        type="button"
                                        className="bg-brand-ink mt-2 inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                                        onClick={() => router.post(`/seller/listings/${listing.id}/submit`, {}, { preserveScroll: true })}
                                    >
                                        {listing.review ? 'Submit again for approval' : 'Submit for approval'}
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>

            <p className="mt-4 text-sm">
                <Link href="/seller/receipts" className="text-brand-green font-medium underline">
                    Receipts and tax invoices
                </Link>
            </p>

            <p className="text-brand-muted mt-6 text-sm">
                Need a hand? Local agents can help with a price review, an open home or negotiating offers.{' '}
                <Link href="/get-help" className="text-brand-green font-medium underline">
                    Get help from an agent
                </Link>
            </p>
            {sre && (
                <div className="mt-6">
                    <SrePanel sre={sre} area="seller" />
                </div>
            )}
        </BackOfficeShell>
    );
}
