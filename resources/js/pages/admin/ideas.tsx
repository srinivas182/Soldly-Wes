import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface AdminIdea {
    id: number;
    title: string;
    body: string;
    status: string;
    status_note: string | null;
    votes: number;
    area: string;
    audience: string;
    page: string | null;
    context: Record<string, string> | null;
    has_screenshot: boolean;
    hidden: boolean;
    merged_into: number | null;
    from: string;
    created_at: string;
}

export interface AdminIdeasProps {
    kind: 'idea' | 'problem' | 'security';
    status: string;
    counts: { idea: number; problem: number; security: number };
    statuses: Record<string, string>;
    ideas: AdminIdea[];
    suggestions: { from: { id: number; title: string; votes: number }; into: { id: number; title: string; votes: number }; score: number }[];
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';
const KINDS = { idea: 'Ideas', problem: 'Problems', security: 'Security' } as const;

function Row({ idea, statuses }: { idea: AdminIdea; statuses: Record<string, string> }) {
    const [status, setStatus] = useState(idea.status);
    const [note, setNote] = useState(idea.status_note ?? '');
    const [into, setInto] = useState('');

    return (
        <li className="border-brand-line border-t py-3 text-sm first:border-t-0">
            <p className="font-semibold">
                #{idea.id} {idea.title}{' '}
                <span className="text-brand-muted font-normal">
                    · {idea.votes} votes · {statuses[idea.status] ?? idea.status}
                </span>
                {idea.hidden && <span className="text-tone-red-fg font-normal"> · hidden</span>}
            </p>
            <p className="text-brand-muted">
                {idea.from} · {idea.area} · {new Date(idea.created_at).toLocaleDateString('en-AU')}
            </p>
            <p className="mt-1 whitespace-pre-line">{idea.body}</p>
            {(idea.page || idea.context) && (
                <p className="text-brand-muted mt-1 text-xs">
                    {idea.page && <>Page: {idea.page}. </>}
                    {idea.context?.screen && <>Screen: {idea.context.screen}. </>}
                    {idea.context?.error && <>Last error: {idea.context.error}. </>}
                    {idea.context?.browser && <>Browser: {idea.context.browser}</>}
                </p>
            )}
            {idea.has_screenshot && (
                <a className="underline" href={`/admin/ideas/${idea.id}/screenshot`} target="_blank" rel="noreferrer">
                    Screenshot
                </a>
            )}
            {idea.status !== 'merged' && (
                <div className="mt-2 flex flex-wrap items-end gap-2">
                    <label>
                        <span className="sr-only">Status of #{idea.id}</span>
                        <select
                            className="border-brand-line rounded-lg border bg-white px-2 py-1.5"
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                        >
                            {Object.entries(statuses)
                                .filter(([k]) => k !== 'merged')
                                .map(([k, label]) => (
                                    <option key={k} value={k}>
                                        {label}
                                    </option>
                                ))}
                        </select>
                    </label>
                    <label className="min-w-56 flex-1">
                        <span className="sr-only">Our answer for #{idea.id}</span>
                        <input
                            className="border-brand-line w-full rounded-lg border bg-white px-2 py-1.5"
                            placeholder={status === 'declined' ? 'Why (everyone sees this)' : 'Our answer (optional, everyone sees this)'}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                    </label>
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => router.put(`/admin/ideas/${idea.id}/status`, { status, note }, { preserveScroll: true })}
                    >
                        Save
                    </button>
                    <label>
                        <span className="sr-only">Merge #{idea.id} into</span>
                        <input
                            className="border-brand-line w-24 rounded-lg border bg-white px-2 py-1.5"
                            placeholder="Into #"
                            inputMode="numeric"
                            value={into}
                            onChange={(e) => setInto(e.target.value)}
                        />
                    </label>
                    <button
                        type="button"
                        className={ghost}
                        disabled={into === ''}
                        onClick={() => router.post(`/admin/ideas/${idea.id}/merge`, { into: Number(into) }, { preserveScroll: true })}
                    >
                        Merge
                    </button>
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => router.post(`/admin/ideas/${idea.id}/hide`, { hidden: !idea.hidden }, { preserveScroll: true })}
                    >
                        {idea.hidden ? 'Show on the board' : 'Hide from the board'}
                    </button>
                </div>
            )}
        </li>
    );
}

/** HQ: every idea and problem, merge suggestions, and the link to What's new (Sprint 35.1). */
export default function AdminIdeas({ kind, status, counts, statuses, ideas, suggestions }: AdminIdeasProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;

    return (
        <BackOfficeShell area="admin" title="Ideas and problems">
            <PageHeader
                title="Ideas and problems"
                description="From every agency, agent and seller. Move each one on and everyone following it is told."
                actions={
                    <>
                        <Link href="/admin/releases" className={ghost}>
                            What’s new
                        </Link>
                        <Link href="/admin/rewards" className={ghost}>
                            Rewards
                        </Link>
                        <Link href="/admin/mcs" className={ghost}>
                            MCS partner
                        </Link>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="mb-4 flex flex-wrap gap-2">
                {(Object.keys(KINDS) as (keyof typeof KINDS)[]).map((k) => (
                    <Link
                        key={k}
                        href={`/admin/ideas?kind=${k}`}
                        className={`${ghost} ${kind === k ? 'border-brand-ink bg-brand-cream' : ''}`}
                        aria-current={kind === k ? 'page' : undefined}
                    >
                        {KINDS[k]} ({counts[k]} new)
                    </Link>
                ))}
                <Link href={`/admin/ideas?kind=${kind}&status=${status === 'open' ? 'all' : 'open'}`} className={ghost}>
                    {status === 'open' ? 'Show closed too' : 'Open only'}
                </Link>
            </div>
            {suggestions.length > 0 && (
                <SectionCard title="These look the same" className="mb-5">
                    <ul className="space-y-2 text-sm">
                        {suggestions.map((s) => (
                            <li key={`${s.from.id}-${s.into.id}`} className="flex flex-wrap items-center gap-2">
                                “{s.from.title}” ({s.from.votes}) and “{s.into.title}” ({s.into.votes})
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => router.post(`/admin/ideas/${s.from.id}/merge`, { into: s.into.id }, { preserveScroll: true })}
                                >
                                    Merge into #{s.into.id}
                                </button>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            <SectionCard title={`${ideas.length} ${KINDS[kind].toLowerCase()}`}>
                {ideas.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing here.</p>
                ) : (
                    <ul>
                        {ideas.map((i) => (
                            <Row key={i.id} idea={i} statuses={statuses} />
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
