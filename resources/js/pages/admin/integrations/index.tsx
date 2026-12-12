import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

import { type IntegrationStatus, IntegrationStatusBadge } from './status';

interface Item {
    key: string;
    name: string;
    group: string;
    summary: string;
    status: IntegrationStatus;
    tested_at: string | null;
}

/** Admin › Integrations (Sprint 28.1): every outside service and its status. */
export default function Integrations({ groups, integrations }: { groups: Record<string, string>; integrations: Item[] }) {
    const { flash } = usePage<SharedData>().props;

    return (
        <BackOfficeShell area="admin" title="Integrations">
            <PageHeader
                title="Integrations"
                description="Connect the outside services SoldSolo uses. Each one has the steps to get its keys and a test. Keys are stored encrypted and never shown in full."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="space-y-5">
                {Object.entries(groups).map(([group, title]) => (
                    <SectionCard key={group} title={title}>
                        <ul className="divide-brand-line divide-y">
                            {integrations
                                .filter((i) => i.group === group)
                                .map((i) => (
                                    <li key={i.key}>
                                        <Link
                                            href={`/admin/integrations/${i.key}`}
                                            className="hover:bg-brand-cream/60 -mx-2 flex items-center gap-4 rounded-xl px-2 py-3"
                                        >
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-semibold">{i.name}</span>
                                                <span className="text-brand-muted block text-sm">{i.summary}</span>
                                            </span>
                                            <IntegrationStatusBadge status={i.status} />
                                            <ChevronRight className="text-brand-muted size-4 shrink-0" aria-hidden />
                                        </Link>
                                    </li>
                                ))}
                        </ul>
                    </SectionCard>
                ))}
            </div>
        </BackOfficeShell>
    );
}
