import { PortalPriceTools, type PortalPriceSuggestion, type PriceablePortal } from '@/components/soldly/portal-price-tools';
import { Link, usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { Pager, PrivateSellingTabs, when, type Paged } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import { PortalPriceTable, type PortalPriceRow } from '@/components/soldly/portal-price-table';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface PortalFailure {
    id: number;
    portal: string;
    error: string | null;
    problems: { message: string; fix: string | null }[];
    attempts: number;
    sent: string | null;
    listing: { public_id: string; address: string } | null;
    seller: { id: number; name: string } | null;
}

/** HQ → Private selling → Portal publishing (Sprint 69.7): private listings a portal turned down, and how to fix them. */
export default function PrivatePortalFailures({
    failures,
    prices = [],
    priceable = [],
    packages = [],
    gst_percent = 10,
    suggestions = [],
}: {
    failures: Paged<PortalFailure>;
    prices?: PortalPriceRow[];
    priceable?: PriceablePortal[];
    suggestions?: PortalPriceSuggestion[];
    packages?: { slug: string; name: string }[];
    gst_percent?: number;
}) {
    const superAdmin = usePage<SharedData>().props.auth?.isSuperAdmin === true;
    return (
        <BackOfficeShell area="admin" title="Portal publishing">
            <PageHeader
                title="Portal publishing"
                description="Private listings that realestate.com.au or Domain turned down. HQ's portal accounts publish them, so HQ fixes them."
            />
            <PrivateSellingTabs current="Portal publishing" />
            {priceable.length > 0 && (
                <div className="mb-6">
                    {/* Sprint 75.3: spreadsheet upload and the AI check (super admins); the table remounts with saved prices. */}
                    {superAdmin && (
                        <div className="mb-6">
                            <PortalPriceTools prices={prices} priceable={priceable} suggestions={suggestions} />
                        </div>
                    )}
                    <PortalPriceTable
                        key={JSON.stringify(prices)}
                        prices={prices}
                        priceable={priceable}
                        packages={packages}
                        gstPercent={gst_percent}
                        canEdit={superAdmin}
                    />
                </div>
            )}

            {failures.data.length === 0 ? (
                <div className="border-brand-line rounded-2xl border bg-white">
                    <EmptyState icon={CheckCircle2} title="Nothing turned down">
                        Every private listing sent to a portal was accepted.
                    </EmptyState>
                </div>
            ) : (
                <ul className="space-y-3">
                    {failures.data.map((f) => (
                        <li key={f.id} className="rounded-2xl border border-red-300 bg-white p-5">
                            <h2 className="text-lg font-bold">
                                {f.portal} turned down {f.listing?.address ?? 'a listing'}
                            </h2>
                            <p className="text-brand-muted text-sm">
                                {f.sent ? `Last sent ${when(f.sent)}. ` : ''}
                                {f.attempts === 1 ? 'Tried once.' : `Tried ${f.attempts} times.`}
                                {f.seller && (
                                    <>
                                        {' '}
                                        Seller:{' '}
                                        <Link href={`/admin/private-selling/sellers/${f.seller.id}`} className="underline">
                                            {f.seller.name}
                                        </Link>
                                        .
                                    </>
                                )}
                            </p>
                            {f.problems.length > 0 ? (
                                <ul className="mt-3 space-y-2">
                                    {f.problems.map((p, i) => (
                                        <li key={i} className="rounded-xl bg-red-50 p-3 text-sm">
                                            <span className="font-semibold text-red-900">{p.message}</span>
                                            {p.fix && <span className="block">How to fix: {p.fix}</span>}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                f.error && <p className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-900">{f.error}</p>
                            )}
                            {f.listing && (
                                <Link
                                    href={`/admin/listings?q=${f.listing.public_id}`}
                                    className="bg-brand-ink mt-4 inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                                >
                                    Open the listing
                                </Link>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Pager page={failures} />
            <p className="text-brand-muted mt-6 text-sm">
                HQ&rsquo;s portal accounts and how listings are sent are in{' '}
                <Link href="/admin/storefront/portals" className="underline">
                    Portals
                </Link>
                .
            </p>
        </BackOfficeShell>
    );
}
