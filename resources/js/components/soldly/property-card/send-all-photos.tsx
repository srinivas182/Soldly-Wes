import { Check, ImagePlus, Loader2 } from 'lucide-react';
import { useRef, useState } from 'react';

const BATCH = 8;

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * For a photographer or helper with a link (Sprint 76.3, minutes of 2 Jan 2027): send every photo at once, no account.
 * They go to the owner, sorted into rooms by AI, and the owner checks where they go.
 */
export function SendAllPhotos({ token, name }: { token: string; name: string }) {
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<{ done: number; of: number } | null>(null);
    const [sent, setSent] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const [over, setOver] = useState(false);

    const send = async (files: File[]) => {
        const photos = files.filter((f) => f.type.startsWith('image/'));
        if (photos.length === 0) return;
        setError(null);
        setProgress({ done: 0, of: photos.length });
        let ok = 0;
        for (let i = 0; i < photos.length; i += BATCH) {
            const data = new FormData();
            photos.slice(i, i + BATCH).forEach((f) => data.append('photos[]', f));
            try {
                const response = await fetch(`/card-help/${token}/photos/bulk`, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });
                const json = await response.json().catch(() => ({}));
                if (!response.ok) {
                    setError(
                        response.status === 404
                            ? 'This link has ended. Ask the owner for a new one.'
                            : (json.errors?.photos?.[0] ?? json.message ?? 'Some photos were not sent. Please try again.'),
                    );
                    break;
                }
                ok += json.received ?? 0;
            } catch {
                setError('Could not send the photos. Check your connection and try again.');
                break;
            }
            setProgress({ done: Math.min(i + BATCH, photos.length), of: photos.length });
        }
        setProgress(null);
        setSent((s) => s + ok);
    };

    return (
        <section
            aria-labelledby="send-all-title"
            className={`mt-5 rounded-2xl border-2 border-dashed bg-white p-5 text-center ${over ? 'border-brand-green bg-brand-mint/40' : 'border-brand-line'}`}
            onDragOver={(e) => {
                e.preventDefault();
                setOver(true);
            }}
            onDragLeave={() => setOver(false)}
            onDrop={(e) => {
                e.preventDefault();
                setOver(false);
                void send(Array.from(e.dataTransfer.files));
            }}
        >
            <h2 id="send-all-title" className="text-lg font-bold">
                Send all your photos at once
            </h2>
            <p className="text-brand-muted mx-auto mt-1 max-w-lg text-sm">
                Drop them here or choose them, as many as you have. They go straight to the owner, sorted into rooms, marked as from {name}.
            </p>
            <input
                ref={input}
                type="file"
                accept="image/*"
                multiple
                className="sr-only"
                aria-label="Choose all the photos to send"
                onChange={(e) => {
                    void send(Array.from(e.target.files ?? []));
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
            <div role="status" aria-live="polite" className="mt-3 empty:hidden">
                {progress && (
                    <p className="flex items-center justify-center gap-2 text-sm font-semibold">
                        <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" /> Sending: {progress.done} of {progress.of}. About 30
                        seconds to a minute for every 8 photos.
                    </p>
                )}
                {!progress && sent > 0 && (
                    <p className="bg-tone-green-bg text-tone-green-fg inline-flex items-center gap-2 rounded-xl p-3 text-sm font-semibold">
                        <Check className="size-4" aria-hidden="true" /> Thank you. {sent} {sent === 1 ? 'photo is' : 'photos are'} with the owner.
                    </p>
                )}
                {error && <p className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">{error}</p>}
            </div>
        </section>
    );
}
