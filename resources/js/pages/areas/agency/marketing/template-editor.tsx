import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { type BrandData } from '@/components/soldly/brand-fonts';
import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export type LayoutData = { preset: string; slots: string[]; colours: Record<string, string>; text: Record<string, string> };

type Spec = {
    label: string;
    presets: Record<string, string>;
    slots: Record<string, string>;
    ordered: boolean;
    colours: Record<string, string>;
    text: Record<string, string>;
};

type Props = {
    /** The designer area (Sprint 12.3) uses the same editor, with sample brands and listings. */
    area?: 'agency' | 'designer';
    base?: string;
    template: {
        id: number;
        kind: string;
        name: string;
        layout: LayoutData;
        locked: boolean;
        status?: string;
        price?: number;
        description?: string | null;
        note?: string | null;
    };
    samples?: { id: string; label: string }[];
    maxPrice?: number;
    spec: Spec;
    colours: string[];
    brand: BrandData;
    listings: { id: string; label: string }[];
    moments: { key: string; label: string }[];
    sizes: string[];
    canLock: boolean;
};

type EditorForm = { name: string; layout: LayoutData; locked: boolean; price: number; description: string };

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const colourNames: Record<string, string> = { primary: 'Main colour', secondary: 'Second colour', accent: 'Accent' };
const textNames: Record<string, string> = { cta: 'Call to action', cta_listed: 'Just listed message', cta_sold: 'Just sold message' };

/** Shown slots in order, then the hidden ones, for the checklist. */
export function slotRows(spec: Spec, layout: LayoutData): { key: string; label: string; on: boolean }[] {
    const on = layout.slots.filter((s) => s in spec.slots).map((key) => ({ key, label: spec.slots[key], on: true }));
    const off = Object.keys(spec.slots)
        .filter((key) => !layout.slots.includes(key))
        .map((key) => ({ key, label: spec.slots[key], on: false }));
    return [...on, ...off];
}

/** Move a shown slot up or down. */
export function moveSlot(slots: string[], key: string, by: -1 | 1): string[] {
    const i = slots.indexOf(key);
    const j = i + by;
    if (i < 0 || j < 0 || j >= slots.length) {
        return slots;
    }
    const next = [...slots];
    [next[i], next[j]] = [next[j], next[i]];
    return next;
}

