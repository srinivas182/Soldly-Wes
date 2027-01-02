import { AlertTriangle, ArrowLeft, ArrowRight, Check, Circle, FileText, GripVertical, ImagePlus, Sparkles, Star, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { PhotoCropper, asJpeg, imageSize, judgePhoto, type CropRequest } from '@/components/soldly/photo-cropper';

export interface MediaItem {
    id: number;
    type: 'photo' | 'floor_plan' | 'document' | 'video' | 'virtual_tour';
    position: number;
    url: string | null;
    thumb: string | null;
    caption: string | null;
    is_hero: boolean;
    is_digitally_altered: boolean;
    checks: { key: string; message: string }[];
    width: number | null;
    height: number | null;
    name: string | null;
    visibility: string | null;
    doc_kind: string | null;
    room?: string | null;
    room_guessed?: boolean;
    coached?: boolean;
    /** AI enhancement (Sprint 44.1). */
    enhance?: {
        status: 'queued' | 'processing' | 'done' | 'failed';
        mode: 'touch' | 'change' | null;
        error: string | null;
        original: string | null;
    } | null;
}

/** What enhancing costs for this listing (null when it isn't switched on). */
export type EnhanceAllowance = { kind: 'credits'; per_photo: number; left: number } | { kind: 'package'; included: number; left: number } | null;

/** Photo coaching from the server (PhotoCoach::summary). */
export interface PhotoCoachSummary {
    rooms: Record<string, string>;
    shots: { room: string; label: string; done: boolean }[];
    missing: string[];
    recommended: number[];
    reorder: boolean;
    cover: number | null;
    pending: boolean;
}

interface MediaManagerProps {
    base: string;
    media: MediaItem[];
    limits: { max_photos: number; max_floor_plans: number; max_documents: number; max_upload_kb: number };
    docKinds: Record<string, string>;
    state: string;
    disabled: boolean;
    coach?: PhotoCoachSummary;
    enhance?: EnhanceAllowance;
    onChange: (media: MediaItem[], listing: unknown) => void;
}

const button =
    'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-3 text-sm font-medium disabled:opacity-40';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Photos, floor plans, video, virtual tour and documents for a listing. */
export function MediaManager({ base, media, limits, docKinds, state, disabled, coach, enhance = null, onChange }: MediaManagerProps) {
    const [showOriginal, setShowOriginal] = useState<number | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [docKind, setDocKind] = useState('building_report');
    const [visibility, setVisibility] = useState('on_request');
    const photoInput = useRef<HTMLInputElement>(null);
    // Sprint 51.3: the crop tool, waiting for a choice about one photo.
    const [cropping, setCropping] = useState<(CropRequest & { decide: (choice: Blob | 'keep' | 'skip') => void }) | null>(null);
    const [refused, setRefused] = useState<string[]>([]);
    const askCrop = (request: CropRequest) =>
        new Promise<Blob | 'keep' | 'skip'>((resolve) =>
            setCropping({
                ...request,
                decide: (choice) => {
                    setCropping(null);
                    resolve(choice);
                },
            }),
        );

    /** Checks a photo in the browser first: too small is refused; the wrong shape opens the crop tool. */
    const prepare = async (file: File): Promise<File | null> => {
        let size: { width: number; height: number; url: string };
        try {
            size = await imageSize(file);
        } catch {
            return file; // the server says what is wrong with it
        }
        try {
            const verdict = judgePhoto(size.width, size.height);
            if (verdict.kind === 'too_small') {
                setRefused((r) => [...r, `${file.name} ${verdict.message}`]);
                return null;
            }
            if (verdict.kind === 'crop') {
                const choice = await askCrop({ name: file.name, url: size.url, width: size.width, height: size.height, reason: verdict.reason });
                if (choice === 'skip') return null;
                if (choice === 'keep') return await asJpeg(file, size.url, size.width, size.height);
                return new File([choice], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
            }
            return await asJpeg(file, size.url, size.width, size.height);
        } finally {
            URL.revokeObjectURL(size.url);
        }
    };

    /** "Crop to 4:3" on a photo already uploaded: the cropped photo takes its place. */
    const recrop = (p: MediaItem, index: number) =>
        run('Opening the photo…', async () => {
            if (!p.url) return;
            const blob = await (await fetch(p.url)).blob();
            const size = await imageSize(blob);
            try {
                const choice = await askCrop({
                    name: `photo ${index + 1}`,
                    url: size.url,
                    width: size.width,
                    height: size.height,
                    reason: 'Crop it to the 4:3 shape the portals use.',
                });
                if (choice === 'keep' || choice === 'skip') return;
                const before = new Set(media.map((m) => m.id));
                const data = new FormData();
                data.append('type', 'photo');
                data.append('file', new File([choice], `photo-${index + 1}.jpg`, { type: 'image/jpeg' }));
                const added = await sendFor(data);
                const fresh = added.find((m) => m.type === 'photo' && !before.has(m.id));
                if (!fresh) return;
                await send(`/${p.id}`, 'DELETE');
                const ids = added
                    .filter((m) => m.type === 'photo' && m.id !== p.id && m.id !== fresh.id)
                    .sort((a, b) => a.position - b.position)
                    .map((m) => m.id);
                ids.splice(index, 0, fresh.id);
                await send('/order', 'PUT', { type: 'photo', ids });
            } finally {
                URL.revokeObjectURL(size.url);
            }
        });
    const planInput = useRef<HTMLInputElement>(null);
    const docInput = useRef<HTMLInputElement>(null);

    const photos = media.filter((m) => m.type === 'photo').sort((a, b) => a.position - b.position);
    const plans = media.filter((m) => m.type === 'floor_plan');
    const docs = media.filter((m) => m.type === 'document');
    const video = media.find((m) => m.type === 'video');
    const tour = media.find((m) => m.type === 'virtual_tour');

    const send = async (path: string, method: string, body?: FormData | object) => {
        const response = await fetch(`${base}/media${path}`, {
            method,
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                ...(body instanceof FormData || body === undefined ? {} : { 'Content-Type': 'application/json' }),
            },
            body: body instanceof FormData ? body : body === undefined ? undefined : JSON.stringify(body),
        });
        if ([401, 409, 419].includes(response.status)) {
            // Open from before a sign-in timed out or a release (OVER-02, 19 Dec 2026).
            throw new Error('This page is out of date. Refresh the page (Ctrl+Shift+R), then try again.');
        }
        const json = await response.json();
        if (!response.ok) {
            const first = json.errors ? (Object.values(json.errors as Record<string, string[]>)[0]?.[0] ?? null) : null;
            throw new Error(first ?? json.message ?? 'Something went wrong. Please try again.');
        }
        onChange(json.media as MediaItem[], json.listing);
        return json.media as MediaItem[];
    };
    const sendFor = (data: FormData) => send('', 'POST', data);

    // While new photos are being coached, check back a few times for the room labels.
    const polls = useRef(0);
    const enhancing = media.some((m) => m.enhance?.status === 'queued' || m.enhance?.status === 'processing');
    const pending = (coach?.pending ?? false) || enhancing;
    useEffect(() => {
        if (!pending || polls.current >= (enhancing ? 90 : 10)) {
            return;
        }
        const timer = setTimeout(() => {
            polls.current += 1;
            void send('', 'GET').catch(() => undefined);
        }, 4000);
        return () => clearTimeout(timer);
        // send is recreated each render; the media list is what should restart the timer
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pending, media]);

    const run = async (label: string, task: () => Promise<unknown>) => {
        setBusy(label);
        setError(null);
        try {
            await task();
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(null);
        }
    };

    const upload = (type: 'photo' | 'floor_plan' | 'document', files: FileList | null) =>
        run(`Uploading ${files?.length ?? 0} file${files?.length === 1 ? '' : 's'}…`, async () => {
            setRefused([]);
            for (const picked of Array.from(files ?? [])) {
                const file = type === 'photo' ? await prepare(picked) : picked;
                if (file === null) continue;
                if (file.size > limits.max_upload_kb * 1024) {
                    throw new Error(`${file.name} is over ${Math.round(limits.max_upload_kb / 1024)} MB.`);
                }
                const data = new FormData();
                data.append('type', type);
                data.append('file', file);
                if (type === 'document') {
                    data.append('doc_kind', docKind);
                    data.append('visibility', visibility);
                }
                await send('', 'POST', data);
            }
        });

    const move = (index: number, to: number) => {
        const ids = photos.map((p) => p.id);
        const [moved] = ids.splice(index, 1);
        ids.splice(to, 0, moved);
        void run('Saving order…', () => send('/order', 'PUT', { type: 'photo', ids }));
    };

    // Minutes of 2 Jan 2027 (Sprint 75.1): drag photos into place. A mouse drags the photo itself; on a touch screen
    // the grip handle is dragged, so the page still scrolls when a finger swipes across the photos. The arrow
    // buttons stay for keyboards and screen readers.
    const [drag, setDrag] = useState<{ from: number; over: number } | null>(null);
    const dragStart = useRef<{ from: number; x: number; y: number; active: boolean } | null>(null);
    const overAt = (x: number, y: number): number | null => {
        const el = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-photo-index]');
        return el ? Number(el.dataset.photoIndex) : null;
    };
    const dragHandlers = (i: number, handle: boolean) => ({
        onPointerDown: (e: React.PointerEvent<HTMLElement>) => {
            if (disabled || busy !== null || photos.length < 2 || (!handle && e.pointerType !== 'mouse') || e.button !== 0) {
                return;
            }
            dragStart.current = { from: i, x: e.clientX, y: e.clientY, active: handle };
            e.currentTarget.setPointerCapture?.(e.pointerId);
            if (handle) {
                setDrag({ from: i, over: i });
            }
        },
        onPointerMove: (e: React.PointerEvent<HTMLElement>) => {
            const start = dragStart.current;
            if (!start) {
                return;
            }
            if (!start.active && Math.hypot(e.clientX - start.x, e.clientY - start.y) > 6) {
                start.active = true;
            }
            if (start.active) {
                e.preventDefault();
                setDrag({ from: start.from, over: overAt(e.clientX, e.clientY) ?? start.from });
            }
        },
        onPointerUp: (e: React.PointerEvent<HTMLElement>) => {
            const start = dragStart.current;
            dragStart.current = null;
            if (start?.active) {
                const to = overAt(e.clientX, e.clientY) ?? start.from;
                if (to !== start.from) {
                    move(start.from, to);
                }
            }
            setDrag(null);
        },
        onPointerCancel: () => {
            dragStart.current = null;
            setDrag(null);
        },
    });

    const saveLink = (type: 'video' | 'virtual_tour', url: string) => {
        if (url.trim() !== '') {
            void run('Saving link…', () => send('/links', 'POST', { type, url: url.trim() }));
        }
    };

    return (
        <div className="space-y-8">
            <p role="status" aria-live="polite" className="text-sm">
                {busy}
            </p>
            {error && (
                <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                    {error}
                </p>
            )}
            {refused.length > 0 && (
                <div role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                    <p className="font-semibold">Not added:</p>
                    <ul className="mt-1 list-disc pl-5">
                        {refused.map((r) => (
                            <li key={r}>{r}</li>
                        ))}
                    </ul>
                </div>
            )}
            {cropping && (
                <PhotoCropper
                    request={cropping}
                    onCrop={(blob) => cropping.decide(blob)}
                    onKeep={() => cropping.decide('keep')}
                    onSkip={() => cropping.decide('skip')}
                />
            )}

            <section aria-labelledby="photos-title">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 id="photos-title" className="font-semibold">
                        Photos ({photos.length} of {limits.max_photos})
                    </h3>
                    <input
                        ref={photoInput}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/avif"
                        multiple
                        className="sr-only"
                        aria-label="Choose photos to upload"
                        onChange={(e) => {
                            void upload('photo', e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <button type="button" className={button} disabled={disabled || busy !== null} onClick={() => photoInput.current?.click()}>
                        <ImagePlus className="size-4" aria-hidden="true" /> Add photos
                    </button>
                </div>
                <p className="text-brand-muted mb-3 text-sm">
                    Landscape photos at least 1600 × 1200 pixels look best on the portals. The first photo is the cover: drag photos into the order
                    you want. Location data is removed from every photo, and photos are never changed.
                </p>
                {coach && photos.length > 0 && (
                    <div className="border-brand-line mb-4 space-y-3 rounded-xl border bg-white p-4" aria-labelledby="coach-title">
                        <h4 id="coach-title" className="flex items-center gap-1.5 text-sm font-semibold">
                            <Sparkles className="size-4" aria-hidden="true" /> Photo coach
                        </h4>
                        {coach.pending && <p className="text-brand-muted text-sm">Checking your photos…</p>}
                        {coach.shots.length > 0 && (
                            <ul className="flex flex-wrap gap-2 text-sm" aria-label="Photos buyers expect">
                                {coach.shots.map((shot) => (
                                    <li
                                        key={shot.room}
                                        className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 ${shot.done ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-tone-orange-bg text-tone-orange-fg'}`}
                                    >
                                        {shot.done ? (
                                            <Check className="size-3.5" aria-hidden="true" />
                                        ) : (
                                            <Circle className="size-3.5" aria-hidden="true" />
                                        )}
                                        {shot.label}
                                        <span className="sr-only">{shot.done ? ': done' : ': still needed'}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {coach.missing.length > 0 && <p className="text-sm">Buyers expect a photo of {coach.missing.join(', ')}.</p>}
                        {coach.reorder && (
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-sm">
                                    A better order: the best photo first, then living areas, kitchen, bathroom, bedrooms and outside.
                                </p>
                                <button
                                    type="button"
                                    className={button}
                                    disabled={disabled || busy !== null}
                                    onClick={() => void run('Reordering…', () => send('/recommended-order', 'POST'))}
                                >
                                    Use the recommended order
                                </button>
                            </div>
                        )}
                    </div>
                )}
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {photos.map((p, i) => (
                        <li
                            key={p.id}
                            data-photo-index={i}
                            className={`overflow-hidden rounded-xl border bg-white ${
                                drag && drag.from === i
                                    ? 'border-brand-line opacity-40'
                                    : drag && drag.over === i
                                      ? 'border-brand-ink ring-brand-ink ring-2'
                                      : 'border-brand-line'
                            }`}
                        >
                            <div
                                className={`relative select-none ${photos.length > 1 && !disabled ? 'cursor-grab' : ''}`}
                                {...dragHandlers(i, false)}
                                onDragStart={(e) => e.preventDefault()}
                            >
                                {p.thumb && (
                                    <img
                                        src={showOriginal === p.id && p.enhance?.original ? p.enhance.original : p.thumb}
                                        alt={p.caption ?? `Photo ${i + 1}`}
                                        draggable={false}
                                        className="aspect-[4/3] w-full object-cover"
                                    />
                                )}
                                {(p.enhance?.status === 'queued' || p.enhance?.status === 'processing') && (
                                    <span
                                        className="absolute inset-x-2 bottom-2 rounded-full bg-white/90 px-2 py-0.5 text-center text-xs font-semibold"
                                        role="status"
                                    >
                                        Enhancing…
                                    </span>
                                )}
                                {p.is_hero && (
                                    <span className="bg-brand-ink absolute top-2 left-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold text-white">
                                        <Star className="size-3" aria-hidden="true" /> Cover
                                    </span>
                                )}
                                {coach?.cover === p.id && !p.is_hero && (
                                    <span className="bg-brand-green absolute bottom-2 left-2 rounded-full px-2 py-0.5 text-xs font-semibold text-white">
                                        Suggested cover
                                    </span>
                                )}
                                {p.is_digitally_altered && (
                                    <span className="absolute top-2 right-2 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold">
                                        Digitally altered
                                    </span>
                                )}
                            </div>
                            <div className="space-y-2 p-3">
                                {p.checks.map((c) => (
                                    <p key={c.key} className="text-tone-orange-fg flex gap-1.5 text-xs">
                                        <AlertTriangle className="size-3.5 shrink-0" aria-hidden="true" /> {c.message}
                                    </p>
                                ))}
                                {p.checks.some((c) => c.key === 'portrait' || c.key === 'ratio') && !disabled && (
                                    <button type="button" className={button} disabled={busy !== null} onClick={() => void recrop(p, i)}>
                                        Fix: crop to 4:3
                                    </button>
                                )}
                                {coach && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <span className="shrink-0">Room</span>
                                        <select
                                            className="border-brand-line w-full rounded-lg border bg-white px-2 py-1.5 text-sm"
                                            value={p.room ?? ''}
                                            disabled={disabled}
                                            aria-label={`Room shown in photo ${i + 1}`}
                                            onChange={(e) => void run('Saving…', () => send(`/${p.id}`, 'PATCH', { room: e.target.value || null }))}
                                        >
                                            <option value="">{p.coached === false && coach.pending ? 'Checking…' : 'Not set'}</option>
                                            {Object.entries(coach.rooms).map(([key, label]) => (
                                                <option key={key} value={key}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <label className="block text-sm">
                                    <span className="sr-only">Caption for photo {i + 1}</span>
                                    <input
                                        className="border-brand-line w-full rounded-lg border px-2 py-1.5 text-sm"
                                        placeholder="Caption (optional)"
                                        defaultValue={p.caption ?? ''}
                                        disabled={disabled}
                                        maxLength={120}
                                        onBlur={(e) => {
                                            if (e.target.value !== (p.caption ?? '')) {
                                                void run('Saving…', () => send(`/${p.id}`, 'PATCH', { caption: e.target.value }));
                                            }
                                        }}
                                    />
                                </label>
                                {enhance && (
                                    <EnhanceControls
                                        item={p}
                                        index={i}
                                        allowance={enhance}
                                        disabled={disabled || busy !== null}
                                        showingOriginal={showOriginal === p.id}
                                        onCompare={() => setShowOriginal(showOriginal === p.id ? null : p.id)}
                                        onEnhance={(mode) => void run('Starting…', () => send(`/${p.id}/enhance`, 'POST', { mode }))}
                                        onOriginal={() => void run('Saving…', () => send(`/${p.id}/original`, 'POST'))}
                                    />
                                )}
                                <label className="flex items-center gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        disabled={disabled || (p.enhance?.status === 'done' && p.enhance.mode === 'change')}
                                        checked={p.is_digitally_altered}
                                        onChange={(e) =>
                                            void run('Saving…', () => send(`/${p.id}`, 'PATCH', { is_digitally_altered: e.target.checked }))
                                        }
                                    />
                                    I changed or styled this photo (shows a "Digitally altered" label)
                                </label>
                                <div className="flex flex-wrap gap-1.5">
                                    {photos.length > 1 && (
                                        <span
                                            role="img"
                                            aria-label={`Drag to move photo ${i + 1}`}
                                            title="Drag to move"
                                            className={`${button} cursor-grab touch-none`}
                                            {...dragHandlers(i, true)}
                                        >
                                            <GripVertical className="size-4" aria-hidden="true" />
                                        </span>
                                    )}
                                    <button
                                        type="button"
                                        className={button}
                                        disabled={disabled || i === 0}
                                        onClick={() => move(i, i - 1)}
                                        aria-label={`Move photo ${i + 1} earlier`}
                                    >
                                        <ArrowLeft className="size-4" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        className={button}
                                        disabled={disabled || i === photos.length - 1}
                                        onClick={() => move(i, i + 1)}
                                        aria-label={`Move photo ${i + 1} later`}
                                    >
                                        <ArrowRight className="size-4" aria-hidden="true" />
                                    </button>
                                    {!p.is_hero && (
                                        <button
                                            type="button"
                                            className={button}
                                            disabled={disabled}
                                            onClick={() => move(i, 0)}
                                            aria-label={`Make photo ${i + 1} the cover`}
                                        >
                                            Make cover
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className={button}
                                        disabled={disabled}
                                        onClick={() => void run('Removing…', () => send(`/${p.id}`, 'DELETE'))}
                                        aria-label={`Remove photo ${i + 1}`}
                                    >
                                        <Trash2 className="size-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-labelledby="plans-title">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 id="plans-title" className="font-semibold">
                        Floor plans ({plans.length} of {limits.max_floor_plans})
                    </h3>
                    <input
                        ref={planInput}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        className="sr-only"
                        aria-label="Choose a floor plan to upload"
                        onChange={(e) => {
                            void upload('floor_plan', e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <button type="button" className={button} disabled={disabled || busy !== null} onClick={() => planInput.current?.click()}>
                        Add a floor plan
                    </button>
                </div>
                <ul className="space-y-2">
                    {plans.map((p, i) => (
                        <li key={p.id} className="flex items-center justify-between gap-3 text-sm">
                            <a href={p.url ?? '#'} target="_blank" rel="noreferrer" className="underline">
                                {p.name ?? `Floor plan ${i + 1}`}
                            </a>
                            <button
                                type="button"
                                className={button}
                                disabled={disabled}
                                onClick={() => void run('Removing…', () => send(`/${p.id}`, 'DELETE'))}
                            >
                                Remove<span className="sr-only"> {p.name ?? `floor plan ${i + 1}`}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-labelledby="links-title" className="grid gap-4 sm:grid-cols-2">
                <h3 id="links-title" className="font-semibold sm:col-span-2">
                    Video and virtual tour
                </h3>
                {(
                    [
                        ['video', 'YouTube or Vimeo link', video],
                        ['virtual_tour', 'Virtual tour link', tour],
                    ] as const
                ).map(([type, label, item]) => (
                    <label key={type} className="block text-sm font-medium">
                        {label}
                        <input
                            type="url"
                            className="border-brand-line mt-1.5 block w-full rounded-xl border px-4 py-2.5 font-normal"
                            defaultValue={item?.url ?? ''}
                            placeholder="https://"
                            disabled={disabled}
                            onBlur={(e) => {
                                if (e.target.value !== (item?.url ?? '')) {
                                    saveLink(type, e.target.value);
                                }
                            }}
                        />
                    </label>
                ))}
            </section>

            <section aria-labelledby="docs-title">
                <h3 id="docs-title" className="mb-2 font-semibold">
                    Documents ({docs.length} of {limits.max_documents})
                </h3>
                <p className="text-brand-muted mb-3 text-sm">
                    Contracts, disclosure statements ({state}) and certificates go in{' '}
                    <a href={`${base}/legal`} className="text-brand-green-dark font-medium underline">
                        Legal and documents
                    </a>
                    , where SoldSolo checks what your state needs and records which buyers received them.
                </p>
                <div className="mb-3 flex flex-wrap items-end gap-3">
                    <label className="text-sm font-medium">
                        Document
                        <select
                            className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-2"
                            value={docKind}
                            onChange={(e) => setDocKind(e.target.value)}
                        >
                            {Object.entries(docKinds).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                    </label>
                    {docKind === 'price_guide' ? (
                        <p className="text-brand-muted max-w-xs text-sm">
                            A PDF. Buyers open it from a link beside the price on the listing page, and can download it.
                        </p>
                    ) : (
                        <label className="text-sm font-medium">
                            Who can see it
                            <select
                                className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-2"
                                value={visibility}
                                onChange={(e) => setVisibility(e.target.value)}
                            >
                                <option value="on_request">Buyers who ask for it</option>
                                <option value="private">Only the approver</option>
                            </select>
                        </label>
                    )}
                    <input
                        ref={docInput}
                        type="file"
                        accept="application/pdf,image/jpeg,image/png,.docx"
                        className="sr-only"
                        aria-label="Choose a document to upload"
                        onChange={(e) => {
                            void upload('document', e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <button type="button" className={button} disabled={disabled || busy !== null} onClick={() => docInput.current?.click()}>
                        <FileText className="size-4" aria-hidden="true" /> Upload document
                    </button>
                </div>
                <ul className="space-y-2">
                    {docs.map((d) => (
                        <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <span>
                                <a href={d.url ?? '#'} target="_blank" rel="noreferrer" className="underline">
                                    {d.name ?? 'Document'}
                                </a>{' '}
                                · {docKinds[d.doc_kind ?? 'other']} ·{' '}
                                {d.doc_kind === 'price_guide'
                                    ? 'shown to everyone on the listing page'
                                    : d.visibility === 'private'
                                      ? 'approver only'
                                      : 'buyers who ask'}
                            </span>
                            <button
                                type="button"
                                className={button}
                                disabled={disabled}
                                onClick={() => void run('Removing…', () => send(`/${d.id}`, 'DELETE'))}
                            >
                                Remove<span className="sr-only"> {d.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

/** Enhance one photo: touch-ups (no label) or a clear sky (labelled), compare, and go back to the original (Sprint 44.1). */
function EnhanceControls({
    item,
    index,
    allowance,
    disabled,
    showingOriginal,
    onCompare,
    onEnhance,
    onOriginal,
}: {
    item: MediaItem;
    index: number;
    allowance: NonNullable<EnhanceAllowance>;
    disabled: boolean;
    showingOriginal: boolean;
    onCompare: () => void;
    onEnhance: (mode: 'touch' | 'change') => void;
    onOriginal: () => void;
}) {
    const working = item.enhance?.status === 'queued' || item.enhance?.status === 'processing';
    const done = item.enhance?.status === 'done';
    const cost =
        allowance.kind === 'credits' ? `${allowance.per_photo} AI credits` : `${allowance.left} of ${allowance.included} left in your package`;
    const none = allowance.left < (allowance.kind === 'credits' ? allowance.per_photo : 1);

    if (done) {
        return (
            <div className="space-y-1.5 text-xs">
                <p className="text-tone-green-fg flex items-center gap-1">
                    <Sparkles className="size-3.5" aria-hidden="true" />
                    {item.enhance?.mode === 'change' ? 'Enhanced with a clear sky (labelled)' : 'Enhanced (light, colour, straight lines)'}
                </p>
                <div className="flex flex-wrap gap-1.5">
                    {item.enhance?.original && (
                        <button type="button" className={button} onClick={onCompare} aria-pressed={showingOriginal}>
                            {showingOriginal ? 'Show enhanced' : 'Compare with original'}
                        </button>
                    )}
                    <button type="button" className={button} disabled={disabled} onClick={onOriginal}>
                        Use original
                    </button>
                </div>
            </div>
        );
    }

    return (
        <details className="text-xs">
            <summary className="cursor-pointer font-medium">
                <Sparkles className="mr-1 inline size-3.5" aria-hidden="true" />
                Enhance with AI {working ? '(working…)' : ''}
            </summary>
            {item.enhance?.status === 'failed' && (
                <p className="text-tone-orange-fg mt-1">{item.enhance.error ?? 'Enhancement failed.'} Nothing was changed.</p>
            )}
            <p className="text-brand-muted mt-1">Uses {cost}. The original is always kept.</p>
            <div className="mt-1.5 flex flex-wrap gap-1.5">
                <button
                    type="button"
                    className={button}
                    disabled={disabled || working || none}
                    onClick={() => onEnhance('touch')}
                    aria-label={`Touch up photo ${index + 1}: light, colour and straight lines`}
                >
                    Touch up
                </button>
                <button
                    type="button"
                    className={button}
                    disabled={disabled || working || none}
                    onClick={() => onEnhance('change')}
                    aria-label={`Touch up photo ${index + 1} and add a clear sky (labelled Digitally altered)`}
                >
                    Touch up + clear sky
                </button>
            </div>
            <p className="text-brand-muted mt-1">A new sky changes what buyers see, so the photo is labelled “Digitally altered”.</p>
            {none && (
                <p className="text-tone-orange-fg mt-1">
                    {allowance.kind === 'credits' ? 'Not enough AI credits left.' : 'No enhanced photos left in your package.'}
                </p>
            )}
        </details>
    );
}
