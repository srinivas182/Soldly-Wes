import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { DealPanel, type Panel } from '@/components/soldly/deal-panel';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { PhoneBoard } from '@/components/soldly/phone-board';
import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { PipelineViews, type SavedView } from '@/components/soldly/pipeline-views';
import { ScrollBoard } from '@/components/soldly/scroll-board';
import { SectionCard } from '@/components/soldly/section-card';
import { buttonPrimary, button as outline, PageNote, StatStrip } from '@/components/soldly/workspace';
import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';
import BackOfficeShell from '@/layouts/back-office-shell';

interface DealRow {
    id: number;
    phone?: string | null;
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
    filters: { agent?: number; office?: number; source?: string; view?: string; closed?: boolean; preset?: string };
    agents: { id: number; name: string }[];
    offices: { id: number; name: string }[];
    sources: Record<string, string>;
    property_types: Record<string, string>;
    prefill?: Prefill | null;
    panel?: Panel | null;
    nextSteps?: Record<string, { text: string; days: number }> | null;
    presets?: Record<string, string>;
    views?: SavedView[];
    canShareViews?: boolean;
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

function AddProspect({
    area,
    types,
    prefill,
    open,
    setOpen,
}: {
    area: string;
    types: Record<string, string>;
    prefill?: Prefill | null;
    open: boolean;
    setOpen: (open: boolean) => void;
}) {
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
    ) : null;
}

/** Moves a prospect to another stage: from the card's dropdown, or by dropping it on a column. */
function moveDeal(area: string, id: number, stage: string) {
    router.post(`/${area}/pipeline/${id}/stage`, { stage }, { preserveScroll: true });
}

/** The agency's own next step and timing for each stage (Sprint 50.6). */
function NextStepDefaults({ steps, stages }: { steps: Record<string, { text: string; days: number }>; stages: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ steps });

    return (
        <SectionCard title="Next steps for each stage">
            {open ? (
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put('/agency/pipeline/next-steps', { preserveScroll: true, onSuccess: () => setOpen(false) });
                    }}
                >
                    <p className="text-brand-muted text-sm">
                        When a prospect reaches a stage, this becomes its next step, due this many days later (0 means within two hours). Agents can
                        always write their own.
                    </p>
                    {Object.keys(steps).map((k) => (
                        <div key={k} className="grid gap-2 sm:grid-cols-[10rem_1fr_6rem] sm:items-center">
                            <span className="text-sm font-medium">{stages[k] ?? k}</span>
                            <label className="text-sm">
                                <span className="sr-only">Next step for {stages[k] ?? k}</span>
                                <input
                                    className={input}
                                    value={form.data.steps[k].text}
                                    onChange={(e) =>
                                        form.setData('steps', { ...form.data.steps, [k]: { ...form.data.steps[k], text: e.target.value } })
                                    }
                                    required
                                />
                            </label>
                            <label className="text-sm">
                                <span className="sr-only">Days after reaching {stages[k] ?? k}</span>
                                <input
                                    type="number"
                                    min={0}
                                    max={60}
                                    className={input}
                                    value={form.data.steps[k].days}
                                    onChange={(e) =>
                                        form.setData('steps', { ...form.data.steps, [k]: { ...form.data.steps[k], days: Number(e.target.value) } })
                                    }
                                />
                            </label>
                        </div>
                    ))}
                    <div className="flex gap-2">
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                            Save next steps
                        </button>
                        <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={() => setOpen(false)}>
                            Cancel
                        </button>
                    </div>
                </form>
            ) : (
                <p className="text-sm">
                    Each stage sets the next step for you, for example “{steps.appraised?.text ?? 'Create and send the proposal'}”.{' '}
                    <button type="button" className="underline" onClick={() => setOpen(true)}>
                        Change the next steps
                    </button>
                </p>
            )}
        </SectionCard>
    );
}

