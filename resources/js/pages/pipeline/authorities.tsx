import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Row {
    id: number;
    address: string;
    agent: string;
    state: string;
    type: string;
    starts_on: string;
    ends_on: string;
    status: string;
    signed_at: string | null;
    ending_soon: boolean;
}

/** Every listing authority the agency has prepared, with expiry warnings; exportable for audits. */
export default function Authorities({ rows }: { rows: Row[] }) {
    return (
        <BackOfficeShell area="agency" title="Authority register">
            <PipelineTabs current="Pipeline" />
            <PageHeader title="Authority register" description="Every listing authority, its dates and status." />
            <p className="mb-4">
                <a href="/agency/authorities?format=csv" className="underline">
                    Download as a spreadsheet (CSV)
                </a>
            </p>
            <SectionCard title={`${rows.length} authorities`}>
                {rows.length === 0 ? (
                    <p className="text-brand-muted text-sm">None yet. Prepare one from a prospect in the pipeline.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="py-1">Property</th>
                                    <th>Agent</th>
                                    <th>Type</th>
                                    <th>Dates</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.id} className="border-brand-line border-t">
                                        <td className="py-2">
                                            <Link href={`/agency/authorities/${r.id}`} className="underline">
                                                {r.address}
                                            </Link>
                                        </td>
                                        <td>{r.agent}</td>
                                        <td>
                                            {r.type} ({r.state})
                                        </td>
                                        <td className={r.ending_soon ? 'font-medium text-red-700' : ''}>
                                            {r.starts_on} to {r.ends_on}
                                            {r.ending_soon ? ' (ending soon)' : ''}
                                        </td>
                                        <td>{r.status}</td>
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
