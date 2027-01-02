import { Check, Eye, Loader2, PencilLine, RotateCcw, Sparkles, ThumbsUp, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import type { AiState } from '@/components/soldly/ai-writer';

interface AiDraftProps {
    base: string;
    ai: AiState;
    photos: number;
    headline: string | null;
    disabled: boolean;
    /** The AI changed the listing (and, after a draft, the photos' rooms and order). */
    onListing: (listing: unknown, media?: unknown) => void;
    /** The seller picks one of the headlines. */
    onHeadline: (text: string) => void;
    /** Go to the headline and description step. */
    onSeeWords: () => void;
    /** "Looks good" after seeing it as buyers will: go on to the review (Sprint 74.2). */
    onLooksGood: () => void;
}

/** What the seller sees while the draft is written: honest about what the AI is doing, one line at a time. */
const WORKING = [
    (n: number) => `Looking at your ${n} ${n === 1 ? 'photo' : 'photos'}`,
    () => 'Naming the rooms',
    () => 'Spotting features and finishes',
    () => 'Choosing the best cover photo',
    () => 'Writing three headlines',
    () => 'Writing the description, room by room',
    () => 'Checking the wording',
];

const FILLED: Record<string, string> = {
    headline: 'Headline',
    description: 'Description',
    features: 'Features',
    rooms: 'Photo rooms',
    cover: 'Cover photo',
    bedrooms: 'Bedrooms',
    bathrooms: 'Bathrooms',
    car_spaces: 'Car spaces',
};

const QUICK = ['Warmer', 'Shorter', 'More about the kitchen', 'More about the outdoor area'];

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * "Draft my listing with AI" (Wes, 2 Jan 2027): after the photos, one tap fills in the headline, description,
 * features, rooms, cover photo and counts from the photos. The seller picks a headline, keeps or removes anything
 * the AI took from the photos with one tap, and can ask for changes in their own words.
 */
export function AiDraft({ base, ai, photos, headline, disabled, onListing, onHeadline, onSeeWords, onLooksGood }: AiDraftProps) {
    const draft = ai.draft ?? null;
    const [working, setWorking] = useState(false);
    const [line, setLine] = useState(0);
    const [seconds, setSeconds] = useState(0);
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [ask, setAsk] = useState('');
    const [done, setDone] = useState<string | null>(null);
    const left = Math.max(0, ai.limit - ai.used);
    const card = useRef<HTMLElement>(null);
    // Sprint 74.2: the moment photos finish uploading, offer the draft where the seller is looking (a bar at the bottom).
    const seenPhotos = useRef(photos);
    const [nudge, setNudge] = useState(false);
    // Sprint 74.2: straight after a draft, the listing as buyers will see it, with "Looks good".
    const [preview, setPreview] = useState(false);
    const [version, setVersion] = useState(0);

    useEffect(() => {
        if (photos > seenPhotos.current && !draft && !working && ai.available) {
            setNudge(true);
        }
        seenPhotos.current = photos;
    }, [photos, draft, working, ai.available]);

    useEffect(() => {
        if (!working) {
            return;
        }
        setLine(0);
        setSeconds(0);
        const clock = window.setInterval(() => setSeconds((x) => x + 1), 1000);
        const t = window.setInterval(() => setLine((l) => Math.min(l + 1, WORKING.length - 1)), 6000);
        return () => {
            window.clearInterval(t);
            window.clearInterval(clock);
        };
    }, [working]);

    const post = async (path: string, body: object) => {
        setError(null);
        setDone(null);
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
                setError(json.errors?.ai?.[0] ?? json.errors?.instruction?.[0] ?? json.message ?? 'Something went wrong. Please try again.');
                return null;
            }
            onListing(json.listing, json.media);
            return json;
        } catch {
            setError('Could not reach the AI. Check your connection and try again.');
            return null;
        }
    };

    const runDraft = async () => {
        setNudge(false);
        setWorking(true);
        const still = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        card.current?.scrollIntoView?.({ behavior: still ? 'auto' : 'smooth', block: 'start' });
        const json = await post('draft', {});
        setWorking(false);
        if (json) {
            setDone('Your listing is drafted. Here it is as buyers will see it.');
            setPreview(true);
            setVersion((v) => v + 1);
        }
    };

    const check = async (phrase: string, keep: boolean) => {
        setBusy(phrase);
        const json = await post('draft/check', { phrase, keep });
        setBusy(null);
        if (json) {
            setDone(keep ? `Kept: ${phrase}.` : `Removed: ${phrase}.`);
            setVersion((v) => v + 1);
        }
    };

    const change = async (instruction: string) => {
        if (instruction.trim() === '') {
            return;
        }
        setBusy('change');
        const json = await post('draft/change', { instruction });
        setBusy(null);
        if (json) {
            setAsk('');
            setDone(`Done: ${instruction}. See the new headline and description.`);
            setVersion((v) => v + 1);
        }
    };

    if (!ai.available) {
        return null;
    }

    return (
        <>
            <section
                ref={card}
                aria-labelledby="ai-draft-title"
                className="from-brand-mint/60 border-brand-line mb-6 rounded-2xl border bg-gradient-to-br to-white p-5 sm:p-6"
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="max-w-xl">
                        <h3 id="ai-draft-title" className="flex items-center gap-2 text-lg font-semibold">
                            <Sparkles className="size-5" aria-hidden="true" /> {draft ? 'Drafted from your photos' : 'Let AI write your listing'}
                        </h3>
                        {!draft && (
                            <p className="mt-1 text-sm">
                                Add your photos, then one tap fills in the headline, the description, the features, each photo&apos;s room and the
                                cover photo. You check it and change anything you like. Nothing is made up: it uses only what your photos and details
                                show.
                            </p>
                        )}
                    </div>
                    <p className="text-brand-muted text-sm">
                        {left} of {ai.limit} AI requests left
                    </p>
                </div>

                <div role="status" aria-live="polite" className="mt-4 empty:hidden">
                    {working && (
                        <div className="rounded-xl bg-white p-4">
                            <p className="flex items-center gap-2 font-semibold">
                                <Loader2 className="size-5 motion-safe:animate-spin" aria-hidden="true" /> {WORKING[line](photos)}…
                            </p>
                            <ol className="mt-3 grid gap-1 text-sm sm:grid-flow-col sm:grid-cols-2 sm:grid-rows-4">
                                {WORKING.map((w, i) => (
                                    <li key={i} className={`flex items-center gap-2 ${i < line ? '' : 'text-brand-muted'}`}>
                                        {i < line ? (
                                            <Check className="text-tone-green-fg size-4" aria-hidden="true" />
                                        ) : (
                                            <span className="border-brand-line size-4 rounded-full border" aria-hidden="true" />
                                        )}
                                        {w(photos)}
                                    </li>
                                ))}
                            </ol>
                            <div className="mt-3">
                                <div
                                    className="bg-brand-line h-2 overflow-hidden rounded-full"
                                    role="progressbar"
                                    aria-label="Drafting your listing"
                                    aria-valuemin={0}
                                    aria-valuemax={60}
                                    aria-valuenow={Math.min(seconds, 60)}
                                >
                                    <div
                                        className="bg-brand-ink h-full rounded-full transition-[width] duration-1000"
                                        style={{ width: `${Math.min(95, (seconds / 60) * 100)}%` }}
                                    />
                                </div>
                                <p className="text-brand-muted mt-2 text-sm">
                                    {seconds < 60
                                        ? `This takes 30 seconds to a minute. ${seconds} ${seconds === 1 ? 'second' : 'seconds'} so far.`
                                        : 'Nearly there. It is a busy moment, thanks for waiting.'}
                                </p>
                            </div>
                        </div>
                    )}
                    {!working && done && <p className="bg-tone-green-bg text-tone-green-fg rounded-xl p-3 text-sm font-semibold">{done}</p>}
                    {!working && error && <p className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">{error}</p>}
                </div>

                {!draft && !working && (
                    <div className="mt-4 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            className="bg-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white disabled:opacity-50"
                            disabled={disabled || photos === 0 || left === 0}
                            onClick={() => void runDraft()}
                        >
                            <Sparkles className="size-5" aria-hidden="true" /> Draft my listing with AI
                        </button>
                        <button type="button" className="min-h-11 text-sm font-semibold underline" onClick={onSeeWords}>
                            I&apos;ll write it myself
                        </button>
                        {photos === 0 && (
                            <p className="text-brand-muted w-full text-sm">Add at least one photo below to start. More photos give a better draft.</p>
                        )}
                    </div>
                )}

                {draft && !working && (
                    <div className="mt-4 space-y-5">
                        <div>
                            <p className="text-sm font-semibold">Filled in for you</p>
                            <ul className="mt-2 flex flex-wrap gap-2">
                                {draft.filled.map((f) => (
                                    <li
                                        key={f}
                                        className="bg-tone-green-bg text-tone-green-fg inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm"
                                    >
                                        <Check className="size-4" aria-hidden="true" /> {FILLED[f] ?? f}
                                    </li>
                                ))}
                            </ul>
                        </div>

                        <div className="border-brand-line rounded-xl border bg-white">
                            <div className="flex flex-wrap items-center justify-between gap-2 p-3">
                                <p className="flex items-center gap-2 text-sm font-semibold">
                                    <Eye className="size-4" aria-hidden="true" /> As buyers will see it
                                </p>
                                <button
                                    type="button"
                                    className="min-h-11 text-sm font-semibold underline"
                                    aria-expanded={preview}
                                    onClick={() => setPreview((p) => !p)}
                                >
                                    {preview ? 'Hide the preview' : 'Show the preview'}
                                </button>
                            </div>
                            {preview && (
                                <>
                                    <PhoneFitFrame key={version} src={`${base}/preview?frame=1`} />
                                    <div className="flex flex-wrap items-center gap-3 p-3">
                                        <button
                                            type="button"
                                            className="bg-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white"
                                            onClick={onLooksGood}
                                        >
                                            <ThumbsUp className="size-5" aria-hidden="true" /> Looks good
                                        </button>
                                        <p className="text-brand-muted text-sm">
                                            Or pick another headline, check the list or ask for a change below.
                                        </p>
                                    </div>
                                </>
                            )}
                        </div>

                        {draft.headlines.length > 1 && (
                            <fieldset>
                                <legend className="text-sm font-semibold">Pick your headline</legend>
                                <div className="mt-2 grid gap-2">
                                    {draft.headlines.map((h) => (
                                        <label
                                            key={h}
                                            className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border bg-white px-3 py-2 text-sm ${headline === h ? 'border-brand-ink ring-brand-ink ring-1' : 'border-brand-line'}`}
                                        >
                                            <input
                                                type="radio"
                                                name="ai-headline"
                                                className="size-4"
                                                checked={headline === h}
                                                disabled={disabled}
                                                onChange={() => onHeadline(h)}
                                            />
                                            {h}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        )}

                        {draft.to_confirm.length > 0 && (
                            <div>
                                <p className="text-sm font-semibold">Check this: the AI took these from your photos</p>
                                <p className="text-brand-muted text-sm">
                                    Keep what is right. Remove anything that isn&apos;t, and the text is fixed for you.
                                </p>
                                <ul className="mt-2 grid gap-2">
                                    {draft.to_confirm.map((c) => (
                                        <li
                                            key={c}
                                            className="border-brand-line flex items-center justify-between gap-2 rounded-xl border bg-white py-1 pr-1 pl-3 text-sm"
                                        >
                                            <span>{c}</span>
                                            <span className="flex shrink-0 gap-1">
                                                <button
                                                    type="button"
                                                    className="hover:bg-tone-green-bg inline-flex min-h-11 items-center gap-1 rounded-full px-3 font-semibold"
                                                    aria-label={`Keep: ${c}`}
                                                    disabled={disabled || busy !== null}
                                                    onClick={() => void check(c, true)}
                                                >
                                                    <Check className="size-4" aria-hidden="true" /> Keep
                                                </button>
                                                <button
                                                    type="button"
                                                    className="hover:bg-tone-red-bg inline-flex min-h-11 items-center gap-1 rounded-full px-3 font-semibold"
                                                    aria-label={`Remove: ${c}`}
                                                    disabled={disabled || busy !== null}
                                                    onClick={() => void check(c, false)}
                                                >
                                                    {busy === c ? (
                                                        <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" />
                                                    ) : (
                                                        <X className="size-4" aria-hidden="true" />
                                                    )}{' '}
                                                    Remove
                                                </button>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        <div>
                            <label htmlFor="ai-ask" className="text-sm font-semibold">
                                Want it different? Ask in your own words
                            </label>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {QUICK.map((q) => (
                                    <button
                                        key={q}
                                        type="button"
                                        className="border-brand-line min-h-10 rounded-full border bg-white px-4 text-sm font-semibold disabled:opacity-50"
                                        disabled={disabled || busy !== null || left === 0}
                                        onClick={() => void change(q)}
                                    >
                                        {q}
                                    </button>
                                ))}
                            </div>
                            <form
                                className="mt-2 flex gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void change(ask);
                                }}
                            >
                                <input
                                    id="ai-ask"
                                    className="border-brand-line min-h-11 min-w-0 flex-1 rounded-xl border bg-white px-3 text-sm"
                                    placeholder="For example: mention the new carpet in the bedrooms"
                                    maxLength={300}
                                    value={ask}
                                    disabled={disabled || busy !== null}
                                    onChange={(e) => setAsk(e.target.value)}
                                />
                                <button
                                    type="submit"
                                    className="bg-brand-ink inline-flex min-h-11 items-center gap-1 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                                    disabled={disabled || busy !== null || ask.trim() === '' || left === 0}
                                >
                                    {busy === 'change' ? <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" /> : null} Change it
                                </button>
                            </form>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                className="bg-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full px-6 font-semibold text-white"
                                onClick={onSeeWords}
                            >
                                <PencilLine className="size-5" aria-hidden="true" /> See and edit the headline and description
                            </button>
                            <button
                                type="button"
                                className="inline-flex min-h-11 items-center gap-1 text-sm font-semibold underline disabled:opacity-50"
                                disabled={disabled || busy !== null || left === 0}
                                onClick={() => void runDraft()}
                            >
                                <RotateCcw className="size-4" aria-hidden="true" /> Draft it again
                            </button>
                        </div>
                    </div>
                )}
            </section>
            {nudge && !draft && !working && (
                <div
                    role="region"
                    aria-label="Draft your listing"
                    className="bg-brand-ink fixed inset-x-0 bottom-0 z-40 p-3 text-white shadow-lg sm:p-4"
                >
                    <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-3">
                        <p className="font-semibold">
                            <Sparkles className="mr-1 inline size-5" aria-hidden="true" /> Your {photos} {photos === 1 ? 'photo is' : 'photos are'}{' '}
                            in. Want AI to write your listing from {photos === 1 ? 'it' : 'them'}?
                        </p>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                className="text-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full bg-white px-5 font-semibold disabled:opacity-50"
                                disabled={disabled || left === 0}
                                onClick={() => void runDraft()}
                            >
                                <Sparkles className="size-4" aria-hidden="true" /> Draft my listing now
                            </button>
                            <button type="button" className="min-h-11 px-3 text-sm font-semibold underline" onClick={() => setNudge(false)}>
                                Not now
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

/** The narrowest page the buyer preview is drawn at; narrower cards show it scaled down, as on a real phone (Sprint 74.3). */
const PAGE_WIDTH = 390;
const FRAME_HEIGHT = 512;

/**
 * The buyer preview inside the card. On a phone the card is narrower than any phone screen, so the page is drawn at
 * phone width and scaled to fit, rather than squeezed (which crowded the page's top bar).
 */
function PhoneFitFrame({ src }: { src: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState<number | null>(null);

    useEffect(() => {
        const el = box.current;
        if (!el) {
            return;
        }
        const measure = () => setWidth(el.clientWidth);
        measure();
        if (typeof ResizeObserver === 'undefined') {
            return;
        }
        const observer = new ResizeObserver(measure);
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    const scale = width !== null && width < PAGE_WIDTH ? Math.max(width, 1) / PAGE_WIDTH : 1;

    return (
        <div ref={box} className="border-brand-line overflow-hidden border-y" style={{ height: FRAME_HEIGHT }}>
            <iframe
                title="Your listing as buyers will see it"
                src={src}
                loading="lazy"
                className="block origin-top-left"
                style={
                    scale < 1
                        ? { width: PAGE_WIDTH, height: FRAME_HEIGHT / scale, transform: `scale(${scale})` }
                        : { width: '100%', height: FRAME_HEIGHT }
                }
            />
        </div>
    );
}
