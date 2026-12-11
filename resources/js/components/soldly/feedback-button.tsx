import { useForm, usePage } from '@inertiajs/react';
import { MessageSquarePlus, X } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

import { type SharedData } from '@/types';

const kinds = [
    ['problem', 'Something is not working'],
    ['idea', 'An idea'],
    ['question', 'A question'],
] as const;

/**
 * "Feedback" for beta testers (Sprint 22.4): a button on every signed-in page that opens a short
 * form. The page they were on is sent with it, so the team can see where it happened.
 */
export function FeedbackButton() {
    const page = usePage<SharedData>();
    return page.props.betaFeedback ? <FeedbackForm url={page.url} /> : null;
}

function FeedbackForm({ url }: { url: string }) {
    const [open, setOpen] = useState(false);
    const [sent, setSent] = useState(false);
    const dialog = useRef<HTMLDialogElement>(null);
    const form = useForm({ kind: 'problem', message: '', page: '' });

    useEffect(() => {
        const d = dialog.current;
        if (!d) return;
        if (open && !d.open) {
            if (typeof d.showModal === 'function') d.showModal();
            else d.setAttribute('open', '');
        }
        if (!open && d.open) {
            if (typeof d.close === 'function') d.close();
            else d.removeAttribute('open');
        }
    }, [open]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, page: url }));
        form.post('/feedback', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSent(true);
            },
        });
    };

    return (
        <>
            <button
                type="button"
                onClick={() => {
                    setSent(false);
                    setOpen(true);
                }}
                className="bg-brand-ink fixed right-4 bottom-20 z-40 inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold text-white shadow-lg"
            >
                <MessageSquarePlus className="size-4" aria-hidden="true" /> Feedback
            </button>
            <dialog
                ref={dialog}
                aria-labelledby="feedback-title"
                onClose={() => setOpen(false)}
                className="m-auto w-[min(32rem,calc(100%-2rem))] rounded-2xl p-0 backdrop:bg-black/40"
            >
                <div className="p-5">
                    <div className="mb-3 flex items-start justify-between gap-3">
                        <h2 id="feedback-title" className="text-lg font-semibold">
                            Send feedback
                        </h2>
                        <button type="button" onClick={() => setOpen(false)} className="text-brand-muted -m-2 p-2" aria-label="Close">
                            <X className="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    {sent ? (
                        <p role="status" className="text-sm">
                            Thank you. The SoldSolo team has it and will reply by email if needed.
                        </p>
                    ) : (
                        <form onSubmit={submit} className="space-y-4">
                            <fieldset>
                                <legend className="mb-2 text-sm font-medium">What is it about?</legend>
                                <div className="flex flex-wrap gap-2">
                                    {kinds.map(([value, label]) => (
                                        <label
                                            key={value}
                                            className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-3 text-sm"
                                        >
                                            <input
                                                type="radio"
                                                name="kind"
                                                value={value}
                                                checked={form.data.kind === value}
                                                onChange={() => form.setData('kind', value)}
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <label className="block text-sm font-medium">
                                Tell us more
                                <textarea
                                    value={form.data.message}
                                    onChange={(e) => form.setData('message', e.target.value)}
                                    rows={5}
                                    className="border-brand-line mt-1 block w-full rounded-xl border p-3 text-sm"
                                    placeholder="What were you doing, and what happened?"
                                />
                            </label>
                            {form.errors.message && (
                                <p role="alert" className="text-tone-red-fg text-sm">
                                    {form.errors.message}
                                </p>
                            )}
                            <p className="text-brand-muted text-xs">The page you are on is sent with your feedback.</p>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                            >
                                Send feedback
                            </button>
                        </form>
                    )}
                </div>
            </dialog>
        </>
    );
}
