import { ArrowDown, ArrowUp, Download } from 'lucide-react';
import { useState } from 'react';

/** One shape of the listing video (Sprint 46.2). */
export interface ReelShape {
    shape: 'vertical' | 'square' | 'landscape';
    label: string;
    size: string;
    video: string | null;
    download: string | null;
}

export interface ReelChoices {
    photo_ids: number[];
    length: number;
    music: number | null;
    qr: boolean;
}

export interface ReelOptions {
    photos: { id: number; thumb: string; altered: boolean }[];
    lengths: { seconds: number; photos: number }[];
    tracks: { id: number; label: string }[];
    qr_available: boolean;
}

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Downloads for every shape that is ready. */
export function ReelDownloads({ shapes }: { shapes: ReelShape[] }) {
    const ready = shapes.filter((s) => s.download !== null);
    if (ready.length === 0) {
        return null;
    }

    return (
        <ul className="space-y-2 text-sm">
            {ready.map((s) => (
                <li key={s.shape}>
                    <a href={s.download ?? undefined} className="text-brand-green inline-flex items-center gap-2 font-medium underline">
                        <Download className="size-4" aria-hidden="true" /> {s.label}
                    </a>{' '}
                    <span className="text-brand-muted">({s.size})</span>
                </li>
            ))}
        </ul>
    );
}

/**
 * Choose the video's photos and their order, its length, music (off by default) and whether the
 * end card shows the Appraisal QR (Sprint 46.2). Saving remakes the video in the background.
 */
export function ReelSettings<T>({
    base,
    choices,
    options,
    onSaved,
}: {
    base: string;
    choices: ReelChoices;
    options: ReelOptions;
    onSaved: (reel: T) => void;
}) {
    const [chosen, setChosen] = useState<number[]>(choices.photo_ids);
    const [length, setLength] = useState(choices.length);
    const [music, setMusic] = useState<number | null>(choices.music);
    const [qr, setQr] = useState(choices.qr);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const max = options.lengths.find((l) => l.seconds === length)?.photos ?? 8;
    const thumbs = new Map(options.photos.map((p) => [p.id, p]));
    const unused = options.photos.filter((p) => !chosen.includes(p.id));

    const move = (index: number, by: number) => {
        const next = [...chosen];
        const [item] = next.splice(index, 1);
        next.splice(index + by, 0, item);
        setChosen(next);
    };

    const save = async () => {
        setBusy(true);
        setMessage(null);
        try {
            const response = await fetch(`${base}/marketing/reel`, {
                method: 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ photo_ids: chosen, length, music, qr }),
            });
            const json = await response.json();
            if (!response.ok) {
                throw new Error(json.message ?? 'Something went wrong. Please try again.');
            }
            onSaved(json.reel as T);
            setMessage('Saved. Your new video is being made and takes a few minutes.');
        } catch (e) {
            setMessage(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <details className="border-brand-line mt-3 rounded-xl border p-3">
            <summary className="cursor-pointer text-sm font-medium">Choose the photos, length and music</summary>
            <div className="mt-3 space-y-4 text-sm">
                <fieldset>
                    <legend className="font-medium">Length</legend>
                    <div className="mt-1 flex flex-wrap gap-4">
                        {options.lengths.map((l) => (
                            <label key={l.seconds} className="flex items-center gap-2">
                                <input type="radio" name="reel-length" checked={length === l.seconds} onChange={() => setLength(l.seconds)} />
                                {l.seconds} seconds (up to {l.photos} photos)
                            </label>
                        ))}
                    </div>
                </fieldset>

                <div>
                    <p className="font-medium">Photos in the video, in order</p>
                    <p className="text-brand-muted text-xs">
                        {chosen.length === 0
                            ? `Using your cover photo first, then the rest in order (up to ${max}).`
                            : `${Math.min(chosen.length, max)} of ${chosen.length} chosen photos fit in ${length} seconds.`}{' '}
                        Photos marked “Digitally altered” say so in the video too.
                    </p>
                    {chosen.length > 0 && (
                        <ol className="mt-2 space-y-2">
                            {chosen.map((id, i) => {
                                const p = thumbs.get(id);
                                return (
                                    <li key={id} className={`flex items-center gap-3 ${i >= max ? 'opacity-50' : ''}`}>
                                        <span className="w-5 text-right">{i + 1}.</span>
                                        {p && <img src={p.thumb} alt="" className="h-12 w-16 rounded object-cover" />}
                                        {p?.altered && <span className="text-xs">Digitally altered</span>}
                                        <button
                                            type="button"
                                            aria-label={`Move photo ${i + 1} up`}
                                            disabled={i === 0}
                                            onClick={() => move(i, -1)}
                                            className="border-brand-line rounded border p-1 disabled:opacity-30"
                                        >
                                            <ArrowUp className="size-4" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label={`Move photo ${i + 1} down`}
                                            disabled={i === chosen.length - 1}
                                            onClick={() => move(i, 1)}
                                            className="border-brand-line rounded border p-1 disabled:opacity-30"
                                        >
                                            <ArrowDown className="size-4" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setChosen(chosen.filter((c) => c !== id))}
                                            className="text-brand-green underline"
                                            aria-label={`Take photo ${i + 1} out`}
                                        >
                                            Take out
                                        </button>
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                    {unused.length > 0 && (
                        <div className="mt-2 flex flex-wrap gap-2">
                            {unused.map((p) => (
                                <button
                                    key={p.id}
                                    type="button"
                                    onClick={() => setChosen([...chosen, p.id])}
                                    className="border-brand-line rounded-lg border p-1"
                                    aria-label={`Add photo ${options.photos.indexOf(p) + 1}${p.altered ? ' (digitally altered)' : ''}`}
                                >
                                    <img src={p.thumb} alt="" className="h-12 w-16 rounded object-cover" />
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                <label className="block font-medium">
                    Music
                    <select
                        className="border-brand-line mt-1 block w-full max-w-sm rounded-xl border bg-white px-3 py-2"
                        value={music ?? ''}
                        onChange={(e) => setMusic(e.target.value === '' ? null : Number(e.target.value))}
                    >
                        <option value="">No music</option>
                        {options.tracks.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                    {options.tracks.length === 0 && <span className="text-brand-muted block text-xs font-normal">No music has been added yet.</span>}
                </label>

                {options.qr_available && (
                    <label className="flex items-center gap-2">
                        <input type="checkbox" checked={qr} onChange={(e) => setQr(e.target.checked)} />
                        Show the agent’s Appraisal QR on the last screen
                    </label>
                )}

                <button
                    type="button"
                    disabled={busy}
                    onClick={() => void save()}
                    className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-medium text-white disabled:opacity-40"
                >
                    {busy ? 'Saving…' : 'Save and remake the video'}
                </button>
                {message && (
                    <p role="status" className="text-sm">
                        {message}
                    </p>
                )}
            </div>
        </details>
    );
}
