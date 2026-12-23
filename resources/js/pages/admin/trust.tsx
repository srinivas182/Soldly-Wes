import { router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

interface BriefRow {
    id: number;
    summary: string;
    note: string | null;
    status: string;
    reports: number;
    poster: string;
    licence: string | null;
}

interface ReplyRow {
    id: number;
    kind: string;
    text: string | null;
    reason: string | null;
    sender: string;
    brief: string;
}

interface DisputeRow {
    id: number;
    label: string;
    address: string;
    seller: string;
    agency: string | null;
    price: string;
    price_cents: number;
    paid_by_soldly: boolean;
    reason: string | null;
    done_note: string | null;
    proof: Record<string, unknown> | null;
    messages: number;
}

function Dispute({ d }: { d: DisputeRow }) {
    const [outcome, setOutcome] = useState('charge');
    const [amount, setAmount] = useState('');
    const [note, setNote] = useState('');

    return (
        <li className="grid gap-2 py-3">
            <p className="font-semibold">
                {d.label} · {d.address} · {d.price}
                {d.paid_by_soldly ? ' (paid by SoldSolo)' : ''}
            </p>
            <p>
                Seller {d.seller} · Agency {d.agency} · {d.messages} messages
            </p>
            <p>Seller says: “{d.reason}”</p>
            {d.done_note && <p className="text-brand-muted">Agency's note: {d.done_note}</p>}
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post(`/admin/trust/help/${d.id}`, { outcome, amount: outcome === 'part' ? amount : null, note }, { preserveScroll: true });
                }}
            >
                <label>
                    Outcome
                    <select
                        className="border-brand-line ml-1 rounded-lg border px-2 py-1"
                        value={outcome}
                        onChange={(e) => setOutcome(e.target.value)}
                    >
                        <option value="charge">Charge in full</option>
                        <option value="part">Charge part</option>
                        <option value="cancel">Cancel, no charge</option>
                    </select>
                </label>
                {outcome === 'part' && (
                    <label>
                        Amount ($)
                        <input
                            className="border-brand-line ml-1 w-24 rounded-lg border px-2 py-1"
                            inputMode="decimal"
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            required
                        />
                    </label>
                )}
                <label className="grow">
                    Note to both
                    <input
                        className="border-brand-line ml-1 w-full rounded-lg border px-2 py-1"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        required
                    />
                </label>
                <button type="submit" className={button}>
                    Settle
                </button>
            </form>
        </li>
    );
}

const button = 'min-h-11 rounded-full border border-brand-ink px-4 text-sm font-semibold';

interface ReportRow {
    id: number;
    kind: string;
    subject: 'listing' | 'message' | 'agent' | 'agency';
    reason: string | null;
    details: string | null;
    evidence: Record<string, unknown>;
    reporter: string | null;
    listing: string | null;
    at: string;
}

interface DuplicateRow {
    id: number;
    address: string | null;
    details: string | null;
    listings: { id: string; key: number | null; status: string; by: string; listed_at: string | null }[];
    at: string;
}

const actionLabels: Record<string, string> = { warn: 'Warn', suspend: 'Pause', remove: 'Remove' };

/** The decision on one report: a note for the record (and the email), then the action (Sprint 17.6). */
function Decision({ id, listings }: { id: number; listings?: DuplicateRow['listings'] }) {
    const [note, setNote] = useState('');
    const [listing, setListing] = useState<number | null>(null);
    const decide = (action: string) =>
        router.post(`/admin/trust/reports/${id}`, { action, note, ...(listing !== null ? { listing } : {}) }, { preserveScroll: true });

    return (
        <div className="grid gap-2">
            {listings && (
                <fieldset className="text-sm">
                    <legend className="font-medium">Which listing is the problem?</legend>
                    {listings.map(
                        (l) =>
                            l.key !== null && (
                                <label key={l.id} className="mr-4 inline-flex min-h-11 items-center gap-2">
                                    <input type="radio" name={`listing-${id}`} checked={listing === l.key} onChange={() => setListing(l.key)} />
                                    {l.id}
                                </label>
                            ),
                    )}
                </fieldset>
            )}
            <label className="grid gap-1 text-sm">
                <span>What you found (kept on record, and sent with a warning, pause or removal)</span>
                <textarea rows={2} className="border-brand-line rounded-xl border px-3 py-2" value={note} onChange={(e) => setNote(e.target.value)} />
            </label>
            <div className="flex flex-wrap gap-2">
                {Object.entries(actionLabels).map(([action, label]) => (
                    <button
                        key={action}
                        type="button"
                        className={button}
                        disabled={listings !== undefined && listing === null}
                        onClick={() => decide(action)}
                    >
                        {label}
                    </button>
                ))}
                {!listings && (
                    <button type="button" className={button} onClick={() => decide('dismiss')}>
                        Dismiss
                    </button>
                )}
            </div>
        </div>
    );
}

