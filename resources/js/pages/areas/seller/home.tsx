import { Link } from '@inertiajs/react';
import { Home, Sparkles } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Checklist, SetupChecklist } from '@/components/soldly/setup-checklist';
import { listingStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface SellerListing {
    id: string;
    address: string;
    status: string;
    statusLabel: string;
    price: string | null;
    beds: number | null;
    baths: number | null;
    cars: number | null;
}

export default function SellerHome({ listings, checklist }: { listings: SellerListing[]; checklist: Checklist }) {
    return (
        <BackOfficeShell area="seller" title="My sale">
            <PageHeader title="My sale" description="Everything about selling your home, in one place." />
            <SetupChecklist checklist={checklist} title="Get ready to sell" />

            <SectionCard title="Your listings">
                {listings.length === 0 ? (
                    <EmptyState
                        icon={Sparkles}
                        title="Start your private sale"
                        action={<span className="text-brand-muted text-sm">The Listing Studio opens in the next release.</span>}
                    >
                        Get a free price estimate and see how many buyers are already looking for a home like yours.
                    </EmptyState>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {listings.map((listing) => (
                            <li key={listing.id} className="flex flex-wrap items-center gap-4 py-3">
                                <span
                                    className="bg-brand-mint text-brand-green inline-flex size-11 items-center justify-center rounded-lg"
                                    aria-hidden="true"
                                >
                                    <Home className="size-5" />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">{listing.address}</p>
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
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>

            <p className="text-brand-muted mt-6 text-sm">
                Need a hand? Local agents can help with a price review, an open home or negotiating offers.{' '}
                <Link href="/buyer" className="text-brand-green font-medium underline">
                    Browse homes for sale
                </Link>
            </p>
        </BackOfficeShell>
    );
}
