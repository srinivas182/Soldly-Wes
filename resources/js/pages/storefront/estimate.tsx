import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useCallback, useState } from 'react';

import InputError from '@/components/input-error';
import { type AddressOption, AddressCombobox } from '@/components/soldly/address-combobox';
import { Turnstile } from '@/components/soldly/turnstile';
import StorefrontLayout from '@/layouts/storefront-layout';

interface EstimateProps {
    initialAddress: string;
    propertyTypes: { value: string; label: string }[];
    /** From an agent's Appraisal QR (Sprint 45.1). */
    appraiser?: string | null;
}

const counts = ['', '0', '1', '2', '3', '4', '5', '6'];
const select =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-3 py-3 outline-none focus-visible:ring-2';

/** Free price estimate: choose the address, say what kind of property it is, see the range. */
export default function Estimate({ initialAddress, propertyTypes, appraiser = null }: EstimateProps) {
    const [chosen, setChosen] = useState<AddressOption | null>(null);
    const { data, setData, post, processing, errors } = useForm({
        address_ref: '',
        property_type: 'house',
        bedrooms: '',
        bathrooms: '',
        car_spaces: '',
        'cf-turnstile-response': '',
    });

    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/estimate');
    };

    return (
        <StorefrontLayout title="Free price estimate" description="Find out what your home could sell for. Free, instant and no email needed.">
            <section className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">What could your home sell for?</h1>
                <p className="text-brand-muted mt-3 text-lg">
                    {appraiser ? `Free and instant. Then get a free appraisal from ${appraiser}.` : 'Free and instant. No email or card needed.'}
                </p>
                <form onSubmit={submit} className="border-brand-line mt-8 space-y-6 rounded-3xl border bg-white p-6 sm:p-8" noValidate>
                    <AddressCombobox
                        initialQuery={initialAddress}
                        error={errors.address_ref}
                        onSelect={(option) => {
                            setChosen(option);
                            setData('address_ref', option?.ref ?? '');
                        }}
                    />
                    {chosen && !chosen.is_street_address && (
                        <p className="bg-tone-blue-bg text-tone-blue-fg rounded-xl px-4 py-3 text-sm">
                            You chose a whole suburb, so you'll see a suburb guide rather than an estimate for your home.
                        </p>
                    )}
                    <fieldset>
                        <legend className="font-medium">Type of property</legend>
                        <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {propertyTypes.map((type) => (
                                <label
                                    key={type.value}
                                    className={`flex min-h-12 cursor-pointer items-center justify-center rounded-xl border px-3 text-center text-sm font-medium ${data.property_type === type.value ? 'sf-bg border-transparent' : 'border-brand-line'}`}
                                >
                                    <input
                                        type="radio"
                                        name="property_type"
                                        value={type.value}
                                        className="sr-only"
                                        checked={data.property_type === type.value}
                                        onChange={() => setData('property_type', type.value)}
                                    />
                                    {type.label}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.property_type} className="mt-1" />
                    </fieldset>
                    {data.property_type !== 'land' && (
                        <fieldset>
                            <legend className="text-brand-muted mb-1 text-sm">Leave as – if you're not sure.</legend>
                            <div className="grid grid-cols-3 gap-3">
                                {(
                                    [
                                        ['bedrooms', 'Bedrooms'],
                                        ['bathrooms', 'Bathrooms'],
                                        ['car_spaces', 'Car spaces'],
                                    ] as const
                                ).map(([field, label]) => (
                                    <div key={field}>
                                        <label htmlFor={field} className="text-sm font-medium">
                                            {label}
                                        </label>
                                        <select id={field} className={select} value={data[field]} onChange={(e) => setData(field, e.target.value)}>
                                            {counts.map((c) => (
                                                <option key={c} value={c}>
                                                    {c === '' ? '–' : c === '6' ? '6+' : c}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors[field]} className="mt-1" />
                                    </div>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    <Turnstile onToken={onToken} />
                    <InputError message={errors['cf-turnstile-response']} />
                    <button type="submit" disabled={processing} className="sf-bg min-h-12 w-full rounded-full px-6 font-semibold disabled:opacity-60">
                        {processing ? 'Working it out…' : 'See my estimate'}
                    </button>
                    <p className="text-brand-muted text-sm">
                        An estimate is a guide, not a valuation. See our{' '}
                        <a href="/collection-notice" className="underline">
                            collection notice
                        </a>
                        .
                    </p>
                </form>
            </section>
        </StorefrontLayout>
    );
}
