import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';

export type EditorQuestion = {
    id?: number;
    level?: number;
    question: string;
    options: string[];
    answer: number;
    explanation: string | null;
};

type LessonData = {
    title: string;
    body: string;
    video_url: string;
    minutes: number;
    questions: EditorQuestion[];
};

export interface EditorLesson {
    id: number;
    title: string;
    body: string | null;
    minutes: number;
    video_url: string | null;
    questions: EditorQuestion[];
}

export interface EditorCourse {
    id: number;
    title: string;
    summary: string | null;
    topic: string;
    level: string;
    status: string;
    ai_draft: boolean;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';
const pill = 'border-brand-line inline-flex min-h-9 items-center rounded-full border bg-white px-3 text-sm';

/**
 * The course editor (Sprint 41.1). HQ uses it under /admin/academy; agencies HQ allows use it from 41.4.
 * `base` is where the course and lesson routes live.
 */
export function CourseEditor({
    base,
    course,
    lessons,
    topics,
    levels,
    aiAvailable = false,
    reviewCount = 0,
}: {
    base: string;
    course: EditorCourse;
    lessons: EditorLesson[];
    topics: Record<string, string>;
    levels: Record<string, string>;
    aiAvailable?: boolean;
    reviewCount?: number;
}) {
    const meta = useForm({ title: course.title, summary: course.summary ?? '', topic: course.topic, level: course.level });
    const [adding, setAdding] = useState(lessons.length === 0);
    const status = useForm<{ status: string }>({ status: course.status });

    return (
        <>
            {course.ai_draft && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">
                    Written by the AI course builder. Read every lesson and fix anything that's wrong before you publish.
                </p>
            )}
            <div className="mb-5 flex flex-wrap items-center gap-2 text-sm">
                <span>
                    Status: <strong>{course.status === 'published' ? 'Published' : 'Draft'}</strong>
                </span>
                <button
                    type="button"
                    className={pill}
                    onClick={() =>
                        router.put(
                            `${base}/courses/${course.id}/status`,
                            { status: course.status === 'published' ? 'draft' : 'published' },
                            { preserveScroll: true },
                        )
                    }
                >
                    {course.status === 'published' ? 'Back to draft' : 'Publish'}
                </button>
                <button
                    type="button"
                    className={`${pill} text-red-700`}
                    onClick={() => {
                        if (window.confirm('Delete this course and its lessons? Progress on it is lost.')) {
                            router.delete(`${base}/courses/${course.id}`);
                        }
                    }}
                >
                    Delete course
                </button>
                {status.errors.status && <span className="text-red-700">{status.errors.status}</span>}
            </div>

            <SectionCard title="About the course" className="mb-5 max-w-3xl">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        meta.put(`${base}/courses/${course.id}`, { preserveScroll: true });
                    }}
                    className="grid gap-3"
                >
                    <label className="text-sm">
                        Title
                        <input
                            className={field}
                            value={meta.data.title}
                            onChange={(e) => meta.setData('title', e.target.value)}
                            required
                            maxLength={120}
                        />
                    </label>
                    <label className="text-sm">
                        Summary
                        <textarea
                            className={field}
                            rows={2}
                            value={meta.data.summary}
                            onChange={(e) => meta.setData('summary', e.target.value)}
                            maxLength={400}
                        />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm">
                            Topic
                            <select className={field} value={meta.data.topic} onChange={(e) => meta.setData('topic', e.target.value)}>
                                {Object.entries(topics).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-sm">
                            Level
                            <select className={field} value={meta.data.level} onChange={(e) => meta.setData('level', e.target.value)}>
                                {Object.entries(levels).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <button
                        type="submit"
                        disabled={meta.processing}
                        className="bg-brand-ink min-h-10 justify-self-start rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Save
                    </button>
                </form>
            </SectionCard>

            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">Lessons</h2>
                {reviewCount > 0 && (
                    <a href={`${base}/review`} className="rounded-full bg-amber-100 px-3 py-1 text-sm font-medium">
                        {reviewCount} AI questions to review
                    </a>
                )}
            </div>
            <ol className="mb-4 flex max-w-3xl flex-col gap-3">
                {lessons.map((l, i) => (
                    <li key={l.id}>
                        <LessonForm
                            base={base}
                            courseId={course.id}
                            lesson={l}
                            number={i + 1}
                            first={i === 0}
                            last={i === lessons.length - 1}
                            aiAvailable={aiAvailable}
                        />
                    </li>
                ))}
            </ol>
            {adding ? (
                <LessonForm base={base} courseId={course.id} lesson={null} number={lessons.length + 1} first last onDone={() => setAdding(false)} />
            ) : (
                <button type="button" className={pill} onClick={() => setAdding(true)}>
                    Add a lesson
                </button>
            )}
        </>
    );
}

