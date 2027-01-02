import { router } from '@inertiajs/react';
import { Camera, Loader2, Sparkles } from 'lucide-react';
import { useRef, useState } from 'react';

export interface ThingValue {
    low: number;
    high: number;
    reason: string | null;
    at: string;
}

export const CONDITIONS = ['Like new', 'Good', 'Fair', 'Worn', 'Not working'];

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

const dollars = (n: number) => `$${n.toLocaleString('en-AU')}`;

/**
 * "What is it worth today?" for an appliance (Sprint 76.2, minutes of 2 Jan 2027): choose its condition, add a photo if
 * you like, and AI estimates today's second-hand value as a range with its reasons, from the photo, condition and the year
 * it was bought. Always an estimate; never more than the price paid.
 */
export function ValueEstimate({
    base,
    thingId,
    condition,
    value,
    photo,
}: {
    base: string;
    thingId: number;
    condition: string | null;
    value: ThingValue | null;
    photo: string | null;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [chosen, setChosen] = useState(condition ?? '');
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<ThingValue | null>(value);
    const [seconds, setSeconds] = useState(0);

    const estimate = async () => {
        setBusy(true);
        setError(null);
        setSeconds(0);
        const clock = window.setInterval(() => setSeconds((s) => s + 1), 1000);
        const data = new FormData();
        data.append('condition', chosen);
        if (file) data.append('photo', file);
        try {
            const response = await fetch(`${base}/things/${thingId}/value`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: data,
            });
            const json = await response.json();
            if (!response.ok) {
                setError(json.errors?.value?.[0] ?? json.errors?.condition?.[0] ?? json.errors?.photo?.[0] ?? json.message ?? 'Please try again.');
                return;
            }
            setResult(json.thing.value as ThingValue);
            setFile(null);
            router.reload({ only: ['things'] });
        } catch {
            setError('Could not reach the server. Check your connection and try again.');
        } finally {
            window.clearInterval(clock);
            setBusy(false);
        }
    };

    return (
        <section aria-labelledby={`value-${thingId}`} className="bg-brand-mint/30 rounded-xl p-3 sm:col-span-2">
            <h3 id={`value-${thingId}`} className="flex items-center gap-2 font-semibold">
                <Sparkles className="size-4" aria-hidden="true" /> What is it worth today?
            </h3>
            {result && (
                <div className="mt-2 rounded-lg bg-white p-3" role="status">
                    <p className="text-lg font-bold">
                        About {dollars(result.low)} to {dollars(result.high)}
                    </p>
                    {result.reason && <p className="text-sm">{result.reason}</p>}
                    <p className="text-brand-muted mt-1 text-xs">
                        An AI estimate of its second-hand value on {result.at}, not a valuation. Change the price box if you know better.
                    </p>
                </div>
            )}
            <div className="mt-3 flex flex-wrap items-end gap-2">
                <label className="grid gap-1 text-sm">
                    <span className="font-medium">Its condition</span>
                    <select
                        className="border-brand-line h-10 rounded-lg border bg-white px-2"
                        value={chosen}
                        onChange={(e) => setChosen(e.target.value)}
                    >
                        <option value="">Choose</option>
                        {CONDITIONS.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </select>
                </label>
                <input
                    ref={input}
                    type="file"
                    accept="image/*"
                    capture="environment"
                    className="sr-only"
                    aria-label="Photo of the appliance"
                    onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                />
                <button
                    type="button"
                    className="border-brand-line inline-flex h-10 items-center gap-1.5 rounded-full border bg-white px-3 text-sm font-semibold"
                    onClick={() => input.current?.click()}
                >
                    <Camera className="size-4" aria-hidden="true" /> {file ? 'Photo added' : photo ? 'New photo' : 'Add a photo of it'}
                </button>
                <button
                    type="button"
                    className="bg-brand-green hover:bg-brand-green-dark inline-flex h-10 items-center gap-1.5 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                    disabled={busy || chosen === ''}
                    onClick={() => void estimate()}
                >
                    {busy ? (
                        <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" />
                    ) : (
                        <Sparkles className="size-4" aria-hidden="true" />
                    )}
                    {result ? 'Estimate again' : 'Estimate its value'}
                </button>
            </div>
            <div aria-live="polite" className="empty:hidden">
                {busy && <p className="text-brand-muted mt-2 text-sm">Looking at it… about 10 to 30 seconds. {seconds} seconds so far.</p>}
                {error && <p className="bg-tone-red-bg text-tone-red-fg mt-2 rounded-lg p-2 text-sm">{error}</p>}
            </div>
            {!result && !busy && (
                <p className="text-brand-muted mt-2 text-xs">
                    Uses the photo, its condition and the year you bought it. A photo of the whole appliance works best.
                </p>
            )}
        </section>
    );
}
