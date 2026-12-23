import { Link, router } from '@inertiajs/react';
import { Award, Flame, Play, Target, Trophy } from 'lucide-react';
import { useState } from 'react';

import { CourseCover } from '@/components/academy/course-cover';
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

interface Home {
    continue: {
        course: string;
        slug: string;
        topic: string;
        percent: number;
        lesson_id: number;
        lesson: string;
        minutes: number;
        number: number;
        of: number;
    } | null;
    weekly_goal: number;
    this_week: number;
    streak: number;
    finished: number;
    practice_count: number;
    practice_average: number | null;
    path: { slug: string; title: string; percent: number }[];
}

interface Props {
    area: AreaKey;
    enabled: boolean;
    courses: AcademyCourse[];
    topics: Record<string, string>;
    home?: Home | null;
    firstName?: string;
    canManage?: boolean;
    ownCourses?: boolean;
}

const pill = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/** The Academy home (Sprints 41.1 and 42.1): carry on, progress this week, the first-30-days path and all courses. */
export default function AcademyIndex({ area, enabled, courses, topics, home = null, firstName = '', canManage = false, ownCourses = false }: Props) {
    const [topic, setTopic] = useState<string | null>(null);
    const shown = courses.filter((c) => topic === null || c.topic === topic);
    const usedTopics = Object.entries(topics).filter(([k]) => courses.some((c) => c.topic === k));

    return (
        <BackOfficeShell area={area} title="Academy">
            {!enabled ? (
                <>
                    <h1 className="mb-2 text-2xl font-bold">Academy</h1>
                    <p className="rounded-xl bg-amber-50 p-4 text-sm">The Academy is switched off at the moment.</p>
                </>
            ) : (
                <>
                    <header className="mb-5 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-bold sm:text-3xl">{firstName ? `Keep growing, ${firstName}` : 'Academy'}</h1>
                            <p className="text-brand-muted mt-1 text-sm">
                                Short Australian courses and AI practice that make you better with every conversation.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href={`/${area}/academy/practice`}
                                className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white"
                            >
                                Practise with AI
                            </Link>
                            <Link href={`/${area}/coach`} className={pill}>
                                Daily coach
                            </Link>
                            {canManage && (
                                <Link href="/agency/academy/team" className={pill}>
                                    Team progress
                                </Link>
                            )}
                            {canManage && (
                                <Link href="/agency/recognition" className={pill}>
                                    Recognition
                                </Link>
                            )}
                            {canManage && ownCourses && (
                                <Link href="/agency/academy/manage" className={pill}>
                                    Your agency's courses
                                </Link>
                            )}
                        </div>
                    </header>

                    {home && (
                        <div className="mb-6 grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                            <ContinueCard area={area} home={home} none={courses.length === 0} />
                            <ProgressCard area={area} home={home} />
                        </div>
                    )}

                    {home && home.path.length > 0 && <Path area={area} path={home.path} />}

                    <section aria-labelledby="all-courses">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 id="all-courses" className="text-lg font-semibold">
                                All courses
                            </h2>
                            <span className="text-brand-muted text-sm">
                                {home?.finished ?? 0} of {courses.length} finished
                            </span>
                        </div>
                        <div role="group" aria-label="Filter by topic" className="-mx-1 mb-4 flex gap-2 overflow-x-auto px-1 pb-1">
                            <Chip active={topic === null} onClick={() => setTopic(null)}>
                                All
                            </Chip>
                            {usedTopics.map(([k, label]) => (
                                <Chip key={k} active={topic === k} onClick={() => setTopic(k)}>
                                    {label}
                                </Chip>
                            ))}
                        </div>
                        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                            {shown.map((c) => (
                                <li key={c.id}>
                                    <CourseCard area={area} course={c} />
                                </li>
                            ))}
                        </ul>
                        {courses.length === 0 && <p className="text-sm">No courses yet. Check back soon.</p>}
                    </section>
                </>
            )}
        </BackOfficeShell>
    );
}

