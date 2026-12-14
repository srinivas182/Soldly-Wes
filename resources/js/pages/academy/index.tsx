import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

export interface AcademyCourse {
    id: number;
    slug: string;
    title: string;
    summary: string | null;
    topic: string;
    topic_label: string;
    level: string;
    from_agency: boolean;
    lessons: number;
    minutes: number;
    finished: number;
    percent: number;
}

interface Props {
    area: AreaKey;
    enabled: boolean;
    courses: AcademyCourse[];
    topics: Record<string, string>;
    canManage?: boolean;
    ownCourses?: boolean;
}

/** The Academy (Sprint 41.1): HQ's courses and, below them, the agency's own. */
export default function AcademyIndex({ area, enabled, courses, topics, canManage = false, ownCourses = false }: Props) {
    const hq = courses.filter((c) => !c.from_agency);
    const own = courses.filter((c) => c.from_agency);
    const started = courses.filter((c) => c.finished > 0 && c.percent < 100);
    const done = courses.filter((c) => c.percent === 100).length;

    return (
        <BackOfficeShell area={area} title="Academy">
            <PageHeader
                title="Academy"
                description="Short courses on selling, negotiation, buyers, upselling, market conditions and interviews."
                actions={
                    enabled && (
                        <>
                            <Link
                                href={`/${area}/academy/practice`}
                                className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                            >
                                Practise with AI
                            </Link>
                            {canManage && (
                                <Link
                                    href="/agency/academy/team"
                                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                                >
                                    Team progress
                                </Link>
                            )}
                            {canManage && ownCourses && (
                                <Link
                                    href="/agency/academy/manage"
                                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                                >
                                    Your agency's courses
                                </Link>
                            )}
                        </>
                    )
                }
            />
            {!enabled ? (
                <p className="rounded-xl bg-amber-50 p-4 text-sm">The Academy is switched off at the moment.</p>
            ) : (
                <>
                    <p className="text-brand-muted mb-5 text-sm">
                        {done} of {courses.length} courses finished.
                    </p>
                    {started.length > 0 && (
                        <section aria-labelledby="continue" className="mb-6">
                            <h2 id="continue" className="mb-2 text-lg font-semibold">
                                Carry on
                            </h2>
                            <CourseGrid area={area} courses={started} />
                        </section>
                    )}
                    {Object.entries(topics).map(([key, label]) => {
                        const list = hq.filter((c) => c.topic === key);

                        return list.length === 0 ? null : (
                            <section key={key} aria-labelledby={`topic-${key}`} className="mb-6">
                                <h2 id={`topic-${key}`} className="mb-2 text-lg font-semibold">
                                    {label}
                                </h2>
                                <CourseGrid area={area} courses={list} />
                            </section>
                        );
                    })}
                    {own.length > 0 && (
                        <section aria-labelledby="own" className="mb-6">
                            <h2 id="own" className="mb-2 text-lg font-semibold">
                                From your agency
                            </h2>
                            <CourseGrid area={area} courses={own} />
                        </section>
                    )}
                    {courses.length === 0 && <p className="text-sm">No courses yet. Check back soon.</p>}
                </>
            )}
        </BackOfficeShell>
    );
}

function CourseGrid({ area, courses }: { area: AreaKey; courses: AcademyCourse[] }) {
    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {courses.map((c) => (
                <li key={c.id}>
                    <Link
                        href={`/${area}/academy/${c.slug}`}
                        className="border-brand-line hover:border-brand-ink flex h-full flex-col rounded-2xl border bg-white p-4 focus-visible:outline-2"
                    >
                        <span className="text-brand-muted text-xs">
                            {c.level} · {c.lessons} lessons · about {c.minutes} min
                        </span>
                        <span className="mt-1 font-semibold">{c.title}</span>
                        {c.summary && <span className="text-brand-muted mt-1 text-sm">{c.summary}</span>}
                        <span className="mt-auto pt-3">
                            <span className="bg-brand-line block h-1.5 overflow-hidden rounded-full" aria-hidden="true">
                                <span className="bg-brand-ink block h-full" style={{ width: `${c.percent}%` }} />
                            </span>
                            <span className="text-brand-muted mt-1 block text-xs">{c.percent === 100 ? 'Finished' : `${c.percent}% done`}</span>
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
