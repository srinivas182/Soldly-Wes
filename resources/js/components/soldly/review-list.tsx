import { Star } from 'lucide-react';
import { type ReactNode } from 'react';

export interface PublicReview {
    id: number;
    stars: number;
    text: string | null;
    by: string;
    task: string;
    suburb: string | null;
    date: string;
    reply: string | null;
}

/** Verified Get Help reviews: stars, words, the task and suburb, and the agency's one reply. */
export function ReviewList({ reviews, agency, actions }: { reviews: PublicReview[]; agency: string; actions?: (review: PublicReview) => ReactNode }) {
    if (reviews.length === 0) {
        return <p className="text-brand-muted text-sm">No reviews yet.</p>;
    }

    return (
        <ul className="grid gap-3">
            {reviews.map((r) => (
                <li key={r.id} className="border-brand-line rounded-xl border bg-white p-4 text-sm">
                    <p className="flex items-center gap-1" aria-label={`${r.stars} out of 5 stars`}>
                        {Array.from({ length: 5 }, (_, i) => (
                            <Star key={i} className={`size-4 ${i < r.stars ? 'fill-current text-amber-500' : 'text-brand-line'}`} aria-hidden />
                        ))}
                    </p>
                    {r.text && <p className="mt-1">{r.text}</p>}
                    <p className="text-brand-muted mt-1 text-xs">
                        {r.by} · {r.task}
                        {r.suburb ? ` in ${r.suburb}` : ''} · {r.date} · verified booking
                    </p>
                    {r.reply && (
                        <p className="bg-brand-mint mt-2 rounded-lg p-2">
                            <span className="font-semibold">{agency} replied:</span> {r.reply}
                        </p>
                    )}
                    {actions?.(r)}
                </li>
            ))}
        </ul>
    );
}