function ContinueCard({ area, home, none = false }: { area: AreaKey; home: Home; none?: boolean }) {
    const c = home.continue;
    if (!c) {
        return (
            <section className="border-brand-line flex flex-col justify-center rounded-3xl border bg-white p-6">
                <Trophy className="mb-2 size-8 text-amber-500" aria-hidden="true" />
                {/* Sprint 58.1: with no courses yet, don't say they are all finished. */}
                <h2 className="text-xl font-bold">{none ? 'Courses are on their way' : 'You’ve finished every course'}</h2>
                <p className="text-brand-muted mt-1 text-sm">
                    {none
                        ? 'Practise with the AI in the meantime. New courses appear here as they are added.'
                        : 'Keep sharp with AI practice. New courses appear here as HQ adds them.'}
                </p>
            </section>
        );
    }

    return (
        <section aria-labelledby="continue" className="bg-brand-ink overflow-hidden rounded-3xl text-white sm:flex">
            <CourseCover topic={c.topic} size="lg" className="h-36 sm:h-auto sm:w-56 sm:shrink-0" />
            <div className="flex flex-1 flex-col p-5 sm:p-6">
                <p id="continue" className="text-xs font-semibold tracking-wide text-white/70 uppercase">
                    {c.percent > 0 ? 'Continue where you left off' : 'Start here'}
                </p>
                <h2 className="mt-1 text-xl font-bold">{c.lesson}</h2>
                <p className="mt-1 text-sm text-white/80">
                    {c.course} · Lesson {c.number} of {c.of} · {c.minutes} min
                </p>
                <div className="mt-4 h-1.5 overflow-hidden rounded-full bg-white/20" aria-hidden="true">
                    <div className="h-full bg-white" style={{ width: `${c.percent}%` }} />
                </div>
                <p className="mt-1 text-xs text-white/70">{c.percent}% of the course done</p>
                <Link
                    href={`/${area}/academy/${c.slug}/lessons/${c.lesson_id}`}
                    className="text-brand-ink mt-4 inline-flex min-h-11 items-center gap-2 self-start rounded-full bg-white px-5 text-sm font-semibold"
                >
                    <Play className="size-4" aria-hidden="true" /> {c.percent > 0 ? 'Carry on' : 'Start'}
                </Link>
            </div>
        </section>
    );
}

function ProgressCard({ area, home }: { area: AreaKey; home: Home }) {
    const [editing, setEditing] = useState(false);
    const pct = Math.min(100, Math.round((home.this_week / Math.max(1, home.weekly_goal)) * 100));
    const r = 34;
    const circ = 2 * Math.PI * r;

    return (
        <section aria-labelledby="this-week" className="border-brand-line rounded-3xl border bg-white p-5">
            <h2 id="this-week" className="sr-only">
                Your progress
            </h2>
            <div className="flex items-center gap-4">
                <svg viewBox="0 0 80 80" className="size-20 shrink-0" aria-hidden="true">
                    <circle cx="40" cy="40" r={r} fill="none" stroke="currentColor" strokeWidth="8" className="text-gray-100" />
                    <circle
                        cx="40"
                        cy="40"
                        r={r}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="8"
                        strokeLinecap="round"
                        className="text-emerald-600"
                        strokeDasharray={circ}
                        strokeDashoffset={circ * (1 - pct / 100)}
                        transform="rotate(-90 40 40)"
                    />
                    <text x="40" y="45" textAnchor="middle" className="fill-current text-[15px] font-bold">
                        {home.this_week}/{home.weekly_goal}
                    </text>
                </svg>
                <div>
                    <p className="font-semibold">
                        <Target className="mr-1 inline size-4 text-emerald-700" aria-hidden="true" />
                        {home.this_week >= home.weekly_goal ? 'Weekly goal reached' : 'Lessons this week'}
                    </p>
                    <p className="text-brand-muted text-sm">
                        {home.this_week} of your {home.weekly_goal}-lesson goal
                    </p>
                    {editing ? (
                        <label className="mt-1 flex items-center gap-2 text-sm">
                            Goal
                            <select
                                className="border-brand-line rounded-lg border px-2 py-1"
                                defaultValue={home.weekly_goal}
                                onChange={(e) => {
                                    router.put(`/${area}/academy/goal`, { weekly_goal: Number(e.target.value) }, { preserveScroll: true });
                                    setEditing(false);
                                }}
                            >
                                {[1, 2, 3, 4, 5, 7, 10, 14].map((n) => (
                                    <option key={n} value={n}>
                                        {n} a week
                                    </option>
                                ))}
                            </select>
                        </label>
                    ) : (
                        <button type="button" className="mt-1 text-sm underline" onClick={() => setEditing(true)}>
                            Change goal
                        </button>
                    )}
                </div>
            </div>
            <dl className="mt-4 grid grid-cols-3 gap-2 text-center">
                <Stat icon={<Flame className="mx-auto size-5 text-orange-500" aria-hidden="true" />} label="Day streak" value={home.streak} />
                <Stat icon={<Award className="mx-auto size-5 text-amber-500" aria-hidden="true" />} label="Courses done" value={home.finished} />
                <Stat
                    icon={<Play className="mx-auto size-5 text-sky-600" aria-hidden="true" />}
                    label="Practice average"
                    value={home.practice_average === null ? '–' : home.practice_average}
                />
            </dl>
        </section>
    );
}

