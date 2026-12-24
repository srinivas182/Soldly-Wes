import { Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Copy, ExternalLink, RefreshCw } from 'lucide-react';
import { useState } from 'react';

import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { button, buttonDanger, buttonPrimary } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface SreConnectionRow {
    id: number;
    type: 'agency' | 'agent';
    /** Sprint 63.3: the ID socialrealestate.ai also sees, to quote to either support team. */
    connection_id: string;
    name: string;
    connected_by: string | null;
    connected_at: string | null;
    last_read_at: string | null;
    full_sync_at: string | null;
    resync_requested_at: string | null;
    shared: number;
    counts: Record<string, number>;
    problem: { at: string | null; message: string } | null;
    can_change: boolean;
}

interface SreConnectionProps {
    area: 'agency' | 'agent';
    configured: boolean;
    connectUrl: string;
    connections: SreConnectionRow[];
    agencyConnected?: boolean;
    canManage: boolean;
    feedsUrl: string | null;
    status: string | null;
}

/** "Today, 2:15 pm", "Yesterday, 9:02 am" or "3 Dec, 4:40 pm". */
export function when(iso: string | null, now = new Date()): string {
    if (!iso) return 'Not yet';
    const d = new Date(iso);
    const time = d.toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit' });
    const day = new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    if (day === today) return `Today, ${time}`;
    if (today - day === 86_400_000) return `Yesterday, ${time}`;
    return `${d.toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}, ${time}`;
}

const COUNT_LABELS: [string, string][] = [
    ['draft', 'Drafts waiting for a package'],
    ['live', 'Live'],
    ['rejected', 'Refused'],
    ['removed', 'Removed'],
];

function Steps({ area, connectUrl, feedsUrl }: { area: 'agency' | 'agent'; connectUrl: string; feedsUrl: string | null }) {
    return (
        <div className="grid gap-5 lg:grid-cols-[2fr_1fr]">
            <SectionCard title="Connect in three steps">
                <ol className="grid gap-4">
                    <li className="flex gap-3">
                        <span className="bg-brand-mint text-brand-green flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                            1
                        </span>
                        <div>
                            <p className="font-medium">Press Connect socialrealestate.ai</p>
                            <p className="text-brand-muted text-sm">socialrealestate.ai opens. Sign in there, or create a free account.</p>
                        </div>
                    </li>
                    <li className="flex gap-3">
                        <span className="bg-brand-mint text-brand-green flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                            2
                        </span>
                        <div>
                            <p className="font-medium">Approve on SoldSolo</p>
                            <p className="text-brand-muted text-sm">
                                {area === 'agency'
                                    ? 'You come back here to say yes. A principal or admin approves for the whole agency.'
                                    : 'You come back here to say yes, for the listings you lead.'}
                            </p>
                        </div>
                    </li>
                    <li className="flex gap-3">
                        <span className="bg-brand-mint text-brand-green flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                            3
                        </span>
                        <div>
                            <p className="font-medium">Your listings appear on socialrealestate.ai as drafts</p>
                            <p className="text-brand-muted text-sm">
                                Usually within a minute. Choose how to list them on socialrealestate.ai. Every change you make here follows straight
                                away, and socialrealestate.ai also checks every 15 minutes.
                            </p>
                        </div>
                    </li>
                </ol>
                <a href={connectUrl} className={`${buttonPrimary} mt-5`}>
                    Connect socialrealestate.ai
                    <ExternalLink className="size-4" aria-hidden />
                </a>
                <p className="text-brand-muted mt-3 text-sm">
                    Already on socialrealestate.ai? You can also start there: Integrations, then Connect SoldSolo. It ends in the same place.
                </p>
            </SectionCard>
            {feedsUrl && (
                <SectionCard title="Or use a feed address">
                    <p className="text-sm">
                        Like Eagle and other CRMs: copy your private feed address into socialrealestate.ai, and it reads your listings every 15
                        minutes.
                    </p>
                    <Link href={feedsUrl} className={`${button} mt-4`}>
                        Get your feed address
                    </Link>
                    <p className="text-brand-muted mt-3 text-sm">Connecting is faster: changes arrive in moments instead of up to 15 minutes.</p>
                </SectionCard>
            )}
        </div>
    );
}

function CopyButton({ value }: { value: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <button
            type="button"
            className="text-brand-green inline-flex min-h-8 items-center gap-1 text-sm font-semibold hover:underline"
            onClick={() => {
                void navigator.clipboard?.writeText(value);
                setCopied(true);
                window.setTimeout(() => setCopied(false), 2000);
            }}
        >
            <Copy className="size-3.5" aria-hidden />
            {copied ? 'Copied' : 'Copy'}
        </button>
    );
}

