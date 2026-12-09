import { MessageCircle, Send, Trash2, X } from 'lucide-react';
import { type FormEventHandler, useCallback, useEffect, useRef, useState } from 'react';

export interface ChatMessage {
    id: number;
    from: string;
    body: string;
    at: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green block w-full rounded-xl border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

async function call(url: string, method: string, body?: unknown): Promise<{ ok: boolean; json: Record<string, unknown> }> {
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

    return { ok: response.ok, json };
}

/** Ask about the listing in a chat. The seller or agent (and, when on, the AI assistant) answers here. */
export function ListingChat({ url, assistant }: { url: string; assistant: boolean }) {
    const key = `soldly-chat:${url}`;
    const [open, setOpen] = useState(false);
    const [token, setToken] = useState<string | null>(() => {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    });
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [details, setDetails] = useState({ name: '', email: '', phone: '' });
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const endRef = useRef<HTMLLIElement>(null);

    const remember = (value: string | null) => {
        setToken(value);
        try {
            if (value) window.localStorage.setItem(key, value);
            else window.localStorage.removeItem(key);
        } catch {
            // private browsing: the chat still works until the page is closed
        }
    };

    const load = useCallback(async () => {
        if (!token) return;
        const { ok, json } = await call(`${url}/assistant/${token}`, 'GET');
        if (ok) setMessages((json.messages as ChatMessage[]) ?? []);
        else remember(null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [token, url]);

    useEffect(() => {
        if (!open || !token) return;
        void load();
        const timer = window.setInterval(() => void load(), 8000);
        return () => window.clearInterval(timer);
    }, [open, token, load]);

    useEffect(() => endRef.current?.scrollIntoView?.({ block: 'end' }), [messages.length]);

    const send: FormEventHandler = async (e) => {
        e.preventDefault();
        if (text.trim() === '') return;
        setBusy(true);
        setError(null);
        const { ok, json } = token
            ? await call(`${url}/assistant/${token}`, 'POST', { message: text })
            : await call(`${url}/assistant`, 'POST', { ...details, message: text });
        setBusy(false);
        if (!ok) {
            const errors = (json.errors as Record<string, string[]>) ?? {};
            setError(Object.values(errors)[0]?.[0] ?? 'That did not send. Please try again.');
            return;
        }
        if (!token && typeof json.token === 'string') remember(json.token);
        setMessages((json.messages as ChatMessage[]) ?? []);
        setText('');
    };

    const forget = async () => {
        if (token && window.confirm('Delete this chat?')) {
            await call(`${url}/assistant/${token}`, 'DELETE');
            remember(null);
            setMessages([]);
        }
    };

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="border-brand-line flex min-h-11 w-full items-center justify-center gap-2 rounded-full border bg-white px-6 font-semibold"
            >
                <MessageCircle className="size-5" aria-hidden /> Ask a question
            </button>
        );
    }

    return (
        <section aria-label="Chat about this property" className="border-brand-line rounded-2xl border bg-white">
            <header className="border-brand-line flex items-center justify-between border-b px-4 py-3">
                <h2 className="font-semibold">Ask a question</h2>
                <div className="flex gap-1">
                    {token && (
                        <button type="button" onClick={() => void forget()} className="text-brand-muted rounded p-1" aria-label="Delete this chat">
                            <Trash2 className="size-4" aria-hidden />
                        </button>
                    )}
                    <button type="button" onClick={() => setOpen(false)} className="text-brand-muted rounded p-1" aria-label="Close chat">
                        <X className="size-4" aria-hidden />
                    </button>
                </div>
            </header>
            <p className="text-brand-muted px-4 pt-3 text-xs">
                {assistant
                    ? 'An AI assistant answers from the listing details straight away; the seller or agent sees the chat and can reply too.'
                    : 'The seller or agent replies here and by email.'}
            </p>
            <ol className="max-h-80 space-y-2 overflow-y-auto px-4 py-3" aria-live="polite">
                {messages.map((m) => (
                    <li key={m.id} className={m.from === 'You' ? 'text-right' : ''}>
                        <span
                            className={`inline-block max-w-[90%] rounded-2xl px-3 py-2 text-left text-sm whitespace-pre-wrap ${m.from === 'You' ? 'bg-brand-mint' : 'bg-brand-cream'}`}
                        >
                            <span className="text-brand-muted block text-xs">{m.from}</span>
                            {m.body}
                        </span>
                    </li>
                ))}
                <li ref={endRef} />
            </ol>
            <form onSubmit={(e) => void send(e)} className="border-brand-line grid gap-2 border-t p-3">
                {!token && (
                    <>
                        <label className="text-xs font-medium">
                            Your name
                            <input
                                className={field}
                                value={details.name}
                                onChange={(e) => setDetails({ ...details, name: e.target.value })}
                                autoComplete="name"
                            />
                        </label>
                        <label className="text-xs font-medium">
                            Email
                            <input
                                type="email"
                                className={field}
                                value={details.email}
                                onChange={(e) => setDetails({ ...details, email: e.target.value })}
                                autoComplete="email"
                            />
                        </label>
                    </>
                )}
                <label className="text-xs font-medium">
                    <span className="sr-only">Your question</span>
                    <textarea
                        rows={2}
                        className={field}
                        placeholder="e.g. Is there off-street parking?"
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                    />
                </label>
                {error && (
                    <p role="alert" className="text-tone-red-fg text-sm">
                        {error}
                    </p>
                )}
                <button
                    type="submit"
                    disabled={busy || text.trim() === ''}
                    className="bg-brand-ink inline-flex min-h-10 items-center justify-center gap-1 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                >
                    <Send className="size-4" aria-hidden /> {busy ? 'Sending…' : 'Send'}
                </button>
            </form>
        </section>
    );
}
