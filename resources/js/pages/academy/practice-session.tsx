import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Feedback {
    scores?: Record<string, number>;
    went_well?: string[];
    do_better?: string[];
    try_saying?: string | null;
}

interface Props {
    area: AreaKey;
    session: {
        id: number;
        scenario: string;
        blurb: string;
        role: string;
        difficulty: string;
        who?: string | null;
        name?: string | null;
        example: Record<string, string | number | null>;
        turns: { who: 'agent' | 'ai'; text: string }[];
        status: 'active' | 'finished';
        score: number | null;
        feedback: Feedback | null;
        turnsLeft: number;
    };
}

const AREAS: Record<string, string> = {
    rapport: 'Rapport',
    discovery: 'Questions and listening',
    value: 'Showing value',
    objections: 'Handling concerns',
    closing: 'Next step',
};

/** A practice role-play in progress, then its score and feedback (Sprint 41.3). */
export default function PracticeSession({ area, session }: Props) {
    const form = useForm({ text: '' });
    const errors = form.errors as Record<string, string>;
    const end = useRef<HTMLDivElement>(null);
    const role = session.role.charAt(0).toUpperCase() + session.role.slice(1);
    const ex = session.example;
    const example = [
        ex.type && `${ex.bedrooms ?? '?'}-bedroom ${ex.type}`,
        ex.suburb && `in ${ex.suburb}${ex.state ? ` ${ex.state}` : ''}`,
        ex.price_guide && `price guide ${ex.price_guide}`,
    ]
        .filter(Boolean)
        .join(', ');

    useEffect(() => {
        end.current?.scrollIntoView?.({ block: 'nearest' });
    }, [session.turns.length]);

    return (
        <BackOfficeShell area={area} title={session.scenario}>
            <p className="mb-2 text-sm">
                <Link href={`/${area}/academy/practice`} className="underline">
                    Practice
                </Link>
            </p>
            <h1 className="mb-1 text-2xl font-bold">{session.scenario}</h1>
            <p className="text-brand-muted mb-4 max-w-3xl text-sm">
                {session.blurb} You're talking to {session.name ?? `the ${session.role}`}
                {session.who ? `, ${session.who}` : ''}
                {example ? ` (${example})` : ''}. Level: {session.difficulty}.
            </p>

            <section aria-label="Conversation" className="border-brand-line mb-4 max-w-3xl rounded-2xl border bg-white p-4">
                <ol className="flex flex-col gap-3" aria-live="polite">
                    {session.turns.map((t, i) => (
                        <li
                            key={i}
                            className={`max-w-[85%] rounded-2xl px-3 py-2 text-sm ${t.who === 'agent' ? 'bg-brand-ink self-end text-white' : 'self-start bg-gray-100'}`}
                        >
                            <span className="sr-only">{t.who === 'agent' ? 'You' : role}: </span>
                            {t.text}
                        </li>
                    ))}
                    {form.processing && (
                        <li className="text-brand-muted self-start text-sm" role="status">
                            {role} is replying…
                        </li>
                    )}
                </ol>
                <div ref={end} />
            </section>

            {session.status === 'active' ? (
                <form
                    className="max-w-3xl"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/${area}/academy/practice/${session.id}/reply`, { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <label htmlFor="say" className="mb-1 block text-sm font-semibold">
                        What do you say?
                    </label>
                    <textarea
                        id="say"
                        rows={3}
                        maxLength={1000}
                        className="border-brand-line block w-full rounded-xl border bg-white p-3 text-sm"
                        value={form.data.text}
                        onChange={(e) => form.setData('text', e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && !e.shiftKey && form.data.text.trim() !== '') {
                                e.preventDefault();
                                (e.currentTarget.form as HTMLFormElement).requestSubmit();
                            }
                        }}
                    />
                    {(errors.text || errors.practice) && (
                        <p role="alert" className="mt-1 text-sm text-red-700">
                            {errors.text ?? errors.practice}
                        </p>
                    )}
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        <button
                            type="submit"
                            disabled={form.processing || form.data.text.trim() === ''}
                            className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                        >
                            Send
                        </button>
                        <button
                            type="button"
                            disabled={form.processing}
                            onClick={() => router.post(`/${area}/academy/practice/${session.id}/finish`, {}, { preserveScroll: true })}
                            className="border-brand-line min-h-11 rounded-full border bg-white px-5 text-sm"
                        >
                            Finish and get my score
                        </button>
                        <span className="text-brand-muted text-xs">{session.turnsLeft} messages left</span>
                    </div>
                </form>
            ) : (
                <SectionCard title={`Your score: ${session.score ?? 0}/100`} className="max-w-3xl">
                    {session.feedback?.scores && (
                        <dl className="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-5">
                            {Object.entries(AREAS).map(([k, label]) => (
                                <div key={k} className="rounded-xl bg-gray-50 p-2 text-center">
                                    <dt className="text-brand-muted text-xs">{label}</dt>
                                    <dd className="text-lg font-bold">{session.feedback?.scores?.[k] ?? 0}/20</dd>
                                </div>
                            ))}
                        </dl>
                    )}
                    {(session.feedback?.went_well?.length ?? 0) > 0 && (
                        <>
                            <h3 className="font-semibold">What went well</h3>
                            <ul className="mb-3 list-disc pl-5 text-sm">
                                {session.feedback?.went_well?.map((x, i) => (
                                    <li key={i}>{x}</li>
                                ))}
                            </ul>
                        </>
                    )}
                    {(session.feedback?.do_better?.length ?? 0) > 0 && (
                        <>
                            <h3 className="font-semibold">Do better next time</h3>
                            <ul className="mb-3 list-disc pl-5 text-sm">
                                {session.feedback?.do_better?.map((x, i) => (
                                    <li key={i}>{x}</li>
                                ))}
                            </ul>
                        </>
                    )}
                    {session.feedback?.try_saying && (
                        <p className="mb-3 rounded-xl bg-emerald-50 p-3 text-sm">
                            <strong>Try saying:</strong> “{session.feedback.try_saying}”
                        </p>
                    )}
                    <Link
                        href={`/${area}/academy/practice`}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Practise again
                    </Link>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
