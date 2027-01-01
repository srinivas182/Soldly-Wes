import { NotesCapture } from '@/components/soldly/copilot';
import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { RecordTasks } from '@/components/soldly/my-day';
import { PageHeader } from '@/components/soldly/page-header';
import { AgentPropertyCard, type AgentCardInfo } from '@/components/soldly/property-card/agent-start';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface DealData {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string;
    suburb: string | null;
    property_type: string | null;
    source: string;
    stage: string;
    stage_label: string;
    expected_price: number | null;
    commission_percent: string | null;
    next_action: string | null;
    next_action_at: string | null;
    lost_reason: string | null;
    message: string | null;
    agent: string | null;
    agent_id: number | null;
    contacted: boolean;
    listing_id: string | null;
    created: string;
}

interface DealProps {
    copilotVoice?: boolean;
    area: 'agency' | 'agent';
    deal: DealData;
    stages: Record<string, string>;
    activities: { id: number; kind: string; body: string; by: string | null; at: string }[];
    appraisals: { id: number; when: string; location: string; agent: string; outcome: string | null; done: boolean }[];
    checklist: string[];
    proposals?: { id: number; status: string; created: string; opened: string | null; views: number }[];
    authorities?: { id: number; status: string; type: string; ends_on: string }[];
    team: { id: number; name: string }[];
    assignments: { agent: string; reason: string; at: string; moved: string | null }[];
    tasks?: { id: number; title: string; due_at: string | null; who: string | null }[];
    repeats?: Record<string, string>;
    propertyCard?: AgentCardInfo | null;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function Details({ area, deal, team }: { area: string; deal: DealData; team: DealProps['team'] }) {
    const form = useForm({
        name: deal.name,
        email: deal.email ?? '',
        phone: deal.phone ?? '',
        expected_price: deal.expected_price ? String(deal.expected_price) : '',
        commission_percent: deal.commission_percent ?? '',
        next_action: deal.next_action ?? '',
        next_action_at: deal.next_action_at ?? '',
        agent_id: deal.agent_id ? String(deal.agent_id) : '',
    });

    return (
        <form
            className="grid gap-3 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    ...d,
                    email: d.email || null,
                    phone: d.phone || null,
                    expected_price: d.expected_price || null,
                    commission_percent: d.commission_percent || null,
                    next_action: d.next_action || null,
                    next_action_at: d.next_action_at || null,
                    agent_id: d.agent_id || null,
                }));
                form.put(`/${area}/pipeline/${deal.id}`, { preserveScroll: true });
            }}
        >
            <label className="text-sm font-medium">
                Owner's name
                <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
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
                Expected price ($)
                <input
                    className={input}
                    inputMode="numeric"
                    value={form.data.expected_price}
                    onChange={(e) => form.setData('expected_price', e.target.value)}
                />
            </label>
            <label className="text-sm font-medium">
                Commission (%)
                <input
                    className={input}
                    inputMode="decimal"
                    value={form.data.commission_percent}
                    onChange={(e) => form.setData('commission_percent', e.target.value)}
                />
                <InputError message={form.errors.commission_percent} />
            </label>
            {team.length > 0 && (
                <label className="text-sm font-medium">
                    Agent
                    <select className={input} value={form.data.agent_id} onChange={(e) => form.setData('agent_id', e.target.value)}>
                        {team.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <label className="text-sm font-medium">
                Next step
                <input
                    className={input}
                    value={form.data.next_action}
                    maxLength={200}
                    onChange={(e) => form.setData('next_action', e.target.value)}
                    placeholder="For example: call about the appraisal"
                />
            </label>
            <label className="text-sm font-medium">
                When
                <input
                    type="datetime-local"
                    className={input}
                    value={form.data.next_action_at}
                    onChange={(e) => form.setData('next_action_at', e.target.value)}
                />
            </label>
            <div className="sm:col-span-2">
                <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                    Save
                </button>
            </div>
        </form>
    );
}

function Appraisals({
    area,
    deal,
    appraisals,
    checklist,
}: {
    area: string;
    deal: DealData;
    appraisals: DealProps['appraisals'];
    checklist: string[];
}) {
    const book = useForm({ starts_at: '', location: deal.address, minutes: '45' });
    const [done, setDone] = useState<number[]>([]);
    const [outcome, setOutcome] = useState('');
    const [price, setPrice] = useState('');

    return (
        <div className="grid gap-4">
            {appraisals.length > 0 && (
                <ul className="grid gap-3 text-sm">
                    {appraisals.map((a) => (
                        <li key={a.id} className="border-brand-line rounded-xl border p-3">
                            <p className="font-medium">
                                {a.when} · {a.agent}
                            </p>
                            <p className="text-brand-muted">{a.location}</p>
                            {a.done ? (
                                <p>Outcome: {a.outcome}</p>
                            ) : (
                                <form
                                    className="mt-2 grid gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post(
                                            `/${area}/pipeline/${deal.id}/appraisals/${a.id}`,
                                            { outcome, done, price: price || null },
                                            { preserveScroll: true },
                                        );
                                    }}
                                >
                                    <fieldset>
                                        <legend className="font-medium">Checklist</legend>
                                        {checklist.map((c, i) => (
                                            <label key={c} className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    checked={done.includes(i)}
                                                    onChange={(e) => setDone(e.target.checked ? [...done, i] : done.filter((x) => x !== i))}
                                                />
                                                {c}
                                            </label>
                                        ))}
                                    </fieldset>
                                    <label className="font-medium">
                                        How it went
                                        <textarea className={input} rows={3} value={outcome} onChange={(e) => setOutcome(e.target.value)} required />
                                    </label>
                                    <label className="font-medium">
                                        Your price estimate ($)
                                        <input className={input} inputMode="numeric" value={price} onChange={(e) => setPrice(e.target.value)} />
                                    </label>
                                    <div>
                                        <button type="submit" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                                            Appraisal done
                                        </button>
                                    </div>
                                </form>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="grid gap-3 sm:grid-cols-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    book.post(`/${area}/pipeline/${deal.id}/appraisals`, { preserveScroll: true, onSuccess: () => book.reset('starts_at') });
                }}
            >
                <label className="text-sm font-medium">
                    Book an appraisal
                    <input
                        type="datetime-local"
                        className={input}
                        value={book.data.starts_at}
                        onChange={(e) => book.setData('starts_at', e.target.value)}
                        required
                    />
                    <InputError message={book.errors.starts_at} />
                </label>
                <label className="text-sm font-medium">
                    Where
                    <input className={input} value={book.data.location} onChange={(e) => book.setData('location', e.target.value)} required />
                </label>
                <div className="flex items-end">
                    <button type="submit" disabled={book.processing} className="border-brand-line rounded-xl border px-4 py-2">
                        Book it
                    </button>
                </div>
            </form>
        </div>
    );
}

/** A seller prospect: details, stage, next step, appraisals and everything that happened. */
export default function Deal({
    area,
    deal,
    stages,
    activities,
    appraisals,
    checklist,
    proposals = [],
    authorities = [],
    team,
    assignments,
    tasks = [],
    repeats = {},
    copilotVoice = false,
    propertyCard = null,
}: DealProps) {
    const note = useForm({ kind: 'call', body: '' });
    const lost = useForm({ stage: 'lost', lost_reason: '' });

    return (
        <BackOfficeShell area={area} title={deal.address}>
            <PageHeader title={deal.name} description={`${deal.address} · ${deal.source} · ${deal.stage_label}`} />
            <FlashStatus />
            <div className="mb-5">
                <NotesCapture area={area} dealId={deal.id} voice={copilotVoice} stages={stages} />
            </div>
            <p className="mb-4">
                <Link href={`/${area}/pipeline`} className="underline">
                    Back to the pipeline
                </Link>
            </p>
            {!deal.contacted && (
                <p className="bg-brand-mint mb-4 rounded-xl p-3 text-sm">
                    New lead. Get in touch, then{' '}
                    <button
                        type="button"
                        className="font-semibold underline"
                        onClick={() => router.post(`/${area}/pipeline/${deal.id}/contacted`, {}, { preserveScroll: true })}
                    >
                        tell us you've been in touch
                    </button>
                    , or it moves to the next agent.
                </p>
            )}
            <SectionCard title="Stage">
                <div className="flex flex-wrap items-end gap-3 text-sm">
                    <label>
                        <span className="sr-only">Stage</span>
                        <select
                            className="border-brand-line rounded-xl border px-3 py-2"
                            value={deal.stage}
                            onChange={(e) => router.post(`/${area}/pipeline/${deal.id}/stage`, { stage: e.target.value }, { preserveScroll: true })}
                        >
                            {Object.entries(stages)
                                .filter(([k]) => k !== 'lost' || deal.stage === 'lost')
                                .map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                        </select>
                    </label>
                    {deal.listing_id && area === 'agency' && (
                        <Link href={`/agency/listings/${deal.listing_id}/edit`} className="underline">
                            Open the listing
                        </Link>
                    )}
                </div>
                {deal.stage === 'lost' ? (
                    <p className="mt-2 text-sm">Lost: {deal.lost_reason}</p>
                ) : (
                    <form
                        className="mt-3 flex flex-wrap items-end gap-2 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            lost.post(`/${area}/pipeline/${deal.id}/stage`, { preserveScroll: true });
                        }}
                    >
                        <label className="grow font-medium">
                            Lost it? Why
                            <input
                                className={input}
                                value={lost.data.lost_reason}
                                maxLength={200}
                                onChange={(e) => lost.setData('lost_reason', e.target.value)}
                            />
                            <InputError message={lost.errors.lost_reason} />
                        </label>
                        <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                            Mark as lost
                        </button>
                    </form>
                )}
            </SectionCard>
            <SectionCard title="Details and next step">
                <Details area={area} deal={deal} team={team} />
                {deal.message && <p className="mt-3 text-sm">They said: {deal.message}</p>}
            </SectionCard>
            <SectionCard title="Appraisals">
                <Appraisals area={area} deal={deal} appraisals={appraisals} checklist={checklist} />
            </SectionCard>
            {propertyCard && (
                <SectionCard title="Property Card">
                    <AgentPropertyCard area={area} dealId={deal.id} info={propertyCard} />
                </SectionCard>
            )}
            <SectionCard title="Proposals">
                {proposals.length > 0 && (
                    <ul className="mb-3 grid gap-1 text-sm">
                        {proposals.map((p) => (
                            <li key={p.id}>
                                <Link href={`/${area}/proposals/${p.id}`} className="underline">
                                    Proposal of {p.created}
                                </Link>{' '}
                                · {p.status}
                                {p.opened ? ` · opened ${p.opened} (${p.views} times)` : ''}
                            </li>
                        ))}
                    </ul>
                )}
                <button
                    type="button"
                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                    onClick={() => router.post(`/${area}/pipeline/${deal.id}/proposals`)}
                >
                    Create a proposal
                </button>
            </SectionCard>
            <SectionCard title="Listing authority">
                {authorities.length > 0 && (
                    <ul className="mb-3 grid gap-1 text-sm">
                        {authorities.map((a) => (
                            <li key={a.id}>
                                <Link href={`/${area}/authorities/${a.id}`} className="underline">
                                    {a.type} authority to {a.ends_on}
                                </Link>{' '}
                                · {a.status}
                            </li>
                        ))}
                    </ul>
                )}
                <button
                    type="button"
                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                    onClick={() => router.post(`/${area}/pipeline/${deal.id}/authority`)}
                >
                    Prepare the listing authority
                </button>
            </SectionCard>
            <RecordTasks area={area as 'agent' | 'agency'} about={{ type: 'deal', id: deal.id, label: deal.name }} tasks={tasks} repeats={repeats} />
            <SectionCard title="What happened">
                <form
                    className="mb-4 grid gap-2 sm:grid-cols-[10rem_1fr_auto] sm:items-end"
                    onSubmit={(e) => {
                        e.preventDefault();
                        note.post(`/${area}/pipeline/${deal.id}/activities`, { preserveScroll: true, onSuccess: () => note.reset('body') });
                    }}
                >
                    <label className="text-sm font-medium">
                        Kind
                        <select className={input} value={note.data.kind} onChange={(e) => note.setData('kind', e.target.value)}>
                            <option value="call">Call</option>
                            <option value="email">Email</option>
                            <option value="sms">Text message</option>
                            <option value="meeting">Meeting</option>
                            <option value="note">Note</option>
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        What happened
                        <input className={input} value={note.data.body} onChange={(e) => note.setData('body', e.target.value)} required />
                    </label>
                    <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                        Add
                    </button>
                </form>
                <ul className="grid gap-2 text-sm">
                    {activities.map((a) => (
                        <li key={a.id}>
                            <span className="font-medium">{a.kind}</span> · {a.at}
                            {a.by ? ` · ${a.by}` : ''}: {a.body}
                        </li>
                    ))}
                </ul>
            </SectionCard>
            <SectionCard title="Who has had this lead">
                <ul className="grid gap-2 text-sm">
                    {assignments.map((a, i) => (
                        <li key={i}>
                            <span className="font-medium">{a.agent}</span>, {a.at}: {a.reason}
                            {a.moved && <span className="text-brand-muted"> · {a.moved}</span>}
                        </li>
                    ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
