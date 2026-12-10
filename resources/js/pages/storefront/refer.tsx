import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 font-normal outline-none focus-visible:ring-2';

type Form = {
    your_name: string;
    your_email: string;
    kind: string;
    client_name: string;
    client_email: string;
    client_phone: string;
    address: string;
    notes: string;
    consent: boolean;
    website: string;
};

/** "Refer someone" (Sprint 18.3): anyone can pass on a buyer, seller or landlord to the network. */
export default function Refer({ network, fees }: { network: string; fees: Record<string, number> }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<Form>({
        your_name: '',
        your_email: '',
        kind: 'seller',
        client_name: '',
        client_email: '',
        client_phone: '',
        address: '',
        notes: '',
        consent: false,
        website: '',
    });
    const sent = typeof flash.status === 'string' && flash.status.startsWith('Thanks');
    const fee = fees[form.data.kind] ?? 0;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/refer', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <StorefrontLayout title="Refer someone">
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Refer someone to {network}</h1>
                <p className="text-brand-muted mt-3 text-lg">
                    Know someone buying, selling or renting out a home? Tell us, and one of our agents will look after them.
                    {fee > 0 ? ` If it leads to a sale, we pay you a referral fee of ${fee}% of our commission, and tell your client.` : ''}
                </p>
                {sent ? (
                    <p role="status" className="bg-brand-cream mt-8 rounded-xl p-4 font-semibold">
                        {String(flash.status)}
                    </p>
                ) : (
                    <form onSubmit={submit} className="mt-8 grid gap-4 sm:grid-cols-2" noValidate>
                        <label className="font-medium">
                            Your name
                            <input
                                className={field}
                                autoComplete="name"
                                value={form.data.your_name}
                                onChange={(e) => form.setData('your_name', e.target.value)}
                            />
                            <InputError message={form.errors.your_name} />
                        </label>
                        <label className="font-medium">
                            Your email
                            <input
                                type="email"
                                className={field}
                                autoComplete="email"
                                value={form.data.your_email}
                                onChange={(e) => form.setData('your_email', e.target.value)}
                            />
                            <InputError message={form.errors.your_email} />
                        </label>
                        <label className="font-medium">
                            They’re a
                            <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                <option value="seller">Seller</option>
                                <option value="buyer">Buyer</option>
                                <option value="landlord">Landlord</option>
                            </select>
                        </label>
                        <label className="font-medium">
                            Their name
                            <input className={field} value={form.data.client_name} onChange={(e) => form.setData('client_name', e.target.value)} />
                            <InputError message={form.errors.client_name} />
                        </label>
                        <label className="font-medium">
                            Their email
                            <input
                                type="email"
                                className={field}
                                value={form.data.client_email}
                                onChange={(e) => form.setData('client_email', e.target.value)}
                            />
                            <InputError message={form.errors.client_email} />
                        </label>
                        <label className="font-medium">
                            Their phone
                            <input
                                type="tel"
                                className={field}
                                value={form.data.client_phone}
                                onChange={(e) => form.setData('client_phone', e.target.value)}
                            />
                        </label>
                        {form.data.kind !== 'buyer' && (
                            <label className="font-medium sm:col-span-2">
                                Property address
                                <input className={field} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                                <InputError message={form.errors.address} />
                            </label>
                        )}
                        <label className="font-medium sm:col-span-2">
                            Anything we should know (optional)
                            <textarea rows={3} className={field} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </label>
                        <input
                            type="text"
                            name="website"
                            className="hidden"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden="true"
                            value={form.data.website}
                            onChange={(e) => form.setData('website', e.target.value)}
                        />
                        <label className="flex items-start gap-2 sm:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-1.5"
                                checked={form.data.consent}
                                onChange={(e) => form.setData('consent', e.target.checked)}
                            />
                            <span>They’ve agreed to be contacted by {network}.</span>
                        </label>
                        <InputError message={form.errors.consent} />
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-11 w-fit rounded-full px-6 font-semibold text-white"
                        >
                            Send referral
                        </button>
                    </form>
                )}
            </section>
        </StorefrontLayout>
    );
}
