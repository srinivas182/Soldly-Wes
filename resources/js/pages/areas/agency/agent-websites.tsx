import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StorefrontTabs } from '@/components/soldly/storefront-tabs';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface AgentWebsitesProps {
    rules: { lock: string; approval: boolean; locks: Record<string, string>; can_change: boolean };
    billed: number;
    agents: { user_id: number; name: string; site_id: number | null; status: 'none' | 'draft' | 'live'; url: string | null; completeness: number }[];
    waiting: { id: number; title: string; agent: string | null; first: boolean; requested_at: string | null; preview: string }[];
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const statusLabel = { none: 'Not started', draft: 'Draft, not live', live: 'Live' };

function Waiting({ item }: { item: AgentWebsitesProps['waiting'][number] }) {
    const [note, setNote] = useState('');
    const [sending, setSending] = useState(false);

    return (
        <li className="py-3 text-sm">
            <p className="font-medium">
                {item.agent}: {item.title}
            </p>
            {item.first && <p className="text-brand-muted text-xs">Their first publish: once live they count as an agent on your plan.</p>}
            <div className="mt-2 flex flex-wrap gap-2">
                <a href={item.preview} target="_blank" rel="noreferrer" className={ghost}>
                    Preview<span className="sr-only"> (opens in a new tab)</span>
                </a>
                <button
                    type="button"
                    className={button}
                    onClick={() => router.post(`/agency/agent-websites/pages/${item.id}/approve`, {}, { preserveScroll: true })}
                >
                    Approve and publish
                </button>
                <button type="button" className={ghost} onClick={() => setSending((s) => !s)} aria-expanded={sending}>
                    Send back
                </button>
            </div>
            {sending && (
                <div className="mt-2 grid gap-2">
                    <label className="text-sm font-medium">
                        What should they change?
                        <textarea
                            rows={2}
                            maxLength={500}
                            className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                    </label>
                    <div>
                        <button
                            type="button"
                            className={ghost}
                            disabled={note.trim() === ''}
                            onClick={() => router.post(`/agency/agent-websites/pages/${item.id}/send-back`, { note }, { preserveScroll: true })}
                        >
                            Send back with this note
                        </button>
                    </div>
                </div>
            )}
        </li>
    );
}

/** Every agent's website: what agents may change, approvals, and how complete each site is (Sprint 33.2). */
export default function AgentWebsites({ rules, billed, agents, waiting }: AgentWebsitesProps) {
    const { flash } = usePage<SharedData>().props;
    const save = (lock: string, approval: boolean) => router.put('/agency/agent-websites/rules', { lock, approval }, { preserveScroll: true });

    return (
        <BackOfficeShell area="agency" title="Agent websites">
            <PageHeader
                title="Agent websites"
                description="Every agent has their own website in the drag-and-drop builder, with their listings, results and verified reviews, under your brand."
            />
            <StorefrontTabs current="Agent websites" />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.3fr_1fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title={waiting.length === 0 ? 'Nothing waiting for you' : `${waiting.length} waiting for you`}>
                        {waiting.length === 0 ? (
                            <p className="text-sm">When an agent asks to publish, their changes appear here.</p>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {waiting.map((w) => (
                                    <Waiting key={w.id} item={w} />
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Your agents">
                        <ul className="divide-brand-line divide-y text-sm">
                            {agents.map((a) => (
                                <li key={a.user_id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                    <span>
                                        <span className="font-medium">{a.name}</span>
                                        <span className="text-brand-muted block text-xs">
                                            {statusLabel[a.status]}
                                            {a.status !== 'none' && ` · ${a.completeness}% complete`}
                                        </span>
                                    </span>
                                    <span className="flex gap-2">
                                        {a.url && a.status === 'live' && (
                                            <a href={a.url} target="_blank" rel="noreferrer" className={ghost}>
                                                View<span className="sr-only"> {a.name}’s website (opens in a new tab)</span>
                                            </a>
                                        )}
                                        {a.site_id && a.status === 'live' && (
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() => {
                                                    if (window.confirm(`Take ${a.name}’s website offline? Their pages are kept.`)) {
                                                        router.post(`/agency/agent-websites/${a.site_id}/unpublish`, {}, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Take offline
                                            </button>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-brand-muted mt-3 text-xs">
                            {billed} {billed === 1 ? 'agent counts' : 'agents count'} on your plan: those whose website is live.
                        </p>
                    </SectionCard>
                </div>

                <SectionCard title="What agents may change">
                    <div className="grid gap-2" role="radiogroup" aria-label="What agents may change">
                        {Object.entries(rules.locks).map(([key, label]) => (
                            <label key={key} className="flex items-start gap-2 text-sm">
                                <input
                                    type="radio"
                                    name="lock"
                                    className="mt-1"
                                    checked={rules.lock === key}
                                    disabled={!rules.can_change}
                                    onChange={() => save(key, rules.approval)}
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                    <label className="mt-4 flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={rules.approval}
                            disabled={!rules.can_change}
                            onChange={(e) => save(rules.lock, e.target.checked)}
                        />
                        <span>
                            I approve changes before they go live
                            <span className="text-brand-muted block">
                                Recommended. An agent’s first publish also adds them to the agents on your plan.
                            </span>
                        </span>
                    </label>
                    {!rules.can_change && <p className="text-brand-muted mt-2 text-xs">Only a principal can change these.</p>}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
