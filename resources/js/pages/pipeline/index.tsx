import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { ScrollBoard } from '@/components/soldly/scroll-board';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface DealRow {
    id: number;
    name: string;
    address: string;
    stage: string;
    agent: string | null;
    source: string;
    expected_price: number | null;
    commission: number | null;
    next_action: string | null;
    next_action_at: string | null;
    overdue: boolean;
}

interface PipelineProps {
    area: 'agency' | 'agent';
    deals: DealRow[];
    stages: Record<string, string>;
    forecast: { stages: { stage: string; label: string; deals: number; commission: number; weighted: number }[]; weighted: number; open: number };
    filters: { agent?: number; office?: number; source?: string; view?: string; closed?: boolean };
    agents: { id: number; name: string }[];
    offices: { id: number; name: string }[];
    sources: Record<string, string>;
    property_types: Record<string, string>;
    prefill?: Prefill | null;
}

/** A new prospect filled in from a contact or conversation (Sprint 50.1). */
interface Prefill {
    contact_id: number;
    name: string;
    email: string;
    phone: string;
    address: string;
    message: string;
}

const money = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-AU')}`;
const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function AddProspect({ area, types, prefill }: { area: string; types: Record<string, string>; prefill?: Prefill | null }) {
    const [open, setOpen] = useState(Boolean(prefill));
    const form = useForm({
        name: prefill?.name ?? '',
        email: prefill?.email ?? '',
        phone: prefill?.phone ?? '',
        address: prefill?.address ?? '',
        property_type: '',
        expected_price: '',
        message: prefill?.message ?? '',
        contact_id: prefill?.contact_id ?? null,
    });

    return open ? (
        <form
            className="grid gap-3 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, property_type: d.property_type || null, expected_price: d.expected_price || null }));
                form.post(`/${area}/pipeline`);
            }}
        >
            {prefill && (
                <p role="status" className="bg-brand-mint rounded-xl p-3 text-sm sm:col-span-2">
                    Filled in from {prefill.name || 'their contact'}. Add the property address, then add them to the pipeline.
                </p>
            )}
            <label className="text-sm font-medium">
                Owner's name
                <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                <InputError message={form.errors.name} />
            </label>
            <label className="text-sm font-medium">
                Address
                <input className={input} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} required />
                <InputError message={form.errors.address} />
            </label>
            <label className="text-sm font-medium">
                Mobile
                <input type="tel" className={input} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
            </label>
            <label className="text-sm font-medium">
                Email
                <input type="email" className={input} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                <InputError message={form.errors.email} />
            </label>
            <label className="text-sm font-medium">
                Property type
                <select className={input} value={form.data.property_type} onChange={(e) => form.setData('property_type', e.target.value)}>
                    <option value="">Not known</option>
                    {Object.entries(types).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="text-sm font-medium">
                Expected price ($)
                <input
                    className={input}
                    inputMode="numeric"
                    value={form.data.expected_price}
                    onChange={(e) => form.setData('expected_price', e.target.value)}
                />
            </label>
            <div className="flex gap-2 sm:col-span-2">
                <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                    Add to the pipeline
                </button>
                <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={() => setOpen(false)}>
                    Cancel
                </button>
            </div>
        </form>
    ) : (
        <button type="button" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white" onClick={() => setOpen(true)}>
            Add a prospect
        </button>
    );
}

/** Moves a prospect to another stage: from the card's dropdown, or by dropping it on a column. */
function moveDeal(area: string, id: number, stage: string) {
    router.post(`/${area}/pipeline/${id}/stage`, { stage }, { preserveScroll: true });
}

function Card({
    d,
    area,
    stages,
    onDragStart,
}: {
    d: DealRow;
    area: string;
    stages: Record<string, string>;
    onDragStart: (id: number | null) => void;
}) {
    return (
        <li
            className="border-brand-line cursor-grab rounded-xl border bg-white p-3 text-sm active:cursor-grabbing"
            draggable
            data-deal={d.id}
            onDragStart={(e) => {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(d.id));
                onDragStart(d.id);
            }}
            onDragEnd={() => onDragStart(null)}
        >
            <Link href={`/${area}/pipeline/${d.id}`} className="font-semibold underline">
                {d.name}
            </Link>
            <p className="text-brand-muted">{d.address}</p>
            {d.agent && area === 'agency' && <p>{d.agent}</p>}
            {d.commission !== null && <p>Commission {money(d.commission)}</p>}
            <p className={d.overdue ? 'font-medium text-red-700' : ''}>
                {d.next_action ? `${d.next_action}${d.next_action_at ? `, ${d.next_action_at}` : ''}` : 'No next step yet'}
            </p>
            <label className="mt-2 block">
                <span className="sr-only">Move {d.name} to</span>
                <select
                    className="border-brand-line w-full rounded-lg border px-2 py-1"
                    value={d.stage}
                    onChange={(e) => moveDeal(area, d.id, e.target.value)}
                >
                    {Object.entries(stages)
                        .filter(([k]) => k !== 'lost')
                        .map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                </select>
            </label>
        </li>
    );
}