function LessonForm({
    base,
    courseId,
    lesson,
    number,
    first,
    last,
    onDone,
    aiAvailable = false,
}: {
    base: string;
    courseId: number;
    lesson: EditorLesson | null;
    number: number;
    first: boolean;
    last: boolean;
    onDone?: () => void;
    aiAvailable?: boolean;
}) {
    const [open, setOpen] = useState(lesson === null);
    const form = useForm<LessonData>({
        title: lesson?.title ?? '',
        body: lesson?.body ?? '',
        video_url: lesson?.video_url ?? '',
        minutes: lesson?.minutes ?? 5,
        questions: lesson?.questions ?? [],
    });
    const setQuestion = (i: number, q: Partial<EditorQuestion>) =>
        form.setData(
            'questions',
            form.data.questions.map((x, j) => (j === i ? { ...x, ...q } : x)),
        );
    const errors = form.errors as Record<string, string>;

    if (!open && lesson) {
        return (
            <div className="border-brand-line flex flex-wrap items-center gap-2 rounded-2xl border bg-white p-3 text-sm">
                <span className="flex-1 font-medium">
                    {number}. {lesson.title}
                    <span className="text-brand-muted block text-xs font-normal">
                        {lesson.minutes} min{lesson.video_url ? ' · video' : ''} · {lesson.questions.length} questions (
                        {levelCounts(lesson.questions)})
                    </span>
                </span>
                <button type="button" className={pill} onClick={() => setOpen(true)}>
                    Edit
                </button>
                {aiAvailable && (
                    <button
                        type="button"
                        className={pill}
                        title="The AI writes 2 easy, 2 medium and 2 hard questions for you to review"
                        onClick={() => router.post(`${base}/lessons/${lesson.id}/more-questions`, {}, { preserveScroll: true })}
                    >
                        More questions with AI
                    </button>
                )}
                <button
                    type="button"
                    className={pill}
                    disabled={first}
                    aria-label={`Move ${lesson.title} up`}
                    onClick={() => router.post(`${base}/lessons/${lesson.id}/move`, { direction: 'up' }, { preserveScroll: true })}
                >
                    Up
                </button>
                <button
                    type="button"
                    className={pill}
                    disabled={last}
                    aria-label={`Move ${lesson.title} down`}
                    onClick={() => router.post(`${base}/lessons/${lesson.id}/move`, { direction: 'down' }, { preserveScroll: true })}
                >
                    Down
                </button>
            </div>
        );
    }

    return (
        <form
            className="border-brand-line grid gap-3 rounded-2xl border bg-white p-4"
            onSubmit={(e) => {
                e.preventDefault();
                const done = () => {
                    setOpen(false);
                    onDone?.();
                };
                if (lesson) {
                    form.put(`${base}/lessons/${lesson.id}`, { preserveScroll: true, onSuccess: done });
                } else {
                    form.post(`${base}/courses/${courseId}/lessons`, { preserveScroll: true, onSuccess: () => (form.reset(), done()) });
                }
            }}
        >
            <h3 className="font-semibold">{lesson ? `Lesson ${number}` : 'New lesson'}</h3>
            <label className="text-sm">
                Title
                <input className={field} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required maxLength={120} />
            </label>
            <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
                <label className="text-sm">
                    YouTube or Vimeo link (optional)
                    <input
                        className={field}
                        value={form.data.video_url}
                        onChange={(e) => form.setData('video_url', e.target.value)}
                        placeholder="https://www.youtube.com/watch?v=…"
                        inputMode="url"
                    />
                    {errors.video_url && <span className="text-xs text-red-700">{errors.video_url}</span>}
                </label>
                <label className="text-sm">
                    Minutes
                    <input
                        className={field}
                        type="number"
                        min={1}
                        max={240}
                        value={form.data.minutes}
                        onChange={(e) => form.setData('minutes', Number(e.target.value))}
                    />
                </label>
            </div>
            <label className="text-sm">
                Lesson text
                <textarea className={field} rows={8} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                <span className="text-brand-muted text-xs">Leave a blank line between paragraphs. Start a line with "- " for a list.</span>
            </label>

            <fieldset className="grid gap-3">
                <legend className="mb-1 text-sm font-semibold">Quiz</legend>
                {form.data.questions.map((q, i) => (
                    <div key={i} className="rounded-xl bg-gray-50 p-3">
                        <label className="text-sm">
                            Question {i + 1}
                            <input
                                className={field}
                                value={q.question}
                                onChange={(e) => setQuestion(i, { question: e.target.value })}
                                required
                                maxLength={300}
                            />
                        </label>
                        <p className="mt-2 text-xs">Answers (choose the right one)</p>
                        {q.options.map((o, oi) => (
                            <div key={oi} className="mt-1 flex items-center gap-2">
                                <input
                                    type="radio"
                                    name={`answer-${lesson?.id ?? 'new'}-${i}`}
                                    checked={q.answer === oi}
                                    onChange={() => setQuestion(i, { answer: oi })}
                                    aria-label={`Answer ${oi + 1} is right`}
                                />
                                <input
                                    className="border-brand-line block w-full rounded-lg border bg-white px-2 py-1 text-sm"
                                    value={o}
                                    aria-label={`Answer ${oi + 1}`}
                                    required
                                    maxLength={200}
                                    onChange={(e) => setQuestion(i, { options: q.options.map((x, k) => (k === oi ? e.target.value : x)) })}
                                />
                                {q.options.length > 2 && (
                                    <button
                                        type="button"
                                        className="text-xs underline"
                                        onClick={() =>
                                            setQuestion(i, {
                                                options: q.options.filter((_, k) => k !== oi),
                                                answer: q.answer >= oi && q.answer > 0 ? q.answer - 1 : q.answer,
                                            })
                                        }
                                    >
                                        Remove
                                    </button>
                                )}
                            </div>
                        ))}
                        <div className="mt-2 flex flex-wrap gap-2">
                            {q.options.length < 5 && (
                                <button type="button" className="text-xs underline" onClick={() => setQuestion(i, { options: [...q.options, ''] })}>
                                    Add an answer
                                </button>
                            )}
                            <button
                                type="button"
                                className="text-xs text-red-700 underline"
                                onClick={() =>
                                    form.setData(
                                        'questions',
                                        form.data.questions.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                Remove question
                            </button>
                        </div>
                        <label className="mt-2 block text-sm">
                            Level
                            <select className={field} value={q.level ?? 1} onChange={(e) => setQuestion(i, { level: Number(e.target.value) })}>
                                <option value={1}>Easy</option>
                                <option value={2}>Medium</option>
                                <option value={3}>Hard</option>
                            </select>
                        </label>
                        <label className="mt-2 block text-sm">
                            Why it's right (shown after answering)
                            <input
                                className={field}
                                value={q.explanation ?? ''}
                                onChange={(e) => setQuestion(i, { explanation: e.target.value })}
                                maxLength={400}
                            />
                        </label>
                        {errors[`questions.${i}.answer`] && <span className="text-xs text-red-700">{errors[`questions.${i}.answer`]}</span>}
                    </div>
                ))}
                {form.data.questions.length < 30 && (
                    <button
                        type="button"
                        className={`${pill} justify-self-start`}
                        onClick={() =>
                            form.setData('questions', [...form.data.questions, { question: '', options: ['', ''], answer: 0, explanation: '' }])
                        }
                    >
                        Add a question
                    </button>
                )}
            </fieldset>

            <div className="flex flex-wrap gap-2">
                <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white">
                    {lesson ? 'Save lesson' : 'Add lesson'}
                </button>
                <button
                    type="button"
                    className={pill}
                    onClick={() => {
                        form.reset();
                        setOpen(false);
                        onDone?.();
                    }}
                >
                    Cancel
                </button>
                {lesson && (
                    <button
                        type="button"
                        className={`${pill} text-red-700`}
                        onClick={() => {
                            if (window.confirm('Delete this lesson?')) {
                                router.delete(`${base}/lessons/${lesson.id}`, { preserveScroll: true });
                            }
                        }}
                    >
                        Delete lesson
                    </button>
                )}
            </div>
        </form>
    );
}

/** "2 easy, 2 medium, 2 hard" for a lesson's live questions. */
function levelCounts(questions: EditorQuestion[]): string {
    const n = (lv: number) => questions.filter((q) => (q.level ?? 1) === lv).length;

    return `${n(1)} easy, ${n(2)} medium, ${n(3)} hard`;
}
