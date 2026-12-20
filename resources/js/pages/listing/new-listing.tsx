import { Link, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

const field = 'border-brand-line mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5';

interface Props {
    area: 'agency' | 'agent';
    types: Record<string, string>;
    methods: Record<string, string>;
    states: string[];
    defaultState: string;
    agents: { id: number; name: string }[];
    me: number | null;
}

/**
 * Start a sale listing from the back office (Sprint 48.25): the address and the basics, then the
 * Listing Studio for the description, photos and approval.
 */
export default function NewListing({ area, types, methods, states, defaultState, agents, me }: Props) {
    const form = useForm({
        street_address: '',
        suburb: '',
        state: defaultState,
        postcode: '',
        property_type: 'house',
        bedrooms: '',
        bathrooms: '',
        car_spaces: '',
        sale_method: 'private_treaty',
        price_min: '',
        price_max: '',
        lead_agent_id: area === 'agency' && agents.some((a) => a.id === me) ? String(me) : (agents[0]?.id.toString() ?? ''),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, lead_agent_id: area === 'agency' ? data.lead_agent_id : null }));
        form.post(`/${area}/listings/new`);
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
    const select = (key: 'state' | 'property_type' | 'sale_method' | 'lead_agent_id', label: string, options: [string, string][]) => (
        <div>
            <label htmlFor={key} className="font-medium">
                {label}
            </label>
            <select id={key} className={field} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                {options.map(([value, text]) => (
                    <option key={value} value={value}>
                        {text}
                    </option>
                ))}
            </select>
            <InputError message={form.errors[key]} className="mt-1" />
        </div>
    );

    return (
        <BackOfficeShell area={area} title="New listing">
            <PageHeader
                title="New listing for sale"
                description="Start with the address and the basics. Next, the Listing Studio helps you write it up and add photos, then you send it for approval."
                actions={
                    area === 'agency' ? (
                        <Link
                            href="/agency/rentals/new"
                            className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-semibold"
                        >
                            It is for rent
                        </Link>
                    ) : undefined
                }
            />
            <SectionCard title="The home">
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <div className="sm:col-span-2">
                        {input('street_address', 'Street address', { autoComplete: 'address-line1', placeholder: 'For example 2/10 Bay Street' })}
                    </div>
                    {input('suburb', 'Suburb', { autoComplete: 'address-level2' })}
                    <div className="grid grid-cols-2 gap-4">
                        {select(
                            'state',
                            'State',
                            states.map((s) => [s, s]),
                        )}
                        {input('postcode', 'Postcode', { inputMode: 'numeric', autoComplete: 'postal-code' })}
                    </div>
                    {select('property_type', 'Type of home', Object.entries(types))}
                    {select('sale_method', 'How it is sold', Object.entries(methods))}
                    <div className="grid grid-cols-3 gap-4 sm:col-span-2">
                        {input('bedrooms', 'Bedrooms', { inputMode: 'numeric' })}
                        {input('bathrooms', 'Bathrooms', { inputMode: 'numeric' })}
                        {input('car_spaces', 'Car spaces', { inputMode: 'numeric' })}
                    </div>
                    <fieldset className="grid grid-cols-2 gap-4 sm:col-span-2">
                        <legend className="mb-1 font-medium">
                            Price guide <span className="text-brand-muted font-normal">(optional, you can change it in the studio)</span>
                        </legend>
                        {input('price_min', 'From ($)', { inputMode: 'numeric', placeholder: 'For example 850000' })}
                        {input('price_max', 'To ($)', { inputMode: 'numeric', placeholder: 'For example 900000' })}
                    </fieldset>
                    {area === 'agency' &&
                        agents.length > 0 &&
                        select(
                            'lead_agent_id',
                            'Lead agent',
                            agents.map((a) => [String(a.id), a.name]),
                        )}
                    <div className="sm:col-span-2">
                        <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white">
                            {form.processing ? 'Starting…' : 'Start the listing'}
                        </button>
                    </div>
                </form>
            </SectionCard>
        </BackOfficeShell>
    );
}
