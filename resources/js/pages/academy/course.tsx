import { Link } from '@inertiajs/react';
import { Award, CheckCircle2, Circle, Clock, PlayCircle } from 'lucide-react';

import { CourseCover } from '@/components/academy/course-cover';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Props {
    area: AreaKey;
    certificate?: boolean;
    course: {
        slug: string;
        title: string;
        summary: string | null;
        topic: string;
        topic_label: string;
        level: string;
        outcomes?: string[];
        checked_on?: string | null;
        starter_key?: string | null;
        id?: number;
    };
    lessons: { id: number; title: string; minutes: number; video: boolean; quiz: number; done: boolean; score: number | null }[];
}

/** One course (Sprints 41.1 and 42.1): what you'll learn, progress and the lessons in order. */
export default function AcademyCourse({ area, course, lessons, certificate = false }: Props) {
    const next = lessons.find((l) => !l.done) ?? lessons[0];
    const finished = lessons.filter((l) => l.done).length;
    const pct = lessons.length > 0 ? Math.round((finished / lessons.length) * 100) : 0;
    const minutes = lessons.reduce((n, l) => n + l.minutes, 0);

    return (
        <BackOfficeShell area={area} title={course.title}>
            <p className="mb-3 text-sm">
                <Link href={`/${area}/academy`} className="underline">
                    Academy
                </Link>{' '}
                / {course.topic_label}
            </p>
            <section className="border-brand-line mb-6 overflow-hidden rounded-3xl border bg-white md:flex">
                <CourseCover topic={course.topic} size="lg" className="h-40 md:h-auto md:w-72 md:shrink-0" />
                <div className="flex-1 p-5 sm:p-6">
                    <p className="text-brand-muted text-xs">
                        {course.topic_label} · {course.level} · {lessons.length} lessons · <Clock className="inline size-3.5" aria-hidden="true" />{' '}
                        {minutes} min
                    </p>
                    <h1 className="mt-1 text-2xl font-bold">{course.title}</h1>
                    {course.summary && <p className="text-brand-muted mt-1">{course.summary}</p>}
                    <div className="mt-4 flex flex-wrap items-center gap-3">
                        {certificate ? (
                            <Link
                                href={`/${area}/academy/${course.slug}/certificate`}
                                className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                <Award className="size-4" aria-hidden="true" /> Your certificate
                            </Link>
                        ) : (
                            next && (
                                <Link
                                    href={`/${area}/academy/${course.slug}/lessons/${next.id}`}
                                    className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white"
                                >
                                    <PlayCircle className="size-4" aria-hidden="true" /> {finished === 0 ? 'Start the course' : 'Carry on'}
                                </Link>
                            )
                        )}
                        <span className="text-sm">
                            <strong>{pct}%</strong> done · {finished} of {lessons.length} lessons
                        </span>
                    </div>
                    <div className="mt-3 h-1.5 max-w-md overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                        <div className="h-full bg-emerald-600" style={{ width: `${pct}%` }} />
                    </div>
                </div>
            </section>

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                <section aria-labelledby="lessons">
                    <h2 id="lessons" className="mb-2 text-lg font-semibold">
                        Lessons
                    </h2>
                    <ol className="border-brand-line divide-brand-line divide-y rounded-2xl border bg-white">
                        {lessons.map((l, i) => (
                            <li key={l.id}>
                                <Link
                                    href={`/${area}/academy/${course.slug}/lessons/${l.id}`}
                                    className="flex min-h-16 items-center gap-3 px-4 py-3 hover:bg-gray-50"
                                >
                                    {l.done ? (
                                        <CheckCircle2 className="size-6 shrink-0 text-emerald-600" aria-label="Finished" />
                                    ) : (
                                        <Circle
                                            className={`size-6 shrink-0 ${next?.id === l.id ? 'text-brand-ink' : 'text-gray-300'}`}
                                            aria-label="Not finished"
                                        />
                                    )}
                                    <span className="flex-1">
                                        <span className="font-medium">
                                            {i + 1}. {l.title}
                                        </span>
                                        <span className="text-brand-muted block text-xs">
                                            {l.minutes} min{l.video ? ' · video' : ''}
                                            {l.quiz > 0 ? ` · ${l.quiz}-question check` : ''}
                                            {l.score !== null ? ` · best ${l.score}%` : ''}
                                        </span>
                                    </span>
                                    {next?.id === l.id && !l.done && (
                                        <span className="bg-brand-ink rounded-full px-2 py-0.5 text-xs text-white">Up next</span>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ol>
                </section>
                <aside className="space-y-4">
                    {course.outcomes && course.outcomes.length > 0 && (
                        <section aria-labelledby="learn" className="border-brand-line rounded-2xl border bg-white p-4">
                            <h2 id="learn" className="mb-2 font-semibold">
                                What you'll learn
                            </h2>
                            <ul className="space-y-2 text-sm">
                                {course.outcomes.map((o) => (
                                    <li key={o} className="flex gap-2">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" /> {o}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <section className="border-brand-line rounded-2xl border bg-white p-4 text-sm">
                        <p className="font-semibold">Practise what you learn</p>
                        <p className="text-brand-muted mt-1">Try a real conversation with an AI vendor or buyer, then get a score.</p>
                        <Link
                            href={`/${area}/academy/practice?course=${course.starter_key ?? `course-${course.id ?? ''}`}`}
                            className="mt-2 inline-block underline"
                        >
                            Practise with AI
                        </Link>
                    </section>
                    {course.checked_on && (
                        <p className="text-brand-muted text-xs">
                            Content last checked {course.checked_on}. Rules change: always confirm with your state's regulator.
                        </p>
                    )}
                </aside>
            </div>
        </BackOfficeShell>
    );
}
