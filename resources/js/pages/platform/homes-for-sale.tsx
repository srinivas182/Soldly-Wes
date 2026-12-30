import { Link, router, usePage } from '@inertiajs/react';
import { Bath, BedDouble, Car, Home as HomeIcon, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface HomeCard {
    id: string;
    url: string;
    address: string;
    suburb: string;
    price: string;
    status: string;
    status_label: string;
    type: string;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    land: string | null;
    photo: string | null;
    photo_altered: boolean;
    photos: number;
    is_new: boolean;
    next_open: string | null;
    private_times: boolean;
}

interface Filters {
    suburb: string;
    property_type: string;
    min: number | null;
    max: number | null;
    beds: number | null;
    baths: number | null;
    show: string;
    sort: string;
}

interface Props {
    homes: HomeCard[];
    total: number;
    page: number;
    last_page: number;
    next: number | null;
    filters: Filters;
    show: { value: string; label: string }[];
    sorts: { value: string; label: string }[];
    houseUrl: string;
}

const TYPES = [
    ['', 'Any'],
    ['house', 'House'],
    ['townhouse', 'Townhouse'],
    ['unit', 'Unit'],
    ['apartment', 'Apartment'],
    ['land', 'Land'],
    ['acreage', 'Acreage'],
];
const PRICES = [0, 400000, 500000, 600000, 700000, 800000, 900000, 1000000, 1250000, 1500000, 2000000, 3000000];
const money = (n: number) =>
    n >= 1000000 ? `$${(n / 1000000).toLocaleString('en-AU', { maximumFractionDigits: 2 })}m` : `$${(n / 1000).toLocaleString('en-AU')}k`;
const field = 'border-brand-line w-full rounded-xl border bg-white px-3 py-2.5 text-base';

/**
 * Homes for sale (Sprint 70.8): every home private sellers are selling with Soldly, with search. Each card opens the
 * listing's own page on Soldly Homes, where buyers book an inspection, ask the owner and make an offer.
 */
export default function HomesForSale({ homes, total, page, last_page, next, filters, show, sorts, houseUrl }: Props) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    const [form, setForm] = useState({
        suburb: filters.suburb,
        property_type: filters.property_type,
        min: filters.min ?? 0,
        max: filters.max ?? 0,
        beds: filters.beds ?? 0,
        baths: filters.baths ?? 0,
    });

    const go = (overrides: Partial<Filters & { page: number }> = {}) => {
        const q: Record<string, string | number> = {};
        const all = { ...filters, ...form, ...overrides } as Record<string, string | number | null>;
        for (const [k, v] of Object.entries(all)) {
            if (v !== null && v !== '' && v !== 0 && !(k === 'sort' && v === 'newest') && !(k === 'page' && v === 1)) q[k] = v;
        }
        router.get('/homes-for-sale', q, { preserveScroll: overrides.page !== undefined });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        go({ page: 1 });
    };

    return (
        <PlatformLayout title="Homes for sale by their owners" tone="dark">
            <section className="bg-brand-ink text-white">
                <div className="mx-auto max-w-6xl px-4 pt-8 pb-10 sm:px-6">
                    <h1 className="font-display max-w-[16ch] text-4xl leading-[1.05] font-bold tracking-tight sm:text-5xl">
                        Homes for sale by their owners
                    </h1>
                    <p className="mt-4 max-w-2xl text-lg text-white/75">
                        Every home here is sold privately by its owner on {name}. Book an inspection, ask the owner a question or make an offer, all
                        free for buyers.
                    </p>
                    <form
                        role="search"
                        aria-label="Search homes for sale"
                        onSubmit={submit}
                        className="text-brand-ink mt-7 grid gap-2.5 rounded-2xl bg-white p-3 shadow-lg sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_.8fr_.8fr_auto]"
                    >
                        <label className="text-brand-muted text-xs font-semibold sm:col-span-2 lg:col-span-1">
                            Suburb or postcode
                            <input
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.suburb}
                                onChange={(e) => setForm({ ...form, suburb: e.target.value })}
                                placeholder="For example Seaview or 4561"
                                autoComplete="off"
                            />
                        </label>
                        <label className="text-brand-muted text-xs font-semibold">
                            Property type
                            <select
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.property_type}
                                onChange={(e) => setForm({ ...form, property_type: e.target.value })}
                            >
                                {TYPES.map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-brand-muted text-xs font-semibold">
                            Price from
                            <select
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.min}
                                onChange={(e) => setForm({ ...form, min: Number(e.target.value) })}
                            >
                                {PRICES.map((p) => (
                                    <option key={p} value={p}>
                                        {p === 0 ? 'Any' : money(p)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-brand-muted text-xs font-semibold">
                            Price to
                            <select
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.max}
                                onChange={(e) => setForm({ ...form, max: Number(e.target.value) })}
                            >
                                {PRICES.map((p) => (
                                    <option key={p} value={p}>
                                        {p === 0 ? 'Any' : money(p)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-brand-muted text-xs font-semibold">
                            Bedrooms
                            <select
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.beds}
                                onChange={(e) => setForm({ ...form, beds: Number(e.target.value) })}
                            >
                                {[0, 1, 2, 3, 4, 5].map((n) => (
                                    <option key={n} value={n}>
                                        {n === 0 ? 'Any' : `${n}+`}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-brand-muted text-xs font-semibold">
                            Bathrooms
                            <select
                                className={cn(field, 'text-brand-ink mt-1')}
                                value={form.baths}
                                onChange={(e) => setForm({ ...form, baths: Number(e.target.value) })}
                            >
                                {[0, 1, 2, 3].map((n) => (
                                    <option key={n} value={n}>
                                        {n === 0 ? 'Any' : `${n}+`}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-12 items-center justify-center gap-2 self-end rounded-xl px-6 font-semibold text-white"
                        >
                            <Search className="size-4" aria-hidden="true" />
                            Search
                        </button>
                    </form>
                    <div role="group" aria-label="Quick filters" className="mt-4 flex flex-wrap gap-2 text-sm">
                        {[{ value: '', label: 'All homes' }, ...show].map((s) => (
                            <button
                                key={s.value}
                                type="button"
                                aria-pressed={filters.show === s.value}
                                onClick={() => go({ show: s.value, page: 1 })}
                                className={cn(
                                    'inline-flex min-h-10 items-center rounded-full border px-4',
                                    filters.show === s.value
                                        ? 'text-brand-ink border-white bg-white'
                                        : 'border-white/35 text-white hover:border-white',
                                )}
                            >
                                {s.label}
                            </button>
                        ))}
                    </div>
                </div>
            </section>

            <section className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6" aria-labelledby="results-title">
                <div className="mb-5 flex flex-wrap items-center gap-3">
                    <h2 id="results-title" className="text-xl font-bold" aria-live="polite">
                        {total === 1 ? '1 home' : `${total} homes`}
                        <span className="text-brand-muted ml-2 text-base font-normal">for sale by their owners</span>
                    </h2>
                    <label className="ml-auto flex items-center gap-2 text-sm">
                        <span className="text-brand-muted">Sort</span>
                        <select
                            className="border-brand-line min-h-10 rounded-full border bg-white px-3"
                            value={filters.sort}
                            onChange={(e) => go({ sort: e.target.value, page: 1 })}
                        >
                            {sorts.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>

                {homes.length === 0 ? (
                    <div className="border-brand-line rounded-2xl border bg-white p-8 text-center">
                        <HomeIcon className="text-brand-green mx-auto size-8" aria-hidden="true" />
                        <p className="mt-3 text-lg font-semibold">No homes match your search yet</p>
                        <p className="text-brand-muted mt-1">Try another suburb or fewer filters. New homes are added every week.</p>
                        <Link href="/homes-for-sale" className="text-brand-green mt-4 inline-block font-semibold underline">
                            See all homes for sale
                        </Link>
                    </div>
                ) : (
                    <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {homes.map((h) => (
                            <li key={h.id}>
                                <a
                                    href={h.url}
                                    className="border-brand-line focus-visible:outline-brand-ink block h-full overflow-hidden rounded-2xl border bg-white hover:shadow-md focus-visible:outline-2"
                                >
                                    <div className="bg-brand-mint relative aspect-[4/3]">
                                        {h.photo ? (
                                            <img src={h.photo} alt={`${h.address}, ${h.suburb}`} className="size-full object-cover" loading="lazy" />
                                        ) : (
                                            <HomeIcon className="text-brand-green absolute inset-0 m-auto size-10" aria-hidden="true" />
                                        )}
                                        <span
                                            className={cn(
                                                'absolute top-3 left-3 rounded-full px-2.5 py-1 text-xs font-bold',
                                                h.status === 'under_offer' ? 'bg-brand-gold text-brand-ink' : 'text-brand-green bg-white',
                                            )}
                                        >
                                            {h.status === 'under_offer' ? 'Under offer' : h.is_new ? 'New this week' : 'Private sale'}
                                        </span>
                                        {h.photos > 1 && (
                                            <span className="absolute right-3 bottom-3 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white">
                                                {h.photos} photos
                                            </span>
                                        )}
                                        {h.photo_altered && (
                                            <span className="absolute bottom-3 left-3 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white">
                                                Digitally altered
                                            </span>
                                        )}
                                    </div>
                                    <div className="p-4">
                                        <p className="text-lg font-bold">{h.price}</p>
                                        <p className="mt-1">{h.address}</p>
                                        <p className="text-brand-muted text-sm">{h.type}</p>
                                        <p className="mt-2.5 flex flex-wrap gap-4 text-sm">
                                            {h.beds !== null && (
                                                <span className="inline-flex items-center gap-1">
                                                    <BedDouble className="size-4" aria-hidden="true" />
                                                    {h.beds} bed
                                                </span>
                                            )}
                                            {h.baths !== null && (
                                                <span className="inline-flex items-center gap-1">
                                                    <Bath className="size-4" aria-hidden="true" />
                                                    {h.baths} bath
                                                </span>
                                            )}
                                            {h.cars !== null && (
                                                <span className="inline-flex items-center gap-1">
                                                    <Car className="size-4" aria-hidden="true" />
                                                    {h.cars} car
                                                </span>
                                            )}
                                            {h.land && <span>{h.land}</span>}
                                        </p>
                                        {(h.next_open || h.private_times) && (
                                            <p className="bg-brand-mint text-brand-green mt-3 inline-block rounded-lg px-2.5 py-1 text-sm font-semibold">
                                                {h.next_open ?? 'Private inspections, book online'}
                                            </p>
                                        )}
                                    </div>
                                </a>
                            </li>
                        ))}
                    </ul>
                )}

                {last_page > 1 && (
                    <nav aria-label="Pages" className="mt-8 flex items-center justify-center gap-4">
                        {page > 1 && (
                            <button
                                type="button"
                                onClick={() => go({ page: page - 1 })}
                                className="border-brand-ink min-h-11 rounded-full border px-5 font-semibold"
                            >
                                Previous
                            </button>
                        )}
                        <span className="text-brand-muted text-sm">
                            Page {page} of {last_page}
                        </span>
                        {next && (
                            <button
                                type="button"
                                onClick={() => go({ page: next })}
                                className="border-brand-ink min-h-11 rounded-full border px-5 font-semibold"
                            >
                                Next
                            </button>
                        )}
                    </nav>
                )}
            </section>

            <section className="mx-auto w-full max-w-6xl px-4 pb-14 sm:px-6">
                <div className="bg-brand-ink flex flex-col gap-5 rounded-3xl p-7 text-white md:flex-row md:items-center">
                    <div className="flex-1">
                        <h2 className="text-2xl font-bold">Selling your own home?</h2>
                        <p className="mt-1 text-white/75">Get a free price estimate and list it here and on the big portals, with no commission.</p>
                    </div>
                    <a
                        href={`${houseUrl}/estimate`}
                        className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold"
                    >
                        Get a free price estimate
                    </a>
                    <Link
                        href="/pricing?for=sellers"
                        className="inline-flex min-h-12 items-center rounded-full border border-white/60 px-6 font-semibold"
                    >
                        See packages
                    </Link>
                </div>
            </section>
        </PlatformLayout>
    );
}
