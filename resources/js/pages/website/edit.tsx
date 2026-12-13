import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    Copy,
    Eye,
    EyeOff,
    GripVertical,
    History,
    ImagePlus,
    Monitor,
    Plus,
    Redo2,
    RotateCcw,
    Smartphone,
    Trash2,
    Undo2,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { type SiteSection } from '@/components/site/sections';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { statusBadge } from '@/pages/website/index';
import { type SharedData } from '@/types';

interface FieldDef {
    type: 'text' | 'textarea' | 'url' | 'image' | 'select' | 'bool' | 'items';
    label: string;
    max?: number;
    rows?: number;
    required?: boolean;
    options?: Record<string, string>;
    max_items?: number;
    fields?: Record<string, FieldDef>;
}

interface TypeDef {
    label: string;
    description: string;
    live?: boolean;
    group?: string;
    fields: Record<string, FieldDef>;
    defaults: Record<string, unknown>;
}

interface EditProps {
    base: string;
    shell: AreaKey;
    site: { key: string; label: string; url: string };
    page: {
        id: number;
        title: string;
        slug: string;
        path: string;
        home: boolean;
        in_menu: boolean;
        sections: SiteSection[];
        seo: { title: string; description: string };
        status: 'draft' | 'changes' | 'live';
        published_at: string | null;
    };
    types: Record<string, TypeDef>;
    versions: { id: number; at: string | null; by: string | null }[];
}

const input =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 outline-none focus-visible:ring-2';

const statusText: Record<string, string> = {
    'draft-saved': 'Draft saved. The preview shows it; visitors still see the published page.',
    'page-published': 'Published. Visitors now see this page.',
    'draft-discarded': 'Draft thrown away. You are back to the published page.',
    'page-unpublished': 'Page taken off the site. It is kept here as a draft.',
    'version-restored': 'That version is now your draft. Check the preview, then publish it.',
};

const newId = () => Math.random().toString(36).slice(2, 12).padEnd(10, '0');

/** The section library's groups (Sprint 30.5), in the order shown. */
const GROUPS: [string, string][] = [
    ['top', 'Top of page'],
    ['selling', 'Selling'],
    ['trust', 'Trust'],
    ['listings', 'Listings and people'],
    ['content', 'Text and media'],
    ['contact', 'Contact'],
];
const HISTORY_LIMIT = 50;
const AUTOSAVE_MS = 3000;
const LIBRARY_MIME = 'application/x-soldly-section';

interface Snapshot {
    sections: SiteSection[];
    title: string;
}

/**
 * Undo and redo for the page being edited (Sprint 30.5): the last 50 changes to its sections and
 * name, kept in this browser tab only.
 */
function useHistory(initial: Snapshot) {
    const [state, setState] = useState<{ past: Snapshot[]; present: Snapshot; future: Snapshot[] }>({ past: [], present: initial, future: [] });
    const set = useCallback((next: Snapshot) => {
        setState((h) =>
            JSON.stringify(next) === JSON.stringify(h.present)
                ? h
                : { past: [...h.past, h.present].slice(-HISTORY_LIMIT), present: next, future: [] },
        );
    }, []);
    const undo = useCallback(() => {
        setState((h) =>
            h.past.length === 0 ? h : { past: h.past.slice(0, -1), present: h.past[h.past.length - 1], future: [h.present, ...h.future] },
        );
    }, []);
    const redo = useCallback(() => {
        setState((h) => (h.future.length === 0 ? h : { past: [...h.past, h.present], present: h.future[0], future: h.future.slice(1) }));
    }, []);
    return { present: state.present, set, undo, redo, canUndo: state.past.length > 0, canRedo: state.future.length > 0 };
}

