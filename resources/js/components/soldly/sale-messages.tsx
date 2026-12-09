import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';

export interface SaleMessageRow {
    id: number;
    role: string;
    name: string;
    body: string;
    at: string | null;
}

/** A message thread between the seller or agent and one conveyancer. */
export function SaleMessages({ messages, action, label }: { messages: SaleMessageRow[]; action: string; label: string }) {
    const form = useForm({ body: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <div className="space-y-2">
            {messages.length > 0 && (
                <ul className="space-y-2">
                    {messages.map((m) => (
                        <li key={m.id} className={`rounded-xl p-3 text-sm ${m.role === 'conveyancer' ? 'bg-brand-cream' : 'bg-tone-blue-bg'}`}>
                            <p className="font-medium">
                                {m.name}
                                {m.at && (
                                    <span className="text-brand-muted font-normal">
                                        {' '}
                                        ·{' '}
                                        {new Date(m.at).toLocaleString('en-AU', {
                                            day: 'numeric',
                                            month: 'short',
                                            hour: 'numeric',
                                            minute: '2-digit',
                                        })}
                                    </span>
                                )}
                            </p>
                            <p className="whitespace-pre-line">{m.body}</p>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} className="grid gap-2" noValidate>
                <label className="text-sm font-medium">
                    {label}
                    <textarea
                        className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm"
                        rows={2}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </label>
                <InputError message={form.errors.body} />
                <div>
                    <button
                        type="submit"
                        disabled={form.processing || form.data.body.trim() === ''}
                        className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        Send
                    </button>
                </div>
            </form>
        </div>
    );
}
