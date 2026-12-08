import { Link, router } from '@inertiajs/react';
import { Home, Sparkles } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { ScoreRing } from '@/components/soldly/listing-score';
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
    package: string | null;
    review: { status: string; label: string; reason: string | null; due_at: string } | null;
    canSubmit: boolean;
    score?: number;
    nextFix?: { tip: string; gain: number } | null;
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
                            <li key={listing.id} className="py-3">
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
                                </div>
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
                <Link href="/buyer" className="text-brand-green font-medium underline">
                    Browse homes for sale
                </Link>
            </p>
        </BackOfficeShell>
    );
}
