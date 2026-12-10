import { Link } from '@inertiajs/react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface FunnelProps {
    days: number;
    steps: { event: string; label: string; visits: number }[];
    channels: { channel: string; label: string; counts: Record<string, number> }[];
}

/** Super admin: unique visits at each step of both public sites, and where they came from. */
export default function Funnel({ days, steps, channels }: FunnelProps) {
    const max = Math.max(1, ...steps.map((s) => s.visits));

    return (
        <BackOfficeShell area="admin" title="Public site funnel">
            <PageHeader
                title="Public site funnel"
                description="Unique visits from our own records. No third-party trackers."
                actions={[7, 30, 90].map((d) => (
                    <Link
                        key={d}
                        href={`/admin/funnel?days=${d}`}
                        className={`inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${d === days ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
                        aria-current={d === days ? 'page' : undefined}
                    >
                        {d} days
                    </Link>
                ))}
            />
            <div className="space-y-5">
                <SectionCard title={`Steps, last ${days} days`}>
                    <ul className="space-y-3">
                        {steps.map((s) => (
                            <li key={s.event}>
                                <div className="flex justify-between text-sm">
                                    <span>{s.label}</span>
                                    <span className="font-semibold">{s.visits}</span>
                                </div>
                                <div className="bg-brand-cream mt-1 h-2 rounded-full" aria-hidden="true">
                                    <div className="bg-brand-green h-2 rounded-full" style={{ width: `${(s.visits / max) * 100}%` }} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
                <SectionCard title="By channel" action={{ href: '/admin/ai-assistants', label: 'AI assistants (ChatGPT, Claude)' }}>
                    {channels.length === 0 ? (
                        <p className="text-brand-muted">No visits recorded yet.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[640px] text-left text-sm">
                                <thead className="text-brand-muted">
                                    <tr>
                                        <th scope="col" className="py-2 pr-4">
                                            Channel
                                        </th>
                                        {steps.map((s) => (
                                            <th key={s.event} scope="col" className="py-2 pr-4 font-medium">
                                                {s.label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {channels.map((c) => (
                                        <tr key={c.channel} className="border-brand-line border-t">
                                            <th scope="row" className="py-2 pr-4 font-medium">
                                                {c.label}
                                            </th>
                                            {steps.map((s) => (
                                                <td key={s.event} className="py-2 pr-4">
                                                    {c.counts[s.event] ?? 0}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
