import { Link, useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Question {
    id: number;
    question: string;
    options: string[];
    answer: number;
    explanation: string | null;
    level: number;
    lesson: string;
    course: string;
    course_id: number;
}

const LEVELS: Record<number, string> = { 1: 'Easy', 2: 'Medium', 3: 'Hard' };
const field = 'border-brand-line block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

/** Questions the AI wrote, waiting for a person before anyone is asked them (Sprint 42.2). */
export default function AcademyReview({ base, questions, area = 'admin' }: { base: string; questions: Question[]; area?: AreaKey }) {
    return (
        <BackOfficeShell area={area} title="Questions to review">
            <p className="mb-2 text-sm">
                <Link href={base} className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Questions to review"
                description="The AI wrote these to keep quizzes fresh. Fix anything that's wrong, then approve or reject. Nobody sees them until you approve."
            />
            <FlashStatus />
            {questions.length === 0 ? (
                <p className="rounded-2xl bg-white p-4 text-sm">Nothing to review right now.</p>
            ) : (
                <ol className="flex max-w-3xl flex-col gap-4">
                    {questions.map((q) => (
                        <li key={q.id}>
                            <ReviewCard base={base} q={q} />
                        </li>
                    ))}
                </ol>
            )}
        </BackOfficeShell>
    );
}

function ReviewCard({ base, q }: { base: string; q: Question }) {
    const form = useForm({
        decision: 'approve',
        question: q.question,
        options: q.options,
        answer: q.answer,
        explanation: q.explanation ?? '',
        level: q.level,
    });
    const errors = form.errors as Record<string, string>;
    const send = (decision: 'approve' | 'reject') => {
        form.transform((d) => ({ ...d, decision }));
        form.put(`${base}/questions/${q.id}`, { preserveScroll: true });
    };

    return (
        <form className="border-brand-line grid gap-2 rounded-2xl border bg-white p-4" onSubmit={(e) => (e.preventDefault(), send('approve'))}>
            <p className="text-brand-muted text-xs">
                {q.course} · {q.lesson}
            </p>
            <label className="text-sm">
                Question
                <input
                    className={field}
                    value={form.data.question}
                    onChange={(e) => form.setData('question', e.target.value)}
                    maxLength={300}
                    required
                />
            </label>
            <fieldset className="text-sm">
                <legend className="mb-1">Answers (choose the right one)</legend>
                {form.data.options.map((o, i) => (
                    <div key={i} className="mb-1 flex items-center gap-2">
                        <input
                            type="radio"
                            name={`a-${q.id}`}
                            checked={form.data.answer === i}
                            onChange={() => form.setData('answer', i)}
                            aria-label={`Answer ${i + 1} is right`}
                        />
                        <input
                            className={field}
                            value={o}
                            aria-label={`Answer ${i + 1}`}
                            maxLength={200}
                            required
                            onChange={(e) =>
                                form.setData(
                                    'options',
                                    form.data.options.map((x, k) => (k === i ? e.target.value : x)),
                                )
                            }
                        />
                    </div>
                ))}
            </fieldset>
            <div className="grid gap-2 sm:grid-cols-[1fr_9rem]">
                <label className="text-sm">
                    Why it's right
                    <input
                        className={field}
                        value={form.data.explanation}
                        onChange={(e) => form.setData('explanation', e.target.value)}
                        maxLength={400}
                    />
                </label>
                <label className="text-sm">
                    Level
                    <select className={field} value={form.data.level} onChange={(e) => form.setData('level', Number(e.target.value))}>
                        {Object.entries(LEVELS).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            {errors.answer && <p className="text-sm text-red-700">{errors.answer}</p>}
            <div className="flex flex-wrap gap-2">
                <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white">
                    Approve
                </button>
                <button
                    type="button"
                    disabled={form.processing}
                    onClick={() => send('reject')}
                    className="border-brand-line min-h-10 rounded-full border bg-white px-5 text-sm"
                >
                    Reject
                </button>
            </div>
        </form>
    );
}
