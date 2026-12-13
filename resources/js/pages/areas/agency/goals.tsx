import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { GoalBar, GoalsForm, type KpiRow } from '@/components/soldly/goals-kpis';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface TeamGoalsProps {
    period: string;
    measures: Record<string, string>;
    team: {
        id: number;
        name: string;
        rows: KpiRow[];
        reply: { median_minutes: number | null; within_15: number | null; answered: number };
        funnel: { step: string; count: number; rate: number | null }[];
    }[];
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

/** The team's monthly goals and results; principals set anyone's goals (Sprint 33.7). */
export default function TeamGoals({ period, team }: TeamGoalsProps) {
    const [editing, setEditing] = useState<number | null>(null);
    const month = new Date(`${period}-01T00:00:00`).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' });

    return (
        <BackOfficeShell area="agency" title="Goals">
            <PageHeader
                title={`Goals for ${month}`}
                description="Each agent’s goals and what they’ve done so far, counted from their calls, appraisals, listings and sales."
                actions={
                    <>
                        <label className="text-sm">
                            <span className="sr-only">Month</span>
                            <input
                                type="month"
                                className="border-brand-line rounded-lg border bg-white px-3 py-2 text-sm"
                                value={period}
                                onChange={(e) => e.target.value && router.get('/agency/goals', { month: e.target.value }, { preserveScroll: true })}
                            />
                        </label>
                        <Link href="/agency/team" className={ghost}>
                            Team
                        </Link>
                    </>
                }
            />
            <FlashStatus />
            <div className="grid gap-5 xl:grid-cols-2">
                {team.map((m) => {
                    const goals = Object.fromEntries(m.rows.map((r) => [r.key, r.goal]));
                    return (
                        <SectionCard key={m.id} title={m.name}>
                            <div className="mb-3">
                                <button type="button" className="text-sm underline" onClick={() => setEditing(editing === m.id ? null : m.id)}>
                                    {editing === m.id ? 'Close' : 'Set goals'}
                                </button>
                            </div>
                            {editing === m.id && (
                                <div className="mb-4">
                                    <GoalsForm action={`/agency/goals/${m.id}`} period={period} goals={goals} />
                                </div>
                            )}
                            <div className="grid gap-3">
                                {m.rows.map((r) => (
                                    <GoalBar key={r.key} row={r} />
                                ))}
                            </div>
                            <p className="text-brand-muted mt-3 text-sm">
                                {m.reply.median_minutes === null
                                    ? 'No enquiries answered in 30 days.'
                                    : `Replies in about ${m.reply.median_minutes} minutes; ${m.reply.within_15}% within 15.`}{' '}
                                {m.funnel.map((f) => `${f.step} ${f.count}`).join(' → ')}
                            </p>
                        </SectionCard>
                    );
                })}
            </div>
        </BackOfficeShell>
    );
}