/** What the reporter saw: the message itself, or the facts about the listing, agent or agency. */
function Evidence({ report }: { report: ReportRow }) {
    const e = report.evidence;
    const risk = e.risk as { level: string | null; reasons: string[] } | undefined;
    const facts = Object.entries(e).filter(([, v]) => v !== null && v !== '' && typeof v !== 'object');

    return (
        <div className="bg-brand-cream grid gap-1 rounded-xl p-3">
            {typeof e.body === 'string' && <p className="whitespace-pre-wrap">{e.body}</p>}
            <dl className="grid gap-1 sm:grid-cols-2">
                {facts
                    .filter(([k]) => k !== 'body')
                    .map(([k, v]) => (
                        <div key={k}>
                            <dt className="text-brand-muted inline">{k.replaceAll('_', ' ')}: </dt>
                            <dd className="inline">{String(v)}</dd>
                        </div>
                    ))}
            </dl>
            {risk?.level && (
                <p>
                    Warnings ({risk.level}): {risk.reasons.join(' ')}
                </p>
            )}
        </div>
    );
}

interface SaleReviewRow {
    id: number;
    rating: number;
    text: string | null;
    name: string;
    role: string;
    agency: string;
    address: string | null;
    report_reason: string | null;
    soldly: boolean;
}

