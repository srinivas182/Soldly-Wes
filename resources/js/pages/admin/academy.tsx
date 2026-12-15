import { Link, router, useForm } from '@inertiajs/react';

import { AiBuilder } from '@/components/academy/ai-builder';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Props {
    enabled: boolean;
    coachOn: boolean;
    recognitionOn: boolean;
    courses: { id: number; title: string; topic: string; level: string; status: string; ai_draft: boolean; lessons: number; learners: number }[];
    agencyCourses: number;
    aiAvailable?: boolean;
    reviewCount?: number;
    videosReady?: boolean;
    ownCourses?: { id: number; name: string; courses: number }[];
    agencies?: { id: number; name: string }[];
    topics: Record<string, string>;
    levels: Record<string, string>;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-2 py-1.5 text-sm';

/** HQ's Academy (Sprint 41.1): common courses every agency sees, and the on/off switch. */
export default function AdminAcademy({
    enabled,
    coachOn,
    recognitionOn,
    courses,
    agencyCourses,
    aiAvailable = false,
    reviewCount = 0,
    videosReady = false,
    ownCourses = [],
    agencies = [],
    topics,
    levels,
}: Props) {
    const form = useForm({ title: '', summary: '', topic: Object.keys(topics)[0] ?? 'selling', level: 'core' });

    return (
        <BackOfficeShell area="admin" title="Academy">
            <PageHeader
                title="Academy"
                description="Courses every agency and agent sees. Agencies on any package get the Academy."
                actions={
                    <>
                        <Link
                            href="/admin/academy/library"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Video library
                        </Link>
                        <Link
                            href="/admin/academy/presenter"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Presenter
                        </Link>
                        <button
                            type="button"
                            onClick={() => router.put('/admin/academy/settings', { enabled: !enabled }, { preserveScroll: true })}
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            {enabled ? 'Switch the Academy off' : 'Switch the Academy on'}
                        </button>
                        <button
                            type="button"
                            onClick={() => router.put('/admin/academy/settings', { coach: !coachOn }, { preserveScroll: true })}
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            {coachOn ? 'Switch the daily coach off' : 'Switch the daily coach on'}
                        </button>
                        <button
                            type="button"
                            onClick={() => router.put('/admin/academy/settings', { recognition: !recognitionOn }, { preserveScroll: true })}
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            {recognitionOn ? 'Switch recognition off' : 'Switch recognition on'}
                        </button>
                    </>
                }
            />
            <FlashStatus />
            {reviewCount > 0 && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">
                    The AI has written {reviewCount} new quiz questions.{' '}
                    <Link href="/admin/academy/review" className="font-semibold underline">
                        Review them
                    </Link>{' '}
                    before they go live.
                </p>
            )}
            {!enabled && <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">The Academy is off. Agents and agencies can't open it.</p>}

            <SectionCard title="HQ courses" className="mb-5">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="text-brand-muted">
                            <tr>
                                <th className="py-2 pr-3">Course</th>
                                <th className="py-2 pr-3">Topic</th>
                                <th className="py-2 pr-3 text-right">Lessons</th>
                                <th className="py-2 pr-3 text-right">Learners</th>
                                <th className="py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {courses.map((c) => (
                                <tr key={c.id} className="border-brand-line border-t">
                                    <td className="py-2 pr-3">
                                        <Link href={`/admin/academy/courses/${c.id}`} className="font-medium underline">
                                            {c.title}
                                        </Link>
                                        <span className="text-brand-muted block text-xs">{c.level}</span>
                                    </td>
                                    <td className="py-2 pr-3">{c.topic}</td>
                                    <td className="py-2 pr-3 text-right">{c.lessons}</td>
                                    <td className="py-2 pr-3 text-right">{c.learners}</td>
                                    <td className="py-2">
                                        {c.status === 'published' ? 'Published' : 'Draft'}
                                        {c.ai_draft && <span className="ml-1 rounded bg-amber-100 px-1.5 text-xs">AI draft</span>}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {courses.length === 0 && <p className="py-3 text-sm">No courses yet.</p>}
                </div>
                {agencyCourses > 0 && <p className="text-brand-muted mt-3 text-xs">Agencies have added {agencyCourses} courses of their own.</p>}
            </SectionCard>

            <AgencyCourses ownCourses={ownCourses} agencies={agencies} />

            {aiAvailable && <AiBuilder topics={topics} levels={levels} action="/admin/academy/build" videosReady={videosReady} />}

            <SectionCard title="New course" className="mb-5 max-w-2xl">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/academy/courses');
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
                        {form.errors.title && <span className="text-xs text-red-700">{form.errors.title}</span>}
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

/** Which agencies may add their own courses for their agents (Sprint 41.4). */
function AgencyCourses({
    ownCourses,
    agencies,
}: {
    ownCourses: { id: number; name: string; courses: number }[];
    agencies: { id: number; name: string }[];
}) {
    const form = useForm({ agency: '' });

    return (
        <SectionCard title="Agencies that can add their own courses" className="mb-5 max-w-2xl">
            <p className="text-brand-muted mb-3 text-sm">Their agents see HQ's courses plus the agency's own. Other agencies never see them.</p>
            {ownCourses.length > 0 && (
                <ul className="divide-brand-line mb-3 divide-y text-sm">
                    {ownCourses.map((a) => (
                        <li key={a.id} className="flex items-center justify-between gap-2 py-2">
                            <span>
                                {a.name} <span className="text-brand-muted">· {a.courses} courses</span>
                            </span>
                            <button
                                type="button"
                                className="text-sm underline"
                                onClick={() => router.put(`/admin/academy/agencies/${a.id}`, { own_courses: false }, { preserveScroll: true })}
                            >
                                Switch off
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (form.data.agency) {
                        router.put(
                            `/admin/academy/agencies/${form.data.agency}`,
                            { own_courses: true },
                            { preserveScroll: true, onSuccess: () => form.reset() },
                        );
                    }
                }}
            >
                <label className="min-w-0 flex-1 text-sm">
                    Agency
                    <select className={field} value={form.data.agency} onChange={(e) => form.setData('agency', e.target.value)}>
                        <option value="">Choose an agency</option>
                        {agencies.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </label>
                <button
                    type="submit"
                    disabled={!form.data.agency}
                    className="bg-brand-ink min-h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                >
                    Switch on
                </button>
            </form>
        </SectionCard>
    );
}
