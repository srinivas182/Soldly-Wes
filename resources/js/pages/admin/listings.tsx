import { Link, router } from '@inertiajs/react';
import { ExternalLink, Home, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { StatusBadge, type Tone } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';

interface AdminListing {
    id: string;
    address: string;
    state: string;
    type: string;
    status: string;
    statusLabel: string;
    price: string | null;
    owner: string;
    private: boolean;
    listed_at: string | null;
    updated_at: string | null;
    publicUrl: string | null;
}

interface ListingsProps {
    filters: { q: string; status: string; owner: string; state: string };
    counts: { all: number; live: number; private: number };
    listings: { data: AdminListing[]; total: number; current_page: number; last_page: number; prev: string | null; next: string | null };
}

const statuses = [
    ['all', 'Any status'],
    ['live', 'Live or under offer'],
    ['pending_approval', 'Waiting for approval'],
    ['draft', 'Draft'],
    ['sold', 'Sold'],
    ['leased', 'Leased'],
    ['withdrawn', 'Withdrawn'],
    ['off_market', 'Off market'],
    ['archived', 'Archived'],
];
const owners = [
    ['all', 'Agencies and private sellers'],
    ['agency', 'Agencies'],
    ['private', 'Private sellers'],
];
const states = ['all', 'NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];

const tone = (status: string): Tone =>
    (({ active: 'green', under_offer: 'blue', pending_approval: 'orange', sold: 'purple', leased: 'purple', draft: 'gray' })[status] as Tone) ??
    'gray';

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : null);

const select = 'border-brand-line min-h-11 rounded-xl border bg-white px-3 text-sm';

/** Every listing on SoldSolo, agencies and private sellers (Sprint 21.1). */
export default function AdminListings({ filters, counts, listings }: ListingsProps) {
    const [q, setQ] = useState(filters.q);
    const apply = (changes: Partial<ListingsProps['filters']>) =>
        router.get('/admin/listings', { ...filters, q, ...changes }, { preserveState: true, preserveScroll: true, replace: true });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply({ q });
    };

    return (
        <BackOfficeShell area="admin" title="Listings">
            <PageHeader
                title="Listings"
                description={`${plural(counts.all, 'listing')} · ${counts.live} live · ${counts.private} from private sellers. Approve in Approvals; act on problems in Trust & safety.`}
            />
            <form onSubmit={submit} role="search" className="mb-5 flex flex-wrap items-end gap-2">
                <label className="min-w-64 flex-1 text-sm font-medium">
                    Search
                    <span className="relative mt-1 block">
                        <Search className="text-brand-muted pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Address, suburb, postcode or listing code"
                            className="border-brand-line min-h-11 w-full rounded-xl border bg-white pr-3 pl-9 text-sm"
                        />
                    </span>
                </label>
                <label className="text-sm font-medium">
                    Status
                    <select className={`${select} mt-1 block`} value={filters.status} onChange={(e) => apply({ status: e.target.value })}>
                        {statuses.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    Listed by
                    <select className={`${select} mt-1 block`} value={filters.owner} onChange={(e) => apply({ owner: e.target.value })}>
                        {owners.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    State
                    <select className={`${select} mt-1 block`} value={filters.state} onChange={(e) => apply({ state: e.target.value })}>
                        {states.map((s) => (
                            <option key={s} value={s}>
                                {s === 'all' ? 'All states' : s}
                            </option>
                        ))}
                    </select>
                </label>
                <button type="submit" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white">
                    Search
                </button>
            </form>

            {listings.data.length === 0 ? (
                <EmptyState icon={Home} title="No listings match">
                    Try fewer words or another filter.
                </EmptyState>
            ) : (
                <div className="border-brand-line overflow-x-auto rounded-2xl border bg-white">
                    <table className="w-full min-w-[760px] text-left text-sm">
                        <caption className="sr-only">Listings, newest first</caption>
                        <thead className="text-brand-muted border-brand-line border-b text-xs uppercase">
                            <tr>
                                <th scope="col" className="px-4 py-3 font-semibold">
                                    Property
                                </th>
                                <th scope="col" className="px-4 py-3 font-semibold">
                                    Listed by
                                </th>
                                <th scope="col" className="px-4 py-3 font-semibold">
                                    Status
                                </th>
                                <th scope="col" className="px-4 py-3 font-semibold">
                                    Listed
                                </th>
                                <th scope="col" className="px-4 py-3 font-semibold">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-brand-line divide-y">
                            {listings.data.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-4 py-3">
                                        <p className="font-semibold">{l.address}</p>
                                        <p className="text-brand-muted text-xs">
                                            {[l.type === 'rental' ? 'Rental' : 'Sale', l.price, l.id].filter(Boolean).join(' · ')}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">{l.owner}</td>
                                    <td className="px-4 py-3">
                                        <StatusBadge tone={tone(l.status)}>{l.statusLabel}</StatusBadge>
                                    </td>
                                    <td className="text-brand-muted px-4 py-3">{date(l.listed_at) ?? 'Not yet'}</td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap">
                                        {l.publicUrl && (
                                            <a
                                                href={l.publicUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="text-brand-green inline-flex min-h-11 items-center gap-1 px-2 font-medium underline"
                                            >
                                                View <ExternalLink className="size-3.5" aria-hidden="true" />
                                                <span className="sr-only"> {l.address} (opens in a new tab)</span>
                                            </a>
                                        )}
                                        {l.private && (
                                            <Link
                                                href={`/admin/listings/${l.id}/edit`}
                                                className="inline-flex min-h-11 items-center px-2 font-medium underline"
                                            >
                                                Open in Listing Studio<span className="sr-only"> for {l.address}</span>
                                            </Link>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {listings.last_page > 1 && (
                <nav aria-label="Pages" className="mt-4 flex items-center justify-between text-sm">
                    {listings.prev ? (
                        <Link href={listings.prev} className="underline">
                            Newer
                        </Link>
                    ) : (
                        <span />
                    )}
                    <span className="text-brand-muted">
                        Page {listings.current_page} of {listings.last_page} · {listings.total} found
                    </span>
                    {listings.next ? (
                        <Link href={listings.next} className="underline">
                            Older
                        </Link>
                    ) : (
                        <span />
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}
