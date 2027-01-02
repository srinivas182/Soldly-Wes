import { Check, Mic, Sparkles, Square, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export interface AiState {
    available: boolean;
    used: number;
    limit: number;
    suggestions: { id: number; label: string; confirmed: boolean | null }[];
    assisted: Record<string, 'ai' | 'edited'>;
    tones: Record<string, string>;
    changes: Record<string, string>;
    /** Speaking the listing is switched on (Sprint 44.2). */
    voice?: boolean;
    /** The latest "Draft my listing with AI" (Sprint 74). */
    draft?: { headlines: string[]; filled: string[]; to_confirm: string[] } | null;
}

interface Draft {
    headlines: string[];
    description: string;
    issues: { key: string; message: string; found: string }[];
    to_confirm?: string[];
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
    const [words, setWords] = useState('');
    const [usedWords, setUsedWords] = useState<string | null>(null);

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
        const own = change ? null : words.trim() || null;
        const json = await post(
            'write',
            { tone, change: change ?? null, own_words: own },
            change ? 'Rewriting… (30 seconds to a minute)' : 'Writing your listing… This takes 30 seconds to a minute.',
        );
        if (json) {
            setDraft(json.draft as Draft);
            setUsedWords(own);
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
                    onClick={() => void post('photos', {}, 'Looking at your photos… (30 seconds to a minute)')}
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

            <OwnWords base={base} value={words} onChange={setWords} voice={ai.voice ?? false} disabled={disabled} />

            {/* Sprint 71.2: what the AI reads, so the seller knows why photos and documents come first. */}
            <p className="text-brand-muted text-sm">
                The AI reads your photos, documents, features and your own words. Anything it took from them is listed for you to check.
            </p>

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
                                        aria-label={`Use this headline: ${h}`}
                                    >
                                        Use this
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                    {usedWords && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="bg-brand-mint/30 rounded-lg p-3">
                                <p className="mb-1 text-sm font-semibold">Your words</p>
                                <p className="text-sm whitespace-pre-line">{usedWords}</p>
                                <button
                                    type="button"
                                    className={`${button} mt-3`}
                                    disabled={disabled}
                                    onClick={() => onUse('description', usedWords)}
                                >
                                    Use my words
                                </button>
                            </div>
                            <div className="rounded-lg border p-3">
                                <p className="mb-1 text-sm font-semibold">AI version</p>
                                <p className="text-sm whitespace-pre-line">{draft.description}</p>
                            </div>
                        </div>
                    )}
                    {(draft.to_confirm ?? []).length > 0 && (
                        <div className="bg-tone-orange-bg rounded-lg p-3 text-sm">
                            <p className="font-semibold">Check these are true before you use it</p>
                            <ul className="mt-1 list-disc pl-5">
                                {(draft.to_confirm ?? []).map((c) => (
                                    <li key={c}>{c}</li>
                                ))}
                            </ul>
                            <p className="mt-1">Buyers rely on every claim. Remove anything that isn’t right.</p>
                        </div>
                    )}
                    <div>
                        <p className="mb-2 text-sm font-semibold">{usedWords ? 'AI version' : 'Description'}</p>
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

const MAX_SECONDS = 180;

/** Tell us about the home: type it, or press and talk for up to 3 minutes (Sprint 44.2). */
function OwnWords({
    base,
    value,
    onChange,
    voice,
    disabled,
}: {
    base: string;
    value: string;
    onChange: (v: string) => void;
    voice: boolean;
    disabled: boolean;
}) {
    const [recording, setRecording] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [status, setStatus] = useState<string | null>(null);
    const recorder = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);

    useEffect(() => {
        if (!recording) return;
        const t = setInterval(() => setSeconds((s) => s + 1), 1000);
        return () => clearInterval(t);
    }, [recording]);

    useEffect(() => {
        if (recording && seconds >= MAX_SECONDS) recorder.current?.stop();
    }, [recording, seconds]);

    const upload = async (blob: Blob) => {
        setStatus('Typing out what you said…');
        try {
            const form = new FormData();
            form.append('audio', blob, 'listing.webm');
            const res = await fetch(`${base}/ai/voice`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: form,
            });
            const json = await res.json();
            if (!res.ok) throw new Error(json.errors?.audio?.[0] ?? json.message ?? 'Something went wrong.');
            for (let i = 0; i < 60; i++) {
                await new Promise((r) => setTimeout(r, 3000));
                const poll = await fetch(`${base}/ai/voice/${encodeURIComponent(json.job)}`, { headers: { Accept: 'application/json' } });
                const p = await poll.json();
                if (p.status === 'done') {
                    onChange([value.trim(), p.text].filter(Boolean).join('\n\n'));
                    setStatus('Added. Check it reads right, then press “Write it for me”.');
                    return;
                }
                if (p.status === 'failed') throw new Error(p.message);
            }
            throw new Error('That took too long. Please try again or type instead.');
        } catch (e) {
            setStatus(e instanceof Error ? e.message : 'Something went wrong.');
        }
    };

    const start = async () => {
        setStatus(null);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const rec = new MediaRecorder(stream);
            chunks.current = [];
            rec.ondataavailable = (e) => chunks.current.push(e.data);
            rec.onstop = () => {
                stream.getTracks().forEach((t) => t.stop());
                setRecording(false);
                void upload(new Blob(chunks.current, { type: rec.mimeType || 'audio/webm' }));
            };
            recorder.current = rec;
            setSeconds(0);
            rec.start();
            setRecording(true);
        } catch {
            setStatus('We couldn’t use your microphone. Allow it in your browser, or type instead.');
        }
    };

    return (
        <div className="space-y-2">
            <label className="block text-sm font-medium" htmlFor="own-words">
                Tell us about your home in your own words (optional)
            </label>
            <textarea
                id="own-words"
                rows={4}
                maxLength={4000}
                className="border-brand-line w-full rounded-lg border bg-white px-3 py-2 text-sm"
                placeholder="What do you love about it? What will buyers notice first? Anything recently done?"
                value={value}
                disabled={disabled}
                onChange={(e) => onChange(e.target.value)}
            />
            {voice && (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    {recording ? (
                        <button type="button" className={button} onClick={() => recorder.current?.stop()}>
                            <Square className="size-4" aria-hidden="true" /> Stop ({Math.floor((MAX_SECONDS - seconds) / 60)}:
                            {String((MAX_SECONDS - seconds) % 60).padStart(2, '0')} left)
                        </button>
                    ) : (
                        <button type="button" className={button} disabled={disabled} onClick={() => void start()}>
                            <Mic className="size-4" aria-hidden="true" /> Speak instead
                        </button>
                    )}
                    <span className="text-brand-muted">Up to 3 minutes. The recording is deleted once it’s typed out.</span>
                </div>
            )}
            {status && (
                <p role="status" className="text-sm">
                    {status}
                </p>
            )}
        </div>
    );
}
