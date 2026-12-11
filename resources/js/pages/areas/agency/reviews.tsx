import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type PublicReview, type ResultsFigures, ResultsFiguresGrid, Stars } from '@/components/soldly/results-figures';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Row = PublicReview & { status: 'live' | 'removed'; reported: boolean; removed_reason: string | null };

function ReviewRow({ review }: { review: Row }) {
    const [mode, setMode] = useState<'reply' | 'report' | null>(null);
    const reply = useForm({ reply: review.reply ?? '' });
    const report = useForm({ reason: '' });

    return (
        <li className="border-brand-line rounded-2xl border bg-white p-5">
            <div className="flex flex-wrap items-center gap-2">
                <Stars rating={review.rating} />
                <span className="font-semibold">{review.name}</span>
                <span className="text-brand-muted text-sm">
                    {review.role}
                    {review.suburb ? `, ${review.suburb}` : ''}
                </span>
                {review.status === 'removed' && <span className="text-tone-red-fg text-sm">Removed: {review.removed_reason}</span>}
                {review.reported && review.status === 'live' && <span className="text-sm">Reported, waiting for SoldSolo</span>}
            </div>
            {review.text && <p className="mt-2 whitespace-pre-line">{review.text}</p>}
            {review.reply && mode !== 'reply' && <p className="bg-brand-cream mt-3 rounded-xl p-3 text-sm">Your reply: {review.reply}</p>}
            {review.status === 'live' && (
                <div className="mt-3 flex gap-4 text-sm">
                    <button
                        type="button"
                        className="text-brand-green font-medium underline"
                        onClick={() => setMode(mode === 'reply' ? null : 'reply')}
                    >
                        {review.reply ? 'Edit reply' : 'Reply'}
                    </button>
                    {!review.reported && (
                        <button type="button" className="underline" onClick={() => setMode(mode === 'report' ? null : 'report')}>
                            Report
                        </button>
                    )}
                </div>
            )}
            {mode === 'reply' && (
                <form
                    className="mt-3 grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        reply.post(`/agency/reviews/${review.id}/reply`, { preserveScroll: true, onSuccess: () => setMode(null) });
                    }}
                >
                    <label htmlFor={`reply-${review.id}`} className="text-sm font-medium">
                        Public reply
                    </label>
                    <textarea
                        id={`reply-${review.id}`}
                        rows={3}
                        className="border-brand-line rounded-xl border px-3 py-2"
                        value={reply.data.reply}
                        onChange={(e) => reply.setData('reply', e.target.value)}
                    />
                    <InputError message={reply.errors.reply} />
                    <button
                        type="submit"
                        disabled={reply.processing}
                        className="bg-brand-ink min-h-10 w-fit rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Post reply
                    </button>
                </form>
            )}
            {mode === 'report' && (
                <form
                    className="mt-3 grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        report.post(`/agency/reviews/${review.id}/report`, { preserveScroll: true, onSuccess: () => setMode(null) });
                    }}
                >
                    <label htmlFor={`report-${review.id}`} className="text-sm font-medium">
                        Which review rule does it break?
                    </label>
                    <p className="text-brand-muted text-sm">Reviews aren't removed for being negative. It stays up while SoldSolo looks at it.</p>
                    <textarea
                        id={`report-${review.id}`}
                        rows={2}
                        className="border-brand-line rounded-xl border px-3 py-2"
                        value={report.data.reason}
                        onChange={(e) => report.setData('reason', e.target.value)}
                    />
                    <InputError message={report.errors.reason} />
                    <button
                        type="submit"
                        disabled={report.processing}
                        className="border-brand-line min-h-10 w-fit rounded-full border px-4 text-sm font-semibold"
                    >
                        Send report
                    </button>
                </form>
            )}
        </li>
    );
}

/** The agency's verified results and reviews (Sprint 17.2). */
export default function AgencyReviews({ results, reviews, asked }: { results: ResultsFigures; reviews: Row[]; asked: number }) {
    return (
        <BackOfficeShell area="agency" title="Results and reviews">
            <PageHeader title="Results and verified reviews" description="What buyers and sellers see on your storefront's Results page." />
            <FlashStatus />
            <div className="space-y-5">
                <SectionCard title="Your results, last 12 months">
                    <ResultsFiguresGrid results={results} isPrivate={false} />
                </SectionCard>
                <SectionCard title={`Reviews${results.rating !== null ? ` · ${results.rating} average from ${results.reviews}` : ''}`}>
                    {asked > 0 && (
                        <p className="text-brand-muted mb-3 text-sm">{asked} more sellers and buyers have been asked and haven't replied yet.</p>
                    )}
                    {reviews.length === 0 ? (
                        <p className="text-brand-muted">No reviews yet. Sellers and buyers are asked the day after settlement.</p>
                    ) : (
                        <ul className="space-y-4">
                            {reviews.map((r) => (
                                <ReviewRow key={r.id} review={r} />
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
