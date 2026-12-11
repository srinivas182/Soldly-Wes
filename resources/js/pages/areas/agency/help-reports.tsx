import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type PublicReview, ReviewList } from '@/components/soldly/review-list';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Figures {
    jobs: number;
    offered: number;
    accepted: number;
    accepted_rate: number | null;
    response: string | null;
    earned_cents: number;
    cancelled: number;
    by_task: { task: string; jobs: number; earned: number }[];
}

interface ReportsProps {
    totals: Figures;
    agents: (Figures & { name: string })[];
    reviews: (PublicReview & { status: string })[];
    ranking: { suburb: string; task: string; position: number; score: number }[];
    ranking_date: string | null;
    statements: { month: string; jobs: number; gross: string; fee: string; payable: string; paid: string | null }[];
    full_service: number;
    fee_percent: number;
}

const money = (cents: number) => `$${(cents / 100).toLocaleString('en-AU', { maximumFractionDigits: 0 })}`;
const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function ReviewActions({ review }: { review: PublicReview & { status: string } }) {
    const [reply, setReply] = useState('');
    const [reason, setReason] = useState('');
    const [reporting, setReporting] = useState(false);

    return (
        <div className="mt-2 grid gap-2">
            {review.reply === null && (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(`/agency/help/reviews/${review.id}/reply`, { reply }, { preserveScroll: true });
                    }}
                >
                    <label className="grow text-sm font-medium">
                        Reply (once, shown publicly)
                        <input className={input} value={reply} maxLength={600} onChange={(e) => setReply(e.target.value)} required />
                    </label>
                    <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                        Reply
                    </button>
                </form>
            )}
            {review.status === 'reported' ? (
                <p className="text-brand-muted text-xs">Sent to SoldSolo to look at.</p>
            ) : reporting ? (
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(`/agency/help/reviews/${review.id}/report`, { reason }, { preserveScroll: true });
                    }}
                >
                    <label className="grow text-sm font-medium">
                        Why should SoldSolo look at it? (abuse, personal information or a conflict of interest)
                        <input className={input} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} required />
                    </label>
                    <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                        Send to SoldSolo
                    </button>
                </form>
            ) : (
                <button type="button" className="justify-self-start text-xs underline" onClick={() => setReporting(true)}>
                    Report this review
                </button>
            )}
        </div>
    );
}

function FigureRow({ f }: { f: Figures }) {
    return (
        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div>
                <dt className="text-brand-muted">Jobs done</dt>
                <dd className="text-xl font-semibold">{f.jobs}</dd>
            </div>
            <div>
                <dt className="text-brand-muted">Accepted</dt>
                <dd className="text-xl font-semibold">
                    {f.accepted_rate === null ? 'None yet' : `${Math.round(f.accepted_rate * 100)}% of ${f.offered}`}
                </dd>
            </div>
            <div>
                <dt className="text-brand-muted">Usual answer time</dt>
                <dd className="text-xl font-semibold">{f.response ?? 'None yet'}</dd>
            </div>
            <div>
                <dt className="text-brand-muted">Earned after SoldSolo's fee</dt>
                <dd className="text-xl font-semibold">{money(f.earned_cents)}</dd>
            </div>
        </dl>
    );
}

/** Get Help reports: jobs, earnings, reviews, ranking, statements and full-service moves. */
export default function HelpReports({ totals, agents, reviews, ranking, ranking_date, statements, full_service, fee_percent }: ReportsProps) {
    return (
        <BackOfficeShell area="agency" title="Get Help reports">
            <PageHeader title="Get Help reports" description={`The last 12 months. Earnings are after SoldSolo's ${fee_percent}% fee.`} />
            <FlashStatus />
            <p>
                <Link href="/agency/help" className="underline">
                    Get Help settings and prices
                </Link>{' '}
                ·{' '}
                <Link href="/agency/help/jobs" className="underline">
                    Jobs
                </Link>
            </p>
            <SectionCard title="Your agency">
                <FigureRow f={totals} />
                {totals.by_task.length > 0 && (
                    <table className="mt-4 w-full text-left text-sm">
                        <caption className="sr-only">Earnings by task</caption>
                        <thead>
                            <tr>
                                <th className="py-1">Task</th>
                                <th>Jobs</th>
                                <th>Earned</th>
                            </tr>
                        </thead>
                        <tbody>
                            {totals.by_task.map((t) => (
                                <tr key={t.task} className="border-brand-line border-t">
                                    <td className="py-1">{t.task}</td>
                                    <td>{t.jobs}</td>
                                    <td>{money(t.earned)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
                <p className="mt-4 text-sm">Sellers who moved to full service with you: {full_service}</p>
            </SectionCard>
            <SectionCard title="By agent">
                {agents.length === 0 ? (
                    <p className="text-brand-muted text-sm">No agents take Get Help jobs yet.</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="py-1">Agent</th>
                                <th>Jobs</th>
                                <th>Earned</th>
                                <th>Cancelled</th>
                            </tr>
                        </thead>
                        <tbody>
                            {agents.map((a) => (
                                <tr key={a.name} className="border-brand-line border-t">
                                    <td className="py-1">{a.name}</td>
                                    <td>{a.jobs}</td>
                                    <td>{money(a.earned_cents)}</td>
                                    <td>{a.cancelled}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </SectionCard>
            <SectionCard title={`Reviews (${reviews.length})`}>
                <ReviewList reviews={reviews} agency="You" actions={(r) => <ReviewActions review={r as PublicReview & { status: string }} />} />
            </SectionCard>
            <SectionCard title="Where you rank">
                {ranking.length === 0 ? (
                    <p className="text-brand-muted text-sm">We record rankings each night. Check back tomorrow.</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <caption className="text-brand-muted pb-2 text-left">As at {ranking_date}. Sellers see the top three first.</caption>
                        <thead>
                            <tr>
                                <th className="py-1">Suburb</th>
                                <th>Task</th>
                                <th>Place</th>
                                <th>Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            {ranking.map((r) => (
                                <tr key={`${r.suburb}-${r.task}`} className="border-brand-line border-t">
                                    <td className="py-1">{r.suburb}</td>
                                    <td>{r.task}</td>
                                    <td>{r.position}</td>
                                    <td>{r.score}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </SectionCard>
            <SectionCard title="SoldSolo statements (Assisted and signboard jobs)">
                {statements.length === 0 ? (
                    <p className="text-brand-muted text-sm">No statements yet.</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="py-1">Month</th>
                                <th>Jobs</th>
                                <th>Price</th>
                                <th>SoldSolo fee</th>
                                <th>Paid to you</th>
                                <th>Paid on</th>
                            </tr>
                        </thead>
                        <tbody>
                            {statements.map((s) => (
                                <tr key={s.month} className="border-brand-line border-t">
                                    <td className="py-1">{s.month}</td>
                                    <td>{s.jobs}</td>
                                    <td>{s.gross}</td>
                                    <td>{s.fee}</td>
                                    <td>{s.payable}</td>
                                    <td>{s.paid ?? 'Not yet'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
