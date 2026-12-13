import { router } from '@inertiajs/react';
import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';

export interface KpiRow {
    key: string;
    label: string;
    goal: number;
    actual: number;
    pace: number | null;
    on_track: boolean | null;
}

export interface Kpis {
    period: string;
    month: string;
    through: number;
    rows: KpiRow[];
    goals: Record<string, number>;
    funnel: { step: string; count: number; rate: number | null }[];
    reply: { median_minutes: number | null; within_15: number | null; answered: number };
    sources: { source: string; listings: number }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';

export const money = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-AU')}`;
const show = (row: KpiRow, n: number) => (row.key === 'commission_cents' ? money(n) : String(n));

/** One measure: actual against goal, with where they should be by now. */
export function GoalBar({ row }: { row: KpiRow }) {
    const pct = row.goal > 0 ? Math.min(100, Math.round((row.actual / row.goal) * 100)) : 0;

    return (
        <div>
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <span className="font-medium">{row.label}</span>
                <span>
                    {show(row, row.actual)}
                    {row.goal > 0 ? ` of ${show(row, row.goal)}` : ' (no goal set)'}
                    {row.on_track === false && <span className="text-tone-orange-fg"> · behind ({show(row, row.pace ?? 0)} by now)</span>}
                    {row.on_track === true && <span className="text-tone-green-fg"> · on track</span>}
                </span>
            </div>
            {row.goal > 0 && (
                <div
                    className="bg-brand-cream mt-1 h-2 overflow-hidden rounded-full"
                    role="progressbar"
                    aria-label={row.label}
                    aria-valuemin={0}
                    aria-valuemax={row.goal}
                    aria-valuenow={row.actual}
                >
                    <div className={`h-full ${row.on_track === false ? 'bg-tone-orange-fg' : 'bg-brand-green'}`} style={{ width: `${pct}%` }} />
                </div>
            )}
        </div>
    );
}

/** Goals form: calls, appraisals, listings, sales and commission for the month. */
export function GoalsForm({ action, period, goals }: { action: string; period: string; goals: Record<string, number> }) {
    const [data, setData] = useState({
        period,
        calls: goals.calls ?? 0,
        appraisals: goals.appraisals ?? 0,
        listings: goals.listings ?? 0,
        sales: goals.sales ?? 0,
        commission: Math.round((goals.commission_cents ?? 0) / 100),
    });
    const fields: [keyof typeof data, string][] = [
        ['calls', 'Calls'],
        ['appraisals', 'Appraisals'],
        ['listings', 'New listings'],
        ['sales', 'Sales'],
        ['commission', 'Commission ($)'],
    ];

    return (
        <form
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                router.put(action, data, { preserveScroll: true });
            }}
        >
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                {fields.map(([k, label]) => (
                    <label key={k} className="text-sm font-medium">
                        {label}
                        <input
                            type="number"
                            min={0}
                            className={field}
                            value={data[k]}
                            onChange={(e) => setData({ ...data, [k]: Number(e.target.value) })}
                        />
                    </label>
                ))}
            </div>
            <div>
                <button type="submit" className={button}>
                    Save goals
                </button>
            </div>
        </form>
    );
}

/** Goals, conversion, speed to reply and where wins came from (Sprint 33.7). */
export function GoalsAndKpis({ kpis }: { kpis: Kpis }) {
    const [editing, setEditing] = useState(false);
    const anyGoal = Object.values(kpis.goals).some((v) => v > 0);

    return (
        <div className="mb-5 grid gap-5 xl:grid-cols-2">
            <SectionCard title={`Goals for ${kpis.month}`}>
                <div className="mb-3">
                    <button type="button" className="text-sm underline" onClick={() => setEditing(!editing)}>
                        {editing ? 'Close' : anyGoal ? 'Change goals' : 'Set goals'}
                    </button>
                </div>
                {editing && (
                    <div className="mb-4">
                        <GoalsForm action="/agent/goals" period={kpis.period} goals={kpis.goals} />
                    </div>
                )}
                <div className="grid gap-3">
                    {kpis.rows.map((r) => (
                        <GoalBar key={r.key} row={r} />
                    ))}
                </div>
                <p className="text-brand-muted mt-3 text-xs">
                    Counted for you from calls you log, appraisals done, listings live and homes sold. Nothing to type in.
                </p>
            </SectionCard>
            <SectionCard title="How your leads turn into sales">
                <ol className="grid grid-cols-4 gap-2 text-center text-sm">
                    {kpis.funnel.map((f) => (
                        <li key={f.step} className="bg-brand-cream rounded-xl p-2">
                            <span className="block text-lg font-semibold">{f.count}</span>
                            {f.step}
                            {f.rate !== null && <span className="text-brand-muted block text-xs">{f.rate}% of the step before</span>}
                        </li>
                    ))}
                </ol>
                <p className="text-brand-muted mt-1 text-xs">Leads from the last six months.</p>
                <p className="mt-4 text-sm">
                    <span className="font-medium">Speed to reply (30 days): </span>
                    {kpis.reply.median_minutes === null
                        ? 'no enquiries answered yet.'
                        : `usually ${kpis.reply.median_minutes} minutes; ${kpis.reply.within_15}% within 15 minutes (${kpis.reply.answered} answered).`}
                </p>
                <div className="mt-4 text-sm">
                    <p className="font-medium">Where your listings came from (12 months)</p>
                    {kpis.sources.length === 0 ? (
                        <p className="text-brand-muted">None yet.</p>
                    ) : (
                        <ul className="mt-1">
                            {kpis.sources.map((s) => (
                                <li key={s.source}>
                                    {s.source}: {s.listings}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SectionCard>
        </div>
    );
}
