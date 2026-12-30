import { Link, router, useForm } from '@inertiajs/react';
import { Home } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { Pager, PrivateSellingTabs, SearchBox, when, type Paged } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface LiveListingRow {
    id: number;
    address: string;
    status: string;
    seller: string | null;
    seller_id: number | null;
    listed: string | null;
    leads: number;
    waiting: number;
    this_week: number;
    bookings: number;
    offers: number;
    url: string | null;
}

export interface PrivateListingsProps {
    listings: Paged<LiveListingRow>;
    totals: { live: number; leads: number; week: number; waiting: number };
    filters: { q: string; status: string };
    statuses: { value: string; label: string }[];
    copies: { on: boolean; email: string };
    canChange: boolean;
}

/**
 * HQ → Private selling → Live listings (Sprint 70.8): every private listing with how many buyer leads it has had,
 * how many still wait for the seller, bookings and offers, and where HQ's copy of each lead goes.
 */
export default function PrivateListings({ listings, totals, filters, statuses, copies, canChange }: PrivateListingsProps) {
    const form = useForm({ on: copies.on, email: copies.email });
    const pickStatus = (status: string) =>
        router.get('/admin/private-selling/live', { q: filters.q, status }, { preserveState: true, replace: true });
    const tiles = [
        ['Live listings', totals.live],
        ['Buyer leads', totals.leads],
        ['Leads this week', totals.week],
        ['Waiting for the seller', totals.waiting],
    ] as const;

    return (
        <BackOfficeShell area="admin" title="Live private listings">
            <PageHeader
                title="Live private listings"
                description="Every home private sellers are selling with us, with how many buyer leads each has had. Sellers answer their own leads."
            />
            <PrivateSellingTabs current="Live listings" />

            <dl className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {tiles.map(([label, n]) => (
                    <div key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                        <dt className="text-brand-muted text-sm">{label}</dt>
                        <dd className="mt-1 text-2xl font-bold">{n}</dd>
                    </div>
                ))}
            </dl>

            <section aria-labelledby="copies-title" className="border-brand-line mb-5 rounded-2xl border bg-white p-5">
                <h2 id="copies-title" className="font-bold">
                    Copies of buyer leads
                </h2>
                <p className="text-brand-muted mt-1 text-sm">
                    {copies.on ? `HQ gets a copy of every buyer lead on a private listing at ${copies.email}.` : 'Lead copies are off.'} The seller
                    always gets the lead and replies to the buyer.
                </p>
                {canChange && (
                    <form
                        className="mt-3 flex flex-wrap items-end gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put('/admin/private-selling/lead-copies', { preserveScroll: true });
                        }}
                    >
                        <label className="flex min-h-11 items-center gap-2 text-sm font-medium">
                            <input type="checkbox" checked={form.data.on} onChange={(e) => form.setData('on', e.target.checked)} className="size-5" />
                            Send HQ a copy of every lead
                        </label>
                        <label className="text-sm font-medium">
                            Send copies to
                            <input
                                type="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                className="border-brand-line mt-1 block min-h-11 w-72 rounded-xl border px-3"
                                aria-invalid={form.errors.email ? true : undefined}
                                aria-describedby={form.errors.email ? 'copies-error' : undefined}
                            />
                        </label>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                        >
                            Save
                        </button>
                        {form.errors.email && (
                            <p id="copies-error" role="alert" className="w-full text-sm text-red-700">
                                {form.errors.email}
                            </p>
                        )}
                    </form>
                )}
            </section>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <SearchBox
                    url="/admin/private-selling/live"
                    value={filters.q}
                    keep={{ status: filters.status }}
                    label="Search by street, suburb or seller"
                />
                <label className="flex items-center gap-2 text-sm">
                    <span className="font-medium">Status</span>
                    <select
                        value={filters.status}
                        onChange={(e) => pickStatus(e.target.value)}
                        className="border-brand-line min-h-11 rounded-full border bg-white px-3 text-sm"
                    >
                        <option value="">Live, under offer, sold and withdrawn</option>
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            <section aria-labelledby="listings-title" className="border-brand-line rounded-2xl border bg-white p-5">
                <h2 id="listings-title" className="text-lg font-bold">
                    {listings.total === 1 ? '1 listing' : `${listings.total} listings`}, most leads first
                </h2>
                {listings.data.length === 0 ? (
                    <EmptyState icon={Home} title={filters.q || filters.status ? 'No listings match' : 'No private listings yet'}>
                        {filters.q || filters.status ? 'Try another search, or choose every status.' : 'Approved private listings appear here.'}
                    </EmptyState>
                ) : (
                    <div className="mt-3 overflow-x-auto">
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead className="text-brand-muted">
                                <tr>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Home
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-medium">
                                        Seller
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right font-medium">
                                        Buyer leads
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right font-medium">
                                        This week
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right font-medium">
                                        Waiting
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right font-medium">
                                        Bookings
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right font-medium">
                                        Offers
                                    </th>
                                    <th scope="col" className="py-2 font-medium">
                                        <span className="sr-only">Listing page</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-brand-line divide-y">
                                {listings.data.map((l) => (
                                    <tr key={l.id}>
                                        <td className="py-3 pr-3">
                                            <span className="block font-semibold">{l.address}</span>
                                            <span className="text-brand-muted">
                                                {l.status}
                                                {l.listed ? `, listed ${when(l.listed)}` : ''}
                                            </span>
                                        </td>
                                        <td className="py-3 pr-3">
                                            {l.seller_id ? (
                                                <Link href={`/admin/private-selling/sellers/${l.seller_id}`} className="text-brand-green underline">
                                                    {l.seller}
                                                </Link>
                                            ) : (
                                                l.seller
                                            )}
                                        </td>
                                        <td className="py-3 pr-3 text-right text-base font-bold">{l.leads}</td>
                                        <td className="py-3 pr-3 text-right">{l.this_week}</td>
                                        <td className={`py-3 pr-3 text-right ${l.waiting > 0 ? 'font-semibold text-red-700' : ''}`}>{l.waiting}</td>
                                        <td className="py-3 pr-3 text-right">{l.bookings}</td>
                                        <td className="py-3 pr-3 text-right">{l.offers}</td>
                                        <td className="py-3">
                                            {l.url && (
                                                <a
                                                    href={l.url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="text-brand-green whitespace-nowrap underline"
                                                >
                                                    View page<span className="sr-only"> for {l.address} (opens in a new tab)</span>
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager page={listings} />
                {totals.waiting > 0 && (
                    <p className="text-brand-muted mt-3 text-sm">
                        Buyers waiting for a seller are on{' '}
                        <Link href="/admin/private-selling/follow-up" className="text-brand-green underline">
                            Buyer follow-up
                        </Link>
                        , where you can remind the seller.
                    </p>
                )}
            </section>
        </BackOfficeShell>
    );
}
