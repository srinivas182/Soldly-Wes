import { router } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

type StepKey = 'source' | 'team' | 'listings' | 'contacts' | 'live' | 'switch';

export interface MoveRow {
    agency: { id: number; name: string };
    source: string;
    status: 'moving' | 'done';
    ends_on: string | null;
    days_left: number | null;
    steps: Record<StepKey, boolean>;
    done: number;
    total: number;
    counts: { members: number; invited: number; waiting: number; live: number; history: number; contacts: number };
    held: number;
    updated_at: string;
}

export interface AssistedRow {
    id: number;
    agency: string | null;
    notes: string;
    scope: string[];
    status: 'active' | 'ended' | 'expired';
    until: string;
    renewals: number;
    assignee: string | null;
    more_time_requested: boolean;
    from: string | null;
    progress: { done: number; total: number } | null;
}

/** Every agency moving to SoldSolo, soonest deadline first (Sprint 34.1), and the assisted moves queue (Sprint 34.5). */
export default function Moves({ moves, labels, assisted = [] }: { moves: MoveRow[]; labels: Record<StepKey, string>; assisted?: AssistedRow[] }) {
    return (
        <BackOfficeShell area="admin" title="Moves to SoldSolo">
            <PageHeader
                title="Moves to SoldSolo"
                description="Agencies moving from MRI and other systems: how far each has got and how long until its old system ends. Principals and the team are emailed three days before the end date if steps are still open."
            />
            <StatStrip
                stats={[
                    { label: 'Moving now', value: moves.filter((m) => m.status === 'moving').length },
                    { label: 'Done', value: moves.filter((m) => m.status === 'done').length },
                    {
                        label: 'Old system ends this week',
                        value: moves.filter((m) => m.status === 'moving' && m.days_left !== null && m.days_left <= 7).length,
                    },
                    { label: 'Assisted moves open', value: assisted.filter((a) => a.status === 'active').length },
                ]}
            />
            <SectionCard title={`Assisted moves: ${assisted.filter((a) => a.status === 'active').length} open`} className="mb-5">
                {assisted.length === 0 ? (
                    <p className="text-brand-muted text-sm">No agency has asked us to do its move yet.</p>
                ) : (
                    <ul className="space-y-3 text-sm">
                        {assisted.map((a) => {
                            const daysLeft = Math.max(0, Math.ceil((new Date(a.until).getTime() - Date.now()) / 86_400_000));
                            return (
                                <li key={a.id} className="border-brand-line rounded-xl border p-3">
                                    <p className="font-semibold">
                                        {a.agency}
                                        {a.from && <span className="text-brand-muted font-normal"> · from {a.from}</span>}
                                        {a.progress && (
                                            <span className="text-brand-muted font-normal">
                                                {' '}
                                                · {a.progress.done} of {a.progress.total} steps
                                            </span>
                                        )}
                                    </p>
                                    <p>{a.scope.join('; ')}</p>
                                    {a.notes && <p className="text-brand-muted">“{a.notes}”</p>}
                                    <p className="text-brand-muted">
                                        {a.status === 'active'
                                            ? `${daysLeft} ${daysLeft === 1 ? 'day' : 'days'} of access left`
                                            : a.status === 'expired'
                                              ? 'Access ran out'
                                              : 'Ended by the agency'}
                                        {a.assignee ? ` · ${a.assignee} is on it` : ' · nobody on it yet'}
                                        {a.more_time_requested && ' · more time asked for'}
                                    </p>
                                    {a.status === 'active' && (
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                                                onClick={() => router.post(`/admin/moves/${a.id}/enter`)}
                                            >
                                                Open their back office
                                            </button>
                                            {!a.assignee && (
                                                <button
                                                    type="button"
                                                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4"
                                                    onClick={() => router.post(`/admin/moves/${a.id}/assign`, {}, { preserveScroll: true })}
                                                >
                                                    I’ll take it
                                                </button>
                                            )}
                                            {!a.more_time_requested && (
                                                <button
                                                    type="button"
                                                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4"
                                                    onClick={() => router.post(`/admin/moves/${a.id}/more-time`, {}, { preserveScroll: true })}
                                                >
                                                    Request more time
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title={`${moves.filter((m) => m.status === 'moving').length} moving`}>
                {moves.length === 0 ? (
                    <p className="text-sm">No agency has started a move yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-1 font-medium">Agency</th>
                                    <th className="py-1 font-medium">From</th>
                                    <th className="py-1 font-medium">Old system ends</th>
                                    <th className="py-1 font-medium">Steps</th>
                                    <th className="py-1 font-medium">Listings</th>
                                    <th className="py-1 font-medium">Contacts</th>
                                </tr>
                            </thead>
                            <tbody>
                                {moves.map((m) => {
                                    const open = (Object.keys(m.steps) as StepKey[]).filter((k) => !m.steps[k]);
                                    const urgent = m.status === 'moving' && m.days_left !== null && m.days_left <= 3;
                                    return (
                                        <tr key={m.agency.id} className="border-brand-line border-t align-top">
                                            <td className="py-2 font-medium">{m.agency.name}</td>
                                            <td className="py-2">{m.source}</td>
                                            <td className={`py-2 ${urgent ? 'font-semibold text-red-700' : ''}`}>
                                                {m.ends_on ?? '—'}
                                                {m.status === 'moving' && m.days_left !== null && (
                                                    <span className="block text-xs">{m.days_left >= 0 ? `${m.days_left} days left` : 'Ended'}</span>
                                                )}
                                            </td>
                                            <td className="py-2">
                                                {m.status === 'done' ? 'Finished' : `${m.done} of ${m.total}`}
                                                {m.status === 'moving' && open.length > 0 && (
                                                    <span className="text-brand-muted block text-xs">
                                                        To do: {open.map((k) => labels[k]).join(', ')}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2">
                                                {m.counts.live} live, {m.counts.waiting} waiting, {m.counts.history} sold history
                                                {m.held > 0 && <span className="block text-xs text-red-700">{m.held} held at go live</span>}
                                            </td>
                                            <td className="py-2">{m.counts.contacts}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
