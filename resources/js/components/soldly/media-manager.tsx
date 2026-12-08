import { AlertTriangle, ArrowLeft, ArrowRight, Check, Circle, FileText, ImagePlus, Sparkles, Star, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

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
}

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
    onChange: (media: MediaItem[], listing: unknown) => void;
}

const disclosure: Record<string, string> = {
    VIC: 'In Victoria, the vendor statement (Section 32) must be ready before you advertise.',
    NSW: 'In NSW, the contract of sale must be ready before you advertise.',
    QLD: 'In Queensland, the seller disclosure statement (Form 2) must be given to buyers before they sign.',
    ACT: 'In the ACT, the required documents (including building and pest reports) must be ready before you advertise.',
};

const button =
    'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-3 text-sm font-medium disabled:opacity-40';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Photos, floor plans, video, virtual tour and documents for a listing. */
export function MediaManager({ base, media, limits, docKinds, state, disabled, coach, onChange }: MediaManagerProps) {
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [docKind, setDocKind] = useState('disclosure');
    const [visibility, setVisibility] = useState('on_request');
    const photoInput = useRef<HTMLInputElement>(null);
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
        const json = await response.json();
        if (!response.ok) {
            const first = json.errors ? (Object.values(json.errors as Record<string, string[]>)[0]?.[0] ?? null) : null;
            throw new Error(first ?? json.message ?? 'Something went wrong. Please try again.');
        }
        onChange(json.media as MediaItem[], json.listing);
    };

    // While new photos are being coached, check back a few times for the room labels.
    const polls = useRef(0);
    const pending = coach?.pending ?? false;
    useEffect(() => {
        if (!pending || polls.current >= 10) {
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

    const run = async (label: string, task: () => Promise<void>) => {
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
            for (const file of Array.from(files ?? [])) {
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

            <section aria-labelledby="photos-title">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 id="photos-title" className="font-semibold">
                        Photos ({photos.length} of {limits.max_photos})
                    </h3>
                    <input
                        ref={photoInput}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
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
                    Landscape photos at least 1600 × 1200 pixels look best on the portals. The first photo is the cover. Location data is removed from
                    every photo, and photos are never changed.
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
                        <li key={p.id} className="border-brand-line overflow-hidden rounded-xl border bg-white">
                            <div className="relative">
                                {p.thumb && <img src={p.thumb} alt={p.caption ?? `Photo ${i + 1}`} className="aspect-[4/3] w-full object-cover" />}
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
                                <label className="flex items-center gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        disabled={disabled}
                                        checked={p.is_digitally_altered}
                                        onChange={(e) =>
                                            void run('Saving…', () => send(`/${p.id}`, 'PATCH', { is_digitally_altered: e.target.checked }))
                                        }
                                    />
                                    I changed or styled this photo (shows a "Digitally altered" label)
                                </label>
                                <div className="flex flex-wrap gap-1.5">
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
                {disclosure[state] && !docs.some((d) => d.doc_kind === 'disclosure') && (
                    <p className="bg-tone-orange-bg text-tone-orange-fg mb-3 rounded-xl p-3 text-sm">{disclosure[state]} Upload it here.</p>
                )}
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
                                · {docKinds[d.doc_kind ?? 'other']} · {d.visibility === 'private' ? 'approver only' : 'buyers who ask'}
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
