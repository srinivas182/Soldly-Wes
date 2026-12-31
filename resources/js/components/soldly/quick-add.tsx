import { useForm } from '@inertiajs/react';
import { Mic, Plus, Square, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';
import { copilot } from '@/lib/copilot';

interface Match {
    id: number;
    name: string;
    email: string | null;
    mobile: string | null;
    kind: string;
}

interface Understood {
    type?: 'seller' | 'buyer';
    name?: string;
    phone?: string | null;
    email?: string | null;
    address?: string | null;
    note?: string;
    follow_up?: string | null;
    due?: string | null;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

/**
 * Quick add from anywhere (Sprint 50.7). The window is put on the page body: the top bar's blur would otherwise
 * clip a full-screen window to the bar.: a new seller or buyer in one line, or by saying a few words. The same person
 * is matched to their contact before saving; what was said fills the form for the agent to check, then Add.
 */
export function QuickAdd({ area, compact = false, floating = false }: { area: 'agent' | 'agency'; compact?: boolean; floating?: boolean }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                aria-label="Quick add a seller or buyer"
                className={`bg-brand-green inline-flex items-center gap-1.5 font-semibold text-white hover:opacity-90 ${
                    floating
                        ? 'size-14 justify-center rounded-full shadow-lg'
                        : compact
                          ? 'size-10 justify-center rounded-lg'
                          : 'min-h-10 rounded-lg px-3 text-sm'
                }`}
                onClick={() => setOpen(true)}
            >
                <Plus className={floating ? 'size-6' : 'size-[18px]'} aria-hidden="true" />
                {!compact && !floating && <span aria-hidden="true">Add</span>}
            </button>
            {open && typeof document !== 'undefined' && createPortal(<QuickAddDialog area={area} onClose={() => setOpen(false)} />, document.body)}
        </>
    );
}

export function QuickAddDialog({ area, onClose }: { area: 'agent' | 'agency'; onClose: () => void }) {
    const form = useForm({ type: 'seller' as 'seller' | 'buyer', name: '', phone: '', email: '', address: '', note: '', follow_up: '', due: '' });
    useLockBodyScroll();
    const [matches, setMatches] = useState<Match[]>([]);
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [recording, setRecording] = useState(false);
    const [voice, setVoice] = useState(false);
    const recorder = useRef<MediaRecorder | null>(null);
    const chunks = useRef<Blob[]>([]);

    useEffect(() => {
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', esc);
        copilot<{ voice?: boolean }>(area, '/')
            .then((s) => setVoice(Boolean(s.voice) && typeof MediaRecorder !== 'undefined'))
            .catch(() => setVoice(false));
        return () => window.removeEventListener('keydown', esc);
    }, [area, onClose]);

    // The same person already in contacts? Checked as the mobile or email is typed.
    useEffect(() => {
        const { phone, email } = form.data;
        if (phone.replace(/\D/g, '').length < 8 && !email.includes('@')) {
            setMatches([]);
            return;
        }
        const t = window.setTimeout(() => {
            fetch(`/${area}/quick-add/match?${new URLSearchParams({ phone, email })}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : { matches: [] }))
                .then((j: { matches: Match[] }) => setMatches(j.matches ?? []))
                .catch(() => setMatches([]));
        }, 400);
        return () => window.clearTimeout(t);
    }, [area, form.data.phone, form.data.email]); // eslint-disable-line react-hooks/exhaustive-deps

    const fill = (u: Understood) => {
        form.setData((d) => ({
            ...d,
            type: u.type === 'buyer' ? 'buyer' : 'seller',
            name: u.name ?? d.name,
            phone: u.phone ?? d.phone,
            email: u.email ?? d.email,
            address: u.address ?? d.address,
            note: u.note ?? d.note,
            follow_up: u.follow_up ?? d.follow_up,
            due: u.due ?? d.due,
        }));
    };

    const understand = async (body: object | FormData, label: string) => {
        setBusy(label);
        setError(null);
        try {
            let { request } = await copilot<{ request: { id: number; status: string; json?: Understood; answer?: string } }>(area, '/quick-add', {
                body,
            });
            for (let i = 0; request.status === 'transcribing' && i < 60; i++) {
                await new Promise((r) => setTimeout(r, 3000));
                ({ request } = await copilot<{ request: typeof request }>(area, `/requests/${request.id}`));
            }
            if (request.status === 'failed') throw new Error(request.answer ?? 'That couldn’t be understood. Type the details instead.');
            fill(request.json ?? {});
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(null);
        }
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
                const data = new FormData();
                data.append('audio', new Blob(chunks.current, { type: r.mimeType || 'audio/webm' }), 'quick-add.webm');
                void understand(data, 'Listening to what you said…');
            };
            recorder.current = r;
            r.start();
            setRecording(true);
        } catch {
            setError('Soldly can’t use your microphone. Check your browser’s permission, or type instead.');
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/30 p-4 sm:items-center">
            <div role="dialog" aria-modal="true" aria-labelledby="quick-add-title" className="w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl">
                <div className="flex items-start justify-between gap-3">
                    <h2 id="quick-add-title" className="text-lg font-semibold">
                        Quick add
                    </h2>
                    <button type="button" aria-label="Close" className="hover:bg-brand-mint rounded-full p-1.5" onClick={onClose}>
                        <X className="size-5" aria-hidden="true" />
                    </button>
                </div>

                <section aria-label="Say or type it" className="bg-brand-mint mt-3 rounded-xl p-3">
                    <p className="text-sm">
                        {voice ? 'Hold a thought? Say it or type it, and we’ll fill in the form.' : 'Type a few words and we’ll fill in the form.'}
                    </p>
                    <div className="mt-2 flex gap-2">
                        <label className="min-w-0 flex-1 text-sm">
                            <span className="sr-only">What happened</span>
                            <input
                                className={field}
                                value={words}
                                onChange={(e) => setWords(e.target.value)}
                                placeholder="Met Kim at 12 Wren St, wants to sell in March, call Friday"
                            />
                        </label>
                        <button
                            type="button"
                            disabled={busy !== null || words.trim() === ''}
                            className="border-brand-line mt-1 rounded-xl border bg-white px-3 text-sm font-semibold disabled:opacity-50"
                            onClick={() => understand({ text: words }, 'Filling in the form…')}
                        >
                            Fill in
                        </button>
                        {voice && (
                            <button
                                type="button"
                                aria-pressed={recording}
                                aria-label={recording ? 'Stop and fill in' : 'Speak instead'}
                                disabled={busy !== null}
                                className={`mt-1 inline-flex size-10 items-center justify-center rounded-xl ${recording ? 'bg-red-600 text-white' : 'bg-brand-green text-white'}`}
                                onClick={toggleRecording}
                            >
                                {recording ? <Square className="size-4" aria-hidden="true" /> : <Mic className="size-4" aria-hidden="true" />}
                            </button>
                        )}
                    </div>
                    {busy && (
                        <p role="status" className="mt-2 text-sm">
                            {busy}
                        </p>
                    )}
                    {error && <p className="mt-2 text-sm text-red-700">{error}</p>}
                </section>

                <form
                    className="mt-4 grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, due: d.due || null }));
                        form.post(`/${area}/quick-add`, { onSuccess: onClose });
                    }}
                >
                    <div className="flex gap-2" role="radiogroup" aria-label="Who is it?">
                        {(['seller', 'buyer'] as const).map((t) => (
                            <button
                                key={t}
                                type="button"
                                role="radio"
                                aria-checked={form.data.type === t}
                                className={`rounded-full border px-4 py-1.5 text-sm font-medium ${form.data.type === t ? 'bg-brand-green border-brand-green text-white' : 'border-brand-line bg-white'}`}
                                onClick={() => form.setData('type', t)}
                            >
                                {t === 'seller' ? 'Seller' : 'Buyer'}
                            </button>
                        ))}
                    </div>
                    <label className="text-sm font-medium">
                        Name
                        <input className={field} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        {form.errors.name && <span className="text-xs text-red-700">{form.errors.name}</span>}
                    </label>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm font-medium">
                            Mobile
                            <input type="tel" className={field} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                            {form.errors.phone && <span className="text-xs text-red-700">{form.errors.phone}</span>}
                        </label>
                        <label className="text-sm font-medium">
                            Email
                            <input type="email" className={field} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </label>
                    </div>
                    {matches.length > 0 && (
                        <p role="status" className="rounded-xl bg-amber-50 p-3 text-sm">
                            Already in your contacts: <strong>{matches[0].name}</strong> ({matches[0].kind}). Adding them again keeps one contact and
                            adds these details.
                        </p>
                    )}
                    {form.data.type === 'seller' && (
                        <label className="text-sm font-medium">
                            Address of their home
                            <input className={field} required value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                            {form.errors.address && <span className="text-xs text-red-700">{form.errors.address}</span>}
                        </label>
                    )}
                    <label className="text-sm font-medium">
                        Note (optional)
                        <textarea rows={2} className={field} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-[1fr_10rem]">
                        <label className="text-sm font-medium">
                            Follow up (optional)
                            <input
                                className={field}
                                value={form.data.follow_up}
                                onChange={(e) => form.setData('follow_up', e.target.value)}
                                placeholder="Call back"
                            />
                        </label>
                        <label className="text-sm font-medium">
                            On
                            <input type="date" className={field} value={form.data.due} onChange={(e) => form.setData('due', e.target.value)} />
                        </label>
                    </div>
                    <div className="flex gap-2">
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                            Add {form.data.type === 'seller' ? 'to the pipeline' : 'to contacts'}
                        </button>
                        <button type="button" className="border-brand-line rounded-xl border px-4 py-2" onClick={onClose}>
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
