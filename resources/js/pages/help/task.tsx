import { Link, router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { type PublicReview, ReviewList } from '@/components/soldly/review-list';
import { SectionCard } from '@/components/soldly/section-card';
import { type TaskMessage, TaskMessages } from '@/components/soldly/task-messages';
import BackOfficeShell from '@/layouts/back-office-shell';

interface TaskProps {
    task: {
        id: number;
        label: string;
        address: string;
        when: string | null;
        status: string;
        status_label: string;
        price: string;
        charged: string | null;
        agency: AgencyCardData | null;
        waiting_for: string | null;
        waiting_until: string | null;
        sign_url: string | null;
        agreement_wait: string | null;
        done_note: string | null;
        can_cancel: boolean;
        late_cancel: boolean;
        needs_card: boolean;
        approve: boolean;
        disputed: string | null;
        resolution: string | null;
        proof: Record<string, unknown> | null;
        can_message: boolean;
    };
    suggestions: { offer: number; agency: string; when: string | null; price: string }[];
    checklist: { label: string; done: boolean }[];
    messages: TaskMessage[];
    can_review: boolean;
    review: PublicReview | null;
}

function ReviewForm({ id }: { id: number }) {
    const form = useForm({ stars: 0, text: '' });

    return (
        <form
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/get-help/tasks/${id}/review`, { preserveScroll: true });
            }}
        >
            <fieldset>
                <legend className="text-sm font-medium">How did they do?</legend>
                <div className="mt-1 flex gap-1">
                    {[1, 2, 3, 4, 5].map((n) => (
                        <label key={n} className="flex items-center gap-1 text-sm">
                            <input type="radio" name="stars" value={n} checked={form.data.stars === n} onChange={() => form.setData('stars', n)} />
                            {n} {n === 1 ? 'star' : 'stars'}
                        </label>
                    ))}
                </div>
                <InputError message={form.errors.stars} />
            </fieldset>
            <label className="text-sm font-medium">
                A few words (optional, shown publicly with your first name)
                <textarea className={field} rows={3} maxLength={600} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} />
            </label>
            <div>
                <button
                    type="submit"
                    disabled={form.processing || form.data.stars === 0}
                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                >
                    Post review
                </button>
            </div>
        </form>
    );
}

interface Comparable {
    address: string;
    price: number;
    sold: string;
}

function Proof({ proof }: { proof: Record<string, unknown> }) {
    const comparables = (proof.comparables as Comparable[] | undefined) ?? [];
    const money = (n: unknown) => `$${Number(n).toLocaleString('en-AU')}`;

    return (
        <div className="grid gap-2 text-sm">
            {proof.groups !== undefined && <p>Groups through: {String(proof.groups)}</p>}
            {typeof proof.feedback === 'string' && <p className="whitespace-pre-line">Feedback: {proof.feedback}</p>}
            {proof.low !== undefined && (
                <p>
                    Price range: <strong>{money(proof.low)}</strong> to <strong>{money(proof.high)}</strong>
                </p>
            )}
            {typeof proof.review === 'string' && <p className="whitespace-pre-line">{proof.review}</p>}
            {comparables.length > 0 && (
                <ul className="list-disc pl-5">
                    {comparables.map((c) => (
                        <li key={c.address}>
                            {c.address}: {money(c.price)}, sold {c.sold}
                        </li>
                    ))}
                </ul>
            )}
            {typeof proof.signed_at === 'string' && <p>Contract signed on SoldSolo.</p>}
            {typeof proof.photo === 'string' && <img src={proof.photo} alt="Photo of the signboard" className="max-h-72 rounded-xl" />}
        </div>
    );
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2 outline-none focus-visible:ring-2';

/** One Get Help job, from request to confirmed. */
export default function HelpTaskPage({ task, suggestions, checklist, messages, can_review, review }: TaskProps) {
    const dispute = useForm({ reason: '' });
    const cancel = useForm({ reason: '' });
    const submitCancel: FormEventHandler = (e) => {
        e.preventDefault();
        cancel.post(`/get-help/tasks/${task.id}/cancel`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="seller" title={task.label}>
            <PageHeader title={task.label} description={`${task.address}${task.when ? ` · ${task.when}` : ''}`} />
            <FlashStatus />
            <SectionCard title={`Status: ${task.status_label}`}>
                <div className="grid gap-3">
                    <p>
                        Price: <strong>{task.price}</strong>
                        {task.charged && <> · Charged so far: {task.charged}</>}
                    </p>
                    {task.needs_card && (
                        <div>
                            <p>
                                {task.status === 'payment_failed'
                                    ? "Your card didn't go through. Add another card to pay for this job."
                                    : 'Add your card to send the job to the agency. It is only charged when you confirm the job is done.'}
                            </p>
                            <button
                                type="button"
                                className="bg-brand-green mt-2 rounded-xl px-4 py-2 font-semibold text-white"
                                onClick={() => router.post(`/get-help/tasks/${task.id}/card`)}
                            >
                                Add a card
                            </button>
                        </div>
                    )}
                    {task.approve && (
                        <div>
                            <p>
                                {task.agency?.name} can do this job for {task.price}. Confirm them, or cancel below at no cost.
                            </p>
                            <button
                                type="button"
                                className="bg-brand-green mt-2 rounded-xl px-4 py-2 font-semibold text-white"
                                onClick={() => router.post(`/get-help/tasks/${task.id}/approve`, {}, { preserveScroll: true })}
                            >
                                Confirm {task.agency?.name}
                            </button>
                        </div>
                    )}
                    {suggestions.map((s) => (
                        <div key={s.offer} className="rounded-xl bg-amber-50 p-3">
                            <p>
                                {s.agency} can't do your time, but can do {s.when} ({s.price}).
                            </p>
                            <div className="mt-2 flex gap-2">
                                <button
                                    type="button"
                                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                                    onClick={() =>
                                        router.post(`/get-help/tasks/${task.id}/suggestion/${s.offer}`, { take: true }, { preserveScroll: true })
                                    }
                                >
                                    Take that time
                                </button>
                                <button
                                    type="button"
                                    className="border-brand-line rounded-xl border px-4 py-2"
                                    onClick={() =>
                                        router.post(`/get-help/tasks/${task.id}/suggestion/${s.offer}`, { take: false }, { preserveScroll: true })
                                    }
                                >
                                    No, ask the next agency
                                </button>
                            </div>
                        </div>
                    ))}
                    {task.disputed && (
                        <p className="rounded-xl bg-amber-50 p-3">
                            You told us: “{task.disputed}”. Nothing is charged while the SoldSolo team looks at it.
                        </p>
                    )}
                    {task.resolution && <p>SoldSolo's decision: {task.resolution}</p>}
                    {task.waiting_for && (
                        <p>
                            Waiting for {task.waiting_for} to accept{task.waiting_until ? `, by ${task.waiting_until}` : ''}. If they can't, we ask
                            the next agency.
                        </p>
                    )}
                    {task.agreement_wait && (
                        <p>We'll send the task agreement to sign on {task.agreement_wait}, after you've had time to read the guide we emailed you.</p>
                    )}
                    {task.sign_url && (
                        <p>
                            <a href={task.sign_url} className="bg-brand-green inline-block rounded-xl px-4 py-2 font-semibold text-white">
                                Sign the task agreement
                            </a>
                        </p>
                    )}
                    {task.status === 'done' && (
                        <div className="grid gap-2">
                            <p>The agency says the job is done{task.done_note ? `: ${task.done_note}` : '.'}</p>
                            <p className="text-brand-muted text-sm">
                                If something is wrong, contact us before you confirm. Otherwise it is confirmed automatically after 48 hours.
                            </p>
                            <div>
                                <button
                                    type="button"
                                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                                    onClick={() => router.post(`/get-help/tasks/${task.id}/confirm`, {}, { preserveScroll: true })}
                                >
                                    Confirm it was done
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </SectionCard>

            {(can_review || review) && (
                <SectionCard title="Your review">
                    {review ? <ReviewList reviews={[review]} agency={task.agency?.name ?? 'The agency'} /> : <ReviewForm id={task.id} />}
                </SectionCard>
            )}
            {task.proof && (
                <SectionCard title="What the agency did">
                    <Proof proof={task.proof} />
                </SectionCard>
            )}
            {task.status === 'done' && (
                <SectionCard title="Something wrong?">
                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            dispute.post(`/get-help/tasks/${task.id}/dispute`, { preserveScroll: true });
                        }}
                    >
                        <p className="text-sm">Tell us before you confirm. Nothing is charged while the SoldSolo team looks at it.</p>
                        <label className="text-sm font-medium">
                            What went wrong?
                            <textarea
                                className={field}
                                rows={3}
                                value={dispute.data.reason}
                                maxLength={2000}
                                onChange={(e) => dispute.setData('reason', e.target.value)}
                                required
                            />
                        </label>
                        <InputError message={dispute.errors.reason} />
                        <div>
                            <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                                Tell SoldSolo
                            </button>
                        </div>
                    </form>
                </SectionCard>
            )}
            {checklist.length > 0 && task.agency && (
                <SectionCard title="The agent's checklist">
                    <ul className="grid gap-1 text-sm">
                        {checklist.map((c) => (
                            <li key={c.label}>
                                {c.done ? '✓' : '○'} {c.label}
                                <span className="sr-only">{c.done ? ': done' : ': not done yet'}</span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {(task.can_message || messages.length > 0) && (
                <SectionCard title="Messages with the agency">
                    <TaskMessages messages={messages} url={`/get-help/tasks/${task.id}/messages`} canSend={task.can_message} mine="seller" />
                </SectionCard>
            )}
            {task.agency && (
                <SectionCard title="Your agency">
                    <AgencyCard agency={task.agency} />
                </SectionCard>
            )}

            {task.can_cancel && (
                <SectionCard title="Cancel this job">
                    <form onSubmit={submitCancel} className="grid gap-2">
                        {task.late_cancel && <p className="text-sm">The job is less than 24 hours away, so half the price will be charged.</p>}
                        <label className="text-sm font-medium">
                            Why are you cancelling?
                            <input
                                className={field}
                                value={cancel.data.reason}
                                maxLength={300}
                                onChange={(e) => cancel.setData('reason', e.target.value)}
                                required
                            />
                        </label>
                        <InputError message={cancel.errors.reason} />
                        <div>
                            <button type="submit" disabled={cancel.processing} className="border-brand-line rounded-xl border px-4 py-2">
                                Cancel the job
                            </button>
                        </div>
                    </form>
                </SectionCard>
            )}
            <p>
                <Link href="/get-help" className="underline">
                    Back to Get Help
                </Link>
            </p>
        </BackOfficeShell>
    );
}