/** The seller pipeline: a board by stage, a list, filters and the commission forecast. */
export default function PipelineIndex({
    area,
    deals,
    stages,
    forecast,
    filters,
    agents,
    offices,
    sources,
    property_types,
    prefill = null,
}: PipelineProps) {
    const view = filters.view ?? 'board';
    const filter = (key: string, value: string | boolean | null) =>
        router.get(`/${area}/pipeline`, { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true });
    const open = Object.keys(stages).filter((s) => !['lost', 'settled'].includes(s));
    const [dragging, setDragging] = useState<number | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const drop = (stage: string, id: number | null) => {
        setOver(null);
        setDragging(null);
        const deal = deals.find((d) => d.id === id);
        if (deal && deal.stage !== stage) {
            moveDeal(area, deal.id, stage);
        }
    };

    return (
        <BackOfficeShell area={area} title={area === 'agent' ? 'My pipeline' : 'Listings and pipeline'} wide={view === 'board'}>
            {area === 'agency' && <PipelineTabs current="Pipeline" />}
            <PageHeader title={area === 'agent' ? 'My pipeline' : 'Pipeline'} description="Every seller prospect from first contact to settlement." />
            <FlashStatus />
            <SectionCard title="Forecast">
                <p className="text-sm">
                    {forecast.open} open prospects. Expected commission, weighted by how likely each stage is to sell:{' '}
                    <strong>{money(forecast.weighted)}</strong>
                </p>
                <ul className="mt-2 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4 lg:grid-cols-8">
                    {forecast.stages.map((s) => (
                        <li key={s.stage} className="bg-brand-mint rounded-lg p-2">
                            <span className="block font-semibold">{s.label}</span>
                            {s.deals} · {money(s.weighted)}
                        </li>
                    ))}
                </ul>
            </SectionCard>
            <div className="mb-4 flex flex-wrap items-end gap-3 text-sm">
                <AddProspect area={area} types={property_types} prefill={prefill} />
                {area === 'agency' && (
                    <>
                        <Link href="/agency/proposal-template" className="underline">
                            Proposal template
                        </Link>
                        <Link href="/agency/authorities" className="underline">
                            Authority register
                        </Link>
                    </>
                )}
                {area === 'agency' && (
                    <label>
                        Agent
                        <select
                            className="border-brand-line ml-2 rounded-lg border px-2 py-1"
                            value={filters.agent ?? ''}
                            onChange={(e) => filter('agent', e.target.value)}
                        >
                            <option value="">Everyone</option>
                            {agents.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {offices.length > 1 && (
                    <label>
                        Office
                        <select
                            className="border-brand-line ml-2 rounded-lg border px-2 py-1"
                            value={filters.office ?? ''}
                            onChange={(e) => filter('office', e.target.value)}
                        >
                            <option value="">All</option>
                            {offices.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label>
                    Source
                    <select
                        className="border-brand-line ml-2 rounded-lg border px-2 py-1"
                        value={filters.source ?? ''}
                        onChange={(e) => filter('source', e.target.value)}
                    >
                        <option value="">All</option>
                        {Object.entries(sources).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <button type="button" className="underline" onClick={() => filter('view', view === 'board' ? 'list' : 'board')}>
                    {view === 'board' ? 'Show as a list' : 'Show as a board'}
                </button>
            </div>
            {view === 'board' ? (
                <>
                    <p className="text-brand-muted mb-2 text-sm">Drag a card to another column, or choose the stage on the card.</p>
                    <ScrollBoard label="Pipeline board">
                        {open.map((s) => (
                            <section
                                key={s}
                                aria-label={stages[s]}
                                data-stage={s}
                                className={`min-w-64 flex-1 shrink-0 basis-64 rounded-2xl p-3 transition-colors ${
                                    over === s ? 'bg-brand-mint ring-brand-green ring-2' : 'bg-brand-mint/40'
                                }`}
                                onDragOver={(e) => {
                                    if (dragging === null) return;
                                    e.preventDefault();
                                    e.dataTransfer.dropEffect = 'move';
                                    if (over !== s) setOver(s);
                                }}
                                onDragLeave={(e) => {
                                    if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(null);
                                }}
                                onDrop={(e) => {
                                    e.preventDefault();
                                    drop(s, Number(e.dataTransfer.getData('text/plain')) || dragging);
                                }}
                            >
                                <h2 className="mb-2 text-sm font-semibold">
                                    {stages[s]} ({deals.filter((d) => d.stage === s).length})
                                </h2>
                                <ul className="grid min-h-16 gap-2">
                                    {deals
                                        .filter((d) => d.stage === s)
                                        .map((d) => (
                                            <Card key={d.id} d={d} area={area} stages={stages} onDragStart={setDragging} />
                                        ))}
                                </ul>
                            </section>
                        ))}
                    </ScrollBoard>
                </>
            ) : (
                <SectionCard title={`${deals.length} prospects`}>
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="py-1">Owner</th>
                                <th>Stage</th>
                                {area === 'agency' && <th>Agent</th>}
                                <th>Next step</th>
                                <th>Commission</th>
                            </tr>
                        </thead>
                        <tbody>
                            {deals.map((d) => (
                                <tr key={d.id} className="border-brand-line border-t">
                                    <td className="py-2">
                                        <Link href={`/${area}/pipeline/${d.id}`} className="underline">
                                            {d.name}
                                        </Link>
                                        <span className="text-brand-muted block text-xs">{d.address}</span>
                                    </td>
                                    <td>{stages[d.stage]}</td>
                                    {area === 'agency' && <td>{d.agent ?? 'Not assigned'}</td>}
                                    <td className={d.overdue ? 'text-red-700' : ''}>
                                        {d.next_action ? `${d.next_action}${d.next_action_at ? `, ${d.next_action_at}` : ''}` : 'None'}
                                    </td>
                                    <td>{d.commission !== null ? money(d.commission) : 'Not set'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <button type="button" className="mt-3 text-sm underline" onClick={() => filter('closed', !filters.closed)}>
                        {filters.closed ? 'Hide older closed prospects' : 'Show all closed prospects'}
                    </button>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
