import { Link, router, useForm } from '@inertiajs/react';
import { Home, Lock, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { ProgressRing } from '@/components/soldly/property-card/parts';
import { SectionCard } from '@/components/soldly/section-card';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface CardTypes {
    residential: Record<string, string>;
    commercial: Record<string, string>;
}

interface IndexProps {
    cards: { id: string; address: string; front: string | null; rooms: number; percent: number }[];
    listings: { id: string; address: string }[];
    types: CardTypes;
    waiting?: { id: string; address: string; agent: string | null; agency: string | null; rooms: number; photos: number; until: string | null }[];
}

const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

/** The seller's Property Cards: their own record of each home, room by room (Sprint 72.1). */
export default function PropertyCardIndex({ cards, listings, types, waiting = [] }: IndexProps) {
    const [typing, setTyping] = useState(cards.length === 0 && listings.length === 0);
    const start = useForm({ listing_id: '' });
    const form = useForm({
        category: 'residential',
        property_type: 'house',
        unit_number: '',
        street_number: '',
        street_name: '',
        suburb: '',
        state: 'NSW',
        postcode: '',
        beds: '3',
        baths: '2',
        cars: '1',
    });
    const fromListing = (id: string) => {
        start.transform(() => ({ listing_id: id }));
        start.post('/seller/property-card');
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/seller/property-card');
    };
    const typeList = form.data.category === 'commercial' ? types.commercial : types.residential;

    return (
        <BackOfficeShell area="seller" title="Property Card">
            <PageHeader
                title="Property Card"
                description="Your own record of your home, room by room, in photos. For your insurer, and for the day you sell. Free."
            />
            <FlashStatus />
            {waiting.map((w) => (
                <section
                    key={w.id}
                    aria-label={`A card from your agent for ${w.address}`}
                    className="border-brand-gold/60 mb-5 rounded-2xl border bg-[#fff8e8] p-5"
                >
                    <h2 className="text-lg font-bold">Is {w.address} your home?</h2>
                    <p className="mt-1 text-sm">
                        {w.agent ?? 'Your agent'}
                        {w.agency ? ` from ${w.agency}` : ''} started a Property Card with you at the appraisal: {w.rooms} rooms, {w.photos}{' '}
                        {w.photos === 1 ? 'photo' : 'photos'}.
                    </p>
                    <p className="text-brand-muted mt-1 text-sm">
                        Say yes and it is yours: after that only you can open it, and your agent can't. Say no and it is deleted. With no answer it is
                        deleted on {w.until}.
                    </p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Button
                            className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                            onClick={() => router.post(`/seller/property-card/${w.id}/answer`, { yes: true })}
                        >
                            Yes, this is my home
                        </Button>
                        <Button
                            variant="outline"
                            className="rounded-full"
                            onClick={() => router.post(`/seller/property-card/${w.id}/answer`, { yes: false })}
                        >
                            No
                        </Button>
                    </div>
                </section>
            ))}
            <p className="text-brand-muted mb-5 flex items-center gap-2 text-sm">
                <Lock className="size-4" aria-hidden /> Only you can open your cards. Not our staff, not an agent.
            </p>

            {cards.length > 0 && (
                <ul className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Your homes">
                    {cards.map((c) => (
                        <li key={c.id}>
                            <Link
                                href={`/seller/property-card/${c.id}`}
                                className="group focus-visible:ring-brand-green relative block aspect-[4/3] overflow-hidden rounded-2xl focus-visible:ring-2 focus-visible:outline-none"
                            >
                                {c.front ? (
                                    <img
                                        src={c.front}
                                        alt=""
                                        className="absolute inset-0 h-full w-full object-cover transition group-hover:scale-[1.02]"
                                    />
                                ) : (
                                    <span className="bg-brand-mint text-brand-green absolute inset-0 grid place-items-center" aria-hidden>
                                        <Home className="size-10" />
                                    </span>
                                )}
                                <span className="absolute inset-0 bg-[linear-gradient(180deg,rgba(0,0,0,0)_40%,rgba(10,25,20,.82))]" aria-hidden />
                                <span className="absolute right-20 bottom-3 left-4 text-white">
                                    <b className="font-display block text-lg leading-tight">{c.address}</b>
                                    <span className="text-sm opacity-90">{c.rooms} rooms</span>
                                </span>
                                <span className="absolute right-3 bottom-3">
                                    <ProgressRing percent={c.percent} size={60} />
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <SectionCard title={cards.length === 0 ? 'Start your card' : 'Add a home'}>
                {listings.length > 0 && (
                    <div className="mb-4">
                        <p className="text-brand-muted mb-3 text-sm">
                            Start from your listing: the address, rooms and sizes come with it, so there is nothing to type again.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {listings.map((l) => (
                                <Button
                                    key={l.id}
                                    onClick={() => fromListing(l.id)}
                                    disabled={start.processing}
                                    className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                                >
                                    <Plus /> {l.address}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
                {!typing ? (
                    <button
                        type="button"
                        onClick={() => setTyping(true)}
                        className="text-brand-green text-sm font-semibold underline-offset-4 hover:underline"
                    >
                        Another home: type the address
                    </button>
                ) : (
                    <form onSubmit={submit} className="grid gap-3 sm:grid-cols-6" aria-label="Another home">
                        <fieldset className="flex gap-2 sm:col-span-6">
                            <legend className="sr-only">Kind of place</legend>
                            {(['residential', 'commercial'] as const).map((k) => (
                                <label
                                    key={k}
                                    className={`cursor-pointer rounded-full border px-4 py-2 text-sm font-semibold ${form.data.category === k ? 'border-brand-green bg-brand-mint text-brand-green-dark' : 'border-brand-line'}`}
                                >
                                    <input
                                        type="radio"
                                        name="category"
                                        value={k}
                                        checked={form.data.category === k}
                                        onChange={() =>
                                            form.setData((d) => ({ ...d, category: k, property_type: k === 'commercial' ? 'office' : 'house' }))
                                        }
                                        className="sr-only"
                                    />
                                    {k === 'residential' ? 'A home' : 'A commercial place'}
                                </label>
                            ))}
                        </fieldset>
                        <Field
                            label="Unit"
                            className="sm:col-span-1"
                            value={form.data.unit_number}
                            onChange={(v) => form.setData('unit_number', v)}
                            error={form.errors.unit_number}
                        />
                        <Field
                            label="Number"
                            className="sm:col-span-1"
                            value={form.data.street_number}
                            onChange={(v) => form.setData('street_number', v)}
                            error={form.errors.street_number}
                        />
                        <Field
                            label="Street"
                            className="sm:col-span-4"
                            value={form.data.street_name}
                            onChange={(v) => form.setData('street_name', v)}
                            error={form.errors.street_name}
                            required
                        />
                        <Field
                            label="Suburb"
                            className="sm:col-span-3"
                            value={form.data.suburb}
                            onChange={(v) => form.setData('suburb', v)}
                            error={form.errors.suburb}
                            required
                        />
                        <label className="text-sm sm:col-span-1">
                            <span className="text-brand-muted mb-1 block text-xs font-semibold">State</span>
                            <select
                                value={form.data.state}
                                onChange={(e) => form.setData('state', e.target.value)}
                                className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                            >
                                {STATES.map((s) => (
                                    <option key={s}>{s}</option>
                                ))}
                            </select>
                        </label>
                        <Field
                            label="Postcode"
                            className="sm:col-span-2"
                            value={form.data.postcode}
                            onChange={(v) => form.setData('postcode', v)}
                            error={form.errors.postcode}
                            inputMode="numeric"
                            required
                        />
                        <label className="text-sm sm:col-span-3">
                            <span className="text-brand-muted mb-1 block text-xs font-semibold">Type</span>
                            <select
                                value={form.data.property_type}
                                onChange={(e) => form.setData('property_type', e.target.value)}
                                className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                            >
                                {Object.entries(typeList).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {form.data.category === 'residential' && (
                            <>
                                <Field
                                    label="Bedrooms"
                                    className="sm:col-span-1"
                                    value={form.data.beds}
                                    onChange={(v) => form.setData('beds', v)}
                                    inputMode="numeric"
                                />
                                <Field
                                    label="Bathrooms"
                                    className="sm:col-span-1"
                                    value={form.data.baths}
                                    onChange={(v) => form.setData('baths', v)}
                                    inputMode="numeric"
                                />
                                <Field
                                    label="Car spaces"
                                    className="sm:col-span-1"
                                    value={form.data.cars}
                                    onChange={(v) => form.setData('cars', v)}
                                    inputMode="numeric"
                                />
                            </>
                        )}
                        <div className="sm:col-span-6">
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                            >
                                Start my card
                            </Button>
                        </div>
                    </form>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

function Field({
    label,
    value,
    onChange,
    error,
    className = '',
    required = false,
    inputMode,
}: {
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    className?: string;
    required?: boolean;
    inputMode?: 'numeric' | 'decimal';
}) {
    return (
        <label className={`text-sm ${className}`}>
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <input
                value={value}
                onChange={(e) => onChange(e.target.value)}
                required={required}
                inputMode={inputMode}
                aria-invalid={error ? true : undefined}
                className="border-brand-line focus:border-brand-green h-10 w-full rounded-lg border bg-white px-3 outline-none"
            />
            {error && <span className="text-brand-orange mt-1 block text-xs">{error}</span>}
        </label>
    );
}
