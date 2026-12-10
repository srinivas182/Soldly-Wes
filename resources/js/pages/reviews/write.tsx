import { useForm, usePage } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface Props {
    token: string;
    subject: string;
    address: string | null;
    role: 'seller' | 'buyer';
    name: string;
    done: boolean;
}

const words = ['', 'Poor', 'Not great', 'OK', 'Good', 'Excellent'];

/** A verified review of a settled sale (Sprint 17.2), by private link. */
export default function WriteReview({ token, subject, address, role, name, done }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ rating: 0, text: '', name });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/reviews/${token}`, { preserveScroll: true });
    };

    return (
        <SimplePage title={`Review ${subject}`}>
            <h1 className="text-2xl font-bold">How did {subject} do?</h1>
            <p className="text-brand-muted mt-1">
                {role === 'buyer' ? 'Buying' : 'Selling'} {address ?? 'your home'}
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}
            {done ? (
                !flash.status && <p className="mt-5 rounded-2xl bg-white p-5">You've already sent your review. Thank you.</p>
            ) : (
                <form onSubmit={submit} className="mt-5 grid gap-4 rounded-2xl bg-white p-5" noValidate>
                    <fieldset>
                        <legend className="font-medium">Your rating</legend>
                        <div className="mt-2 flex gap-1">
                            {[1, 2, 3, 4, 5].map((n) => (
                                <label key={n} className="cursor-pointer">
                                    <input
                                        type="radio"
                                        name="rating"
                                        value={n}
                                        className="peer sr-only"
                                        checked={form.data.rating === n}
                                        onChange={() => form.setData('rating', n)}
                                    />
                                    <Star
                                        className={`peer-focus-visible:ring-brand-green size-9 rounded peer-focus-visible:ring-2 ${n <= form.data.rating ? 'fill-amber-400 text-amber-400' : 'text-brand-line'}`}
                                        aria-hidden="true"
                                    />
                                    <span className="sr-only">
                                        {n} {n === 1 ? 'star' : 'stars'}: {words[n]}
                                    </span>
                                </label>
                            ))}
                        </div>
                        {form.data.rating > 0 && <p className="mt-1 text-sm">{words[form.data.rating]}</p>}
                        <InputError message={form.errors.rating} className="mt-1" />
                    </fieldset>
                    <label className="font-medium">
                        What should others know? <span className="text-brand-muted font-normal">(optional)</span>
                        <textarea
                            rows={5}
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                            value={form.data.text}
                            onChange={(e) => form.setData('text', e.target.value)}
                        />
                    </label>
                    <label className="font-medium">
                        Your name
                        <input
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                        <span className="text-brand-muted mt-1 block text-sm font-normal">We show your first name and initial only.</span>
                    </label>
                    <p className="text-brand-muted text-sm">
                        Your review is marked as a verified sale. Reviews about the service are welcome, good or bad. Please leave out other people's
                        personal details.
                    </p>
                    <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white">
                        Post my review
                    </button>
                </form>
            )}
        </SimplePage>
    );
}
