import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

/** Projects this agent can sell (Sprint 18.4). */
export default function AgentProjects({
    projects,
}: {
    projects: { id: number; name: string; suburb: string; state: string; kind: string; available: number; commission: string }[];
}) {
    return (
        <BackOfficeShell area="agent" title="Projects">
            <PageHeader title="Projects" description="New developments you can sell for the network." />
            <SectionCard title={`Projects (${projects.length})`}>
                {projects.length === 0 ? (
                    <p className="text-brand-muted text-sm">No projects to sell right now.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {projects.map((p) => (
                            <li key={p.id} className="flex flex-wrap justify-between gap-2 py-3">
                                <a href={`/agent/projects/${p.id}`} className="font-semibold underline">
                                    {p.name}
                                </a>
                                <span>
                                    {p.kind} · {p.suburb} {p.state} · {p.available} available · commission {p.commission}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
