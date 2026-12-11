import { Star } from 'lucide-react';

import { formatCents } from '@/lib/money';

export interface ResultsFigures {
    ready: boolean;
    needed: number;
    count: number;
    from: string;
    to: string;
    median_days: number | null;
    days_count: number;
    price_vs_guide: number | null;
    guide_count: number;
    on_time: number | null;
    on_time_count: number;
    expected_days: number;
    saved_total_cents: number | null;
    saved_median_cents: number | null;
    saved_count: number;
    rating: number | null;
    reviews: number;
    commission_rate: number;
}

export interface PublicReview {
    id: number;
    rating: number;
    text: string | null;
    name: string;
    role: string;
    suburb: string | null;
    at: string | null;
    reply: string | null;
    replied_at: string | null;
    verified: boolean;
}

const month = (iso: string) => new Date(iso).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' });

/** Stars as text for screen readers, drawn for everyone else. */
export function Stars({ rating, className = 'size-4' }: { rating: number; className?: string }) {
    return (
        <span className="inline-flex items-center" role="img" aria-label={`${rating} out of 5 stars`}>
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={`${className} ${n <= Math.round(rating) ? 'fill-amber-400 text-amber-400' : 'text-brand-line'}`}
                    aria-hidden="true"
                />
            ))}
        </span>
    );
}

/** Verified figures (Sprint 17.2). Each says how many sales it's based on. */
export function ResultsFiguresGrid({ results, isPrivate }: { results: ResultsFigures; isPrivate: boolean }) {
    if (!results.ready) {
        return (
            <p className="bg-brand-cream rounded-xl p-4">
                Results are published once there are {results.needed} sales recorded with us. So far: {results.count}.
            </p>
        );
    }
    const tiles = [
        results.median_days !== null && { value: `${results.median_days} days`, label: 'Median time to sell', base: results.days_count },
        results.price_vs_guide !== null && {
            value: `${results.price_vs_guide}%`,
            label: 'Sale price against the first price guide (median)',
            base: results.guide_count,
        },
        results.on_time !== null && { value: `${results.on_time}%`, label: `Sold within ${results.expected_days} days`, base: results.on_time_count },
        isPrivate &&
            results.saved_median_cents !== null && {
                value: formatCents(results.saved_median_cents),
                label: `Typical saving against ${(results.commission_rate * 100).toFixed(1)}% commission plus marketing`,
                base: results.saved_count,
            },
    ].filter(Boolean) as { value: string; label: string; base: number }[];

    return (
        <>
            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {tiles.map((t) => (
                    <div key={t.label} className="border-brand-line rounded-2xl border bg-white p-5">
                        <dt className="text-brand-muted text-sm">{t.label}</dt>
                        <dd className="mt-1 text-3xl font-bold">{t.value}</dd>
                        <dd className="text-brand-muted mt-1 text-xs">
                            From {t.base} {t.base === 1 ? 'sale' : 'sales'}
                        </dd>
                    </div>
                ))}
            </dl>
            <p className="text-brand-muted mt-3 text-sm">
                Worked out by SoldSolo from {results.count} sales recorded with us, {month(results.from)} to {month(results.to)}. Not self-reported.
            </p>
        </>
    );
}

export function ReviewList({ reviews, replyName }: { reviews: PublicReview[]; replyName: string }) {
    if (reviews.length === 0) {
        return <p className="text-brand-muted">No reviews yet. Sellers and buyers are asked after settlement.</p>;
    }

    return (
        <ul className="space-y-4">
            {reviews.map((r) => (
                <li key={r.id} className="border-brand-line rounded-2xl border bg-white p-5">
                    <div className="flex flex-wrap items-center gap-2">
                        <Stars rating={r.rating} />
                        <span className="font-semibold">{r.name}</span>
                        <span className="text-brand-muted text-sm">
                            {r.role}
                            {r.suburb ? `, ${r.suburb}` : ''}
                        </span>
                        <span className="bg-tone-green-bg text-tone-green-fg rounded-full px-2 py-0.5 text-xs font-medium">Verified sale</span>
                    </div>
                    {r.text && <p className="mt-2 whitespace-pre-line">{r.text}</p>}
                    {r.reply && (
                        <div className="bg-brand-cream mt-3 rounded-xl p-3 text-sm">
                            <p className="font-medium">Reply from {replyName}</p>
                            <p className="mt-1 whitespace-pre-line">{r.reply}</p>
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