/** A plain click opens the side panel; Ctrl, Cmd or middle click still opens the full page (Sprint 50.3). */
function openInPanel(e: React.MouseEvent, open: () => void) {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    open();
}

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');
const short = (cents: number) =>
    cents >= 100_000_000 ? `$${(cents / 100_000_000).toFixed(1).replace(/\.0$/, '')}m` : `$${Math.round(cents / 100_000)}k`;

/** A compact prospect card (Sprint 50.2): name, address, value, agent and the next step; move by dragging or with Move. */
function Card({
    d,
    area,
    stages,
    open,
    onDragStart,
    onLost,
    onOpen,
}: {
    d: DealRow;
    area: string;
    stages: Record<string, string>;
    open: string[];
    onDragStart: (id: number | null) => void;
    onLost: (d: DealRow) => void;
    onOpen: (id: number) => void;
}) {
    const [menu, setMenu] = useState<{ top: number; left: number } | null>(null);
    useEffect(() => {
        if (!menu) return;
        const close = () => setMenu(null);
        window.addEventListener('scroll', close, true);
        window.addEventListener('resize', close);
        return () => {
            window.removeEventListener('scroll', close, true);
            window.removeEventListener('resize', close);
        };
    }, [menu]);
    const price = d.expected_price ? short(d.expected_price * 100) : null;

    return (
        <li
            className={`group relative min-w-0 cursor-grab rounded-xl border border-l-4 bg-white p-3 text-sm shadow-xs hover:shadow-md active:cursor-grabbing ${d.overdue ? 'border-brand-line border-l-red-600' : 'border-brand-line'}`}
            draggable
            data-deal={d.id}
            onDragStart={(e) => {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(d.id));
                onDragStart(d.id);
            }}
            onDragEnd={() => onDragStart(null)}
        >
            <div className="flex items-start justify-between gap-2">
                <Link
                    href={`/${area}/pipeline/${d.id}`}
                    className="min-w-0 font-semibold hover:underline"
                    onClick={(e) => openInPanel(e, () => onOpen(d.id))}
                >
                    {d.name}
                </Link>
                {d.agent && area === 'agency' && (
                    <span
                        title={d.agent}
                        className="bg-brand-mint text-brand-green inline-flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                    >
                        <span aria-hidden="true">{initials(d.agent)}</span>
                        <span className="sr-only">Agent: {d.agent}</span>
                    </span>
                )}
            </div>
            <p className="text-brand-muted truncate">{d.address}</p>
            {(price || d.commission !== null) && (
                <p className="mt-1 text-xs">
                    {price && <strong className="text-sm">{price}</strong>}
                    {price && <span className="text-brand-muted"> expected</span>}
                    {d.commission !== null && (
                        <span className="text-brand-muted">
                            {price ? ' · ' : ''}
                            {money(d.commission)} fee
                        </span>
                    )}
                </p>
            )}
            <div className="mt-2 flex min-w-0 items-end justify-between gap-2">
                <span
                    className={`min-w-0 rounded-lg px-2 py-0.5 text-xs font-medium ${
                        d.overdue ? 'bg-red-100 text-red-800' : d.next_action ? 'bg-brand-mint text-brand-green' : 'bg-gray-100 text-gray-700'
                    }`}
                    title={d.next_action ?? undefined}
                >
                    {d.overdue && <span className="sr-only">Overdue: </span>}
                    {d.next_action ? `Next: ${d.next_action}${d.next_action_at ? ` · ${d.next_action_at}` : ''}` : 'No next step'}
                </span>
                <div className="relative shrink-0">
                    <button
                        type="button"
                        className="border-brand-line rounded-lg border px-2 py-0.5 text-xs font-medium"
                        aria-haspopup="menu"
                        aria-expanded={menu !== null}
                        aria-label={`Move ${d.name}`}
                        onClick={(e) => {
                            // Fixed, so the scrolling board doesn't cut the menu off.
                            const r = e.currentTarget.getBoundingClientRect();
                            setMenu((m) => (m ? null : { top: r.bottom + 4, left: Math.max(8, r.right - 208) }));
                        }}
                    >
                        Move
                    </button>
                    {menu && (
                        <ul
                            role="menu"
                            aria-label={`Move ${d.name} to`}
                            className="border-brand-line fixed z-40 max-h-80 w-52 overflow-y-auto rounded-xl border bg-white p-1 shadow-lg"
                            style={{ top: menu.top, left: menu.left }}
                            onKeyDown={(e) => e.key === 'Escape' && setMenu(null)}
                        >
                            {open
                                .filter((k) => k !== d.stage)
                                .map((k) => (
                                    <li key={k} role="none">
                                        <button
                                            type="button"
                                            role="menuitem"
                                            className="hover:bg-brand-mint w-full rounded-lg px-3 py-1.5 text-left"
                                            onClick={() => {
                                                setMenu(null);
                                                moveDeal(area, d.id, k);
                                            }}
                                        >
                                            {stages[k]}
                                        </button>
                                    </li>
                                ))}
                            {stages.settled && (
                                <li role="none">
                                    <button
                                        type="button"
                                        role="menuitem"
                                        className="hover:bg-brand-mint w-full rounded-lg px-3 py-1.5 text-left"
                                        onClick={() => (setMenu(null), moveDeal(area, d.id, 'settled'))}
                                    >
                                        {stages.settled}
                                    </button>
                                </li>
                            )}
                            <li role="none">
                                <button
                                    type="button"
                                    role="menuitem"
                                    className="w-full rounded-lg px-3 py-1.5 text-left text-red-700 hover:bg-red-50"
                                    onClick={() => (setMenu(null), onLost(d))}
                                >
                                    Mark as lost…
                                </button>
                            </li>
                        </ul>
                    )}
                </div>
            </div>
        </li>
    );
}