/** Verified sale reviews (Sprint 17.2): decide reported ones; reply for SoldSolo on private sales. */
function SaleReviews({ reviews }: { reviews: { reported: SaleReviewRow[]; soldly: SaleReviewRow[] } }) {
    const [reasons, setReasons] = useState<Record<number, string>>({});
    const [replies, setReplies] = useState<Record<number, string>>({});
    const post = (url: string, data: Record<string, string>) => router.post(url, data, { preserveScroll: true });
    const summary = (r: SaleReviewRow) => (
        <p>
            <span className="font-semibold">{r.rating}★</span> from {r.name} ({r.role}) about {r.agency}
            {r.address ? `, ${r.address}` : ''}
            {r.text && <span className="mt-1 block whitespace-pre-line">{r.text}</span>}
        </p>
    );

    return (
        <>
            <SectionCard title={`Reported reviews (${reviews.reported.length})`}>
                {reviews.reported.length === 0 ? (
                    <p className="text-brand-muted text-sm">
                        Nothing waiting. Reviews stay up until decided; a negative review alone is not a reason to remove it.
                    </p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {reviews.reported.map((r) => (
                            <li key={r.id} className="grid gap-2 py-3">
                                {summary(r)}
                                <p className="text-brand-muted">Reported because: {r.report_reason}</p>
                                <label className="grid gap-1">
                                    <span>Rule it breaks (needed to remove it)</span>
                                    <input
                                        className="border-brand-line rounded-xl border px-3 py-2"
                                        value={reasons[r.id] ?? ''}
                                        onChange={(e) => setReasons({ ...reasons, [r.id]: e.target.value })}
                                    />
                                </label>
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        className={button}
                                        onClick={() => post(`/admin/trust/reviews/${r.id}`, { decision: 'keep' })}
                                    >
                                        Keep it
                                    </button>
                                    <button
                                        type="button"
                                        className={button}
                                        onClick={() => post(`/admin/trust/reviews/${r.id}`, { decision: 'remove', reason: reasons[r.id] ?? '' })}
                                    >
                                        Remove it
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title={`SoldSolo reviews to reply to (${reviews.soldly.length})`}>
                {reviews.soldly.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing waiting.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {reviews.soldly.map((r) => (
                            <li key={r.id} className="grid gap-2 py-3">
                                {summary(r)}
                                <label className="grid gap-1">
                                    <span>Public reply from SoldSolo</span>
                                    <textarea
                                        rows={2}
                                        className="border-brand-line rounded-xl border px-3 py-2"
                                        value={replies[r.id] ?? ''}
                                        onChange={(e) => setReplies({ ...replies, [r.id]: e.target.value })}
                                    />
                                </label>
                                <button
                                    type="button"
                                    className={`${button} w-fit`}
                                    onClick={() => post(`/admin/trust/reviews/${r.id}/reply`, { reply: replies[r.id] ?? '' })}
                                >
                                    Post reply
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </>
    );
}

/** Trust and safety: licence checks for buyer's agents, reported briefs and reported replies. */
export default function Trust({
    licences,
    briefs,
    replies,
    disputes = [],
    sale_reviews,
    duplicates = [],
    reports = [],
}: {
    licences: BriefRow[];
    briefs: BriefRow[];
    replies: ReplyRow[];
    disputes?: DisputeRow[];
    sale_reviews?: { reported: SaleReviewRow[]; soldly: SaleReviewRow[] };
    duplicates?: DuplicateRow[];
    reports?: ReportRow[];
}) {
    const post = (url: string, data: Record<string, string> = {}) => router.post(url, data, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Trust and safety">
            <PageHeader
                title="Trust and safety"
                description="Get Help problems to settle, buyer's agent licences to check, and briefs and replies people reported."
            />
            <FlashStatus />
            <StatStrip
                stats={[
                    {
                        label: 'Reports',
                        value: reports.length + duplicates.length,
                        tone: reports.length + duplicates.length > 0 ? 'alert' : 'normal',
                    },
                    { label: 'Reported reviews', value: sale_reviews?.reported.length ?? 0 },
                    { label: 'Get Help problems', value: disputes.length, tone: disputes.length > 0 ? 'alert' : 'normal' },
                    { label: 'Licences to check', value: licences.length },
                ]}
            />
            <div className="grid gap-5">
                <SectionCard title={`Reports (${reports.length})`}>
                    {reports.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {reports.map((r) => (
                                <li key={r.id} className="grid gap-2 py-3">
                                    <p>
                                        <span className="font-semibold capitalize">{r.subject}</span> · {r.reason}
                                        {r.reporter ? ` · from ${r.reporter}` : ''}
                                        {r.listing && (
                                            <>
                                                {' · '}
                                                <a href={`/admin/listings/${r.listing}/edit`} className="underline">
                                                    {r.listing}
                                                </a>
                                            </>
                                        )}
                                    </p>
                                    {r.details && <p className="whitespace-pre-wrap">“{r.details}”</p>}
                                    <Evidence report={r} />
                                    <Decision id={r.id} />
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Possible duplicate listings (${duplicates.length})`}>
                    {duplicates.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {duplicates.map((d) => (
                                <li key={d.id} className="grid gap-2 py-3">
                                    <p className="font-semibold">{d.address}</p>
                                    <p>{d.details}</p>
                                    <ul className="text-brand-muted">
                                        {d.listings.map((l) => (
                                            <li key={l.id}>
                                                <a href={`/admin/listings/${l.id}/edit`} className="underline">
                                                    {l.id}
                                                </a>{' '}
                                                · {l.status} · {l.by}
                                                {l.listed_at ? ` · listed ${l.listed_at}` : ''}
                                            </li>
                                        ))}
                                    </ul>
                                    <button
                                        type="button"
                                        className={`${button} w-fit`}
                                        onClick={() => post(`/admin/trust/duplicates/${d.id}/dismiss`)}
                                    >
                                        Not a duplicate
                                    </button>
                                    <Decision id={d.id} listings={d.listings} />
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                {sale_reviews && <SaleReviews reviews={sale_reviews} />}
                <SectionCard title={`Get Help problems (${disputes.length})`}>
                    {disputes.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {disputes.map((d) => (
                                <Dispute key={d.id} d={d} />
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Licences to check (${licences.length})`}>
                    {licences.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {licences.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {b.licence} · {b.poster}
                                        </p>
                                        <p>{b.summary}</p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button type="button" className={button} onClick={() => post(`/admin/trust/briefs/${b.id}/licence`)}>
                                            Licence checked
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Reported briefs (${briefs.length})`}>
                    {briefs.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing reported.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {briefs.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {b.reports} {b.reports === 1 ? 'report' : 'reports'} · {b.status} · {b.poster}
                                        </p>
                                        <p>{b.summary}</p>
                                        {b.note && <p className="text-brand-muted">“{b.note}”</p>}
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'restore' })}
                                        >
                                            Restore
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/briefs/${b.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title={`Reported replies (${replies.length})`}>
                    {replies.length === 0 ? (
                        <p className="text-brand-muted text-sm">Nothing reported.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y text-sm">
                            {replies.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold">
                                            {r.sender} · {r.kind}
                                        </p>
                                        <p>Brief: {r.brief}</p>
                                        {r.text && <p>Reply: “{r.text}”</p>}
                                        <p className="text-brand-muted">Reason: {r.reason}</p>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/replies/${r.id}`, { action: 'dismiss' })}
                                        >
                                            Dismiss
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => post(`/admin/trust/replies/${r.id}`, { action: 'remove' })}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
