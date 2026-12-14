import { Link } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';

import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Props {
    area: AreaKey;
    certificate?: boolean;
    course: { slug: string; title: string; summary: string | null; topic_label: string; level: string };
    lessons: { id: number; title: string; minutes: number; video: boolean; quiz: number; done: boolean; score: number | null }[];
}

/** One course: its lessons in order, with what the person has finished (Sprint 41.1). */
export default function AcademyCourse({ area, course, lessons, certificate = false }: Props) {
    const next = lessons.find((l) => !l.done) ?? lessons[0];
    const finished = lessons.filter((l) => l.done).length;

    return (
        <BackOfficeShell area={area} title={course.title}>
            <p className="mb-2 text-sm">
                <Link href={`/${area}/academy`} className="underline">
                    Academy
                </Link>{' '}
                / {course.topic_label}
            </p>
            <PageHeader
                title={course.title}
                description={course.summary ?? undefined}
                actions={
                    certificate ? (
                        <Link
                            href={`/${area}/academy/${course.slug}/certificate`}
                            className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Your certificate
                        </Link>
                    ) : (
                        next && (
                            <Link
                                href={`/${area}/academy/${course.slug}/lessons/${next.id}`}
                                className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                            >
                                {finished === 0 ? 'Start the course' : finished === lessons.length ? 'Review' : 'Carry on'}
                            </Link>
                        )
                    )
                }
            />
            <p className="text-brand-muted mb-3 text-sm">
                {course.level} · {finished} of {lessons.length} lessons finished
            </p>
            <ol className="border-brand-line divide-brand-line divide-y rounded-2xl border bg-white">
                {lessons.map((l, i) => (
                    <li key={l.id}>
                        <Link
                            href={`/${area}/academy/${course.slug}/lessons/${l.id}`}
                            className="flex min-h-14 items-center gap-3 px-4 py-3 hover:bg-gray-50"
                        >
                            {l.done ? (
                                <CheckCircle2 className="size-5 shrink-0 text-emerald-700" aria-label="Finished" />
                            ) : (
                                <Circle className="text-brand-muted size-5 shrink-0" aria-label="Not finished" />
                            )}
                            <span className="flex-1">
                                <span className="font-medium">
                                    {i + 1}. {l.title}
                                </span>
                                <span className="text-brand-muted block text-xs">
                                    {l.minutes} min{l.video ? ' · video' : ''}
                                    {l.quiz > 0 ? ` · ${l.quiz}-question quiz` : ''}
                                    {l.score !== null ? ` · best score ${l.score}%` : ''}
                                </span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ol>
        </BackOfficeShell>
    );
}
