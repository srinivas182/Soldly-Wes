import { Heart, Home, Search } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

interface LatestListing {
    id: string;
    address: string;
    price: string | null;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    privateSale: boolean;
}

export default function BuyerHome({ latest }: { latest: LatestListing[] }) {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <BackOfficeShell area="buyer" title="My home search">
            <PageHeader title={`Welcome back, ${firstName}`} description="Homes for sale on Soldly, newest first." />

            <SectionCard title="Newest homes">
                {latest.length === 0 ? (
                    <EmptyState icon={Search} title="No homes for sale yet">
                        Saved searches and instant alerts arrive in a later release.
                    </EmptyState>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {latest.map((listing) => (
                            <li key={listing.id} className="border-brand-line overflow-hidden rounded-xl border">
                                <div
                                    className="relative flex h-36 items-center justify-center bg-gradient-to-br from-[#b9d3c6] to-[#8fb5a3]"
                                    aria-hidden="true"
                                >
                                    <Home className="size-10 text-white/70" />
                                </div>
                                <div className="p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <p className="font-semibold">{listing.address}</p>
                                        <Heart className="text-brand-muted size-5 shrink-0" aria-hidden="true" />
                                    </div>
                                    <p className="text-brand-muted text-sm">
                                        {[
                                            listing.beds && `${listing.beds} bed`,
                                            listing.baths && `${listing.baths} bath`,
                                            listing.cars && `${listing.cars} car`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    <div className="mt-2 flex items-center justify-between gap-2">
                                        <p className="font-bold">{listing.price}</p>
                                        {listing.privateSale && <StatusBadge tone="green">Private sale</StatusBadge>}
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
