import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';

interface AiAssistantsProps {
    days: number;
    enabled: boolean;
    endpoint: string;
    tools: { tool: string; label: string; calls: number; failed: number }[];
    clients: { client: string; calls: number }[];
    enquiries: number;
    empty_searches: number;
}

/** Super admin: SoldSolo homes in ChatGPT, Claude and other AI assistants (Sprint 16.3). */
export default function AiAssistants({ days, enabled, endpoint, tools, clients, enquiries, empty_searches }: AiAssistantsProps) {
    const [saving, setSaving] = useState(false);
    const [copied, setCopied] = useState(false);
    const toggle = () => {
        setSaving(true);
        router.put('/admin/ai-assistants', { enabled: !enabled }, { preserveScroll: true, onFinish: () => setSaving(false) });
    };
    const copy = () => {
        void navigator.clipboard?.writeText(endpoint).then(() => setCopied(true));
    };

    return (
        <BackOfficeShell area="admin" title="AI assistants">
            <PageHeader
                title="AI assistants"
                description="Buyers can search SoldSolo homes and send enquiries from ChatGPT, Claude and other assistants. Only what's on the listing page is shared."
                actions={[7, 30, 90].map((d) => (
                    <Link
                        key={d}
                        href={`/admin/ai-assistants?days=${d}`}
                        className={`inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${d === days ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
                        aria-current={d === days ? 'page' : undefined}
                    >
                        {d} days
                    </Link>
                ))}
            />
            <div className="space-y-5">
                <SectionCard title="Connection">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <p>
                            <span
                                className={`mr-2 inline-block rounded-full px-3 py-1 text-sm font-medium ${enabled ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900'}`}
                            >
                                {enabled ? 'On' : 'Off'}
                            </span>
                            {enabled ? 'Assistants can find and open live homes.' : 'Assistants get a "switched off" answer.'}
                        </p>
                        <Button type="button" variant={enabled ? 'outline' : 'default'} onClick={toggle} disabled={saving}>
                            {enabled ? 'Switch off' : 'Switch on'}
                        </Button>
                    </div>
                    <div className="mt-4">
                        <p className="text-brand-muted text-sm">Server address for the ChatGPT app and Claude connector listings</p>
                        <div className="mt-1 flex flex-wrap items-center gap-2">
                            <code className="bg-brand-cream rounded px-2 py-1 text-sm break-all">{endpoint}</code>
                            <Button type="button" variant="outline" size="sm" onClick={copy}>
                                {copied ? 'Copied' : 'Copy'}
                            </Button>
                        </div>
                    </div>
                </SectionCard>

                <div className="grid gap-5 sm:grid-cols-2">
                    <SectionCard title={`Enquiries sent, last ${days} days`}>
                        <p className="text-3xl font-semibold">{enquiries}</p>
                        <p className="text-brand-muted mt-1 text-sm">Each one was confirmed by the buyer before it was sent.</p>
                    </SectionCard>
                    <SectionCard title="Searches with no results">
                        <p className="text-3xl font-semibold">{empty_searches}</p>
                        <p className="text-brand-muted mt-1 text-sm">Demand we couldn't meet. Search words are never kept.</p>
                    </SectionCard>
                </div>

                <SectionCard title="Tool use">
                    <table className="w-full text-left text-sm">
                        <thead className="text-brand-muted">
                            <tr>
                                <th scope="col" className="py-2 pr-4 font-medium">
                                    Tool
                                </th>
                                <th scope="col" className="py-2 pr-4 font-medium">
                                    Calls
                                </th>
                                <th scope="col" className="py-2 font-medium">
                                    Failed
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {tools.map((t) => (
                                <tr key={t.tool} className="border-brand-line border-t">
                                    <th scope="row" className="py-2 pr-4 font-medium">
                                        {t.label}
                                    </th>
                                    <td className="py-2 pr-4">{t.calls}</td>
                                    <td className="py-2">{t.failed}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </SectionCard>

                <SectionCard title="Assistants">
                    {clients.length === 0 ? (
                        <p className="text-brand-muted">No assistant has connected yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {clients.map((c) => (
                                <li key={c.client} className="flex justify-between py-2 text-sm">
                                    <span>{c.client}</span>
                                    <span className="font-semibold">{c.calls}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
