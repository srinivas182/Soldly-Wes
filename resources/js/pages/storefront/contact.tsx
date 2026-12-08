import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

export default function Contact() {
    const { storefront, flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({ name: '', email: '', phone: '', message: '', website: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/contact-us', { preserveScroll: true });
    };
    const contact = storefront?.contact ?? {};
    const sent = typeof flash.status === 'string' && flash.status.startsWith('Thanks');

    return (
        <StorefrontLayout title="Contact us">
            <section className="mx-auto grid max-w-5xl gap-10 px-4 py-10 sm:px-6 md:grid-cols-[1fr_1.2fr]">
                <div>
                    <h1 className="text-4xl font-bold tracking-tight">Contact us</h1>
                    <p className="text-brand-muted mt-3 text-lg">
                        Questions about selling privately, a property or anything else. We reply by email.
                    </p>
                    <dl className="mt-6 space-y-3">
                        {contact.phone && (
                            <div>
                                <dt className="text-brand-muted text-sm">Phone</dt>
                                <dd>
                                    <a href={`tel:${contact.phone.replace(/\s/g, '')}`} className="font-semibold underline">
                                        {contact.phone}
                                    </a>
                                </dd>
                            </div>
                        )}
                        {contact.email && (
                            <div>
                                <dt className="text-brand-muted text-sm">Email</dt>
                                <dd>
                                    <a href={`mailto:${contact.email}`} className="font-semibold underline">
                                        {contact.email}
                                    </a>
                                </dd>
                            </div>
                        )}
                        {contact.address && (
                            <div>
                                <dt className="text-brand-muted text-sm">Office</dt>
                                <dd className="font-semibold">{contact.address}</dd>
                            </div>
                        )}
                        {contact.hours && (
                            <div>
                                <dt className="text-brand-muted text-sm">Hours</dt>
                                <dd className="font-semibold">{contact.hours}</dd>
                            </div>
                        )}
                    </dl>
                </div>
                {sent ? (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg self-start rounded-2xl p-6 text-lg">
                        {flash.status}
                    </p>
                ) : (
                    <form onSubmit={submit} noValidate className="border-brand-line space-y-4 rounded-2xl border bg-white p-6">
                        <label className="block text-sm font-medium">
                            Your name
                            <input className={field} value={data.name} onChange={(e) => setData('name', e.target.value)} autoComplete="name" />
                            <InputError message={errors.name} />
                        </label>
                        <label className="block text-sm font-medium">
                            Email
                            <input
                                type="email"
                                className={field}
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                autoComplete="email"
                            />
                            <InputError message={errors.email} />
                        </label>
                        <label className="block text-sm font-medium">
                            Phone (optional)
                            <input
                                type="tel"
                                className={field}
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                autoComplete="tel"
                            />
                            <InputError message={errors.phone} />
                        </label>
                        <label className="block text-sm font-medium">
                            Message
                            <textarea
                                className={field}
                                rows={5}
                                value={data.message}
                                onChange={(e) => setData('message', e.target.value)}
                                maxLength={2000}
                            />
                            <InputError message={errors.message} />
                        </label>
                        <div className="sr-only" aria-hidden="true">
                            <label>
                                Website
                                <input tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                            </label>
                        </div>
                        <InputError message={errors.website} />
                        <button
                            type="submit"
                            disabled={processing}
                            className="sf-bg inline-flex min-h-11 items-center rounded-full px-6 font-semibold"
                        >
                            Send message
                        </button>
                    </form>
                )}
            </section>
        </StorefrontLayout>
    );
}
