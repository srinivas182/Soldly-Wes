import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { LotTable, ProgressSummary, ReservationList, type LotRow, type Progress, type ReservationRow } from '@/components/soldly/project-stock';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type ProjectData = {
    id: number;
    name: string;
    developer_name: string | null;
    kind: string;
    address: string | null;
    suburb_name: string;
    state: string;
    postcode: string | null;
    description: string | null;
    status: string;
    hold_hours: number;
    max_holds_per_agent: number;
    sell_scope: string;
    commission_type: string;
    commission_value: number;
    paid_on_exchange_percent: number;
    completion_date: string | null;
    public_url: string | null;
};

type Props = {
    project: ProjectData;
    progress: Progress;
    lots: LotRow[];
    reservations: ReservationRow[];
    documents: { id: number; title: string; size: number; url: string }[];
    agents: { id: number; name: string }[];
    selected: number[];
    developers: { email: string; accepted: boolean }[];
    kinds: Record<string, string>;
    csv_columns: string[];
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';
const primary = 'bg-brand-ink min-h-11 w-fit rounded-full px-5 text-sm font-semibold text-white';
const button = 'border-brand-ink min-h-11 rounded-full border px-4 text-sm font-semibold';

type EditForm = Omit<ProjectData, 'id' | 'public_url'>;

/** One project: settings, lots, reservations, documents, agents and the developer's login (Sprint 18.4). */
export default function ProjectPage({ project, progress, lots, reservations, documents, agents, selected, developers, kinds, csv_columns }: Props) {
    const { id, public_url, ...rest } = project;
    const edit = useForm<EditForm>(rest);
    const csv = useForm<{ csv: string; file: File | null }>({ csv: '', file: null });
    const doc = useForm<{ title: string; file: File | null }>({ title: '', file: null });
    const dev = useForm({ email: '' });
    const [chosen, setChosen] = useState<number[]>(selected);
    const base = `/agency/projects/${id}`;

    return (
        <BackOfficeShell area="agency" title={project.name}>
            <PageHeader
                title={project.name}
                description={`${kinds[project.kind] ?? project.kind} · ${project.suburb_name} ${project.state} · ${project.status}`}
                actions={
                    public_url && project.status === 'selling' ? (
                        <a href={public_url} className={`${button} inline-flex items-center`}>
                            Public page
                        </a>
                    ) : undefined
                }
            />
            <FlashStatus />
            <div className="grid gap-5">
                <SectionCard title="Progress">
                    <ProgressSummary progress={progress} />
                </SectionCard>
                <SectionCard title={`Reservations (${reservations.length})`}>
                    <ReservationList reservations={reservations} base={`${base}/reservations`} />
                </SectionCard>
                <SectionCard title={`Lots (${lots.length})`}>
                    <LotTable
                        lots={lots}
                        actions={(l) =>
                            l.status === 'held' ? (
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() => router.put(`${base}/lots/${l.id}`, { action: 'release' }, { preserveScroll: true })}
                                >
                                    Release hold
                                </button>
                            ) : l.status === 'available' ? (
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() => router.put(`${base}/lots/${l.id}`, { action: 'withdraw' }, { preserveScroll: true })}
                                >
                                    Withdraw
                                </button>
                            ) : l.status === 'withdrawn' ? (
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() => router.put(`${base}/lots/${l.id}`, { action: 'restore' }, { preserveScroll: true })}
                                >
                                    Put back on sale
                                </button>
                            ) : null
                        }
                    />
                    <form
                        className="border-brand-line mt-4 grid gap-2 border-t pt-4 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            csv.post(`${base}/lots`, { preserveScroll: true, forceFormData: true, onSuccess: () => csv.reset() });
                        }}
                    >
                        <p className="font-medium">
                            Add or update lots from a price list (CSV). Columns: {csv_columns.join(', ')}. Lot and price are required.
                        </p>
                        <input
                            type="file"
                            accept=".csv,text/csv"
                            aria-label="Price list file"
                            onChange={(e) => csv.setData('file', e.target.files?.[0] ?? null)}
                        />
                        <label>
                            Or paste it here
                            <textarea
                                rows={4}
                                className={`${field} font-mono`}
                                value={csv.data.csv}
                                onChange={(e) => csv.setData('csv', e.target.value)}
                            />
                        </label>
                        <InputError message={csv.errors.csv ?? csv.errors.file} />
                        <button type="submit" className={primary} disabled={csv.processing}>
                            Load lots
                        </button>
                    </form>
                </SectionCard>

                <SectionCard title="Project details and selling rules">
                    <div className="grid gap-3 text-sm sm:grid-cols-2">
                        <label className="font-medium">
                            Name
                            <input className={field} value={edit.data.name} onChange={(e) => edit.setData('name', e.target.value)} />
                        </label>
                        <label className="font-medium">
                            Developer
                            <input
                                className={field}
                                value={edit.data.developer_name ?? ''}
                                onChange={(e) => edit.setData('developer_name', e.target.value)}
                            />
                        </label>
                        <label className="font-medium">
                            Status
                            <select className={field} value={edit.data.status} onChange={(e) => edit.setData('status', e.target.value)}>
                                <option value="draft">Draft (agents can’t see it)</option>
                                <option value="selling">Selling</option>
                                <option value="closed">Closed</option>
                            </select>
                        </label>
                        <label className="font-medium">
                            Who can sell it
                            <select className={field} value={edit.data.sell_scope} onChange={(e) => edit.setData('sell_scope', e.target.value)}>
                                <option value="network">Every agent in the network</option>
                                <option value="selected">Only the agents chosen below</option>
                            </select>
                        </label>
                        <label className="font-medium">
                            Commission
                            <select
                                className={field}
                                value={edit.data.commission_type}
                                onChange={(e) => edit.setData('commission_type', e.target.value)}
                            >
                                <option value="percent">Percent of the price</option>
                                <option value="flat">Dollars per lot</option>
                            </select>
                        </label>
                        <label className="font-medium">
                            {edit.data.commission_type === 'flat' ? 'Dollars per lot' : 'Percent'}
                            <input
                                className={field}
                                inputMode="decimal"
                                value={edit.data.commission_value}
                                onChange={(e) => edit.setData('commission_value', Number(e.target.value))}
                            />
                            <InputError message={edit.errors.commission_value} />
                        </label>
                        <label className="font-medium">
                            Paid on exchange (%), the rest at settlement
                            <input
                                className={field}
                                inputMode="numeric"
                                value={edit.data.paid_on_exchange_percent}
                                onChange={(e) => edit.setData('paid_on_exchange_percent', Number(e.target.value))}
                            />
                        </label>
                        <label className="font-medium">
                            Hold time (hours)
                            <input
                                className={field}
                                inputMode="numeric"
                                value={edit.data.hold_hours}
                                onChange={(e) => edit.setData('hold_hours', Number(e.target.value))}
                            />
                        </label>
                        <label className="font-medium">
                            Lots one agent can hold at once
                            <input
                                className={field}
                                inputMode="numeric"
                                value={edit.data.max_holds_per_agent}
                                onChange={(e) => edit.setData('max_holds_per_agent', Number(e.target.value))}
                            />
                        </label>
                        <label className="font-medium">
                            Expected completion
                            <input
                                type="date"
                                className={field}
                                value={edit.data.completion_date ?? ''}
                                onChange={(e) => edit.setData('completion_date', e.target.value)}
                            />
                        </label>
                        <label className="font-medium sm:col-span-2">
                            Description
                            <textarea
                                rows={4}
                                className={field}
                                value={edit.data.description ?? ''}
                                onChange={(e) => edit.setData('description', e.target.value)}
                            />
                        </label>
                        <button type="button" className={primary} disabled={edit.processing} onClick={() => edit.put(base, { preserveScroll: true })}>
                            Save
                        </button>
                    </div>
                </SectionCard>

                {project.sell_scope === 'selected' && (
                    <SectionCard title="Agents who can sell it">
                        <div className="flex flex-wrap gap-x-4 text-sm">
                            {agents.map((a) => (
                                <label key={a.id} className="flex min-h-11 items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={chosen.includes(a.id)}
                                        onChange={(e) => setChosen(e.target.checked ? [...chosen, a.id] : chosen.filter((x) => x !== a.id))}
                                    />
                                    {a.name}
                                </label>
                            ))}
                        </div>
                        <button
                            type="button"
                            className={`${primary} mt-2`}
                            onClick={() => router.put(`${base}/agents`, { agents: chosen }, { preserveScroll: true })}
                        >
                            Save agents
                        </button>
                    </SectionCard>
                )}

                <SectionCard title="Documents for agents">
                    <ul className="text-sm">
                        {documents.map((d) => (
                            <li key={d.id} className="flex justify-between gap-2 py-1">
                                <a href={d.url} className="underline">
                                    {d.title}
                                </a>
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() => router.delete(`${base}/documents/${d.id}`, { preserveScroll: true })}
                                >
                                    Remove
                                </button>
                            </li>
                        ))}
                    </ul>
                    <form
                        className="mt-2 grid gap-2 text-sm sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        onSubmit={(e) => {
                            e.preventDefault();
                            doc.post(`${base}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => doc.reset() });
                        }}
                    >
                        <label>
                            Title
                            <input className={field} value={doc.data.title} onChange={(e) => doc.setData('title', e.target.value)} />
                            <InputError message={doc.errors.title} />
                        </label>
                        <label>
                            File (PDF or image)
                            <input type="file" className="mt-1 block" onChange={(e) => doc.setData('file', e.target.files?.[0] ?? null)} />
                            <InputError message={doc.errors.file} />
                        </label>
                        <button type="submit" className={button} disabled={doc.processing}>
                            Add
                        </button>
                    </form>
                </SectionCard>

                <SectionCard title="Developer’s login">
                    <ul className="text-sm">
                        {developers.map((d) => (
                            <li key={d.email}>
                                {d.email}: {d.accepted ? 'signed in' : 'invited'}
                            </li>
                        ))}
                    </ul>
                    <form
                        className="mt-2 flex flex-wrap items-end gap-2 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            dev.post(`${base}/developer`, { preserveScroll: true, onSuccess: () => dev.reset() });
                        }}
                    >
                        <label className="grow">
                            Developer’s email
                            <input type="email" className={field} value={dev.data.email} onChange={(e) => dev.setData('email', e.target.value)} />
                            <InputError message={dev.errors.email} />
                        </label>
                        <button type="submit" className={button} disabled={dev.processing}>
                            Invite
                        </button>
                    </form>
                    <p className="text-brand-muted mt-2 text-sm">
                        They see this project’s lots, holds, reservations and documents, accept reservations and record exchanges. Nothing else.
                    </p>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