/** The guided template editor (Sprint 12.2), with a live preview on the agency's own listings. */
export default function TemplateEditor({
    area = 'agency',
    base = '/agency/marketing/templates',
    template,
    spec,
    colours,
    brand,
    listings,
    moments,
    sizes,
    canLock,
    samples = [],
    maxPrice = 0,
}: Props) {
    const designer = area === 'designer';
    const form = useForm<EditorForm>({
        name: template.name,
        layout: template.layout,
        locked: template.locked,
        price: template.price ?? 0,
        description: template.description ?? '',
    });
    const [sample, setSample] = useState(samples[0]?.id ?? '');
    const [listing, setListing] = useState(listings[0]?.id ?? '');
    const [moment, setMoment] = useState(moments[0]?.key ?? 'just_listed');
    const [size, setSize] = useState(sizes[0] ?? '');
    const [src, setSrc] = useState('');
    const layout = form.data.layout;
    const errors = form.errors as Record<string, string | undefined>;
    const swatch: Record<string, string | null> = { primary: brand.colour, secondary: brand.secondary, accent: brand.accent };
    const isImage = template.kind === 'social';
    const isEmail = template.kind === 'email';

    // Debounced: the preview is made on the server from the unsaved layout.
    useEffect(() => {
        const t = setTimeout(() => {
            const q = new URLSearchParams({ layout: JSON.stringify(layout), moment });
            if (listing) {
                q.set('listing', listing);
            }
            if (sample) {
                q.set('brand', sample);
            }
            if (size) {
                q.set('size', size);
            }
            setSrc(`${base}/${template.id}/preview?${q.toString()}`);
        }, 500);
        return () => clearTimeout(t);
    }, [layout, listing, moment, size, sample, base, template.id]);

    const set = (next: Partial<LayoutData>) => form.setData('layout', { ...layout, ...next });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`${base}/${template.id}`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area={area} title={`Edit ${template.name}`}>
            <PageHeader
                title={template.name}
                description={
                    designer
                        ? `${spec.label}. Agencies' own fonts and colours fill it in.`
                        : `${spec.label}. Fonts and colours come from your brand kit.`
                }
            />
            {!designer && <MarketingTabs current="Templates" />}
            <FlashStatus />
            {designer && template.note && template.status === 'rejected' && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mb-4 rounded-xl p-3 text-sm">SoldSolo's note: {template.note}</p>
            )}
            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                <form onSubmit={save} noValidate className="space-y-6">
                    <SectionCard title="Template">
                        <label className="block text-sm font-medium">
                            Name
                            <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={80} />
                            <InputError message={errors.name} />
                        </label>
                        <label className="mt-4 block text-sm font-medium">
                            Layout
                            <select className={field} value={layout.preset} onChange={(e) => set({ preset: e.target.value })}>
                                {Object.entries(spec.presets).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors['layout.preset']} />
                        </label>
                        {designer && (
                            <div className="mt-4 grid gap-4 sm:grid-cols-[1fr_180px]">
                                <label className="block text-sm font-medium">
                                    Short description
                                    <input
                                        className={field}
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                        maxLength={300}
                                    />
                                    <InputError message={errors.description} />
                                </label>
                                <label className="block text-sm font-medium">
                                    Price ($, GST incl.)
                                    <input
                                        className={field}
                                        type="number"
                                        min={0}
                                        max={maxPrice}
                                        value={form.data.price}
                                        onChange={(e) => form.setData('price', Number(e.target.value))}
                                    />
                                    <InputError message={errors.price} />
                                </label>
                            </div>
                        )}
                    </SectionCard>

                    <SectionCard title={spec.ordered ? 'What shows, in order' : 'What shows'}>
                        <ul className="space-y-2">
                            {slotRows(spec, layout).map((row) => (
                                <li key={row.key} className="flex items-center gap-3 text-sm">
                                    <label className="flex flex-1 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={row.on}
                                            onChange={(e) =>
                                                set({
                                                    slots: e.target.checked ? [...layout.slots, row.key] : layout.slots.filter((s) => s !== row.key),
                                                })
                                            }
                                        />
                                        {row.label}
                                    </label>
                                    {spec.ordered && row.on && (
                                        <span className="flex gap-1">
                                            <button
                                                type="button"
                                                className="border-brand-line inline-flex size-11 items-center justify-center rounded-full border"
                                                onClick={() => set({ slots: moveSlot(layout.slots, row.key, -1) })}
                                                aria-label={`Move ${row.label} up`}
                                            >
                                                <ArrowUp className="size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                className="border-brand-line inline-flex size-11 items-center justify-center rounded-full border"
                                                onClick={() => set({ slots: moveSlot(layout.slots, row.key, 1) })}
                                                aria-label={`Move ${row.label} down`}
                                            >
                                                <ArrowDown className="size-4" aria-hidden="true" />
                                            </button>
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <p className="text-brand-muted mt-3 text-xs">
                            Parts with nothing to show (a listing without a floor plan, say) drop out by themselves.
                        </p>
                        <InputError message={errors['layout.slots']} />
                    </SectionCard>

                    {Object.keys(spec.colours).length > 0 && (
                        <SectionCard title="Colours">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {Object.entries(spec.colours).map(([area, label]) => (
                                    <label key={area} className="block text-sm font-medium">
                                        {label}
                                        <select
                                            className={field}
                                            value={layout.colours[area] ?? 'primary'}
                                            onChange={(e) => set({ colours: { ...layout.colours, [area]: e.target.value } })}
                                        >
                                            {colours.map((c) => (
                                                <option key={c} value={c}>
                                                    {colourNames[c] ?? c}
                                                    {swatch[c] ? '' : ' (not set, uses main colour)'}
                                                </option>
                                            ))}
                                        </select>
                                        <span
                                            className="border-brand-line mt-2 block h-3 rounded border"
                                            style={{ background: swatch[layout.colours[area] ?? 'primary'] ?? brand.colour }}
                                            aria-hidden="true"
                                        />
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors['layout.colours']} />
                        </SectionCard>
                    )}

                    {Object.keys(spec.text).length > 0 && (
                        <SectionCard title="Wording">
                            {Object.entries(spec.text).map(([key, fallback]) => (
                                <label key={key} className="mb-4 block text-sm font-medium">
                                    {textNames[key] ?? key}
                                    <input
                                        className={field}
                                        value={layout.text[key] ?? ''}
                                        placeholder={fallback}
                                        maxLength={120}
                                        onChange={(e) => set({ text: { ...layout.text, [key]: e.target.value } })}
                                    />
                                    <InputError message={errors[`layout.text.${key}`]} />
                                </label>
                            ))}
                        </SectionCard>
                    )}

                    {canLock && (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.locked}
                                onChange={(e) => form.setData('locked', e.target.checked)}
                            />
                            Offices can use this template but not change it
                        </label>
                    )}

                    <div className="flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                            disabled={form.processing}
                        >
                            {form.processing ? 'Saving…' : designer ? 'Save draft' : 'Save template'}
                        </button>
                        {designer && (
                            <button
                                type="button"
                                className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-5 text-sm font-semibold"
                                onClick={() => router.post(`${base}/${template.id}/submit`)}
                            >
                                Send for review
                            </button>
                        )}
                        <a href={designer ? '/designer' : '/agency/marketing/templates'} className="text-brand-green text-sm font-medium underline">
                            Back to templates
                        </a>
                        {!designer && (
                            <button
                                type="button"
                                className="text-tone-red-fg ml-auto text-sm font-medium underline"
                                onClick={() => {
                                    if (window.confirm(`Delete "${template.name}"? Pieces that use it go back to your other choices.`)) {
                                        router.delete(`/agency/marketing/templates/${template.id}`);
                                    }
                                }}
                            >
                                Delete template
                            </button>
                        )}
                    </div>
                    {designer && <InputError message={errors.template ?? errors.price ?? errors.designer} />}
                </form>

                <aside aria-label="Preview" className="space-y-3 xl:sticky xl:top-4 xl:self-start">
                    <h2 className="text-base font-semibold">Preview</h2>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {samples.length > 0 && (
                            <label className="block text-sm font-medium">
                                Sample brand
                                <select className={field} value={sample} onChange={(e) => setSample(e.target.value)}>
                                    {samples.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {listings.length > 0 && (
                            <label className="block text-sm font-medium">
                                Listing
                                <select className={field} value={listing} onChange={(e) => setListing(e.target.value)}>
                                    {listings.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {l.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label className="block text-sm font-medium">
                            Moment
                            <select className={field} value={moment} onChange={(e) => setMoment(e.target.value)}>
                                {moments.map((m) => (
                                    <option key={m.key} value={m.key}>
                                        {m.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {sizes.length > 0 && (
                            <label className="block text-sm font-medium">
                                Size
                                <select className={field} value={size} onChange={(e) => setSize(e.target.value)}>
                                    {sizes.map((s) => (
                                        <option key={s} value={s}>
                                            {s.replace('x', ' × ').toUpperCase()}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </div>
                    {listings.length === 0 ? (
                        <p className="bg-brand-cream rounded-xl p-4 text-sm">Add a listing with photos to see this template on a real property.</p>
                    ) : src === '' ? null : isImage ? (
                        <img src={src} alt={`Preview of ${form.data.name}`} className="border-brand-line w-full rounded-xl border" />
                    ) : (
                        <iframe
                            key={src}
                            src={src}
                            title={`Preview of ${form.data.name}`}
                            className="border-brand-line h-[70vh] w-full rounded-xl border bg-white"
                            sandbox={isEmail ? '' : undefined}
                        />
                    )}
                    <p className="text-brand-muted text-xs">
                        {designer
                            ? 'Check it on every sample brand and both listings: SoldSolo does the same before publishing.'
                            : "The preview uses your saved brand kit. It isn't sent anywhere until you save."}
                    </p>
                </aside>
            </div>
        </BackOfficeShell>
    );
}
