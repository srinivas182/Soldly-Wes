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
    RotateCcw,
    Smartphone,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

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

/** Edits one builder page (Sprint 19.4): sections, page settings, preview, publishing and history. */
export default function WebsiteEdit({ base, shell, site, page, types, versions }: EditProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        title: page.title,
        seo: { title: page.seo?.title ?? '', description: page.seo?.description ?? '' },
        in_menu: page.in_menu,
        publish: false,
    });
    // Sections live in their own state (they are richer than a plain form value) and go with the form on save.
    const [sections, setSections] = useState<SiteSection[]>(page.sections);
    const [selected, setSelected] = useState<string | null>(page.sections[0]?.id ?? null);
    const [adding, setAdding] = useState(false);
    const [device, setDevice] = useState<'desktop' | 'phone'>('desktop');
    const [previewKey, setPreviewKey] = useState(0);
    const [showHistory, setShowHistory] = useState(false);
    const [dragging, setDragging] = useState<number | null>(null);
    const [saved, setSaved] = useState(JSON.stringify(page));
    const dirty = useMemo(
        () => JSON.stringify({ ...page, title: form.data.title, sections, seo: form.data.seo, in_menu: form.data.in_menu }) !== saved,
        [form.data, sections, page, saved],
    );

    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty) e.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const current = sections.find((s) => s.id === selected) ?? null;

    const save = (publish: boolean) => {
        form.transform((d) => ({ ...d, sections, publish }));
        form.put(`${base}/pages/${page.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setSaved(JSON.stringify({ ...page, title: form.data.title, sections, seo: form.data.seo, in_menu: form.data.in_menu }));
                setPreviewKey((k) => k + 1);
            },
        });
    };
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
    const add = (type: string) => {
        const section: SiteSection = { id: newId(), type, hidden: false, data: structuredClone(types[type].defaults) };
        const at = current ? sections.findIndex((s) => s.id === current.id) + 1 : sections.length;
        const next = [...sections];
        next.splice(at, 0, section);
        setSections(next);
        setSelected(section.id);
        setAdding(false);
    };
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
                {dirty && <span className="rounded-full bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-900">Not saved yet</span>}
                <div className="ml-auto flex flex-wrap gap-2">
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

            {flash?.status && statusText[flash.status] && (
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
                            onClick={() => setAdding((v) => !v)}
                            className="bg-brand-ink inline-flex min-h-9 items-center gap-1 rounded-full px-3 text-sm font-medium text-white"
                            aria-expanded={adding}
                        >
                            <Plus className="size-4" aria-hidden="true" /> Add
                        </button>
                    </div>
                    {adding && (
                        <ul
                            className="border-brand-line mb-3 max-h-80 space-y-1 overflow-y-auto rounded-xl border p-2"
                            aria-label="Choose a section to add"
                        >
                            {Object.entries(types).map(([key, type]) => (
                                <li key={key}>
                                    <button type="button" onClick={() => add(key)} className="hover:bg-brand-cream w-full rounded-lg p-2 text-left">
                                        <span className="block text-sm font-semibold">
                                            {type.label}
                                            {type.live && (
                                                <span className="ml-1.5 rounded bg-emerald-50 px-1.5 text-[11px] font-medium text-emerald-800">
                                                    live data
                                                </span>
                                            )}
                                        </span>
                                        <span className="text-brand-muted block text-xs">{type.description}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <ol className="space-y-1.5">
                        {sections.map((section, i) => (
                            <li
                                key={section.id}
                                draggable
                                onDragStart={() => setDragging(i)}
                                onDragOver={(e) => e.preventDefault()}
                                onDrop={() => {
                                    if (dragging !== null) move(dragging, i);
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
                            </li>
                        ))}
                    </ol>
                    {sections.length === 0 && <p className="text-brand-muted text-sm">This page is empty. Add a section to start.</p>}
                </section>

                {/* Section editor and page settings */}
                <div className="space-y-5">
                    {current && types[current.type] ? (
                        <section aria-label="Edit section" className="border-brand-line rounded-2xl border bg-white p-5">
                            <div className="mb-1 flex items-center gap-2">
                                <h2 className="flex-1 font-semibold">{types[current.type].label}</h2>
                                <IconButton
                                    label={current.hidden ? 'Show this section' : 'Hide this section'}
                                    onClick={() => setSections(sections.map((s) => (s.id === current.id ? { ...s, hidden: !s.hidden } : s)))}
                                >
                                    {current.hidden ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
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
                                onChange={(e) => form.setData('title', e.target.value)}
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
                        <h2 className="flex-1 text-sm font-semibold">Preview of your saved draft</h2>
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
                        <p className="mb-2 rounded-lg bg-sky-50 px-3 py-1.5 text-xs text-sky-900">Save the draft to see your latest changes here.</p>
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
