import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, ShieldAlert } from 'lucide-react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Row {
    id: number;
    title: string;
    lessons: number;
    scripts: number;
    ready: number;
    making: number;
    failed: number;
    minutes: number;
    cost: number;
    reviewed_by: string | null;
    reviewed_at: string | null;
    checked_on: string | null;
}

interface Props {
    courses: Row[];
    videosReady: boolean;
    scriptAi: boolean;
    progress: { done: number; total: number } | null;
}

const pill = 'border-brand-line inline-flex min-h-9 items-center rounded-full border bg-white px-3 text-sm';

/** The starter video library (Sprint 42.5): scripts, sign-off and videos for every starter course. */
export default function AcademyLibrary({ courses, videosReady, scriptAi, progress }: Props) {
    const totals = courses.reduce(
        (t, c) => ({
            lessons: t.lessons + c.lessons,
            scripts: t.scripts + c.scripts,
            ready: t.ready + c.ready,
            minutes: t.minutes + c.minutes,
            cost: t.cost + c.cost,
        }),
        { lessons: 0, scripts: 0, ready: 0, minutes: 0, cost: 0 },
    );

    return (
        <BackOfficeShell area="admin" title="Video library">
            <p className="mb-2 text-sm">
                <Link href="/admin/academy" className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Video library"
                description="Presenter videos for the Australian starter courses. Write the scripts, have each course checked, then make its videos."
                actions={
                    scriptAi && (
                        <button
                            type="button"
                            disabled={progress !== null}
                            onClick={() => router.post('/admin/academy/library/scripts', {}, { preserveScroll: true })}
                            className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Prepare the starter library
                        </button>
                    )
                }
            />
            <FlashStatus />
            {progress && (
                <p role="status" className="mb-4 rounded-xl bg-sky-50 p-3 text-sm">
                    Writing scripts: {progress.done} of {progress.total} lessons done. Refresh to see progress.
                </p>
            )}
            {!videosReady && (
                <p className="mb-4 rounded-xl bg-amber-50 p-3 text-sm">
                    To make videos, connect HeyGen in{' '}
                    <Link href="/admin/integrations/heygen" className="underline">
                        Integrations
                    </Link>{' '}
                    and{' '}
                    <Link href="/admin/academy/presenter" className="underline">
                        choose a presenter
                    </Link>
                    .
                </p>
            )}
            <dl className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                    ['Lessons', totals.lessons],
                    ['Scripts written', totals.scripts],
                    ['Videos ready', totals.ready],
                    ['Estimated cost', `${Math.round(totals.minutes)} min · US$${totals.cost.toFixed(2)}`],
                ].map(([label, value]) => (
                    <div key={label} className="border-brand-line rounded-2xl border bg-white p-4">
                        <dt className="text-brand-muted text-sm">{label}</dt>
                        <dd className="mt-1 text-xl font-bold">{value}</dd>
                    </div>
                ))}
            </dl>
            <ul className="flex flex-col gap-3">
                {courses.map((c) => (
                    <li key={c.id}>
                        <CourseRow course={c} videosReady={videosReady} />
                    </li>
                ))}
            </ul>
        </BackOfficeShell>
    );
}

function CourseRow({ course: c, videosReady }: { course: Row; videosReady: boolean }) {
    const form = useForm({ reviewed_by: '' });
    const todo = c.scripts - c.ready - c.making;

    return (
        <div className="border-brand-line grid gap-3 rounded-2xl border bg-white p-4 md:grid-cols-[1.4fr_1fr_1.2fr] md:items-center">
            <div>
                <Link href={`/admin/academy/courses/${c.id}`} className="font-semibold underline">
                    {c.title}
                </Link>
                <p className="text-brand-muted text-xs">
                    {c.scripts} of {c.lessons} scripts · {c.ready} videos ready{c.making > 0 ? ` · ${c.making} being made` : ''}
                    {c.failed > 0 ? ` · ${c.failed} failed` : ''} · {c.minutes} min · about US${c.cost.toFixed(2)}
                </p>
                {c.checked_on && <p className="text-brand-muted text-xs">Facts last checked by us on {c.checked_on}.</p>}
            </div>
            <div className="text-sm">
                {c.reviewed_at ? (
                    <p className="flex items-center gap-1 text-emerald-800">
                        <CheckCircle2 className="size-4" aria-hidden="true" /> Checked by {c.reviewed_by} on {c.reviewed_at}
                    </p>
                ) : (
                    <form
                        className="flex flex-wrap items-center gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(`/admin/academy/courses/${c.id}/sign-off`, { preserveScroll: true });
                        }}
                    >
                        <ShieldAlert className="size-4 text-amber-600" aria-hidden="true" />
                        <label htmlFor={`rev-${c.id}`} className="sr-only">
                            Checked by
                        </label>
                        <input
                            id={`rev-${c.id}`}
                            className="border-brand-line min-w-0 flex-1 rounded-lg border px-2 py-1"
                            placeholder="Checked by (name)"
                            value={form.data.reviewed_by}
                            onChange={(e) => form.setData('reviewed_by', e.target.value)}
                            required
                        />
                        <button type="submit" className={pill} disabled={form.processing}>
                            Sign off
                        </button>
                    </form>
                )}
            </div>
            <div className="flex flex-wrap gap-2 md:justify-end">
                <Link href={`/admin/academy/courses/${c.id}`} className={pill}>
                    Read and edit scripts
                </Link>
                {videosReady && c.reviewed_at && todo > 0 && (
                    <button
                        type="button"
                        className="bg-brand-ink min-h-9 rounded-full px-3 text-sm font-semibold text-white"
                        onClick={() => {
                            if (window.confirm(`Make ${todo} videos for "${c.title}"?`)) {
                                router.post(`/admin/academy/courses/${c.id}/videos`, {}, { preserveScroll: true });
                            }
                        }}
                    >
                        Make {todo} videos
                    </button>
                )}
            </div>
        </div>
    );
}
