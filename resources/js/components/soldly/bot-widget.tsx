import { MessageCircle, X } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';

import { Turnstile } from '@/components/soldly/turnstile';

/**
 * A website bot (Sprint 39.2): Ask Soldly on soldsolo.com.au, and (Sprint 39.3) an agency's own bot.
 * The bot answers in the chat and offers buttons; nothing is booked or sent until the visitor fills
 * the short form and ticks consent.
 */
export type BotAction = 'BOOK_DEMO' | 'START_TRIAL' | 'BOOK_CALL' | 'BOOK_APPRAISAL' | 'TALK_TO_PERSON';

interface Message {
    role: 'visitor' | 'bot' | 'person';
    text: string;
}

interface Day {
    date: string;
    label: string;
    slots: { start: string; label: string }[];
}

export interface BotWidgetProps {
    /** Where the bot's endpoints live, e.g. "/ask". */
    base: string;
    name: string;
    /** Button labels for the actions this bot offers. */
    labels?: Partial<Record<BotAction, string>>;
    /** Where "Start free trial" goes. */
    trialUrl?: string;
    /** Ask for the agency's name in forms (the main site). */
    askAgency?: boolean;
    privacyUrl?: string;
    /** Buttons shown before the bot has suggested any. */
    startActions?: BotAction[];
    /** The agent whose own site this is (their slug), so bookings go to them. */
    agent?: string | null;
}

type FormKind = 'BOOK_DEMO' | 'BOOK_CALL' | 'BOOK_APPRAISAL' | 'TALK_TO_PERSON';
const BOOKING_KIND: Partial<Record<FormKind, 'call' | 'appraisal'>> = { BOOK_CALL: 'call', BOOK_APPRAISAL: 'appraisal' };

const DEFAULT_LABELS: Record<BotAction, string> = {
    BOOK_DEMO: 'Book a demo',
    START_TRIAL: 'Start free trial',
    BOOK_CALL: 'Book a call',
    BOOK_APPRAISAL: 'Book an appraisal',
    TALK_TO_PERSON: 'Talk to a person',
};

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

async function call(url: string, method: string, body?: unknown): Promise<{ ok: boolean; status: number; json: Record<string, unknown> }> {
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    let json: Record<string, unknown> = {};
    try {
        json = (await response.json()) as Record<string, unknown>;
    } catch {
        json = {};
    }

    return { ok: response.ok, status: response.status, json };
}

const firstError = (json: Record<string, unknown>): string => {
    const errors = json.errors as Record<string, string[]> | undefined;
    return (errors && Object.values(errors)[0]?.[0]) || (json.message as string | undefined) || 'Something went wrong. Please try again.';
};

const field =
    'border-brand-line focus-visible:ring-brand-green block w-full rounded-xl border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';

/** Tappable first questions on the main site (Ask, Sprint 42 follow-up). */
const STARTERS = ['What does it cost?', 'How much could I save?', 'How does private sale work?', 'What do agents get?'];

/**
 * A bot reply with the little formatting the bot may use: **bold** and lines starting "- " as a list.
 * Rendered as text nodes, never as HTML.
 */
