import { router } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import StorefrontLayout from '@/layouts/storefront-layout';

interface PropertiesProps {
    title: string;
    filters: {
        type: 'buy' | 'rent';
        suburb?: string | null;
        min?: number | null;
        max?: number | null;
        beds?: number | null;
        property_type?: string | null;
        sold: boolean;
    };
    results: { data: PropertyCardData[]; total: number; current: number; last: number; prev: string | null; next: string | null };
    propertyTypes: Record<string, string>;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const salePrices = [300000, 400000, 500000, 600000, 700000, 800000, 1000000, 1250000, 1500000, 2000000, 3000000];
const rents = [300, 400, 500, 600, 700, 800, 1000, 1500];

function money(n: number): string {
    return n >= 1_000_000 ? `$${n / 1_000_000}m` : n >= 10_000 ? `$${n / 1000}k` : `$${n}`;
}

/** Listings on this storefront: for sale, for rent and recently sold. */
export default function Properties({ title, filters, results, propertyTypes }: PropertiesProps) {
    const [form, setForm] = useState({
        suburb: filters.suburb ?? '',
        min: filters.min ? String(filters.min) : '',
        max: filters.max ? String(filters.max) : '',
        beds: filters.beds ? String(filters.beds) : '',
        property_type: filters.property_type ?? '',
    });
    const rent = filters.type === 'rent';
    // "Save this search" opens the alert form with these filters filled in (Sprint 9.2).
    const alertsUrl =
        '/buyer-alerts?' +
        new URLSearchParams(
            Object.entries({
                suburb_name: filters.suburb ?? '',
                min: filters.min ? String(filters.min) : '',
                max: filters.max ? String(filters.max) : '',
                beds: filters.beds ? String(filters.beds) : '',
                property_type: filters.property_type ?? '',
            }).filter(([, v]) => v !== ''),
        ).toString();
    const prices = rent ? rents : salePrices;

    const go = (extra: Record<string, string> = {}) => {
        const query = Object.fromEntries(
            Object.entries({ ...form, type: rent ? 'rent' : '', sold: filters.sold ? '1' : '', ...extra }).filter(([, v]) => v !== ''),
        );
        router.get('/properties', query, { preserveScroll: true });
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        go();
    };

    const tabs: { label: string; active: boolean; query: Record<string, string> }[] = [
        { label: 'Buy', active: !rent && !filters.sold, query: {} },
        { label: 'Rent', active: rent && !filters.sold, query: { type: 'rent' } },
        { label: 'Sold', active: filters.sold, query: { sold: '1' } },
    ];

    return (
        <StorefrontLayout title={title}>
            <section className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{title}</h1>
                <nav aria-label="Listing type" className="mt-4 flex gap-2">
                    {tabs.map((tab) => (
                        <a
                            key={tab.label}
                            href={`/properties${Object.keys(tab.query).length ? `?${new URLSearchParams(tab.query).toString()}` : ''}`}
                            aria-current={tab.active ? 'page' : undefined}
                            className={`inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold ${tab.active ? 'sf-bg' : 'border-brand-line border bg-white'}`}
                        >
                            {tab.label}
                        </a>
                    ))}
                </nav>

                <form onSubmit={submit} className="border-brand-line mt-6 grid gap-3 rounded-2xl border bg-white p-4 sm:grid-cols-6" role="search">
                    <label className="text-sm font-medium sm:col-span-2">
                        Suburb or postcode
                        <input className={field} value={form.suburb} onChange={(e) => setForm({ ...form, suburb: e.target.value })} maxLength={60} />
                    </label>
                    <label className="text-sm font-medium">
                        Min {rent ? 'rent' : 'price'}
                        <select className={field} value={form.min} onChange={(e) => setForm({ ...form, min: e.target.value })}>
                            <option value="">Any</option>
                            {prices.map((p) => (
                                <option key={p} value={p}>
                                    {money(p)}
                                    {rent ? ' pw' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Max {rent ? 'rent' : 'price'}
                        <select className={field} value={form.max} onChange={(e) => setForm({ ...form, max: e.target.value })}>
                            <option value="">Any</option>
                            {prices.map((p) => (
                                <option key={p} value={p}>
                                    {money(p)}
                                    {rent ? ' pw' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Bedrooms
                        <select className={field} value={form.beds} onChange={(e) => setForm({ ...form, beds: e.target.value })}>
                            <option value="">Any</option>
                            {[1, 2, 3, 4, 5].map((n) => (
                                <option key={n} value={n}>
                                    {n}+
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Type
                        <select className={field} value={form.property_type} onChange={(e) => setForm({ ...form, property_type: e.target.value })}>
                            <option value="">Any</option>
                            {Object.entries(propertyTypes).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="sm:col-span-6">
                        <button type="submit" className="sf-bg inline-flex min-h-11 items-center rounded-full px-6 font-semibold">
                            Search
                        </button>
                    </div>
                </form>

                <p role="status" className="text-brand-muted mt-6 text-sm">
                    {results.total === 0 ? 'No properties match yet.' : `${results.total} ${results.total === 1 ? 'property' : 'properties'}`}
                </p>
                {!rent && !filters.sold && (
                    <p className="mt-2">
                        <a href={alertsUrl} className="text-brand-green inline-flex min-h-11 items-center font-medium underline">
                            {results.total === 0 ? 'Get an email when a matching home is listed' : 'Save this search and get alerts'}
                        </a>
                    </p>
                )}
                <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {results.data.map((property) => (
                        <PropertyCard key={property.id} property={property} />
                    ))}
                </div>
                {results.last > 1 && (
                    <nav aria-label="Pages" className="mt-8 flex items-center justify-between">
                        {results.prev ? (
                            <a href={results.prev} className="font-medium underline" rel="prev">
                                Previous
                            </a>
                        ) : (
                            <span />
                        )}
                        <span className="text-sm">
                            Page {results.current} of {results.last}
                        </span>
                        {results.next ? (
                            <a href={results.next} className="font-medium underline" rel="next">
                                Next
                            </a>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </section>
        </StorefrontLayout>
    );
}
