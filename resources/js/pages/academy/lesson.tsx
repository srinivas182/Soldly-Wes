import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';
import { useState } from 'react';

import { LessonText } from '@/components/academy/lesson-text';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Result {
    score: number | null;
    passed: boolean;
    results: {
        id: number;
        question: string;
        options: string[];
        chosen: number | null;
        correct: boolean;
        answer: number;
        explanation: string | null;
    }[];
}

interface Props {
    area: AreaKey;
    course: { slug: string; title: string };
    lesson: {
        id: number;
        title: string;
        body: string | null;
        minutes: number;
        embed: string | null;
        player?: { kind: string; src: string; poster: string | null } | null;
        number: number;
        of: number;
    };
    questions: { id: number; question: string; options: string[]; level?: string }[];
    hasQuiz?: boolean;
    mastered?: boolean;
    level?: string;
    progress: { done: boolean; score: number | null; attempts: number };
    passMark: number;
    result: Result | null;
    previous: number | null;
    next: number | null;
}

/** A lesson: video, text, and a short quiz to finish it (Sprint 41.1). */
export default function AcademyLesson({
    area,
    course,
    lesson,
    questions,
    progress,
    passMark,
    result,
    previous,
    next,
    hasQuiz = questions.length > 0,
    mastered = false,
    level,
}: Props) {
    const [reviewing, setReviewing] = useState(result !== null);
    const base = `/${area}/academy/${course.slug}`;
    const form = useForm<{ answers: Record<number, number | null> }>({ answers: {} });
    const allAnswered = questions.every((q) => form.data.answers[q.id] !== undefined && form.data.answers[q.id] !== null);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`${base}/lessons/${lesson.id}/complete`, { preserveScroll: true, onSuccess: () => (form.reset(), setReviewing(true)) });
    };

    return (
        <BackOfficeShell area={area} title={lesson.title}>
            <p className="mb-2 text-sm">
                <Link href={`/${area}/academy`} className="underline">
                    Academy
                </Link>{' '}
                /{' '}
                <Link href={base} className="underline">
                    {course.title}
                </Link>
            </p>
            <h1 className="mb-1 text-2xl font-bold">{lesson.title}</h1>
            <p className="text-brand-muted mb-4 text-sm">
                Lesson {lesson.number} of {lesson.of} · {lesson.minutes} min{progress.done ? ' · Finished' : ''}
            </p>
            {lesson.player?.kind === 'file' ? (
                <div className="mb-5 aspect-video w-full max-w-3xl overflow-hidden rounded-2xl bg-black">
                    <video
                        src={lesson.player.src}
                        poster={lesson.player.poster ?? undefined}
                        controls
                        playsInline
                        preload="metadata"
                        className="size-full"
                        aria-label={`Video: ${lesson.title}`}
                    />
                </div>
            ) : (
                lesson.embed && (
                    <div className="mb-5 aspect-video w-full max-w-3xl overflow-hidden rounded-2xl bg-black">
                        <iframe
                            src={lesson.embed}
                            title={`Video: ${lesson.title}`}
                            className="size-full"
                            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                            allowFullScreen
                            loading="lazy"
                            referrerPolicy="strict-origin-when-cross-origin"
                        />
                    </div>
                )
            )}
            <div className="mb-6 max-w-3xl">
                <LessonText body={lesson.body} />
            </div>

            <SectionCard title={hasQuiz ? 'Check your understanding' : 'Finish this lesson'} className="mb-5 max-w-3xl">
                {hasQuiz && level && !mastered && (
                    <p className="text-brand-muted mb-3 text-sm">
                        Your level for this lesson: <strong className="text-brand-ink">{level}</strong>. Questions get harder as you answer well, and
                        you won't see one again once you've got it right.
                    </p>
                )}
                {reviewing && result ? (
                    <div>
                        <div
                            role="status"
                            aria-live="polite"
                            className={`mb-4 rounded-xl p-3 text-sm ${result.passed ? 'bg-emerald-50' : 'bg-amber-50'}`}
                        >
                            {result.score === null
                                ? 'Lesson finished.'
                                : result.passed
                                  ? `You scored ${result.score}%. ${progress.done ? 'Lesson finished.' : ''}`
                                  : `You scored ${result.score}%. You need ${passMark}% to finish. Try a new set of questions.`}
                        </div>
                        <ol className="mb-4 space-y-4">
                            {result.results.map((r, i) => (
                                <li key={r.id}>
                                    <p className="mb-1 flex gap-2 font-medium">
                                        {r.correct ? (
                                            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-emerald-600" aria-label="Correct" />
                                        ) : (
                                            <XCircle className="mt-0.5 size-5 shrink-0 text-red-600" aria-label="Not quite" />
                                        )}
                                        {i + 1}. {r.question}
                                    </p>
                                    <ul className="ml-7 space-y-1 text-sm">
                                        {r.options.map((o, oi) => (
                                            <li
                                                key={oi}
                                                className={
                                                    oi === r.answer
                                                        ? 'font-semibold text-emerald-700'
                                                        : oi === r.chosen
                                                          ? 'text-red-700 line-through'
                                                          : ''
                                                }
                                            >
                                                {o}
                                                {oi === r.answer && ' (right answer)'}
                                                {oi === r.chosen && oi !== r.answer && ' (your answer)'}
                                            </li>
                                        ))}
                                    </ul>
                                    {r.explanation && <p className="text-brand-muted mt-1 ml-7 text-sm">{r.explanation}</p>}
                                </li>
                            ))}
                        </ol>
                        {questions.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setReviewing(false)}
                                className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                {result.passed ? 'Keep practising: new questions' : 'Try new questions'}
                            </button>
                        )}
                    </div>
                ) : mastered ? (
                    <div>
                        <p className="mb-3 text-sm">
                            <strong>Mastered.</strong> You've answered every question for this lesson correctly. New questions appear here as HQ adds
                            them.
                        </p>
                        {!progress.done && (
                            <button
                                type="button"
                                disabled={form.processing}
                                onClick={() =>
                                    form.post(`${base}/lessons/${lesson.id}/complete`, { preserveScroll: true, onSuccess: () => setReviewing(true) })
                                }
                                className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Mark as finished
                            </button>
                        )}
                    </div>
                ) : (
                    <form onSubmit={submit}>
                        {questions.map((q, qi) => (
                            <fieldset key={q.id} className="mb-4">
                                <legend className="mb-2 font-medium">
                                    {qi + 1}. {q.question}
                                    {q.level && <span className="ml-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal">{q.level}</span>}
                                </legend>
                                <div className="flex flex-col gap-1">
                                    {q.options.map((o, oi) => (
                                        <label key={oi} className="flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-2 hover:bg-gray-50">
                                            <input
                                                type="radio"
                                                name={`q-${q.id}`}
                                                checked={form.data.answers[q.id] === oi}
                                                onChange={() => form.setData('answers', { ...form.data.answers, [q.id]: oi })}
                                            />
                                            <span>{o}</span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                        {(form.errors as Record<string, string>).answers && (
                            <p role="alert" className="mb-2 text-sm text-red-700">
                                {(form.errors as Record<string, string>).answers}
                            </p>
                        )}
                        <button
                            type="submit"
                            disabled={form.processing || (questions.length > 0 && !allAnswered)}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                        >
                            {questions.length > 0 ? 'Check my answers' : 'Mark as finished'}
                        </button>
                        {questions.length > 0 && !allAnswered && (
                            <p className="text-brand-muted mt-2 text-xs">Answer every question to check them.</p>
                        )}
                    </form>
                )}
            </SectionCard>

            <nav aria-label="Lessons" className="flex max-w-3xl flex-wrap justify-between gap-2 text-sm">
                {previous ? (
                    <Link
                        href={`${base}/lessons/${previous}`}
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4"
                    >
                        Previous lesson
                    </Link>
                ) : (
                    <span />
                )}
                {next ? (
                    <Link
                        href={`${base}/lessons/${next}`}
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4"
                    >
                        Next lesson
                    </Link>
                ) : (
                    <Link href={base} className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4">
                        Back to the course
                    </Link>
                )}
            </nav>
        </BackOfficeShell>
    );
}