export function BotText({ text }: { text: string }) {
    const inline = (line: string) =>
        line
            .split(/(\*\*[^*]+\*\*)/g)
            .map((part, i) =>
                part.startsWith('**') && part.endsWith('**') && part.length > 4 ? (
                    <strong key={i}>{part.slice(2, -2)}</strong>
                ) : (
                    <span key={i}>{part.replace(/\*\*/g, '')}</span>
                ),
            );
    const blocks = text.replace(/\r\n/g, '\n').split(/\n{2,}/);

    return (
        <div className="space-y-2">
            {blocks.map((block, b) => {
                const lines = block.split('\n').filter((l) => l.trim() !== '');
                const items = lines.filter((l) => /^\s*[-•*]\s+/.test(l));
                if (items.length > 0 && items.length === lines.length) {
                    return (
                        <ul key={b} className="list-disc space-y-1 pl-5">
                            {items.map((l, i) => (
                                <li key={i}>{inline(l.replace(/^\s*[-•*]\s+/, ''))}</li>
                            ))}
                        </ul>
                    );
                }

                return (
                    <p key={b}>
                        {lines.map((l, i) => (
                            <span key={i}>
                                {i > 0 && <br />}
                                {/^\s*[-•*]\s+/.test(l) ? `• ${l.replace(/^\s*[-•*]\s+/, '')}` : inline(l.replace(/^#+\s*/, ''))}
                            </span>
                        ))}
                    </p>
                );
            })}
        </div>
    );
}

export function BotWidget({
    base,
    name,
    labels = {},
    trialUrl = '/agencies/join',
    askAgency = false,
    privacyUrl = '/privacy',
    startActions,
    agent = null,
}: BotWidgetProps) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const [conversation, setConversation] = useState<string | null>(null);
    const [messages, setMessages] = useState<Message[]>([]);
    const [actions, setActions] = useState<BotAction[]>([]);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [token, setToken] = useState('');
    const [form, setForm] = useState<null | FormKind>(null);
    const [days, setDays] = useState<Day[] | null>(null);
    const [slot, setSlot] = useState('');
    const [person, setPerson] = useState({ name: '', email: '', phone: '', agency_name: '', address: '', consent: false });
    // Sprint 61.1 (QA v13): after one form, the next one says it is reusing those details and offers to clear them.
    const [sentBefore, setSentBefore] = useState(false);
    const clearPerson = () => setPerson({ name: '', email: '', phone: '', agency_name: '', address: '', consent: false });
    const end = useRef<HTMLDivElement>(null);
    const label = (a: BotAction) => labels[a] ?? DEFAULT_LABELS[a];

    useEffect(() => {
        end.current?.scrollIntoView?.({ block: 'end' });
    }, [messages, form, days]);

    const start = async (): Promise<string | null> => {
        if (conversation) {
            return conversation;
        }
        const r = await call(`${base}/start`, 'POST', { 'cf-turnstile-response': token, ...(agent ? { agent } : {}) });
        if (!r.ok) {
            setError(r.status === 429 ? 'Too many chats just now. Try again in a minute.' : firstError(r.json));
            return null;
        }
        setConversation(r.json.id as string);
        setMessages((r.json.messages as Message[]) ?? []);
        return r.json.id as string;
    };

    const send = async (e: FormEvent | null, preset?: string) => {
        e?.preventDefault();
        const question = (preset ?? text).trim();
        if (!question || busy) {
            return;
        }
        setBusy(true);
        setError(null);
        const cid = await start();
        if (!cid) {
            setBusy(false);
            return;
        }
        setMessages((m) => [...m, { role: 'visitor', text: question }]);
        setText('');
        setActions([]);
        const r = await call(`${base}/${cid}/say`, 'POST', { text: question });
        setBusy(false);
        if (!r.ok) {
            setError(r.status === 429 ? 'You’re sending messages quickly. Wait a moment.' : firstError(r.json));
            return;
        }
        setMessages((m) => [...m, { role: 'bot', text: r.json.reply as string }]);
        setActions(((r.json.actions as BotAction[]) ?? []).filter((a) => a in DEFAULT_LABELS));
    };

    const openForm = async (a: BotAction) => {
        if (a === 'START_TRIAL') {
            window.location.href = trialUrl;
            return;
        }
        setError(null);
        const cid = await start();
        if (!cid) {
            return;
        }
        setForm(a);
        setSlot('');
        setDays(null);
        if (a !== 'TALK_TO_PERSON') {
            await loadTimes(a, cid);
        }
    };

    const loadTimes = async (a: FormKind, cid: string) => {
        const url = a === 'BOOK_DEMO' ? `${base}/demo-times` : `${base}/${cid}/times?kind=${BOOKING_KIND[a]}`;
        const r = await call(url, 'GET');
        setDays(r.ok ? ((r.json.days as Day[]) ?? []) : []);
    };

    const submitForm = async (e: FormEvent) => {
        e.preventDefault();
        if (!conversation || !form || busy) {
            return;
        }
        // Said in the chat, not only in the browser's small bubble, which testers missed (19 Dec 2026).
        if (!person.consent) {
            setError('Tick the box to let us keep your details, so we can book this and get back to you.');
            return;
        }
        setBusy(true);
        setError(null);
        const url =
            form === 'BOOK_DEMO'
                ? `${base}/${conversation}/demo`
                : form === 'TALK_TO_PERSON'
                  ? `${base}/${conversation}/details`
                  : `${base}/${conversation}/book`;
        const r = await call(url, 'POST', {
            ...person,
            ...(form !== 'TALK_TO_PERSON' ? { starts_at: slot } : {}),
            ...(BOOKING_KIND[form] ? { kind: BOOKING_KIND[form] } : {}),
        });
        setBusy(false);
        if (!r.ok) {
            setError(firstError(r.json));
            if (form !== 'TALK_TO_PERSON' && r.status === 422 && 'starts_at' in ((r.json.errors as object) ?? {})) {
                setDays(null);
                setSlot('');
                await loadTimes(form, conversation);
            }
            return;
        }
        setMessages((m) => [...m, { role: 'bot', text: r.json.reply as string }]);
        setForm(null);
        setActions([]);
        setSentBefore(true);
        setPerson((p) => ({ ...p, address: '', consent: false })); // a new form asks again before keeping details
    };

    const allActions: BotAction[] = startActions ?? (askAgency ? ['BOOK_DEMO', 'TALK_TO_PERSON'] : ['TALK_TO_PERSON']);
    const booking = form !== null && form !== 'TALK_TO_PERSON';

    return (
        <>
            {!open && (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="bg-brand-ink fixed right-4 bottom-4 z-40 inline-flex min-h-12 items-center gap-2 rounded-full px-5 font-semibold text-white shadow-lg"
                >
                    <MessageCircle className="size-5" aria-hidden="true" />
                    {name}
                </button>
            )}
            {open && (
                <section
                    role="dialog"
                    aria-labelledby={`${id}-title`}
                    className="border-brand-line fixed inset-x-2 bottom-2 z-50 flex max-h-[85vh] flex-col overflow-hidden rounded-2xl border bg-white shadow-2xl sm:inset-x-auto sm:right-4 sm:bottom-4 sm:w-[380px]"
                >
                    <header className="bg-brand-ink flex items-center justify-between gap-3 px-4 py-3 text-white">
                        <div>
                            <h2 id={`${id}-title`} className="font-semibold">
                                {name}
                            </h2>
                            <p className="text-xs text-white/75">AI assistant · a person can help any time</p>
                        </div>
                        <button type="button" onClick={() => setOpen(false)} aria-label={`Close ${name}`} className="rounded-full p-2">
                            <X className="size-5" aria-hidden="true" />
                        </button>
                    </header>
                    <div className="flex-1 space-y-3 overflow-y-auto p-4 text-sm" aria-live="polite">
                        {messages.length === 0 && (
                            <p className="bg-brand-cream rounded-2xl p-3">
                                Hi, I’m {name}, an AI assistant. Ask me anything{askAgency ? ', or book a demo' : ''}.
                            </p>
                        )}
                        {messages.length === 0 && askAgency && (
                            <div className="flex flex-wrap gap-2" aria-label="Suggested questions">
                                {STARTERS.map((q) => (
                                    <button
                                        key={q}
                                        type="button"
                                        disabled={busy}
                                        onClick={() => void send(null, q)}
                                        className="border-brand-line rounded-full border bg-white px-3 py-1.5 text-left text-xs hover:bg-gray-50"
                                    >
                                        {q}
                                    </button>
                                ))}
                            </div>
                        )}
                        {messages.map((m, i) => (
                            <div key={i} className={`rounded-2xl p-3 ${m.role === 'visitor' ? 'bg-brand-mint ml-8' : 'bg-brand-cream mr-8'}`}>
                                <span className="sr-only">{m.role === 'visitor' ? 'You: ' : `${name}: `}</span>
                                {m.role === 'visitor' ? <p className="whitespace-pre-line">{m.text}</p> : <BotText text={m.text} />}
                            </div>
                        ))}
                        {busy && !form && <p className="text-brand-muted text-xs">{name} is writing…</p>}
                        {(actions.length > 0 || messages.length <= 1) && !form && (
                            <div className="flex flex-wrap gap-2">
                                {(actions.length > 0 ? actions : allActions).map((a) => (
                                    <button
                                        key={a}
                                        type="button"
                                        onClick={() => openForm(a)}
                                        className="border-brand-ink min-h-10 rounded-full border px-4 text-sm font-semibold"
                                    >
                                        {label(a)}
                                    </button>
                                ))}
                            </div>
                        )}
                        {form && (
                            <form onSubmit={submitForm} className="border-brand-line space-y-2 rounded-2xl border p-3">
                                <h3 className="font-semibold">{label(form)}</h3>
                                {sentBefore && (person.name !== '' || person.email !== '') && (
                                    <p className="bg-brand-cream rounded-lg px-2.5 py-1.5 text-xs">
                                        Using the details you gave before ({person.name || person.email}).{' '}
                                        <button type="button" className="font-semibold underline" onClick={clearPerson}>
                                            Not you? Clear
                                        </button>
                                    </p>
                                )}
                                {booking && (
                                    <label className="block">
                                        <span className="text-brand-muted text-xs">{form === 'BOOK_DEMO' ? 'Time (Sydney)' : 'Time'}</span>
                                        {days === null ? (
                                            <p className="text-brand-muted text-xs">Finding times…</p>
                                        ) : days.length === 0 ? (
                                            <p className="text-xs">No times are free right now. Leave your details instead and we’ll call you.</p>
                                        ) : (
                                            <select required className={field} value={slot} onChange={(e) => setSlot(e.target.value)}>
                                                <option value="">Choose a time</option>
                                                {days.map((d) => (
                                                    <optgroup key={d.date} label={d.label}>
                                                        {d.slots.map((s) => (
                                                            <option key={s.start} value={s.start}>
                                                                {d.label}, {s.label}
                                                            </option>
                                                        ))}
                                                    </optgroup>
                                                ))}
                                            </select>
                                        )}
                                    </label>
                                )}
                                <input
                                    required
                                    aria-label="Your name"
                                    placeholder="Your name"
                                    className={field}
                                    value={person.name}
                                    onChange={(e) => setPerson({ ...person, name: e.target.value })}
                                />
                                <input
                                    required
                                    type="email"
                                    aria-label="Email"
                                    placeholder="Email"
                                    className={field}
                                    value={person.email}
                                    onChange={(e) => setPerson({ ...person, email: e.target.value })}
                                />
                                <input
                                    type="tel"
                                    aria-label="Mobile (optional)"
                                    placeholder="Mobile (optional)"
                                    className={field}
                                    value={person.phone}
                                    onChange={(e) => setPerson({ ...person, phone: e.target.value })}
                                />
                                {form === 'BOOK_APPRAISAL' && (
                                    <input
                                        required
                                        aria-label="Address of the home"
                                        placeholder="Address of the home"
                                        className={field}
                                        value={person.address}
                                        onChange={(e) => setPerson({ ...person, address: e.target.value })}
                                    />
                                )}
                                {askAgency && (
                                    <input
                                        aria-label="Agency (optional)"
                                        placeholder="Agency (optional)"
                                        className={field}
                                        value={person.agency_name}
                                        onChange={(e) => setPerson({ ...person, agency_name: e.target.value })}
                                    />
                                )}
                                <label className="flex items-start gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        aria-required="true"
                                        className="mt-0.5 size-4"
                                        checked={person.consent}
                                        onChange={(e) => setPerson({ ...person, consent: e.target.checked })}
                                    />
                                    <span>
                                        Keep my details and this chat so a person can get back to me. See the{' '}
                                        <a href={privacyUrl} className="underline" target="_blank" rel="noreferrer">
                                            privacy policy
                                        </a>
                                        .
                                    </span>
                                </label>
                                <div className="flex gap-2">
                                    <button
                                        type="submit"
                                        disabled={busy || (booking && !slot)}
                                        className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                                    >
                                        {booking ? 'Book it' : 'Send'}
                                    </button>
                                    <button type="button" onClick={() => setForm(null)} className="min-h-10 px-3 text-sm underline">
                                        Back
                                    </button>
                                </div>
                            </form>
                        )}
                        {error && (
                            <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800">
                                {error}
                            </p>
                        )}
                        <div ref={end} />
                    </div>
                    {!conversation && <Turnstile onToken={setToken} />}
                    <form onSubmit={send} className="border-brand-line flex gap-2 border-t p-3">
                        <label htmlFor={`${id}-text`} className="sr-only">
                            Your question
                        </label>
                        <input
                            id={`${id}-text`}
                            className={field}
                            value={text}
                            maxLength={1000}
                            placeholder="Type your question"
                            onChange={(e) => setText(e.target.value)}
                        />
                        <button
                            type="submit"
                            disabled={busy || !text.trim()}
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Send
                        </button>
                    </form>
                </section>
            )}
        </>
    );
}
