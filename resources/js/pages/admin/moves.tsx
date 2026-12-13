import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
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

/** Every agency moving to SoldSolo, soonest deadline first (Sprint 34.1). */
export default function Moves({ moves, labels }: { moves: MoveRow[]; labels: Record<StepKey, string> }) {
    return (
        <BackOfficeShell area="admin" title="Agency moves">
            <PageHeader
                title="Agency moves"
                description="Agencies moving from MRI and other systems: how far each has got and how long until its old system ends. Principals and the team are emailed three days before the end date if steps are still open."
            />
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