function Stat({ icon, label, value }: { icon: React.ReactNode; label: string; value: number | string }) {
    return (
        <div className="rounded-2xl bg-gray-50 p-2">
            {icon}
            <dd className="text-lg font-bold">{value}</dd>
            <dt className="text-brand-muted text-xs">{label}</dt>
        </div>
    );
}

function Path({ area, path }: { area: AreaKey; path: Home['path'] }) {
    const next = path.findIndex((p) => p.percent < 100);

    return (
        <section aria-labelledby="path" className="border-brand-line mb-6 rounded-3xl border bg-white p-5">
            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="path" className="text-lg font-semibold">
                    Your first 30 days
                </h2>
                <span className="text-brand-muted text-sm">
                    {path.filter((p) => p.percent === 100).length} of {path.length} steps done
                </span>
            </div>
            <ol className="-mx-1 flex gap-3 overflow-x-auto px-1 pb-1">
                {path.map((p, i) => (
                    <li key={p.slug} className="w-44 shrink-0">
                        <Link
                            href={`/${area}/academy/${p.slug}`}
                            className={`flex h-full flex-col rounded-2xl border p-3 text-sm ${i === next ? 'border-brand-ink bg-gray-50' : 'border-brand-line'}`}
                            aria-current={i === next ? 'step' : undefined}
                        >
                            <span
                                className={`mb-2 inline-flex size-7 items-center justify-center rounded-full text-xs font-bold ${p.percent === 100 ? 'bg-emerald-600 text-white' : i === next ? 'bg-brand-ink text-white' : 'bg-gray-100'}`}
                            >
                                {p.percent === 100 ? '✓' : i + 1}
                            </span>
                            <span className="font-medium">{p.title}</span>
                            <span className="text-brand-muted mt-auto pt-2 text-xs">
                                {p.percent === 100 ? 'Done' : i === next ? (p.percent > 0 ? `Up next · ${p.percent}%` : 'Up next') : `${p.percent}%`}
                            </span>
                        </Link>
                    </li>
                ))}
            </ol>
        </section>
    );
}

function Chip({ active, onClick, children }: { active: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={`min-h-9 shrink-0 rounded-full border px-4 text-sm whitespace-nowrap ${active ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
        >
            {children}
        </button>
    );
}

function CourseCard({ area, course: c }: { area: AreaKey; course: AcademyCourse }) {
    return (
        <Link
            href={`/${area}/academy/${c.slug}`}
            className="border-brand-line group flex h-full flex-col overflow-hidden rounded-2xl border bg-white transition hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-2"
        >
            <div className="relative">
                <CourseCover topic={c.topic} className="aspect-[21/9] w-full sm:aspect-[16/9]" />
                {c.percent === 100 && (
                    <span className="absolute top-2 right-2 inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-emerald-700">
                        <Award className="size-3.5" aria-hidden="true" /> Finished
                    </span>
                )}
                {c.from_agency && (
                    <span className="absolute top-2 left-2 rounded-full bg-white px-2 py-0.5 text-xs font-semibold">From your agency</span>
                )}
            </div>
            <div className="flex flex-1 flex-col p-4">
                <span className="text-brand-muted text-xs">
                    {c.topic_label} · {c.level}
                </span>
                <span className="mt-1 font-semibold group-hover:underline">{c.title}</span>
                {c.summary && <span className="text-brand-muted mt-1 line-clamp-2 text-sm">{c.summary}</span>}
                <span className="mt-auto pt-3">
                    <span className="text-brand-muted mb-1 flex justify-between text-xs">
                        <span>
                            {c.lessons} lessons · {c.minutes} min
                        </span>
                        <span>{c.percent === 100 ? 'Certificate ready' : `${c.percent}%`}</span>
                    </span>
                    <span className="block h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                        <span className="block h-full bg-emerald-600" style={{ width: `${c.percent}%` }} />
                    </span>
                </span>
            </div>
        </Link>
    );
}
