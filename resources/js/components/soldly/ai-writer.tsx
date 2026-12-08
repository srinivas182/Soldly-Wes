import { Check, Sparkles, X } from 'lucide-react';
import { useState } from 'react';

export interface AiState {
    available: boolean;
    used: number;
    limit: number;
    suggestions: { id: number; label: string; confirmed: boolean | null }[];
    assisted: Record<string, 'ai' | 'edited'>;
    tones: Record<string, string>;
    changes: Record<string, string>;
}

interface Draft {
    headlines: string[];
    description: string;
    issues: { key: string; message: string; found: string }[];
}

interface AiWriterProps {
    base: string;
    ai: AiState;
    photos: number;
    hasDescription: boolean;
    disabled: boolean;
    onListing: (listing: unknown) => void;
    onUse: (field: 'headline' | 'description', text: string) => void;
}

const button =
    'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold disabled:opacity-50';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * The AI writer: features seen in the photos (the seller confirms each one), then headline
 * options and a description written from confirmed facts only. Nothing is saved until used.
 */
export function AiWriter({ base, ai, photos, hasDescription, disabled, onListing, onUse }: AiWriterProps) {
    const [tone, setTone] = useState('warm');
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);

    const post = async (path: string, body: object, label: string) => {
        setBusy(label);
        setError(null);
        try {
            const response = await fetch(`${base}/ai/${path}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });
            const json = await response.json();
            if (!response.ok) {
                setError(json.errors?.ai?.[0] ?? json.message ?? 'Something went wrong. Please try again.');
                return null;
            }
            onListing(json.listing);
            return json;
        } catch {
            setError('Could not reach the AI writer. Check your connection and try again.');
            return null;
        } finally {
            setBusy(null);
        }
    };

    const write = async (change?: string) => {
        const json = await post('write', { tone, change: change ?? null }, change ? 'Rewriting…' : 'Writing your listing…');
        if (json) {
            setDraft(json.draft as Draft);
        }
    };

    if (!ai.available) {
        return (
            <p className="bg-brand-mint/40 mb-6 rounded-2xl p-4 text-sm">
                <Sparkles className="mr-1 inline size-4" aria-hidden="true" /> The AI writer is being switched on. You can write your listing yourself
                in the meantime.
            </p>
        );
    }

    const pending = ai.suggestions.filter((s) => s.confirmed === null);
    const left = Math.max(0, ai.limit - ai.used);

    return (
        <section aria-labelledby="ai-title" className="bg-brand-mint/30 mb-6 space-y-4 rounded-2xl p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 id="ai-title" className="flex items-center gap-2 font-semibold">
                    <Sparkles className="size-5" aria-hidden="true" /> AI writer
                </h3>
                <p className="text-brand-muted text-sm">
                    {left} of {ai.limit} AI requests left
                </p>
            </div>
            <p className="text-sm">
                It writes only from the details you have confirmed, so nothing is made up. You choose what to use and can edit everything.
            </p>

            <div>
                <button
                    type="button"
                    className={button}
                    disabled={disabled || busy !== null || photos === 0 || left === 0}
                    onClick={() => void post('photos', {}, 'Looking at your photos…')}
                >
                    Find features in my photos
                </button>
                {photos === 0 && <span className="text-brand-muted ml-2 text-sm">Add photos first.</span>}
            </div>

            {pending.length > 0 && (
                <fieldset>
                    <legend className="mb-2 text-sm font-semibold">Is this right? Only confirmed details are used.</legend>
                    <ul className="flex flex-wrap gap-2">
                        {pending.map((s) => (
                            <li key={s.id} className="border-brand-line flex items-center gap-1 rounded-full border bg-white py-1 pr-1 pl-3 text-sm">
                                {s.label}
                                <button
                                    type="button"
                                    className="hover:bg-tone-green-bg inline-flex size-9 items-center justify-center rounded-full"
                                    aria-label={`Yes, it has ${s.label}`}
                                    disabled={disabled || busy !== null}
                                    onClick={() => void post(`suggestions/${s.id}`, { confirmed: true }, 'Saving…')}
                                >
                                    <Check className="size-4" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    className="hover:bg-tone-red-bg inline-flex size-9 items-center justify-center rounded-full"
                                    aria-label={`No, it does not have ${s.label}`}
                                    disabled={disabled || busy !== null}
                                    onClick={() => void post(`suggestions/${s.id}`, { confirmed: false }, 'Saving…')}
                                >
                                    <X className="size-4" aria-hidden="true" />
                                </button>
                            </li>
                        ))}
                    </ul>
                </fieldset>
            )}

            <div className="flex flex-wrap items-end gap-3">
                <label className="text-sm font-medium">
                    Tone
                    <select
                        className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-2"
                        value={tone}
                        onChange={(e) => setTone(e.target.value)}
                    >
                        {Object.entries(ai.tones).map(([v, l]) => (
                            <option key={v} value={v}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <button
                    type="button"
                    className="bg-brand-ink inline-flex min-h-11 items-center gap-1.5 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50"
                    disabled={disabled || busy !== null || left === 0}
                    onClick={() => void write()}
                >
                    <Sparkles className="size-4" aria-hidden="true" /> Write it for me
                </button>
            </div>
            {hasDescription && (
                <div className="flex flex-wrap gap-2" role="group" aria-label="Change the current description">
                    {Object.entries(ai.changes).map(([v, l]) => (
                        <button
                            key={v}
                            type="button"
                            className={button}
                            disabled={disabled || busy !== null || left === 0}
                            onClick={() => void write(v)}
                        >
                            {l}
                        </button>
                    ))}
                </div>
            )}

            <p role="status" aria-live="polite" className="text-sm">
                {busy}
            </p>
            {error && (
                <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                    {error}
                </p>
            )}

            {draft && (
                <div className="space-y-4 rounded-xl bg-white p-4">
                    <div>
                        <p className="mb-2 text-sm font-semibold">Headline options</p>
                        <ul className="space-y-2">
                            {draft.headlines.map((h) => (
                                <li key={h} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>{h}</span>
                                    <button
                                        type="button"
                                        className={button}
                                        disabled={disabled}
                                        onClick={() => onUse('headline', h)}
                                        aria-label={`Use headline: ${h}`}
                                    >
                                        Use this
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <p className="mb-2 text-sm font-semibold">Description</p>
                        <p className="text-sm whitespace-pre-line">{draft.description}</p>
                        <button
                            type="button"
                            className={`${button} mt-3`}
                            disabled={disabled}
                            onClick={() => onUse('description', draft.description)}
                        >
                            Use this description
                        </button>
                    </div>
                    {draft.issues.length > 0 && (
                        <ul className="text-tone-orange-fg space-y-1 text-sm">
                            {draft.issues.map((i) => (
                                <li key={i.key + i.found}>
                                    “{i.found}”: {i.message}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </section>
    );
}
