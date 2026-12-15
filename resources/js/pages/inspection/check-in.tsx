import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface CheckInProps {
    token: string | null;
    postUrl?: string | null;
    exitUrl?: string;
    address: string | null;
    inspection: string | null;
    privateSeller: boolean;
    kiosk: boolean;
    /** The agent whose sign-in link this is (Sprint 45.2). */
    agent?: string | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-4 py-3 text-base outline-none focus-visible:ring-2';

/** Open-home check-in: by QR code on the buyer's phone, or on the host's locked kiosk. */
export default function CheckIn({ token, postUrl, exitUrl, address, inspection, privateSeller, kiosk, agent = null }: CheckInProps) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm({ name: '', email: '', phone: '', share_with_seller: false as boolean, marketing: false as boolean });
    const [pin, setPin] = useState('');
    const [exiting, setExiting] = useState(false);
    const url = postUrl ?? `/check-in/${token}`;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <SimplePage title="Check in">
            <h1 className="text-2xl font-bold">Welcome to {address}</h1>
            {inspection ? (
                <p className="text-brand-muted mt-1">
                    Inspection {inspection}
                    {agent ? ` · with ${agent}` : ''}
                </p>
            ) : (
                <p className="mt-4 rounded-xl bg-white p-4">
                    There is no inspection on right now. You can still ask about the property from its listing page.
                </p>
            )}
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4 font-medium">
                    {flash.status}
                </p>
            )}
            {inspection && (
                <form onSubmit={submit} className="mt-6 grid gap-4 rounded-2xl bg-white p-5" noValidate>
                    <label className="font-medium">
                        Your name
                        <input
                            className={field}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            autoComplete="name"
                            required
                        />
                        <InputError message={form.errors.name} />
                    </label>
                    <label className="font-medium">
                        Mobile
                        <input
                            type="tel"
                            className={field}
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                            autoComplete="tel"
                        />
                        <InputError message={form.errors.phone} />
                    </label>
                    <label className="font-medium">
                        Email
                        <input
                            type="email"
                            className={field}
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            autoComplete="email"
                        />
                        <InputError message={form.errors.email} />
                    </label>
                    {privateSeller && (
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={form.data.share_with_seller}
                                onChange={(e) => form.setData('share_with_seller', e.target.checked)}
                            />
                            Share my name and contact details with the seller. If you leave this unticked, the seller sees "a buyer" and can only
                            reply through SoldSolo.
                        </label>
                    )}
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-1 size-4"
                            checked={form.data.marketing}
                            onChange={(e) => form.setData('marketing', e.target.checked)}
                        />
                        Send me similar properties and market news. You can unsubscribe at any time.
                    </label>
                    <p className="text-brand-muted text-xs">
                        We collect your details to record who inspected the property, to follow up about it and to keep everyone safe.{' '}
                        <a href="/collection-notice" className="underline">
                            Collection notice
                        </a>
                    </p>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink min-h-12 rounded-full text-base font-semibold text-white disabled:opacity-60"
                    >
                        Check in
                    </button>
                </form>
            )}
            {kiosk && exitUrl && (
                <div className="mt-8 text-center text-sm">
                    {exiting ? (
                        <form
                            className="inline-flex items-end gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(exitUrl, { pin });
                            }}
                        >
                            <label>
                                Host PIN
                                <input
                                    inputMode="numeric"
                                    maxLength={4}
                                    className={`${field} w-28`}
                                    value={pin}
                                    onChange={(e) => setPin(e.target.value)}
                                />
                            </label>
                            <button type="submit" className="border-brand-line min-h-11 rounded-full border bg-white px-4">
                                Exit kiosk
                            </button>
                            <InputError message={errors.pin} />
                        </form>
                    ) : (
                        <button type="button" className="text-brand-muted underline" onClick={() => setExiting(true)}>
                            Host: exit kiosk
                        </button>
                    )}
                </div>
            )}
        </SimplePage>
    );
}