/** Asks why a prospect was lost, then moves it to Lost (Sprint 50.2). */
function LostDialog({ d, area, onClose }: { d: DealRow; area: string; onClose: () => void }) {
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    useLockBodyScroll();

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="lost-title"
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/30 p-4"
        >
            <form
                className="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (reason.trim() === '') {
                        setError('Say why it was lost. It helps the agency see patterns.');
                        return;
                    }
                    router.post(
                        `/${area}/pipeline/${d.id}/stage`,
                        { stage: 'lost', lost_reason: reason.trim() },
                        { preserveScroll: true, onSuccess: onClose },
                    );
                }}
            >
                <h2 id="lost-title" className="text-lg font-semibold">
                    Mark {d.name} as lost
                </h2>
                <label className="mt-3 block text-sm font-medium">
                    Why was it lost?
                    <input
                        autoFocus
                        className={input}
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        placeholder="e.g. Went with another agent"
                    />
                </label>
                {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
                <div className="mt-4 flex gap-2">
                    <button type="submit" className="rounded-xl bg-red-700 px-4 py-2 font-semibold text-white">
                        Mark as lost
                    </button>
                    <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={onClose}>
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    );
}

/** One line to add a prospect straight into a column (Sprint 50.2). */
function QuickAdd({ area, stage, label }: { area: string; stage: string; label: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', address: '', phone: '', stage });

    return open ? (
        <form
            className="mt-2 grid gap-2 rounded-xl bg-white p-2 text-sm"
            aria-label={`Add a prospect to ${label}`}
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/${area}/pipeline`, { preserveScroll: true, onSuccess: () => (form.reset(), setOpen(false)) });
            }}
        >
            <input
                aria-label="Owner's name"
                placeholder="Owner's name"
                className="border-brand-line rounded-lg border px-2 py-1"
                value={form.data.name}
                onChange={(e) => form.setData('name', e.target.value)}
                required
            />
            <input
                aria-label="Address"
                placeholder="Address"
                className="border-brand-line rounded-lg border px-2 py-1"
                value={form.data.address}
                onChange={(e) => form.setData('address', e.target.value)}
                required
            />
            <input
                aria-label="Mobile (optional)"
                placeholder="Mobile (optional)"
                type="tel"
                className="border-brand-line rounded-lg border px-2 py-1"
                value={form.data.phone}
                onChange={(e) => form.setData('phone', e.target.value)}
            />
            <div className="flex gap-2">
                <button type="submit" disabled={form.processing} className="bg-brand-green rounded-lg px-3 py-1 font-semibold text-white">
                    Add
                </button>
                <button type="button" className="rounded-lg px-3 py-1 underline" onClick={() => setOpen(false)}>
                    Cancel
                </button>
            </div>
        </form>
    ) : (
        <button
            type="button"
            aria-label={`Add a prospect to ${label}`}
            className="text-brand-green mt-2 w-full rounded-lg px-2 py-1 text-left text-sm font-medium hover:bg-white/70"
            onClick={() => setOpen(true)}
        >
            + Add
        </button>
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
    panel = null,
    nextSteps = null,
    presets = {},
    views = [],
    canShareViews = false,
}: PipelineProps) {
    const view = filters.view ?? 'board';
    const filter = (key: string, value: string | boolean | null) =>
        router.get(`/${area}/pipeline`, { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true });
    const open = Object.keys(stages).filter((s) => !['lost', 'settled'].includes(s));
    const [dragging, setDragging] = useState<number | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [losing, setLosing] = useState<DealRow | null>(null);
    const [showSold, setShowSold] = useState(false);
    const [adding, setAdding] = useState(Boolean(prefill));
    const show = (deal: number | null) =>
        router.get(`/${area}/pipeline`, { ...filters, deal: deal ?? undefined }, { preserveState: true, preserveScroll: true, only: ['panel'] });
    const inStage = (stage: string) => deals.filter((d) => d.stage === stage);
    const fees = (stage: string) => inStage(stage).reduce((sum, d) => sum + (d.commission ?? 0), 0);
    const drop = (stage: string, id: number | null) => {
        setOver(null);
        setDragging(null);
        const deal = deals.find((d) => d.id === id);
        if (deal && deal.stage !== stage) {
            moveDeal(area, deal.id, stage);
        }
    };

    return (
        <BackOfficeShell area={area} title={area === 'agent' ? 'My pipeline' : 'Pipeline and listings'} wide={view === 'board'}>
            {area === 'agency' && <PipelineTabs current="Pipeline" />}
            <PageHeader
                title={area === 'agent' ? 'My pipeline' : 'Seller pipeline'}
                description="From first contact to sold. Drag a card, or use Move on it."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <div role="group" aria-label="View" className="flex gap-1">
                            {(['board', 'list'] as const).map((v) => (
                                <button
                                    key={v}
                                    type="button"
                                    aria-pressed={view === v}
                                    onClick={() => view !== v && filter('view', v)}
                                    className={view === v ? outline : `${outline} opacity-60`}
                                >
                                    {v === 'board' ? 'Board' : 'List'}
                                </button>
                            ))}
                        </div>
                        {!adding && (
                            <button type="button" className={buttonPrimary} onClick={() => setAdding(true)}>
                                + Add a prospect
                            </button>
                        )}
                    </div>
                }
            />
            <FlashStatus />
            {panel && <DealPanel key={panel.deal.id} panel={panel} area={area} stages={stages} onClose={() => show(null)} />}
            <StatStrip
                stats={[
                    { label: 'Open prospects', value: forecast.open },
                    { label: 'Expected commission (weighted)', value: money(forecast.weighted) },
                    { label: 'Appraisals booked', value: inStage('appraisal_booked').length },
                    {
                        label: 'Next step overdue',
                        value: deals.filter((d) => d.overdue).length,
                        tone: deals.some((d) => d.overdue) ? 'alert' : 'normal',
                    },
                ]}
            />
            {adding && (
                <div className="border-brand-line mb-5 rounded-2xl border bg-white p-5">
                    <AddProspect area={area} types={property_types} prefill={prefill} open={adding} setOpen={setAdding} />
                </div>
            )}
            <PipelineViews
                base={`/${area}/pipeline`}
                filters={filters}
                presets={presets}
                views={views}
                canShare={canShareViews}
                end={
                    <>
                        {area === 'agency' && (
                            <label>
                                <span className="sr-only">Agent</span>
                                <select
                                    className="border-brand-line min-h-9 max-w-48 rounded-xl border bg-white px-2.5"
                                    value={filters.agent ?? ''}
                                    onChange={(e) => filter('agent', e.target.value)}
                                >
                                    <option value="">Agent: everyone</option>
                                    {agents.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            Agent: {a.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {offices.length > 1 && (
                            <label>
                                <span className="sr-only">Office</span>
                                <select
                                    className="border-brand-line min-h-9 max-w-48 rounded-xl border bg-white px-2.5"
                                    value={filters.office ?? ''}
                                    onChange={(e) => filter('office', e.target.value)}
                                >
                                    <option value="">Office: all</option>
                                    {offices.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label>
                            <span className="sr-only">Source</span>
                            <select
                                className="border-brand-line min-h-9 max-w-48 rounded-xl border bg-white px-2.5"
                                value={filters.source ?? ''}
                                onChange={(e) => filter('source', e.target.value)}
                            >
                                <option value="">Source: all</option>
                                {Object.entries(sources).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {view === 'board' && (
                            <button type="button" className={outline} aria-pressed={showSold} onClick={() => setShowSold(!showSold)}>
                                {showSold ? 'Hide Sold' : 'Show Sold'}
                            </button>
                        )}
                    </>
                }
            />
            {view === 'board' ? (
                <>
                    <p className="text-brand-muted mb-2 text-sm md:hidden">Swipe a card left or right to move it, or use the arrows.</p>
                    {losing && <LostDialog d={losing} area={area} onClose={() => setLosing(null)} />}
                    <div className="md:hidden">
                        <PhoneBoard area={area} deals={deals} stages={stages} open={open} onOpen={show} />
                    </div>
                    <div className="hidden md:block">
                        <ScrollBoard label="Pipeline board">
                            {open
                                .filter((s) => showSold || s !== 'sold')
                                .map((s) => (
                                    <section
                                        key={s}
                                        aria-label={stages[s]}
                                        data-stage={s}
                                        className={`min-w-64 flex-1 shrink-0 basis-64 rounded-2xl p-3 transition-colors ${
                                            over === s ? 'bg-brand-mint ring-brand-green ring-2' : 'bg-[#efede8]'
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
                                        <h2 className="mb-2 flex items-baseline justify-between gap-2 text-sm font-semibold">
                                            <span>{stages[s]}</span>
                                            <span className="text-brand-muted text-xs font-medium">
                                                {inStage(s).length}
                                                {fees(s) > 0 ? ` · ${money(fees(s))}` : ''}
                                            </span>
                                        </h2>
                                        <ul className="grid min-h-16 grid-cols-[minmax(0,1fr)] gap-2">
                                            {inStage(s).map((d) => (
                                                <Card
                                                    key={d.id}
                                                    d={d}
                                                    area={area}
                                                    stages={stages}
                                                    open={open}
                                                    onDragStart={setDragging}
                                                    onLost={setLosing}
                                                    onOpen={show}
                                                />
                                            ))}
                                        </ul>
                                        <QuickAdd area={area} stage={s} label={stages[s]} />
                                    </section>
                                ))}
                        </ScrollBoard>
                    </div>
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
                                        <Link
                                            href={`/${area}/pipeline/${d.id}`}
                                            className="underline"
                                            onClick={(e) => openInPanel(e, () => show(d.id))}
                                        >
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
            {nextSteps && (
                <div className="mt-6">
                    <NextStepDefaults steps={nextSteps} stages={stages} />
                </div>
            )}
            <PageNote>
                {view === 'board' && !showSold ? 'Sold is folded away; Settled and Lost are in the list view. ' : ''}
                {area === 'agency' && (
                    <>
                        Agency documents:{' '}
                        <Link href="/agency/proposal-template" className="underline">
                            Proposal template
                        </Link>{' '}
                        ·{' '}
                        <Link href="/agency/authorities" className="underline">
                            Authority register
                        </Link>
                    </>
                )}
            </PageNote>
        </BackOfficeShell>
    );
}
