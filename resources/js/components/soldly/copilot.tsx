import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { useAskName } from '@/lib/ask-name';
import { copilot, type CopilotArea, type CopilotResult, type CopilotSource, reportOutcome } from '@/lib/copilot';
import { Link, router } from '@inertiajs/react';
import { Bookmark, Loader2, Mic, Sparkles, Square, Trash2 } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

/*
 * The AI agent copilot (Sprint 14.5). It drafts and suggests; the agent checks everything and
 * sends it themselves. Every answer shows the SoldSolo records it was written from.
 */

const pill =
    'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold hover:bg-brand-cream disabled:opacity-50';
const primary = 'bg-brand-ink inline-flex min-h-10 items-center gap-1.5 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50';

interface SearchRow {
    label: string;
    detail: string | null;
    href: string | null;
}

interface Status {
    available: boolean;
    voice: boolean;
    usage: { allowance: number; used: number; left: number; topup_left: number; mine?: number };
    searches: { id: number; name: string }[];
    examples: string[];
}

export function Sources({ sources }: { sources: CopilotSource[] }) {
    if (sources.length === 0) return null;
    return (
        <div className="text-brand-muted mt-2 text-xs">
            <span className="font-semibold">Written from: </span>
            {sources.map((s, i) => (
                <span key={`${s.type}-${i}`}>
                    {i > 0 && ', '}
                    {s.href ? (
                        <Link href={s.href} className="underline">
                            {s.label}
                        </Link>
                    ) : (
                        s.label
                    )}
                </span>
            ))}
        </div>
    );
}

function Problem({ message }: { message: string | null }) {
    if (!message) return null;
    return (
        <p role="alert" className="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">
            {message}
        </p>
    );
}

function Checked({ count }: { count: number }) {
    const askName = useAskName();
    if (count === 0) return null;
    return (
        <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
            {count === 1 ? 'A figure' : `${count} figures`} didn’t match your records, so {askName} left a note to check it.
        </p>
    );
}

/** Copy-and-use helper for a drafted message. */
function DraftBox({ area, result, onUse }: { area: CopilotArea; result: CopilotResult; onUse?: (text: string) => void }) {
    const original = result.answer ?? '';
    const [text, setText] = useState(original);
    // A new draft replaces the text while rendering, not in an effect that runs a moment later and
    // could overwrite what the agent has just typed (Sprint 29.2).
    const [shown, setShown] = useState(original);
    if (shown !== original) {
        setShown(original);
        setText(original);
    }
    const use = () => {
        reportOutcome(area, result.id, text === original ? 'used' : 'edited');
        if (onUse) onUse(text);
        else void navigator.clipboard?.writeText(text);
    };
    return (
        <div className="border-brand-line mt-3 rounded-xl border bg-white p-3">
            <label className="text-brand-muted text-xs font-semibold" htmlFor={`draft-${result.id}`}>
                Draft: check it, edit it, then send it yourself
            </label>
            <textarea
                id={`draft-${result.id}`}
                className="mt-1 min-h-32 w-full rounded-lg border p-2 text-sm"
                value={text}
                onChange={(e) => setText(e.target.value)}
            />
            <Checked count={result.figures_replaced} />
            <div className="mt-2 flex flex-wrap gap-2">
                <button type="button" className={primary} onClick={use}>
                    {onUse ? 'Use this draft' : 'Copy'}
                </button>
                <button type="button" className={pill} onClick={() => reportOutcome(area, result.id, 'discarded')}>
                    Not useful
                </button>
            </div>
            <Sources sources={result.sources} />
        </div>
    );
}

