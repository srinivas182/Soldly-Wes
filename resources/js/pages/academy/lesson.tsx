import { Link, useForm } from '@inertiajs/react';

import { LessonText } from '@/components/academy/lesson-text';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Result {
    score: number | null;
    passed: boolean;
    results: { id: number; correct: boolean; answer: number; explanation: string | null }[];
}

interface Props {
    area: AreaKey;
    course: { slug: string; title: string };
    lesson: { id: number; title: string; body: string | null; minutes: number; embed: string | null; number: number; of: number };
    questions: { id: number; question: string; options: string[] }[];
    progress: { done: boolean; score: number | null; attempts: number };
    passMark: number;
    result: Result | null;
    previous: number | null;
    next: number | null;
}

/** A lesson: video, text, and a short quiz to finish it (Sprint 41.1). */
export default function AcademyLesson({ area, course, lesson, questions, progress, passMark, result, previous, next }: Props) {
    const base = `/${area}/academy/${course.slug}`;
    const form = useForm<{ answers: Record<number, number | null> }>({ answers: {} });
    const marked = result ? new Map(result.results.map((r) => [r.id, r])) : null;
    const allAnswered = questions.every((q) => form.data.answers[q.id] !== undefined && form.data.answers[q.id] !== null);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`${base}/lessons/${lesson.id}/complete`, { preserveScroll: true });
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
            {lesson.embed && (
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
            )}
            <div className="mb-6 max-w-3xl">
                <LessonText body={lesson.body} />
            </div>

            <SectionCard title={questions.length > 0 ? 'Check your understanding' : 'Finish this lesson'} className="mb-5 max-w-3xl">
                <form onSubmit={submit}>
                    {questions.map((q, qi) => {
                        const r = marked?.get(q.id);

                        return (
                            <fieldset key={q.id} className="mb-4">
                                <legend className="mb-2 font-medium">
                                    {qi + 1}. {q.question}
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
                                            <span>
                                                {o}
                                                {r && r.answer === oi && (
                                                    <span className="ml-2 text-sm font-semibold text-emerald-700">Right answer</span>
                                                )}
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                {r && (
                                    <p className={`mt-1 text-sm ${r.correct ? 'text-emerald-700' : 'text-red-700'}`}>
                                        {r.correct ? 'Correct.' : 'Not quite.'} {r.explanation}
                                    </p>
                                )}
                            </fieldset>
                        );
                    })}
                    <div role="status" aria-live="polite" className="mb-3 text-sm">
                        {result &&
                            (result.score === null
                                ? 'Lesson finished.'
                                : result.passed
                                  ? `You scored ${result.score}%. Lesson finished.`
                                  : `You scored ${result.score}%. You need ${passMark}% to finish. Have another go.`)}
                    </div>
                    <button
                        type="submit"
                        disabled={form.processing || (questions.length > 0 && !allAnswered)}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        {questions.length > 0 ? 'Check my answers' : 'Mark as finished'}
                    </button>
                    {questions.length > 0 && !allAnswered && <p className="text-brand-muted mt-2 text-xs">Answer every question to check them.</p>}
                </form>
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
