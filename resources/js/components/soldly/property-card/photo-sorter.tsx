import { router } from '@inertiajs/react';
import { Check, ImagePlus, Loader2, Sparkles, Tag } from 'lucide-react';
import { useRef, useState } from 'react';

export interface WaitingPhoto {
    id: string;
    thumb: string;
    room: string | null;
    caption: string | null;
    note: string | null;
    label: boolean;
    appliance: string | null;
    sorted: boolean;
    /** Sprint 76.3: who sent it by link, such as "Sam Lee (photographer)". */
    from?: string | null;
}

type Row = { room: string; caption: string; note: string };

const BATCH = 8;

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * "Add all your photos" (Sprint 76.1, minutes of 2 Jan 2027): drop every photo of the home at once. The AI suggests each
 * one's room, a caption and a note, and spots appliance labels; the owner checks and puts them in their rooms in one tap.
 */
export function PhotoSorter({
    base,
    rooms,
    roomKinds,
    waiting,
    ai,
}: {
    base: string;
    rooms: { id: number; label: string }[];
    roomKinds: string[];
    waiting: WaitingPhoto[];
    ai: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<{ done: number; of: number } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [over, setOver] = useState(false);
    const [rows, setRows] = useState<Record<string, Row>>({});
    const row = (p: WaitingPhoto): Row => rows[p.id] ?? { room: p.room ?? '', caption: p.caption ?? '', note: p.note ?? '' };
    const set = (p: WaitingPhoto, patch: Partial<Row>) => setRows((r) => ({ ...r, [p.id]: { ...row(p), ...patch } }));

    const upload = async (files: File[]) => {
        const photos = files.filter((f) => f.type.startsWith('image/'));
        if (photos.length === 0) {
            return;
        }
        setError(null);
        setProgress({ done: 0, of: photos.length });
        for (let i = 0; i < photos.length; i += BATCH) {
            const data = new FormData();
            photos.slice(i, i + BATCH).forEach((f) => data.append('photos[]', f));
            try {
                const response = await fetch(`${base}/photos/bulk`, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });
                if (!response.ok) {
                    const json = await response.json().catch(() => ({}));
                    setError(json.errors?.photos?.[0] ?? json.message ?? 'Some photos could not be added. Please try again.');
                    break;
                }
            } catch {
                setError('Could not upload the photos. Check your connection and try again.');
                break;
            }
            setProgress({ done: Math.min(i + BATCH, photos.length), of: photos.length });
        }
        setProgress(null);
        router.reload({ only: ['waiting', 'rooms', 'card', 'progress'] });
    };

    const missing = waiting.filter((p) => row(p).room === '').length;
    const place = () =>
        router.post(
            `${base}/photos/place`,
            { items: waiting.map((p) => ({ file: p.id, room: row(p).room, caption: row(p).caption || null, note: row(p).note || null })) },
            { preserveScroll: true, onSuccess: () => setRows({}) },
        );

    return (
        <section aria-labelledby="sorter-title" className="border-brand-line mt-6 rounded-2xl border bg-white p-4 sm:p-5">
            <div
                className={`rounded-xl border-2 border-dashed p-4 text-center transition-colors ${over ? 'border-brand-green bg-brand-mint/40' : 'border-brand-line'}`}
                onDragOver={(e) => {
                    e.preventDefault();
                    setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setOver(false);
                    void upload(Array.from(e.dataTransfer.files));
                }}
            >
                <h2 id="sorter-title" className="flex items-center justify-center gap-2 text-lg font-bold">
                    <Sparkles className="size-5" aria-hidden="true" /> Add all your photos at once
                </h2>
                <p className="text-brand-muted mx-auto mt-1 max-w-xl text-sm">
                    {ai
                        ? 'Drop them here or choose them. AI puts each one in its room, writes a caption and notes what it can see, and spots appliance labels. You check it before anything moves.'
                        : 'Drop them here or choose them, then choose the room for each one.'}
                </p>
                <input
                    ref={input}
                    type="file"
                    accept="image/*"
                    multiple
                    className="sr-only"
                    aria-label="Choose all your photos"
                    onChange={(e) => {
                        void upload(Array.from(e.target.files ?? []));
                        e.target.value = '';
                    }}
                />
                <button
                    type="button"
                    className="bg-brand-green hover:bg-brand-green-dark mt-3 inline-flex min-h-11 items-center gap-2 rounded-full px-5 font-semibold text-white disabled:opacity-50"
                    disabled={progress !== null}
                    onClick={() => input.current?.click()}
                >
                    <ImagePlus className="size-4" aria-hidden="true" /> Choose photos
                </button>
            </div>

            <div role="status" aria-live="polite" className="mt-3 empty:hidden">
                {progress && (
                    <div>
                        <p className="flex items-center gap-2 text-sm font-semibold">
                            <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" />
                            {ai ? 'Sorting your photos' : 'Adding your photos'}: {progress.done} of {progress.of} done
                        </p>
                        <div className="bg-brand-line mt-2 h-2 overflow-hidden rounded-full">
                            <div
                                className="bg-brand-green h-full rounded-full transition-[width] duration-500"
                                style={{ width: `${Math.max(4, (progress.done / progress.of) * 100)}%` }}
                            />
                        </div>
                        {ai && <p className="text-brand-muted mt-1 text-xs">About 30 seconds to a minute for every 8 photos.</p>}
                    </div>
                )}
                {error && <p className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">{error}</p>}
            </div>

            {waiting.length > 0 && (
                <div className="mt-5">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 className="font-bold">
                            Check where they go ({waiting.length} {waiting.length === 1 ? 'photo' : 'photos'})
                        </h3>
                        {ai && <p className="text-brand-muted text-sm">AI chose the rooms. Change any you like.</p>}
                    </div>
                    <ul className="mt-3 space-y-3">
                        {waiting.map((p, i) => {
                            const r = row(p);
                            return (
                                <li
                                    key={p.id}
                                    className={`grid gap-3 rounded-xl border p-3 sm:grid-cols-[8rem_1fr] ${r.room === '' ? 'border-tone-orange-fg' : 'border-brand-line'}`}
                                >
                                    <img
                                        src={p.thumb}
                                        alt={r.caption || `Photo ${i + 1}`}
                                        className="aspect-[4/3] w-full rounded-lg object-cover sm:w-32"
                                    />
                                    <div className="grid gap-2">
                                        {p.from && <p className="text-brand-muted text-xs font-semibold">From {p.from}</p>}
                                        <label className="grid gap-1 text-sm">
                                            <span className="font-semibold">Room</span>
                                            <select
                                                className="border-brand-line min-h-11 rounded-lg border bg-white px-2"
                                                value={r.room}
                                                aria-label={`Room for photo ${i + 1}`}
                                                onChange={(e) => set(p, { room: e.target.value })}
                                            >
                                                <option value="">Choose a room</option>
                                                <optgroup label="Your rooms">
                                                    {rooms.map((room) => (
                                                        <option key={room.id} value={String(room.id)}>
                                                            {room.label}
                                                        </option>
                                                    ))}
                                                </optgroup>
                                                <optgroup label="Add a new room">
                                                    {roomKinds.map((k) => (
                                                        <option key={k} value={`new:${k}`}>
                                                            New: {k}
                                                        </option>
                                                    ))}
                                                </optgroup>
                                                <option value="remove">Don&apos;t keep this photo</option>
                                            </select>
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            <span className="font-semibold">Caption</span>
                                            <input
                                                className="border-brand-line min-h-11 rounded-lg border px-3"
                                                maxLength={80}
                                                value={r.caption}
                                                aria-label={`Caption for photo ${i + 1}`}
                                                onChange={(e) => set(p, { caption: e.target.value })}
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            <span className="font-semibold">Notes</span>
                                            <textarea
                                                className="border-brand-line min-h-16 rounded-lg border px-3 py-2"
                                                maxLength={240}
                                                value={r.note}
                                                aria-label={`Notes for photo ${i + 1}`}
                                                onChange={(e) => set(p, { note: e.target.value })}
                                            />
                                        </label>
                                        {p.label && (
                                            <p className="bg-tone-blue-bg text-tone-blue-fg flex items-start gap-2 rounded-lg p-2 text-sm">
                                                <Tag className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                                                This looks like {p.appliance ? `the ${p.appliance.toLowerCase()}'s` : 'an appliance'} label. After you
                                                put it in its room, add the appliance there with &quot;Read a label&quot; to keep its model and
                                                warranty.
                                            </p>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                    <div className="mt-4 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            className="bg-brand-green hover:bg-brand-green-dark inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white disabled:opacity-50"
                            disabled={missing > 0}
                            onClick={place}
                        >
                            <Check className="size-5" aria-hidden="true" /> Put them in their rooms
                        </button>
                        {missing > 0 && (
                            <p className="text-tone-orange-fg text-sm">
                                Choose a room for {missing} {missing === 1 ? 'photo' : 'photos'} first.
                            </p>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}
