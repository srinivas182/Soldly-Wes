import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { CoachBadge } from '@/components/soldly/price-coach';
import { SectionCard } from '@/components/soldly/section-card';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import BackOfficeShell from '@/layouts/back-office-shell';

const NO_LISTING_PERMISSION = "You don't have permission to start a new listing. Please ask your agency principal.";

/** Assistants see the button greyed out, with the reason on hover, focus or tap (QA round 4, J5-07). */
function NotAllowedButton() {
    const [shown, setShown] = useState(false);
    return (
        <TooltipProvider delayDuration={100}>
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        aria-disabled="true"
                        aria-describedby="no-listing-permission"
                        onClick={() => setShown(true)}
                        className="bg-brand-ink/40 inline-flex min-h-10 cursor-not-allowed items-center rounded-full px-4 text-sm font-semibold text-white"
                    >
                        New listing for sale
                    </button>
                </TooltipTrigger>
                <TooltipContent>{NO_LISTING_PERMISSION}</TooltipContent>
            </Tooltip>
            <span id="no-listing-permission" role="status" className={shown ? 'text-brand-muted w-full text-sm' : 'sr-only'}>
                {NO_LISTING_PERMISSION}
            </span>
        </TooltipProvider>
    );
}

interface ListingRow {
    id: string;
    address: string;
    status: string;
    agent: string | null;
    price: string | null;
    days: number | null;
    enquiries: number;
    next_inspection: string | null;
    rental?: boolean;
    applications?: number | null;
    coach: {
        recommendation: 'answer_offers' | 'hold' | 'review_price' | 'refresh_listing' | 'add_inspections' | 'get_help';
        label: string;
        headline: string;
        reasons: string[];
    } | null;
}

interface SellerRow {
    id: string;
    address: string;
    seller: string;
    package: string | null;
    status: string;
    waiting: boolean;
    days: number | null;
    enquiries: number;
    url: string | null;
}

/** The agency's listings, or an agent's own; for the agency, also private sellers on its storefront. */
export default function Listings({
    area,
    listings,
    sellers = [],
    canStartListing = true,
}: {
    area: 'agency' | 'agent';
    listings: ListingRow[];
    sellers?: SellerRow[];
    canStartListing?: boolean;
}) {
    return (
        <BackOfficeShell area={area} title={area === 'agent' ? 'My listings' : 'Listings and pipeline'}>
            {area === 'agency' && <PipelineTabs current="Listings" />}
            <PageHeader
                title={area === 'agent' ? 'My listings' : 'Listings'}
                description="Status, days on market, enquiries this week and the next inspection."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {area === 'agency' && (
                            <Link
                                href="/agency/rentals/new"
                                className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-semibold"
                            >
                                New rental listing
                            </Link>
                        )}
                        {/* Start a sale listing in the back office (Sprint 48.25). */}
                        {canStartListing ? (
                            <Link
                                href={`/${area}/listings/new`}
                                className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                            >
                                New listing for sale
                            </Link>
                        ) : (
                            <NotAllowedButton />
                        )}
                    </div>
                }
            />
            <SectionCard title={`${listings.length} ${listings.length === 1 ? 'listing' : 'listings'}`}>
                {listings.length === 0 ? (
                    <p className="text-brand-muted text-sm">
                        No listings yet.
                        {canStartListing && (
                            <>
                                {' '}
                                <Link href={`/${area}/listings/new`} className="text-brand-green font-semibold underline underline-offset-4">
                                    Start your first listing
                                </Link>
                                .
                            </>
                        )}
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="py-1">Property</th>
                                    <th>Status</th>
                                    {area === 'agency' && <th>Agent</th>}
                                    <th>Days</th>
                                    <th>Enquiries this week</th>
                                    <th>Next inspection</th>
                                    <th>Coach</th>
                                    <th>
                                        <span className="sr-only">Phone line</span>
                                    </th>
                                    <th>
                                        <span className="sr-only">Vendor report</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {listings.map((l) => (
                                    <tr key={l.id} className="border-brand-line border-t">
                                        <td className="py-2">
                                            <Link href={`/${area}/listings/${l.id}/edit`} className="underline">
                                                {l.address}
                                            </Link>
                                            {l.price && <span className="text-brand-muted block text-xs">{l.price}</span>}
                                        </td>
                                        <td>{l.status}</td>
                                        {area === 'agency' && <td>{l.agent ?? 'Not set'}</td>}
                                        <td>{l.days ?? 'Not listed'}</td>
                                        <td>{l.enquiries}</td>
                                        <td>{l.next_inspection ?? 'None booked'}</td>
                                        <td>
                                            <CoachBadge coach={l.coach} />
                                        </td>
                                        <td>
                                            {l.rental ? (
                                                <Link href={`/${area}/listings/${l.id}/applications`} className="underline">
                                                    Applications ({l.applications ?? 0})
                                                </Link>
                                            ) : (
                                                <Link href={`/${area}/listings/${l.id}/phone-line`} className="underline">
                                                    Phone line
                                                </Link>
                                            )}
                                        </td>
                                        <td>
                                            <Link href={`/${area}/listings/${l.id}/vendor-report`} className="underline">
                                                Vendor report
                                            </Link>
                                            {!l.rental && (
                                                <button
                                                    type="button"
                                                    className="ml-3 underline"
                                                    onClick={() => router.post(`/${area}/ads`, { listing: l.id })}
                                                >
                                                    Promote
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
            {area === 'agency' && <StorefrontSellers sellers={sellers} />}
        </BackOfficeShell>
    );
}

/** Private sellers' listings on the agency's storefront (AO-01): sellers manage them; the agency approves them. */
function StorefrontSellers({ sellers }: { sellers: SellerRow[] }) {
    return (
        <div className="mt-5">
            <SectionCard title={`Private sellers on your storefront: ${sellers.length} ${sellers.length === 1 ? 'listing' : 'listings'}`}>
                <p className="text-brand-muted mb-3 text-sm">
                    Sellers manage these listings and answer their own buyers. You approve them before they go live, and they go to the portals under
                    your agency.
                </p>
                {sellers.length === 0 ? (
                    <p className="text-brand-muted text-sm">No private sellers on your storefront yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="py-1">Property</th>
                                    <th>Seller</th>
                                    <th>Package</th>
                                    <th>Status</th>
                                    <th>Days</th>
                                    <th>Enquiries this week</th>
                                    <th>
                                        <span className="sr-only">Open</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {sellers.map((l) => (
                                    <tr key={l.id} className="border-brand-line border-t">
                                        <td className="py-2">{l.address}</td>
                                        <td>{l.seller}</td>
                                        <td>{l.package ?? 'None'}</td>
                                        <td>{l.status}</td>
                                        <td>{l.days ?? 'Not listed'}</td>
                                        <td>{l.enquiries}</td>
                                        <td>
                                            {l.waiting ? (
                                                <Link href="/agency/approvals" className="underline">
                                                    Review in Approvals
                                                </Link>
                                            ) : l.url ? (
                                                <a href={l.url} target="_blank" rel="noopener noreferrer" className="underline">
                                                    View listing<span className="sr-only"> (opens in a new tab)</span>
                                                </a>
                                            ) : null}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
        </div>
    );
}
