import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AgentActivityRow {
    id: number;
    name: string;
    opens: number;
    privates: number;
    signed_in: number;
    enquiries: number;
    answered: number;
    offers: number;
    /** Average likelihood score of their buyers (Sprint 47.3). */
    avg_score?: number | null;
}

/** What each agent brings in (Sprint 47.2): from the agent kept on every attendee and enquiry. */
export default function AgentActivity({ days, ranges, agents }: { days: number; ranges: number[]; agents: AgentActivityRow[] }) {
    return (
        <BackOfficeShell area="agency" title="Agent activity">
            <PageHeader
                title="Agent activity"
                description="Opens run, private inspections held, people each agent signed in, enquiries, how many were answered, offers on their listings, and the average likelihood score of their buyers."
            />
            <nav aria-label="Period" className="mb-4 flex flex-wrap gap-2 text-sm">
                {ranges.map((r) => (
                    <Link
                        key={r}
                        href={`/agency/agent-activity?days=${r}`}
                        aria-current={r === days ? 'page' : undefined}
                        className={`rounded-full border px-3 py-1 ${r === days ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
                    >
                        {r === 365 ? 'Last year' : `Last ${r} days`}
                    </Link>
                ))}
            </nav>
            <SectionCard title={`${agents.length} people`}>
                {agents.length === 0 ? (
                    <p className="text-brand-muted text-sm">No one in the team yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <caption className="sr-only">Agent activity, last {days} days</caption>
                            <thead>
                                <tr className="border-brand-line border-b text-left">
                                    <th scope="col" className="py-2 pr-3">
                                        Agent
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        Opens run
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        Private inspections
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        People signed in
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        Enquiries
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        Answered
                                    </th>
                                    <th scope="col" className="py-2 pr-3 text-right">
                                        Offers
                                    </th>
                                    <th scope="col" className="py-2 text-right">
                                        Average buyer score
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {agents.map((a) => (
                                    <tr key={a.id} className="border-brand-line border-b last:border-0">
                                        <th scope="row" className="py-2 pr-3 text-left font-medium">
                                            {a.name}
                                        </th>
                                        <td className="py-2 pr-3 text-right">{a.opens}</td>
                                        <td className="py-2 pr-3 text-right">{a.privates}</td>
                                        <td className="py-2 pr-3 text-right">{a.signed_in}</td>
                                        <td className="py-2 pr-3 text-right">{a.enquiries}</td>
                                        <td className="py-2 pr-3 text-right">
                                            {a.enquiries === 0 ? '–' : `${Math.round((a.answered / a.enquiries) * 100)}%`}
                                        </td>
                                        <td className="py-2 pr-3 text-right">{a.offers}</td>
                                        <td className="py-2 text-right">{a.avg_score ?? '–'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
