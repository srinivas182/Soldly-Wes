import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';

export interface TaskMessage {
    id: number;
    side: string;
    name: string | null;
    body: string;
    at: string;
}

/** Messages between the seller and the agency on a Get Help job. */
export function TaskMessages({
    messages,
    url,
    canSend,
    mine,
}: {
    messages: TaskMessage[];
    url: string;
    canSend: boolean;
    mine: 'seller' | 'agency';
}) {
    const form = useForm({ body: '' });
    const send: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <div className="grid gap-3">
            {messages.length === 0 ? (
                <p className="text-brand-muted text-sm">No messages yet.</p>
            ) : (
                <ul className="grid gap-2" aria-label="Messages">
                    {messages.map((m) => (
                        <li
                            key={m.id}
                            className={`rounded-xl p-3 text-sm ${m.side === mine ? 'bg-brand-mint ml-8' : 'border-brand-line mr-8 border bg-white'}`}
                        >
                            <p className="text-brand-muted text-xs">
                                {m.side === 'soldly' ? 'SoldSolo' : m.name} · {m.at}
                            </p>
                            <p className="whitespace-pre-line">{m.body}</p>
                        </li>
                    ))}
                </ul>
            )}
            {canSend && (
                <form onSubmit={send} className="grid gap-2">
                    <label className="text-sm font-medium">
                        Write a message
                        <textarea
                            className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2"
                            rows={3}
                            maxLength={2000}
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            required
                        />
                    </label>
                    <InputError message={form.errors.body} />
                    <div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                        >
                            Send
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}
