import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export type ProspectRow = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    state: string | null;
    current_agency: string | null;
    source: string;
    sponsor: string | null;
    stage: string;
    notes: string | null;
    next_action_at: string | null;
    owner: string | null;
    invited_at: string | null;
};

type ProspectForm = {
    name: string;
    email: string;
    phone: string;
    state: string;
    current_agency: string;
    source: string;
    stage: string;
    notes: string;
    next_action_at: string;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const button = 'border-brand-ink min-h-11 rounded-full border px-4 text-sm font-semibold';

function ProspectEditor({
    prospect,
    stages,
    sources,
    states,
    onDone,
}: {
    prospect?: ProspectRow;
    stages: Record<string, string>;
    sources: Record<string, string>;
    states: { code: string; name: string }[];
    onDone?: () => void;
}) {
    const form = useForm<ProspectForm>({
        name: prospect?.name ?? '',
        email: prospect?.email ?? '',
        phone: prospect?.phone ?? '',
        state: prospect?.state ?? '',
        current_agency: prospect?.current_agency ?? '',
        source: prospect?.source ?? 'other',
        stage: prospect?.stage ?? 'lead',
        notes: prospect?.notes ?? '',
        next_action_at: prospect?.next_action_at ?? '',
    });
    const save = () => {
        const options = { preserveScroll: true, onSuccess: () => (prospect ? onDone?.() : form.reset()) };
        if (prospect) {
            form.put(`/agency/network/prospects/${prospect.id}`, options);
        } else {
            form.post('/agency/network/prospects', options);
        }
    };

    return (
        <div className="grid gap-2 text-sm sm:grid-cols-3">
            <label className="font-medium">
                Name
                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                <InputError message={form.errors.name} />
            </label>
            <label className="font-medium">
                Email
                <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                <InputError message={form.errors.email} />
            </label>
            <label className="font-medium">
                Phone
                <input type="tel" className={field} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
            </label>
            <label className="font-medium">
                State
                <select className={field} value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>
                    <option value="">Not sure</option>
                    {states.map((s) => (
                        <option key={s.code} value={s.code}>
                            {s.name}
                        </option>
                    ))}
                </select>
            </label>
            <label className="font-medium">
                Agency now
                <input className={field} value={form.data.current_agency} onChange={(e) => form.setData('current_agency', e.target.value)} />
            </label>
            <label className="font-medium">
                Where from
                <select className={field} value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                    {Object.entries(sources).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="font-medium">
                Stage
                <select className={field} value={form.data.stage} onChange={(e) => form.setData('stage', e.target.value)}>
                    {Object.entries(stages).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="font-medium">
                Next follow-up
                <input
                    type="date"
                    className={field}
                    value={form.data.next_action_at}
                    onChange={(e) => form.setData('next_action_at', e.target.value)}
                />
            </label>
            <label className="font-medium sm:col-span-3">
                Notes
                <textarea rows={2} className={field} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
            </label>
            <button
                type="button"
                className="bg-brand-ink min-h-11 w-fit rounded-full px-5 font-semibold text-white"
                disabled={form.processing}
                onClick={save}
            >
                {prospect ? 'Save' : 'Add to the pipeline'}
            </button>
        </div>
    );
}

/** Recruiting agents into the network (Sprint 18.6). */
export default function NetworkRecruiting({
    prospects,
    stages,
    sources,
    states,
    join_url,
    imports,
}: {
    prospects: ProspectRow[];
    stages: Record<string, string>;
    sources: Record<string, string>;
    states: { code: string; name: string }[];
    join_url: string | null;
    imports: { id: number; source: string; unmatched: number }[];
}) {
    const [editing, setEditing] = useState<number | null>(null);

    return (
        <BackOfficeShell area="agency" title="Recruiting">
            <PageHeader title="Recruiting" description={join_url ? `Agents apply at ${join_url}` : 'Agents you’re talking to about joining.'} />
            <FlashStatus />
            <div className="grid gap-5">
                {imports.map((i) => (
                    <p key={i.id} className="bg-brand-cream flex flex-wrap items-center justify-between gap-2 rounded-xl p-3 text-sm">
                        <span>
                            {i.unmatched} agents in the import “{i.source}” aren’t in the network yet. Their listings become theirs when they join.
                        </span>
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post(`/agency/network/prospects/import/${i.id}`, {}, { preserveScroll: true })}
                        >
                            Invite them to join
                        </button>
                    </p>
                ))}
                <div className="grid gap-4 lg:grid-cols-3">
                    {Object.entries(stages).map(([stage, label]) => {
                        const rows = prospects.filter((p) => p.stage === stage);

                        return (
                            <SectionCard key={stage} title={`${label} (${rows.length})`}>
                                <ul className="grid gap-3 text-sm">
                                    {rows.map((p) => (
                                        <li key={p.id} className="border-brand-line rounded-xl border bg-white p-3">
                                            {editing === p.id ? (
                                                <ProspectEditor
                                                    prospect={p}
                                                    stages={stages}
                                                    sources={sources}
                                                    states={states}
                                                    onDone={() => setEditing(null)}
                                                />
                                            ) : (
                                                <>
                                                    <p className="font-semibold">{p.name}</p>
                                                    <p className="text-brand-muted">
                                                        {[p.current_agency, p.state, sources[p.source], p.sponsor ? `via ${p.sponsor}` : null]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </p>
                                                    {p.next_action_at && <p>Follow up {p.next_action_at}</p>}
                                                    {p.notes && <p className="text-brand-muted">{p.notes}</p>}
                                                    <span className="mt-2 flex flex-wrap gap-2">
                                                        <button type="button" className="underline" onClick={() => setEditing(p.id)}>
                                                            Edit
                                                        </button>
                                                        {p.email && ['lead', 'talking', 'invited'].includes(p.stage) && (
                                                            <button
                                                                type="button"
                                                                className="underline"
                                                                onClick={() =>
                                                                    router.post(
                                                                        `/agency/network/prospects/${p.id}/invite`,
                                                                        {},
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                            >
                                                                {p.invited_at ? 'Invite again' : 'Invite to apply'}
                                                            </button>
                                                        )}
                                                    </span>
                                                </>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        );
                    })}
                </div>
                <SectionCard title="Add someone">
                    <ProspectEditor stages={stages} sources={sources} states={states} />
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
