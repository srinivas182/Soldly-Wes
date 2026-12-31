import { Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, FileText, Mail, MessageSquare, Phone, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { CallOutcome } from '@/components/soldly/call-outcome';
import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';

export interface PanelDeal {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string;
    stage: string;
    stage_label: string;
    expected_price: number | null;
    commission_percent: string | null;
    next_action: string | null;
    next_action_at: string | null;
    agent: string | null;
    source: string;
    message: string | null;
}

export interface Panel {
    deal: PanelDeal;
    timeline: { kind: string; body: string; by: string | null; at: string }[];
    conversation: number | null;
    suggested?: { text: string; at: string; when: string } | null;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const action = 'border-brand-line hover:bg-brand-mint inline-flex items-center gap-1.5 rounded-xl border bg-white px-3 py-2 text-sm font-medium';

/**
 * A prospect in a panel over the board (Sprint 50.3): who they are, one-tap actions, the next step, the stage,
 * a quick note and one timeline of everything that happened. The board stays where it was.
 */
export function DealPanel({ panel, area, stages, onClose }: { panel: Panel; area: string; stages: Record<string, string>; onClose: () => void }) {
    const d = panel.deal;
    const base = `/${area}/pipeline/${d.id}`;
    const closeRef = useRef<HTMLButtonElement>(null);
    const [booking, setBooking] = useState(false);
    const [calling, setCalling] = useState(false);
    const next = useForm({ next_action: d.next_action ?? '', next_action_at: d.next_action_at ?? '' });
    const note = useForm({ kind: 'note', body: '' });
    const appraisal = useForm({ starts_at: '', location: d.address, minutes: 45 });

    useEffect(() => {
        closeRef.current?.focus();
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', esc);
        return () => window.removeEventListener('keydown', esc);
    }, [onClose]);

    useLockBodyScroll();

    const keep = { preserveScroll: true, preserveState: true };

    return (
        <div className="fixed inset-0 z-50 flex justify-end">
            <button
                type="button"
                aria-label="Close the panel"
                className="absolute inset-0 cursor-default bg-black/20"
                tabIndex={-1}
                onClick={onClose}
            />
            <aside
                role="dialog"
                aria-modal="true"
                aria-labelledby="panel-title"
                className="relative flex h-full w-full flex-col overflow-y-auto overscroll-contain bg-white shadow-2xl sm:w-[480px]"
            >
                <header className="border-brand-line sticky top-0 z-10 border-b bg-white p-4">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 id="panel-title" className="text-xl font-bold">
                                {d.name}
                            </h2>
                            <p className="text-brand-muted text-sm">{d.address}</p>
                            <p className="mt-1 text-sm">
                                <span className="bg-brand-mint text-brand-green rounded-full px-2 py-0.5 text-xs font-semibold">{d.stage_label}</span>
                                {d.expected_price ? ` · $${d.expected_price.toLocaleString('en-AU')}` : ''}
                                {d.agent ? ` · ${d.agent}` : ''}
                                {` · ${d.source}`}
                            </p>
                        </div>
                        <button ref={closeRef} type="button" aria-label="Close" className="hover:bg-brand-mint rounded-full p-2" onClick={onClose}>
                            <X className="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {d.phone && (
                            <a
                                href={`tel:${d.phone.replace(/\s/g, '')}`}
                                className={action}
                                onClick={() => window.setTimeout(() => setCalling(true), 800)}
                            >
                                <Phone className="size-4" aria-hidden="true" /> Call
                            </a>
                        )}
                        {d.phone && (
                            <a href={`sms:${d.phone.replace(/\s/g, '')}`} className={action}>
                                <MessageSquare className="size-4" aria-hidden="true" /> Text
                            </a>
                        )}
                        {panel.conversation ? (
                            <Link href={`/${area}/inbox/${panel.conversation}`} className={action}>
                                <Mail className="size-4" aria-hidden="true" /> Messages
                            </Link>
                        ) : (
                            d.email && (
                                <a href={`mailto:${d.email}`} className={action}>
                                    <Mail className="size-4" aria-hidden="true" /> Email
                                </a>
                            )
                        )}
                        <button type="button" className={action} aria-expanded={booking} onClick={() => setBooking((b) => !b)}>
                            <CalendarPlus className="size-4" aria-hidden="true" /> Book appraisal
                        </button>
                        <button type="button" className={action} onClick={() => router.post(`${base}/proposals`)}>
                            <FileText className="size-4" aria-hidden="true" /> Create proposal
                        </button>
                    </div>
                    {booking && (
                        <form
                            className="mt-3 grid gap-2 sm:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                appraisal.post(`${base}/appraisals`, { ...keep, onSuccess: () => setBooking(false) });
                            }}
                        >
                            <label className="text-sm font-medium">
                                When
                                <input
                                    type="datetime-local"
                                    required
                                    className={field}
                                    value={appraisal.data.starts_at}
                                    onChange={(e) => appraisal.setData('starts_at', e.target.value)}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Where
                                <input
                                    required
                                    className={field}
                                    value={appraisal.data.location}
                                    onChange={(e) => appraisal.setData('location', e.target.value)}
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={appraisal.processing}
                                className="bg-brand-green rounded-xl px-4 py-2 text-sm font-semibold text-white sm:col-span-2"
                            >
                                Book it
                            </button>
                        </form>
                    )}
                </header>

                <div className="grid gap-5 p-4">
                    <section aria-labelledby="next-title">
                        <h3 id="next-title" className="font-semibold">
                            Next step
                        </h3>
                        {panel.suggested && (
                            <div className="bg-brand-mint mt-1 flex flex-wrap items-center justify-between gap-2 rounded-xl p-3 text-sm">
                                <p>
                                    <span className="font-semibold">Suggested:</span> {panel.suggested.text}, {panel.suggested.when}
                                </p>
                                <button
                                    type="button"
                                    className="bg-brand-green rounded-lg px-3 py-1 text-xs font-semibold text-white"
                                    onClick={() =>
                                        router.put(
                                            `${base}/next-step`,
                                            { next_action: panel.suggested?.text, next_action_at: panel.suggested?.at },
                                            keep,
                                        )
                                    }
                                >
                                    Use this
                                </button>
                            </div>
                        )}
                        <form
                            className="mt-1 grid gap-2 sm:grid-cols-[1fr_auto]"
                            onSubmit={(e) => {
                                e.preventDefault();
                                next.put(`${base}/next-step`, keep);
                            }}
                        >
                            <label className="text-sm">
                                <span className="sr-only">What to do next</span>
                                <input
                                    className={field}
                                    value={next.data.next_action}
                                    onChange={(e) => next.setData('next_action', e.target.value)}
                                    placeholder="e.g. Call to book an appraisal"
                                />
                            </label>
                            <label className="text-sm">
                                <span className="sr-only">When</span>
                                <input
                                    type="datetime-local"
                                    className={field}
                                    value={next.data.next_action_at}
                                    onChange={(e) => next.setData('next_action_at', e.target.value)}
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={next.processing}
                                className="border-brand-line rounded-xl border px-3 py-2 text-sm font-semibold sm:col-span-2 sm:justify-self-start"
                            >
                                Save next step
                            </button>
                        </form>
                    </section>

                    <label className="text-sm font-semibold">
                        Stage
                        <select
                            className={field}
                            value={d.stage}
                            onChange={(e) => e.target.value !== 'lost' && router.post(`${base}/stage`, { stage: e.target.value }, keep)}
                        >
                            {Object.entries(stages)
                                .filter(([k]) => k !== 'lost')
                                .map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                        </select>
                    </label>

                    <section aria-labelledby="note-title">
                        <h3 id="note-title" className="font-semibold">
                            Add to the timeline
                        </h3>
                        <form
                            className="mt-1 grid gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                note.post(`${base}/activities`, { ...keep, onSuccess: () => note.reset('body') });
                            }}
                        >
                            <div className="flex flex-wrap gap-1" role="group" aria-label="What happened">
                                {[
                                    ['note', 'Note'],
                                    ['call', 'Call'],
                                    ['email', 'Email'],
                                    ['sms', 'Text'],
                                    ['meeting', 'Meeting'],
                                ].map(([k, v]) => (
                                    <button
                                        key={k}
                                        type="button"
                                        aria-pressed={note.data.kind === k}
                                        className={`rounded-full border px-3 py-1 text-xs font-medium ${note.data.kind === k ? 'bg-brand-green border-brand-green text-white' : 'border-brand-line bg-white'}`}
                                        onClick={() => note.setData('kind', k)}
                                    >
                                        {v}
                                    </button>
                                ))}
                            </div>
                            <label className="text-sm">
                                <span className="sr-only">Details</span>
                                <textarea
                                    rows={3}
                                    required
                                    className={field}
                                    value={note.data.body}
                                    onChange={(e) => note.setData('body', e.target.value)}
                                    placeholder="What was said or done"
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={note.processing}
                                className="bg-brand-green justify-self-start rounded-xl px-4 py-2 text-sm font-semibold text-white"
                            >
                                Add
                            </button>
                        </form>
                    </section>

                    <section aria-labelledby="timeline-title">
                        <h3 id="timeline-title" className="font-semibold">
                            Timeline
                        </h3>
                        {panel.timeline.length === 0 ? (
                            <p className="text-brand-muted mt-1 text-sm">Nothing yet.</p>
                        ) : (
                            <ol className="border-brand-line mt-2 grid gap-3 border-l-2 pl-4">
                                {panel.timeline.map((t, i) => (
                                    <li key={i} className="text-sm">
                                        <p className="text-brand-muted text-xs">
                                            <span className="text-brand-ink font-semibold">{t.kind}</span> · {t.at}
                                            {t.by ? ` · ${t.by}` : ''}
                                        </p>
                                        <p className="whitespace-pre-line">{t.body}</p>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>

                    <Link href={base} className="text-sm underline">
                        Open the full page
                    </Link>
                </div>
            </aside>
            {calling && <CallOutcome base={base} name={d.name} onDone={() => setCalling(false)} />}
        </div>
    );
}
