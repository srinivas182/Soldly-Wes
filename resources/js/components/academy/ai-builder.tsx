import { useForm } from '@inertiajs/react';

import { SectionCard } from '@/components/soldly/section-card';

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

/** The AI course builder form (Sprint 41.2). The course it writes is saved as a draft for review. */
export function AiBuilder({
    topics,
    levels,
    action,
    note,
    videosReady = false,
}: {
    topics: Record<string, string>;
    levels: Record<string, string>;
    action: string;
    note?: string;
    videosReady?: boolean;
}) {
    const form = useForm({
        topic: Object.keys(topics)[0] ?? 'selling',
        subject: '',
        audience: 'new',
        level: 'core',
        lessons: 4,
        notes: '',
        make_videos: false as boolean,
    });
    const errors = form.errors as Record<string, string>;

    return (
        <SectionCard title="Build a course with AI" className="mb-5 max-w-2xl">
            <p className="text-brand-muted mb-3 text-sm">
                Say what the course should teach. The AI writes the lessons and quizzes as a draft. Nothing reaches agents until you've read it and
                published it.
                {note ? ` ${note}` : ''}
            </p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(action);
                }}
                className="grid gap-3"
            >
                <label className="text-sm">
                    What should it teach?
                    <input
                        className={field}
                        value={form.data.subject}
                        onChange={(e) => form.setData('subject', e.target.value)}
                        placeholder="For example: handling the commission objection at a listing appointment"
                        required
                        minLength={5}
                        maxLength={200}
                    />
                    {errors.subject && <span className="text-xs text-red-700">{errors.subject}</span>}
                </label>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm">
                        Topic
                        <select className={field} value={form.data.topic} onChange={(e) => form.setData('topic', e.target.value)}>
                            {Object.entries(topics).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Who is it for?
                        <select className={field} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                            <option value="new">New agents</option>
                            <option value="experienced">Experienced agents</option>
                            <option value="principals">Principals and team leaders</option>
                        </select>
                    </label>
                    <label className="text-sm">
                        Level
                        <select className={field} value={form.data.level} onChange={(e) => form.setData('level', e.target.value)}>
                            {Object.entries(levels).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Lessons
                        <input
                            className={field}
                            type="number"
                            min={3}
                            max={8}
                            value={form.data.lessons}
                            onChange={(e) => form.setData('lessons', Number(e.target.value))}
                        />
                    </label>
                </div>
                <label className="text-sm">
                    Anything else the AI should know (optional)
                    <textarea
                        className={field}
                        rows={2}
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                        maxLength={1000}
                    />
                </label>
                <p className="text-brand-muted text-xs">
                    The AI also writes each lesson's video script, easy, medium and hard quiz questions, and three practice scenarios, in the
                    background.
                </p>
                {videosReady && (
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.make_videos} onChange={(e) => form.setData('make_videos', e.target.checked)} />
                        Make the presenter videos too (uses HeyGen credits)
                    </label>
                )}
                {errors.ai && (
                    <p role="alert" className="text-sm text-red-700">
                        {errors.ai}
                    </p>
                )}
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-ink min-h-10 justify-self-start rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    {form.processing ? 'Writing the course… this can take a minute' : 'Write the draft'}
                </button>
            </form>
        </SectionCard>
    );
}
