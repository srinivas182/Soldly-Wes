import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type PublicReview, ReviewList } from '@/components/soldly/review-list';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

interface MarketplaceProps {
    by_state: { state: string; total: number; statuses: Record<string, number> }[];
    unanswered: { waiting: number; missed: number; unmatched: { id: number; label: string; address: string; urgent: boolean; at: string | null }[] };
    disputes: number;
    month: string;
    month_label: string;
    statements: { id: number; agency: string; jobs: number; gross: string; fee: string; payable: string; paid: string | null }[];
    reviews: (PublicReview & { agency: string; report_reason: string | null })[];
    reasons: Record<string, string>;
}

const button = 'min-h-11 rounded-full border border-brand-ink px-4 text-sm font-semibold';

function Moderate({ review, reasons }: { review: MarketplaceProps['reviews'][number]; reasons: Record<string, string> }) {
    const [reason, setReason] = useState(Object.keys(reasons)[0] ?? '');

    return (
        <div className="mt-2 grid gap-2">
            <p>
                {review.agency} says: “{review.report_reason}”
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    className={button}
                    onClick={() => router.post(`/admin/marketplace/reviews/${review.id}`, { action: 'keep' }, { preserveScroll: true })}
                >
                    Keep it
                </button>
                <select
                    aria-label="Reason to remove"
                    className="border-brand-line rounded-lg border px-2 py-1"
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                >
                    {Object.entries(reasons).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <button
                    type="button"
                    className={button}
                    onClick={() => router.post(`/admin/marketplace/reviews/${review.id}`, { action: 'remove', reason }, { preserveScroll: true })}
                >
                    Remove
                </button>
            </div>
        </div>
    );
}

/** The Get Help marketplace for the SoldSolo team. */
export default function Marketplace({ by_state, unanswered, disputes, month, month_label, statements, reviews, reasons }: MarketplaceProps) {
    return (
        <BackOfficeShell area="admin" title="Get Help marketplace">
            <PageHeader title="Get Help marketplace" description="Jobs, requests nobody answered, problems, statements and reviews to look at." />
            <StatStrip
                stats={[
                    { label: 'Waiting for an agency', value: unanswered.waiting },
                    { label: 'Missed (30 days)', value: unanswered.missed, tone: unanswered.missed > 0 ? 'alert' : 'normal' },
                    { label: 'Problems to settle', value: disputes, tone: disputes > 0 ? 'alert' : 'normal' },
                    { label: 'Reviews to look at', value: reviews.length },
                ]}
            />
            <p className="mb-4 text-sm">
                <a href="/admin/letterbox-partners" className="font-medium underline">
                    Letterbox partners
                </a>{' '}
                print and deliver agencies' letterbox drops.{' '}
                <a href="/admin/developers" className="font-medium underline">
                    Apps and developers
                </a>{' '}
                build on SoldSolo's API.
            </p>
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title="Jobs by state (last 90 days)">
                    {by_state.length === 0 ? (
                        <p className="text-brand-muted text-sm">No jobs yet.</p>
                    ) : (
                        <ul className="grid gap-2 text-sm">
                            {by_state.map((s) => (
                                <li key={s.state}>
                                    <span className="font-semibold">
                                        {s.state}: {s.total}
                                    </span>{' '}
                                    <span className="text-brand-muted">
                                        {Object.entries(s.statuses)
                                            .map(([k, v]) => `${k} ${v}`)
                                            .join(' · ')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="Requests nobody answered">
                    <p className="text-sm">
                        {unanswered.waiting} waiting now · {unanswered.missed} missed in the last 30 days · {disputes} problems to settle in{' '}
                        <a href="/admin/trust" className="underline">
                            Trust & safety
                        </a>
                    </p>
                    {unanswered.unmatched.length > 0 && (
                        <ul className="mt-2 grid gap-1 text-sm">
                            {unanswered.unmatched.map((t) => (
                                <li key={t.id}>
                                    {t.urgent ? 'Urgent: ' : ''}
                                    {t.label}, {t.address} ({t.at})
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Statements for ${month_label}`}>
                    <div className="mb-3 flex flex-wrap items-end gap-2">
                        <label className="text-sm">
                            Month
                            <input
                                type="month"
                                className="border-brand-line ml-2 rounded-lg border px-2 py-1"
                                defaultValue={month}
                                onChange={(e) => router.get('/admin/marketplace', { month: e.target.value }, { preserveScroll: true })}
                            />
                        </label>
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post('/admin/marketplace/statements', { month }, { preserveScroll: true })}
                        >
                            Build statements
                        </button>
                    </div>
                    {statements.length === 0 ? (
                        <p className="text-brand-muted text-sm">No statements for this month.</p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="py-1">Agency</th>
                                    <th>Jobs</th>
                                    <th>Price</th>
                                    <th>Fee</th>
                                    <th>To pay</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {statements.map((s) => (
                                    <tr key={s.id} className="border-brand-line border-t">
                                        <td className="py-1">{s.agency}</td>
                                        <td>{s.jobs}</td>
                                        <td>{s.gross}</td>
                                        <td>{s.fee}</td>
                                        <td>{s.payable}</td>
                                        <td>
                                            {s.paid ? (
                                                `Paid ${s.paid}`
                                            ) : (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        router.post(`/admin/marketplace/statements/${s.id}/paid`, {}, { preserveScroll: true })
                                                    }
                                                >
                                                    Mark paid
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </SectionCard>
                <SectionCard title={`Reviews to look at (${reviews.length})`}>
                    <ReviewList
                        reviews={reviews}
                        agency="The agency"
                        actions={(r) => <Moderate review={r as MarketplaceProps['reviews'][number]} reasons={reasons} />}
                    />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
