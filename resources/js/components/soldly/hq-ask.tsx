import { Sparkles } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

import { BotText } from '@/components/soldly/bot-widget';
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { useAskName } from '@/lib/ask-name';
import { postJson } from '@/lib/post-json';

type Turn = { role: 'you' | 'ask'; text: string };

const STARTERS = [
    'How many agencies signed up this month?',
    'Which trials end this week?',
    'Who are the top referrers?',
    'How do I change plan prices?',
];

/** Ask <brand> for HQ (super admins): questions about the platform, answered from live numbers. */
export function HqAskPanel() {
    const askName = useAskName();
    const [open, setOpen] = useState(false);
    const [turns, setTurns] = useState<Turn[]>([]);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        end.current?.scrollIntoView?.({ block: 'nearest' });
    }, [turns.length, busy]);

    const ask = async (e: FormEvent | null, preset?: string) => {
        e?.preventDefault();
        const question = (preset ?? text).trim();
        if (question === '' || busy) return;
        setBusy(true);
        setError(null);
        setTurns((t) => [...t, { role: 'you', text: question }]);
        setText('');
        try {
            const res = await postJson<{ answer: string }>('/admin/ask', { question, history: turns });
            setTurns((t) => [...t, { role: 'ask', text: res.answer }]);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <button
                    type="button"
                    className="bg-brand-ink fixed right-4 bottom-4 z-40 inline-flex min-h-12 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white shadow-lg"
                >
                    <Sparkles className="size-4" aria-hidden="true" />
                    {askName}
                </button>
            </SheetTrigger>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <div className="bg-brand-ink px-4 py-3 text-white">
                    <SheetTitle className="text-white">{askName}</SheetTitle>
                    <SheetDescription className="text-xs text-white/75">
                        Answers from live platform numbers. It can't change anything.
                    </SheetDescription>
                </div>
                <div className="flex-1 space-y-3 overflow-y-auto p-4 text-sm" aria-live="polite">
                    {turns.length === 0 && (
                        <>
                            <p className="bg-brand-cream rounded-2xl p-3">
                                Ask about agencies, trials, revenue, referrals, AI credits or the Academy, or how to do something in the admin.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {STARTERS.map((q) => (
                                    <button
                                        key={q}
                                        type="button"
                                        onClick={() => void ask(null, q)}
                                        className="border-brand-line rounded-full border bg-white px-3 py-1.5 text-left text-xs hover:bg-gray-50"
                                    >
                                        {q}
                                    </button>
                                ))}
                            </div>
                        </>
                    )}
                    {turns.map((t, i) => (
                        <div key={i} className={`rounded-2xl p-3 ${t.role === 'you' ? 'bg-brand-mint ml-8' : 'bg-brand-cream mr-8'}`}>
                            <span className="sr-only">{t.role === 'you' ? 'You: ' : `${askName}: `}</span>
                            {t.role === 'you' ? <p className="whitespace-pre-line">{t.text}</p> : <BotText text={t.text} />}
                        </div>
                    ))}
                    {busy && <p className="text-brand-muted text-xs">{askName} is looking…</p>}
                    {error && (
                        <p role="alert" className="text-sm text-red-700">
                            {error}
                        </p>
                    )}
                    <div ref={end} />
                </div>
                <form onSubmit={ask} className="border-brand-line flex gap-2 border-t p-3">
                    <label htmlFor="hq-ask" className="sr-only">
                        Your question
                    </label>
                    <input
                        id="hq-ask"
                        className="border-brand-line min-h-11 flex-1 rounded-xl border px-3 text-sm"
                        placeholder="Ask a question"
                        value={text}
                        maxLength={1000}
                        onChange={(e) => setText(e.target.value)}
                    />
                    <button
                        type="submit"
                        disabled={busy || text.trim() === ''}
                        className="bg-brand-ink min-h-11 rounded-xl px-4 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        Ask
                    </button>
                </form>
            </SheetContent>
        </Sheet>
    );
}
