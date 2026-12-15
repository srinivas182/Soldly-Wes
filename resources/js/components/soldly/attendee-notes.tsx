/** Notes about one attendee (Sprint 45.3): a voice note (up to 60 seconds) or typed, plus tags; AI suggests, the agent confirms. */
import { router } from '@inertiajs/react';
import { Mic, Square } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const MAX = 60;

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

export function AttendeeNotes({
    url,
    name,
    notes,
    interest,
    tags,
    tagOptions,
    interestOptions,
    voice,
}: {
    url: string;
    name: string;
    notes: string | null;
    interest: string | null;
    tags: string[];
    tagOptions: Record<string, string>;
    interestOptions: Record<string, string>;
    voice: boolean;
}) {
    const [recording, setRecording] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [status, setStatus] = useState<string | null>(null);
    const [suggest, setSuggest] = useState<{ interest: string | null; tags: string[] } | null>(null);
    const [draft, setDraft] = useState('');
    const pending = useRef<Blob[]>([]); // recordings waiting for a signal
    const recorder = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);

    const save = (data: { interest?: string | null; tags?: string[]; notes?: string | null }) =>
        router.patch(url, { interest, notes, tags, ...data }, { preserveScroll: true });

    const send = async (blob: Blob): Promise<void> => {
        if (!navigator.onLine) {
            pending.current.push(blob);
            setStatus('No signal. The note is kept and will be sent when you’re back online.');
            return;
        }
        setStatus('Typing out your note…');
        try {
            const form = new FormData();
            form.append('audio', blob, 'note.webm');
            const res = await fetch(`${url}/voice`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: form,
            });
            const json = await res.json();
            if (!res.ok) throw new Error(json.errors?.audio?.[0] ?? json.message ?? 'Something went wrong.');
            for (let i = 0; i < 40; i++) {
                await new Promise((r) => setTimeout(r, 3000));
                const p = await (await fetch(`${url}/voice/${encodeURIComponent(json.job)}`, { headers: { Accept: 'application/json' } })).json();
                if (p.status === 'done') {
                    setStatus('Note added.');
                    setSuggest(p.suggest);
                    router.reload({ only: ['attendees'] });
                    return;
                }
                if (p.status === 'failed') throw new Error(p.message);
            }
            throw new Error('That took too long. Please type the note instead.');
        } catch (e) {
            if (!navigator.onLine) {
                pending.current.push(blob);
                setStatus('No signal. The note is kept and will be sent when you’re back online.');
            } else {
                setStatus(e instanceof Error ? e.message : 'Something went wrong.');
            }
        }
    };

    useEffect(() => {
        const flush = () => {
            const waiting = pending.current.splice(0);
            waiting.forEach((b) => void send(b));
        };
        window.addEventListener('online', flush);
        return () => window.removeEventListener('online', flush);
        // send uses the latest url through closure; re-binding on url change is enough
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    useEffect(() => {
        if (!recording) return;
        const t = setInterval(() => setSeconds((s) => s + 1), 1000);
        return () => clearInterval(t);
    }, [recording]);

    useEffect(() => {
        if (recording && seconds >= MAX) recorder.current?.stop();
    }, [recording, seconds]);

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
                void send(new Blob(chunks.current, { type: rec.mimeType || 'audio/webm' }));
            };
            recorder.current = rec;
            setSeconds(0);
            rec.start();
            setRecording(true);
        } catch {
            setStatus('We couldn’t use your microphone. Type the note instead.');
        }
    };

    const toggleTag = (t: string) => save({ tags: tags.includes(t) ? tags.filter((x) => x !== t) : [...tags, t] });

    return (
        <div className="mt-2 space-y-2 text-xs sm:col-span-2">
            {notes && <p className="rounded-lg bg-white/60 p-2 whitespace-pre-line">{notes}</p>}
            <div className="flex flex-wrap gap-1.5" role="group" aria-label={`Topics ${name} mentioned`}>
                {Object.entries(tagOptions).map(([k, v]) => (
                    <button
                        key={k}
                        type="button"
                        aria-pressed={tags.includes(k)}
                        onClick={() => toggleTag(k)}
                        className={`rounded-full border px-2.5 py-1 ${tags.includes(k) ? 'border-brand-green bg-brand-mint/50 font-semibold' : 'border-brand-line bg-white'}`}
                    >
                        {v}
                    </button>
                ))}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {voice &&
                    (recording ? (
                        <button
                            type="button"
                            className="border-brand-line inline-flex min-h-9 items-center gap-1 rounded-full border bg-white px-3"
                            onClick={() => recorder.current?.stop()}
                        >
                            <Square className="size-3.5" aria-hidden="true" /> Stop ({MAX - seconds}s)
                        </button>
                    ) : (
                        <button
                            type="button"
                            className="border-brand-line inline-flex min-h-9 items-center gap-1 rounded-full border bg-white px-3"
                            onClick={() => void start()}
                        >
                            <Mic className="size-3.5" aria-hidden="true" /> Voice note about {name}
                        </button>
                    ))}
                <form
                    className="flex flex-1 gap-1.5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (draft.trim() === '') return;
                        save({ notes: [notes, draft.trim()].filter(Boolean).join('\n') });
                        setDraft('');
                    }}
                >
                    <label className="sr-only" htmlFor={`note-${url}`}>
                        Note about {name}
                    </label>
                    <input
                        id={`note-${url}`}
                        className="border-brand-line min-w-0 flex-1 rounded-lg border px-2 py-1"
                        placeholder="Or type a note"
                        value={draft}
                        maxLength={500}
                        onChange={(e) => setDraft(e.target.value)}
                    />
                    <button type="submit" className="underline">
                        Add
                    </button>
                </form>
            </div>
            {status && <p role="status">{status}</p>}
            {suggest && (suggest.interest || suggest.tags.length > 0) && (
                <div className="bg-brand-mint/30 flex flex-wrap items-center gap-2 rounded-lg p-2">
                    <span>
                        Suggested from your note:{' '}
                        {[suggest.interest ? interestOptions[suggest.interest] : null, ...suggest.tags.map((t) => tagOptions[t])]
                            .filter(Boolean)
                            .join(', ')}
                    </span>
                    <button
                        type="button"
                        className="font-semibold underline"
                        onClick={() => {
                            save({ interest: suggest.interest ?? interest, tags: Array.from(new Set([...tags, ...suggest.tags])) });
                            setSuggest(null);
                        }}
                    >
                        Use these
                    </button>
                    <button type="button" className="underline" onClick={() => setSuggest(null)}>
                        No thanks
                    </button>
                </div>
            )}
        </div>
    );
}
