import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { ScoreRing } from '@/components/soldly/listing-score';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface StudioListing {
    id: string;
    address: string;
    status: string;
    statusLabel: string;
    score: number;
    editable: boolean;
}

/** Listing Studio: choose a listing to work on, or start one (Sprint 21.1). */
export default function SellerStudio({ listings, estimateUrl }: { listings: StudioListing[]; estimateUrl: string | null }) {
    return (
        <BackOfficeShell area="seller" title="Listing Studio">
            <PageHeader title="Listing Studio" description="Photos, wording, price and documents for your listing, step by step." />
            <SectionCard title="Your listings">
                {!listings.some((l) => l.editable) ? (
                    <EmptyState
                        icon={Sparkles}
                        title={listings.length === 0 ? 'Start with a free price estimate' : 'Selling another home?'}
                        action={
                            estimateUrl ? (
                                <a
                                    href={estimateUrl}
                                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                >
                                    Get my free estimate
                                </a>
                            ) : undefined
                        }
                    >
                        Tell us about your home and we will set up your listing from it, ready to add photos and wording.
                    </EmptyState>
                ) : null}
                {listings.length > 0 && (
                    <ul className="divide-brand-line divide-y">
                        {listings.map((l) => (
                            <li key={l.id} className="flex flex-wrap items-center gap-4 py-3">
                                <ScoreRing score={l.score} size="sm" />
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">{l.address}</p>
                                    <StatusBadge tone={l.editable ? 'green' : 'gray'}>{l.statusLabel}</StatusBadge>
                                </div>
                                {l.editable ? (
                                    <Link
                                        href={`/seller/listings/${l.id}/edit`}
                                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                                    >
                                        Open in Listing Studio
                                    </Link>
                                ) : (
                                    <span className="text-brand-muted text-sm">Finished, so it cannot be changed</span>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
