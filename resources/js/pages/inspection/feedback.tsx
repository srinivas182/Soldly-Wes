import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface FeedbackProps {
    token: string;
    address: string | null;
    done: boolean;
    opinions: Record<string, string>;
    prices: Record<string, string>;
}

/** Two quick questions after an inspection. The answer goes to the seller's inbox. */
export default function Feedback({ token, address, done, opinions, prices }: FeedbackProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ opinion: '', price: '', comments: '', wants_contract: false as boolean });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/inspection-feedback/${token}`, { preserveScroll: true });
    };

    if (done || typeof flash.status === 'string') {
        return (
            <SimplePage title="Thanks">
                <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl p-4">
                    {typeof flash.status === 'string' ? flash.status : 'Thanks, the seller already has your feedback.'}
                </p>
            </SimplePage>
        );
    }

    return (
        <SimplePage title="What did you think?">
            <h1 className="text-2xl font-bold">What did you think of {address}?</h1>
            <form onSubmit={submit} className="mt-6 grid gap-5 rounded-2xl bg-white p-5">
                <fieldset>
                    <legend className="font-medium">The property</legend>
                    <div className="mt-2 grid gap-2">
                        {Object.entries(opinions).map(([key, label]) => (
                            <label key={key} className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="opinion"
                                    value={key}
                                    checked={form.data.opinion === key}
                                    onChange={() => form.setData('opinion', key)}
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                    <InputError message={form.errors.opinion} />
                </fieldset>
                <fieldset>
                    <legend className="font-medium">The price (optional)</legend>
                    <div className="mt-2 grid gap-2">
                        {Object.entries(prices).map(([key, label]) => (
                            <label key={key} className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="price"
                                    value={key}
                                    checked={form.data.price === key}
                                    onChange={() => form.setData('price', key)}
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                </fieldset>
                <label className="font-medium">
                    Anything else? (optional)
                    <textarea
                        rows={3}
                        className="border-brand-line mt-1 block w-full rounded-xl border px-4 py-3"
                        value={form.data.comments}
                        onChange={(e) => form.setData('comments', e.target.value)}
                    />
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.wants_contract} onChange={(e) => form.setData('wants_contract', e.target.checked)} />
                    Send me the contract
                </label>
                <button
                    type="submit"
                    disabled={form.processing || form.data.opinion === ''}
                    className="bg-brand-ink min-h-12 rounded-full font-semibold text-white disabled:opacity-60"
                >
                    Send to the seller
                </button>
            </form>
        </SimplePage>
    );
}
