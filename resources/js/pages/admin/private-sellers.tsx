import { Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { Pager, PrivateSellingTabs, SearchBox, when, type Paged } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';

export interface SellerRow {
    id: number;
    name: string;
    email: string;
    listings: number;
    leads?: number;
    latest: { address: string; status: string; package: string | null } | null;
    paid_cents: number;
    agency: string | null;
    joined: string | null;
}

export interface PrivateSellersProps {
    sellers: Paged<SellerRow>;
    filters: { q: string; stage: string };
    stages: { value: string; label: string }[];
}

/** HQ → Private selling → Sellers (Sprint 69.6): every home owner selling with us directly. */
export default function PrivateSellers({ sellers, filters, stages }: PrivateSellersProps) {
    const pickStage = (stage: string) =>
        router.get('/admin/private-selling/sellers', { q: filters.q, stage }, { preserveState: true, replace: true });

    return (
        <BackOfficeShell area="admin" title="Private sellers">
            <PageHeader
                title="Private sellers"
                description="Every home owner selling with us directly. Open a seller to see their whole story on one page."
            />
            <PrivateSellingTabs current="Sellers" />

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <SearchBox url="/admin/private-selling/sellers" value={filters.q} keep={{ stage: filters.stage }} label="Search by name or email" />
                <label className="flex items-center gap-2 text-sm">
                    <span className="font-medium">Listing stage</span>
                    <select
                        value={filters.stage}
                        onChange={(e) => pickStage(e.target.value)}
                        className="border-brand-line min-h-11 rounded-full border bg-white px-3 text-sm"
                    >
                        <option value="">Any stage</option>
                        {stages.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            <section aria-labelledby="sellers-title" className="border-brand-line rounded-2xl border bg-white p-5">
                <h2 id="sellers-title" className="text-lg font-bold">
                    {sellers.total === 1 ? '1 seller' : `${sellers.total} sellers`}
                </h2>
                {sellers.data.length === 0 ? (
                    <EmptyState icon={Users} title={filters.q || filters.stage ? 'No sellers match' : 'No private sellers yet'}>
                        {filters.q || filters.stage
                            ? 'Try another name, or choose Any stage.'
                            : 'When a home owner starts a listing with us, they appear here.'}
                    </EmptyState>
                ) : (
                    <ul className="divide-brand-line mt-2 divide-y">
                        {sellers.data.map((s) => (
                            <li key={s.id}>
                                <Link
                                    href={`/admin/private-selling/sellers/${s.id}`}
                                    className="hover:bg-brand-mint/40 -mx-2 flex flex-wrap items-center gap-x-6 gap-y-1 rounded-xl px-2 py-3"
                                >
                                    <span className="min-w-48 flex-1">
                                        <span className="block font-semibold">{s.name}</span>
                                        <span className="text-brand-muted block text-sm break-all">{s.email}</span>
                                    </span>
                                    <span className="min-w-56 flex-1 text-sm">
                                        {s.latest ? (
                                            <>
                                                <span className="block">{s.latest.address}</span>
                                                <span className="text-brand-muted block">
                                                    {s.latest.status}
                                                    {s.latest.package ? `, ${s.latest.package}` : ''}
                                                    {s.listings > 1 ? `, ${s.listings} listings` : ''}
                                                </span>
                                            </>
                                        ) : null}
                                    </span>
                                    <span className="w-24 text-sm">
                                        <span className="text-brand-muted block">Buyer leads</span>
                                        <span className="font-semibold">{s.leads ?? 0}</span>
                                    </span>
                                    <span className="w-28 text-sm">
                                        <span className="text-brand-muted block">Paid</span>
                                        <span className="font-semibold">{formatPrice(s.paid_cents)}</span>
                                    </span>
                                    <span className="w-40 text-sm">
                                        <span className="text-brand-muted block">Agent</span>
                                        <span>{s.agency ?? 'None'}</span>
                                    </span>
                                    <span className="text-brand-muted w-28 text-sm">Joined {when(s.joined)}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pager page={sellers} />
            </section>
        </BackOfficeShell>
    );
}
