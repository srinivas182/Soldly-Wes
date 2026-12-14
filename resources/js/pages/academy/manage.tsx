import { Link, useForm } from '@inertiajs/react';

import { AiBuilder } from '@/components/academy/ai-builder';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Props {
    courses: { id: number; title: string; topic: string; status: string; ai_draft: boolean; lessons: number }[];
    aiAvailable: boolean;
    credits: number;
    topics: Record<string, string>;
    levels: Record<string, string>;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

/** The agency's own Academy courses (Sprint 41.4). Its agents see them under "From your agency". */
export default function AcademyManage({ courses, aiAvailable, credits, topics, levels }: Props) {
    const form = useForm({ title: '', summary: '', topic: Object.keys(topics)[0] ?? 'selling', level: 'core' });

    return (
        <BackOfficeShell area="agency" title="Your agency's courses">
            <p className="mb-2 text-sm">
                <Link href="/agency/academy" className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Your agency's courses"
                description="Courses only your agents see, alongside HQ's courses: your scripts, your systems, your way of working."
            />
            <FlashStatus />
            <SectionCard title="Courses" className="mb-5">
                {courses.length === 0 ? (
                    <p className="text-sm">No courses yet. Create one below, or let the AI draft one.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {courses.map((c) => (
                            <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <Link href={`/agency/academy/manage/courses/${c.id}`} className="font-medium underline">
                                    {c.title}
                                </Link>
                                <span className="text-brand-muted">
                                    {c.topic} · {c.lessons} lessons · {c.status === 'published' ? 'Published' : 'Draft'}
                                    {c.ai_draft && ' · AI draft'}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
            {aiAvailable && (
                <AiBuilder
                    topics={topics}
                    levels={levels}
                    action="/agency/academy/manage/build"
                    note={`Each draft uses 1 AI credit. Your agency has ${credits.toLocaleString('en-AU')} left.`}
                />
            )}
            <SectionCard title="New course" className="mb-5 max-w-2xl">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/agency/academy/manage/courses');
                    }}
                    className="grid gap-3"
                >
                    <label className="text-sm">
                        Title
                        <input
                            className={field}
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            required
                            maxLength={120}
                        />
                    </label>
                    <label className="text-sm">
                        Summary
                        <textarea
                            className={field}
                            rows={2}
                            value={form.data.summary}
                            onChange={(e) => form.setData('summary', e.target.value)}
                            maxLength={400}
                        />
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
                            Level
                            <select className={field} value={form.data.level} onChange={(e) => form.setData('level', e.target.value)}>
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
                        disabled={form.processing}
                        className="bg-brand-ink min-h-10 justify-self-start rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Create course
                    </button>
                </form>
            </SectionCard>
        </BackOfficeShell>
    );
}
