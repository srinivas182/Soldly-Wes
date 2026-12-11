import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { type PublicReview, ReviewList } from '@/components/soldly/review-list';
import StorefrontLayout from '@/layouts/storefront-layout';

interface LocalAgencyProps {
    agency: AgencyCardData;
    area: { suburbs: string[]; radius: string | null };
    full_service: string | null;
    reviews?: PublicReview[];
    ranking?: string;
}

/** A local agency's fixed-price help for private sellers. */
export default function LocalAgency({ agency, area, full_service, reviews = [], ranking }: LocalAgencyProps) {
    return (
        <StorefrontLayout title={agency.name}>
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <p className="text-brand-muted text-sm font-semibold tracking-wide uppercase">Fixed-price help from a local agency</p>
                <h1 className="mt-1 text-3xl font-bold tracking-tight">{agency.name}</h1>
                <div className="mt-6">
                    <AgencyCard agency={agency} />
                </div>
                <h2 className="mt-8 text-xl font-semibold">Where they work</h2>
                <p className="mt-2">{[area.radius, area.suburbs.join(', ')].filter(Boolean).join('. ')}</p>
                {full_service && (
                    <>
                        <h2 className="mt-8 text-xl font-semibold">If you want full service</h2>
                        <p className="mt-2">{full_service}</p>
                    </>
                )}
                <h2 className="mt-8 text-xl font-semibold">Reviews from sellers who booked</h2>
                <div className="mt-2">
                    <ReviewList reviews={reviews} agency={agency.name} />
                </div>
                {ranking && (
                    <details className="mt-8 text-sm">
                        <summary className="cursor-pointer font-medium">How SoldSolo ranks agencies</summary>
                        <p className="mt-1">{ranking}</p>
                    </details>
                )}
                <p className="text-brand-muted mt-8 text-sm">
                    Agencies don't pay SoldSolo for leads or to rank higher. SoldSolo takes a share of each job you book, which is already in the
                    price you see.
                </p>
            </section>
        </StorefrontLayout>
    );
}
