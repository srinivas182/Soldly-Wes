import { ResultsFiguresGrid, ReviewList, Stars, type PublicReview, type ResultsFigures } from '@/components/soldly/results-figures';
import StorefrontLayout from '@/layouts/storefront-layout';

interface Props {
    name: string;
    private: boolean;
    results: ResultsFigures;
    reviews: PublicReview[];
}

/** Published, verified results and reviews (Sprint 17.2). */
export default function Results({ name, private: isPrivate, results, reviews }: Props) {
    return (
        <StorefrontLayout title={`${name} results`}>
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">{name} results</h1>
                <p className="text-brand-muted mt-3 text-lg">
                    {isPrivate ? 'Homes sold privately with SoldSolo' : `Homes sold by ${name}`} in the last 12 months, worked out from the sales
                    themselves.
                </p>
                <div className="mt-8">
                    <ResultsFiguresGrid results={results} isPrivate={isPrivate} />
                </div>
            </section>
            <section className="mx-auto max-w-6xl px-4 pb-12 sm:px-6" aria-labelledby="reviews-title">
                <h2 id="reviews-title" className="flex flex-wrap items-center gap-3 text-2xl font-bold">
                    Verified reviews
                    {results.rating !== null && (
                        <span className="flex items-center gap-2 text-base font-normal">
                            <Stars rating={results.rating} /> {results.rating} from {results.reviews}
                        </span>
                    )}
                </h2>
                <p className="text-brand-muted mt-2 text-sm">
                    Only people who bought or sold a home recorded here can review. Reviews are never hidden for being negative.
                </p>
                <div className="mt-5">
                    <ReviewList reviews={reviews} replyName={name} />
                </div>
            </section>
        </StorefrontLayout>
    );
}
