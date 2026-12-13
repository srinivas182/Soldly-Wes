import { router, usePage } from '@inertiajs/react';
import { Handshake, KeyRound, MapPin, Search, ShieldCheck, UserRound } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import { SuburbInput } from '@/components/soldly/suburb-input';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface MainHomeProps {
    latest: PropertyCardData[];
    totalForSale: number;
    /** Cheapest paid private-seller package, in dollars. */
    privateFrom: number | null;
    /** SoldSolo's own storefront for private sellers. */
    houseUrl: string;
}

type Mode = 'buy' | 'rent' | 'sold';

const modes: { key: Mode; label: string }[] = [
    { key: 'buy', label: 'Buy' },
    { key: 'rent', label: 'Rent' },
    { key: 'sold', label: 'Sold' },
];

/** The main site's home page (Sprint 29.2): search every home, and three equal ways to sell. */
export default function MainHome({ latest, totalForSale, privateFrom, houseUrl }: MainHomeProps) {
    const { brand } = usePage<SharedData>().props;
    const pages = brand?.mainPages ?? [];
    const name = brand?.name ?? 'SoldSolo';
    const [mode, setMode] = useState<Mode>('buy');
    const [place, setPlace] = useState('');

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(`/${mode}`, place.trim() ? { suburb: place.trim() } : {});
    };

    const ways = [
        {
            icon: KeyRound,
            title: 'Sell it yourself',
            text: 'You run the sale with our tools: listing on realestate.com.au and Domain, open homes, offers and the paperwork, step by step.',
            suits: 'Suits owners who are happy to show buyers through.',
            price: privateFrom !== null ? `Packages from $${privateFrom.toLocaleString('en-AU')}` : 'Fixed-price packages',
            cta: 'Start with a free price estimate',
            href: pages.includes('sell') ? '/sell/privately' : `${houseUrl}/estimate`,
        },
        {
            icon: Handshake,
            title: "With an agent's help",
            text: 'Sell privately and book a local agent only for the parts you want, such as open homes, negotiating or photos.',
            suits: 'Suits owners who want a hand without full commission.',
            price: 'Pay per task',
            cta: 'See how it works',
            href: pages.includes('sell') ? '/sell/agent-assisted' : `${houseUrl}/`,
        },
        {
            icon: UserRound,
            title: 'With an agent',
            text: 'A local agent runs the whole sale for you, the traditional way. Compare agents and ask for free appraisals.',
            suits: 'Suits owners who want someone else to do it all.',
            price: "The agent's usual fees",
            cta: pages.includes('agents') ? 'Find an agent' : 'Get a free price estimate',
            href: pages.includes('agents') ? '/agents' : `${houseUrl}/estimate`,
        },
    ];

    return (
        <PlatformLayout title="Homes for sale and rent, and every way to sell">
            <section className="bg-brand-ink text-white">
                <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6 md:py-20">
                    <h1 className="max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl">Find a home. Sell your way.</h1>
                    <p className="mt-4 max-w-2xl text-lg text-white/80">
                        Homes from local agencies and private sellers in one search, and every way to sell, side by side.
                    </p>
                    <form
                        onSubmit={search}
                        role="search"
                        aria-label="Search homes"
                        className="text-brand-ink mt-8 max-w-3xl rounded-2xl bg-white p-3"
                    >
                        <fieldset className="flex gap-2">
                            <legend className="sr-only">What are you looking for?</legend>
                            {modes.map((m) => (
                                <label
                                    key={m.key}
                                    className={`inline-flex min-h-10 cursor-pointer items-center rounded-full px-4 text-sm font-semibold has-[:focus-visible]:ring-2 ${mode === m.key ? 'bg-brand-ink text-white' : 'border-brand-line border'}`}
                                >
                                    <input
                                        type="radio"
                                        name="mode"
                                        value={m.key}
                                        checked={mode === m.key}
                                        onChange={() => setMode(m.key)}
                                        className="sr-only"
                                    />
                                    {m.label}
                                </label>
                            ))}
                        </fieldset>
                        <div className="mt-3 flex flex-col gap-2 sm:flex-row">
                            <div className="relative flex-1">
                                <MapPin className="text-brand-muted pointer-events-none absolute top-3.5 left-3 z-10 size-5" aria-hidden="true" />
                                <SuburbInput
                                    label="Suburb or postcode"
                                    hideLabel
                                    labelClassName=""
                                    value={place}
                                    onChange={setPlace}
                                    suggestUrl="/suggest/suburbs"
                                    placeholder="Suburb or postcode"
                                    className="border-brand-line focus-visible:ring-brand-green block min-h-12 w-full rounded-xl border bg-white pr-3 pl-10 outline-none focus-visible:ring-2"
                                />
                            </div>
                            <button
                                type="submit"
                                className="bg-brand-green inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-6 font-semibold text-white"
                            >
                                <Search className="size-5" aria-hidden="true" />
                                Search
                            </button>
                        </div>
                    </form>
                    {totalForSale > 0 && (
                        <p className="mt-4 text-sm text-white/70">
                            {totalForSale.toLocaleString('en-AU')} {totalForSale === 1 ? 'home' : 'homes'} for sale now
                        </p>
                    )}
                </div>
            </section>

            <section aria-labelledby="ways-title" className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
                <h2 id="ways-title" className="text-3xl font-bold tracking-tight">
                    How do you want to sell?
                </h2>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    Three ways, side by side. Pick the one that suits you; you can change your mind later.
                </p>
                <div className="mt-8 grid gap-6 md:grid-cols-3">
                    {ways.map((way) => (
                        <article key={way.title} className="border-brand-line flex flex-col rounded-2xl border bg-white p-6">
                            <way.icon className="text-brand-green size-8" aria-hidden="true" />
                            <h3 className="mt-4 text-xl font-bold">{way.title}</h3>
                            <p className="mt-2">{way.text}</p>
                            <p className="text-brand-muted mt-2 text-sm">{way.suits}</p>
                            <p className="mt-4 font-semibold">{way.price}</p>
                            <a
                                href={way.href}
                                className="border-brand-ink mt-5 inline-flex min-h-11 items-center justify-center rounded-full border px-5 text-sm font-semibold"
                            >
                                {way.cta}
                            </a>
                        </article>
                    ))}
                </div>
            </section>

            {latest.length > 0 && (
                <section aria-labelledby="latest-title" className="mx-auto max-w-6xl px-4 pb-14 sm:px-6">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <h2 id="latest-title" className="text-3xl font-bold tracking-tight">
                            Just listed
                        </h2>
                        <a href="/buy" className="text-brand-green inline-flex min-h-11 items-center font-semibold underline">
                            See all homes for sale
                        </a>
                    </div>
                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {latest.map((property) => (
                            <PropertyCard key={property.id} property={property} />
                        ))}
                    </div>
                </section>
            )}

            <section aria-labelledby="alerts-title" className="border-brand-line border-y bg-white">
                <div className="mx-auto grid max-w-6xl gap-6 px-4 py-10 sm:px-6 md:grid-cols-2">
                    <div>
                        <h2 id="alerts-title" className="text-xl font-bold">
                            Hear about new homes first
                        </h2>
                        <p className="text-brand-muted mt-1">
                            Tell us what you want and we email you when a matching home is listed, by any agency or seller.
                        </p>
                        <a
                            href={`${houseUrl}/buyer-alerts`}
                            className="text-brand-green mt-3 inline-flex min-h-11 items-center font-semibold underline"
                        >
                            Set up home alerts
                        </a>
                    </div>
                    <div>
                        <h2 className="text-xl font-bold">What is my home worth?</h2>
                        <p className="text-brand-muted mt-1">A free price estimate in a minute, with the recent sales it is based on.</p>
                        <a href={`${houseUrl}/estimate`} className="text-brand-green mt-3 inline-flex min-h-11 items-center font-semibold underline">
                            Get a free price estimate
                        </a>
                    </div>
                </div>
            </section>

            <section aria-label="Why people use us" className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <ul className="grid gap-4 text-sm sm:grid-cols-3">
                    <li className="flex items-start gap-3">
                        <ShieldCheck className="text-brand-green size-5 shrink-0" aria-hidden="true" />
                        <span>Agents' licences are checked before their homes go live.</span>
                    </li>
                    <li className="flex items-start gap-3">
                        <MapPin className="text-brand-green size-5 shrink-0" aria-hidden="true" />
                        <span>Built and hosted in Australia. Your details stay here.</span>
                    </li>
                    <li className="flex items-start gap-3">
                        <Handshake className="text-brand-green size-5 shrink-0" aria-hidden="true" />
                        <span>{name} is a marketing and listing partner of socialrealestate.ai.</span>
                    </li>
                </ul>
            </section>
        </PlatformLayout>
    );
}
