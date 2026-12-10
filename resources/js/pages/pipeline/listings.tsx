import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { CoachBadge } from '@/components/soldly/price-coach';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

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

/** The agency's listings, or an agent's own. */
export default function Listings({ area, listings }: { area: 'agency' | 'agent'; listings: ListingRow[] }) {
    return (
        <BackOfficeShell area={area} title={area === 'agent' ? 'My listings' : 'Listings and pipeline'}>
            {area === 'agency' && <PipelineTabs current="Listings" />}
            <PageHeader
                title={area === 'agent' ? 'My listings' : 'Listings'}
                description="Status, days on market, enquiries this week and the next inspection."
                actions={
                    area === 'agency' ? (
                        <Link
                            href="/agency/rentals/new"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-semibold"
                        >
                            New rental listing
                        </Link>
                    ) : undefined
                }
            />
            <SectionCard title={`${listings.length} ${listings.length === 1 ? 'listing' : 'listings'}`}>
                {listings.length === 0 ? (
                    <p className="text-brand-muted text-sm">No listings yet.</p>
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
                                            {area === 'agency' ? (
                                                <Link href={`/agency/listings/${l.id}/edit`} className="underline">
                                                    {l.address}
                                                </Link>
                                            ) : (
                                                l.address
                                            )}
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
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