/** A small sketch of what a section looks like, for the library. Decorative only. */
function Thumb({ type }: { type: string }) {
    const bar = (x: number, y: number, w: number, h = 3, o = 0.35) => (
        <rect x={x} y={y} width={w} height={h} rx={1.5} fill="currentColor" opacity={o} />
    );
    const box = (x: number, y: number, w: number, h: number, o = 0.15) => (
        <rect x={x} y={y} width={w} height={h} rx={3} fill="currentColor" opacity={o} />
    );
    const shapes: Record<string, React.ReactNode> = {
        hero: (
            <>
                {bar(8, 10, 34, 5, 0.6)}
                {bar(8, 19, 28)}
                {box(8, 27, 16, 6, 0.5)}
                {box(48, 8, 24, 26)}
            </>
        ),
        features: [0, 1, 2].map((i) => <g key={i}>{box(6 + i * 23, 10, 20, 24)}</g>),
        steps: [0, 1, 2].map((i) => (
            <g key={i}>
                {bar(8 + i * 22, 12, 6, 6, 0.6)}
                {bar(8 + i * 22, 22, 16)}
            </g>
        )),
        stats: [0, 1, 2].map((i) => (
            <g key={i}>
                {bar(8 + i * 22, 14, 14, 7, 0.6)}
                {bar(8 + i * 22, 25, 16)}
            </g>
        )),
        pricing: [0, 1, 2].map((i) => <g key={i}>{box(6 + i * 23, 6, 20, 30, i === 1 ? 0.3 : 0.15)}</g>),
        testimonials: [0, 1, 2].map((i) => (
            <g key={i}>
                {box(6 + i * 23, 10, 20, 24)}
                {bar(9 + i * 23, 14, 10, 2, 0.6)}
            </g>
        )),
        logo_strip: [0, 1, 2, 3].map((i) => <g key={i}>{box(6 + i * 18, 16, 14, 8, 0.4)}</g>),
        video: (
            <>
                {box(14, 6, 52, 30, 0.3)}
                <path d="M36 15 L46 21 L36 27 Z" fill="currentColor" opacity={0.6} />
            </>
        ),
        map: (
            <>
                {box(30, 6, 44, 30)}
                <circle cx={52} cy={19} r={4} fill="currentColor" opacity={0.6} />
                {bar(6, 12, 20, 4, 0.6)}
                {bar(6, 20, 18)}
            </>
        ),
        two_columns: (
            <>
                {bar(6, 10, 30, 4, 0.6)}
                {bar(6, 18, 30)}
                {bar(6, 24, 26)}
                {bar(44, 10, 30, 4, 0.6)}
                {bar(44, 18, 30)}
                {bar(44, 24, 26)}
            </>
        ),
        cta: (
            <>
                {box(4, 8, 72, 26, 0.35)}
                {bar(20, 15, 40, 4, 0.7)}
                {box(30, 23, 20, 6, 0.7)}
            </>
        ),
    };
    const fallback = (
        <>
            {bar(8, 10, 40, 5, 0.6)}
            {bar(8, 19, 64)}
            {bar(8, 25, 58)}
            {bar(8, 31, 46)}
        </>
    );
    return (
        <svg viewBox="0 0 80 42" aria-hidden="true" className="text-brand-ink h-10 w-20 shrink-0 rounded-md bg-white">
            {shapes[type] ?? fallback}
        </svg>
    );
}

