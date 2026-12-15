import { Link, useForm } from '@inertiajs/react';
import { Lock, MessagesSquare, Trophy } from 'lucide-react';

import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Scenario {
    key: string;
    label: string;
    blurb: string;
    course: string;
    role: string;
    unlocked: string[];
    best: number | null;
}

interface Props {
    area: AreaKey;
    available: boolean;
    scenarios: Scenario[];
    courses?: Record<string, string>;
    focus?: string | null;
    levels?: string[];
    unlockScore?: number;
    handled?: number;
    credits: number;
    recent: { id: number; scenario: string; difficulty: string; status: string; score: number | null; date: string }[];
}

const LEVEL_LABEL: Record<string, string> = { easy: 'Easy', realistic: 'Realistic', tough: 'Tough' };

/** Practice with AI (Sprints 41.3 and 42.3): scenarios for each course, levels you unlock, 1 AI credit a session. */
export default function AcademyPractice({
    area,
    available,
    scenarios,
    courses = {},
    focus = null,
    levels = ['easy', 'realistic', 'tough'],
    unlockScore = 75,
    handled = 0,
    credits,
    recent,
}: Props) {
    const form = useForm({ scenario: scenarios.find((s) => s.course === focus)?.key ?? scenarios[0]?.key ?? 'appraisal', difficulty: 'easy' });
    const errors = form.errors as Record<string, string>;
    const order = [...new Set(scenarios.map((s) => s.course))].sort((a, b) => (a === focus ? -1 : b === focus ? 1 : 0));
    const start = (scenario: string, difficulty: string) => {
        form.transform(() => ({ scenario, difficulty }));
        form.post(`/${area}/academy/practice`);
    };

    return (
        <BackOfficeShell area={area} title="Practise with AI">
            <p className="mb-2 text-sm">
                <Link href={`/${area}/academy`} className="underline">
                    Academy
                </Link>
            </p>
            <header className="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold">Practise with AI</h1>
                    <p className="text-brand-muted mt-1 max-w-2xl text-sm">
                        Real conversations with an AI vendor, buyer or principal, built from a real local home (no names or addresses). Every session
                        is different. Score {unlockScore} or more twice in a row to unlock the next level.
                    </p>
                </div>
                <div className="border-brand-line flex items-center gap-3 rounded-2xl border bg-white px-4 py-2">
                    <MessagesSquare className="size-6 text-sky-600" aria-hidden="true" />
                    <span>
                        <strong className="block text-xl">{handled}</strong>
                        <span className="text-brand-muted text-xs">conversations handled</span>
                    </span>
                </div>
            </header>

            {!available ? (
                <p className="rounded-xl bg-amber-50 p-4 text-sm">Practice isn't available right now.</p>
            ) : (
                <>
                    <p className="text-brand-muted mb-3 text-sm">
                        Each session uses 1 AI credit. Your agency has {credits.toLocaleString('en-AU')} left this month.
                    </p>
                    {(errors.practice || errors.difficulty || errors.scenario) && (
                        <p role="alert" className="mb-3 rounded-xl bg-red-50 p-3 text-sm text-red-800">
                            {errors.practice ?? errors.difficulty ?? errors.scenario}
                        </p>
                    )}
                    {order.map((course) => (
                        <section key={course} aria-labelledby={`c-${course}`} className="mb-6">
                            <h2 id={`c-${course}`} className="mb-2 text-lg font-semibold">
                                {courses[course] ?? course}
                            </h2>
                            <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                {scenarios
                                    .filter((s) => s.course === course)
                                    .map((s) => (
                                        <li key={s.key} className="border-brand-line flex flex-col rounded-2xl border bg-white p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <h3 className="font-semibold">{s.label}</h3>
                                                {s.best !== null && (
                                                    <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold">
                                                        <Trophy className="size-3.5 text-amber-500" aria-hidden="true" /> Best {s.best}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-brand-muted mt-1 flex-1 text-sm">{s.blurb}</p>
                                            <p className="text-brand-muted mt-2 text-xs">The AI plays the {s.role}.</p>
                                            <div className="mt-3 flex flex-wrap gap-2" role="group" aria-label={`Start ${s.label}`}>
                                                {levels.map((lv) => {
                                                    const open = s.unlocked.includes(lv);

                                                    return (
                                                        <button
                                                            key={lv}
                                                            type="button"
                                                            disabled={!open || form.processing || credits < 1}
                                                            onClick={() => start(s.key, lv)}
                                                            title={
                                                                open
                                                                    ? `Start at ${LEVEL_LABEL[lv]}`
                                                                    : `Score ${unlockScore}+ twice in a row on the level before to unlock`
                                                            }
                                                            className={`inline-flex min-h-10 items-center gap-1 rounded-full px-4 text-sm font-medium ${open ? 'bg-brand-ink text-white' : 'border-brand-line text-brand-muted border bg-gray-50'} disabled:cursor-not-allowed`}
                                                        >
                                                            {!open && <Lock className="size-3.5" aria-hidden="true" />}
                                                            {LEVEL_LABEL[lv] ?? lv}
                                                            {!open && <span className="sr-only"> (locked)</span>}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </li>
                                    ))}
                            </ul>
                        </section>
                    ))}
                    {form.processing && (
                        <p role="status" className="text-sm">
                            Setting up your conversation…
                        </p>
                    )}
                </>
            )}
            {recent.length > 0 && (
                <SectionCard title="Your recent practice" className="max-w-3xl">
                    <ul className="divide-brand-line divide-y text-sm">
                        {recent.map((r) => (
                            <li key={r.id}>
                                <Link
                                    href={`/${area}/academy/practice/${r.id}`}
                                    className="flex min-h-11 items-center justify-between gap-2 py-2 hover:underline"
                                >
                                    <span>
                                        {r.scenario}{' '}
                                        <span className="text-brand-muted">
                                            · {LEVEL_LABEL[r.difficulty] ?? r.difficulty} · {r.date}
                                        </span>
                                    </span>
                                    <span className="font-semibold">{r.status === 'finished' ? `${r.score ?? 0}/100` : 'Carry on'}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
