import { Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { CoachBadge } from '@/components/soldly/price-coach';
import { SectionCard } from '@/components/soldly/section-card';
import { buttonPrimary, FilterTabs, button as outline, Pill, StatStrip, Toolbar, type PillTone } from '@/components/soldly/workspace';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import BackOfficeShell from '@/layouts/back-office-shell';

function statusTone(status: string): PillTone {
    const s = status.toLowerCase();
    if (s.includes('sold') || s.includes('leased')) return 'grey';
    if (s.includes('draft') || s.includes('review') || s.includes('waiting')) return 'amber';
    if (s.includes('offer') || s.includes('contract')) return 'seller';
    if (s.includes('withdrawn') || s.includes('off')) return 'red';
    return 'green';
}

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
    // Sprint 57.2 (owner, 23 Dec 2026): numbers, status tabs and search above one tidy table.
    const [tab, setTab] = useState('all');
    const [q, setQ] = useState('');
    const statuses = useMemo(() => [...new Set(listings.map((l) => l.status))], [listings]);
    const tabs = [
        { key: 'all', label: 'All', count: listings.length },
        ...statuses.map((st) => ({ key: st, label: st, count: listings.filter((l) => l.status === st).length })),
        ...(listings.some((l) => l.rental) ? [{ key: 'rentals', label: 'Rentals', count: listings.filter((l) => l.rental).length }] : []),
    ];
    const needAttention = listings.filter((l) => l.coach && l.coach.recommendation !== 'hold');
    const shown = listings.filter(
        (l) =>
            (tab === 'all' || (tab === 'rentals' ? l.rental : l.status === tab)) &&
            (q.trim() === '' || `${l.address} ${l.agent ?? ''}`.toLowerCase().includes(q.trim().toLowerCase())),
    );
    return (
        <BackOfficeShell area={area} title={area === 'agent' ? 'My listings' : 'Listings and pipeline'}>
            {area === 'agency' && <PipelineTabs current="Listings" />}
            <PageHeader
                title={area === 'agent' ? 'My listings' : 'Listings'}
                description="Status, days on market, enquiries this week and the next inspection."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {area === 'agency' && (
                            <Link href="/agency/rentals/new" className={outline}>
                                New rental listing
                            </Link>
                        )}
                        {/* Start a sale listing in the back office (Sprint 48.25). */}
                        {canStartListing ? (
                            <Link href={`/${area}/listings/new`} className={buttonPrimary}>
                                New listing for sale
                            </Link>
                        ) : (
                            <NotAllowedButton />
                        )}
                    </div>
                }
            />
            <StatStrip
                stats={[
                    { label: 'Listings', value: listings.length },
                    { label: 'Enquiries this week', value: listings.reduce((n, l) => n + l.enquiries, 0) },
                    { label: 'With an inspection booked', value: listings.filter((l) => l.next_inspection).length },
                    {
                        label: 'Need attention',
                        value: needAttention.length,
                        tone: needAttention.length > 0 ? 'alert' : 'normal',
                    },
                ]}
            />
            <Toolbar
                end={
                    <label className="text-sm">
                        <span className="sr-only">Search listings</span>
                        <input
                            type="search"
                            className="border-brand-line min-h-9 w-64 rounded-xl border bg-white px-3 text-sm"
                            placeholder="Search address or agent"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                        />
                    </label>
                }
            >
                <FilterTabs<string> label="Status" value={tab} onChange={setTab} tabs={tabs} />
            </Toolbar>
            <div className="border-brand-line relative overflow-x-auto rounded-2xl border bg-white">
                {listings.length === 0 ? (
                    <p className="text-brand-muted p-6 text-sm">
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
                ) : shown.length === 0 ? (
                    <p className="text-brand-muted p-6 text-sm">Nothing matches. Try All.</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-brand-muted text-xs">
                                <th className="px-4 py-2.5 font-medium">Property</th>
                                <th className="font-medium">Status</th>
                                {area === 'agency' && <th className="font-medium">Agent</th>}
                                <th className="font-medium">Days</th>
                                <th className="font-medium">Enquiries this week</th>
                                <th className="font-medium">Next inspection</th>
                                <th className="font-medium">Coach</th>
                                <th className="px-4 font-medium">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.map((l) => (
                                <tr key={l.id} className="border-brand-line hover:bg-brand-cream border-t">
                                    <td className="px-4 py-3">
                                        <Link href={`/${area}/listings/${l.id}/edit`} className="font-semibold hover:underline">
                                            {l.address}
                                        </Link>
                                        {l.price && <span className="text-brand-muted block text-xs">{l.price}</span>}
                                    </td>
                                    <td className="pr-3 whitespace-nowrap">
                                        <Pill tone={statusTone(l.status)}>{l.status}</Pill>
                                    </td>
                                    {area === 'agency' && (
                                        <td className="pr-3 whitespace-nowrap">{l.agent ?? <span className="text-brand-muted">Not set</span>}</td>
                                    )}
                                    <td>{l.days ?? <span className="text-brand-muted">Not listed</span>}</td>
                                    <td>{l.enquiries}</td>
                                    <td>{l.next_inspection ?? <span className="text-brand-muted">None booked</span>}</td>
                                    <td>
                                        <CoachBadge coach={l.coach} />
                                    </td>
                                    <td className="px-4 py-2">
                                        <div className="flex justify-end gap-1.5 text-xs whitespace-nowrap">
                                            <Link href={`/${area}/listings/${l.id}/vendor-report`} className={`${outline} min-h-8 px-2.5 text-xs`}>
                                                Vendor report
                                            </Link>
                                            {l.rental ? (
                                                <Link href={`/${area}/listings/${l.id}/applications`} className={`${outline} min-h-8 px-2.5 text-xs`}>
                                                    Applications ({l.applications ?? 0})
                                                </Link>
                                            ) : (
                                                <>
                                                    <Link
                                                        href={`/${area}/listings/${l.id}/phone-line`}
                                                        className={`${outline} min-h-8 px-2.5 text-xs`}
                                                    >
                                                        Phone line
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        className={`${outline} min-h-8 px-2.5 text-xs`}
                                                        onClick={() => router.post(`/${area}/ads`, { listing: l.id })}
                                                    >
                                                        Promote
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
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
