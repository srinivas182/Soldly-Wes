import { plural } from '@/lib/plural';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/** A check by the price and speed coach (Sprint 16.1). */
export interface CoachCheck {
    recommendation: 'answer_offers' | 'hold' | 'under_offer' | 'review_price' | 'refresh_listing' | 'add_inspections' | 'get_help';
    label: string;
    headline: string;
    reasons: string[];
    figures: {
        days_on_market: number;
        views_week: number;
        enquiries_week: number;
        trend: { week: string; views: number; enquiries: number }[];
    } & Record<string, unknown>;
    benchmark: { area: string; similar: number; views_week: number | null; enquiries_week: number | null; median_days_to_sell: number | null };
    checked_at: string | null;
}

const tone: Record<CoachCheck['recommendation'], string> = {
    hold: 'bg-tone-green-bg text-tone-green-fg',
    under_offer: 'bg-tone-green-bg text-tone-green-fg',
    answer_offers: 'bg-amber-100 text-amber-900',
    add_inspections: 'bg-sky-100 text-sky-900',
    refresh_listing: 'bg-sky-100 text-sky-900',
    review_price: 'bg-amber-100 text-amber-900',
    get_help: 'bg-red-100 text-red-900',
};

/** Six weeks of views and enquiries as small bars, with the numbers for screen readers. */
function Trend({ trend }: { trend: CoachCheck['figures']['trend'] }) {
    const max = Math.max(1, ...trend.map((t) => t.views));
    return (
        <figure className="mt-3">
            <figcaption className="text-brand-muted text-xs">Views each week (enquiries in brackets)</figcaption>
            <ul className="mt-1 flex h-20 items-end gap-2">
                {trend.map((t) => (
                    <li key={t.week} className="flex flex-1 flex-col items-center gap-1">
                        <span className="sr-only">
                            Week of {t.week}: {plural(t.views, 'view')}, {plural(t.enquiries, 'enquiry', 'enquiries')}
                        </span>
                        <span
                            aria-hidden="true"
                            className="bg-brand-green w-full rounded-t"
                            style={{ height: `${Math.max(4, (t.views / max) * 56)}px` }}
                        />
                        <span aria-hidden="true" className="text-brand-muted text-[10px] leading-none">
                            {t.views} ({t.enquiries})
                        </span>
                        <span aria-hidden="true" className="text-brand-muted text-[10px] leading-none">
                            {t.week}
                        </span>
                    </li>
                ))}
            </ul>
        </figure>
    );
}

/**
 * The coach's card: one plain recommendation, why, and how the home compares with similar homes.
 * It never suggests a price: the seller decides.
 */
export function PriceCoachCard({ coach, area, listingId }: { coach: CoachCheck | null; area: 'seller' | 'agent' | 'agency'; listingId: string }) {
    const [busy, setBusy] = useState(false);
    const run = () => {
        setBusy(true);
        router.post(`/${area}/listings/${listingId}/coach`, {}, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const b = coach?.benchmark;
    return (
        <section aria-labelledby={`coach-${listingId}`} className="border-brand-line mt-4 rounded-xl border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 id={`coach-${listingId}`} className="font-semibold">
                    Price and speed coach
                </h3>
                <button
                    type="button"
                    onClick={run}
                    disabled={busy}
                    className="border-brand-line min-h-10 rounded-full border px-4 text-sm font-semibold disabled:opacity-50"
                >
                    {busy ? 'Checking…' : coach ? 'Check again now' : 'Run my first check'}
                </button>
            </div>
            {!coach ? (
                <p className="text-brand-muted mt-2 text-sm">
                    Each Monday the coach compares your home with similar homes on SoldSolo and with what your buyers did and said, then tells you
                    what to do next.
                </p>
            ) : (
                <>
                    <p className="mt-3">
                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${tone[coach.recommendation]}`}>{coach.label}</span>
                    </p>
                    <p className="mt-2 font-semibold">{coach.headline}</p>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                        {coach.reasons.map((r) => (
                            <li key={r}>{r}</li>
                        ))}
                    </ul>
                    <dl className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                        <div className="bg-brand-cream rounded-lg p-2">
                            <dt className="text-brand-muted text-xs">Days on market</dt>
                            <dd className="font-semibold">{coach.figures.days_on_market}</dd>
                        </div>
                        <div className="bg-brand-cream rounded-lg p-2">
                            <dt className="text-brand-muted text-xs">Views last week</dt>
                            <dd className="font-semibold">
                                {coach.figures.views_week}
                                {b?.views_week != null && <span className="text-brand-muted font-normal"> vs {Math.round(b.views_week)}</span>}
                            </dd>
                        </div>
                        <div className="bg-brand-cream rounded-lg p-2">
                            <dt className="text-brand-muted text-xs">Enquiries last week</dt>
                            <dd className="font-semibold">
                                {coach.figures.enquiries_week}
                                {b?.enquiries_week != null && (
                                    <span className="text-brand-muted font-normal"> vs {Math.round(b.enquiries_week * 10) / 10}</span>
                                )}
                            </dd>
                        </div>
                        <div className="bg-brand-cream rounded-lg p-2">
                            <dt className="text-brand-muted text-xs">Typical days to sell</dt>
                            <dd className="font-semibold">{b?.median_days_to_sell ?? 'Not enough sales yet'}</dd>
                        </div>
                    </dl>
                    {b && b.similar > 0 && (
                        <p className="text-brand-muted mt-2 text-xs">
                            "vs" figures are the typical week for {b.similar} similar homes on SoldSolo in {b.area}.
                        </p>
                    )}
                    <Trend trend={coach.figures.trend} />
                    {coach.checked_at && (
                        <p className="text-brand-muted mt-2 text-xs">
                            Checked{' '}
                            {new Date(coach.checked_at).toLocaleString('en-AU', {
                                day: 'numeric',
                                month: 'short',
                                hour: 'numeric',
                                minute: '2-digit',
                            })}
                        </p>
                    )}
                </>
            )}
        </section>
    );
}

/** A small label for the listings table, with the headline as a tooltip and for screen readers. */
export function CoachBadge({ coach }: { coach: { recommendation: CoachCheck['recommendation']; label: string; headline: string } | null }) {
    if (!coach) return <span className="text-brand-muted text-xs">Not checked yet</span>;
    return (
        <span title={coach.headline} className={`rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${tone[coach.recommendation]}`}>
            {coach.label}
            <span className="sr-only">: {coach.headline}</span>
        </span>
    );
}
