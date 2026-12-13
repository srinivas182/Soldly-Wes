import { type FormEventHandler, useState } from 'react';

import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import { SuburbInput } from '@/components/soldly/suburb-input';

export interface ListingSearchFilters {
    suburb?: string | null;
    min?: number | null;
    max?: number | null;
    beds?: number | null;
    property_type?: string | null;
    seller?: string | null;
}

export interface ListingSearchResults {
    data: PropertyCardData[];
    total: number;
    current: number;
    last: number;
    prev: string | null;
    next: string | null;
}

export interface ListingSearchTab {
    label: string;
    href: string;
    active: boolean;
}

interface ListingSearchProps {
    title: string;
    rent: boolean;
    filters: ListingSearchFilters;
    results: ListingSearchResults;
    propertyTypes: Record<string, string>;
    tabs: ListingSearchTab[];
    /** Runs the search with the form's values (empty values left out). */
    onSearch: (query: Record<string, string>) => void;
    /** Classes for the active tab and the Search button. */
    accent: string;
    /** "Save this search" link, when the site has alerts. */
    alertsUrl?: string | null;
    /** Shows the "Sold by" filter: private sellers or agencies (main site only). */
    sellerFilter?: boolean;
    intro?: string;
    /** Suburb suggestions: '/suggest/suburbs' on the main site, '/suburb-suggestions' on storefronts (Sprint 29.4). */
    suggestUrl: string;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const salePrices = [300000, 400000, 500000, 600000, 700000, 800000, 1000000, 1250000, 1500000, 2000000, 3000000];
const rents = [300, 400, 500, 600, 700, 800, 1000, 1500];

export function money(n: number): string {
    return n >= 1_000_000 ? `$${n / 1_000_000}m` : n >= 10_000 ? `$${n / 1000}k` : `$${n}`;
}

/** Listing search: tabs, filters, results and paging. Used by storefronts and the main site. */
export function ListingSearch({
    title,
    rent,
    filters,
    results,
    propertyTypes,
    tabs,
    onSearch,
    accent,
    alertsUrl,
    sellerFilter = false,
    intro,
    suggestUrl,
}: ListingSearchProps) {
    const [form, setForm] = useState({
        suburb: filters.suburb ?? '',
        min: filters.min ? String(filters.min) : '',
        max: filters.max ? String(filters.max) : '',
        beds: filters.beds ? String(filters.beds) : '',
        property_type: filters.property_type ?? '',
        seller: filters.seller ?? '',
    });
    const prices = rent ? rents : salePrices;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const values = sellerFilter ? form : { ...form, seller: '' };
        onSearch(Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '')));
    };

    return (
        <section className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{title}</h1>
            {intro && <p className="text-brand-muted mt-2 max-w-2xl">{intro}</p>}
            <nav aria-label="Listing type" className="mt-4 flex gap-2">
                {tabs.map((tab) => (
                    <a
                        key={tab.label}
                        href={tab.href}
                        aria-current={tab.active ? 'page' : undefined}
                        className={`inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold ${tab.active ? accent : 'border-brand-line border bg-white'}`}
                    >
                        {tab.label}
                    </a>
                ))}
            </nav>

            <form
                onSubmit={submit}
                className={`border-brand-line mt-6 grid gap-3 rounded-2xl border bg-white p-4 ${sellerFilter ? 'sm:grid-cols-7' : 'sm:grid-cols-6'}`}
                role="search"
            >
                <SuburbInput
                    label="Suburb or postcode"
                    labelClassName="text-sm font-medium sm:col-span-2"
                    className={field}
                    value={form.suburb}
                    suggestUrl={suggestUrl}
                    onChange={(suburb) => setForm({ ...form, suburb })}
                />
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
                {sellerFilter && (
                    <label className="text-sm font-medium">
                        {rent ? 'Listed by' : 'Sold by'}
                        <select className={field} value={form.seller} onChange={(e) => setForm({ ...form, seller: e.target.value })}>
                            <option value="">Anyone</option>
                            <option value="private">{rent ? 'Private landlords' : 'Private sellers'}</option>
                            <option value="agency">Agencies</option>
                        </select>
                    </label>
                )}
                <div className={sellerFilter ? 'sm:col-span-7' : 'sm:col-span-6'}>
                    <button type="submit" className={`${accent} inline-flex min-h-11 items-center rounded-full px-6 font-semibold`}>
                        Search
                    </button>
                </div>
            </form>

            <p role="status" className="text-brand-muted mt-6 text-sm">
                {results.total === 0 ? 'No properties match yet.' : `${results.total} ${results.total === 1 ? 'property' : 'properties'}`}
            </p>
            {alertsUrl && (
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
    );
}
