import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useCallback, useState } from 'react';

import InputError from '@/components/input-error';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import { Turnstile } from '@/components/soldly/turnstile';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

interface BuyerAlertsProps {
    initialSuburbs: SuburbOption[];
    initial?: { property_types: string[]; min_price: number | null; max_price: number | null; min_bedrooms: number | null };
    propertyTypes: { value: string; label: string }[];
    consentText: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';
const prices = ['', '300000', '400000', '500000', '600000', '700000', '800000', '1000000', '1250000', '1500000', '2000000', '3000000', '5000000'];

function priceLabel(value: string, empty: string): string {
    if (value === '') {
        return empty;
    }
    const n = Number(value);

    return n >= 1_000_000 ? `$${n / 1_000_000}m` : `$${n / 1000}k`;
}

/** Buyers save a search and hear first about homes that match. */
export default function BuyerAlerts({ initialSuburbs, initial, propertyTypes, consentText }: BuyerAlertsProps) {
    const { flash, auth } = usePage<SharedData>().props;
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(initialSuburbs);
    const { data, setData, post, processing, errors } = useForm({
        name: auth.user?.name ?? '',
        email: auth.user?.email ?? '',
        suburb_ids: initialSuburbs.map((s) => s.id),
        property_types: initial?.property_types ?? ([] as string[]),
        min_price: initial?.min_price != null ? String(initial.min_price) : '',
        max_price: initial?.max_price != null ? String(initial.max_price) : '',
        min_bedrooms: initial?.min_bedrooms != null ? String(initial.min_bedrooms) : '',
        consent: false as boolean,
        'cf-turnstile-response': '',
    });
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/buyer-alerts', { preserveScroll: true });
    };

    const done = flash.status === 'buyer-alert-check-email' || flash.status === 'buyer-alert-saved';

    return (
        <StorefrontLayout title="Home alerts" description="Hear first about homes for sale in the suburbs you want, including private sales.">
            <section className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Hear about homes first</h1>
                <p className="text-brand-muted mt-3 text-lg">
                    Private sellers see how many buyers are looking, and you get an email the moment a matching home is listed.
                </p>
                {done ? (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-8 rounded-2xl p-6 text-lg">
                        {flash.status === 'buyer-alert-saved' ? 'Your alert is saved.' : 'Check your email and confirm, and your alerts will start.'}
                    </p>
                ) : (
                    <form onSubmit={submit} className="border-brand-line mt-8 space-y-6 rounded-3xl border bg-white p-6 sm:p-8" noValidate>
                        <SuburbPicker
                            value={suburbs}
                            error={errors.suburb_ids}
                            onChange={(next) => {
                                setSuburbs(next);
                                setData(
                                    'suburb_ids',
                                    next.map((s) => s.id),
                                );
                            }}
                        />
                        <fieldset>
                            <legend className="font-medium">Type of property (leave empty for any)</legend>
                            <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {propertyTypes.map((type) => {
                                    const on = data.property_types.includes(type.value);
                                    return (
                                        <label
                                            key={type.value}
                                            className={`flex min-h-12 cursor-pointer items-center justify-center rounded-xl border px-3 text-center text-sm font-medium ${on ? 'sf-bg border-transparent' : 'border-brand-line'}`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="sr-only"
                                                checked={on}
                                                onChange={() =>
                                                    setData(
                                                        'property_types',
                                                        on
                                                            ? data.property_types.filter((t) => t !== type.value)
                                                            : [...data.property_types, type.value],
                                                    )
                                                }
                                            />
                                            {type.label}
                                        </label>
                                    );
                                })}
                            </div>
                        </fieldset>
                        <div className="grid grid-cols-3 gap-3">
                            <div>
                                <label htmlFor="min_price" className="text-sm font-medium">
                                    Price from
                                </label>
                                <select
                                    id="min_price"
                                    className={field}
                                    value={data.min_price}
                                    onChange={(e) => setData('min_price', e.target.value)}
                                >
                                    {prices.map((p) => (
                                        <option key={p} value={p}>
                                            {priceLabel(p, 'Any')}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="max_price" className="text-sm font-medium">
                                    Price to
                                </label>
                                <select
                                    id="max_price"
                                    className={field}
                                    value={data.max_price}
                                    onChange={(e) => setData('max_price', e.target.value)}
                                >
                                    {prices.map((p) => (
                                        <option key={p} value={p}>
                                            {priceLabel(p, 'Any')}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.max_price} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="min_bedrooms" className="text-sm font-medium">
                                    Bedrooms
                                </label>
                                <select
                                    id="min_bedrooms"
                                    className={field}
                                    value={data.min_bedrooms}
                                    onChange={(e) => setData('min_bedrooms', e.target.value)}
                                >
                                    {['', '1', '2', '3', '4', '5'].map((b) => (
                                        <option key={b} value={b}>
                                            {b === '' ? 'Any' : `${b}+`}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="name" className="font-medium">
                                    Your name
                                </label>
                                <input
                                    id="name"
                                    autoComplete="name"
                                    className={field}
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                />
                                <InputError message={errors.name} className="mt-1" />
                            </div>
                            <div>
                                <label htmlFor="email" className="font-medium">
                                    Email
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    className={field}
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                />
                                <InputError message={errors.email} className="mt-1" />
                            </div>
                        </div>
                        <label htmlFor="consent" className="flex items-start gap-2 text-sm">
                            <input
                                id="consent"
                                type="checkbox"
                                className="mt-0.5 size-4"
                                checked={data.consent}
                                onChange={(e) => setData('consent', e.target.checked)}
                            />
                            <span>
                                {consentText}{' '}
                                <a href="/collection-notice" className="underline">
                                    Collection notice
                                </a>
                            </span>
                        </label>
                        <InputError message={errors.consent} />
                        <Turnstile onToken={onToken} />
                        <InputError message={errors['cf-turnstile-response']} />
                        <button
                            type="submit"
                            disabled={processing}
                            className="sf-bg min-h-12 w-full rounded-full px-6 font-semibold disabled:opacity-60"
                        >
                            Create my alert
                        </button>
                    </form>
                )}
            </section>
        </StorefrontLayout>
    );
}
