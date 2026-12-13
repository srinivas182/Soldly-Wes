import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

interface LogTouchProps {
    /** e.g. /agent/contacts/12 */
    base: string;
    name: string;
    mobile: string | null;
    email: string | null;
    outcomes: Record<string, string>;
    /** Texts are switched off when the person replied STOP. */
    canText?: boolean;
    compact?: boolean;
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';

/**
 * Call, text or email from the phone, then say what happened in one tap; it goes on the
 * contact's timeline (Sprint 33.1).
 */
export function LogTouch({ base, name, mobile, email, outcomes, canText = true, compact = false }: LogTouchProps) {
    const [kind, setKind] = useState<'call' | 'sms' | 'email' | 'note' | null>(null);
    const [body, setBody] = useState('');
    const prompt = useRef<HTMLDivElement>(null);
    // Back from the phone call: show "What happened?" straight away (Sprint 33.6).
    useEffect(() => {
        if (kind !== 'call' && kind !== 'sms') return;
        const back = () => {
            if (document.visibilityState === 'visible') prompt.current?.scrollIntoView?.({ block: 'center' });
        };
        document.addEventListener('visibilitychange', back);
        return () => document.removeEventListener('visibilitychange', back);
    }, [kind]);
    const save = (outcome: string | null) => {
        router.post(
            `${base}/activities`,
            { kind, outcome, body },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setKind(null);
                    setBody('');
                },
            },
        );
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap gap-2">
                {mobile && (
                    <a className={ghost} href={`tel:${mobile.replace(/\s/g, '')}`} onClick={() => setKind('call')} aria-label={`Call ${name}`}>
                        Call
                    </a>
                )}
                {mobile && canText && (
                    <a className={ghost} href={`sms:${mobile.replace(/\s/g, '')}`} onClick={() => setKind('sms')} aria-label={`Text ${name}`}>
                        Text
                    </a>
                )}
                {email && (
                    <a className={ghost} href={`mailto:${email}`} onClick={() => setKind('email')} aria-label={`Email ${name}`}>
                        Email
                    </a>
                )}
                {!compact && (
                    <button type="button" className={ghost} onClick={() => setKind('note')}>
                        Add a note
                    </button>
                )}
            </div>
            {kind && (
                <div
                    ref={prompt}
                    className="border-brand-line grid gap-2 rounded-xl border p-3"
                    role="group"
                    aria-label={`What happened with ${name}`}
                >
                    <label className="text-sm font-medium">
                        {kind === 'note' ? 'Note' : 'Note (optional)'}
                        <textarea
                            rows={2}
                            className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm"
                            value={body}
                            onChange={(e) => setBody(e.target.value)}
                        />
                    </label>
                    {kind === 'note' ? (
                        <div>
                            <button type="button" className={button} disabled={body.trim() === ''} onClick={() => save(null)}>
                                Save note
                            </button>
                        </div>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            <span className="w-full text-sm font-medium">What happened?</span>
                            {Object.entries(outcomes).map(([key, label]) => (
                                <button key={key} type="button" className={ghost} onClick={() => save(key)}>
                                    {label}
                                </button>
                            ))}
                            <button type="button" className="text-brand-muted text-sm underline" onClick={() => setKind(null)}>
                                Cancel
                            </button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
