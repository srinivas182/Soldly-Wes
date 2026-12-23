import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface ImportRow {
    unique_id: string;
    address: string;
    type: string;
    action: 'new' | 'update' | 'history' | 'skip';
    reason: string | null;
    photos: number;
    agent: string | null;
}

export interface ImportAgent {
    key: string;
    name: string;
    email: string | null;
    match: number | null;
}

export interface ImportPreview {
    id: number;
    source: string;
    rows: ImportRow[];
    agents: ImportAgent[];
    counts: { new: number; update: number; history?: number; skip: number };
}

export interface ImportHistory {
    id: number;
    source: string;
    status: 'importing' | 'done' | 'failed' | 'undone';
    summary: { created: number; updated: number; history?: number; skipped: number; photos: number } | null;
    photos: { expected: number; done: number; failed: number };
    at: string;
    can_undo: boolean;
    undo_until: string | null;
}

interface ImportProps {
    preview: ImportPreview | null;
    team: { id: number; name: string }[];
    history: ImportHistory[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

const actionLabel: Record<ImportRow['action'], string> = { new: 'New draft', update: 'Update draft', history: 'Sold history', skip: 'Skipped' };
const statusLabel: Record<ImportHistory['status'], string> = { importing: 'Importing…', done: 'Done', failed: 'Failed', undone: 'Undone' };

function when(iso: string): string {
    return new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' });
}

/** Switch to SoldSolo: bring listings, photos and agents from another CRM's REAXML export. */
export default function Import({ preview, team, history }: ImportProps) {
    const { flash } = usePage<SharedData>().props;
    const upload = useForm<{ file: File | null; url: string; with_history: boolean }>({ file: null, url: '', with_history: true });
    const [agents, setAgents] = useState<Record<string, string>>(() =>
        Object.fromEntries((preview?.agents ?? []).map((a) => [a.key, a.match === null ? '' : String(a.match)])),
    );

    const check: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post('/agency/import', { forceFormData: true, preserveScroll: true, onSuccess: () => upload.reset() });
    };
    const run = () => {
        if (!preview) return;
        const map = Object.fromEntries(Object.entries(agents).map(([k, v]) => [k, v === '' ? null : v === 'invite' ? 'invite' : Number(v)]));
        router.post(`/agency/import/${preview.id}/run`, { agents: map }, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Switch to SoldSolo">
            <PageHeader
                title="Switch to SoldSolo"
                description="Bring your listings, photos and agents from your current CRM. Check what will happen first; listings arrive as drafts and nothing goes to the portals until you approve each one."
            />
            <IntegrationTabs current="Switch to SoldSolo" />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            <div className="space-y-5">
                {!preview && (
                    <SectionCard title="1. Your listings file">
                        <form onSubmit={check} className="grid gap-4">
                            <p className="text-sm">
                                Export your listings from your CRM in REAXML (the format it sends to realestate.com.au). Upload the file, or paste the
                                address of the CRM’s feed.
                            </p>
                            <label className="text-sm font-medium">
                                REAXML file
                                <input
                                    type="file"
                                    accept=".xml,text/xml,application/xml"
                                    className={field}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                />
                                <InputError message={upload.errors.file} />
                            </label>
                            <label className="text-sm font-medium">
                                Or the feed address
                                <input
                                    type="url"
                                    placeholder="https://"
                                    className={field}
                                    value={upload.data.url}
                                    onChange={(e) => upload.setData('url', e.target.value)}
                                />
                                <InputError message={upload.errors.url} />
                            </label>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={upload.data.with_history}
                                    onChange={(e) => upload.setData('with_history', e.target.checked)}
                                />
                                <span>
                                    Bring sold and leased listings as history
                                    <span className="text-brand-muted block">
                                        They show as your agents’ results. They are never sent to the portals and nobody is emailed.
                                    </span>
                                </span>
                            </label>
                            <div>
                                <button
                                    type="submit"
                                    className={button}
                                    disabled={upload.processing || (!upload.data.file && upload.data.url === '')}
                                >
                                    Check the file
                                </button>
                            </div>
                        </form>
                    </SectionCard>
                )}

                {preview && (
                    <>
                        <SectionCard title="2. What will happen">
                            <p className="text-sm">
                                From <span className="font-medium break-all">{preview.source}</span>: {preview.counts.new} new drafts,{' '}
                                {preview.counts.update} drafts updated, {preview.counts.history ?? 0} sold history, {preview.counts.skip} skipped.
                                Nothing has changed yet.
                            </p>
                            <div className="mt-3 overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="text-brand-muted">
                                            <th className="py-1 font-medium">Listing</th>
                                            <th className="py-1 font-medium">Photos</th>
                                            <th className="py-1 font-medium">Agent</th>
                                            <th className="py-1 font-medium">What happens</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {preview.rows.map((r, i) => (
                                            <tr key={`${r.unique_id}-${i}`} className="border-brand-line border-t">
                                                <td className="py-1.5">
                                                    {r.address}
                                                    <span className="text-brand-muted block text-xs">
                                                        {r.unique_id} · {r.type === 'rental' ? 'For rent' : 'For sale'}
                                                    </span>
                                                </td>
                                                <td className="py-1.5">{r.photos}</td>
                                                <td className="py-1.5">{r.agent ?? '—'}</td>
                                                <td className={`py-1.5 ${r.action === 'skip' ? 'text-brand-muted' : 'font-medium'}`}>
                                                    {actionLabel[r.action]}
                                                    {r.reason && <span className="block text-xs">{r.reason}</span>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </SectionCard>

                        {preview.agents.length > 0 && (
                            <SectionCard title="3. Match your agents">
                                <p className="mb-3 text-sm">
                                    We matched agents by email. Choose a team member for any we couldn’t match, invite them to your team, or leave
                                    them unassigned. Invited agents get their listings when they join.
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {preview.agents.map((a) => (
                                        <label key={a.key} className="text-sm font-medium">
                                            {a.name}
                                            {a.email && <span className="text-brand-muted font-normal"> ({a.email})</span>}
                                            <select
                                                className={field}
                                                value={agents[a.key] ?? ''}
                                                onChange={(e) => setAgents((m) => ({ ...m, [a.key]: e.target.value }))}
                                            >
                                                <option value="">Not assigned</option>
                                                {a.email && a.match === null && <option value="invite">Invite {a.email} to the team</option>}
                                                {team.map((t) => (
                                                    <option key={t.id} value={t.id}>
                                                        {t.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    ))}
                                </div>
                            </SectionCard>
                        )}

                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                className={button}
                                onClick={run}
                                disabled={preview.counts.new + preview.counts.update + (preview.counts.history ?? 0) === 0}
                            >
                                Import {preview.counts.new + preview.counts.update + (preview.counts.history ?? 0)} listings
                            </button>
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => router.delete(`/agency/import/${preview.id}`, { preserveScroll: true })}
                            >
                                Start again
                            </button>
                        </div>
                    </>
                )}

                {history.length > 0 && (
                    <SectionCard title="Earlier imports">
                        <ul className="divide-brand-line divide-y text-sm">
                            {history.map((h) => (
                                <li key={h.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <span>
                                        <span className="block font-medium break-all">{h.source}</span>
                                        <span className="text-brand-muted">
                                            {when(h.at)} · {statusLabel[h.status]}
                                            {h.summary &&
                                                ` · ${h.summary.created} new, ${h.summary.updated} updated, ${h.summary.history ?? 0} sold history, ${h.summary.skipped} skipped`}
                                            {h.photos.expected > 0 && ` · photos ${h.photos.done} of ${h.photos.expected}`}
                                            {h.photos.failed > 0 && `, ${h.photos.failed} could not be copied`}
                                        </span>
                                    </span>
                                    {h.can_undo && (
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        'Undo this import? Its draft listings and sold history are removed or restored; approved listings stay.',
                                                    )
                                                ) {
                                                    router.post(`/agency/import/${h.id}/undo`, {}, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Undo (until {when(h.undo_until ?? h.at)})
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
