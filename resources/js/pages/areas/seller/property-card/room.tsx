import { Link, router } from '@inertiajs/react';
import { Camera, Check, ChevronDown, ChevronLeft, ChevronRight, Copy, Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { LabelReader, type LabelResult } from '@/components/soldly/property-card/label-reader';
import { RoomPlan, Swatches } from '@/components/soldly/property-card/parts';
import { type Thing, ThingDialog, type ThingDraft } from '@/components/soldly/property-card/thing-dialog';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Extra {
    name: string;
    value: string;
}

export interface RoomData {
    id: number;
    kind: string;
    label: string;
    long_m: number | null;
    wide_m: number | null;
    ceiling_m: number | null;
    area_m2: number | null;
    area: number | null;
    floor: string | null;
    walls: string | null;
    bench: string | null;
    heating: string[];
    window_type: string | null;
    window_cover: string | null;
    window_size: string | null;
    window_locks: boolean | null;
    ceiling: string | null;
    storage: string | null;
    extras: Extra[];
    notes: string | null;
    has_bench: boolean;
    missing: string[];
    helper_fields?: Record<string, string>;
}

interface RoomProps {
    card: { id: string; short: string; category: string; shell?: 'seller' | 'agent' | 'agency' };
    room: RoomData;
    photos: { id: string; large: string; thumb: string; added_by?: string | null; caption?: string | null; note?: string | null }[];
    things?: (Thing & { added_by?: string | null })[];
    place: { at: number; of: number; prev: number | null; next: number | null };
    choices: {
        floors: string[];
        walls: string[];
        benches: string[];
        ceilings: string[];
        windows: string[];
        covers: string[];
        heating: string[];
        maxExtras: number;
        maxPhotos: number;
        powerSources?: string[];
        things?: string[];
    };
}

type Form = Omit<RoomData, 'id' | 'kind' | 'label' | 'area' | 'has_bench' | 'missing' | 'helper_fields'>;
const FIELD_WORDS: Record<string, string> = {
    long_m: 'length',
    wide_m: 'width',
    ceiling_m: 'ceiling height',
    area_m2: 'area',
    floor: 'floor',
    walls: 'walls',
    bench: 'benchtop',
};
const opts = { preserveScroll: true, preserveState: true } as const;
const num = (v: string): number | null => (v === '' || Number.isNaN(Number(v)) ? null : Number(v));

/** One room: photos first, then the size drawn to scale, then surfaces from pictures. Saves by itself (Sprint 72.2). */
export default function PropertyCardRoom({ card, room, photos, things = [], place, choices }: RoomProps) {
    const base = `/seller/property-card/${card.id}`;
    const [form, setForm] = useState<Form>(() => ({
        long_m: room.long_m,
        wide_m: room.wide_m,
        ceiling_m: room.ceiling_m,
        area_m2: room.area_m2,
        floor: room.floor,
        walls: room.walls,
        bench: room.bench,
        heating: room.heating,
        window_type: room.window_type,
        window_cover: room.window_cover,
        window_size: room.window_size,
        window_locks: room.window_locks,
        ceiling: room.ceiling,
        storage: room.storage,
        extras: room.extras,
        notes: room.notes,
    }));
    const [text, setText] = useState({
        long: room.long_m?.toString() ?? '',
        wide: room.wide_m?.toString() ?? '',
        ceiling: room.ceiling_m?.toString() ?? '',
        area: room.area_m2?.toString() ?? '',
    });
    const [state, setState] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [more, setMore] = useState(false);
    const [photo, setPhoto] = useState(0);
    const [uploading, setUploading] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const fileInput = useRef<HTMLInputElement>(null);
    const first = useRef(true);
    const [editing, setEditing] = useState<Thing | 'new' | null>(null);
    const [pinFor, setPinFor] = useState<Thing | null>(null);
    const [reading, setReading] = useState(false);
    const [prefill, setPrefill] = useState<Partial<ThingDraft> | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const fromLabel = (r: LabelResult) => {
        setReading(false);
        const found = r.name || r.brand || r.model;
        setPrefill({ name: r.name ?? '', brand: r.brand, model: r.model, power: r.power });
        setNote(
            found
                ? `Check the words, then add the price.${r.dropped ? ' We left out something that looked like a serial number.' : ''}`
                : r.dropped
                  ? 'We left out something that looked like a serial number. Type the rest in.'
                  : null,
        );
        setEditing('new');
    };

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        setState('saving');
        const t = setTimeout(() => {
            router.put(`${base}/rooms/${room.id}`, form as unknown as Record<string, string>, {
                ...opts,
                only: ['room'],
                onSuccess: () => {
                    setErrors({});
                    setState('saved');
                },
                onError: (e) => {
                    setErrors(e);
                    setState('error');
                },
            });
        }, 700);
        return () => clearTimeout(t);
    }, [form, base, room.id]);

    const set = <K extends keyof Form>(key: K, value: Form[K]) => setForm((f) => ({ ...f, [key]: value }));
    const size = (key: 'long' | 'wide' | 'ceiling' | 'area', v: string) => {
        const clean = v.replace(',', '.').replace(/[^0-9.]/g, '');
        setText((t) => ({ ...t, [key]: clean }));
        set(({ long: 'long_m', wide: 'wide_m', ceiling: 'ceiling_m', area: 'area_m2' } as const)[key], num(clean));
    };
    const area = form.long_m !== null && form.wide_m !== null ? Math.round(form.long_m * form.wide_m * 10) / 10 : form.area_m2;
    const upload = (files: FileList | null) => {
        if (!files || files.length === 0) return;
        setUploading(true);
        router.post(
            `${base}/rooms/${room.id}/photos`,
            { photos: Array.from(files) },
            { ...opts, forceFormData: true, onError: setErrors, onFinish: () => setUploading(false) },
        );
    };
    const shown = photos[Math.min(photo, photos.length - 1)];
    const review = (action: 'keep' | 'remove', type: 'file' | 'thing' | 'field', id: string | number, field?: string) =>
        router.post(
            `${base}/helper/${action}`,
            { type, id: String(id), field: field ?? null },
            { preserveScroll: true, onSuccess: () => router.reload() },
        );
    const helperFields = Object.entries(room.helper_fields ?? {});
    const pins = shown ? things.filter((t) => t.pin_file_id === shown.id && t.pin_x !== null && t.pin_y !== null) : [];
    const placePin = (e: React.MouseEvent<HTMLButtonElement>) => {
        if (!pinFor || !shown) return;
        const box = e.currentTarget.getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (e.clientX - box.left) / box.width));
        const y = Math.min(1, Math.max(0, (e.clientY - box.top) / box.height));
        router.put(
            `${base}/things/${pinFor.id}`,
            { pin_file_id: shown.id, pin_x: Number(x.toFixed(4)), pin_y: Number(y.toFixed(4)) },
            { ...opts, onSuccess: () => setPinFor(null) },
        );
    };

    return (
        <BackOfficeShell area={card.shell ?? 'seller'} title={`${room.label} · ${card.short}`}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                <Link href={base} className="text-brand-green font-semibold">
                    ‹ {card.short}
                </Link>
                <span className="text-brand-muted">
                    {room.label} · {place.at} of {place.of}
                </span>
            </div>
            <FlashStatus />
            {helperFields.length > 0 && (
                <div className="border-brand-gold mb-3 rounded-2xl border-2 bg-white p-3 text-sm" role="note">
                    <b>New from a helper</b>
                    <ul className="mt-1 space-y-1">
                        {helperFields.map(([field, who]) => (
                            <li key={field} className="flex flex-wrap items-center gap-2">
                                {who} added the {FIELD_WORDS[field] ?? field}.
                                <button
                                    type="button"
                                    className="text-brand-green font-semibold"
                                    onClick={() => review('keep', 'field', room.id, field)}
                                >
                                    Keep
                                </button>
                                <button
                                    type="button"
                                    className="text-brand-orange font-semibold"
                                    onClick={() => review('remove', 'field', room.id, field)}
                                >
                                    Remove
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-[1fr_420px]">
                <section aria-label="Photos">
                    <div className="bg-brand-mint relative h-60 overflow-hidden rounded-2xl sm:h-80">
                        {shown ? (
                            <img
                                src={shown.large}
                                alt={`${room.label}, photo ${Math.min(photo, photos.length - 1) + 1} of ${photos.length}`}
                                className="absolute inset-0 h-full w-full object-cover"
                            />
                        ) : (
                            <button
                                type="button"
                                onClick={() => fileInput.current?.click()}
                                className="text-brand-green-dark absolute inset-0 flex flex-col items-center justify-center gap-2 font-semibold"
                            >
                                <span className="grid size-14 place-items-center rounded-full bg-white shadow-sm">
                                    <Camera className="size-6" aria-hidden />
                                </span>
                                Add photos of the {room.label.toLowerCase()}
                            </button>
                        )}
                        <span className="absolute inset-0 bg-[linear-gradient(180deg,rgba(0,0,0,0)_55%,rgba(10,25,20,.7))]" aria-hidden />
                        <h1 className="font-display absolute bottom-3 left-4 text-2xl font-bold text-white">{room.label}</h1>
                        {pins.map((t) => (
                            <button
                                key={t.id}
                                type="button"
                                onClick={() => setEditing(t)}
                                aria-label={`${t.name} in the photo`}
                                className="bg-brand-gold text-brand-ink absolute z-10 grid size-7 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full border-2 border-white text-xs font-bold shadow"
                                style={{ left: `${(t.pin_x ?? 0) * 100}%`, top: `${(t.pin_y ?? 0) * 100}%` }}
                            >
                                {things.indexOf(t) + 1}
                            </button>
                        ))}
                        {pinFor && shown && (
                            <button
                                type="button"
                                onClick={placePin}
                                className="absolute inset-0 z-20 cursor-crosshair bg-black/25"
                                aria-label={`Press where the ${pinFor.name} is`}
                            >
                                <span className="text-brand-ink absolute top-3 left-1/2 -translate-x-1/2 rounded-full bg-white px-3 py-1.5 text-sm font-semibold shadow">
                                    Press on the {pinFor.name} in the photo
                                </span>
                            </button>
                        )}
                        {room.missing.length === 0 && (
                            <span
                                className="bg-brand-green absolute right-4 bottom-3 grid size-9 place-items-center rounded-full border-2 border-white text-white"
                                aria-label="This room is done"
                            >
                                <Check className="size-5" />
                            </span>
                        )}
                        {shown?.added_by && (
                            <div className="absolute top-3 left-3 z-10 flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-xs font-semibold shadow">
                                Added by {shown.added_by}
                                <button type="button" className="text-brand-green" onClick={() => review('keep', 'file', shown.id)}>
                                    Keep
                                </button>
                                <button type="button" className="text-brand-orange" onClick={() => review('remove', 'file', shown.id)}>
                                    Remove
                                </button>
                            </div>
                        )}
                        {shown && (
                            <button
                                type="button"
                                onClick={() =>
                                    router.delete(`${base}/rooms/${room.id}/photos/${shown.id}`, { ...opts, onSuccess: () => setPhoto(0) })
                                }
                                aria-label="Remove this photo"
                                className="text-brand-ink absolute top-3 right-3 grid size-9 place-items-center rounded-full bg-white/90"
                            >
                                <Trash2 className="size-4" />
                            </button>
                        )}
                    </div>
                    {/* Sprint 76.1: the caption and notes from "Add all your photos" */}
                    {(shown?.caption || shown?.note) && (
                        <div className="mt-2 text-sm">
                            {shown.caption && <p className="font-semibold">{shown.caption}</p>}
                            {shown.note && <p className="text-brand-muted">{shown.note}</p>}
                        </div>
                    )}
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        {photos.map((p, i) => (
                            <button
                                key={p.id}
                                type="button"
                                onClick={() => setPhoto(i)}
                                aria-label={`Photo ${i + 1}`}
                                aria-pressed={i === photo}
                                className={`size-14 overflow-hidden rounded-lg ${i === photo ? 'ring-brand-green ring-2 ring-offset-1' : ''}`}
                            >
                                <img src={p.thumb} alt="" className="h-full w-full object-cover" />
                            </button>
                        ))}
                        {photos.length < choices.maxPhotos && (
                            <button
                                type="button"
                                onClick={() => fileInput.current?.click()}
                                disabled={uploading}
                                className="text-brand-green border-brand-line flex h-14 items-center gap-1.5 rounded-lg border-[1.5px] border-dashed bg-white px-3 text-sm font-semibold"
                            >
                                <Camera className="size-4" aria-hidden /> {uploading ? 'Saving…' : 'Add photos'}
                            </button>
                        )}
                        <input
                            ref={fileInput}
                            type="file"
                            accept="image/*"
                            multiple
                            className="sr-only"
                            aria-label={`Photos of the ${room.label}`}
                            onChange={(e) => upload(e.target.files)}
                        />
                    </div>
                    {errors.photos && <p className="text-brand-orange mt-1 text-sm">{errors.photos}</p>}

                    <div className="border-brand-line mt-4 rounded-2xl border bg-white p-4" aria-label="Appliances">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-bold">Appliances</h2>
                            <span className="flex gap-3">
                                <button
                                    type="button"
                                    onClick={() => setReading(true)}
                                    className="text-brand-green flex items-center gap-1 text-sm font-semibold"
                                >
                                    <Camera className="size-4" aria-hidden /> Read a label
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setPrefill(null);
                                        setNote(null);
                                        setEditing('new');
                                    }}
                                    className="text-brand-green flex items-center gap-1 text-sm font-semibold"
                                >
                                    <Plus className="size-4" aria-hidden /> Add
                                </button>
                            </span>
                        </div>
                        {things.length === 0 ? (
                            <p className="text-brand-muted mt-2 text-sm">
                                Oven, dishwasher, air conditioner: brand, model, warranty and receipt in one place.
                            </p>
                        ) : (
                            <ul className="divide-brand-line mt-2 divide-y">
                                {things.map((t, i) => (
                                    <li key={t.id} className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setEditing(t)}
                                            className="flex w-full items-center gap-3 py-2.5 text-left text-sm"
                                        >
                                            <span className="bg-brand-gold text-brand-ink grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold">
                                                {i + 1}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <b>{t.name}</b>
                                                <span className="text-brand-muted"> {[t.brand, t.model, t.power].filter(Boolean).join(' · ')}</span>
                                            </span>
                                            {t.added_by && (
                                                <span className="bg-brand-gold text-brand-ink rounded-full px-2 py-0.5 text-[11px] font-semibold">
                                                    Added by {t.added_by}
                                                </span>
                                            )}
                                            {t.stays && (
                                                <span className="bg-brand-mint text-brand-green-dark rounded-full px-2 py-0.5 text-[11px] font-semibold">
                                                    Stays
                                                </span>
                                            )}
                                            {t.warranty_until && (
                                                <span className="text-brand-muted hidden text-xs sm:inline">
                                                    Warranty to{' '}
                                                    {new Date(t.warranty_until).toLocaleDateString('en-AU', { month: 'short', year: 'numeric' })}
                                                </span>
                                            )}
                                        </button>
                                        {t.added_by && (
                                            <span className="flex shrink-0 gap-2 text-xs font-semibold">
                                                <button type="button" className="text-brand-green" onClick={() => review('keep', 'thing', t.id)}>
                                                    Keep
                                                </button>
                                                <button type="button" className="text-brand-orange" onClick={() => review('remove', 'thing', t.id)}>
                                                    Remove
                                                </button>
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </section>

                <div className="space-y-4">
                    <section className="border-brand-line rounded-2xl border bg-white p-4" aria-label="How big is it?">
                        <h2 className="mb-3 font-bold">How big is it?</h2>
                        <div className="flex items-center gap-4">
                            <RoomPlan long={form.long_m} wide={form.wide_m} area={area} />
                            <div className="grid flex-1 grid-cols-2 gap-2">
                                <Num label="Long, m" value={text.long} onChange={(v) => size('long', v)} error={errors.long_m} />
                                <Num label="Wide, m" value={text.wide} onChange={(v) => size('wide', v)} error={errors.wide_m} />
                                <Num label="Ceiling, m" value={text.ceiling} onChange={(v) => size('ceiling', v)} error={errors.ceiling_m} />
                                <Num
                                    label="Or area, m²"
                                    value={text.area}
                                    onChange={(v) => size('area', v)}
                                    error={errors.area_m2}
                                    disabled={form.long_m !== null && form.wide_m !== null}
                                />
                            </div>
                        </div>
                    </section>

                    <section className="border-brand-line space-y-4 rounded-2xl border bg-white p-4" aria-label="Surfaces">
                        <Swatches label="Floor" options={choices.floors} value={form.floor} onChange={(v) => set('floor', v)} />
                        <Swatches label="Walls" options={choices.walls} value={form.walls} onChange={(v) => set('walls', v)} />
                        {room.has_bench && (
                            <Swatches label="Benchtop" options={choices.benches} value={form.bench} onChange={(v) => set('bench', v)} />
                        )}
                    </section>
                </div>
            </div>

            <section className="border-brand-line mt-4 rounded-2xl border bg-white">
                <button
                    type="button"
                    aria-expanded={more}
                    onClick={() => setMore(!more)}
                    className="flex w-full items-center justify-between p-4 text-left font-semibold"
                >
                    More about this room <ChevronDown className={`size-4 transition ${more ? 'rotate-180' : ''}`} aria-hidden />
                </button>
                {more && (
                    <div className="grid gap-5 px-4 pb-5 lg:grid-cols-2">
                        <fieldset>
                            <legend className="text-sm font-bold">Heating and cooling</legend>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {choices.heating.map((h) => {
                                    const on = form.heating.includes(h);
                                    return (
                                        <button
                                            key={h}
                                            type="button"
                                            aria-pressed={on}
                                            onClick={() =>
                                                set(
                                                    'heating',
                                                    on
                                                        ? form.heating.filter((x) => x !== h)
                                                        : h === 'None'
                                                          ? ['None']
                                                          : [...form.heating.filter((x) => x !== 'None'), h],
                                                )
                                            }
                                            className={`rounded-full border px-3 py-1.5 text-sm ${on ? 'border-brand-green bg-brand-mint text-brand-green-dark font-semibold' : 'border-brand-line'}`}
                                        >
                                            {h}
                                        </button>
                                    );
                                })}
                            </div>
                        </fieldset>
                        <Swatches label="Ceiling" options={choices.ceilings} value={form.ceiling} onChange={(v) => set('ceiling', v)} />
                        <fieldset className="grid grid-cols-2 gap-2">
                            <legend className="mb-2 text-sm font-bold">Windows</legend>
                            <Pick label="Frames" options={choices.windows} value={form.window_type} onChange={(v) => set('window_type', v)} />
                            <Pick
                                label="On the windows"
                                options={choices.covers}
                                value={form.window_cover}
                                onChange={(v) => set('window_cover', v)}
                            />
                            <label className="text-sm">
                                <span className="text-brand-muted mb-1 block text-xs font-semibold">Size</span>
                                <input
                                    value={form.window_size ?? ''}
                                    onChange={(e) => set('window_size', e.target.value || null)}
                                    placeholder="Such as 2.4 × 1.5 m"
                                    maxLength={60}
                                    className="border-brand-line h-10 w-full rounded-lg border px-3"
                                />
                            </label>
                            <Pick
                                label="Locks"
                                options={['Yes', 'No']}
                                value={form.window_locks === null ? null : form.window_locks ? 'Yes' : 'No'}
                                onChange={(v) => set('window_locks', v === null ? null : v === 'Yes')}
                                own={false}
                            />
                        </fieldset>
                        <label className="text-sm">
                            <span className="mb-2 block font-bold">Storage</span>
                            <input
                                value={form.storage ?? ''}
                                onChange={(e) => set('storage', e.target.value || null)}
                                placeholder="Such as built-in robe, linen press"
                                maxLength={200}
                                className="border-brand-line h-10 w-full rounded-lg border px-3"
                            />
                        </label>
                        <fieldset>
                            <legend className="text-sm font-bold">Your own lines</legend>
                            <p className="text-brand-muted mb-2 text-xs">
                                Anything else, such as "Skirting: Oak, 120 mm". Up to {choices.maxExtras}.
                            </p>
                            <ul className="space-y-2">
                                {form.extras.map((e, i) => (
                                    <li key={i} className="flex gap-2">
                                        <input
                                            aria-label={`Line ${i + 1}, what`}
                                            value={e.name}
                                            onChange={(ev) =>
                                                set(
                                                    'extras',
                                                    form.extras.map((x, j) => (j === i ? { ...x, name: ev.target.value } : x)),
                                                )
                                            }
                                            placeholder="What"
                                            maxLength={60}
                                            className="border-brand-line h-10 w-2/5 rounded-lg border px-3 text-sm"
                                        />
                                        <input
                                            aria-label={`Line ${i + 1}, detail`}
                                            value={e.value}
                                            onChange={(ev) =>
                                                set(
                                                    'extras',
                                                    form.extras.map((x, j) => (j === i ? { ...x, value: ev.target.value } : x)),
                                                )
                                            }
                                            placeholder="Detail"
                                            maxLength={120}
                                            className="border-brand-line h-10 flex-1 rounded-lg border px-3 text-sm"
                                        />
                                        <button
                                            type="button"
                                            aria-label={`Remove line ${i + 1}`}
                                            onClick={() =>
                                                set(
                                                    'extras',
                                                    form.extras.filter((_, j) => j !== i),
                                                )
                                            }
                                            className="text-brand-muted px-1"
                                        >
                                            <X className="size-4" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                            {form.extras.length < choices.maxExtras && (
                                <button
                                    type="button"
                                    onClick={() => set('extras', [...form.extras.filter((x) => x.name.trim() !== ''), { name: '', value: '' }])}
                                    className="text-brand-green mt-2 flex items-center gap-1 text-sm font-semibold"
                                >
                                    <Plus className="size-4" aria-hidden /> Add a line
                                </button>
                            )}
                        </fieldset>
                        <label className="text-sm">
                            <span className="mb-2 block font-bold">Notes, only for you</span>
                            <textarea
                                value={form.notes ?? ''}
                                onChange={(e) => set('notes', e.target.value || null)}
                                rows={3}
                                maxLength={2000}
                                className="border-brand-line w-full rounded-lg border p-3"
                            />
                        </label>
                    </div>
                )}
            </section>

            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                <span className="text-brand-muted text-sm" role="status">
                    {state === 'saving'
                        ? 'Saving…'
                        : state === 'saved'
                          ? '✓ Saved'
                          : state === 'error'
                            ? 'Not saved: check the red note above'
                            : 'Saves by itself'}
                </span>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" className="rounded-full" onClick={() => router.post(`${base}/rooms/${room.id}/copy`)}>
                        <Copy /> Copy this room
                    </Button>
                    {place.prev !== null && (
                        <Button asChild variant="outline" className="rounded-full">
                            <Link href={`${base}/rooms/${place.prev}`}>
                                <ChevronLeft /> Room before
                            </Link>
                        </Button>
                    )}
                    {place.next !== null ? (
                        <Button asChild className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            <Link href={`${base}/rooms/${place.next}`}>
                                Next room <ChevronRight />
                            </Link>
                        </Button>
                    ) : (
                        <Button asChild className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            <Link href={base}>Back to the card</Link>
                        </Button>
                    )}
                </div>
            </div>
            <ThingDialog
                open={editing !== null}
                thing={editing === 'new' ? null : editing}
                roomId={room.id}
                base={base}
                names={choices.things ?? []}
                powers={choices.powerSources ?? []}
                onClose={() => setEditing(null)}
                prefill={prefill}
                note={note}
                onPin={
                    photos.length > 0
                        ? (t) => {
                              setEditing(null);
                              setPinFor(t);
                          }
                        : undefined
                }
            />
            <LabelReader open={reading} base={base} onClose={() => setReading(false)} onResult={fromLabel} />
        </BackOfficeShell>
    );
}

function Num({
    label,
    value,
    onChange,
    error,
    disabled = false,
}: {
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    disabled?: boolean;
}) {
    return (
        <label className="text-sm">
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <input
                inputMode="decimal"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                disabled={disabled}
                aria-invalid={error ? true : undefined}
                className="border-brand-line h-10 w-full rounded-lg border bg-white px-3 font-semibold disabled:opacity-50"
            />
            {error && <span className="text-brand-orange mt-1 block text-xs">{error}</span>}
        </label>
    );
}

function Pick({
    label,
    options,
    value,
    onChange,
    own = true,
}: {
    label: string;
    options: string[];
    value: string | null;
    onChange: (v: string | null) => void;
    own?: boolean;
}) {
    const [typing, setTyping] = useState(value !== null && !options.includes(value));
    const custom = typing;
    return (
        <label className="text-sm">
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <select
                value={custom ? '__own' : (value ?? '')}
                onChange={(e) => {
                    setTyping(e.target.value === '__own');
                    onChange(e.target.value === '' || e.target.value === '__own' ? null : e.target.value);
                }}
                className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
            >
                <option value="">Choose</option>
                {options.map((o) => (
                    <option key={o}>{o}</option>
                ))}
                {own && <option value="__own">Something else</option>}
            </select>
            {custom && (
                <input
                    value={value ?? ''}
                    onChange={(e) => onChange(e.target.value || null)}
                    placeholder="In your own words"
                    maxLength={60}
                    aria-label={`${label}, in your own words`}
                    className="border-brand-line mt-1 h-10 w-full rounded-lg border px-3"
                />
            )}
        </label>
    );
}