/** On the inbox: drafts the next reply into the reply box. */
export function DraftReplyButton({ area, conversationId, onDraft }: { area: CopilotArea; conversationId: number; onDraft: (text: string) => void }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<CopilotResult | null>(null);
    const draft = async () => {
        setBusy(true);
        setError(null);
        try {
            setResult((await copilot<{ request: CopilotResult }>(area, `/draft/${conversationId}`, { body: {} })).request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };
    return (
        <div>
            <button type="button" className={pill} onClick={draft} disabled={busy}>
                {busy ? <Loader2 className="size-4 animate-spin" aria-hidden="true" /> : <Sparkles className="size-4" aria-hidden="true" />}
                {busy ? 'Drafting…' : 'Draft a reply'}
            </button>
            <Problem message={error} />
            {result && (
                <DraftBox
                    area={area}
                    result={result}
                    onUse={(text) => {
                        onDraft(text);
                        setResult(null);
                    }}
                />
            )}
        </div>
    );
}

interface FollowUp {
    name: string;
    reason: string;
    phone: string | null;
    email: string | null;
    href: string | null;
    draft: string;
}

/** On an inspection: who to call first, with a draft message each. */
export function FollowUps({ area, inspectionId }: { area: CopilotArea; inspectionId: number }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [people, setPeople] = useState<FollowUp[] | null>(null);
    const [result, setResult] = useState<CopilotResult | null>(null);
    const run = async () => {
        setBusy(true);
        setError(null);
        try {
            const json = await copilot<{ request: CopilotResult; people: FollowUp[] }>(area, `/follow-ups/${inspectionId}`, { body: {} });
            setPeople(json.people);
            setResult(json.request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };
    return (
        <section aria-labelledby="copilot-follow-ups" className="border-brand-line rounded-2xl border bg-white p-4">
            <h2 id="copilot-follow-ups" className="font-semibold">
                Who to follow up first
            </h2>
            <p className="text-brand-muted text-sm">
                The copilot ranks buyers by interest, price questions and repeat visits, and drafts a message for each.
            </p>
            <button type="button" className={`${pill} mt-3`} onClick={run} disabled={busy}>
                <Sparkles className="size-4" aria-hidden="true" />
                {busy ? 'Working…' : people ? 'Refresh' : 'Suggest follow-ups'}
            </button>
            <Problem message={error} />
            {people && people.length === 0 && <p className="mt-3 text-sm">{result?.answer ?? 'Nobody to follow up yet.'}</p>}
            {people && people.length > 0 && (
                <ol className="mt-3 space-y-3">
                    {people.map((p) => (
                        <li key={`${p.name}-${p.phone ?? p.email ?? ''}`} className="border-brand-line rounded-xl border p-3">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                {p.href ? (
                                    <Link href={p.href} className="font-semibold underline">
                                        {p.name}
                                    </Link>
                                ) : (
                                    <span className="font-semibold">{p.name}</span>
                                )}
                                <span className="text-brand-muted text-xs">{p.reason}</span>
                            </div>
                            {p.draft && <p className="bg-brand-cream mt-2 rounded-lg p-2 text-sm whitespace-pre-wrap">{p.draft}</p>}
                            <div className="mt-2 flex flex-wrap gap-2">
                                {p.phone && (
                                    <a className={pill} href={`tel:${p.phone.replace(/\s/g, '')}`}>
                                        Call
                                    </a>
                                )}
                                {p.phone && p.draft && (
                                    <a
                                        className={pill}
                                        href={`sms:${p.phone.replace(/\s/g, '')}?&body=${encodeURIComponent(p.draft)}`}
                                        onClick={() => result && reportOutcome(area, result.id, 'used')}
                                    >
                                        Text this
                                    </a>
                                )}
                                {p.email && p.draft && (
                                    <a
                                        className={pill}
                                        href={`mailto:${p.email}?body=${encodeURIComponent(p.draft)}`}
                                        onClick={() => result && reportOutcome(area, result.id, 'used')}
                                    >
                                        Email this
                                    </a>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            )}
            {result && <Sources sources={result.sources} />}
        </section>
    );
}

/** In the offers room: every current offer in plain words, for the vendor. */
export function OfferSummary({ area, listingId }: { area: CopilotArea; listingId: string }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<CopilotResult | null>(null);
    const run = async () => {
        setBusy(true);
        setError(null);
        try {
            setResult((await copilot<{ request: CopilotResult }>(area, `/offers/${listingId}`, { body: {} })).request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };
    return (
        <section aria-labelledby="copilot-offers" className="border-brand-line rounded-2xl border bg-white p-4">
            <h2 id="copilot-offers" className="font-semibold">
                Summary for the vendor
            </h2>
            <p className="text-brand-muted text-sm">Every current offer side by side, in plain words. It doesn’t recommend one.</p>
            <button type="button" className={`${pill} mt-3`} onClick={run} disabled={busy}>
                <Sparkles className="size-4" aria-hidden="true" />
                {busy ? 'Summarising…' : 'Summarise the offers'}
            </button>
            <Problem message={error} />
            {result && <DraftBox area={area} result={result} />}
        </section>
    );
}

interface NotesJson {
    note?: string;
    tasks?: { title: string; due: string | null }[];
    stage?: string | null;
    next_action?: string | null;
}

/** After a call or appraisal: a few lines (typed or spoken) become a note, tasks and a next step. */
export function NotesCapture({
    area,
    dealId,
    voice,
    stages,
}: {
    area: CopilotArea;
    dealId?: number;
    voice: boolean;
    stages?: Record<string, string>;
}) {
    const [text, setText] = useState('');
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<CopilotResult | null>(null);
    const [tick, setTick] = useState<{ note: boolean; tasks: number[]; stage: boolean; next_action: boolean }>({
        note: true,
        tasks: [],
        stage: false,
        next_action: false,
    });
    const [saved, setSaved] = useState<string | null>(null);
    const [recording, setRecording] = useState(false);
    const recorder = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);

    const show = (r: CopilotResult) => {
        setResult(r);
        const json = (r.json ?? {}) as NotesJson;
        setTick({ note: Boolean(json.note) && dealId !== undefined, tasks: (json.tasks ?? []).map((_, i) => i), stage: false, next_action: false });
    };

    const poll = async (id: number, tries = 0): Promise<void> => {
        const { request } = await copilot<{ request: CopilotResult }>(area, `/requests/${id}`);
        if (request.status === 'transcribing' && tries < 60) {
            await new Promise((r) => setTimeout(r, 3000));
            return poll(id, tries + 1);
        }
        if (request.status === 'failed') throw new Error(request.answer ?? 'That voice note couldn’t be turned into text.');
        show(request);
    };

    const send = async (body: object | FormData, label: string) => {
        setBusy(label);
        setError(null);
        setSaved(null);
        try {
            const { request } = await copilot<{ request: CopilotResult }>(area, '/notes', { body });
            if (request.status === 'transcribing') await poll(request.id);
            else show(request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(null);
        }
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (text.trim() !== '') void send({ text, deal_id: dealId ?? null }, 'Tidying your notes…');
    };

    const toggleRecording = async () => {
        if (recording) {
            recorder.current?.stop();
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const r = new MediaRecorder(stream);
            chunks.current = [];
            r.ondataavailable = (ev) => chunks.current.push(ev.data);
            r.onstop = () => {
                stream.getTracks().forEach((t) => t.stop());
                setRecording(false);
                const blob = new Blob(chunks.current, { type: r.mimeType || 'audio/webm' });
                const form = new FormData();
                form.append('audio', blob, 'note.webm');
                if (dealId !== undefined) form.append('deal_id', String(dealId));
                void send(form, 'Turning your voice note into text…');
            };
            recorder.current = r;
            r.start();
            setRecording(true);
        } catch {
            setError('SoldSolo can’t use your microphone. Check your browser’s permission, or type your note.');
        }
    };

    const apply = async () => {
        if (!result) return;
        setBusy('Saving…');
        try {
            const json = await copilot<{ saved: string[] }>(area, `/requests/${result.id}/apply`, { body: tick });
            setSaved(json.saved.length === 0 ? 'Nothing saved.' : 'Saved. You’ll see it on the prospect and in My day.');
            setResult(null);
            setText('');
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(null);
        }
    };

    const json = (result?.json ?? {}) as NotesJson;

    return (
        <section aria-labelledby="copilot-notes" className="border-brand-line rounded-2xl border bg-white p-4">
            <h2 id="copilot-notes" className="font-semibold">
                Notes after a call or appraisal
            </h2>
            <p className="text-brand-muted text-sm">
                Jot a few lines{voice ? ' or record a voice note' : ''}. The copilot tidies it up and suggests tasks. You choose what to save.
            </p>
            <form onSubmit={submit} className="mt-3">
                <label htmlFor={`notes-${dealId ?? 'day'}`} className="sr-only">
                    Your notes
                </label>
                <textarea
                    id={`notes-${dealId ?? 'day'}`}
                    className="min-h-24 w-full rounded-lg border p-2 text-sm"
                    placeholder="e.g. Met Kim and Lee, want to list in Feb, send appraisal tomorrow"
                    value={text}
                    onChange={(e) => setText(e.target.value)}
                    maxLength={4000}
                />
                <div className="mt-2 flex flex-wrap gap-2">
                    <button type="submit" className={primary} disabled={busy !== null || text.trim() === ''}>
                        <Sparkles className="size-4" aria-hidden="true" />
                        Tidy my notes
                    </button>
                    {voice && (
                        <button type="button" className={pill} onClick={toggleRecording} disabled={busy !== null} aria-pressed={recording}>
                            {recording ? <Square className="size-4" aria-hidden="true" /> : <Mic className="size-4" aria-hidden="true" />}
                            {recording ? 'Stop and send' : 'Record a voice note'}
                        </button>
                    )}
                </div>
            </form>
            {busy && (
                <p className="text-brand-muted mt-2 text-sm" role="status">
                    {busy}
                </p>
            )}
            <Problem message={error} />
            {saved && (
                <p className="mt-2 text-sm" role="status">
                    {saved}
                </p>
            )}
            {result && (
                <fieldset className="border-brand-line mt-3 space-y-2 rounded-xl border p-3">
                    <legend className="px-1 text-sm font-semibold">Choose what to save</legend>
                    {json.note && dealId !== undefined && (
                        <label className="flex gap-2 text-sm">
                            <input type="checkbox" checked={tick.note} onChange={(e) => setTick({ ...tick, note: e.target.checked })} />
                            <span>
                                <span className="font-semibold">Note: </span>
                                {json.note}
                            </span>
                        </label>
                    )}
                    {json.note && dealId === undefined && <p className="bg-brand-cream rounded-lg p-2 text-sm">{json.note}</p>}
                    {(json.tasks ?? []).map((t, i) => (
                        <label key={i} className="flex gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={tick.tasks.includes(i)}
                                onChange={(e) =>
                                    setTick({ ...tick, tasks: e.target.checked ? [...tick.tasks, i] : tick.tasks.filter((x) => x !== i) })
                                }
                            />
                            <span>
                                <span className="font-semibold">Task: </span>
                                {t.title}
                                {t.due ? ` (due ${t.due})` : ''}
                            </span>
                        </label>
                    ))}
                    {json.stage && dealId !== undefined && (
                        <label className="flex gap-2 text-sm">
                            <input type="checkbox" checked={tick.stage} onChange={(e) => setTick({ ...tick, stage: e.target.checked })} />
                            <span>
                                <span className="font-semibold">Move to: </span>
                                {stages?.[json.stage] ?? json.stage}
                            </span>
                        </label>
                    )}
                    {json.next_action && dealId !== undefined && (
                        <label className="flex gap-2 text-sm">
                            <input type="checkbox" checked={tick.next_action} onChange={(e) => setTick({ ...tick, next_action: e.target.checked })} />
                            <span>
                                <span className="font-semibold">Next step: </span>
                                {json.next_action}
                            </span>
                        </label>
                    )}
                    <div className="flex flex-wrap gap-2 pt-1">
                        <button type="button" className={primary} onClick={apply} disabled={busy !== null}>
                            Save what’s ticked
                        </button>
                        <button
                            type="button"
                            className={pill}
                            onClick={() => {
                                reportOutcome(area, result.id, 'discarded');
                                setResult(null);
                            }}
                        >
                            Discard
                        </button>
                    </div>
                </fieldset>
            )}
        </section>
    );
}

/** On My day: the morning brief. Opens on demand; the 7am email has the same content. */
export function MorningBriefCard({ area }: { area: CopilotArea }) {
    const [brief, setBrief] = useState<CopilotResult | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const load = async (refresh = false) => {
        setBusy(true);
        setError(null);
        try {
            setBrief((await copilot<{ request: CopilotResult }>(area, `/brief${refresh ? '?refresh=1' : ''}`)).request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };
    return (
        <section aria-labelledby="copilot-brief" className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="copilot-brief" className="font-semibold">
                    Your morning brief
                </h2>
                <button type="button" className={pill} onClick={() => load(brief !== null)} disabled={busy}>
                    {busy ? 'Loading…' : brief ? 'Refresh' : 'Show my brief'}
                </button>
            </div>
            <Problem message={error} />
            {brief && (
                <div className="mt-3 space-y-3 text-sm">
                    <p>{brief.answer}</p>
                    {(brief.top ?? []).length > 0 && (
                        <ol className="list-decimal space-y-1 pl-5">
                            {(brief.top ?? []).map((t, i) => (
                                <li key={i}>
                                    {t.href ? (
                                        <Link href={t.href} className="font-semibold underline">
                                            {t.title}
                                        </Link>
                                    ) : (
                                        <span className="font-semibold">{t.title}</span>
                                    )}
                                    {t.why && <span className="text-brand-muted"> ({t.why})</span>}
                                </li>
                            ))}
                        </ol>
                    )}
                    {(brief.appointments ?? []).map((a, i) => (
                        <div key={i}>
                            <p className="font-semibold">
                                {new Date(a.at).toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit', timeZone: 'Australia/Sydney' })}{' '}
                                {a.kind}: {a.title}
                            </p>
                            {a.brief && <p className="text-brand-muted">{a.brief}</p>}
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

/** The panel on every agent and agency page: ask a question or search your own records. */
export function CopilotPanel({ area }: { area: CopilotArea }) {
    const askName = useAskName();
    const [open, setOpen] = useState(false);
    const [status, setStatus] = useState<Status | null>(null);
    const [question, setQuestion] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [answer, setAnswer] = useState<CopilotResult | null>(null);
    const [results, setResults] = useState<{ rows: SearchRow[]; query: Record<string, unknown> | null; description: string | null } | null>(null);
    const [action, setAction] = useState<(ActionCard & { request: number }) | null>(null);
    const [listening, setListening] = useState(false);
    const recorder = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);

    useEffect(() => {
        if (!open || status) return;
        copilot<Status>(area, '')
            .then(setStatus)
            .catch((e: Error) => setError(e.message));
    }, [open, status, area]);

    const ask = async (q: string) => {
        if (q.trim() === '') return;
        setBusy(true);
        setError(null);
        setAnswer(null);
        setResults(null);
        setAction(null);
        try {
            const json = await copilot<{
                request: CopilotResult;
                results: SearchRow[] | null;
                query: Record<string, unknown> | null;
                description: string | null;
                action?: ActionCard | null;
            }>(area, '/ask', {
                body: { question: q, page: window.location.pathname },
            });
            if (json.action) setAction({ ...json.action, request: json.request.id });
            else if (json.results) setResults({ rows: json.results, query: json.query, description: json.description });
            else setAnswer(json.request);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const runSaved = async (id: number, name: string) => {
        setBusy(true);
        setError(null);
        setAnswer(null);
        try {
            const json = await copilot<{ results: SearchRow[] }>(area, `/searches/${id}`);
            setResults({ rows: json.results, query: null, description: name });
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const save = async () => {
        if (!results?.query) return;
        try {
            const json = await copilot<{ search: { id: number; name: string } }>(area, '/searches', {
                body: { name: results.description ?? question, query: results.query },
            });
            setStatus((s) => (s ? { ...s, searches: [...s.searches, json.search] } : s));
            setResults({ ...results, query: null });
        } catch (e) {
            setError((e as Error).message);
        }
    };

    const remove = async (id: number) => {
        try {
            await copilot(area, `/searches/${id}`, { method: 'DELETE' });
            setStatus((s) => (s ? { ...s, searches: s.searches.filter((x) => x.id !== id) } : s));
        } catch (e) {
            setError((e as Error).message);
        }
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <button
                    type="button"
                    data-tour="copilot"
                    className="bg-brand-ink fixed right-4 bottom-4 z-40 inline-flex min-h-12 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white shadow-lg"
                >
                    <Sparkles className="size-4" aria-hidden="true" />
                    {askName}
                </button>
            </SheetTrigger>
            <SheetContent side="right" className="w-full overflow-y-auto p-5 sm:max-w-md">
                <SheetTitle>{askName}</SheetTitle>
                <SheetDescription>Ask about this page, or search your own buyers, listings and offers. It suggests; you decide.</SheetDescription>
                {status && !status.available && (
                    <p className="mt-3 rounded-lg bg-amber-50 p-3 text-sm">The copilot isn’t switched on yet. Searches still work.</p>
                )}
                <form
                    className="mt-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void ask(question);
                    }}
                >
                    <label htmlFor="copilot-question" className="text-sm font-semibold">
                        Your question
                    </label>
                    <textarea
                        id="copilot-question"
                        className="mt-1 min-h-20 w-full rounded-lg border p-2 text-sm"
                        value={question}
                        maxLength={600}
                        onChange={(e) => setQuestion(e.target.value)}
                    />
                    <div className="mt-2 flex gap-2">
                        <button type="submit" className={primary} disabled={busy || question.trim() === ''}>
                            {busy ? 'Thinking…' : 'Ask'}
                        </button>
                        {status?.voice && typeof MediaRecorder !== 'undefined' && (
                            <button
                                type="button"
                                className={`inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 text-sm font-semibold ${listening ? 'border-red-600 bg-red-600 text-white' : 'border-brand-line'}`}
                                aria-pressed={listening}
                                disabled={busy}
                                onClick={async () => {
                                    if (listening) {
                                        recorder.current?.stop();
                                        return;
                                    }
                                    try {
                                        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                                        const r = new MediaRecorder(stream);
                                        chunks.current = [];
                                        r.ondataavailable = (ev) => chunks.current.push(ev.data);
                                        r.onstop = async () => {
                                            stream.getTracks().forEach((t) => t.stop());
                                            setListening(false);
                                            setBusy(true);
                                            try {
                                                const form = new FormData();
                                                form.append('audio', new Blob(chunks.current, { type: r.mimeType || 'audio/webm' }), 'ask.webm');
                                                let { request } = await copilot<{ request: CopilotResult }>(area, '/transcribe', { body: form });
                                                for (let i = 0; request.status === 'transcribing' && i < 60; i++) {
                                                    await new Promise((res) => setTimeout(res, 3000));
                                                    ({ request } = await copilot<{ request: CopilotResult }>(area, `/requests/${request.id}`));
                                                }
                                                if (request.status !== 'done' || !request.answer)
                                                    throw new Error(request.answer ?? 'That couldn’t be heard. Type instead.');
                                                setQuestion(request.answer);
                                                setBusy(false);
                                                void ask(request.answer);
                                            } catch (e) {
                                                setError((e as Error).message);
                                                setBusy(false);
                                            }
                                        };
                                        recorder.current = r;
                                        r.start();
                                        setListening(true);
                                    } catch {
                                        setError('Soldly can’t use your microphone. Check your browser’s permission, or type instead.');
                                    }
                                }}
                            >
                                <Mic className="size-4" aria-hidden="true" />
                                {listening ? 'Stop' : 'Speak'}
                            </button>
                        )}
                    </div>
                </form>
                {status && !answer && !results && (
                    <div className="mt-4">
                        <p className="text-brand-muted text-xs font-semibold">Try</p>
                        <ul className="mt-1 space-y-1">
                            {status.examples.map((ex) => (
                                <li key={ex}>
                                    <button
                                        type="button"
                                        className="text-left text-sm underline"
                                        onClick={() => {
                                            setQuestion(ex);
                                            void ask(ex);
                                        }}
                                    >
                                        {ex}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <Problem message={error} />
                {action && (area === 'agent' || area === 'agency') && (
                    <ActionConfirm
                        area={area}
                        card={action}
                        onDone={(message) => {
                            setAction(null);
                            setAnswer({ id: action.request, answer: message, sources: [], figures_replaced: 0 } as unknown as CopilotResult);
                            router.reload();
                        }}
                        onCancel={() => setAction(null)}
                    />
                )}
                {answer && (
                    <div className="bg-brand-cream mt-4 rounded-xl p-3 text-sm">
                        <p className="whitespace-pre-wrap">{answer.answer}</p>
                        <Checked count={answer.figures_replaced} />
                        <Sources sources={answer.sources} />
                    </div>
                )}
                {results && (
                    <div className="mt-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-sm font-semibold">
                                {results.rows.length} found{results.description ? `: ${results.description}` : ''}
                            </p>
                            {results.query && (
                                <button type="button" className={pill} onClick={save}>
                                    <Bookmark className="size-4" aria-hidden="true" />
                                    Save this search
                                </button>
                            )}
                        </div>
                        <ul className="mt-2 divide-y rounded-xl border bg-white">
                            {results.rows.map((r, i) => (
                                <li key={i} className="p-3 text-sm">
                                    {r.href ? (
                                        <Link href={r.href} className="font-semibold underline" onClick={() => setOpen(false)}>
                                            {r.label}
                                        </Link>
                                    ) : (
                                        <span className="font-semibold">{r.label}</span>
                                    )}
                                    {r.detail && <p className="text-brand-muted text-xs">{r.detail}</p>}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {status && status.searches.length > 0 && (
                    <div className="mt-6">
                        <h3 className="text-sm font-semibold">Saved searches</h3>
                        <ul className="mt-1 space-y-1">
                            {status.searches.map((s) => (
                                <li key={s.id} className="flex items-center justify-between gap-2">
                                    <button type="button" className="text-left text-sm underline" onClick={() => runSaved(s.id, s.name)}>
                                        {s.name}
                                    </button>
                                    <button
                                        type="button"
                                        className="inline-flex size-10 items-center justify-center"
                                        aria-label={`Delete saved search ${s.name}`}
                                        onClick={() => remove(s.id)}
                                    >
                                        <Trash2 className="size-4" aria-hidden="true" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {status && (
                    <p className="text-brand-muted mt-6 text-xs">
                        Your agency has {status.usage.left} AI credits left this month
                        {status.usage.mine !== undefined ? ` (you’ve used ${status.usage.mine})` : ''}. Each copilot request uses one; searches and
                        your morning brief are free.
                    </p>
                )}
            </SheetContent>
        </Sheet>
    );
}

interface ActionCard {
    kind: string;
    summary: string;
    choices: { id: number; label: string }[];
    done: boolean;
    results?: { label: string; detail: string | null; href: string | null }[];
}

/** An Ask Soldly confirm card (Sprint 50.10): what will change, who it is (when more than one matched), Do it or Cancel. */
export function ActionConfirm({
    area,
    card,
    onDone,
    onCancel,
}: {
    area: 'agent' | 'agency';
    card: ActionCard & { request: number };
    onDone: (message: string) => void;
    onCancel: () => void;
}) {
    const [choice, setChoice] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (card.done) {
        return (
            <div className="bg-brand-cream mt-4 rounded-xl p-3 text-sm">
                <p className="font-semibold">{card.summary}</p>
                {(card.results ?? []).length > 0 && (
                    <ul className="mt-2 space-y-1">
                        {(card.results ?? []).map((r) => (
                            <li key={`${r.label}${r.href}`}>
                                {r.href ? (
                                    <a href={r.href} className="underline">
                                        {r.label}
                                    </a>
                                ) : (
                                    r.label
                                )}
                                {r.detail && <span className="text-brand-muted"> · {r.detail}</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        );
    }

    return (
        <div role="group" aria-label="Confirm the change" className="border-brand-green mt-4 rounded-xl border-2 bg-white p-3 text-sm">
            <p className="text-brand-muted text-xs font-semibold tracking-wide uppercase">Check before it changes</p>
            <p className="mt-1 font-semibold">{card.summary}</p>
            {card.choices.length > 0 && (
                <fieldset className="mt-2">
                    <legend className="text-sm">Which one?</legend>
                    {card.choices.map((c) => (
                        <label key={c.id} className="mt-1 flex items-center gap-2">
                            <input type="radio" name="crm-choice" checked={choice === c.id} onChange={() => setChoice(c.id)} /> {c.label}
                        </label>
                    ))}
                </fieldset>
            )}
            {error && <p className="mt-2 text-red-700">{error}</p>}
            <div className="mt-3 flex gap-2">
                <button
                    type="button"
                    className="bg-brand-green rounded-lg px-4 py-2 font-semibold text-white disabled:opacity-50"
                    disabled={busy || (card.choices.length > 0 && choice === null)}
                    onClick={async () => {
                        setBusy(true);
                        setError(null);
                        try {
                            const done = await copilot<{ done: string; href: string | null }>(area, `/requests/${card.request}/confirm`, {
                                body: { choice },
                            });
                            onDone(done.done);
                        } catch (e) {
                            setError((e as Error).message);
                        } finally {
                            setBusy(false);
                        }
                    }}
                >
                    Do it
                </button>
                <button type="button" className="border-brand-line rounded-lg border px-4 py-2" onClick={onCancel}>
                    Cancel
                </button>
            </div>
        </div>
    );
}
