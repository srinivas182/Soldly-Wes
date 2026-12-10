import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

const field = 'border-brand-line mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5';

/** Start a rental listing (Sprint 17.3): the address and the basics, then the studio. */
export default function NewRental({ area, types }: { area: 'seller' | 'agency'; types: Record<string, string> }) {
    const form = useForm({
        street_address: '',
        suburb: '',
        state: 'NSW',
        postcode: '',
        property_type: 'house',
        bedrooms: '',
        bathrooms: '',
        car_spaces: '',
        rent_per_week: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/${area}/rentals`);
    };
    const input = (key: keyof typeof form.data, label: string, extra: Record<string, string> = {}) => (
        <div>
            <label htmlFor={key} className="font-medium">
                {label}
            </label>
            <input id={key} className={field} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} {...extra} />
            <InputError message={form.errors[key]} className="mt-1" />
        </div>
    );

    return (
        <BackOfficeShell area={area} title="New rental listing">
            <PageHeader
                title="New rental listing"
                description={
                    area === 'seller'
                        ? 'Lease your home yourself, with online applications and inspection bookings.'
                        : 'A home for rent, with online applications.'
                }
            />
            <SectionCard title="The home">
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <div className="sm:col-span-2">
                        {input('street_address', 'Street address', { autoComplete: 'address-line1', placeholder: 'For example 2/10 Bay Street' })}
                    </div>
                    {input('suburb', 'Suburb', { autoComplete: 'address-level2' })}
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label htmlFor="state" className="font-medium">
                                State
                            </label>
                            <select id="state" className={field} value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>
                                {['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'].map((s) => (
                                    <option key={s}>{s}</option>
                                ))}
                            </select>
                        </div>
                        {input('postcode', 'Postcode', { inputMode: 'numeric', autoComplete: 'postal-code' })}
                    </div>
                    <div>
                        <label htmlFor="property_type" className="font-medium">
                            Type of home
                        </label>
                        <select
                            id="property_type"
                            className={field}
                            value={form.data.property_type}
                            onChange={(e) => form.setData('property_type', e.target.value)}
                        >
                            {Object.entries(types).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    {input('rent_per_week', 'Rent per week ($)', { inputMode: 'numeric' })}
                    <div className="grid grid-cols-3 gap-4 sm:col-span-2">
                        {input('bedrooms', 'Bedrooms', { inputMode: 'numeric' })}
                        {input('bathrooms', 'Bathrooms', { inputMode: 'numeric' })}
                        {input('car_spaces', 'Car spaces', { inputMode: 'numeric' })}
                    </div>
                    <div className="sm:col-span-2">
                        <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white">
                            Start the listing
                        </button>
                    </div>
                </form>
            </SectionCard>
        </BackOfficeShell>
    );
}
