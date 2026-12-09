import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface HomeForYouProps {
    token: string;
    kind: 'invite' | 'preview';
    status: string;
    reasons: string[];
    home: {
        address: string;
        type: string;
        headline: string | null;
        description: string | null;
        price: string;
        beds: number | null;
        baths: number | null;
        cars: number | null;
        photo: string | null;
        url: string | null;
    };
    buyer: { name: string; email: string };
}

/** A home a seller sent to a matched buyer: see it, reply (sharing name and email), or say no thanks. */
export default function HomeForYou({ token, kind, status, reasons, home, buyer }: HomeForYouProps) {
    const { flash } = usePage<SharedData & { flash: { status?: unknown } }>().props;
    const form = useForm({ message: '', phone: '' });
    const preview = kind === 'preview';
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/homes-for-you/${token}/reply`, { preserveScroll: true });
    };
    const rooms = [home.beds !== null && `${home.beds} bed`, home.baths !== null && `${home.baths} bath`, home.cars !== null && `${home.cars} car`]
        .filter(Boolean)
        .join(' · ');

    return (
        <SimplePage title={preview ? `Coming soon in ${home.address}` : home.address}>
            <p className="text-brand-muted text-sm font-semibold tracking-wide uppercase">
                {preview ? 'Coming soon: a preview for you' : 'Sent to you by the seller'}
            </p>
            <h1 className="mt-1 text-2xl font-bold">{home.headline ?? `${home.type} in ${home.address}`}</h1>
            <p className="mt-1 font-semibold">{home.address}</p>
            <p className="text-brand-muted">
                {home.price}
                {rooms ? ` · ${rooms}` : ''}
            </p>
            {home.photo && <img src={home.photo} alt="" className="mt-4 w-full rounded-2xl object-cover" />}
            {reasons.length > 0 && (
                <p className="bg-brand-mint mt-4 rounded-xl p-3 text-sm">
                    <span className="font-semibold">Why it matches your search:</span> {reasons.join(', ')}.
                </p>
            )}
            {home.description && <p className="mt-4 whitespace-pre-line">{home.description}</p>}
            {home.url && (
                <p className="mt-4">
                    <a href={home.url} className="text-brand-green font-semibold underline">
                        See the full listing
                    </a>
                </p>
            )}

            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-6 rounded-xl p-4">
                    {flash.status}
                </p>
            )}

            {status === 'replied' ? (
                <p className="mt-6 rounded-2xl bg-white p-5">You replied. The seller has your name and email.</p>
            ) : (
                <form onSubmit={submit} className="mt-6 grid gap-3 rounded-2xl bg-white p-5" noValidate>
                    <h2 className="text-lg font-semibold">Interested?</h2>
                    <p className="text-sm">
                        The seller doesn't know who you are. If you reply, they get your name ({buyer.name}) and email ({buyer.email}).
                    </p>
                    <label className="text-sm font-medium">
                        Message (optional)
                        <textarea
                            rows={3}
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                            value={form.data.message}
                            onChange={(e) => form.setData('message', e.target.value)}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        Phone (optional)
                        <input
                            type="tel"
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                        />
                    </label>
                    <InputError message={form.errors.phone ?? form.errors.message} />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink min-h-12 rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        Reply to the seller
                    </button>
                    {status !== 'declined' && (
                        <button
                            type="button"
                            onClick={() => router.post(`/homes-for-you/${token}/decline`, {}, { preserveScroll: true })}
                            className="min-h-11 underline"
                        >
                            Not for me
                        </button>
                    )}
                </form>
            )}
        </SimplePage>
    );
}