function ConnectionCard({ c, area }: { c: SreConnectionRow; area: 'agency' | 'agent' }) {
    const base = area === 'agency' ? '/agency' : '/agent';
    const counts = COUNT_LABELS.filter(([key]) => (c.counts[key] ?? 0) > 0);

    return (
        <SectionCard title={c.type === 'agency' ? `${c.name}: every listing` : `${c.name}: the listings they lead`}>
            <p className="text-tone-green-fg inline-flex items-center gap-1.5 font-semibold">
                <CheckCircle2 className="size-5" aria-hidden />
                Connected
            </p>
            <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div>
                    <dt className="text-brand-muted">Connected by</dt>
                    <dd>
                        {c.connected_by ?? 'Someone at your agency'}, {when(c.connected_at)}
                    </dd>
                </div>
                <div>
                    <dt className="text-brand-muted">socialrealestate.ai last read your listings</dt>
                    <dd>{when(c.last_read_at)}</dd>
                </div>
                <div className="sm:col-span-2">
                    <dt className="text-brand-muted">Connection ID (quote it to either support team)</dt>
                    <dd className="flex items-center gap-2">
                        <code className="bg-brand-mint rounded-md px-2 py-0.5 font-mono text-sm">{c.connection_id}</code>
                        <CopyButton value={c.connection_id} />
                    </dd>
                </div>
                <div>
                    <dt className="text-brand-muted">Listings shared</dt>
                    <dd>{c.shared}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted">On socialrealestate.ai</dt>
                    <dd>
                        {counts.length === 0 ? 'Waiting for its first report' : counts.map(([key, label]) => `${label}: ${c.counts[key]}`).join(', ')}
                    </dd>
                </div>
            </dl>
            {c.problem && (
                <p role="alert" className="bg-tone-orange-bg text-tone-orange-fg mt-4 flex gap-2 rounded-xl p-3 text-sm">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                    {c.problem.message}
                </p>
            )}
            {c.can_change && (
                <div className="mt-5 flex flex-wrap gap-2">
                    <button
                        type="button"
                        className={button}
                        onClick={() => router.post(`${base}/connect-socialrealestate/${c.id}/resync`, {}, { preserveScroll: true })}
                    >
                        <RefreshCw className="size-4" aria-hidden />
                        Send everything again
                    </button>
                    <a href="https://socialrealestate.ai" target="_blank" rel="noreferrer" className={button}>
                        Open socialrealestate.ai
                        <ExternalLink className="size-4" aria-hidden />
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                    <button
                        type="button"
                        className={buttonDanger}
                        onClick={() => {
                            if (
                                window.confirm(
                                    'Disconnect socialrealestate.ai? It stops getting your listings. Listings already there stay until you remove them on socialrealestate.ai.',
                                )
                            ) {
                                router.delete(`${base}/connect-socialrealestate/${c.id}`, { preserveScroll: true });
                            }
                        }}
                    >
                        Disconnect
                    </button>
                </div>
            )}
        </SectionCard>
    );
}

/** socialrealestate.ai in the agency and agent back offices (Sprint 63.2). */
export default function SreConnection({
    area,
    configured,
    connectUrl,
    connections,
    agencyConnected = false,
    canManage,
    feedsUrl,
    status,
}: SreConnectionProps) {
    const agencyWide = connections.find((c) => c.type === 'agency');
    const agents = connections.filter((c) => c.type === 'agent');

    return (
        <BackOfficeShell area={area} title="socialrealestate.ai">
            <PageHeader
                title="socialrealestate.ai"
                description={
                    area === 'agency'
                        ? 'Show every listing on socialrealestate.ai. Connect once and they stay up to date by themselves.'
                        : 'Show the listings you lead on socialrealestate.ai. Connect once and they stay up to date by themselves.'
                }
            />
            {area === 'agency' && <IntegrationTabs current="socialrealestate.ai" />}

            {status && (
                <p role="status" className="mb-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    {status}
                </p>
            )}

            {!configured ? (
                <SectionCard title="Coming soon">
                    <p className="text-sm">Connecting socialrealestate.ai isn't switched on yet. Your HQ team will let you know when it is.</p>
                </SectionCard>
            ) : (
                <div className="grid gap-5">
                    {agencyWide && <ConnectionCard c={agencyWide} area={area} />}
                    {area === 'agent' && agencyConnected && agents.length === 0 && (
                        <SectionCard title="Your agency is connected">
                            <p className="text-sm">
                                Your agency already shares every listing with socialrealestate.ai, yours included. You don't need to do anything.
                            </p>
                        </SectionCard>
                    )}
                    {!agencyWide && (area === 'agency' ? canManage : !agencyConnected && agents.length === 0) && (
                        <Steps area={area} connectUrl={connectUrl} feedsUrl={feedsUrl} />
                    )}
                    {area === 'agency' && !agencyWide && !canManage && (
                        <SectionCard title="Not connected">
                            <p className="text-sm">
                                A principal or admin connects the agency. Agents can connect their own listings from their back office.
                            </p>
                        </SectionCard>
                    )}
                    {agents.length > 0 && (
                        <>
                            {area === 'agency' && <h2 className="mt-2 text-lg font-semibold">Agents who connected their own listings</h2>}
                            {agents.map((c) => (
                                <ConnectionCard key={c.id} c={c} area={area} />
                            ))}
                        </>
                    )}
                </div>
            )}
        </BackOfficeShell>
    );
}