/** Edits one builder page (Sprint 19.4): sections, page settings, preview, publishing and history. */
export default function WebsiteEdit({ base, shell, site, page, types, versions }: EditProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        title: page.title,
        seo: { title: page.seo?.title ?? '', description: page.seo?.description ?? '' },
        in_menu: page.in_menu,
        publish: false,
    });
    // Sections live in their own state, with undo and redo (Sprint 30.5), and go with the form on save.
    // Only what the editor changes counts towards "not saved yet", so a reload after saving is not a change.
    const snapshot = (title: string, secs: SiteSection[], seo: unknown, inMenu: boolean) =>
        JSON.stringify({ title, sections: secs, seo, in_menu: inMenu });
    const [saved, setSaved] = useState(() =>
        snapshot(page.title, page.sections, { title: page.seo?.title ?? '', description: page.seo?.description ?? '' }, page.in_menu),
    );
    const history = useHistory({ sections: page.sections, title: page.title });
    const sections = history.present.sections;
    const setSections = (next: SiteSection[]) => history.set({ sections: next, title: form.data.title });
    const dirty = useMemo(
        () => snapshot(form.data.title, sections, form.data.seo, form.data.in_menu) !== saved,
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [form.data, sections, saved],
    );
    const [selected, setSelected] = useState<string | null>(page.sections[0]?.id ?? null);
    const [adding, setAdding] = useState<number | null>(null); // where a new section goes, or null when the library is closed
    const [autoState, setAutoState] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [savedAt, setSavedAt] = useState<Date | null>(null);
    const autoSaving = useRef(false);
    const [device, setDevice] = useState<'desktop' | 'phone'>('desktop');
    const [previewKey, setPreviewKey] = useState(0);
    const [showHistory, setShowHistory] = useState(false);
    const [dragging, setDragging] = useState<number | null>(null);

    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty) e.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const current = sections.find((s) => s.id === selected) ?? null;

    // Undo and redo also bring back the page name.
    useEffect(() => {
        if (history.present.title !== form.data.title) form.setData('title', history.present.title);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [history.present]);

    const save = (publish: boolean, auto = false) => {
        autoSaving.current = auto;
        if (auto) setAutoState('saving');
        form.transform((d) => ({ ...d, sections, publish }));
        form.put(`${base}/pages/${page.id}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setSaved(snapshot(form.data.title, sections, form.data.seo, form.data.in_menu));
                setPreviewKey((k) => k + 1);
                setSavedAt(new Date());
                setAutoState('saved');
            },
            onError: () => setAutoState('error'),
        });
    };

    // Autosave (Sprint 30.5): a few seconds after the last change, the draft is saved and the preview
    // refreshed. Publishing is always a separate, deliberate click.
    useEffect(() => {
        if (!dirty || form.processing) return;
        const timer = window.setTimeout(() => save(false, true), AUTOSAVE_MS);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dirty, sections, form.data]);

    // Keyboard: Ctrl or Cmd + Z to undo, + Shift + Z (or Y) to redo, outside text boxes.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const el = e.target as HTMLElement | null;
            if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.isContentEditable)) return;
            if (!(e.metaKey || e.ctrlKey)) return;
            const key = e.key.toLowerCase();
            if (key === 'z' && !e.shiftKey) {
                e.preventDefault();
                history.undo();
            } else if ((key === 'z' && e.shiftKey) || key === 'y') {
                e.preventDefault();
                history.redo();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [history]);

    // A click in the preview opens that section, and the text clicked (Sprint 30.5).
    useEffect(() => {
        const onMessage = (e: MessageEvent) => {
            if (e.origin !== window.location.origin) return;
            const msg = e.data as { source?: string; section?: string; field?: string | null };
            if (msg?.source !== 'soldly-builder' || typeof msg.section !== 'string') return;
            setSelected(msg.section);
            window.setTimeout(() => {
                const target = (msg.field && document.getElementById(`${msg.section}-${msg.field}`)) || document.getElementById('edit-section');
                target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) target.focus();
            }, 50);
        };
        window.addEventListener('message', onMessage);
        return () => window.removeEventListener('message', onMessage);
    }, []);
    const action = (path: string, confirmText?: string) => {
        if (confirmText && !window.confirm(confirmText)) return;
        router.post(`${base}/pages/${page.id}/${path}`, {}, { preserveScroll: true, onSuccess: () => router.reload() });
    };

    const move = (from: number, to: number) => {
        if (to < 0 || to >= sections.length || from === to) return;
        const next = [...sections];
        const [item] = next.splice(from, 1);
        next.splice(to, 0, item);
        setSections(next);
    };
    const update = (id: string, data: Record<string, unknown>) => setSections(sections.map((s) => (s.id === id ? { ...s, data } : s)));
    const add = (type: string, at?: number) => {
        const section: SiteSection = { id: newId(), type, hidden: false, data: structuredClone(types[type].defaults) };
        const index = at ?? adding ?? (current ? sections.findIndex((s) => s.id === current.id) + 1 : sections.length);
        const next = [...sections];
        next.splice(Math.min(Math.max(0, index), next.length), 0, section);
        setSections(next);
        setSelected(section.id);
        setAdding(null);
    };
    const grouped = GROUPS.map(([key, label]) => [label, Object.entries(types).filter(([, t]) => (t.group ?? 'content') === key)] as const).filter(
        ([, items]) => items.length > 0,
    );
    const previewUrl = `${base}/pages/${page.id}/preview`;

    return (
        <BackOfficeShell area={shell} title={`Edit ${page.title}`}>
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <Link
                    href={`${base}?site=${site.key}`}
                    className="text-brand-muted inline-flex items-center gap-1.5 text-sm font-medium hover:underline"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" /> All pages
                </Link>
                <span className={`rounded-full px-2.5 py-1 text-xs font-medium ${statusBadge[page.status].className}`}>
                    {statusBadge[page.status].label}
                </span>
                <span role="status" aria-live="polite" className="text-brand-muted text-xs">
                    {autoState === 'saving'
                        ? 'Saving draft…'
                        : autoState === 'error'
                          ? "Couldn't save. Check the messages below."
                          : dirty
                            ? 'Changes not saved yet'
                            : savedAt
                              ? `Draft saved ${savedAt.toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit' })}`
                              : ''}
                </span>
                <div className="ml-auto flex flex-wrap gap-2">
                    <div role="group" aria-label="Undo and redo" className="bg-brand-cream flex rounded-full p-0.5">
                        <IconButton label="Undo (Ctrl+Z)" onClick={history.undo} disabled={!history.canUndo}>
                            <Undo2 className="size-4" />
                        </IconButton>
                        <IconButton label="Redo (Ctrl+Shift+Z)" onClick={history.redo} disabled={!history.canRedo}>
                            <Redo2 className="size-4" />
                        </IconButton>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowHistory((v) => !v)}
                        className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-medium"
                        aria-expanded={showHistory}
                    >
                        <History className="size-4" aria-hidden="true" /> History
                    </button>
                    {page.status === 'changes' && (
                        <button
                            type="button"
                            onClick={() => action('discard', 'Throw away your draft and go back to the published page?')}
                            className="border-brand-line min-h-10 rounded-full border bg-white px-4 text-sm font-medium"
                        >
                            Discard changes
                        </button>
                    )}
                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => save(false)}
                        className="border-brand-ink min-h-10 rounded-full border bg-white px-4 text-sm font-medium"
                    >
                        {form.processing ? 'Saving…' : 'Save draft'}
                    </button>
                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => save(true)}
                        className="bg-brand-green min-h-10 rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Publish
                    </button>
                </div>
            </div>

            {flash?.status && statusText[flash.status] && !(flash.status === 'draft-saved' && autoSaving.current) && (
                <p role="status" className="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {statusText[flash.status]}
                </p>
            )}
            {Object.keys(form.errors).length > 0 && (
                <div role="alert" className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
                    {Object.values(form.errors).map((e) => (
                        <p key={e}>{e}</p>
                    ))}
                </div>
            )}

            {showHistory && (
                <section aria-label="Published versions" className="border-brand-line mb-5 rounded-2xl border bg-white p-4">
                    <h2 className="font-semibold">Published versions</h2>
                    {versions.length === 0 ? (
                        <p className="text-brand-muted mt-2 text-sm">Nothing published yet.</p>
                    ) : (
                        <ul className="divide-brand-line mt-2 divide-y text-sm">
                            {versions.map((v, i) => (
                                <li key={v.id} className="flex items-center justify-between gap-3 py-2">
                                    <span>
                                        {v.at ? new Date(v.at).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' }) : ''}
                                        {v.by && <span className="text-brand-muted"> by {v.by}</span>}
                                        {i === 0 && page.status !== 'draft' && (
                                            <span className="ml-2 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-800">live</span>
                                        )}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => action(`versions/${v.id}/restore`)}
                                        className="text-brand-green inline-flex items-center gap-1 font-medium"
                                    >
                                        <RotateCcw className="size-4" aria-hidden="true" /> Use as draft
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            <div className="grid gap-5 xl:grid-cols-[300px_minmax(0,1fr)_minmax(0,1.25fr)]">
                {/* Sections list */}
                <section aria-label="Sections" className="border-brand-line h-fit rounded-2xl border bg-white p-4">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="font-semibold">Sections</h2>
                        <button
                            type="button"
                            onClick={() => setAdding((v) => (v === null ? sections.length : null))}
                            className="bg-brand-ink inline-flex min-h-9 items-center gap-1 rounded-full px-3 text-sm font-medium text-white"
                            aria-expanded={adding !== null}
                        >
                            <Plus className="size-4" aria-hidden="true" /> Add
                        </button>
                    </div>
                    {adding !== null && (
                        <div
                            className="border-brand-line mb-3 max-h-[28rem] overflow-y-auto rounded-xl border p-2"
                            aria-label="Section library"
                            role="region"
                        >
                            <p className="text-brand-muted px-1 pb-2 text-xs">
                                Click a section to add it {adding >= sections.length ? 'at the end' : `in place ${adding + 1}`}, or drag it into the
                                list.
                            </p>
                            {grouped.map(([label, items]) => (
                                <div key={label} className="mb-2">
                                    <h3 className="text-brand-muted px-1 pb-1 text-[11px] font-semibold tracking-wide uppercase">{label}</h3>
                                    <ul className="space-y-1">
                                        {items.map(([key, type]) => (
                                            <li key={key}>
                                                <button
                                                    type="button"
                                                    draggable
                                                    onDragStart={(e) => e.dataTransfer.setData(LIBRARY_MIME, key)}
                                                    onClick={() => add(key)}
                                                    className="hover:bg-brand-cream flex w-full items-center gap-2 rounded-lg p-1.5 text-left"
                                                >
                                                    <Thumb type={key} />
                                                    <span className="min-w-0">
                                                        <span className="block text-sm font-semibold">
                                                            {type.label}
                                                            {type.live && (
                                                                <span className="ml-1.5 rounded bg-emerald-50 px-1.5 text-[11px] font-medium text-emerald-800">
                                                                    live data
                                                                </span>
                                                            )}
                                                        </span>
                                                        <span className="text-brand-muted block text-xs">{type.description}</span>
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    )}
                    <ol className="space-y-1.5">
                        {sections.map((section, i) => (
                            <li
                                key={section.id}
                                draggable
                                onDragStart={() => setDragging(i)}
                                onDragOver={(e) => e.preventDefault()}
                                onDrop={(e) => {
                                    const fromLibrary = e.dataTransfer.getData(LIBRARY_MIME);
                                    if (fromLibrary && types[fromLibrary]) add(fromLibrary, i);
                                    else if (dragging !== null) move(dragging, i);
                                    setDragging(null);
                                }}
                                className={cn(
                                    'flex items-center gap-1 rounded-xl border p-1.5',
                                    selected === section.id ? 'border-brand-green bg-brand-green/5' : 'border-brand-line',
                                    section.hidden && 'opacity-60',
                                )}
                            >
                                <GripVertical className="text-brand-muted size-4 shrink-0 cursor-grab" aria-hidden="true" />
                                <button
                                    type="button"
                                    onClick={() => setSelected(section.id)}
                                    className="min-w-0 flex-1 truncate px-1 text-left text-sm font-medium"
                                    aria-current={selected === section.id}
                                >
                                    {types[section.type]?.label ?? section.type}
                                    <span className="text-brand-muted block truncate text-xs font-normal">{String(section.data.heading ?? '')}</span>
                                </button>
                                <IconButton label="Move up" onClick={() => move(i, i - 1)} disabled={i === 0}>
                                    <ArrowUp className="size-3.5" />
                                </IconButton>
                                <IconButton label="Move down" onClick={() => move(i, i + 1)} disabled={i === sections.length - 1}>
                                    <ArrowDown className="size-3.5" />
                                </IconButton>
                                <IconButton
                                    label={`Add a section after ${types[section.type]?.label ?? section.type}`}
                                    onClick={() => setAdding(i + 1)}
                                >
                                    <Plus className="size-3.5" />
                                </IconButton>
                            </li>
                        ))}
                    </ol>
                    {sections.length === 0 && <p className="text-brand-muted text-sm">This page is empty. Add a section to start.</p>}
                    <div
                        className="border-brand-line text-brand-muted mt-2 rounded-xl border border-dashed p-2 text-center text-xs"
                        onDragOver={(e) => e.preventDefault()}
                        onDrop={(e) => {
                            const fromLibrary = e.dataTransfer.getData(LIBRARY_MIME);
                            if (fromLibrary && types[fromLibrary]) add(fromLibrary, sections.length);
                            else if (dragging !== null) move(dragging, sections.length - 1);
                            setDragging(null);
                        }}
                    >
                        Drop a section here to add it at the end
                    </div>
                </section>

                {/* Section editor and page settings */}
                <div className="space-y-5">
                    {current && types[current.type] ? (
                        <section id="edit-section" aria-label="Edit section" className="border-brand-line rounded-2xl border bg-white p-5">
                            <div className="mb-1 flex items-center gap-2">
                                <h2 className="flex-1 font-semibold">{types[current.type].label}</h2>
                                <IconButton
                                    label={current.hidden ? 'Show this section' : 'Hide this section'}
                                    onClick={() => setSections(sections.map((s) => (s.id === current.id ? { ...s, hidden: !s.hidden } : s)))}
                                >
                                    {current.hidden ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                </IconButton>
                                <IconButton
                                    label={current.hide_mobile ? 'Show on phones' : 'Hide on phones'}
                                    pressed={current.hide_mobile}
                                    onClick={() =>
                                        setSections(sections.map((s) => (s.id === current.id ? { ...s, hide_mobile: !s.hide_mobile } : s)))
                                    }
                                >
                                    <Smartphone className="size-4" />
                                </IconButton>
                                <IconButton
                                    label="Duplicate this section"
                                    onClick={() => {
                                        const copy = { ...structuredClone(current), id: newId() };
                                        const at = sections.findIndex((s) => s.id === current.id) + 1;
                                        const next = [...sections];
                                        next.splice(at, 0, copy);
                                        setSections(next);
                                        setSelected(copy.id);
                                    }}
                                >
                                    <Copy className="size-4" />
                                </IconButton>
                                <IconButton
                                    label="Delete this section"
                                    danger
                                    onClick={() => {
                                        if (!window.confirm('Delete this section?')) return;
                                        const at = sections.findIndex((s) => s.id === current.id);
                                        const next = sections.filter((s) => s.id !== current.id);
                                        setSections(next);
                                        setSelected(next[Math.max(0, at - 1)]?.id ?? null);
                                    }}
                                >
                                    <Trash2 className="size-4" />
                                </IconButton>
                            </div>
                            <p className="text-brand-muted mb-4 text-sm">{types[current.type].description}</p>
                            {current.hidden && (
                                <p className="mb-4 rounded-lg bg-slate-100 px-3 py-2 text-sm">Hidden: visitors won't see this section.</p>
                            )}
                            {current.hide_mobile && !current.hidden && (
                                <p className="mb-4 rounded-lg bg-slate-100 px-3 py-2 text-sm">Not shown on phones; shown on tablets and computers.</p>
                            )}
                            <Fields
                                fields={types[current.type].fields}
                                value={current.data}
                                onChange={(data) => update(current.id, data)}
                                idPrefix={current.id}
                                base={base}
                                site={site.key}
                            />
                        </section>
                    ) : (
                        <p className="border-brand-line text-brand-muted rounded-2xl border border-dashed bg-white p-6 text-sm">
                            Choose a section on the left to edit it.
                        </p>
                    )}

                    <section aria-label="Page settings" className="border-brand-line space-y-4 rounded-2xl border bg-white p-5">
                        <h2 className="font-semibold">Page settings</h2>
                        <div>
                            <label htmlFor="page-title" className="text-sm font-medium">
                                Page name
                            </label>
                            <input
                                id="page-title"
                                className={input}
                                value={form.data.title}
                                onChange={(e) => {
                                    form.setData('title', e.target.value);
                                    history.set({ sections, title: e.target.value });
                                }}
                            />
                            <InputError message={form.errors.title} />
                        </div>
                        <p className="text-sm">
                            Web address: <span className="font-mono">{page.path}</span>
                        </p>
                        {!page.home && (
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={form.data.in_menu} onChange={(e) => form.setData('in_menu', e.target.checked)} />
                                Show in the header menu
                            </label>
                        )}
                        <div>
                            <label htmlFor="seo-title" className="text-sm font-medium">
                                Title in search results <span className="text-brand-muted font-normal">({form.data.seo.title.length}/70)</span>
                            </label>
                            <input
                                id="seo-title"
                                maxLength={70}
                                className={input}
                                value={form.data.seo.title}
                                onChange={(e) => form.setData('seo', { ...form.data.seo, title: e.target.value })}
                                placeholder={form.data.title}
                            />
                        </div>
                        <div>
                            <label htmlFor="seo-description" className="text-sm font-medium">
                                Description in search results{' '}
                                <span className="text-brand-muted font-normal">({form.data.seo.description.length}/170)</span>
                            </label>
                            <textarea
                                id="seo-description"
                                maxLength={170}
                                rows={3}
                                className={input}
                                value={form.data.seo.description}
                                onChange={(e) => form.setData('seo', { ...form.data.seo, description: e.target.value })}
                            />
                        </div>
                        <div className="border-brand-line flex flex-wrap gap-2 border-t pt-4">
                            {page.status !== 'draft' && (
                                <button
                                    type="button"
                                    onClick={() => action('unpublish', 'Take this page off the site? It stays here as a draft.')}
                                    className="border-brand-line min-h-10 rounded-full border px-4 text-sm font-medium"
                                >
                                    Take off the site
                                </button>
                            )}
                            {!page.home && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (window.confirm(`Delete "${page.title}" for good?`)) router.delete(`${base}/pages/${page.id}`);
                                    }}
                                    className="min-h-10 rounded-full border border-red-200 px-4 text-sm font-medium text-red-700"
                                >
                                    Delete page
                                </button>
                            )}
                        </div>
                    </section>
                </div>

                {/* Preview */}
                <section aria-label="Preview" className="border-brand-line h-fit rounded-2xl border bg-white p-3 xl:sticky xl:top-4">
                    <div className="mb-2 flex items-center gap-2">
                        <h2 className="flex-1 text-sm font-semibold">Preview: click any part to edit it</h2>
                        <div role="group" aria-label="Preview size" className="bg-brand-cream flex rounded-full p-0.5">
                            <IconButton label="Desktop" onClick={() => setDevice('desktop')} pressed={device === 'desktop'}>
                                <Monitor className="size-4" />
                            </IconButton>
                            <IconButton label="Phone" onClick={() => setDevice('phone')} pressed={device === 'phone'}>
                                <Smartphone className="size-4" />
                            </IconButton>
                        </div>
                    </div>
                    {dirty && (
                        <p className="mb-2 rounded-lg bg-sky-50 px-3 py-1.5 text-xs text-sky-900">
                            Your latest changes show here once the draft saves.
                        </p>
                    )}
                    <PreviewFrame key={previewKey} src={previewUrl} device={device} />
                </section>
            </div>
        </BackOfficeShell>
    );
}

function PreviewFrame({ src, device }: { src: string; device: 'desktop' | 'phone' }) {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(600);
    useEffect(() => {
        const el = ref.current;
        if (!el || typeof ResizeObserver === 'undefined') return;
        const ro = new ResizeObserver(() => setWidth(el.clientWidth));
        ro.observe(el);
        return () => ro.disconnect();
    }, []);
    // Desktop: a 1280px page scaled to fit; phone: a 390px screen at full size.
    const pageWidth = device === 'desktop' ? 1280 : 390;
    const scale = Math.min(1, width / pageWidth);
    const height = device === 'desktop' ? 760 : 760;
    return (
        <div ref={ref} className="bg-brand-cream overflow-hidden rounded-xl" style={{ height: height * scale + (device === 'phone' ? 0 : 0) }}>
            <iframe
                title="Page preview"
                src={src}
                style={{ width: pageWidth, height, transform: `scale(${scale})`, transformOrigin: 'top left' }}
                className={cn('border-0 bg-white', device === 'phone' && 'mx-auto rounded-xl')}
            />
        </div>
    );
}

function IconButton({
    label,
    onClick,
    disabled,
    pressed,
    danger,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    pressed?: boolean;
    danger?: boolean;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            title={label}
            aria-pressed={pressed}
            className={cn(
                'inline-flex size-8 items-center justify-center rounded-lg disabled:opacity-30',
                pressed ? 'bg-white shadow-sm' : 'hover:bg-black/5',
                danger && 'text-red-700 hover:bg-red-50',
            )}
        >
            {children}
        </button>
    );
}

/** The form for a section's fields, built from its definition. */
function Fields({
    fields,
    value,
    onChange,
    idPrefix,
    base,
    site,
}: {
    fields: Record<string, FieldDef>;
    value: Record<string, unknown>;
    onChange: (v: Record<string, unknown>) => void;
    idPrefix: string;
    base: string;
    site: string;
}) {
    const set = (name: string, v: unknown) => onChange({ ...value, [name]: v });
    return (
        <div className="space-y-4">
            {Object.entries(fields).map(([name, field]) => {
                const id = `${idPrefix}-${name}`;
                const v = value[name];
                if (field.type === 'items') {
                    return (
                        <Items
                            key={name}
                            id={id}
                            field={field}
                            value={Array.isArray(v) ? (v as Record<string, unknown>[]) : []}
                            onChange={(items) => set(name, items)}
                            base={base}
                            site={site}
                        />
                    );
                }
                if (field.type === 'bool') {
                    return (
                        <label key={name} className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={Boolean(v)} onChange={(e) => set(name, e.target.checked)} /> {field.label}
                        </label>
                    );
                }
                return (
                    <div key={name}>
                        <label htmlFor={id} className="text-sm font-medium">
                            {field.label}
                            {field.required && <span className="text-red-700"> *</span>}
                        </label>
                        {field.type === 'textarea' ? (
                            <textarea
                                id={id}
                                rows={field.rows ?? 3}
                                maxLength={field.max}
                                className={input}
                                value={String(v ?? '')}
                                onChange={(e) => set(name, e.target.value)}
                            />
                        ) : field.type === 'select' ? (
                            <select id={id} className={input} value={String(v ?? '')} onChange={(e) => set(name, e.target.value)}>
                                {Object.entries(field.options ?? {}).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        ) : field.type === 'image' ? (
                            <ImageField id={id} value={String(v ?? '')} onChange={(url) => set(name, url)} base={base} site={site} />
                        ) : (
                            <input
                                id={id}
                                maxLength={field.max}
                                className={input}
                                value={String(v ?? '')}
                                placeholder={field.type === 'url' ? '/register, /#pricing or https://…' : undefined}
                                onChange={(e) => set(name, e.target.value)}
                            />
                        )}
                        {field.max && field.type !== 'select' && (
                            <p className="text-brand-muted mt-0.5 text-right text-xs">
                                {String(v ?? '').length}/{field.max}
                            </p>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

function Items({
    id,
    field,
    value,
    onChange,
    base,
    site,
}: {
    id: string;
    field: FieldDef;
    value: Record<string, unknown>[];
    onChange: (v: Record<string, unknown>[]) => void;
    base: string;
    site: string;
}) {
    const max = field.max_items ?? 12;
    const blank = () =>
        Object.fromEntries(Object.entries(field.fields ?? {}).map(([k, f]) => [k, f.type === 'select' ? Object.keys(f.options ?? {})[0] : '']));
    const move = (i: number, by: number) => {
        const next = [...value];
        const [item] = next.splice(i, 1);
        next.splice(i + by, 0, item);
        onChange(next);
    };
    return (
        <fieldset>
            <legend className="text-sm font-medium">
                {field.label}{' '}
                <span className="text-brand-muted font-normal">
                    ({value.length}/{max})
                </span>
            </legend>
            <ol className="mt-2 space-y-3">
                {value.map((item, i) => (
                    <li key={i} className="border-brand-line bg-brand-cream/50 rounded-xl border p-3">
                        <div className="mb-1 flex items-center gap-1">
                            <span className="flex-1 text-xs font-semibold">Item {i + 1}</span>
                            <IconButton label={`Move item ${i + 1} up`} onClick={() => move(i, -1)} disabled={i === 0}>
                                <ArrowUp className="size-3.5" />
                            </IconButton>
                            <IconButton label={`Move item ${i + 1} down`} onClick={() => move(i, 1)} disabled={i === value.length - 1}>
                                <ArrowDown className="size-3.5" />
                            </IconButton>
                            <IconButton label={`Remove item ${i + 1}`} danger onClick={() => onChange(value.filter((_, j) => j !== i))}>
                                <X className="size-3.5" />
                            </IconButton>
                        </div>
                        <Fields
                            fields={field.fields ?? {}}
                            value={item}
                            onChange={(v) => onChange(value.map((it, j) => (j === i ? v : it)))}
                            idPrefix={`${id}-${i}`}
                            base={base}
                            site={site}
                        />
                    </li>
                ))}
            </ol>
            {value.length < max && (
                <button
                    type="button"
                    onClick={() => onChange([...value, blank()])}
                    className="text-brand-green mt-2 inline-flex items-center gap-1.5 text-sm font-medium"
                >
                    <Plus className="size-4" aria-hidden="true" /> Add<span className="sr-only"> to {field.label}</span>
                </button>
            )}
        </fieldset>
    );
}

function ImageField({ id, value, onChange, base, site }: { id: string; value: string; onChange: (url: string) => void; base: string; site: string }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const upload = async (file: File) => {
        setBusy(true);
        setError(null);
        const body = new FormData();
        body.append('image', file);
        const token =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ??
            decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        try {
            const res = await fetch(`${base}/images?site=${site}`, {
                method: 'POST',
                body,
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('upload');
            const json = (await res.json()) as { url: string };
            onChange(json.url);
        } catch {
            setError('That image could not be uploaded. Use a JPG, PNG or WebP under 5 MB.');
        } finally {
            setBusy(false);
        }
    };
    return (
        <div className="mt-1 space-y-2">
            {value && <img src={value} alt="" className="border-brand-line h-24 w-auto rounded-lg border object-cover" />}
            <div className="flex flex-wrap items-center gap-2">
                <label
                    htmlFor={id}
                    className="border-brand-line inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border bg-white px-4 text-sm font-medium"
                >
                    <ImagePlus className="size-4" aria-hidden="true" />
                    {busy ? 'Uploading…' : value ? 'Replace image' : 'Upload image'}
                </label>
                <input
                    id={id}
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className="sr-only"
                    onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])}
                />
                {value && (
                    <button type="button" onClick={() => onChange('')} className="text-sm font-medium text-red-700">
                        Remove
                    </button>
                )}
            </div>
            {error && <p className="text-sm text-red-700">{error}</p>}
        </div>
    );
}
