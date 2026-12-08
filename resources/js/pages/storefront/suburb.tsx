import { Link } from '@inertiajs/react';

import StorefrontLayout from '@/layouts/storefront-layout';
import { formatDollars } from '@/lib/money';

interface Median {
    price: number;
    sales: number | null;
    period_end: string;
    source: string;
    source_url: string | null;
}

interface SuburbPageProps {
    suburb: { id: number; name: string; state: string; postcode: string };
    answer: string;
    medians: { house: Median | null; unit: Median | null };
    buyers: number | null;
    threshold: number;
    guide: { name: string; answer: string; path: string } | null;
}

function MedianCard({ label, median }: { label: string; median: Median }) {
    return (
        <div className="border-brand-line rounded-2xl border bg-white p-5">
            <p className="text-brand-muted text-sm">Median {label} price</p>
            <p className="mt-1 text-3xl font-bold">{formatDollars(median.price)}</p>
            <p className="text-brand-muted mt-2 text-sm">
                {median.sales !== null ? `${median.sales} sales, ` : ''}
                to {new Date(median.period_end).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' })}. Source:{' '}
                {median.source_url ? (
                    <a href={median.source_url} className="underline" rel="noopener">
                        {median.source}
                    </a>
                ) : (
                    median.source
                )}
            </p>
        </div>
    );
}

/** "Sell privately in <suburb>": answer first, then real local numbers. */
export default function SuburbPage({ suburb, answer, medians, buyers, threshold, guide }: SuburbPageProps) {
    return (
        <StorefrontLayout title={`Sell privately in ${suburb.name}`}>
            <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">
                    Sell your home privately in {suburb.name} {suburb.state} {suburb.postcode}
                </h1>
                <p className="mt-5 text-xl leading-relaxed">{answer}</p>

                {(medians.house || medians.unit) && (
                    <section aria-labelledby="prices" className="mt-8">
                        <h2 id="prices" className="text-2xl font-semibold">
                            Prices in {suburb.name}
                        </h2>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                            {medians.house && <MedianCard label="house" median={medians.house} />}
                            {medians.unit && <MedianCard label="unit" median={medians.unit} />}
                        </div>
                    </section>
                )}

                <section aria-labelledby="buyers-title" className="mt-8">
                    <h2 id="buyers-title" className="text-2xl font-semibold">
                        Buyers looking
                    </h2>
                    <p className="mt-2">
                        {buyers !== null
                            ? `${buyers} buyers have alerts for homes in ${suburb.name}.`
                            : `Fewer than ${threshold} buyers have alerts for ${suburb.name} so far. They'll hear about your home the moment it's listed.`}
                    </p>
                </section>

                {guide && (
                    <section aria-labelledby="rules" className="mt-8">
                        <h2 id="rules" className="text-2xl font-semibold">
                            Selling privately in {guide.name}
                        </h2>
                        <p className="mt-2 leading-relaxed">{guide.answer}</p>
                        <Link href={guide.path} className="sf-text mt-2 inline-block font-semibold underline">
                            Read the {guide.name} guide
                        </Link>
                    </section>
                )}

                <div className="mt-10 flex flex-wrap gap-3">
                    <Link href="/estimate" className="sf-bg inline-flex min-h-12 items-center rounded-full px-6 font-semibold">
                        What's my home worth?
                    </Link>
                    <Link
                        href={`/buyer-alerts?suburb=${suburb.id}`}
                        className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold"
                    >
                        Buying in {suburb.name}?
                    </Link>
                </div>
            </article>
        </StorefrontLayout>
    );
}
