import { Link, useForm } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

interface Props {
    area: AreaKey;
    available: boolean;
    scenarios: { key: string; label: string; blurb: string }[];
    credits: number;
    recent: { id: number; scenario: string; difficulty: string; status: string; score: number | null; date: string }[];
}

const LEVELS: [string, string][] = [
    ['easy', 'Easy'],
    ['realistic', 'Realistic'],
    ['tough', 'Tough'],
];

/** Choose a practice role-play (Sprint 41.3). Each session uses 1 AI credit. */
export default function AcademyPractice({ area, available, scenarios, credits, recent }: Props) {
    const form = useForm({ scenario: scenarios[0]?.key ?? 'appraisal', difficulty: 'realistic' });
    const errors = form.errors as Record<string, string>;

    return (
        <BackOfficeShell area={area} title="Practice">
            <p className="mb-2 text-sm">
                <Link href={`/${area}/academy`} className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Practice with AI"
                description="Role-play a real conversation with an AI vendor, buyer or principal, based on a real home in your area (no names or addresses). Then get a score and three things to do better."
            />
            {!available ? (
                <p className="rounded-xl bg-amber-50 p-4 text-sm">Practice isn't available right now.</p>
            ) : (
                <SectionCard title="Start a practice" className="mb-5 max-w-3xl">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/${area}/academy/practice`);
                        }}
                    >
                        <fieldset className="mb-4">
                            <legend className="mb-2 text-sm font-semibold">Scenario</legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {scenarios.map((s) => (
                                    <label
                                        key={s.key}
                                        className={`flex cursor-pointer gap-2 rounded-xl border p-3 text-sm ${form.data.scenario === s.key ? 'border-brand-ink bg-gray-50' : 'border-brand-line bg-white'}`}
                                    >
                                        <input
                                            type="radio"
                                            name="scenario"
                                            className="mt-1"
                                            checked={form.data.scenario === s.key}
                                            onChange={() => form.setData('scenario', s.key)}
                                        />
                                        <span>
                                            <span className="block font-semibold">{s.label}</span>
                                            <span className="text-brand-muted">{s.blurb}</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <fieldset className="mb-4">
                            <legend className="mb-2 text-sm font-semibold">How hard?</legend>
                            <div className="flex flex-wrap gap-2">
                                {LEVELS.map(([k, label]) => (
                                    <label
                                        key={k}
                                        className={`flex min-h-10 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm ${form.data.difficulty === k ? 'border-brand-ink' : 'border-brand-line'}`}
                                    >
                                        <input
                                            type="radio"
                                            name="difficulty"
                                            checked={form.data.difficulty === k}
                                            onChange={() => form.setData('difficulty', k)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        {(errors.practice || errors.scenario) && (
                            <p role="alert" className="mb-3 text-sm text-red-700">
                                {errors.practice ?? errors.scenario}
                            </p>
                        )}
                        <button
                            type="submit"
                            disabled={form.processing || credits < 1}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                        >
                            {form.processing ? 'Starting…' : 'Start practising'}
                        </button>
                        <p className="text-brand-muted mt-2 text-xs">
                            Uses 1 AI credit. Your agency has {credits.toLocaleString('en-AU')} left this month.
                        </p>
                    </form>
                </SectionCard>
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
                                            · {r.difficulty} · {r.date}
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
